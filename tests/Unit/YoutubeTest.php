<?php

namespace Jukebox\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('API YouTube')]
final class YoutubeTest extends TestCase
{
    #[TestDox('Lit le titre et la durée d’une vidéo')]
    public function testMetadata(): void
    {
        $metadata = youtube_metadata('kDF_OSyIFTU', function ($path, $params) {
            self::assertSame('videos', $path);
            self::assertSame('kDF_OSyIFTU', $params['id']);
            return ['items' => [[
                'snippet' => ['title' => 'Morcheeba - Blindfold'],
                'contentDetails' => ['duration' => 'PT4M39S'],
            ]]];
        });

        self::assertSame(['title' => 'Morcheeba - Blindfold', 'duration' => 279], $metadata);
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
