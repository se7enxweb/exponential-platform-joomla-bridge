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

        // With a signed identity the companion runs; without keys in the pool it refuses quietly.
        $token = (new AssertionSigner(new KeyRing(['k1' => str_repeat('k', 32)])))->sign(new Identity('14', 'admin'), 'portal', 'GET', '/', '', 'rid');
        self::assertSame(200, $t->send('GET', '/', '', ['x-exp-kernel-identity' => $token], '', $info)['status']);
    }
}
