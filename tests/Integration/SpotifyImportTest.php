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
            $step = $browser->post('spotify_import.php', ['session' => $hash, 'import' => '1']);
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

    #[TestDox('Annonce les titres en cours et le résultat de chacun')]
    public function testProgress(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');
        $start = $browser->post('spotify_import.php', ['session' => $playlist['hash'], 'url' => self::URL])->json();
        self::assertSame(['Artiste, Invité - Un', 'Artiste, Invité - Deux', 'Artiste, Invité - Trois', 'Artiste, Invité - Introuvable'], $start['next']);

        $step = $browser->post('spotify_import.php', ['session' => $playlist['hash'], 'import' => '1'])->json();
        self::assertSame(['added', 'added', 'added', 'missing'], array_column($step['results'], 'status'));
        self::assertSame(['label' => 'Artiste, Invité - Un', 'status' => 'added', 'video' => 'Titre ' . substr(md5('Un'), 0, 11)], $step['results'][0]);
        self::assertSame(['Artiste, Invité - Cinq', 'Artiste, Invité - Six'], $step['next']);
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

    #[TestDox('Garde les introuvables avec la playlist, pour son propriétaire seulement')]
    public function testKeepsMissing(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), true);
        $this->createUser('bob');
        $this->import($this->login('alice'), $playlist['hash']);
        // Un second import ne le garde pas en double.
        $this->import($this->login('alice'), $playlist['hash']);

        self::assertSame([['title' => 'Introuvable', 'status' => 'missing']], self::rows('SELECT title, status FROM spotify_tracks'));
        $page = 'index.php?session=' . $playlist['hash'];
        self::assertStringContainsString('Artiste, Invité - Introuvable', $this->login('alice')->get($page)->body);
        self::assertStringNotContainsString('Introuvable', $this->login('bob')->get($page)->body);
    }

    #[TestDox('Réessaie les introuvables et ajoute ceux apparus depuis')]
    public function testRetry(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');
        $this->import($browser, $playlist['hash']);

        $fields = ['session' => $playlist['hash']];
        self::assertSame(1, $browser->post('spotify_import.php', $fields + ['retry' => '1'])->json()['remaining']);
        $step = $browser->post('spotify_import.php', $fields + ['import' => '1'])->json();
        self::assertSame([0, 0, ['Artiste, Invité - Introuvable']], [$step['remaining'], $step['added'], $step['missing']]);

        self::execute("UPDATE spotify_tracks SET title = 'Apparu'");
        $browser->post('spotify_import.php', $fields + ['retry' => '1']);
        self::assertSame(1, $browser->post('spotify_import.php', $fields + ['import' => '1'])->json()['added']);
        self::assertSame([], self::rows('SELECT id FROM spotify_tracks'));
        self::assertContains('Artiste, Invité - Apparu', self::titles($playlist['id']));
    }

    #[TestDox('Un import interrompu reprend depuis un autre appareil')]
    public function testResume(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $phone = $this->login('alice');
        $phone->post('spotify_import.php', ['session' => $playlist['hash'], 'url' => self::URL]);
        $phone->post('spotify_import.php', ['session' => $playlist['hash'], 'import' => '1']);

        $computer = $this->login('alice');
        self::assertStringContainsString('Import interrompu : 2 titres à chercher', $computer->get('index.php?session=' . $playlist['hash'])->body);
        $step = $computer->post('spotify_import.php', ['session' => $playlist['hash'], 'import' => '1'])->json();
        self::assertSame([0, 2], [$step['remaining'], $step['added']]);
        self::assertCount(5, self::titles($playlist['id']));
    }

    #[TestDox('Une vidéo choisie à la main remplace le titre introuvable, et lui seul')]
    public function testManualChoice(): void
    {
        $alice = $this->createUser('alice');
        $playlist = $this->createPlaylist($alice);
        $other = $this->createPlaylist($alice);
        $browser = $this->login('alice');
        $this->import($browser, $playlist['hash']);
        $id = self::rows('SELECT id FROM spotify_tracks')[0]['id'];
        $video = ['url' => 'https://youtu.be/kDF_OSyIFTU', 'spotify_track' => $id];

        $browser->post('play_tr.php', ['session' => $other['hash']] + $video);
        self::assertCount(1, self::rows('SELECT id FROM spotify_tracks'), 'Titre d’une autre playlist.');
        $browser->post('play_tr.php', ['session' => $playlist['hash']] + $video);
        self::assertSame([], self::rows('SELECT id FROM spotify_tracks'));
    }

    #[TestDox('Retire un titre ou tous, sans toucher à une autre playlist')]
    public function testForget(): void
    {
        $alice = $this->createUser('alice');
        $first = $this->createPlaylist($alice);
        $second = $this->createPlaylist($alice);
        $browser = $this->login('alice');
        $this->import($browser, $first['hash']);
        $id = self::rows('SELECT id FROM spotify_tracks')[0]['id'];

        foreach ([$id, 'all'] as $forget) {
            $browser->post('spotify_import.php', ['session' => $second['hash'], 'forget' => $forget]);
        }
        self::assertCount(1, self::rows('SELECT id FROM spotify_tracks'));
        $browser->post('spotify_import.php', ['session' => $first['hash'], 'forget' => $id]);
        self::assertSame([], self::rows('SELECT id FROM spotify_tracks'));
    }

    #[TestDox('Supprimer la playlist supprime aussi ses titres en attente')]
    public function testDeletePlaylist(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');
        $browser->post('spotify_import.php', ['session' => $playlist['hash'], 'url' => self::URL]);
        self::assertCount(6, self::rows('SELECT id FROM spotify_tracks'));
        $browser->post('tr_del_session.php', ['session' => $playlist['hash']]);
        self::assertSame([], self::rows('SELECT id FROM spotify_tracks'));
    }
}
