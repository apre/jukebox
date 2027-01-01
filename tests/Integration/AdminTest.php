<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Administration')]
final class AdminTest extends IntegrationTestCase
{
    /** @return array{code: int, out: string, err: string} */
    private function admin(array $args, string $input = ''): array
    {
        self::db();
        $process = proc_open(
            [PHP_BINARY, '-d', 'error_reporting=-1', dirname(__DIR__, 2) . '/bin/admin.php', ...$args],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            null,
            Server::environment()
        );
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        $result = ['code' => proc_close($process), 'out' => $out, 'err' => $err];
        self::assertDoesNotMatchRegularExpression('/(Fatal error|Warning|Notice|Deprecated):/', $out . $err);
        return $result;
    }

    private function succeed(array $args, string $input = ''): string
    {
        $result = $this->admin($args, $input);
        self::assertSame('', $result['err']);
        self::assertSame(0, $result['code']);
        return $result['out'];
    }

    private function json(string ...$args): array
    {
        return json_decode($this->succeed([...$args, '--json']), true, 512, JSON_THROW_ON_ERROR);
    }

    #[TestDox('Liste, filtre et détaille les comptes')]
    public function testUsers(): void
    {
        $alice = $this->createUser('alice');
        $this->createUser('bob_b');
        $this->createPlaylist($alice, false, ['Un', 'Deux']);

        $users = $this->json('users');
        self::assertSame(['alice@example.com', 'bob_b@example.com'], array_column($users, 'email'));
        self::assertSame([1, 2], [$users[0]['playlists'], $users[0]['tracks']]);
        self::assertArrayNotHasKey('password_hash', $users[0]);
        self::assertSame(['bob_b'], array_column($this->json('users', '--search=B_B'), 'display_name'));
        self::assertSame([], $this->json('users', '--search=%'));
        self::assertStringContainsString('alice@example.com', $this->succeed(['users']));
        self::assertStringContainsString('Ma playlist', $this->succeed(['user', 'ALICE@example.com']));
        self::assertSame($alice, $this->json('user', (string) $alice)['user']['id']);
    }

    #[TestDox('Désactiver coupe la session et la connexion, réactiver les rétablit')]
    public function testDisable(): void
    {
        $alice = $this->createUser('alice');
        $this->createPlaylist($alice, true);
        $browser = $this->login('alice');

        self::assertStringContainsString('toujours visibles : 1', $this->succeed(['user:disable', 'alice@example.com']));
        self::assertStringNotContainsString('Déconnexion', $browser->get('index.php')->body);
        $credentials = ['email' => 'alice@example.com', 'password' => self::PASSWORD];
        $response = $this->visitor()->post('login.php', $credentials);
        self::assertSame(200, $response->status);
        self::assertStringContainsString('Ce compte est désactivé.', $response->body);
        $response = $this->visitor()->post('login.php', ['password' => 'mauvais-mot-de-passe'] + $credentials);
        self::assertStringNotContainsString('désactivé', $response->body);
        self::assertCount(1, $this->json('users', '--disabled'));
        self::assertStringContainsString('déjà désactivé', $this->succeed(['user:disable', 'alice@example.com']));

        $this->succeed(['user:enable', 'alice@example.com']);
        $this->login('alice');
    }

    #[TestDox('Supprime un compte et ses données, sans toucher aux autres')]
    public function testDeleteUser(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $this->createPlaylist($alice, false, ['Un']);
        $kept = $this->createPlaylist($bob, false, ['Deux']);

        $refused = $this->admin(['user:delete', 'alice@example.com']);
        self::assertSame(1, $refused['code']);
        self::assertStringContainsString('--yes', $refused['err']);
        self::assertCount(2, self::rows('SELECT id FROM users'));

        $this->succeed(['user:delete', 'alice@example.com', '--yes']);
        self::assertSame(['bob@example.com'], array_column(self::rows('SELECT email FROM users'), 'email'));
        self::assertSame([$kept['id']], array_map('intval', array_column(self::rows('SELECT id FROM sessions'), 'id')));
        self::assertSame(['Deux'], array_column(self::rows('SELECT title FROM playlist'), 'title'));
    }

    #[TestDox('Crée un compte utilisable et refuse un doublon')]
    public function testCreateUser(): void
    {
        $this->succeed(['user:create', 'Alice@example.com', 'Alice', '--stdin'], self::PASSWORD . "\n");
        $this->login('alice');
        self::assertStringContainsString('existe déjà', $this->admin(['user:create', 'alice@example.com', 'Alice'])['err']);
        self::assertStringContainsString('12 caractères', $this->admin(['user:create', 'bob@example.com', 'Bob', '--stdin'], "court\n")['err']);
    }

    #[TestDox('Le mot de passe généré remplace l’ancien et lève le blocage')]
    public function testPassword(): void
    {
        $this->createUser('alice');
        for ($i = 0; $i < 5; $i++) {
            $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => 'mauvais-mot-de-passe']);
        }
        $out = $this->succeed(['user:password', 'alice@example.com', '--yes']);
        self::assertSame(1, preg_match('/une seule fois : (\S{20})$/m', $out, $matches));
        $response = $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => $matches[1]]);
        self::assertSame('index.php', $response->location);
    }

    #[TestDox('Le mot de passe choisi est lu sur l’entrée standard ; --prompt exige un terminal')]
    public function testChosenPassword(): void
    {
        $this->createUser('alice');
        $this->succeed(['user:password', 'alice@example.com', '--stdin'], "un-autre-mot-de-passe\n");
        self::assertStringContainsString('sans terminal', $this->admin(['user:password', 'alice@example.com', '--prompt'])['err']);
        self::assertSame(2, $this->admin(['user:password', 'alice@example.com', '--prompt', '--stdin'])['code']);
        $response = $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => 'un-autre-mot-de-passe']);
        self::assertSame('index.php', $response->location);
    }

    #[TestDox('Liste les playlists avec leur propriétaire, change leur visibilité, les transfère et les supprime')]
    public function testPlaylists(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $playlist = $this->createPlaylist($alice, false, ['Un', 'Deux']);
        $id = (string) $playlist['id'];

        $listed = $this->json('playlists');
        self::assertSame(['alice@example.com', 2, 120, false], [$listed[0]['user_email'], $listed[0]['tracks'], $listed[0]['seconds'], $listed[0]['public']]);
        self::assertStringContainsString('alice (alice@example.com)', $this->succeed(['playlists']));
        self::assertSame(['Un', 'Deux'], array_column($this->json('playlist', $playlist['hash'])['tracks'], 'title'));

        $this->succeed(['playlist:public', $id]);
        self::assertCount(1, $this->json('playlists', '--public'));
        $this->succeed(['playlist:private', $id]);
        self::assertSame([], $this->json('playlists', '--public'));

        $this->succeed(['playlist:transfer', $id, 'bob@example.com', '--yes']);
        self::assertSame([], $this->json('playlists', '--user=alice@example.com'));
        self::assertCount(1, $this->json('playlists', '--user=' . $bob));

        $this->succeed(['playlist:delete', $id, '--yes']);
        self::assertSame([], self::rows('SELECT id FROM playlist'));
        self::assertSame([], self::rows('SELECT id FROM sessions'));
    }

    #[TestDox('Calcule les statistiques')]
    public function testStats(): void
    {
        $alice = $this->createUser('alice');
        $this->createUser('bob');
        $this->createPlaylist($alice, true, ['Un']);
        $this->createPlaylist($alice, false, ['Un']);
        $this->createPlaylist($alice);

        self::execute("INSERT INTO audio_files (id, fk_user, yt_code, status, size, updated_at) VALUES ('a', ?, 'kDF_OSyIFTU', 'ready', 2097152, 1)", [$alice]);

        $stats = $this->json('stats');
        self::assertSame([1, 2097152, 1], [$stats['audio']['files'], $stats['audio']['size'], $stats['audio']['users']]);
        self::assertSame([['email' => 'alice@example.com', 'files' => 1, 'size' => 2097152]], $stats['top_audio']);
        self::assertStringContainsString('2,0 Mo', $this->succeed(['users']));
        self::assertStringContainsString('1 fichier(s), 2,0 Mo sur', $this->succeed(['user', 'alice@example.com']));
        self::assertSame(['users' => 2, 'sessions' => 3, 'playlist' => 2, 'login_attempts' => 0, 'disabled_users' => 0], $stats['rows']);
        self::assertSame([1, 1, 1, 1, 120, 2], [
            $stats['users_without_playlist'], $stats['playlists_public'], $stats['playlists_empty'],
            $stats['videos_distinct'], $stats['total_seconds'], $stats['users_last_7_days'],
        ]);
        self::assertSame(2, (int) $stats['top_videos'][0]['playlists']);
        self::assertGreaterThan(0, $stats['size_bytes']);
        self::assertStringContainsString('alice@example.com', $this->succeed(['stats']));
    }

    #[TestDox('Montre et lève les blocages de connexion')]
    public function testLogins(): void
    {
        $this->createUser('alice');
        for ($i = 0; $i < 5; $i++) {
            $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => 'mauvais-mot-de-passe']);
        }
        $this->visitor()->post('login.php', ['email' => 'inconnu@example.com', 'password' => 'mauvais-mot-de-passe']);

        $logins = array_column($this->json('logins'), null, 'email');
        self::assertSame([5, true], [$logins['alice@example.com']['failures'], $logins['alice@example.com']['blocked']]);
        self::assertSame([1, false], [$logins['']['failures'], $logins['']['blocked']]);

        $this->succeed(['logins:clear', 'alice@example.com']);
        $this->login('alice');
        $this->succeed(['logins:clear', '127.0.0.1']);
        self::assertSame([], $this->json('logins'));
        self::assertSame(1, $this->admin(['logins:clear', 'nimporte'])['code']);
    }

    #[TestDox('Le contrôle signale une incohérence par son code de sortie')]
    public function testCheck(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), false, ['Un', 'Deux']);
        $this->succeed(['check']);

        self::execute('UPDATE playlist SET `position` = 1');
        $result = $this->admin(['check', '--json']);
        self::assertSame(1, $result['code']);
        $problems = array_values(array_filter(json_decode($result['out'], true), static fn (array $row): bool => $row['count'] > 0));
        self::assertSame([[$playlist['tracks'][1]]], array_column($problems, 'ids'));
    }

    #[TestDox('La sauvegarde SQLite est complète, privée et n’écrase rien')]
    public function testBackup(): void
    {
        $this->createUser('alice');
        $path = sys_get_temp_dir() . '/jukebox-backup-' . bin2hex(random_bytes(6)) . '.sqlite';
        try {
            $result = $this->admin(['backup', $path]);
            if (getenv('TEST_DB_DRIVER') === 'mysql') {
                self::assertSame(1, $result['code']);
                self::assertStringContainsString('mariadb-dump', $result['err']);
                return;
            }
            self::assertSame(0, $result['code'], $result['err']);
            self::assertSame(0600, fileperms($path) & 0777);
            $copy = new \PDO('sqlite:' . $path);
            self::assertSame('alice@example.com', $copy->query('SELECT email FROM users')->fetchColumn());
            self::assertStringContainsString('existe déjà', $this->admin(['backup', $path])['err']);
        } finally {
            @unlink($path);
        }
    }

    #[TestDox('Un nom piégé ne pilote pas le terminal')]
    public function testEscapesTerminal(): void
    {
        $this->createUser('alice');
        self::execute('UPDATE users SET display_name = ?', ["\e[2JPiège\nligne"]);
        $out = $this->succeed(['users']);
        self::assertStringNotContainsString("\e", $out);
        self::assertStringContainsString('Piège ligne', $out);
    }

    #[TestDox('Donne et retire les droits d’administration, et signale le dernier retrait')]
    public function testRoles(): void
    {
        $this->createUser('alice');
        self::assertStringContainsString('administre maintenant', $this->succeed(['user:promote', 'alice@example.com']));
        self::assertSame('admin', $this->json('users')[0]['role']);
        self::assertStringContainsString('plus aucun administrateur', $this->succeed(['user:demote', 'alice@example.com']));
        self::assertSame('user', $this->json('users')[0]['role']);
    }

    #[TestDox('Ouvre et ferme les inscriptions')]
    public function testRegistration(): void
    {
        $this->succeed(['registration:close']);
        self::assertFalse($this->json('stats')['registration_open']);
        $this->succeed(['registration:open']);
        self::assertTrue($this->json('stats')['registration_open']);
    }

    #[TestDox('La base de test est à jour, et migrer une seconde fois ne fait rien')]
    public function testMigrate(): void
    {
        self::assertStringContainsString('déjà à jour', $this->succeed(['migrate']));
        foreach ($this->json('migrate:status') as $migration) {
            self::assertNotNull($migration['applied_at']);
        }
    }

    public static function misuses(): array
    {
        return [
            'commande inconnue' => [['inconnue'], 2],
            'argument manquant' => [['user:delete'], 2],
            'argument en trop' => [['users', 'alice'], 2],
            'option inconnue' => [['users', '--yes'], 2],
            'option sans valeur' => [['users', '--search'], 2],
            'valeur inattendue' => [['users', '--json=1'], 2],
            'compte inconnu' => [['user', 'inconnu@example.com'], 1],
            'playlist inconnue' => [['playlist', '999999'], 1],
        ];
    }

    #[DataProvider('misuses')]
    #[TestDox('Refuse : $_dataName')]
    public function testMisuse(array $args, int $code): void
    {
        $result = $this->admin($args);
        self::assertSame($code, $result['code']);
        self::assertSame('', $result['out']);
        self::assertNotSame('', $result['err']);
    }

    #[TestDox('L’aide décrit toutes les commandes, qui existent toutes')]
    public function testHelp(): void
    {
        $help = $this->succeed([]);
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/admin.php');
        self::assertSame(27, preg_match_all('/^  ([a-z]+(?::[a-z]+)?)(?= )/m', $help, $matches));
        foreach ($matches[1] as $name) {
            self::assertStringContainsString('function cmd_' . str_replace(':', '_', $name) . '(', $source);
            self::assertStringContainsString('Usage : bin/admin ' . $name, $this->succeed([$name, '--help']));
        }
    }
}
