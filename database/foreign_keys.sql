SET NAMES utf8mb4;

ALTER TABLE `sessions`
  ADD CONSTRAINT `fk_sessions_user` FOREIGN KEY (`fk_user`) REFERENCES `users` (`id`) ON DELETE CASCADE;

ALTER TABLE `playlist`
  ADD CONSTRAINT `fk_playlist_session` FOREIGN KEY (`fk_session`) REFERENCES `sessions` (`id`) ON DELETE CASCADE;
