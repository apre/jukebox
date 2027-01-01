<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Server;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Administrateur initial')]
final class SeedTest extends IntegrationTestCase
{
    private const CONFIG = ['ADMIN_EMAIL' => 'Chef@example.com', 'ADMIN_PASSWORD' => self::PASSWORD, 'ADMIN_NAME' => 'Chef'];

    /** @return list<string> */
    private static function admins(): array
    {
        return array_column(self::rows("SELECT email FROM users WHERE role = 'admin' ORDER BY id"), 'email');
    }

    #[TestDox('La première connexion crée l’administrateur de la configuration')]
    public function testFirstLogin(): void
    {
        Server::configure(self::CONFIG);
        $browser = $this->login('chef');

        self::assertSame(['chef@example.com'], self::admins());
        self::assertSame(200, $browser->get('admin.php')->status);
    }

    #[TestDox('Un administrateur existant n’est ni doublé ni modifié')]
    public function testOnlyOnce(): void
    {
        $this->createUser('alice', 'admin');
        Server::configure(self::CONFIG);
        $this->login('alice');

        self::assertSame(['alice@example.com'], self::admins());
        self::assertCount(1, self::rows('SELECT id FROM users'));
    }

    #[TestDox('S’inscrire avec l’adresse configurée ne donne pas le compte d’administration')]
    public function testAddressCannotBeTaken(): void
    {
        Server::configure(self::CONFIG);
        $response = $this->visitor()->post('register.php', [
            'display_name' => 'Pirate', 'email' => 'chef@example.com',
            'password' => 'mot-de-passe-pirate', 'password_confirmation' => 'mot-de-passe-pirate',
        ]);

        self::assertStringContainsString('existe déjà', $response->body);
        self::assertSame(['Chef'], array_column(self::rows('SELECT display_name FROM users'), 'display_name'));
    }

    #[TestDox('Un compte déjà inscrit n’est promu que si son mot de passe est celui de la configuration')]
    public function testExistingAccount(): void
    {
        $this->createUser('chef');
        Server::configure(['ADMIN_PASSWORD' => 'un-tout-autre-mot-de-passe'] + self::CONFIG);
        $this->login('chef');
        self::assertSame([], self::admins());
        self::assertStringContainsString('user:promote', $this->serverLog());

        Server::configure(self::CONFIG);
        $this->login('chef');
        self::assertSame(['chef@example.com'], self::admins());
    }

    #[TestDox('Un mot de passe trop court n’empêche pas les autres de se connecter')]
    public function testInvalidConfiguration(): void
    {
        $this->createUser('alice');
        Server::configure(['ADMIN_PASSWORD' => 'court'] + self::CONFIG);
        $this->login('alice');

        self::assertSame([], self::admins());
        self::assertStringContainsString('Administrateur non créé', $this->serverLog());
    }
}
