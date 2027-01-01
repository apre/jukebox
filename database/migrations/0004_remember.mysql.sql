-- « Rester connecté » : une ligne par appareil. Le jeton lui-même n’est que dans le cookie.
CREATE TABLE IF NOT EXISTS `remember_tokens` (
  `token_hash` char(64) NOT NULL,
  `fk_user` int(11) NOT NULL,
  `expires_at` int(11) NOT NULL,
  PRIMARY KEY (`token_hash`),
  KEY `idx_remember_tokens_user` (`fk_user`),
  CONSTRAINT `fk_remember_tokens_user` FOREIGN KEY (`fk_user`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
