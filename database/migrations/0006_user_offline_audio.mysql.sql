-- Droit d’utiliser l’audio hors connexion, donné par l’administration. Pas dans
-- user_settings, que chacun peut modifier pour soi.
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `offline_audio` tinyint(1) NOT NULL DEFAULT 0;
