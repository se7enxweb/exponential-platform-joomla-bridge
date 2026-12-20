<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla\Tests\Integration;

use Exponential\MultiKernel\Identity\AssertionSigner;
use Exponential\MultiKernel\Identity\Identity;
use Exponential\MultiKernel\Identity\KeyRing;
use Exponential\MultiKernel\Proxy\FastCgi\Client;
use Exponential\MultiKernel\Proxy\FastCgi\FastCgiTransport;
use Exponential\MultiKernel\Proxy\ProxyRequestInfo;
use PHPUnit\Framework\TestCase;

/**
 * A real Joomla behind its own PHP-FPM pool, through the bundle's FastCGI transport.
 * Needs MKB_JOOMLA_ROOT and MKB_JOOMLA_SOCKET (the pool's socket).
 */
final class JoomlaProxyTest extends TestCase
{
    public function testSiteAndAdministratorThroughTheTransport(): void
    {
        $root = getenv('MKB_JOOMLA_ROOT');
        $socket = getenv('MKB_JOOMLA_SOCKET');
        if (!$root || !$socket) {
            self::markTestSkipped('MKB_JOOMLA_ROOT or MKB_JOOMLA_SOCKET is not set.');
        }
        $t = new FastCgiTransport(new Client((string) $socket), $root . '/index.php', (string) $root, '/index.php', ['/administrator' => 'administrator/index.php', '/api' => 'api/index.php']);
        $info = new ProxyRequestInfo('http', 'joomla.local', 80, '127.0.0.1');
        $site = $t->send('GET', '/', '', ['accept' => 'text/html'], '', $info);
        self::assertSame(200, $site['status']);
        $admin = $t->send('GET', '/administrator/', '', ['accept' => 'text/html'], '', $info);
        self::assertSame(200, $admin['status']);
        self::assertStringContainsString('administrator', $admin['body']);

        // With the companion enabled and the pool holding the key (MKB_JOOMLA_KEY, base64) a signed
        // identity logs the linked user in for that request only; a replay is refused.
        $key = getenv('MKB_JOOMLA_KEY');
        if (!$key) {
            return;
        }
        $signer = new AssertionSigner(new KeyRing(['k1' => (string) base64_decode((string) $key, true)]));
        $token = $signer->sign(new Identity('14', (string) (getenv('MKB_JOOMLA_LOGIN') ?: 'admin')), 'portal', 'GET', '/administrator/', '', 'rid');
        $signed = $t->send('GET', '/administrator/', '', ['x-exp-kernel-identity' => $token], '', $info);
        self::assertStringContainsString('com_cpanel', $signed['body'], 'the administrator dashboard, not the login form');
        $replay = $t->send('GET', '/administrator/', '', ['x-exp-kernel-identity' => $token], '', $info);
        self::assertStringContainsString('name="username"', $replay['body'], 'a replayed assertion logs nobody in');
        self::assertStringContainsString('name="username"', $admin['body'], 'without an assertion: the login form');
    }
}
