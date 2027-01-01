-- Clé de lecture des fichiers audio, chiffrée avec le mot de passe du compte, si l’utilisateur
-- l’a choisi. Le site ne sait pas l’ouvrir sans ce mot de passe.
ALTER TABLE users ADD COLUMN audio_password_key TEXT DEFAULT NULL;
