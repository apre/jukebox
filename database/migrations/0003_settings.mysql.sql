-- Réglages du site (inscriptions…), une ligne par réglage modifié.
CREATE TABLE IF NOT EXISTS `app_settings` (
  `name` varchar(50) NOT NULL,
  `value` varchar(255) NOT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Préférences de chaque compte : une ligne par réglage choisi, le reste suit les valeurs par défaut.
CREATE TABLE IF NOT EXISTS `user_settings` (
  `fk_user` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `value` varchar(255) NOT NULL,
  PRIMARY KEY (`fk_user`, `name`),
  CONSTRAINT `fk_user_settings_user` FOREIGN KEY (`fk_user`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
