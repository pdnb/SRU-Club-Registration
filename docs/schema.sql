-- Club Registration — MySQL 8 design DDL (reference only)
-- Not a runnable migration set; map to Laravel migrations later.
-- Charset/collation: utf8mb4 / utf8mb4_unicode_ci

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Identity & eligibility
-- ---------------------------------------------------------------------------

CREATE TABLE users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  email VARCHAR(255) NULL,
  student_code VARCHAR(32) NULL,
  phone VARCHAR(32) NULL,
  password VARCHAR(255) NULL,
  auth_provider ENUM('sso', 'student_code', 'local') NOT NULL DEFAULT 'student_code',
  external_subject VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at TIMESTAMP NULL,
  remember_token VARCHAR(100) NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY users_email_unique (email),
  UNIQUE KEY users_student_code_unique (student_code),
  UNIQUE KEY users_external_subject_unique (external_subject),
  KEY users_auth_provider_index (auth_provider),
  KEY users_phone_index (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_profiles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('eligible', 'ineligible', 'graduated', 'suspended') NOT NULL DEFAULT 'eligible',
  faculty_code VARCHAR(32) NULL,
  major_code VARCHAR(32) NULL,
  study_year TINYINT UNSIGNED NULL,
  synced_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY student_profiles_user_id_unique (user_id),
  KEY student_profiles_status_index (status),
  CONSTRAINT student_profiles_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Academic calendar
-- ---------------------------------------------------------------------------

CREATE TABLE academic_years (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(16) NOT NULL,
  name VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY academic_years_code_unique (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE registration_rounds (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  academic_year_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(255) NOT NULL,
  status ENUM('draft', 'scheduled', 'waiting_room', 'open', 'closed', 'cancelled')
    NOT NULL DEFAULT 'draft',
  waiting_room_opens_at TIMESTAMP NULL,
  opens_at TIMESTAMP NULL,
  closes_at TIMESTAMP NULL,
  allow_cancel TINYINT(1) NOT NULL DEFAULT 1,
  virtual_queue_enabled TINYINT(1) NOT NULL DEFAULT 0,
  virtual_queue_admit_rate INT UNSIGNED NULL COMMENT 'admissions per minute',
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  KEY registration_rounds_status_opens_at_index (status, opens_at),
  CONSTRAINT registration_rounds_academic_year_id_foreign
    FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Clubs
-- ---------------------------------------------------------------------------

CREATE TABLE clubs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  registration_round_id BIGINT UNSIGNED NOT NULL,
  slug VARCHAR(128) NOT NULL,
  name VARCHAR(255) NOT NULL,
  eligibility_rules JSON NULL,
  is_open TINYINT(1) NOT NULL DEFAULT 0,
  allow_cancel TINYINT(1) NOT NULL DEFAULT 1,
  allow_waitlist TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  deleted_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY clubs_round_slug_unique (registration_round_id, slug),
  KEY clubs_is_open_index (is_open),
  CONSTRAINT clubs_registration_round_id_foreign
    FOREIGN KEY (registration_round_id) REFERENCES registration_rounds (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE club_quotas (
  club_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  capacity INT UNSIGNED NOT NULL,
  registered_count INT UNSIGNED NOT NULL DEFAULT 0,
  version INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NULL,
  CONSTRAINT club_quotas_capacity_check CHECK (registered_count <= capacity),
  CONSTRAINT club_quotas_club_id_foreign
    FOREIGN KEY (club_id) REFERENCES clubs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE club_media (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  club_id BIGINT UNSIGNED NOT NULL,
  type ENUM('image', 'video') NOT NULL,
  url VARCHAR(2048) NOT NULL,
  thumbnail_url VARCHAR(2048) NULL,
  title VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  KEY club_media_club_id_sort_index (club_id, sort_order),
  CONSTRAINT club_media_club_id_foreign
    FOREIGN KEY (club_id) REFERENCES clubs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE club_schedules (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  club_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  starts_at TIMESTAMP NULL,
  ends_at TIMESTAMP NULL,
  location VARCHAR(255) NULL,
  notes TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  KEY club_schedules_club_id_sort_index (club_id, sort_order),
  CONSTRAINT club_schedules_club_id_foreign
    FOREIGN KEY (club_id) REFERENCES clubs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE club_user (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  club_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(64) NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY club_user_unique (club_id, user_id),
  CONSTRAINT club_user_club_id_foreign
    FOREIGN KEY (club_id) REFERENCES clubs (id) ON DELETE CASCADE,
  CONSTRAINT club_user_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Registrations & waitlist
-- ---------------------------------------------------------------------------

CREATE TABLE registrations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  club_id BIGINT UNSIGNED NOT NULL,
  registration_round_id BIGINT UNSIGNED NOT NULL,
  status ENUM('confirmed', 'waitlisted', 'cancelled') NOT NULL,
  receipt_number VARCHAR(32) NULL,
  confirmed_at TIMESTAMP NULL,
  cancelled_at TIMESTAMP NULL,
  cancel_reason VARCHAR(255) NULL,
  -- MySQL: NULLs do not collide in UNIQUE — enforces one active (confirmed|waitlisted) per round
  active_slot TINYINT UNSIGNED
    GENERATED ALWAYS AS (IF(status IN ('confirmed', 'waitlisted'), 1, NULL)) STORED,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY registrations_user_round_active_unique (user_id, registration_round_id, active_slot),
  UNIQUE KEY registrations_receipt_number_unique (receipt_number),
  KEY registrations_club_status_index (club_id, status),
  KEY registrations_round_status_confirmed_index (registration_round_id, status, confirmed_at),
  KEY registrations_user_id_index (user_id),
  CONSTRAINT registrations_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT registrations_club_id_foreign
    FOREIGN KEY (club_id) REFERENCES clubs (id) ON DELETE RESTRICT,
  CONSTRAINT registrations_registration_round_id_foreign
    FOREIGN KEY (registration_round_id) REFERENCES registration_rounds (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE waitlist_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  club_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  registration_id BIGINT UNSIGNED NOT NULL,
  position INT UNSIGNED NOT NULL,
  status ENUM('active', 'promoted', 'withdrawn', 'expired') NOT NULL DEFAULT 'active',
  promoted_at TIMESTAMP NULL,
  notified_at TIMESTAMP NULL,
  active_slot TINYINT UNSIGNED
    GENERATED ALWAYS AS (IF(status = 'active', 1, NULL)) STORED,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY waitlist_club_user_active_unique (club_id, user_id, active_slot),
  UNIQUE KEY waitlist_registration_id_unique (registration_id),
  KEY waitlist_club_status_position_index (club_id, status, position),
  CONSTRAINT waitlist_entries_club_id_foreign
    FOREIGN KEY (club_id) REFERENCES clubs (id) ON DELETE RESTRICT,
  CONSTRAINT waitlist_entries_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
  CONSTRAINT waitlist_entries_registration_id_foreign
    FOREIGN KEY (registration_id) REFERENCES registrations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE registration_intents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  club_id BIGINT UNSIGNED NOT NULL,
  registration_round_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(32) NOT NULL,
  desired_action VARCHAR(16) NOT NULL,
  idempotency_key CHAR(36) NOT NULL,
  failure_reason TEXT NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  KEY registration_intents_user_round_status_index (user_id, registration_round_id, status),
  KEY registration_intents_round_status_index (registration_round_id, status),
  CONSTRAINT registration_intents_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT registration_intents_club_id_foreign
    FOREIGN KEY (club_id) REFERENCES clubs (id) ON DELETE CASCADE,
  CONSTRAINT registration_intents_registration_round_id_foreign
    FOREIGN KEY (registration_round_id) REFERENCES registration_rounds (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Idempotency, virtual queue
-- ---------------------------------------------------------------------------

CREATE TABLE idempotency_keys (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  `key` VARCHAR(128) NOT NULL,
  route VARCHAR(128) NOT NULL,
  request_hash CHAR(64) NOT NULL,
  response_code SMALLINT UNSIGNED NOT NULL,
  response_body JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY idempotency_keys_user_key_unique (user_id, `key`),
  KEY idempotency_keys_created_at_index (created_at),
  CONSTRAINT idempotency_keys_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE virtual_queue_tickets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  registration_round_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  ticket_code CHAR(26) NOT NULL,
  position INT UNSIGNED NOT NULL,
  status ENUM('waiting', 'admitted', 'expired') NOT NULL DEFAULT 'waiting',
  admitted_at TIMESTAMP NULL,
  expires_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY virtual_queue_tickets_ticket_code_unique (ticket_code),
  KEY virtual_queue_user_round_status_index (user_id, registration_round_id, status),
  KEY virtual_queue_round_status_position_index (registration_round_id, status, position),
  CONSTRAINT virtual_queue_tickets_round_id_foreign
    FOREIGN KEY (registration_round_id) REFERENCES registration_rounds (id) ON DELETE CASCADE,
  CONSTRAINT virtual_queue_tickets_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- RBAC
-- ---------------------------------------------------------------------------

CREATE TABLE roles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(64) NOT NULL,
  label VARCHAR(128) NOT NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY roles_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(128) NOT NULL,
  label VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY permissions_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permission (
  role_id BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT role_permission_role_id_foreign
    FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE,
  CONSTRAINT role_permission_permission_id_foreign
    FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_user (
  user_id BIGINT UNSIGNED NOT NULL,
  role_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, role_id),
  CONSTRAINT role_user_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT role_user_role_id_foreign
    FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Logging & notifications
-- ---------------------------------------------------------------------------

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_id BIGINT UNSIGNED NULL,
  action VARCHAR(64) NOT NULL,
  auditable_type VARCHAR(128) NOT NULL,
  auditable_id BIGINT UNSIGNED NULL,
  properties JSON NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(512) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY audit_logs_created_at_index (created_at),
  KEY audit_logs_actor_created_index (actor_id, created_at),
  KEY audit_logs_auditable_index (auditable_type, auditable_id),
  CONSTRAINT audit_logs_actor_id_foreign
    FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  type VARCHAR(64) NOT NULL,
  description VARCHAR(255) NOT NULL,
  properties JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY activity_logs_user_created_index (user_id, created_at),
  KEY activity_logs_type_created_index (type, created_at),
  CONSTRAINT activity_logs_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE system_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  level ENUM('debug', 'info', 'warning', 'error', 'critical') NOT NULL DEFAULT 'info',
  channel VARCHAR(64) NOT NULL,
  message VARCHAR(512) NOT NULL,
  context JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY system_logs_level_created_index (level, created_at),
  KEY system_logs_channel_created_index (channel, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notification_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  channel ENUM('email', 'line', 'push') NOT NULL,
  template VARCHAR(64) NOT NULL,
  payload JSON NOT NULL,
  status ENUM('pending', 'processing', 'sent', 'failed', 'dead') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  available_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at TIMESTAMP NULL,
  last_error VARCHAR(512) NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  KEY notification_outbox_status_available_index (status, available_at),
  KEY notification_outbox_user_id_index (user_id),
  CONSTRAINT notification_outbox_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE export_jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  type ENUM('members_excel', 'members_pdf', 'stats_excel') NOT NULL,
  status ENUM('pending', 'processing', 'ready', 'failed') NOT NULL DEFAULT 'pending',
  filters JSON NULL,
  file_path VARCHAR(1024) NULL,
  error_message VARCHAR(512) NULL,
  completed_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  KEY export_jobs_user_created_index (user_id, created_at),
  CONSTRAINT export_jobs_user_id_foreign
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- Seed roles (optional reference)
-- INSERT INTO roles (name, label) VALUES
--   ('student', 'Student'),
--   ('club_officer', 'Club Officer'),
--   ('staff', 'Staff'),
--   ('admin', 'Administrator');
