SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `sessions`
  ADD COLUMN `fk_user` int(11) NULL DEFAULT NULL AFTER `id`,
  ADD COLUMN `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `public`,
  MODIFY `nom` varchar(255) NOT NULL,
  MODIFY `hash` varchar(64) NOT NULL,
  ADD UNIQUE KEY `uq_sessions_hash` (`hash`),
  ADD KEY `idx_sessions_user` (`fk_user`),
  ADD KEY `idx_sessions_public` (`public`);

ALTER TABLE `playlist`
  ADD COLUMN `position` int(11) NOT NULL DEFAULT 0 AFTER `fk_session`,
  ADD KEY `idx_playlist_session_position` (`fk_session`, `position`);

UPDATE `playlist` AS p
INNER JOIN (
  SELECT `id`, ROW_NUMBER() OVER (PARTITION BY `fk_session` ORDER BY `id`) AS `new_position`
  FROM `playlist`
) AS ranked ON ranked.`id` = p.`id`
SET p.`position` = ranked.`new_position`;
