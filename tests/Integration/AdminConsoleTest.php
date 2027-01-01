<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Browser;
use Jukebox\Tests\Support\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Console d’administration web')]
final class AdminConsoleTest extends IntegrationTestCase
{
    private Browser $admin;
    private int $adminId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminId = $this->createUser('chef', 'admin');
        $this->admin = $this->login('chef');
    }

    private function act(string $action, int $id, array $fields = []): string
    {
        $response = $this->admin->post('tr_admin.php', ['action' => $action, 'id' => $id] + $fields);
        self::assertSame(302, $response->status);
        return $this->admin->get($response->location)->body;
    }

    private static function generatedPassword(string $body): string
    {
        self::assertSame(1, preg_match('/une seule fois : ([\w-]{20})</', $body, $matches));
        return $matches[1];
    }

    private static function role(int $id): string
    {
        return self::rows('SELECT role FROM users WHERE id = ?', [$id])[0]['role'];
    }

    #[TestDox('Réservée à l’administration, en lecture comme en écriture')]
    public function testAccess(): void
    {
        $alice = $this->createUser('alice');
        $browser = $this->login('alice');
        self::assertSame(403, $browser->get('admin.php')->status);
        self::assertSame(403, $browser->post('tr_admin.php', ['action' => 'promote', 'id' => $alice])->status);
        self::assertSame('user', self::role($alice));
        self::assertStringNotContainsString('admin.php', $browser->get('index.php')->body);

        self::assertSame('login.php', $this->visitor()->get('admin.php')->location);
        self::assertSame('login.php', $this->visitor()->post('tr_admin.php', ['action' => 'promote', 'id' => $alice])->location);
    }

    #[TestDox('Refuse un lien (GET) et un formulaire sans jeton CSRF')]
    public function testCsrf(): void
    {
        $alice = $this->createUser('alice');
        self::assertSame(405, $this->admin->get('tr_admin.php')->status);
        self::assertSame(419, $this->admin->postWithoutCsrf('tr_admin.php', ['action' => 'promote', 'id' => $alice])->status);
        self::assertSame('user', self::role($alice));
    }

    #[TestDox('Retirer les droits agit dès la page suivante')]
    public function testDemotedLosesAccess(): void
    {
        $second = $this->createUser('second', 'admin');
        $browser = $this->login('second');
        self::assertSame(200, $browser->get('admin.php')->status);
        $this->act('demote', $second);
        self::assertSame(403, $browser->get('admin.php')->status);
    }

    #[TestDox('Crée un compte dont le mot de passe généré n’est affiché qu’une fois')]
    public function testCreate(): void
    {
        $body = $this->act('create', 0, ['display_name' => 'Alice', 'email' => 'Alice@example.com', 'role' => 'user']);
        $password = self::generatedPassword($body);
        self::assertStringNotContainsString($password, $this->admin->get('admin.php')->body);

        $response = $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => $password]);
        self::assertSame('index.php', $response->location);
    }

    public static function invalidAccounts(): array
    {
        return [
            'adresse invalide' => [['email' => 'alice'], 'adresse e-mail valide'],
            'adresse déjà prise' => [['email' => 'chef@example.com'], 'existe déjà'],
            'nom vide' => [['display_name' => ''], 'Indique un nom'],
            'rôle inventé' => [['role' => 'dieu'], 'Rôle inconnu'],
        ];
    }

    #[DataProvider('invalidAccounts')]
    #[TestDox('Refuse de créer un compte : $_dataName')]
    public function testInvalidCreate(array $changes, string $message): void
    {
        $body = $this->act('create', 0, $changes + ['display_name' => 'Alice', 'email' => 'alice@example.com', 'role' => 'user']);
        self::assertStringContainsString($message, $body);
        self::assertCount(1, self::rows('SELECT id FROM users'));
    }

    #[TestDox('Désactive, réactive, et remplace un mot de passe')]
    public function testManage(): void
    {
        $alice = $this->createUser('alice');
        $browser = $this->login('alice');
        $this->act('disable', $alice);
        self::assertStringNotContainsString('Déconnexion', $browser->get('index.php')->body);
        $this->act('enable', $alice);
        $this->login('alice');

        $password = self::generatedPassword($this->act('password', $alice));
        $response = $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => self::PASSWORD]);
        self::assertSame(200, $response->status);
        $response = $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => $password]);
        self::assertSame('index.php', $response->location);
    }

    #[TestDox('Envoie un nouveau mot de passe utilisable, sans le montrer à l’administration')]
    public function testEmailPassword(): void
    {
        $alice = $this->createUser('alice');
        Server::configure(['MAIL_FROM' => 'jukebox@example.com']);
        Server::instance()->resetMail();
        $body = $this->act('password_email', $alice);
        self::assertStringContainsString('envoyé à alice@example.com', $body);
        self::assertStringNotContainsString('une seule fois :', $body);

        [$headers, $content] = preg_split('/\R\R/', Server::instance()->mail(), 2);
        self::assertMatchesRegularExpression('/^To: alice@example\.com\r?$/m', $headers);
        self::assertMatchesRegularExpression('/^From: Jukebox <jukebox@example\.com>\r?$/m', $headers);
        $text = (string) base64_decode($content);
        self::assertStringContainsString(Server::instance()->url . '/login.php', $text);
        self::assertSame(1, preg_match('/mot de passe : ([\w-]{20})$/m', $text, $matches));
        self::assertStringNotContainsString($matches[1], $body);

        $response = $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => $matches[1]]);
        self::assertSame('index.php', $response->location);
        self::assertSame(200, $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => self::PASSWORD])->status);
    }

    #[TestDox('Si l’e-mail ne part pas, montre le nouveau mot de passe à l’administration')]
    public function testEmailFailure(): void
    {
        $alice = $this->createUser('alice');
        Server::configure(['MAIL_FROM' => 'jukebox@example.com']);
        Server::instance()->resetMail(true);
        $body = $this->act('password_email', $alice);
        self::assertStringContainsString('n’est pas parti', $body);
        $response = $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => self::generatedPassword($body)]);
        self::assertSame('index.php', $response->location);
    }

    #[TestDox('Sans MAIL_FROM, l’envoi est refusé et le mot de passe ne change pas')]
    public function testEmailDisabled(): void
    {
        $alice = $this->createUser('alice');
        self::assertStringNotContainsString('password_email', $this->admin->get('admin.php')->body);
        self::assertStringContainsString('n’a pas changé', $this->act('password_email', $alice));
        $this->login('alice');
    }

    #[TestDox('Ne supprime un compte que si son adresse est retapée')]
    public function testDelete(): void
    {
        $alice = $this->createUser('alice');
        $this->createPlaylist($alice, false, ['Un']);
        $this->act('delete', $alice, ['confirm_email' => 'bob@example.com']);
        self::assertCount(2, self::rows('SELECT id FROM users'));

        $this->act('delete', $alice, ['confirm_email' => 'alice@example.com']);
        self::assertSame(['chef'], array_column(self::rows('SELECT display_name FROM users'), 'display_name'));
        self::assertSame([], self::rows('SELECT id FROM playlist'));
    }

    #[TestDox('On ne peut ni se supprimer, ni se désactiver, ni se rétrograder')]
    public function testCannotActOnSelf(): void
    {
        foreach (['delete', 'disable', 'demote', 'password', 'password_email'] as $action) {
            self::assertStringContainsString('ton propre compte', $this->act($action, $this->adminId, ['confirm_email' => 'chef@example.com']));
        }
        self::assertSame('admin', self::role($this->adminId));
        self::assertSame([], self::rows('SELECT fk_user FROM disabled_users'));
        $this->login('chef');
    }

    #[TestDox('Fermer les inscriptions bloque l’inscription, pas la création par l’administration')]
    public function testRegistration(): void
    {
        $form = ['display_name' => 'Bob', 'email' => 'bob@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->act('registration', 0, ['open' => '0']);
        self::assertSame(403, $this->visitor()->post('register.php', $form)->status);
        self::assertStringNotContainsString('register.php', $this->visitor()->get('index.php')->body);
        self::assertStringNotContainsString('register.php', $this->visitor()->get('login.php')->body);
        $this->act('create', 0, ['display_name' => 'Alice', 'email' => 'alice@example.com', 'role' => 'user']);
        self::assertCount(2, self::rows('SELECT id FROM users'));

        $this->act('registration', 0, ['open' => '1']);
        self::assertSame('index.php', $this->visitor()->post('register.php', $form)->location);
    }

    #[TestDox('Montre la place des fichiers audio, au total et par compte')]
    public function testStorage(): void
    {
        self::assertStringContainsString('Aucun fichier.', $this->admin->get('admin.php')->body);
        Server::configure(['OFFLINE_AUDIO' => '1', 'AUDIO_QUOTA_MB' => '100']);
        $sizes = ['alice' => [10, 15], 'bob' => [50], 'zoe' => []];
        foreach ($sizes as $name => $files) {
            $id = $this->createUser($name);
            foreach ($files as $i => $size) {
                self::execute("INSERT INTO audio_files (id, fk_user, yt_code, status, size, updated_at) VALUES (?, ?, ?, 'ready', ?, 1)", ["$name-$i", $id, "code-$i", $size * 1024 * 1024]);
            }
        }
        // Demandé, sans fichier : ne compte pas.
        self::execute("INSERT INTO audio_files (id, fk_user, yt_code, updated_at) VALUES ('attente', ?, 'attente', 1)", [$id]);

        $body = $this->admin->get('admin.php?filter=audio')->body;
        self::assertStringContainsString('<strong>75,0 Mo</strong> : 3 fichiers, 2 comptes', $body);
        self::assertStringContainsString('Audio : 2 fichiers · 25,0 Mo sur 100,0 Mo (25 %)', $body);
        self::assertLessThan(strpos($body, 'alice@example.com'), strpos($body, 'bob@example.com'));
        self::assertStringNotContainsString('zoe@example.com', $body);
        Server::configure([]);
    }

    #[TestDox('Montre, publie, transfère et supprime les playlists de tous les comptes')]
    public function testPlaylists(): void
    {
        $alice = $this->createUser('alice');
        $this->createUser('bob');
        $id = $this->createPlaylist($alice, false, ['Un', '<b>Deux</b>'])['id'];
        $kept = $this->createPlaylist($alice, false, ['Trois'])['id'];
        self::execute("UPDATE sessions SET nom = '<i>Rock</i>' WHERE id = ?", [$id]);
        $playlist = static fn (): array => self::rows('SELECT fk_user, `public` FROM sessions WHERE id = ?', [$id])[0];

        self::assertSame('login.php', $this->visitor()->get('admin_playlists.php')->location);
        $browser = $this->login('alice');
        self::assertSame(403, $browser->get('admin_playlists.php')->status);
        self::assertSame(403, $browser->post('tr_admin.php', ['action' => 'playlist_delete', 'id' => $id])->status);

        $body = $this->admin->get('admin_playlists.php')->body;
        self::assertStringContainsString('&lt;i&gt;Rock', $body);
        self::assertStringNotContainsString('<i>Rock', $body);
        self::assertStringContainsString('Ma playlist', $body);
        self::assertStringNotContainsString('Ma playlist', $this->admin->get('admin_playlists.php?q=ROCK')->body);
        self::assertStringContainsString('Aucune playlist', $this->admin->get('admin_playlists.php?filter=public')->body);
        $detail = $this->admin->get('admin_playlists.php?playlist=' . $id)->body;
        self::assertStringContainsString('&lt;b&gt;Deux', $detail);
        self::assertStringNotContainsString('Trois', $detail);

        $this->act('playlist_public', $id);
        self::assertSame(1, (int) $playlist()['public']);
        $this->act('playlist_private', $id);
        self::assertSame(0, (int) $playlist()['public']);

        self::assertStringContainsString('Aucun compte', $this->act('playlist_transfer', $id, ['email' => 'personne@example.com']));
        self::assertSame($alice, (int) $playlist()['fk_user']);
        $this->act('playlist_transfer', $id, ['email' => 'BOB@example.com']);
        self::assertNotSame($alice, (int) $playlist()['fk_user']);
        self::assertStringNotContainsString('Rock', $this->admin->get('admin_playlists.php?user=' . $alice)->body);

        $body = $this->act('playlist_delete', $id, ['playlist' => $id]);
        self::assertStringContainsString('est supprimée', $body);
        self::assertStringContainsString('Ma playlist', $body);
        self::assertSame([$kept], array_map('intval', array_column(self::rows('SELECT id FROM sessions'), 'id')));
        self::assertSame(['Trois'], array_column(self::rows('SELECT title FROM playlist'), 'title'));
        self::assertStringContainsString('n’existe plus', $this->act('playlist_delete', $id));
    }

    #[TestDox('Montre et lève les blocages de connexion, par compte, par IP ou tous')]
    public function testLogins(): void
    {
        $this->createUser('alice');
        $insert = static function (string $ip, string $email, int $count): void {
            for ($i = 0; $i < $count; $i++) {
                self::execute('INSERT INTO login_attempts (ip, email_hash, attempted_at) VALUES (?, ?, ?)', [$ip, hash('sha256', $email), time()]);
            }
        };
        $left = static fn (): int => (int) self::rows('SELECT COUNT(*) AS n FROM login_attempts')[0]['n'];
        self::assertStringContainsString('Aucun échec récent', $this->admin->get('admin.php')->body);

        $insert('192.0.2.1', 'inconnu@example.com', 1);
        self::assertStringNotContainsString('>Bloqué<', $this->admin->get('admin.php')->body);
        $insert('127.0.0.1', 'alice@example.com', 5);
        $body = $this->admin->get('admin.php')->body;
        self::assertStringContainsString('>Bloqué<', $body);
        self::assertStringContainsString('Compte inconnu', $body);

        $this->act('logins_clear', 0, ['target' => 'alice@example.com']);
        self::assertSame(1, $left());
        $this->login('alice');
        self::assertStringContainsString('ni une IP', $this->act('logins_clear', 0, ['target' => 'nimporte']));
        self::assertSame(1, $left());
        $this->act('logins_clear', 0, ['target' => '192.0.2.1']);
        self::assertSame(0, $left());

        $insert('192.0.2.1', 'inconnu@example.com', 2);
        $this->act('logins_clear', 0);
        self::assertSame(0, $left());
    }

    #[TestDox('Autorise et interdit l’audio, aussi pour son propre compte')]
    public function testAudio(): void
    {
        $alice = $this->createUser('alice');
        foreach (['alice' => $alice, 'chef' => $this->adminId] as $name => $id) {
            $allowed = function () use ($id) {
                return (int) self::rows('SELECT offline_audio FROM users WHERE id = ?', [$id])[0]['offline_audio'];
            };
            self::assertStringContainsString('OFFLINE_AUDIO dans config.php', $this->act('audio_allow', $id));
            self::assertSame(1, $allowed(), $name);
            Server::configure(['OFFLINE_AUDIO' => '1']);
            self::assertStringNotContainsString('OFFLINE_AUDIO', $this->act('audio_allow', $id));
            self::assertStringContainsString('Interdire l’audio', $this->admin->get('admin.php?q=' . $name)->body);
            $this->act('audio_deny', $id);
            self::assertSame(0, $allowed(), $name);
            self::assertStringContainsString('Autoriser l’audio', $this->admin->get('admin.php?q=' . $name)->body);
            Server::configure([]);
        }
    }

    #[TestDox('Cherche, filtre et pagine les comptes, sans interpréter le HTML')]
    public function testList(): void
    {
        for ($i = 1; $i <= 26; $i++) {
            $this->createUser(sprintf('membre%02d', $i));
        }
        self::execute("UPDATE users SET display_name = '<b>piège</b>' WHERE email = 'membre26@example.com'");

        $first = $this->admin->get('admin.php')->body;
        self::assertStringContainsString('Page 1 sur 2', $first);
        self::assertStringContainsString('&lt;b&gt;piège', $first);
        self::assertStringNotContainsString('<b>piège', $first);
        self::assertStringNotContainsString('membre01@example.com', $first);
        self::assertStringContainsString('membre01@example.com', $this->admin->get('admin.php?page=99')->body);

        $found = $this->admin->get('admin.php?q=MEMBRE07')->body;
        self::assertStringContainsString('membre07@example.com', $found);
        self::assertStringNotContainsString('membre08@example.com', $found);
        self::assertStringContainsString('Aucun compte', $this->admin->get('admin.php?q=%25&filter=disabled')->body);
        self::assertStringNotContainsString('membre', $this->admin->get('admin.php?filter=admin')->body);
    }
}
