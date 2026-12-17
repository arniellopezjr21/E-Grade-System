-- 001: Base schema ng Multi-School E-Grade System (schools, users, class records)
CREATE TABLE IF NOT EXISTS schools (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  school_code VARCHAR(20) NOT NULL DEFAULT '',
  level ENUM('k12','college') NOT NULL DEFAULT 'k12',
  region VARCHAR(60) NOT NULL DEFAULT '',
  division VARCHAR(80) NOT NULL DEFAULT '',
  district VARCHAR(80) NOT NULL DEFAULT '',
  address VARCHAR(200) NOT NULL DEFAULT '',
  head_name VARCHAR(150) NOT NULL DEFAULT '',
  current_sy VARCHAR(9) NOT NULL DEFAULT '',
  settings TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(60) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  role ENUM('superadmin','teacher') NOT NULL DEFAULT 'teacher',
  school_id INT UNSIGNED NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  KEY ix_users_school (school_id),
  CONSTRAINT fk_users_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS classes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id INT UNSIGNED NOT NULL,
  teacher_id INT UNSIGNED NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  subject VARCHAR(120) NOT NULL,
  grade_level VARCHAR(20) NOT NULL DEFAULT '',
  section_label VARCHAR(60) NOT NULL DEFAULT '',
  semester TINYINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_classes_school_sy (school_id, school_year),
  KEY ix_classes_teacher (teacher_id),
  CONSTRAINT fk_classes_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
  CONSTRAINT fk_classes_teacher FOREIGN KEY (teacher_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learners (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  class_id INT UNSIGNED NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  middle_name VARCHAR(80) NOT NULL DEFAULT '',
  sex ENUM('M','F') NOT NULL DEFAULT 'M',
  PRIMARY KEY (id),
  KEY ix_learners_class (class_id),
  CONSTRAINT fk_learners_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  class_id INT UNSIGNED NOT NULL,
  term TINYINT UNSIGNED NOT NULL,
  component VARCHAR(4) NOT NULL,
  title VARCHAR(100) NOT NULL,
  max_score DECIMAL(7,2) NOT NULL,
  item_date DATE NULL,
  PRIMARY KEY (id),
  KEY ix_items_class_term (class_id, term, component),
  CONSTRAINT fk_items_class FOREIGN KEY (class_id) REFERENCES classes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS scores (
  item_id INT UNSIGNED NOT NULL,
  learner_id INT UNSIGNED NOT NULL,
  score DECIMAL(7,2) NOT NULL,
  PRIMARY KEY (item_id, learner_id),
  KEY ix_scores_learner (learner_id),
  CONSTRAINT fk_scores_item FOREIGN KEY (item_id) REFERENCES items (id) ON DELETE CASCADE,
  CONSTRAINT fk_scores_learner FOREIGN KEY (learner_id) REFERENCES learners (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
