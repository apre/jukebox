-- Clé de lecture des fichiers audio, chiffrée avec le mot de passe du compte, si l’utilisateur
-- l’a choisi. Le site ne sait pas l’ouvrir sans ce mot de passe.
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `audio_password_key` char(80) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL;
