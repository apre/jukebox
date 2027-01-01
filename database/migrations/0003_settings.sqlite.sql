-- Réglages du site (inscriptions…), une ligne par réglage modifié.
CREATE TABLE IF NOT EXISTS app_settings (
  name TEXT PRIMARY KEY NOT NULL,
  value TEXT NOT NULL
);

-- Préférences de chaque compte : une ligne par réglage choisi, le reste suit les valeurs par défaut.
CREATE TABLE IF NOT EXISTS user_settings (
  fk_user INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  value TEXT NOT NULL,
  PRIMARY KEY (fk_user, name)
);
