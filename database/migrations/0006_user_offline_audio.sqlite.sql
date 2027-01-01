-- Audio hors connexion. offline_audio : droit donné par l’administration, et non une
-- préférence de user_settings. audio_key_id : empreinte du secret gardé par l’utilisateur.
ALTER TABLE users ADD COLUMN offline_audio INTEGER NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN audio_key_id TEXT DEFAULT NULL;
