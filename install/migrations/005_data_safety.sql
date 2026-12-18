-- 005: Recycle Bin (kopya ng binura, puwedeng ibalik) at mga backup ng database
CREATE TABLE IF NOT EXISTS recycle_bin (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id INT UNSIGNED NULL,
  kind VARCHAR(20) NOT NULL,
  label VARCHAR(200) NOT NULL DEFAULT '',
  payload LONGTEXT NOT NULL,
  deleted_by INT UNSIGNED NULL,
  deleted_by_name VARCHAR(150) NOT NULL DEFAULT '',
  deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_recycle_school (school_id, deleted_at),
  KEY ix_recycle_user (deleted_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS backups (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  kind VARCHAR(10) NOT NULL DEFAULT 'manual',
  n_rows INT UNSIGNED NOT NULL DEFAULT 0,
  bytes INT UNSIGNED NOT NULL DEFAULT 0,
  payload LONGBLOB NOT NULL,
  created_by_name VARCHAR(150) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_backups_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
