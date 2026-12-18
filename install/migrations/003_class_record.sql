-- 003: class record - bigat kada subject, lock, mga pirma, manual override ng marka; contact at motto ng paaralan
ALTER TABLE classes ADD COLUMN weights VARCHAR(120) NULL;
ALTER TABLE classes ADD COLUMN locked TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE classes ADD COLUMN signatories TEXT NULL;
ALTER TABLE classes ADD COLUMN subject_teacher VARCHAR(150) NOT NULL DEFAULT '';
ALTER TABLE schools ADD COLUMN contact VARCHAR(120) NOT NULL DEFAULT '';
ALTER TABLE schools ADD COLUMN motto VARCHAR(200) NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS grade_overrides (
  class_id INT UNSIGNED NOT NULL,
  learner_id INT UNSIGNED NOT NULL,
  term TINYINT UNSIGNED NOT NULL,
  grade TINYINT UNSIGNED NOT NULL,
  set_by INT UNSIGNED NULL,
  set_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (class_id, learner_id, term),
  KEY ix_ov_learner (learner_id),
  CONSTRAINT fk_ov_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE,
  CONSTRAINT fk_ov_learner FOREIGN KEY (learner_id) REFERENCES learners (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
