<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Joomla\Tests\Unit;

use Exponential\MultiKernel\Joomla\Remove\JoomlaRemoveSteps;
use Exponential\MultiKernel\Remove\RemoveContext;
use Exponential\MultiKernel\System\TableStoreInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/** kernel:remove --purge, Joomla's part: back up first, move rather than delete, undo. */
final class JoomlaRemoveStepsTest extends TestCase
{
    /** @var string */
    private $project;

    /** @var string */
    private $outside;

    /** @var array<string, array<string, string>> database URL => table => rows */
    private $db = [];

    private function store(): TableStoreInterface
    {
        $db = &$this->db;

        return new class ($db) implements TableStoreInterface {
            /** @var array<string, array<string, string>> */
            private $db;

            public function __construct(array &$db)
            {
                $this->db = &$db;
            }

            public function tablesWithPrefix(string $dsn, string $prefix): ?array
            {
                if (!isset($this->db[$dsn])) {
                    return null;
                }

                return array_values(array_filter(array_map('strval', array_keys($this->db[$dsn])), static function (string $t) use ($prefix): bool {
                    return '' === $prefix || 0 === strpos($t, $prefix);
                }));
            }

            public function dump(string $dsn, array $tables, string $file): void
            {
                file_put_contents($file, (string) json_encode(array_intersect_key($this->db[$dsn], array_flip($tables))));
            }

            public function drop(string $dsn, array $tables): void
            {
                $this->db[$dsn] = array_diff_key($this->db[$dsn], array_flip($tables));
            }

            public function restore(string $dsn, string $file): void
            {
                $this->db[$dsn] += (array) json_decode((string) file_get_contents($file), true);
            }
        };
    }

    /** @param list<\Exponential\MultiKernel\Add\AddStep> $steps */
    private static function runWithLaterFailure(array $steps): \Exponential\MultiKernel\Add\StepResult
    {
        $steps[] = new \Exponential\MultiKernel\Add\AddStep('later', 'fails', [], static function (): void {
            throw new \RuntimeException('later failure');
        });

        return (new \Exponential\MultiKernel\Add\StepRunner())->run($steps);
    }

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/mkb-rm-p-' . bin2hex(random_bytes(4));
        $this->outside = sys_get_temp_dir() . '/mkb-rm-o-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir([$this->project, $this->outside]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->project, $this->outside]);
        foreach (['EXP_MKB_SITE_DB_URL', 'MKB_WP_SEP_NAME', 'MKB_WP_SEP_HOST', 'MKB_WP_SEP_USER', 'MKB_WP_SEP_PASS'] as $k) {
            unset($_SERVER[$k]);
        }
    }

    /** @param array<string, mixed> $instance */
    private function context(string $name, array $instance, ?string $platform = 'mysql://u:p@127.0.0.1:3306/platform'): RemoveContext
    {
        return new RemoveContext($name, 'joomla', $instance, $this->project, $this->project . '/var/multi-kernel/backup/t-' . $name, $platform, $this->store());
    }

    public function testTablesFromConfigurationAndOutsidePlugin(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile($this->outside . '/configuration.php', "<?php\nclass JConfig {\n\tpublic \$dbtype = 'mysqli';\n\tpublic \$host = '127.0.0.1:3307';\n\tpublic \$user = 'j';\n\tpublic \$password = 'it\\'s';\n\tpublic \$db = 'joomla';\n\tpublic \$dbprefix = 'jx_';\n}\n");
        $fs->dumpFile($this->outside . '/plugins/system/expmkb/expmkb.php', '<?php');
        $dsn = "mysql://j:it%27s@127.0.0.1:3307/joomla";
        $this->db[$dsn] = ['jx_users' => 'a', 'jx_content' => 'b', 'other' => 'c'];
        $bridge = new JoomlaRemoveSteps();
        $c = $this->context('portal', ['root' => $this->outside]);
        self::assertSame(['dsn' => $dsn, 'prefix' => 'jx_'], JoomlaRemoveSteps::database($c));
        self::assertCount(2, $bridge->describe($c));
        $result = self::runWithLaterFailure($bridge->removeSteps($c));
        self::assertTrue($result->rollbackComplete);
        self::assertCount(3, $this->db[$dsn]);
        self::assertDirectoryExists($this->outside . '/plugins/system/expmkb');
        $result = (new \Exponential\MultiKernel\Add\StepRunner())->run($bridge->removeSteps($this->context('portal', ['root' => $this->outside])));
        self::assertTrue($result->ok);
        self::assertSame(['other'], array_keys($this->db[$dsn]));
        self::assertDirectoryDoesNotExist($this->outside . '/plugins/system/expmkb');
    }

    public function testUnreachableDatabaseKeepsThePlugin(): void
    {
        $fs = new Filesystem();
        $fs->dumpFile($this->outside . '/configuration.php', "<?php\nclass JConfig {\n\tpublic \$dbtype = 'pgsql';\n\tpublic \$db = 'joomla';\n\tpublic \$dbprefix = 'jx_';\n}\n");
        $fs->dumpFile($this->outside . '/plugins/system/expmkb/expmkb.php', '<?php');
        $c = $this->context('portal', ['root' => $this->outside]);
        self::assertSame([], (new JoomlaRemoveSteps())->removeSteps($c));
        self::assertDirectoryExists($this->outside . '/plugins/system/expmkb');
        self::assertStringContainsString('stays', implode("\n", $c->notes));
    }
}
