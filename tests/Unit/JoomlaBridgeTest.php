<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla\Tests\Unit;

use Exponential\MultiKernel\Add\AddContext;
use Exponential\MultiKernel\Add\AddRefusedException;
use Exponential\MultiKernel\Add\StepRunner;
use Exponential\MultiKernel\Compatibility\CompatibilityChecker;
use Exponential\MultiKernel\Joomla\Add\JoomlaAddSteps;
use Exponential\MultiKernel\Joomla\Add\ReleaseFetcherInterface;
use Exponential\MultiKernel\Joomla\Run\JoomlaRunProvider;
use Exponential\MultiKernel\Run\RunContext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class JoomlaBridgeTest extends TestCase
{
    private string $project;
    private string $archive;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/mkb-jo-' . bin2hex(random_bytes(4));
        $fs = new Filesystem();
        $fs->dumpFile($this->project . '/src/index.php', "<?php echo 'joomla';\n");
        $fs->dumpFile($this->project . '/src/administrator/index.php', "<?php\n");
        $tar = new \PharData($this->project . '/release.tar');
        $tar->buildFromDirectory($this->project . '/src');
        $tar->compress(\Phar::GZ);
        $this->archive = $this->project . '/release.tar.gz';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
    }

    private function steps(array $options, string $mode = 'auto', array $gates = []): array
    {
        $archive = $this->archive;
        $fetcher = new class($archive) implements ReleaseFetcherInterface {
            private string $archive;
            public ?string $url = null;

            public function __construct(string $archive)
            {
                $this->archive = $archive;
            }

            public function fetch(string $url, string $target): void
            {
                $this->url = $url;
                copy($this->archive, $target);
            }
        };
        $decision = (new CompatibilityChecker($gates))->decide('5.x', 'joomla', '6', $mode);
        $context = new AddContext('portal', 'joomla', '6', '5.x', $decision, $this->project, 'www.example.com', 'mysql', ['kernel' => 'joomla', 'mode' => $decision->mode], $options + ['pool-user' => 'example']);

        return [(new JoomlaAddSteps($fetcher))->steps($context), $context, $fetcher];
    }

    public function testInstallsAVerifiedRelease(): void
    {
        [$steps, $context, $fetcher] = $this->steps(['joomla-release' => '6.2.2', 'joomla-sha256' => hash_file('sha256', $this->archive)]);
        self::assertTrue((new StepRunner())->run($steps)->ok);
        self::assertSame('https://github.com/joomla/joomla-cms/releases/download/6.2.2/Joomla_6.2.2-Stable-Full_Package.tar.gz', $fetcher->url);
        self::assertFileExists($this->project . '/joomla/portal/index.php');
        self::assertFileExists($this->project . '/joomla/portal/plugins/system/expmkb/expmkb.xml');
        self::assertSame(['/administrator' => 'administrator/index.php', '/api' => 'api/index.php'], $context->instance['transport']['scripts']);
        self::assertFileDoesNotExist($this->project . '/joomla/portal.download.tar.gz');
    }

    public function testAWrongChecksumUnpacksNothing(): void
    {
        [$steps] = $this->steps(['joomla-release' => '6.2.2', 'joomla-sha256' => str_repeat('a', 64)]);
        $result = (new StepRunner())->run($steps);
        self::assertFalse($result->ok);
        self::assertStringContainsString('SHA-256 mismatch', (string) $result->error);
        self::assertDirectoryDoesNotExist($this->project . '/joomla/portal');
    }

    public function testRefusals(): void
    {
        foreach ([
            [['joomla-sha256' => str_repeat('a', 64)], 'auto', [], '--joomla-release'],
            [['joomla-release' => '6.2.2'], 'auto', [], '--joomla-sha256'],
            [['joomla-release' => '5.4.12', 'joomla-sha256' => str_repeat('a', 64)], 'auto', [], 'does not match'],
        ] as [$options, $mode, $gates, $message]) {
            try {
                $this->steps($options, $mode, $gates);
                self::fail('accepted: ' . $message);
            } catch (AddRefusedException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testRunProvider(): void
    {
        $p = new JoomlaRunProvider();
        self::assertSame(['scheduler:run', '--all'], $p->cronArguments());
        self::assertNotNull($p->refuse(['extension:install', '--url=x']));
        self::assertNull($p->refuse(['site:list']));
        $root = getenv('MKB_JOOMLA_ROOT');
        // Joomla's console needs Joomla's PHP (8.3+ for Joomla 6); kernel:run uses the pool's PHP.
        $php = getenv('MKB_JOOMLA_PHP') ?: PHP_BINARY;
        if (!$root || (PHP_BINARY === $php && \PHP_VERSION_ID < 80300)) {
            return;
        }
        $spec = $p->spec(new RunContext('portal', 'joomla', ['mode' => 'proxy', 'root' => $root], '/unused', ['list']));
        $process = new Process(array_merge([$php], $spec->script), $spec->cwd);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringContainsString('scheduler:run', $process->getOutput());
    }

    public function testJoomlaIsProxiedEvenWithItsGateSet(): void
    {
        $this->expectException(\Exponential\MultiKernel\Compatibility\ModeRefusedException::class);
        $this->steps(['joomla-release' => '6.2.2', 'joomla-sha256' => str_repeat('a', 64)], 'in-process', ['joomla-global-state' => true]);
    }
}
