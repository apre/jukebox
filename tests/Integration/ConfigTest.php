<?php

namespace Jukebox\Tests\Integration;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Configuration')]
final class ConfigTest extends TestCase
{
    private string $parent;
    private string $root;

    /** Copie de l’application : le config.php du développeur n’est ni lu ni modifié. */
    protected function setUp(): void
    {
        $source = dirname(__DIR__, 2);
        $this->parent = sys_get_temp_dir() . '/jukebox-config-' . bin2hex(random_bytes(6));
        $this->root = $this->parent . '/site';
        mkdir($this->root . '/bin', 0700, true);
        mkdir($this->root . '/database/migrations', 0700, true);
        $migrations = array_map(static fn (string $path): string => 'database/migrations/' . basename($path), glob($source . '/database/migrations/*.sqlite.sql'));
        foreach (['connect_inc.php', 'migrations.php', 'accounts.php', 'app.php', 'audio_files.php', 'administration.php', 'bin/admin.php', ...$migrations] as $file) {
            copy($source . '/' . $file, $this->root . '/' . $file);
        }
    }

    protected function tearDown(): void
    {
        foreach ([$this->root . '/bin', $this->root . '/database/migrations', $this->root . '/database', $this->root, $this->parent] as $directory) {
            foreach (array_diff(scandir($directory), ['.', '..']) as $file) {
                unlink($directory . '/' . $file);
            }
            rmdir($directory);
        }
    }

    /** @return array{code: int, out: string, err: string} */
    private function stats(array $environment = []): array
    {
        $process = proc_open([PHP_BINARY, $this->root . '/bin/admin.php', 'stats', '--json'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        return ['code' => proc_close($process), 'out' => $out, 'err' => $err];
    }

    private function database(array $environment = []): string
    {
        $result = $this->stats($environment);
        self::assertSame(0, $result['code'], $result['err']);
        return basename(json_decode($result['out'], true, 512, JSON_THROW_ON_ERROR)['database']);
    }

    #[TestDox('config.php suffit, mais l’environnement passe avant')]
    public function testPriority(): void
    {
        $path = $this->root . '/database/';
        file_put_contents($this->root . '/config.php', '<?php return ' . var_export(['DB_DRIVER' => 'sqlite', 'DB_PATH' => $path . 'fichier.sqlite'], true) . ';');
        self::assertSame('fichier.sqlite', $this->database());
        self::assertSame('env.sqlite', $this->database(['DB_PATH' => $path . 'env.sqlite']));
    }

    #[TestDox('config.php peut inclure un fichier placé hors du site')]
    public function testOutsideFile(): void
    {
        file_put_contents($this->parent . '/secrets.php', '<?php return ' . var_export(['DB_PATH' => $this->root . '/database/dehors.sqlite'], true) . ';');
        file_put_contents($this->root . '/config.php', '<?php return require ' . var_export($this->parent . '/secrets.php', true) . ';');
        self::assertSame('dehors.sqlite', $this->database());
    }

    #[TestDox('Un config.php mal écrit donne une erreur claire')]
    public function testInvalid(): void
    {
        file_put_contents($this->root . '/config.php', "<?php \$pass = 'x';");
        $result = $this->stats();
        self::assertSame(1, $result['code']);
        self::assertStringContainsString('doit renvoyer un tableau', $result['err']);
    }
}
