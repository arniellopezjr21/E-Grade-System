-- 008: logo ng paaralan (para sa login page at sa header ng mga ulat). Bagong table lang; walang binabago o binuburang datos.
CREATE TABLE IF NOT EXISTS school_logos (
  school_id INT UNSIGNED NOT NULL,
  mime VARCHAR(30) NOT NULL,
  data MEDIUMTEXT NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (school_id),
  CONSTRAINT fk_logo_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
