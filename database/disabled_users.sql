-- À importer une fois sur une base MariaDB créée avant la désactivation de comptes.
CREATE TABLE IF NOT EXISTS `disabled_users` (
  `fk_user` int(11) NOT NULL,
  `disabled_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`fk_user`),
  CONSTRAINT `fk_disabled_users_user` FOREIGN KEY (`fk_user`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
