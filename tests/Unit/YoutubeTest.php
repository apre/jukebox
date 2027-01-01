<?php

namespace Jukebox\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('API YouTube')]
final class YoutubeTest extends TestCase
{
    #[TestDox('Lit plusieurs vidéos en un appel, dans l’ordre demandé, sans les introuvables')]
    public function testMetadata(): void
    {
        $calls = 0;
        $videos = youtube_metadata_list(['kDF_OSyIFTU', 'introuvable', 'en_direct__', 'crblDrrcunQ'], function ($path, $params) use (&$calls) {
            $calls++;
            self::assertSame('videos', $path);
            self::assertSame('kDF_OSyIFTU,introuvable,en_direct__,crblDrrcunQ', $params['id']);
            return ['items' => [
                ['id' => 'crblDrrcunQ', 'snippet' => ['title' => 'Ritournelle'], 'contentDetails' => ['duration' => 'PT7M40S']],
                ['id' => 'en_direct__', 'snippet' => ['title' => 'Direct'], 'contentDetails' => ['duration' => 'P0D']],
                ['id' => 'kDF_OSyIFTU', 'snippet' => ['title' => 'Morcheeba - Blindfold'], 'contentDetails' => ['duration' => 'PT4M39S']],
            ]];
        });

        self::assertSame([
            'kDF_OSyIFTU' => ['title' => 'Morcheeba - Blindfold', 'duration' => 279],
            'crblDrrcunQ' => ['title' => 'Ritournelle', 'duration' => 460],
        ], $videos);
        self::assertSame(1, $calls);
    }

    #[TestDox('Dédoublonne, filtre et décode les résultats de recherche')]
    public function testSearch(): void
    {
        $results = youtube_search_videos('morcheeba', function ($path, $params) {
            if ($path === 'search') {
                self::assertSame('morcheeba', $params['q']);
                self::assertSame('true', $params['videoEmbeddable']);
                return ['items' => [
                    ['id' => ['videoId' => 'kDF_OSyIFTU'], 'snippet' => ['title' => 'Morcheeba &amp; Blindfold', 'channelTitle' => 'Morcheeba']],
                    ['id' => ['videoId' => 'kDF_OSyIFTU'], 'snippet' => ['title' => 'Doublon']],
                    ['id' => ['videoId' => 'crblDrrcunQ'], 'snippet' => ['title' => 'Ritournelle']],
                    ['id' => ['videoId' => 'invalide']],
                ]];
            }
            self::assertSame('videos', $path);
            self::assertSame('kDF_OSyIFTU,crblDrrcunQ', $params['id']);
            return ['items' => [
                [
                    'id' => 'kDF_OSyIFTU',
                    'snippet' => ['title' => 'Morcheeba &amp; Blindfold', 'channelTitle' => 'Morcheeba'],
                    'contentDetails' => ['duration' => 'PT4M39S'],
                    'status' => ['embeddable' => true, 'privacyStatus' => 'public'],
                ],
                [
                    'id' => 'crblDrrcunQ',
                    'snippet' => ['title' => 'Ritournelle'],
                    'contentDetails' => ['duration' => 'PT7M40S'],
                    'status' => ['embeddable' => false, 'privacyStatus' => 'public'],
                ],
            ]];
        });

        self::assertSame([[
            'id' => 'kDF_OSyIFTU',
            'title' => 'Morcheeba & Blindfold',
            'channel' => 'Morcheeba',
            'duration' => 279,
        ]], $results);
    }

    #[TestDox('Renvoie une liste vide sans résultat')]
    public function testSearchWithoutResult(): void
    {
        self::assertSame([], youtube_search_videos('aucun', fn () => ['items' => []]));
    }

    #[TestDox('N’appelle pas l’API pour une recherche vide')]
    public function testEmptySearchSkipsApi(): void
    {
        self::assertSame([], youtube_search_videos('', function () {
            self::fail('L’API ne doit pas être appelée.');
        }));
    }
}
