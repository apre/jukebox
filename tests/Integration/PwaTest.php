<?php

namespace Jukebox\Tests\Integration;

use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Application installable')]
final class PwaTest extends IntegrationTestCase
{
    #[TestDox('Le manifeste est lié à chaque page et ses icônes ont la taille annoncée')]
    public function testManifest(): void
    {
        self::assertStringContainsString('<link rel="manifest" href="manifest.webmanifest">', $this->visitor()->get('login.php')->body);

        $manifest = $this->visitor()->get('manifest.webmanifest')->json();
        self::assertSame('standalone', $manifest['display']);
        self::assertSame(200, $this->visitor()->get($manifest['start_url'])->status);
        foreach ($manifest['icons'] as $icon) {
            $size = getimagesizefromstring($this->visitor()->get($icon['src'])->body);
            self::assertSame([$icon['sizes'], $icon['type']], [$size[0] . 'x' . $size[1], $size['mime']], $icon['src']);
        }
    }

    #[TestDox('Le service worker et la page hors connexion sont servis')]
    public function testServiceWorker(): void
    {
        foreach (['sw.js', 'offline.html', 'assets/pwa.js'] as $path) {
            self::assertSame(200, $this->visitor()->get($path)->status, $path);
        }
        // Mise en cache telle quelle : elle ne doit dépendre d’aucun autre fichier.
        self::assertDoesNotMatchRegularExpression('/(src|href)=/', $this->visitor()->get('offline.html')->body);
    }
}
