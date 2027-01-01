<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Browser;
use Jukebox\Tests\Support\Response;
use Jukebox\Tests\Support\Server;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Page des migrations')]
final class MigratePageTest extends IntegrationTestCase
{
    private const CONFIG = ['ADMIN_EMAIL' => 'chef@example.com', 'ADMIN_PASSWORD' => 'mot-de-passe-du-fichier', 'DB_AUTO_MIGRATE' => '0'];

    protected function setUp(): void
    {
        parent::setUp();
        Server::configure(self::CONFIG);
    }

    protected function tearDown(): void
    {
        migrate_database(self::db());
    }

    /** Remet une migration en attente. Celle-ci est rejouable : SQLite n’ajoute pas deux fois une colonne. */
    private function forgetMigration(): string
    {
        $name = '0007_offline_audio';
        self::execute('DELETE FROM schema_migrations WHERE name = ?', [$name]);
        return $name;
    }

    /** Jeton lu sur la page elle-même : login.php répond 503 pendant une mise à jour. */
    private function send(Browser $browser, array $fields): Response
    {
        self::assertSame(1, preg_match('/name="csrf" value="([^"]+)"/', $browser->get('migrate.php')->body, $matches));
        return $browser->postWithoutCsrf('migrate.php', $fields + ['csrf' => $matches[1]]);
    }

    private function open(): Browser
    {
        $browser = $this->visitor();
        $response = $this->send($browser, ['action' => 'login', 'email' => 'chef@example.com', 'password' => self::CONFIG['ADMIN_PASSWORD']]);
        self::assertSame('migrate.php', $response->location);
        return $browser;
    }

    #[TestDox('Liste et applique les migrations pendant que le site répond 503')]
    public function testMigrate(): void
    {
        $name = $this->forgetMigration();
        self::assertSame(503, $this->visitor()->get('index.php')->status);

        $browser = $this->open();
        $body = $browser->get('migrate.php')->body;
        self::assertStringContainsString('<code>' . $name . '</code> <strong>en attente</strong>', $body);
        self::assertStringContainsString('appliquée le', $body);

        self::assertSame('migrate.php', $this->send($browser, ['action' => 'migrate'])->location);
        $body = $browser->get('migrate.php')->body;
        self::assertStringContainsString('Migrations appliquées : ' . $name, $body);
        self::assertStringContainsString('La base est à jour', $body);
        self::assertSame(200, $this->visitor()->get('index.php')->status);
    }

    #[TestDox('Sans connexion, ne montre rien et ne lance rien')]
    public function testVisitor(): void
    {
        $name = $this->forgetMigration();
        $browser = $this->visitor();
        self::assertStringNotContainsString($name, $browser->get('migrate.php')->body);
        self::assertSame(403, $this->send($browser, ['action' => 'migrate'])->status);
        self::assertArrayNotHasKey($name, applied_migrations(self::db()));
    }

    #[TestDox('Ni jeton CSRF absent, ni simple lien ne lance les migrations')]
    public function testCsrf(): void
    {
        $name = $this->forgetMigration();
        $browser = $this->open();
        self::assertSame(419, $browser->postWithoutCsrf('migrate.php', ['action' => 'migrate'])->status);
        $browser->get('migrate.php?action=migrate');
        self::assertArrayNotHasKey($name, applied_migrations(self::db()));
    }

    #[TestDox('Un administrateur du site n’y a pas accès avec son compte')]
    public function testSiteAdminRefused(): void
    {
        $this->createUser('alice', 'admin');
        $browser = $this->login('alice');
        $response = $this->send($browser, ['action' => 'login', 'email' => 'alice@example.com', 'password' => self::PASSWORD]);
        self::assertStringContainsString('Identifiants incorrects', $response->body);
        self::assertSame(403, $this->send($browser, ['action' => 'migrate'])->status);
    }

    #[TestDox('Fermée si config.php n’a pas d’identifiants, ou un mot de passe trop court')]
    public function testDisabled(): void
    {
        foreach ([[], ['ADMIN_EMAIL' => 'chef@example.com', 'ADMIN_PASSWORD' => 'court']] as $config) {
            Server::configure($config);
            $body = $this->visitor()->get('migrate.php')->body;
            self::assertStringContainsString('Page fermée', $body);
            self::assertStringNotContainsString('<form', $body);
        }
    }

    #[TestDox('Changer le mot de passe dans config.php ferme les sessions, la déconnexion aussi')]
    public function testSessionEnds(): void
    {
        $browser = $this->open();
        Server::configure(['ADMIN_PASSWORD' => 'un-autre-mot-de-passe'] + self::CONFIG);
        self::assertStringContainsString('type="password"', $browser->get('migrate.php')->body);

        Server::configure(self::CONFIG);
        $browser = $this->open();
        $this->send($browser, ['action' => 'logout']);
        self::assertStringContainsString('type="password"', $browser->get('migrate.php')->body);
    }

    #[TestDox('Deviner le mot de passe est limité, comme la connexion')]
    public function testThrottle(): void
    {
        $browser = $this->visitor();
        $login = ['action' => 'login', 'email' => 'chef@example.com', 'password' => 'faux'];
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(200, $this->send($browser, $login)->status);
        }
        self::assertSame(429, $this->send($browser, ['password' => self::CONFIG['ADMIN_PASSWORD']] + $login)->status);
    }
}
