-- Audio hors connexion. offline_audio : droit donné par l’administration, et non une
-- préférence de user_settings. audio_key_id : empreinte du secret gardé par l’utilisateur.
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `offline_audio` tinyint(1) NOT NULL DEFAULT 0;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `audio_key_id` char(64) DEFAULT NULL;
