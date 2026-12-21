<?php

declare(strict_types=1);

namespace Exp\Plugin\System\Expmkb\Extension;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\SubscriberInterface;

/**
 * Logs the platform's user in for this request (proxy mode) from the signed identity assertion.
 *
 * Settings (environment of the PHP-FPM pool): EXP_MKB_INSTANCE, EXP_MKB_KEYS_FILE or EXP_MKB_KEYS,
 * EXP_MKB_USERS (platform-master, two-way, separate), EXP_MKB_LINK_BY_LOGIN.
 * The link is the user profile key `expmkb.sub`; with EXP_MKB_LINK_BY_LOGIN a first visit links by
 * e-mail or username. Nonces are files in the pool's temp directory, so replays are refused across workers.
 * Anything unsigned or badly signed authenticates nobody.
 */
final class Expmkb extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    public static function getSubscribedEvents(): array
    {
        return ['onAfterInitialise' => 'onAfterInitialise'];
    }

    public function onAfterInitialise(): void
    {
        $token = $_SERVER['HTTP_X_EXP_KERNEL_IDENTITY'] ?? '';
        unset($_SERVER['HTTP_X_EXP_KERNEL_IDENTITY']);
        if ('' === $token || 'separate' === (getenv('EXP_MKB_USERS') ?: 'platform-master')) {
            return;
        }
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $cacheDir = sys_get_temp_dir() . '/exp-mkb-nonces-' . md5(JPATH_ROOT);
        $remember = static function (string $nonce, int $until) use ($cacheDir): bool {
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0700, true);
            }
            $file = $cacheDir . '/' . hash('sha256', $nonce);
            foreach (glob($cacheDir . '/*') ?: [] as $old) {
                if (@filemtime($old) < time() - 60) {
                    @unlink($old);
                }
            }

            return false !== @fopen($file, 'x');
        };
        try {
            $claims = AssertionCheck::verify($token, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path, (string) file_get_contents('php://input'), AssertionCheck::keysFromEnvironment(), (string) getenv('EXP_MKB_INSTANCE'), null, $remember);
        } catch (\RuntimeException $e) {
            error_log('exp-mkb-companion: identity refused: ' . $e->getMessage());

            return;
        }
        if (null === ($claims['sub'] ?? null)) {
            return;
        }
        $id = $this->linkedUserId((string) $claims['sub'], isset($claims['login']) ? (string) $claims['login'] : null);
        if (null !== $id) {
            $this->applyRoles($id, (array) ($claims['roles'] ?? []));
            $this->getApplication()->loadIdentity(new User($id));
        }
    }

    /**
     * MKB-R14, R17: the roles the platform asserted (the instance's role map) that name a Joomla user
     * group (by title, case-insensitive) become the user's groups; unknown roles are ignored, and
     * with none known the user is left as it is. EXP_MKB_APPLY_ROLES=0 turns this off.
     *
     * @param list<mixed> $roles
     */
    private function applyRoles(int $id, array $roles): void
    {
        if ('0' === (string) getenv('EXP_MKB_APPLY_ROLES') || [] === $roles) {
            return;
        }
        $db = $this->getDatabase();
        $groups = $db->setQuery($db->getQuery(true)->select([$db->quoteName('id'), $db->quoteName('title')])->from($db->quoteName('#__usergroups')))->loadAssocList('id', 'title');
        $wanted = array_map('strtolower', array_map('strval', $roles));
        $ids = [];
        foreach ($groups as $groupId => $title) {
            if (\in_array(strtolower((string) $title), $wanted, true)) {
                $ids[] = (int) $groupId;
            }
        }
        if ([] === $ids) {
            return;
        }
        sort($ids);
        $have = array_map('intval', array_values(UserHelper::getUserGroups($id)));
        sort($have);
        if ($have !== $ids) {
            UserHelper::setUserGroups($id, $ids);
        }
    }

    private function linkedUserId(string $sub, ?string $login): ?int
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('user_id'))
            ->from($db->quoteName('#__user_profiles'))
            ->where($db->quoteName('profile_key') . ' = ' . $db->quote('expmkb.sub'))
            ->where($db->quoteName('profile_value') . ' = ' . $db->quote(json_encode($sub)));
        $id = (int) $db->setQuery($query)->loadResult();
        if ($id > 0) {
            return $id;
        }
        if (!getenv('EXP_MKB_LINK_BY_LOGIN') || null === $login || '' === $login) {
            return null;
        }
        $id = (int) UserHelper::getUserId($login);
        if (0 === $id) {
            $q = $db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__users'))->where($db->quoteName('email') . ' = ' . $db->quote($login));
            $id = (int) $db->setQuery($q)->loadResult();
        }
        if (0 === $id) {
            return null;
        }
        $insert = $db->getQuery(true)->insert($db->quoteName('#__user_profiles'))
            ->columns($db->quoteName(['user_id', 'profile_key', 'profile_value', 'ordering']))
            ->values(implode(',', [$id, $db->quote('expmkb.sub'), $db->quote(json_encode($sub)), 0]));
        $db->setQuery($insert)->execute();

        return $id;
    }
}
