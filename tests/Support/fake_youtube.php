<?php

// Chargé avant chaque requête du serveur de test (auto_prepend_file) : remplace
// https:// par de fausses réponses YouTube. Aucun appel réseau n'est possible.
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
