<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Browser;
use Jukebox\Tests\Support\Server;
use mysqli;
use PHPUnit\Framework\TestCase;
use RuntimeException;

abstract class IntegrationTestCase extends TestCase
{
    protected const PASSWORD = 'motdepasse-de-test';

    private static ?mysqli $db = null;
    private int $logOffset = 0;

    protected function setUp(): void
    {
        // Les clés étrangères suppriment aussi les playlists et les pistes.
        self::db()->query('DELETE FROM users');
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

    protected static function db(): mysqli
    {
        if (self::$db === null) {
            $name = (string) getenv('TEST_DB_NAME');
            // Ces tests vident les tables : jamais sur une autre base.
            if (!str_ends_with($name, '_test')) {
                throw new RuntimeException('TEST_DB_NAME doit se terminer par _test.');
            }
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            self::$db = new mysqli(
                getenv('TEST_DB_HOST'),
                getenv('TEST_DB_USER'),
                getenv('TEST_DB_PASS'),
                $name,
                (int) getenv('TEST_DB_PORT')
            );
            self::$db->set_charset('utf8mb4');
            // Deux exécutions simultanées videraient les tables l'une de l'autre :
            // la seconde attend. Le verrou tombe à la fermeture de la connexion.
            $lock = self::$db->query("SELECT GET_LOCK('jukebox_tests', 120)")->fetch_row();
            if ((int) $lock[0] !== 1) {
                throw new RuntimeException('Une autre exécution des tests occupe la base.');
            }
        }
        return self::$db;
    }

    protected static function rows(string $sql, array $params = []): array
    {
        return self::db()->execute_query($sql, $params)->fetch_all(MYSQLI_ASSOC);
    }

    protected function visitor(): Browser
    {
        return new Browser(Server::instance()->url);
    }

    protected function createUser(string $name): int
    {
        self::db()->execute_query(
            'INSERT INTO users (email, password_hash, display_name) VALUES (?, ?, ?)',
            [$name . '@example.com', password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]), $name]
        );
        return (int) self::db()->insert_id;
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
        self::db()->execute_query(
            'INSERT INTO sessions (fk_user, nom, hash, `public`) VALUES (?, ?, ?, ?)',
            [$userId, 'Ma playlist', $hash, (int) $public]
        );
        $id = (int) self::db()->insert_id;

        $tracks = [];
        foreach (array_values($titles) as $index => $title) {
            self::db()->execute_query(
                'INSERT INTO playlist (title, yt_code, duree, fk_session, `position`) VALUES (?, ?, ?, ?, ?)',
                [$title, 'kDF_OSyIFTU', 60, $id, $index + 1]
            );
            $tracks[] = (int) self::db()->insert_id;
        }
        return ['id' => $id, 'hash' => $hash, 'tracks' => $tracks];
    }

    /** @return list<string> */
    protected static function titles(int $playlistId): array
    {
        return array_column(self::rows('SELECT title FROM playlist WHERE fk_session = ? ORDER BY `position`, id', [$playlistId]), 'title');
    }
}
