<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Browser;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Rester connecté')]
final class RememberTest extends IntegrationTestCase
{
    private function loginRemembered(): Browser
    {
        $browser = $this->visitor();
        $browser->post('login.php', ['email' => 'alice@example.com', 'password' => self::PASSWORD, 'remember' => '1']);
        self::assertArrayHasKey('jukebox_remember', $browser->cookies);
        return $browser;
    }

    /** Ferme l’application, puis la rouvre : seul le cookie « Rester connecté » survit. */
    private function reopen(Browser $browser): Browser
    {
        $reopened = $this->visitor();
        $reopened->cookies = array_intersect_key($browser->cookies, ['jukebox_remember' => true]);
        return $reopened;
    }

    private static function isConnected(Browser $browser): bool
    {
        return str_contains($browser->get('index.php')->body, 'Déconnexion');
    }

    #[TestDox('L’appareil reste connecté après la fin de la session, et sa durée est prolongée')]
    public function testRemembered(): void
    {
        $this->createUser('alice');
        $browser = $this->loginRemembered();
        self::assertSame(hash('sha256', $browser->cookies['jukebox_remember']), self::rows('SELECT token_hash FROM remember_tokens')[0]['token_hash']);
        self::execute('UPDATE remember_tokens SET expires_at = ?', [time() + 60]);

        $browser = $this->reopen($browser);
        self::assertTrue(self::isConnected($browser));
        self::assertGreaterThan(time() + 89 * 86400, (int) self::rows('SELECT expires_at FROM remember_tokens')[0]['expires_at']);
        // La session rouverte permet aussi de modifier des données.
        self::assertSame(302, $browser->post('tr_session.php', ['nom' => 'Rouverte'])->status);
        self::assertCount(1, self::rows('SELECT id FROM sessions'));
    }

    #[TestDox('Sans la case, l’appareil n’est pas retenu')]
    public function testNotRemembered(): void
    {
        $this->createUser('alice');
        $browser = $this->login('alice');
        self::assertArrayNotHasKey('jukebox_remember', $browser->cookies);
        self::assertFalse(self::isConnected($this->reopen($browser)));
        self::assertSame([], self::rows('SELECT * FROM remember_tokens'));
    }

    #[TestDox('Un jeton expiré ou inventé ne connecte pas')]
    public function testInvalidToken(): void
    {
        $this->createUser('alice');
        $browser = $this->loginRemembered();
        $forged = $this->visitor();
        $forged->cookies = ['jukebox_remember' => str_repeat('a', 64)];
        self::assertFalse(self::isConnected($forged));

        self::execute('UPDATE remember_tokens SET expires_at = ?', [time() - 1]);
        self::assertFalse(self::isConnected($this->reopen($browser)));
    }

    #[TestDox('La déconnexion annule le jeton, même recopié')]
    public function testLogout(): void
    {
        $this->createUser('alice');
        $browser = $this->loginRemembered();
        $copy = $this->reopen($browser);
        $browser->post('logout.php');
        self::assertFalse(self::isConnected($copy));
    }

    #[TestDox('Changer de mot de passe garde cet appareil et oublie les autres')]
    public function testPasswordChange(): void
    {
        $this->createUser('alice');
        $phone = $this->loginRemembered();
        $computer = $this->loginRemembered();
        $computer->post('tr_settings.php', ['action' => 'password', 'current_password' => self::PASSWORD, 'password' => 'nouveau-mot-de-passe', 'password_confirmation' => 'nouveau-mot-de-passe']);
        self::assertTrue(self::isConnected($this->reopen($computer)));
        self::assertFalse(self::isConnected($this->reopen($phone)));
    }

    #[TestDox('Un compte désactivé n’est plus reconnu')]
    public function testDisabled(): void
    {
        $alice = $this->createUser('alice');
        $browser = $this->loginRemembered();
        self::execute('INSERT INTO disabled_users (fk_user) VALUES (?)', [$alice]);
        self::assertFalse(self::isConnected($this->reopen($browser)));
    }
}
