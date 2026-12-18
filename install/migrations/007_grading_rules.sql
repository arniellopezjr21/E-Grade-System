-- 007: iisang settings table ng mga threshold (descriptor, promotion, honors, ranggo, SF2, MPS, Phil-IRI); status na NLS (No Longer in School)
CREATE TABLE IF NOT EXISTS grading_rules (
  name VARCHAR(40) NOT NULL,
  value TEXT NOT NULL,
  updated_by_name VARCHAR(150) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE enrolments MODIFY status ENUM('enrolled','transferred_in','transferred_out','dropped','late_enrolee','nls') NOT NULL DEFAULT 'enrolled';
