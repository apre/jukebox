-- Droit d’utiliser l’audio hors connexion, donné par l’administration. Pas dans
-- user_settings, que chacun peut modifier pour soi.
ALTER TABLE users ADD COLUMN offline_audio INTEGER NOT NULL DEFAULT 0;
