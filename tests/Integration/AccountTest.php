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
