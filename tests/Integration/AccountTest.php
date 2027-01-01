<?php

namespace Jukebox\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Comptes')]
final class AccountTest extends IntegrationTestCase
{
    private const VALID = [
        'display_name' => 'Alice',
        'email' => 'alice@example.com',
        'password' => self::PASSWORD,
        'password_confirmation' => self::PASSWORD,
    ];

    #[TestDox('L’inscription crée le compte, hache le mot de passe et connecte')]
    public function testRegister(): void
    {
        $browser = $this->visitor();
        $response = $browser->post('register.php', self::VALID);

        self::assertSame(302, $response->status);
        self::assertSame('index.php', $response->location);
        $users = self::rows('SELECT * FROM users');
        self::assertCount(1, $users);
        self::assertSame('alice@example.com', $users[0]['email']);
        self::assertTrue(password_verify(self::PASSWORD, $users[0]['password_hash']));
        self::assertStringContainsString('Déconnexion', $browser->get('index.php')->body);
    }

    public static function invalidRegistrations(): array
    {
        return [
            'nom vide' => [['display_name' => ' '], 'Indique un nom'],
            'e-mail invalide' => [['email' => 'alice'], 'adresse e-mail valide'],
            'mot de passe trop court' => [['password' => 'court', 'password_confirmation' => 'court'], 'au moins 12 caractères'],
            'confirmation différente' => [['password_confirmation' => 'autre-mot-de-passe'], 'ne correspondent pas'],
        ];
    }

    #[DataProvider('invalidRegistrations')]
    #[TestDox('L’inscription est refusée : $_dataName')]
    public function testInvalidRegistration(array $changes, string $message): void
    {
        $response = $this->visitor()->post('register.php', array_merge(self::VALID, $changes));

        self::assertSame(200, $response->status);
        self::assertStringContainsString($message, $response->body);
        self::assertSame([], self::rows('SELECT id FROM users'));
    }

    #[TestDox('Une adresse e-mail ne sert qu’une fois, quelle que soit la casse')]
    public function testDuplicateEmail(): void
    {
        $this->createUser('alice');
        $response = $this->visitor()->post('register.php', array_merge(self::VALID, ['email' => 'ALICE@example.com']));

        self::assertStringContainsString('Un compte existe déjà', $response->body);
        self::assertCount(1, self::rows('SELECT id FROM users'));
    }

    #[TestDox('La connexion change l’identifiant de session')]
    public function testLoginRegeneratesSession(): void
    {
        $this->createUser('alice');
        $browser = $this->visitor();
        $browser->get('login.php');
        $before = $browser->cookies['PHPSESSID'];
        $response = $browser->post('login.php', ['email' => 'alice@example.com', 'password' => self::PASSWORD]);

        self::assertSame('index.php', $response->location);
        self::assertNotSame($before, $browser->cookies['PHPSESSID']);
    }

    #[TestDox('Un mauvais mot de passe et un compte inconnu donnent le même message')]
    public function testLoginFailure(): void
    {
        $this->createUser('alice');
        foreach (['alice@example.com', 'inconnu@example.com'] as $email) {
            $browser = $this->visitor();
            $response = $browser->post('login.php', ['email' => $email, 'password' => 'mauvais-mot-de-passe']);

            self::assertStringContainsString('Adresse e-mail ou mot de passe incorrect.', $response->body);
            self::assertStringNotContainsString('Déconnexion', $browser->get('index.php')->body);
        }
    }

    private function tryLogin(string $email, string $password = 'mauvais-mot-de-passe'): int
    {
        return $this->visitor()->post('login.php', ['email' => $email, 'password' => $password])->status;
    }

    #[TestDox('Après 5 échecs, même le bon mot de passe est refusé, puis accepté 15 minutes plus tard')]
    public function testAccountLimit(): void
    {
        $this->createUser('alice');
        $this->createUser('bob');
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(200, $this->tryLogin('alice@example.com'));
        }
        self::assertSame(429, $this->tryLogin('ALICE@example.com', self::PASSWORD));
        self::assertSame(302, $this->tryLogin('bob@example.com', self::PASSWORD));

        self::execute('UPDATE login_attempts SET attempted_at = attempted_at - 900');
        self::assertSame(302, $this->tryLogin('alice@example.com', self::PASSWORD));
    }

    #[TestDox('Une connexion réussie remet le compteur à zéro')]
    public function testSuccessResetsLimit(): void
    {
        $this->createUser('alice');
        for ($i = 0; $i < 4; $i++) {
            $this->tryLogin('alice@example.com');
        }
        self::assertSame(302, $this->tryLogin('alice@example.com', self::PASSWORD));
        self::assertSame([], self::rows('SELECT id FROM login_attempts'));
    }

    #[TestDox('Une même IP est bloquée après 20 échecs sur des adresses différentes')]
    public function testIpLimit(): void
    {
        for ($i = 0; $i < 20; $i++) {
            self::assertSame(200, $this->tryLogin("inconnu$i@example.com"));
        }
        self::assertSame(429, $this->tryLogin('autre@example.com'));
    }

    #[TestDox('La connexion renforce un ancien hash')]
    public function testRehash(): void
    {
        $this->createUser('alice');
        self::execute('UPDATE users SET password_hash = ?', [password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4])]);
        $this->login('alice');

        $hash = self::rows('SELECT password_hash FROM users')[0]['password_hash'];
        self::assertFalse(password_needs_rehash($hash, PASSWORD_DEFAULT));
        self::assertTrue(password_verify(self::PASSWORD, $hash));
    }

    #[TestDox('Un compte inconnu ne répond pas plus vite qu’un mauvais mot de passe')]
    public function testLoginTiming(): void
    {
        $this->createUser('alice');
        $fastest = ['alice@example.com' => INF, 'inconnu@example.com' => INF];
        for ($i = 0; $i < 3; $i++) {
            foreach (array_keys($fastest) as $email) {
                $start = microtime(true);
                $this->tryLogin($email);
                $fastest[$email] = min($fastest[$email], microtime(true) - $start);
            }
        }
        // Marge large : sans hachage factice, l’écart est d’un facteur 10 ou plus.
        self::assertGreaterThan($fastest['alice@example.com'] / 2, $fastest['inconnu@example.com']);
    }

    #[TestDox('La déconnexion ferme la session')]
    public function testLogout(): void
    {
        $this->createUser('alice');
        $browser = $this->login('alice');
        $session = $browser->cookies;

        self::assertSame('index.php', $browser->post('logout.php')->location);
        $browser->cookies = $session;
        self::assertStringNotContainsString('Déconnexion', $browser->get('index.php')->body);
    }
}
