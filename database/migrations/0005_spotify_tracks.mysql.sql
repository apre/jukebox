-- Titres Spotify sans vidéo : « pending » à chercher, « missing » introuvable.
-- La ligne disparaît quand le titre rejoint la playlist.
CREATE TABLE IF NOT EXISTS `spotify_tracks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `fk_session` int(11) NOT NULL,
  `track_hash` char(64) NOT NULL,
  `title` text NOT NULL,
  `artists` text NOT NULL,
  `duration` int(11) NOT NULL DEFAULT 0,
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_spotify_tracks` (`fk_session`, `track_hash`),
  CONSTRAINT `fk_spotify_tracks_session` FOREIGN KEY (`fk_session`) REFERENCES `sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
