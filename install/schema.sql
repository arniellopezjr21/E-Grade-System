-- Buong schema para sa bagong install. Awtomatikong binuo mula sa install/migrations/ (tests/build_schema.sh).
-- Para sa live na database, gamitin ang migrate.php sa halip nito.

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
-- 002: DepEd School Forms (SF1-SF10) para sa mga K-12 na paaralan.
-- Ligtas ulitin: nilalaktawan ng migrate.php ang table/column/index na naroon na.

ALTER TABLE users MODIFY role ENUM('superadmin','school_head','teacher') NOT NULL DEFAULT 'teacher';

CREATE TABLE IF NOT EXISTS school_years (
  school_id INT UNSIGNED NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NULL,
  PRIMARY KEY (school_id, school_year),
  CONSTRAINT fk_sy_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sections (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id INT UNSIGNED NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  grade_level VARCHAR(4) NOT NULL,
  name VARCHAR(60) NOT NULL,
  adviser_id INT UNSIGNED NULL,
  track VARCHAR(80) NOT NULL DEFAULT '',
  strand VARCHAR(80) NOT NULL DEFAULT '',
  curriculum VARCHAR(80) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sections (school_id, school_year, grade_level, name),
  KEY ix_sections_adviser (adviser_id),
  CONSTRAINT fk_sections_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
  CONSTRAINT fk_sections_adviser FOREIGN KEY (adviser_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id INT UNSIGNED NOT NULL,
  lrn CHAR(12) NOT NULL,
  last_name VARCHAR(80) NOT NULL,
  first_name VARCHAR(80) NOT NULL,
  middle_name VARCHAR(80) NOT NULL DEFAULT '',
  name_ext VARCHAR(10) NOT NULL DEFAULT '',
  sex ENUM('M','F') NOT NULL,
  birthdate DATE NULL,
  birth_place VARCHAR(80) NOT NULL DEFAULT '',
  mother_tongue VARCHAR(60) NOT NULL DEFAULT '',
  ip_group VARCHAR(60) NOT NULL DEFAULT '',
  religion VARCHAR(60) NOT NULL DEFAULT '',
  addr_street VARCHAR(120) NOT NULL DEFAULT '',
  addr_barangay VARCHAR(80) NOT NULL DEFAULT '',
  addr_city VARCHAR(80) NOT NULL DEFAULT '',
  addr_province VARCHAR(80) NOT NULL DEFAULT '',
  father_name VARCHAR(150) NOT NULL DEFAULT '',
  mother_maiden_name VARCHAR(150) NOT NULL DEFAULT '',
  guardian_name VARCHAR(150) NOT NULL DEFAULT '',
  guardian_relationship VARCHAR(40) NOT NULL DEFAULT '',
  contact_no VARCHAR(40) NOT NULL DEFAULT '',
  learning_modality VARCHAR(40) NOT NULL DEFAULT '',
  remarks VARCHAR(255) NOT NULL DEFAULT '',
  eligibility TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_students_lrn (school_id, lrn),
  KEY ix_students_name (school_id, last_name, first_name),
  CONSTRAINT fk_students_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enrolments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  section_id INT UNSIGNED NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  status ENUM('enrolled','transferred_in','transferred_out','dropped','late_enrolee') NOT NULL DEFAULT 'enrolled',
  entry_code VARCHAR(4) NOT NULL DEFAULT '',
  date_enrolled DATE NOT NULL,
  effective_date DATE NULL,
  remarks VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_enrol_student_sy (student_id, school_year),
  KEY ix_enrol_section (section_id, status),
  CONSTRAINT fk_enrol_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_enrol_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE classes ADD COLUMN section_id INT UNSIGNED NULL;
ALTER TABLE classes ADD COLUMN learning_area VARCHAR(80) NOT NULL DEFAULT '';
ALTER TABLE classes ADD KEY ix_classes_section (section_id);
ALTER TABLE classes ADD CONSTRAINT fk_classes_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE SET NULL;

ALTER TABLE learners ADD COLUMN student_id INT UNSIGNED NULL;
ALTER TABLE learners ADD KEY ix_learners_student (student_id, class_id);
ALTER TABLE learners ADD CONSTRAINT fk_learners_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS school_days (
  section_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  PRIMARY KEY (section_id, day),
  CONSTRAINT fk_sdays_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance (
  section_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  att_date DATE NOT NULL,
  status ENUM('present','absent','tardy') NOT NULL,
  PRIMARY KEY (section_id, att_date, student_id),
  KEY ix_att_student (student_id, att_date),
  CONSTRAINT fk_att_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE,
  CONSTRAINT fk_att_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS health_records (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  section_id INT UNSIGNED NOT NULL,
  measured_on DATE NOT NULL,
  weight_kg DECIMAL(5,2) NOT NULL,
  height_m DECIMAL(4,2) NOT NULL,
  bmi DECIMAL(5,2) NOT NULL,
  bmi_category VARCHAR(20) NOT NULL DEFAULT '',
  hfa_category VARCHAR(20) NOT NULL DEFAULT '',
  remarks VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_health (section_id, student_id, measured_on),
  KEY ix_health_student (student_id),
  CONSTRAINT fk_health_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE,
  CONSTRAINT fk_health_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS books (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id INT UNSIGNED NOT NULL,
  grade_level VARCHAR(4) NOT NULL DEFAULT '',
  learning_area VARCHAR(80) NOT NULL,
  title VARCHAR(150) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_books_school (school_id, grade_level),
  CONSTRAINT fk_books_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS book_issuances (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  book_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  section_id INT UNSIGNED NOT NULL,
  date_issued DATE NULL,
  date_returned DATE NULL,
  code VARCHAR(4) NOT NULL DEFAULT '',
  remarks VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_issuance (section_id, book_id, student_id),
  KEY ix_issuance_student (student_id),
  CONSTRAINT fk_issuance_book FOREIGN KEY (book_id) REFERENCES books (id) ON DELETE CASCADE,
  CONSTRAINT fk_issuance_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE,
  CONSTRAINT fk_issuance_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  full_name VARCHAR(150) NOT NULL,
  employee_no VARCHAR(30) NOT NULL DEFAULT '',
  sex ENUM('M','F') NOT NULL DEFAULT 'F',
  category ENUM('teaching','teaching_related','non_teaching') NOT NULL DEFAULT 'teaching',
  position VARCHAR(80) NOT NULL DEFAULT '',
  appointment VARCHAR(60) NOT NULL DEFAULT '',
  fund_source VARCHAR(60) NOT NULL DEFAULT '',
  highest_degree VARCHAR(100) NOT NULL DEFAULT '',
  major VARCHAR(80) NOT NULL DEFAULT '',
  minor VARCHAR(80) NOT NULL DEFAULT '',
  ancillary VARCHAR(200) NOT NULL DEFAULT '',
  remarks VARCHAR(200) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_personnel_user (user_id),
  KEY ix_personnel_school (school_id),
  CONSTRAINT fk_personnel_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE,
  CONSTRAINT fk_personnel_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_loads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  personnel_id INT UNSIGNED NOT NULL,
  subject VARCHAR(120) NOT NULL,
  days VARCHAR(20) NOT NULL DEFAULT 'M-F',
  time_from TIME NULL,
  time_to TIME NULL,
  minutes_per_week INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY ix_loads_personnel (personnel_id),
  CONSTRAINT fk_loads_personnel FOREIGN KEY (personnel_id) REFERENCES personnel (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sf9_values (
  section_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  term TINYINT UNSIGNED NOT NULL,
  behavior VARCHAR(20) NOT NULL,
  mark VARCHAR(4) NOT NULL,
  PRIMARY KEY (section_id, student_id, term, behavior),
  CONSTRAINT fk_values_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE,
  CONSTRAINT fk_values_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS remedials (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  section_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  learning_area VARCHAR(80) NOT NULL,
  date_from DATE NULL,
  date_to DATE NULL,
  remedial_mark DECIMAL(5,2) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_remedial (section_id, student_id, learning_area),
  CONSTRAINT fk_remedial_section FOREIGN KEY (section_id) REFERENCES sections (id) ON DELETE CASCADE,
  CONSTRAINT fk_remedial_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sf10_external (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id INT UNSIGNED NOT NULL,
  school_name VARCHAR(150) NOT NULL,
  school_code VARCHAR(20) NOT NULL DEFAULT '',
  district VARCHAR(80) NOT NULL DEFAULT '',
  division VARCHAR(80) NOT NULL DEFAULT '',
  region VARCHAR(60) NOT NULL DEFAULT '',
  grade_level VARCHAR(4) NOT NULL,
  section_name VARCHAR(60) NOT NULL DEFAULT '',
  school_year VARCHAR(9) NOT NULL,
  adviser_name VARCHAR(150) NOT NULL DEFAULT '',
  general_average VARCHAR(10) NOT NULL DEFAULT '',
  grades TEXT NULL,
  PRIMARY KEY (id),
  KEY ix_sf10x_student (student_id),
  CONSTRAINT fk_sf10x_student FOREIGN KEY (student_id) REFERENCES students (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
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
-- 004: sino ang gumawa ng section (para sa teacher na gumawa ng section bilang subject teacher habang wala pang adviser)
ALTER TABLE sections ADD COLUMN created_by INT UNSIGNED NULL;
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
-- 007: iisang settings table ng mga threshold (descriptor, promotion, honors, ranggo, SF2, MPS, Phil-IRI); status na NLS (No Longer in School)
CREATE TABLE IF NOT EXISTS grading_rules (
  name VARCHAR(40) NOT NULL,
  value TEXT NOT NULL,
  updated_by_name VARCHAR(150) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE enrolments MODIFY status ENUM('enrolled','transferred_in','transferred_out','dropped','late_enrolee','nls') NOT NULL DEFAULT 'enrolled';
-- 008: logo ng paaralan (para sa login page at sa header ng mga ulat). Bagong table lang; walang binabago o binuburang datos.
CREATE TABLE IF NOT EXISTS school_logos (
  school_id INT UNSIGNED NOT NULL,
  mime VARCHAR(30) NOT NULL,
  data MEDIUMTEXT NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (school_id),
  CONSTRAINT fk_logo_school FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
