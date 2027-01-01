-- Outil bin/jb connecté à un compte. Le jeton lui-même n’est que sur l’ordinateur.
CREATE TABLE IF NOT EXISTS `api_tokens` (
  `token_hash` char(64) NOT NULL,
  `fk_user` int(11) NOT NULL,
  `expires_at` int(11) NOT NULL,
  PRIMARY KEY (`token_hash`),
  KEY `idx_api_tokens_user` (`fk_user`),
  CONSTRAINT `fk_api_tokens_user` FOREIGN KEY (`fk_user`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Une ligne par téléphone. wrapped_key : clé du compte chiffrée pour cet appareil par
-- bin/jb, NULL tant que l’utilisateur ne l’a pas autorisé.
CREATE TABLE IF NOT EXISTS `audio_devices` (
  `id` char(36) NOT NULL,
  `fk_user` int(11) NOT NULL,
  `public_key` text NOT NULL,
  `wrapped_key` text DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_audio_devices_user` (`fk_user`),
  CONSTRAINT `fk_audio_devices_user` FOREIGN KEY (`fk_user`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Une ligne par titre et par compte. status : pending (demandé) ou ready (fichier reçu).
-- yt_code en utf8mb4_bin : YouTube distingue les majuscules.
CREATE TABLE IF NOT EXISTS `audio_files` (
  `id` char(36) NOT NULL,
  `fk_user` int(11) NOT NULL,
  `yt_code` varchar(11) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  `size` int(11) NOT NULL DEFAULT 0,
  `updated_at` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_audio_files_user_code` (`fk_user`, `yt_code`),
  CONSTRAINT `fk_audio_files_user` FOREIGN KEY (`fk_user`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
