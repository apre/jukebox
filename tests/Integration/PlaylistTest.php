<?php

namespace Jukebox\Tests\Integration;

use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Playlists')]
final class PlaylistTest extends IntegrationTestCase
{
    #[TestDox('Crée une playlist privée par défaut')]
    public function testCreatePrivate(): void
    {
        $alice = $this->createUser('alice');
        $browser = $this->login('alice');
        $response = $browser->post('tr_session.php', ['nom' => 'Soirée d’été']);

        $playlists = self::rows('SELECT * FROM sessions');
        self::assertCount(1, $playlists);
        self::assertSame('Soirée d’été', $playlists[0]['nom']);
        self::assertSame($alice, $playlists[0]['fk_user']);
        self::assertSame(0, $playlists[0]['public']);
        self::assertSame('index.php?session=' . $playlists[0]['hash'], $response->location);
        self::assertStringContainsString('<h1>Soirée d’été</h1>', $browser->get($response->location)->body);
    }

    #[TestDox('Crée une playlist publique')]
    public function testCreatePublic(): void
    {
        $this->createUser('alice');
        $this->login('alice')->post('tr_session.php', ['nom' => 'Publique', 'public' => '1']);

        self::assertSame([['public' => 1]], self::rows('SELECT `public` FROM sessions'));
    }

    #[TestDox('Refuse un nom vide ou de plus de 255 caractères')]
    public function testInvalidName(): void
    {
        $this->createUser('alice');
        $browser = $this->login('alice');
        foreach (['  ', str_repeat('é', 256)] as $name) {
            self::assertSame('index.php', $browser->post('tr_session.php', ['nom' => $name])->location);
            self::assertStringContainsString('entre 1 et 255 caractères', $browser->get('index.php')->body);
        }
        self::assertSame([], self::rows('SELECT id FROM sessions'));
    }

    #[TestDox('Passe de privée à publique, puis l’inverse')]
    public function testVisibility(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');

        $browser->post('tr_visibility.php', ['session' => $playlist['hash'], 'public' => '1']);
        self::assertSame(200, $this->visitor()->get('index.php?session=' . $playlist['hash'])->status);

        $browser->post('tr_visibility.php', ['session' => $playlist['hash'], 'public' => '0']);
        self::assertSame(403, $this->visitor()->get('index.php?session=' . $playlist['hash'])->status);
    }

    #[TestDox('Supprime la playlist et ses pistes, sans toucher aux autres')]
    public function testDelete(): void
    {
        $alice = $this->createUser('alice');
        $deleted = $this->createPlaylist($alice, false, ['A', 'B']);
        $kept = $this->createPlaylist($alice, false, ['C']);

        $response = $this->login('alice')->post('tr_del_session.php', ['session' => $deleted['hash']]);

        self::assertSame('index.php', $response->location);
        self::assertSame([['id' => $kept['id']]], self::rows('SELECT id FROM sessions'));
        self::assertSame([['title' => 'C']], self::rows('SELECT title FROM playlist'));
    }

    #[TestDox('Échappe le HTML des noms et des titres')]
    public function testEscaping(): void
    {
        $script = '<script>alert(1)</script>';
        $playlist = $this->createPlaylist($this->createUser('alice'), true, [$script]);
        self::db()->execute_query('UPDATE sessions SET nom = ?', [$script]);

        self::assertStringNotContainsString($script, $this->visitor()->get('index.php')->body);
        self::assertStringNotContainsString($script, $this->visitor()->get('index.php?session=' . $playlist['hash'])->body);
    }
}
