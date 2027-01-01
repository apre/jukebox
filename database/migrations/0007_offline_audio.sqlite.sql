-- Une ligne par appareil. wrapped_key : clé du compte chiffrée pour cet appareil par le
-- conteneur, NULL tant qu’il n’a pas répondu.
CREATE TABLE IF NOT EXISTS audio_devices (
  id TEXT PRIMARY KEY NOT NULL,
  fk_user INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  public_key TEXT NOT NULL,
  wrapped_key TEXT DEFAULT NULL,
  created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_audio_devices_user ON audio_devices (fk_user);

-- Une ligne par titre et par compte. status : pending, working, ready ou failed.
CREATE TABLE IF NOT EXISTS audio_files (
  id TEXT PRIMARY KEY NOT NULL,
  fk_user INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  yt_code TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'pending',
  attempts INTEGER NOT NULL DEFAULT 0,
  error TEXT DEFAULT NULL,
  size INTEGER DEFAULT NULL,
  updated_at INTEGER NOT NULL,
  UNIQUE (fk_user, yt_code)
);
CREATE INDEX IF NOT EXISTS idx_audio_files_status ON audio_files (status, updated_at);
