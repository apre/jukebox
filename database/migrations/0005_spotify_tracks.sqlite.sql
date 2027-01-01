-- Titres Spotify sans vidéo : « pending » à chercher, « missing » introuvable.
-- La ligne disparaît quand le titre rejoint la playlist.
CREATE TABLE IF NOT EXISTS spotify_tracks (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  fk_session INTEGER NOT NULL REFERENCES sessions (id) ON DELETE CASCADE,
  track_hash TEXT NOT NULL,
  title TEXT NOT NULL,
  artists TEXT NOT NULL,
  duration INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'pending',
  UNIQUE (fk_session, track_hash)
);
