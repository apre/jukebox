-- Une ligne par appareil. wrapped_key : clé du compte chiffrée pour cet appareil par le
-- conteneur, NULL tant qu’il n’a pas répondu.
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

-- Une ligne par titre et par compte. status : pending, working, ready ou failed.
-- yt_code en utf8mb4_bin : YouTube distingue les majuscules.
CREATE TABLE IF NOT EXISTS `audio_files` (
  `id` char(36) NOT NULL,
  `fk_user` int(11) NOT NULL,
  `yt_code` varchar(11) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  `attempts` int(11) NOT NULL DEFAULT 0,
  `error` varchar(20) DEFAULT NULL,
  `size` int(11) DEFAULT NULL,
  `updated_at` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_audio_files_user_code` (`fk_user`, `yt_code`),
  KEY `idx_audio_files_status` (`status`, `updated_at`),
  CONSTRAINT `fk_audio_files_user` FOREIGN KEY (`fk_user`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
