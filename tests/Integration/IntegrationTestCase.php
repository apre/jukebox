<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Browser;
use Jukebox\Tests\Support\Server;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;

abstract class IntegrationTestCase extends TestCase
{
    protected const PASSWORD = 'motdepasse-de-test';

    private static ?PDO $db = null;
    private int $logOffset = 0;

    protected function setUp(): void
    {
        // Les clés étrangères suppriment aussi les playlists et les pistes.
        self::db()->exec('DELETE FROM users');
        self::db()->exec('DELETE FROM login_attempts');
        self::db()->exec('DELETE FROM app_settings');
        Server::configure([]);
        $this->logOffset = Server::instance()->logSize();
    }

    /** Une erreur PHP fait échouer le test, même si la page semble correcte. */
    protected function assertPostConditions(): void
    {
        self::assertDoesNotMatchRegularExpression(
            '/PHP (Fatal error|Parse error|Warning|Notice|Deprecated)/',
            $this->serverLog(),
            'Le serveur a signalé une erreur PHP.'
        );
    }

    protected function serverLog(): string
    {
        return Server::instance()->log($this->logOffset);
    }

    protected static function db(): PDO
    {
        if (self::$db === null) {
            if (getenv('TEST_DB_DRIVER') === 'mysql') {
                // Ces tests vident les tables : jamais sur une autre base.
                if (!str_ends_with((string) getenv('TEST_DB_NAME'), '_test')) {
                    throw new RuntimeException('TEST_DB_NAME doit se terminer par _test.');
                }
            } else {
                // Un fichier neuf par exécution, transmis au serveur par TEST_DB_PATH.
                $path = tempnam(sys_get_temp_dir(), 'jukebox-db-');
                putenv('TEST_DB_PATH=' . $path);
                register_shutdown_function(static function () use ($path): void {
                    @unlink($path);
                });
            }
            self::$db = connect_database('TEST_');
            // Deux exécutions simultanées videraient les tables l'une de l'autre :
            // la seconde attend. Le verrou tombe à la fermeture de la connexion.
            if (getenv('TEST_DB_DRIVER') === 'mysql'
                && (int) self::$db->query("SELECT GET_LOCK('jukebox_tests', 120)")->fetchColumn() !== 1) {
                throw new RuntimeException('Une autre exécution des tests occupe la base.');
            }
            migrate_database(self::$db);
        }
        return self::$db;
    }

    protected static function execute(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::db()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    protected static function rows(string $sql, array $params = []): array
    {
        return self::execute($sql, $params)->fetchAll();
    }

    protected function visitor(): Browser
    {
        return new Browser(Server::instance()->url);
    }

    protected function createUser(string $name, string $role = 'user'): int
    {
        // Calculé une fois : bcrypt est lent, et un coût réduit déclencherait un nouveau hachage.
        static $hash = null;
        $hash ??= password_hash(self::PASSWORD, PASSWORD_DEFAULT);
        self::execute(
            'INSERT INTO users (email, password_hash, display_name, role) VALUES (?, ?, ?, ?)',
            [$name . '@example.com', $hash, $name, $role]
        );
        return (int) self::db()->lastInsertId();
    }

    protected function login(string $name): Browser
    {
        $browser = $this->visitor();
        $response = $browser->post('login.php', ['email' => $name . '@example.com', 'password' => self::PASSWORD]);
        self::assertSame('index.php', $response->location, 'Connexion impossible.');
        return $browser;
    }

    /**
     * @return array{id: int, hash: string, tracks: list<int>}
     */
    protected function createPlaylist(int $userId, bool $public = false, array $titles = []): array
    {
        $hash = bin2hex(random_bytes(16));
        self::execute(
            'INSERT INTO sessions (fk_user, nom, hash, `public`) VALUES (?, ?, ?, ?)',
            [$userId, 'Ma playlist', $hash, (int) $public]
        );
        $id = (int) self::db()->lastInsertId();

        $tracks = [];
        foreach (array_values($titles) as $index => $title) {
            self::execute(
                'INSERT INTO playlist (title, yt_code, duree, fk_session, `position`) VALUES (?, ?, ?, ?, ?)',
                [$title, 'kDF_OSyIFTU', 60, $id, $index + 1]
            );
            $tracks[] = (int) self::db()->lastInsertId();
        }
        return ['id' => $id, 'hash' => $hash, 'tracks' => $tracks];
    }

    /** @return list<string> */
    protected static function titles(int $playlistId): array
    {
        return array_column(self::rows('SELECT title FROM playlist WHERE fk_session = ? ORDER BY `position`, id', [$playlistId]), 'title');
    }
}
