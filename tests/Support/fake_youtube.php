<?php

// Chargé avant chaque requête du serveur de test (auto_prepend_file) : remplace
// https:// par de fausses réponses YouTube et Spotify. Aucun appel réseau n'est possible.
if (!class_exists('FakeYoutubeStream', false)) {
    class FakeYoutubeStream
    {
        public $context;
        private $body = '';
        private $offset = 0;

        public function stream_open($url)
        {
            $parts = parse_url($url);
            parse_str($parts['query'] ?? '', $query);
            if ($parts['host'] === 'open.spotify.com') {
                $this->body = self::spotifyPage(basename($parts['path']));
                return true;
            }
            if ($parts['host'] === 'music.youtube.com') {
                $options = stream_context_get_options($this->context);
                $this->body = self::musicResults(json_decode($options['http']['content'], true)['query']);
                return true;
            }
            if ($parts['host'] !== 'www.googleapis.com') {
                return false;
            }
            error_log('FakeYoutube ' . basename($parts['path']));

            $ids = basename($parts['path']) === 'search' ? ['kDF_OSyIFTU', 'crblDrrcunQ', 'u7K72X4eo_s'] : array_diff(explode(',', $query['id']), ['introuvable']);
            $items = [];
            foreach ($ids as $id) {
                $items[] = [
                    'id' => basename($parts['path']) === 'search' ? ['videoId' => $id] : $id,
                    'snippet' => ['title' => 'Titre ' . $id, 'channelTitle' => 'Chaîne'],
                    'contentDetails' => ['duration' => 'PT4M39S'],
                    'status' => ['embeddable' => true, 'privacyStatus' => 'public'],
                ];
            }
            $this->body = json_encode(['items' => $items]);
            return true;
        }

        /** Playlist de six titres ; l’identifiant 404… n’existe pas. */
        private static function spotifyPage($id)
        {
            $tracks = [];
            foreach (['Un', 'Deux', 'Trois', 'Introuvable', 'Cinq', 'Six'] as $title) {
                $tracks[] = ['title' => $title, 'subtitle' => "Artiste,\u{a0}Invité", 'duration' => 279000, 'entityType' => 'track'];
            }
            $props = strpos($id, '404') === 0
                ? ['status' => 404]
                : ['state' => ['data' => ['entity' => ['name' => 'Ma sélection', 'trackList' => $tracks]]]];
            return '<script id="__NEXT_DATA__" type="application/json">' . json_encode(['props' => ['pageProps' => $props]]) . '</script>';
        }

        /** Un résultat par recherche, dont l’identifiant dépend du titre. */
        private static function musicResults($query)
        {
            list($artist, $title) = explode(' - ', $query);
            if ($title === 'Introuvable') {
                return '{}';
            }
            $column = function ($text) {
                return ['musicResponsiveListItemFlexColumnRenderer' => ['text' => ['runs' => [['text' => $text]]]]];
            };
            return json_encode(['contents' => [['musicResponsiveListItemRenderer' => [
                'flexColumns' => [$column($title), $column($artist . ' • Album • 4:39')],
                'playlistItemData' => ['videoId' => substr(md5($title), 0, 11)],
            ]]]]);
        }

        public function stream_read($count)
        {
            $chunk = substr($this->body, $this->offset, $count);
            $this->offset += strlen($chunk);
            return $chunk;
        }

        public function stream_eof()
        {
            return $this->offset >= strlen($this->body);
        }

        public function stream_stat()
        {
            return [];
        }
    }

    stream_wrapper_unregister('https');
    stream_wrapper_register('https', FakeYoutubeStream::class, STREAM_IS_URL);
}
