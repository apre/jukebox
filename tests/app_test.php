<?php

require_once __DIR__ . '/../app.php';

function expect_same($expected, $actual, $label)
{
    if ($expected !== $actual) {
        fwrite(STDERR, $label . ' : valeur inattendue.' . PHP_EOL);
        exit(1);
    }
}

expect_same('kDF_OSyIFTU', youtube_video_id('kDF_OSyIFTU'), 'Identifiant brut');
expect_same('kDF_OSyIFTU', youtube_video_id('https://www.youtube.com/watch?v=kDF_OSyIFTU'), 'URL watch');
expect_same('crblDrrcunQ', youtube_video_id('https://youtu.be/crblDrrcunQ?t=10'), 'URL courte');
expect_same('ASrGaWqGyyM', youtube_video_id('https://www.youtube.com/shorts/ASrGaWqGyyM?feature=share'), 'URL shorts');
expect_same('ASrGaWqGyyM', youtube_video_id('https://www.youtube.com/live/ASrGaWqGyyM'), 'URL live');
expect_same('ASrGaWqGyyM', youtube_video_id('https://www.youtube-nocookie.com/embed/ASrGaWqGyyM'), 'URL embed');
expect_same(null, youtube_video_id('https://example.com/watch?v=kDF_OSyIFTU'), 'Domaine invalide');
expect_same(null, youtube_video_id('https://www.youtube.com/watch?v=court'), 'Identifiant invalide');
expect_same(null, youtube_video_id('https://youtu.be/kDF_OSyIFTUextra'), 'Identifiant trop long');
expect_same(279, youtube_duration_to_seconds('PT4M39S'), 'Durée en minutes');
expect_same(3723, youtube_duration_to_seconds('PT1H2M3S'), 'Durée en heures');
expect_same(120, youtube_duration_to_seconds('PT2M'), 'Durée sans secondes');
expect_same(null, youtube_duration_to_seconds('4:39'), 'Durée invalide');
expect_same(null, youtube_duration_to_seconds('PT'), 'Durée vide');
expect_same('4:39', format_duration(279), 'Affichage de la durée');
expect_same(42, positive_int('42'), 'Identifiant numérique');
expect_same(null, positive_int('-1'), 'Identifiant négatif');
expect_same(str_repeat('a', 40), truncate_text(str_repeat('a', 40)), 'Titre de 40 caractères');
expect_same(str_repeat('a', 39) . '…', truncate_text(str_repeat('a', 41)), 'Titre tronqué à 40 caractères');
expect_same(str_repeat('é', 39) . '…', truncate_text(str_repeat('é', 41)), 'Troncature UTF-8');

$metadata = youtube_metadata('kDF_OSyIFTU', function ($path, $params) {
    expect_same('videos', $path, 'Endpoint des métadonnées');
    expect_same('kDF_OSyIFTU', $params['id'], 'Identifiant des métadonnées');
    return ['items' => [[
        'snippet' => ['title' => 'Morcheeba - Blindfold'],
        'contentDetails' => ['duration' => 'PT4M39S'],
    ]]];
});
expect_same('Morcheeba - Blindfold', $metadata['title'], 'Titre des métadonnées');
expect_same(279, $metadata['duration'], 'Durée des métadonnées');

$search_fetcher = function ($path, $params) {
    if ($path === 'search') {
        expect_same('morcheeba', $params['q'], 'Recherche en texte brut');
        expect_same('true', $params['videoEmbeddable'], 'Vidéos intégrables uniquement');
        return ['items' => [
            ['id' => ['videoId' => 'kDF_OSyIFTU'], 'snippet' => ['title' => 'Morcheeba &amp; Blindfold', 'channelTitle' => 'Morcheeba']],
            ['id' => ['videoId' => 'kDF_OSyIFTU'], 'snippet' => ['title' => 'Doublon']],
            ['id' => ['videoId' => 'crblDrrcunQ'], 'snippet' => ['title' => 'Ritournelle']],
            ['id' => ['videoId' => 'invalide']],
        ]];
    }
    expect_same('videos', $path, 'Détails des vidéos');
    expect_same('kDF_OSyIFTU,crblDrrcunQ', $params['id'], 'Identifiants dédupliqués');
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
};
$results = youtube_search_videos('morcheeba', $search_fetcher);
expect_same(1, count($results), 'Filtrage des résultats YouTube');
expect_same('kDF_OSyIFTU', $results[0]['id'], 'Identifiant du résultat');
expect_same('Morcheeba & Blindfold', $results[0]['title'], 'Décodage du titre');
expect_same('Morcheeba', $results[0]['channel'], 'Chaîne du résultat');
expect_same(279, $results[0]['duration'], 'Durée du résultat');
expect_same([], youtube_search_videos('aucun', function ($path, $params) {
    return ['items' => []];
}), 'Recherche sans résultat');
expect_same([], youtube_search_videos('', function ($path, $params) {
    throw new Exception('Ne doit pas appeler API');
}), 'Recherche vide sans API');

echo "Tests OK" . PHP_EOL;
