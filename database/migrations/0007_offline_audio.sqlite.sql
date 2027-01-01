-- Outil bin/jb connecté à un compte. Le jeton lui-même n’est que sur l’ordinateur.
CREATE TABLE IF NOT EXISTS api_tokens (
  token_hash TEXT PRIMARY KEY NOT NULL,
  fk_user INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  expires_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_api_tokens_user ON api_tokens (fk_user);

-- Une ligne par téléphone. wrapped_key : clé du compte chiffrée pour cet appareil par
-- bin/jb, NULL tant que l’utilisateur ne l’a pas autorisé.
CREATE TABLE IF NOT EXISTS audio_devices (
  id TEXT PRIMARY KEY NOT NULL,
  fk_user INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  public_key TEXT NOT NULL,
  wrapped_key TEXT DEFAULT NULL,
  created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_audio_devices_user ON audio_devices (fk_user);

-- Une ligne par titre et par compte. status : pending (demandé) ou ready (fichier reçu).
CREATE TABLE IF NOT EXISTS audio_files (
  id TEXT PRIMARY KEY NOT NULL,
  fk_user INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  yt_code TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'pending',
  size INTEGER NOT NULL DEFAULT 0,
  updated_at INTEGER NOT NULL,
  UNIQUE (fk_user, yt_code)
);
