-- Estructura de MariaDB para login y sus pantallas de destino; sin filas de origen.
CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `rfc` varchar(20) DEFAULT NULL,
  `curp` varchar(18) NOT NULL DEFAULT 'N/A',
  `first_last_name` varchar(75) DEFAULT NULL,
  `second_last_name` varchar(75) DEFAULT NULL,
  `user_names` varchar(100) DEFAULT NULL,
  `zip_code` varchar(8) DEFAULT NULL,
  `email` tinytext DEFAULT NULL,
  `phone_number` varchar(10) DEFAULT NULL,
  `photo_name` varchar(15) NOT NULL DEFAULT 'sinFoto.png',
  `user_state` char(1) NOT NULL DEFAULT 'A',
  `password` varchar(255) NOT NULL,
  `role` enum('USER','OPERADOR','ADMIN') NOT NULL DEFAULT 'USER',
  `verified_period` varchar(10) DEFAULT NULL,
  `verified` char(1) DEFAULT NULL COMMENT 'S = verificado, NULL = pendiente',
  `last_attendance_id` int(10) unsigned DEFAULT NULL,
  `face_id` varchar(50) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `full_name` varchar(250) GENERATED ALWAYS AS (if(`second_last_name` = _utf8mb4'',concat(`user_names`,_utf8mb4' ',`first_last_name`),concat(`user_names`,_utf8mb4' ',`first_last_name`,_utf8mb4' ',`second_last_name`))) VIRTUAL,
  `full_name_by_lastnames` varchar(250) GENERATED ALWAYS AS (if(`second_last_name` = _utf8mb4'',concat(`first_last_name`,_utf8mb4' ',`user_names`),concat(`first_last_name`,_utf8mb4' ',`second_last_name`,_utf8mb4' ',`user_names`))) VIRTUAL,
  PRIMARY KEY (`user_id`),
  KEY `cbenprimerapellido` (`first_last_name`,`second_last_name`,`user_names`),
  KEY `benenombre` (`full_name`),
  KEY `benapellidonom` (`full_name_by_lastnames`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `auth_sessions` (
  `token_hash` char(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `expires_at` bigint unsigned NOT NULL,
  PRIMARY KEY (`token_hash`),
  KEY (`user_id`, `expires_at`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `cfg_asistencias` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `max_intentos_remotos` tinyint(3) unsigned NOT NULL DEFAULT 5,
  `max_intentos_locales` tinyint(3) unsigned NOT NULL DEFAULT 3,
  `periodo_meses` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `periodo_activo` varchar(10) DEFAULT NULL COMMENT 'Número de periodo activo (YYYY-NN). Nulo si ninguno.',
  `created_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
