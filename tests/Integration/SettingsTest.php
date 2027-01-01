<?php

namespace Jukebox\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Réglages du compte')]
final class SettingsTest extends IntegrationTestCase
{
    private static function stored(int $userId): array
    {
        return array_column(self::rows('SELECT name, value FROM user_settings WHERE fk_user = ? ORDER BY name', [$userId]), 'value', 'name');
    }

    #[TestDox('Les préférences suivent le compte sur un autre navigateur, et lui seul')]
    public function testPreferences(): void
    {
        $alice = $this->createUser('alice');
        $this->createUser('bob');
        $choices = ['theme' => 'amber', 'play_mode' => 'random', 'shortcuts' => 'off', 'crt' => 'off'];
        $this->login('alice')->post('tr_settings.php', ['action' => 'preferences'] + $choices);

        self::assertEquals($choices, self::stored($alice));
        $body = $this->login('alice')->get('index.php')->body;
        self::assertStringContainsString('data-theme="amber" data-play-mode="random" data-shortcuts="off" data-crt="off" class="ascii"', $body);
        foreach ([$this->login('bob'), $this->visitor()] as $browser) {
            self::assertStringContainsString('<html lang="fr" data-theme="auto"', $browser->get('index.php')->body);
        }
    }

    #[TestDox('La console change le thème seul, en JSON')]
    public function testPartialUpdate(): void
    {
        $alice = $this->createUser('alice');
        $browser = $this->login('alice');
        $browser->post('tr_settings.php', ['theme' => 'dark', 'play_mode' => 'random']);
        $browser->post('tr_settings.php', ['theme' => 'terminal']);
        self::assertSame(['play_mode' => 'random', 'theme' => 'terminal'], self::stored($alice));
    }

    public static function invalidSettings(): array
    {
        return [
            'thème inconnu' => [['theme' => '"><script>']],
            'valeur en tableau' => [['theme' => ['dark']]],
            'une seule valeur fausse parmi deux' => [['play_mode' => 'random', 'theme' => 'rose']],
        ];
    }

    #[DataProvider('invalidSettings')]
    #[TestDox('Refuse sans rien enregistrer : $_dataName')]
    public function testInvalid(array $fields): void
    {
        $alice = $this->createUser('alice');
        $this->login('alice')->post('tr_settings.php', $fields);
        self::assertSame([], self::stored($alice));
    }

    #[TestDox('Une valeur périmée en base revient à la valeur par défaut')]
    public function testObsoleteValue(): void
    {
        $alice = $this->createUser('alice');
        self::execute("INSERT INTO user_settings (fk_user, name, value) VALUES (?, 'theme', 'retire')", [$alice]);
        self::assertStringContainsString('data-theme="auto"', $this->login('alice')->get('index.php')->body);
    }

    #[TestDox('Réservés aux comptes connectés, avec jeton CSRF')]
    public function testAccess(): void
    {
        $alice = $this->createUser('alice');
        self::assertSame('login.php', $this->visitor()->get('settings.php')->location);
        self::assertSame('login.php', $this->visitor()->post('tr_settings.php', ['theme' => 'dark'])->location);
        $browser = $this->login('alice');
        self::assertSame(200, $browser->get('settings.php')->status);
        self::assertSame(405, $browser->get('tr_settings.php')->status);
        self::assertSame(419, $browser->postWithoutCsrf('tr_settings.php', ['theme' => 'dark'])->status);
        self::assertSame([], self::stored($alice));
    }

    #[TestDox('Le mot de passe change seulement avec l’ancien')]
    public function testPassword(): void
    {
        $this->createUser('alice');
        $browser = $this->login('alice');
        $new = 'un-nouveau-mot-de-passe';
        $change = static fn (string $current, string $password, string $confirmation): string =>
            $browser->get($browser->post('tr_settings.php', ['action' => 'password', 'current_password' => $current, 'password' => $password, 'password_confirmation' => $confirmation])->location)->body;

        self::assertStringContainsString('actuel est incorrect', $change('faux-mot-de-passe', $new, $new));
        self::assertStringContainsString('ne correspondent pas', $change(self::PASSWORD, $new, 'autre-chose-encore'));
        self::assertStringContainsString('au moins 12', $change(self::PASSWORD, 'court', 'court'));
        $this->login('alice');

        self::assertStringContainsString('Mot de passe changé', $change(self::PASSWORD, $new, $new));
        self::assertSame('index.php', $this->visitor()->post('login.php', ['email' => 'alice@example.com', 'password' => $new])->location);
    }

    #[TestDox('Deviner le mot de passe actuel est limité, comme la connexion')]
    public function testPasswordGuessing(): void
    {
        $this->createUser('alice');
        $browser = $this->login('alice');
        $fields = ['action' => 'password', 'password' => 'un-nouveau-mot-de-passe', 'password_confirmation' => 'un-nouveau-mot-de-passe'];
        for ($i = 0; $i < 5; $i++) {
            $browser->post('tr_settings.php', ['current_password' => 'faux'] + $fields);
        }
        $response = $browser->post('tr_settings.php', ['current_password' => self::PASSWORD] + $fields);
        self::assertStringContainsString('Trop de tentatives', $browser->get($response->location)->body);
    }
}
