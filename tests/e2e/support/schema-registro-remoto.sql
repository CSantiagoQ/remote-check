-- Estructura adicional para el caso de registro remoto; cargar después de schema-login.sql.
CREATE TABLE `tokens_registro` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `token` varchar(128) NOT NULL,
  `id_usuario` int(10) unsigned NOT NULL,
  `id_admin` int(10) unsigned NOT NULL,
  `periodo_numero` varchar(10) NOT NULL,
  `fecha_expiracion` datetime NOT NULL,
  `estado` enum('activo','intentando','esperando','aprobado','fallo','expirado') NOT NULL DEFAULT 'activo',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  KEY `idx_usuario` (`id_usuario`),
  KEY `idx_admin` (`id_admin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `aprobaciones_fotos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_token` int(10) unsigned NOT NULL,
  `id_usuario` int(10) unsigned NOT NULL,
  `id_admin_generador` int(10) unsigned NOT NULL,
  `foto_nombre` varchar(255) NOT NULL,
  `estado` enum('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
  `motivo_rechazo` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_token` (`id_token`),
  KEY `idx_usuario` (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `asistencias_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int(11) NOT NULL,
  `operario_id` int(11) DEFAULT NULL,
  `periodo_numero` varchar(10) NOT NULL,
  `exito` char(1) NOT NULL DEFAULT 'F',
  `contador_fallos` int(10) unsigned DEFAULT NULL,
  `foto_nombre` varchar(20) DEFAULT NULL,
  `face_id` varchar(50) DEFAULT NULL,
  `pdf_nombre` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `significado_exito` varchar(20) GENERATED ALWAYS AS (case `exito` when 'A' then 'Autoservicio' when 'P' then 'Presencial' when 'R' then 'Registro' when 'C' then 'Cambio de foto' when 'F' then 'Fallido' when 'I' then 'Fallo Interno' when 'E' then 'Especial' when 'X' then 'Fallido de Especial' else 'Desconocido' end) VIRTUAL,
  PRIMARY KEY (`id`),
  KEY `idx_usuario_periodo` (`usuario_id`,`periodo_numero`),
  KEY `idx_periodo_numero` (`periodo_numero`),
  KEY `fk_acred_operario` (`operario_id`),
  KEY `idx_usuario_periodo_fec` (`usuario_id`,`periodo_numero`,`created_at`),
  CONSTRAINT `fk_acred_operario` FOREIGN KEY (`operario_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_acred_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `asistencias_motivos_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `acreditacion_id` int(10) unsigned NOT NULL,
  `motivo` varchar(255) NOT NULL,
  `operario_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_acreditacion_id` (`acreditacion_id`),
  KEY `fk_motivo_operario` (`operario_id`),
  CONSTRAINT `fk_motivo_acreditacion` FOREIGN KEY (`acreditacion_id`) REFERENCES `asistencias_history` (`id`),
  CONSTRAINT `fk_motivo_operario` FOREIGN KEY (`operario_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `asistencias_periodos_history` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `numero_periodo` varchar(10) NOT NULL,
  `fecha_inicio` datetime NOT NULL,
  `fecha_fin` datetime NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1=activo, 0=inactivo',
  `periodo_anterior` varchar(10) DEFAULT NULL,
  `id_usuario_apertura` int(11) DEFAULT NULL,
  `rol_usuario_apertura` varchar(20) DEFAULT NULL,
  `usuarios_reseteados` int(10) unsigned DEFAULT NULL,
  `tokens_expirados` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_numero_periodo` (`numero_periodo`),
  KEY `idx_activo` (`activo`),
  KEY `idx_numero_periodo` (`numero_periodo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
