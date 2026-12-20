<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla\Add;

use Exponential\MultiKernel\Add\AddContext;
use Exponential\MultiKernel\Add\AddRefusedException;
use Exponential\MultiKernel\Add\AddStep;
use Exponential\MultiKernel\Add\AddStepProviderInterface;
use Exponential\MultiKernel\System\FpmPoolGenerator;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Joomla's part of `exponential:kernel:add joomla`. Joomla always runs proxied (WP0: it ships its own
 * vendor tree, whose Symfony, lcobucci/jwt and psr/link majors differ from the platform's).
 *
 * Joomla is not a Composer package, so the release is fetched from the Joomla releases on GitHub
 * and checked against the SHA-256 given with --joomla-sha256 (required: an unverified archive is
 * never unpacked). Then the companion plugin, the PHP-FPM pool with Joomla's three front controllers
 * (site, administrator, api) and the signing key file. The site is installed afterwards with
 * `exponential:kernel:run <name> -- ...` or Joomla's CLI installer.
 */
final class JoomlaAddSteps implements AddStepProviderInterface
{
    /**
     * @readonly
     */
    private ReleaseFetcherInterface $fetcher;
    /**
     * @readonly
     */
    private Filesystem $fs;
    /**
     * @var string
     */
    public const RELEASE_URL = 'https://github.com/joomla/joomla-cms/releases/download/%1$s/Joomla_%1$s-Stable-Full_Package.tar.gz';

    public function __construct(?ReleaseFetcherInterface $fetcher = null, ?Filesystem $fs = null)
    {
        $fetcher ??= new HttpReleaseFetcher();
        $fs ??= new Filesystem();
        $this->fetcher = $fetcher;
        $this->fs = $fs;
    }

    public function supports(string $kernel): bool
    {
        return 'joomla' === $kernel;
    }

    public function steps(AddContext $context): array
    {
        if (!$context->isProxy()) {
            throw new AddRefusedException('Joomla runs in proxy mode only.');
        }
        $release = (string) ($context->option('joomla-release') ?? '');
        if (!preg_match('/^(5|6)\.\d+\.\d+$/', $release)) {
            throw new AddRefusedException('Give the Joomla release with --joomla-release=<5.x.y|6.x.y> (supported: Joomla 5 and 6).');
        }
        if ((int) $release[0] !== (int) explode('.', $context->version)[0] && '*' !== $context->version) {
            throw new AddRefusedException(sprintf('--joomla-release=%s does not match --kernel-version=%s.', $release, $context->version));
        }
        $sha = strtolower((string) ($context->option('joomla-sha256') ?? ''));
        if (!preg_match('/^[0-9a-f]{64}$/', $sha)) {
            throw new AddRefusedException('Give the release archive\'s SHA-256 with --joomla-sha256 (from the Joomla release page); an unverified archive is never unpacked.');
        }

        $name = $context->name;
        $project = rtrim($context->projectDir, '/');
        $root = $project . '/joomla/' . $name;
        $url = sprintf(self::RELEASE_URL, $release);
        $env = 'EXP_MKB_' . strtoupper((string) preg_replace('/[^a-z0-9]+/i', '_', $name));
        $secrets = $project . '/var/multi-kernel/secrets';
        $keysFile = $secrets . '/' . $name . '-keys.json';
        $socket = FpmPoolGenerator::socketPath($context->site, $name);
        $user = (string) ($context->option('pool-user') ?? 'www-data');
        $poolFile = $context->systemDir() . '/php-fpm-pool.conf';
        $pool = (new FpmPoolGenerator())->generate(
            FpmPoolGenerator::poolName($context->site, $name),
            $socket,
            $user,
            $user,
            (string) ($context->option('pool-listen-owner') ?? $user),
            [$root, $secrets, sys_get_temp_dir()],
            ['EXP_MKB_INSTANCE' => $name, 'EXP_MKB_KEYS_FILE' => $keysFile, 'EXP_MKB_USERS' => 'platform-master'],
        );

        $context->instance['root'] = $root;
        $context->instance['options'] = array_filter(['release' => $release, 'pool_user' => $user, 'pool_php' => $context->option('pool-php')]);
        $context->instance['transport'] = [
            'type' => 'fastcgi',
            'address' => 'unix://' . $socket,
            'script_filename' => $root . '/index.php',
            'script_name' => '/index.php',
            'scripts' => ['/administrator' => 'administrator/index.php', '/api' => 'api/index.php'],
        ];
        $context->instance['identity'] = ['mode' => 'assertion', 'keys' => '%env(json:file:' . $env . '_KEYS_FILE)%'];

        $fetcher = $this->fetcher;
        $fs = $this->fs;
        $existed = is_dir($root);
        $plugin = \dirname(__DIR__, 2) . '/companion/plg_system_expmkb';

        return [
            new AddStep(
                'release',
                sprintf('fetch Joomla %s, check SHA-256 %s, unpack into %s', $release, substr($sha, 0, 12) . '...', $root),
                ['url' => $url, 'sha256' => $sha, 'dir' => $root, 'exists' => $existed],
                static function () use ($fetcher, $fs, $url, $sha, $root, $existed): void {
                    if ($existed) {
                        return;
                    }
                    $archive = $root . '.download.tar.gz';
                    $fs->mkdir(\dirname($root));
                    try {
                        $fetcher->fetch($url, $archive);
                        $actual = hash_file('sha256', $archive);
                        if (!hash_equals($sha, (string) $actual)) {
                            throw new \RuntimeException(sprintf('SHA-256 mismatch for %s: expected %s, got %s. Nothing was unpacked.', $url, $sha, $actual));
                        }
                        $fs->mkdir($root);
                        (new \PharData($archive))->extractTo($root, null, true);
                    } finally {
                        $fs->remove($archive);
                    }
                },
                $existed ? null : static function () use ($fs, $root): void {
                    $fs->remove($root);
                },
            ),
            new AddStep(
                'proxy',
                sprintf('write %s (site, administrator and api front controllers), the companion plugin into %s/plugins/system/expmkb and the signing key file', $poolFile, $root),
                ['pool' => $poolFile, 'socket' => $socket, 'pool_user' => $user, 'keys_file' => $keysFile, 'env' => [$env . '_KEYS_FILE' => $keysFile],
                    'enable' => 'Discover and enable "System - Exponential Multi-Kernel companion" in the Joomla administrator, or: exponential:kernel:run ' . $name . ' -- extension:discover:install'],
                static function () use ($fs, $poolFile, $pool, $plugin, $root, $keysFile): void {
                    $fs->dumpFile($poolFile, $pool);
                    $fs->mirror($plugin, $root . '/plugins/system/expmkb', null, ['override' => true]);
                    if (!is_file($keysFile)) {
                        $fs->dumpFile($keysFile, (string) json_encode(['k' . date('Ymd') => base64_encode(random_bytes(32))]));
                        $fs->chmod($keysFile, 0640);
                    }
                },
                static function () use ($fs, $poolFile, $root): void {
                    $fs->remove([$poolFile, $root . '/plugins/system/expmkb']);
                },
            ),
        ];
    }
}
