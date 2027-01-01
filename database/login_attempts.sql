-- À importer une fois sur une base MariaDB créée avant la limite de connexion.
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip` varchar(45) NOT NULL,
  `email_hash` char(64) NOT NULL,
  `attempted_at` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_ip` (`ip`, `email_hash`),
  KEY `idx_login_attempts_date` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
