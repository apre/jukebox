<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Browser;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Import Spotify')]
final class SpotifyImportTest extends IntegrationTestCase
{
    private const URL = 'https://open.spotify.com/playlist/37i9dQZF1DXcBWIGoYBM5M?si=abc';

    /** Lance un import et le mène à son terme, comme assets/app.js. */
    private function import(Browser $browser, string $hash): array
    {
        $start = $browser->post('spotify_import.php', ['session' => $hash, 'url' => self::URL]);
        self::assertSame(200, $start->status, $start->body);
        $total = ['start' => $start->json(), 'steps' => 0, 'added' => 0, 'existing' => 0, 'missing' => []];
        do {
            $step = $browser->post('spotify_import.php', ['session' => $hash, 'import' => $total['start']['import']]);
            self::assertSame(200, $step->status, $step->body);
            $total['steps']++;
            $total['added'] += $step->json()['added'];
            $total['existing'] += $step->json()['existing'];
            array_push($total['missing'], ...$step->json()['missing']);
        } while ($step->json()['remaining'] > 0 && $total['steps'] < 10);
        return $total;
    }

    #[TestDox('Ajoute les titres à la fin, dans l’ordre, et signale les introuvables')]
    public function testImport(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), false, ['A']);
        $result = $this->import($this->login('alice'), $playlist['hash']);

        self::assertSame('Ma sélection', $result['start']['name']);
        self::assertSame(6, $result['start']['remaining']);
        self::assertFalse($result['start']['truncated']);
        self::assertSame(2, $result['steps']);
        self::assertSame(5, $result['added']);
        self::assertSame(['Artiste, Invité - Introuvable'], $result['missing']);
        self::assertSame(
            ['A', 'Artiste, Invité - Un', 'Artiste, Invité - Deux', 'Artiste, Invité - Trois', 'Artiste, Invité - Cinq', 'Artiste, Invité - Six'],
            self::titles($playlist['id'])
        );
        self::assertSame(
            ['yt_code' => substr(md5('Un'), 0, 11), 'duree' => 279, 'position' => 2],
            self::rows('SELECT yt_code, duree, `position` FROM playlist ORDER BY `position`')[1]
        );
    }

    #[TestDox('Ne consomme pas le quota de recherche YouTube')]
    public function testQuota(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $this->import($this->login('alice'), $playlist['hash']);

        self::assertSame(0, substr_count($this->serverLog(), 'FakeYoutube search'));
        self::assertSame(2, substr_count($this->serverLog(), 'FakeYoutube videos'));
    }

    #[TestDox('Un second import n’ajoute pas de doublons')]
    public function testImportTwice(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');
        $this->import($browser, $playlist['hash']);
        $second = $this->import($browser, $playlist['hash']);

        self::assertSame(0, $second['added']);
        self::assertSame(5, $second['existing']);
        self::assertCount(5, self::titles($playlist['id']));
    }

    #[TestDox('Refuse un lien invalide et une playlist inexistante')]
    public function testInvalidPlaylist(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');

        $invalid = $browser->post('spotify_import.php', ['session' => $playlist['hash'], 'url' => 'https://example.com/playlist/37i9dQZF1DXcBWIGoYBM5M']);
        self::assertSame(422, $invalid->status);

        $missing = $browser->post('spotify_import.php', ['session' => $playlist['hash'], 'url' => 'spotify:playlist:4040000000000000000000']);
        self::assertSame(502, $missing->status);
        self::assertStringContainsString('introuvable', $missing->json()['error']);
    }

    #[TestDox('Un import ne peut pas se poursuivre dans une autre playlist')]
    public function testImportIsBoundToPlaylist(): void
    {
        $alice = $this->createUser('alice');
        $first = $this->createPlaylist($alice);
        $second = $this->createPlaylist($alice);
        $browser = $this->login('alice');
        $import = $browser->post('spotify_import.php', ['session' => $first['hash'], 'url' => self::URL])->json()['import'];

        self::assertSame(409, $browser->post('spotify_import.php', ['session' => $second['hash'], 'import' => $import])->status);
        self::assertSame(409, $browser->post('spotify_import.php', ['session' => $first['hash'], 'import' => 'inconnu'])->status);
        self::assertSame([], self::titles($second['id']));
    }
}
