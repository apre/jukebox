<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Browser;
use Jukebox\Tests\Support\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Droits d’accès')]
final class AccessTest extends IntegrationTestCase
{
    #[TestDox('Une playlist privée n’est visible que par son propriétaire')]
    public function testPrivatePlaylist(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), false, ['Secret']);
        $this->createUser('bob');
        $url = 'index.php?session=' . $playlist['hash'];

        foreach ([$this->visitor(), $this->login('bob')] as $browser) {
            $response = $browser->get($url);
            self::assertSame(403, $response->status);
            self::assertStringNotContainsString('Secret', $response->body);
            self::assertStringNotContainsString($playlist['hash'], $browser->get('index.php')->body);
        }
        self::assertSame(200, $this->login('alice')->get($url)->status);
    }

    #[TestDox('Une playlist publique est visible par tous, sans les commandes de gestion')]
    public function testPublicPlaylist(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), true, ['Partagé']);
        $this->createUser('bob');

        foreach ([$this->visitor(), $this->login('bob')] as $browser) {
            self::assertStringContainsString($playlist['hash'], $browser->get('index.php')->body);
            $body = $browser->get('index.php?session=' . $playlist['hash'])->body;
            self::assertStringContainsString('Partagé', $body);
            self::assertStringNotContainsString('tr_del_session.php', $body);
            self::assertStringNotContainsString('tr_visibility.php', $body);
        }
    }

    public static function writes(): array
    {
        return [
            'changer la visibilité' => ['tr_visibility.php', ['public' => '0']],
            'supprimer la playlist' => ['tr_del_session.php', []],
            'ajouter une vidéo' => ['play_tr.php', ['url' => 'https://youtu.be/crblDrrcunQ']],
            'ajouter une sélection' => ['play_tr.php', ['videos' => ['crblDrrcunQ', 'kDF_OSyIFTU']]],
            'supprimer une piste' => ['tr_del_playlist.php', ['id' => 'TRACK']],
            'chercher sur YouTube' => ['youtube_search.php', ['q' => 'morcheeba']],
            'importer une playlist Spotify' => ['spotify_import.php', ['url' => 'spotify:playlist:37i9dQZF1DXcBWIGoYBM5M']],
            'réordonner' => ['tr_reorder.php', ['ids' => 'REVERSED']],
        ];
    }

    private function write(Browser $browser, string $path, array $fields, array $playlist): Response
    {
        $fields['session'] = $playlist['hash'];
        if ($path === 'tr_reorder.php') {
            return $browser->postJson($path, ['ids' => array_reverse($playlist['tracks'])] + $fields);
        }
        if (isset($fields['id'])) {
            $fields['id'] = $playlist['tracks'][0];
        }
        return $browser->post($path, $fields);
    }

    private function assertUnchanged(array $playlist): void
    {
        self::assertSame([['public' => 1]], self::rows('SELECT `public` FROM sessions WHERE id = ?', [$playlist['id']]));
        self::assertSame(['A', 'B'], self::titles($playlist['id']));
    }

    #[DataProvider('writes')]
    #[TestDox('Un autre utilisateur ne peut pas : $_dataName')]
    public function testOtherUserCannotWrite(string $path, array $fields): void
    {
        // Publique : pouvoir la lire ne doit pas permettre de la modifier.
        $playlist = $this->createPlaylist($this->createUser('alice'), true, ['A', 'B']);
        $this->createUser('bob');

        self::assertContains($this->write($this->login('bob'), $path, $fields, $playlist)->status, [403, 404]);
        $this->assertUnchanged($playlist);
    }

    #[DataProvider('writes')]
    #[TestDox('Un visiteur ne peut pas : $_dataName')]
    public function testVisitorCannotWrite(string $path, array $fields): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), true, ['A', 'B']);
        $response = $this->write($this->visitor(), $path, $fields, $playlist);

        self::assertTrue($response->status === 401 || $response->location === 'login.php');
        $this->assertUnchanged($playlist);
    }

    #[DataProvider('writes')]
    #[TestDox('Sans jeton CSRF, le propriétaire ne peut pas : $_dataName')]
    public function testCsrfRequired(string $path, array $fields): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), true, ['A', 'B']);
        if (isset($fields['id'])) {
            $fields['id'] = $playlist['tracks'][0];
        }
        $response = $this->login('alice')->postWithoutCsrf($path, ['session' => $playlist['hash']] + $fields);

        self::assertSame(419, $response->status);
        $this->assertUnchanged($playlist);
    }

    #[DataProvider('writes')]
    #[TestDox('Une simple visite de lien (GET) ne peut pas : $_dataName')]
    public function testGetRefused(string $path, array $fields): void
    {
        $this->createUser('alice');

        self::assertSame(405, $this->login('alice')->get($path)->status);
    }

    #[TestDox('On ne supprime pas la piste d’un autre en passant par sa propre playlist')]
    public function testCannotDeleteForeignTrack(): void
    {
        $target = $this->createPlaylist($this->createUser('alice'), true, ['A', 'B']);
        $own = $this->createPlaylist($this->createUser('bob'));
        $this->login('bob')->post('tr_del_playlist.php', ['session' => $own['hash'], 'id' => $target['tracks'][0]]);

        $this->assertUnchanged($target);
    }

    public static function internalFiles(): array
    {
        $paths = ['.tool-versions', '/.tool-versions', '%2etool-versions', '.git/HEAD', 'database/migrations/0001_initial.sqlite.sql', 'database/jukebox.sqlite', 'docs/onboarding.md', 'tests/bootstrap.php', 'vendor/autoload.php', 'bin/setup', 'composer.json', 'composer.lock', 'phpunit.xml', 'Makefile', 'justfile', 'jukebox.sqlite', 'jukebox.sqlite-wal', 'tmp/fichier', 'tools/downloader/fichier', 'README.md'];
        return array_combine($paths, array_map(fn ($path) => [$path], $paths));
    }

    #[DataProvider('internalFiles')]
    #[TestDox('Le serveur local ne sert pas $_dataName')]
    public function testInternalFile(string $path): void
    {
        self::assertSame(404, $this->visitor()->get($path)->status);
    }
}
