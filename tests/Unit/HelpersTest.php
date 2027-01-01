<?php

namespace Jukebox\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Fonctions utilitaires')]
final class HelpersTest extends TestCase
{
    public static function videoUrls(): array
    {
        return [
            'identifiant brut' => ['kDF_OSyIFTU', 'kDF_OSyIFTU'],
            'URL watch' => ['https://www.youtube.com/watch?v=kDF_OSyIFTU', 'kDF_OSyIFTU'],
            'URL courte' => ['https://youtu.be/crblDrrcunQ?t=10', 'crblDrrcunQ'],
            'URL shorts' => ['https://www.youtube.com/shorts/ASrGaWqGyyM?feature=share', 'ASrGaWqGyyM'],
            'URL live' => ['https://www.youtube.com/live/ASrGaWqGyyM', 'ASrGaWqGyyM'],
            'URL embed' => ['https://www.youtube-nocookie.com/embed/ASrGaWqGyyM', 'ASrGaWqGyyM'],
            'domaine invalide' => ['https://example.com/watch?v=kDF_OSyIFTU', null],
            'identifiant trop court' => ['https://www.youtube.com/watch?v=court', null],
            'identifiant trop long' => ['https://youtu.be/kDF_OSyIFTUextra', null],
        ];
    }

    #[DataProvider('videoUrls')]
    #[TestDox('Identifiant YouTube : $_dataName')]
    public function testVideoId(string $url, ?string $expected): void
    {
        self::assertSame($expected, youtube_video_id($url));
    }

    public static function durations(): array
    {
        return [
            'minutes et secondes' => ['PT4M39S', 279],
            'heures' => ['PT1H2M3S', 3723],
            'sans secondes' => ['PT2M', 120],
            'format invalide' => ['4:39', null],
            'vide' => ['PT', null],
        ];
    }

    #[DataProvider('durations')]
    #[TestDox('Durée YouTube : $_dataName')]
    public function testDuration(string $duration, ?int $expected): void
    {
        self::assertSame($expected, youtube_duration_to_seconds($duration));
    }

    #[TestDox('Affiche une durée en minutes et secondes')]
    public function testFormatDuration(): void
    {
        self::assertSame('4:39', format_duration(279));
    }

    #[TestDox('N’accepte que les entiers positifs')]
    public function testPositiveInt(): void
    {
        self::assertSame(42, positive_int('42'));
        self::assertNull(positive_int('-1'));
    }

    public static function titles(): array
    {
        return [
            '40 caractères, inchangé' => [str_repeat('a', 40), str_repeat('a', 40)],
            '41 caractères, tronqué' => [str_repeat('a', 41), str_repeat('a', 39) . '…'],
            'caractères accentués' => [str_repeat('é', 41), str_repeat('é', 39) . '…'],
        ];
    }

    #[DataProvider('titles')]
    #[TestDox('Troncature d’un titre : $_dataName')]
    public function testTruncate(string $title, string $expected): void
    {
        self::assertSame($expected, truncate_text($title, 40));
    }

    public function testClientIpKey(): void
    {
        self::assertSame('192.0.2.1', client_ip_key('192.0.2.1'));
        self::assertSame('192.0.2.1', client_ip_key('::ffff:192.0.2.1'));
        self::assertSame('2001:db8:1:2::', client_ip_key('2001:db8:1:2:aaaa::1'));
        self::assertSame('', client_ip_key('invalide'));
    }
}
