<?php

namespace Jukebox\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Pistes')]
final class TrackTest extends IntegrationTestCase
{
    #[TestDox('Ajoute une vidéo en haut avec son titre et sa durée')]
    public function testAdd(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), false, ['A', 'B']);
        $response = $this->login('alice')->post('play_tr.php', [
            'session' => $playlist['hash'],
            'url' => 'https://youtu.be/crblDrrcunQ',
        ]);

        self::assertSame('index.php?session=' . $playlist['hash'], $response->location);
        $tracks = self::rows('SELECT title, yt_code, duree, `position` FROM playlist ORDER BY `position`');
        self::assertCount(3, $tracks);
        self::assertSame(['title' => 'Titre crblDrrcunQ', 'yt_code' => 'crblDrrcunQ', 'duree' => 279, 'position' => 1], $tracks[0]);
        self::assertSame([['A', 2], ['B', 3]], array_map(static fn (array $track): array => [$track['title'], $track['position']], array_slice($tracks, 1)));
    }

    #[TestDox('Refuse un lien qui n’est pas YouTube')]
    public function testAddInvalidUrl(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');
        $response = $browser->post('play_tr.php', ['session' => $playlist['hash'], 'url' => 'https://example.com/']);

        self::assertStringContainsString('n’est pas valide', $browser->get($response->location)->body);
        self::assertSame([], self::titles($playlist['id']));
    }

    #[TestDox('Ajoute les vidéos cochées d’un coup en haut, dans l’ordre et sans doublon')]
    public function testAddSelection(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), false, ['A']);
        $browser = $this->login('alice');
        $response = $browser->post('play_tr.php', [
            'session' => $playlist['hash'],
            'videos' => ['u7K72X4eo_s', 'introuvable', 'kDF_OSyIFTU', 'u7K72X4eo_s'],
        ]);

        self::assertSame(['Titre u7K72X4eo_s', 'Titre kDF_OSyIFTU', 'A'], self::titles($playlist['id']));
        self::assertSame([1, 2, 3], array_map('intval', array_column(self::rows('SELECT `position` FROM playlist ORDER BY `position`'), 'position')));
        self::assertSame(1, substr_count($this->serverLog(), 'FakeYoutube videos'));
        self::assertStringContainsString('2 vidéos ajoutées en haut de la playlist. 1 autre n’a pas été trouvée', $browser->get($response->location)->body);
    }

    public static function invalidSelections(): array
    {
        return [
            'rien de coché' => [['']],
            'identifiant invalide parmi d’autres' => [['kDF_OSyIFTU', 'kDF_OSyIFTU&x=1']],
            'valeur imbriquée' => [[['kDF_OSyIFTU']]],
            'texte au lieu d’une liste' => ['kDF_OSyIFTU'],
            'plus de 50 vidéos' => [array_map(static fn (int $i): string => sprintf('video%06d', $i), range(1, 51))],
        ];
    }

    #[DataProvider('invalidSelections')]
    #[TestDox('Refuse une sélection sans rien ajouter : $_dataName')]
    public function testInvalidSelection(array|string $videos): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');
        $response = $browser->post('play_tr.php', ['session' => $playlist['hash'], 'videos' => $videos]);

        self::assertStringContainsString('Coche entre 1 et 50', $browser->get($response->location)->body);
        self::assertSame([], self::titles($playlist['id']));
    }

    #[TestDox('Supprime une piste')]
    public function testDelete(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), false, ['A', 'B']);
        $this->login('alice')->post('tr_del_playlist.php', ['session' => $playlist['hash'], 'id' => $playlist['tracks'][0]]);

        self::assertSame(['B'], self::titles($playlist['id']));
    }

    #[TestDox('Enregistre un nouvel ordre')]
    public function testReorder(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), false, ['A', 'B', 'C']);
        [$a, $b, $c] = $playlist['tracks'];
        $response = $this->login('alice')->postJson('tr_reorder.php', ['session' => $playlist['hash'], 'ids' => [$c, $a, $b]]);

        self::assertSame(200, $response->status);
        self::assertSame(['ok' => true], $response->json());
        self::assertSame(['C', 'A', 'B'], self::titles($playlist['id']));
    }

    public static function invalidOrders(): array
    {
        return [
            'piste manquante' => [fn (array $ids) => [$ids[1]]],
            'piste en double' => [fn (array $ids) => [$ids[1], $ids[1]]],
            'piste inconnue' => [fn (array $ids) => [$ids[1], $ids[0], 999999999]],
            'identifiant non numérique' => [fn (array $ids) => [$ids[1], 'abc']],
        ];
    }

    #[DataProvider('invalidOrders')]
    #[TestDox('Refuse un ordre invalide sans rien changer : $_dataName')]
    public function testInvalidOrder(callable $order): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'), false, ['A', 'B']);
        $response = $this->login('alice')->postJson('tr_reorder.php', [
            'session' => $playlist['hash'],
            'ids' => $order($playlist['tracks']),
        ]);

        self::assertSame(422, $response->status);
        self::assertSame(['A', 'B'], self::titles($playlist['id']));
    }

    #[TestDox('La recherche YouTube renvoie des résultats, puis les relit en cache')]
    public function testSearch(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $browser = $this->login('alice');
        $fields = ['session' => $playlist['hash'], 'q' => 'morcheeba'];

        $first = $browser->post('youtube_search.php', $fields);
        $second = $browser->post('youtube_search.php', $fields);

        self::assertSame(200, $first->status);
        self::assertSame('Titre kDF_OSyIFTU', $first->json()['results'][0]['title']);
        self::assertSame($first->json()['results'], $second->json()['results']);
        self::assertTrue($second->json()['cached']);
        self::assertSame(1, substr_count($this->serverLog(), 'FakeYoutube search'));
    }

    #[TestDox('Refuse une recherche trop courte')]
    public function testShortSearch(): void
    {
        $playlist = $this->createPlaylist($this->createUser('alice'));
        $response = $this->login('alice')->post('youtube_search.php', ['session' => $playlist['hash'], 'q' => 'a']);

        self::assertSame(422, $response->status);
    }
}
