<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla\Remove;

use Exponential\MultiKernel\Remove\MoveIntoBackup;
use Exponential\MultiKernel\Remove\OwnDatabase;
use Exponential\MultiKernel\Remove\RemoveContext;
use Exponential\MultiKernel\Remove\RemoveStepProviderInterface;

/**
 * Joomla's part of `exponential:kernel:remove --purge`:
 *
 * - its tables, as configuration.php names them (database and `dbprefix`), dumped into the
 *   backup and dropped; MySQL/MariaDB only (`mysqli`, `mysql`, `pdomysql`).
 * - when the root is outside the project and the tables are purged too: the companion plugin
 *   `plugins/system/expmkb` (a registered plugin that is missing would break a site that keeps its
 *   database). Inside the project it moves with the instance's directories.
 *
 * PHP 7.4 syntax: every branch.
 */
final class JoomlaRemoveSteps implements RemoveStepProviderInterface
{
    public function supports(string $kernel): bool
    {
        return 'joomla' === $kernel;
    }

    public function describe(RemoveContext $context): array
    {
        $context->tablesHandled = true;
        $db = self::database($context);
        $lines = null === $db ? [] : OwnDatabase::describe($context, $db['dsn'], $db['prefix'], 'Joomla database');
        $plugin = self::outsidePlugin($context);
        if (null !== $plugin) {
            $lines[] = 'Joomla companion plugin ' . $plugin . ' (outside the project)';
        }

        return $lines;
    }

    public function removeSteps(RemoveContext $context): array
    {
        $db = self::database($context);
        if (null === $db) {
            $context->notes[] = 'Joomla database: configuration.php names no MySQL/MariaDB database; nothing of it is touched.';
            $steps = [];
        } else {
            $steps = OwnDatabase::steps($context, $db['dsn'], $db['prefix'], 'Joomla database');
        }
        $plugin = self::outsidePlugin($context);
        if (null !== $plugin) {
            if ([] === $steps) {
                $context->notes[] = sprintf('Joomla companion plugin %s stays: the database is not purged. Uninstall it in Joomla first.', $plugin);
            } else {
                $step = MoveIntoBackup::step($context, 'companion', 'move the companion plugin into the backup', [$plugin => 'companion/expmkb']);
                if (null !== $step) {
                    $steps[] = $step;
                }
            }
        }

        return $steps;
    }

    /**
     * The database configuration.php names, as a URL with the table prefix.
     *
     * @return array{dsn: string, prefix: string}|null
     */
    public static function database(RemoveContext $context): ?array
    {
        $file = $context->root() . '/configuration.php';
        if (!is_file($file)) {
            return null;
        }
        $code = (string) file_get_contents($file);
        $v = [];
        foreach (['dbtype', 'host', 'user', 'password', 'db', 'dbprefix'] as $key) {
            $v[$key] = preg_match('/public\s+\$' . $key . "\s*=\s*'((?:[^'\\\\]|\\\\.)*)'\s*;/", $code, $m) ? stripcslashes($m[1]) : '';
        }
        if (!\in_array($v['dbtype'], ['mysqli', 'mysql', 'pdomysql'], true) || '' === $v['db'] || '' === $v['dbprefix']) {
            return null;
        }

        return [
            'dsn' => sprintf('mysql://%s%s@%s/%s', rawurlencode($v['user']), '' !== $v['password'] ? ':' . rawurlencode($v['password']) : '', '' !== $v['host'] ? $v['host'] : '127.0.0.1', rawurlencode($v['db'])),
            'prefix' => $v['dbprefix'],
        ];
    }

    private static function outsidePlugin(RemoveContext $context): ?string
    {
        $plugin = $context->root() . '/plugins/system/expmkb';

        return '' !== $context->root() && is_dir($plugin) && !$context->insideProject($plugin) ? $plugin : null;
    }
}
