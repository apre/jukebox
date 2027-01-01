-- Appliqué par connect_inc.php quand la table disabled_users, la dernière ajoutée,
-- manque : base vide ou plus ancienne. Doit donc rester rejouable.
-- Garde les mêmes tables et colonnes que schema.sql (MariaDB).
BEGIN IMMEDIATE;

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL COLLATE NOCASE UNIQUE,
  password_hash TEXT NOT NULL,
  display_name TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sessions (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  fk_user INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  nom TEXT NOT NULL COLLATE NOCASE,
  hash TEXT NOT NULL UNIQUE,
  public INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_sessions_user ON sessions (fk_user);
CREATE INDEX IF NOT EXISTS idx_sessions_public ON sessions (public);

CREATE TABLE IF NOT EXISTS playlist (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  title TEXT NOT NULL,
  yt_code TEXT DEFAULT NULL,
  duree INTEGER DEFAULT NULL,
  buzz INTEGER DEFAULT NULL,
  fk_session INTEGER NOT NULL REFERENCES sessions (id) ON DELETE CASCADE,
  position INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS idx_playlist_session_position ON playlist (fk_session, position);

CREATE TABLE IF NOT EXISTS login_attempts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ip TEXT NOT NULL,
  email_hash TEXT NOT NULL,
  attempted_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts (ip, email_hash);
CREATE INDEX IF NOT EXISTS idx_login_attempts_date ON login_attempts (attempted_at);

-- Une ligne par compte désactivé.
CREATE TABLE IF NOT EXISTS disabled_users (
  fk_user INTEGER PRIMARY KEY REFERENCES users (id) ON DELETE CASCADE,
  disabled_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

COMMIT;
