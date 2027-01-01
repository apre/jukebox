<?php

namespace Jukebox\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[TestDox('Spotify')]
final class SpotifyTest extends TestCase
{
    public static function links(): array
    {
        $id = '37i9dQZF1DXcBWIGoYBM5M';
        return [
            ['https://open.spotify.com/playlist/' . $id . '?si=abc', $id],
            ['  open.spotify.com/intl-fr/playlist/' . $id, $id],
            ['https://open.spotify.com/embed/playlist/' . $id, $id],
            ['spotify:playlist:' . $id, $id],
            ['https://open.spotify.com/album/' . $id, null],
            ['https://open.spotify.com/playlist/court', null],
            ['https://open.spotify.com/playlist/' . $id . 'x', null],
            ['https://example.com/?u=open.spotify.com/playlist/' . $id, null],
            [['tableau'], null],
        ];
    }

    #[DataProvider('links')]
    #[TestDox('Reconnaît un lien de playlist (cas $_dataName)')]
    public function testPlaylistId(mixed $link, ?string $expected): void
    {
        self::assertSame($expected, spotify_playlist_id($link));
    }

    #[TestDox('Lit les titres et ignore les podcasts')]
    public function testParse(): void
    {
        $entity = ['name' => 'Été', 'trackList' => [
            ['title' => 'Earfquake', 'subtitle' => "Tyler, The Creator,\u{a0}Playboi Carti", 'duration' => 190066, 'entityType' => 'track'],
            ['title' => 'Un épisode', 'subtitle' => 'Radio', 'duration' => 1000, 'entityType' => 'episode'],
        ]];
        $html = '<script id="__NEXT_DATA__" type="application/json">' . json_encode(['props' => ['pageProps' => ['state' => ['data' => ['entity' => $entity]]]]]) . '</script>';

        self::assertSame([
            'name' => 'Été',
            'tracks' => [['title' => 'Earfquake', 'artists' => ['Tyler, The Creator', 'Playboi Carti'], 'duration' => 190]],
            'truncated' => false,
        ], spotify_parse_playlist($html));
    }

    #[TestDox('Signale une page Spotify illisible')]
    public function testParseInvalid(): void
    {
        $this->expectException(RuntimeException::class);
        spotify_parse_playlist('<html></html>');
    }

    public static function comparisons(): array
    {
        return [
            'morceau officiel' => ["Brett Young", "In Case You Didn't Know", 225, 'Brett Young', "In Case You Didn't Know", 226, true],
            'clip officiel' => ['Brett Young', "In Case You Didn't Know", 225, 'Brett Young', "In Case You Didn't Know (Official Music Video)", 237, true],
            'suffixe Remastered' => ['Queen', 'Bohemian Rhapsody - Remastered 2011', 354, 'Queen', 'Bohemian Rhapsody', 355, true],
            'accents' => ['Téléphone', 'Un autre monde', 270, 'Telephone', 'TELEPHONE - Un autre monde (Audio officiel)', 274, true],
            'cyrillique' => ['Кино', 'Группа крови', 286, 'Кино', 'Группа крови', 285, true],
            'artiste romanisé' => ['米津玄師', 'Lemon', 256, 'Kenshi Yonezu', 'Lemon', 257, true],
            'autre artiste' => ['Brett Young', "In Case You Didn't Know", 225, 'Olly Murs', "In Case You Didn't Know", 225, false],
            'autre titre, même mention' => ['Téléphone', 'Un autre monde - Remasterisé en 2015', 270, 'Téléphone', 'Téléphomme (Remasterisé en 2015)', 270, false],
            'hommage' => ['The Ronettes', 'Sleigh Ride', 186, 'The Merry Christmas Players', 'Sleigh Ride (A Tribute to The Ronettes)', 186, false],
            'karaoké' => ['Brett Young', "In Case You Didn't Know", 225, 'King Of Karaoke', "Brett Young - In Case You Didn't Know Karaoke", 225, false],
        ];
    }

    #[DataProvider('comparisons')]
    #[TestDox('Compare un titre et une vidéo : $_dataName')]
    public function testScore(string $artist, string $title, int $duration, string $foundArtist, string $foundTitle, int $foundDuration, bool $expected): void
    {
        $score = music_match_score(
            ['title' => $title, 'artists' => [$artist], 'duration' => $duration],
            ['id' => 'kDF_OSyIFTU', 'title' => $foundTitle, 'artist' => $foundArtist, 'duration' => $foundDuration]
        );
        self::assertSame($expected, $score >= MUSIC_MIN_SCORE, 'Score : ' . $score);
    }

    #[TestDox('Préfère la version originale à une autre version de même durée')]
    public function testPrefersOriginal(): void
    {
        $track = ['title' => 'Stop The Wedding!', 'artists' => ['Ashe'], 'duration' => 199];
        $searcher = fn () => [
            ['id' => 'aaaaaaaaaaa', 'title' => 'Stop The Wedding! (Original Piano Version)', 'artist' => 'Ashe', 'duration' => 199],
            ['id' => 'bbbbbbbbbbb', 'title' => 'Stop The Wedding!', 'artist' => 'Ashe', 'duration' => 200],
        ];

        self::assertSame('bbbbbbbbbbb', youtube_music_match($track, $searcher)[0]);
    }

    #[TestDox('Passe à la vidéo suivante si la meilleure n’est pas intégrable')]
    public function testSkipsUnplayable(): void
    {
        $track = ['title' => 'Blindfold', 'artists' => ['Morcheeba'], 'duration' => 279];
        $searcher = fn ($query, $type) => [
            ['id' => 'aaaaaaaaaaa', 'title' => 'Blindfold', 'artist' => 'Morcheeba', 'duration' => 279],
            ['id' => 'bbbbbbbbbbb', 'title' => 'Blindfold', 'artist' => 'Morcheeba', 'duration' => 285],
        ];
        $fetcher = fn ($path, $params) => ['items' => array_map(fn ($id) => [
            'id' => $id,
            'snippet' => ['title' => 'Blindfold'],
            'contentDetails' => ['duration' => 'PT4M39S'],
            'status' => ['embeddable' => $id !== 'aaaaaaaaaaa', 'privacyStatus' => 'public'],
        ], explode(',', $params['id']))];

        self::assertSame('bbbbbbbbbbb', spotify_resolve_tracks([$track], $searcher, $fetcher)[0]['id']);
    }

    #[TestDox('Ne déclare pas introuvables les titres d’une réponse YouTube Music illisible')]
    public function testUnreadableAnswer(): void
    {
        $track = ['title' => 'Blindfold', 'artists' => ['Morcheeba'], 'duration' => 279];
        $this->expectExceptionMessage('illisible');
        spotify_resolve_tracks([$track, $track], fn ($query, $type) => []);
    }
}
