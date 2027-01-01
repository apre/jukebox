-- « Rester connecté » : une ligne par appareil. Le jeton lui-même n’est que dans le cookie.
CREATE TABLE IF NOT EXISTS remember_tokens (
  token_hash TEXT PRIMARY KEY NOT NULL,
  fk_user INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  expires_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_remember_tokens_user ON remember_tokens (fk_user);
