-- CronoDev 2027: tablas de la primera versión.
-- Un grado se identifica por su cohorte (año de ingreso), que no cambia.
-- El ciclo se guarda por semestre en "matriculas" para conservar el historial.

CREATE TABLE IF NOT EXISTS semestres (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  anio SMALLINT UNSIGNED NOT NULL,
  numero TINYINT UNSIGNED NOT NULL COMMENT '1 = marzo a julio, 2 = agosto a diciembre',
  fecha_inicio DATE NOT NULL,
  fecha_fin DATE NOT NULL,
  UNIQUE KEY uq_semestre (anio, numero)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alumnos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(20) NOT NULL,
  apellidos VARCHAR(80) NOT NULL,
  nombres VARCHAR(80) NOT NULL,
  cohorte SMALLINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_codigo (codigo),
  KEY idx_cohorte (cohorte)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(40) NOT NULL,
  clave_hash VARCHAR(255) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  cargo VARCHAR(60) NOT NULL DEFAULT '',
  rol ENUM('junta_carrera','junta_semestre') NOT NULL,
  cohorte SMALLINT UNSIGNED NULL COMMENT 'Solo para junta_semestre',
  alumno_id INT UNSIGNED NULL COMMENT 'La persona de la junta como alumno, para que esté en las listas',
  sin_lista TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = cuenta técnica, no es de un alumno',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  debe_cambiar_clave TINYINT(1) NOT NULL DEFAULT 1,
  intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_hasta DATETIME NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_usuario (usuario),
  UNIQUE KEY uq_usuario_alumno (alumno_id),
  FOREIGN KEY (alumno_id) REFERENCES alumnos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS matriculas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  alumno_id INT UNSIGNED NOT NULL,
  semestre_id INT UNSIGNED NOT NULL,
  ciclo TINYINT UNSIGNED NOT NULL,
  estado ENUM('Activo','Retirado','Reserva') NOT NULL DEFAULT 'Activo',
  UNIQUE KEY uq_matricula (alumno_id, semestre_id),
  FOREIGN KEY (alumno_id) REFERENCES alumnos(id),
  FOREIGN KEY (semestre_id) REFERENCES semestres(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eventos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(120) NOT NULL,
  etiqueta ENUM('PASACALLE','ANIV','ACAD','FER','CONM') NOT NULL,
  fecha_inicio DATE NOT NULL,
  fecha_fin DATE NOT NULL,
  hora_inicio TIME NULL,
  hora_fin TIME NULL,
  lugar VARCHAR(160) NOT NULL DEFAULT '',
  punto_encuentro VARCHAR(160) NOT NULL DEFAULT '',
  indicaciones VARCHAR(400) NOT NULL DEFAULT '',
  asistencia ENUM('Obligatoria','Participativa','Sin observación') NOT NULL COMMENT 'Las dos primeras llevan lista y solo Obligatoria cuenta en el porcentaje',
  estado ENUM('Borrador','Publicado','Cancelado') NOT NULL DEFAULT 'Borrador',
  creado_por INT UNSIGNED NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fechas (fecha_inicio, fecha_fin),
  FOREIGN KEY (creado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evento_grados (
  evento_id INT UNSIGNED NOT NULL,
  cohorte SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (evento_id, cohorte),
  FOREIGN KEY (evento_id) REFERENCES eventos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS avisos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  evento_id INT UNSIGNED NOT NULL,
  mensaje VARCHAR(600) NOT NULL,
  motivo VARCHAR(120) NOT NULL,
  publicado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vigente_hasta DATE NOT NULL,
  FOREIGN KEY (evento_id) REFERENCES eventos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  evento_id INT UNSIGNED NOT NULL,
  cohorte SMALLINT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  estado ENUM('Abierta','Cerrada') NOT NULL DEFAULT 'Abierta',
  cerrada_por INT UNSIGNED NULL,
  cerrada_en DATETIME NULL,
  UNIQUE KEY uq_lista (evento_id, cohorte, fecha),
  FOREIGN KEY (evento_id) REFERENCES eventos(id),
  FOREIGN KEY (cerrada_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asistencias (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lista_id INT UNSIGNED NOT NULL,
  alumno_id INT UNSIGNED NOT NULL,
  estado ENUM('Asistió','Falta') NULL COMMENT 'NULL = pendiente, y al cerrar la lista pasa a Falta',
  marcado_por INT UNSIGNED NULL,
  marcado_en DATETIME NULL,
  UNIQUE KEY uq_asistencia (lista_id, alumno_id),
  FOREIGN KEY (lista_id) REFERENCES listas(id),
  FOREIGN KEY (alumno_id) REFERENCES alumnos(id),
  FOREIGN KEY (marcado_por) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS historial (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NULL,
  accion VARCHAR(40) NOT NULL,
  tabla VARCHAR(30) NOT NULL,
  registro_id INT UNSIGNED NOT NULL,
  valor_anterior TEXT NULL,
  valor_nuevo TEXT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_registro (tabla, registro_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fechas aproximadas: la junta de carrera las ajusta en Semestres, donde también registra los demás.
INSERT IGNORE INTO semestres (anio, numero, fecha_inicio, fecha_fin) VALUES
  (2027, 1, '2027-03-01', '2027-07-31'),
  (2027, 2, '2027-08-01', '2027-12-31');
