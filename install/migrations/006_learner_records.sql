-- 006: tala ng pag-uugali (behavior log) at antas ng pagbasa (Phil-IRI) ng bawat learner
CREATE TABLE IF NOT EXISTS behavior_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  section_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  log_date DATE NOT NULL,
  category VARCHAR(20) NOT NULL DEFAULT 'note',
  note VARCHAR(600) NOT NULL,
  action_taken VARCHAR(300) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_by_name VARCHAR(150) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_behavior_section (section_id, log_date),
  KEY ix_behavior_student (student_id),
  CONSTRAINT fk_behavior_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE,
  CONSTRAINT fk_behavior_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reading_records (
  section_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  language VARCHAR(10) NOT NULL,
  period VARCHAR(10) NOT NULL,
  level VARCHAR(20) NOT NULL DEFAULT '',
  word_pct DECIMAL(5,2) NULL,
  comp_pct DECIMAL(5,2) NULL,
  test_date DATE NULL,
  remarks VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (section_id, student_id, language, period),
  KEY ix_reading_student (student_id),
  CONSTRAINT fk_reading_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE,
  CONSTRAINT fk_reading_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
