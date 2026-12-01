-- ============================================================================
-- Barangay Health Services and Community Health Monitoring System
-- File: database/barangay_health.sql
--
-- HOW TO IMPORT (phpMyAdmin):
--   1. Start Apache and MySQL in the XAMPP Control Panel.
--   2. Open http://localhost/phpmyadmin
--   3. Click the "Import" tab at the TOP (do not select a database first).
--   4. Choose this file, then click "Import" at the bottom.
--   To start over: drop the database "barangay_health" in phpMyAdmin
--   (Databases tab) and import this file again.
--
-- ALL SAMPLE DATA IS FICTIONAL. Do not put real patient data in this system
-- for a classroom demonstration.
--
-- DEMO LOGIN PASSWORD (all sample accounts): Password@123
-- ============================================================================

CREATE DATABASE IF NOT EXISTS barangay_health
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE barangay_health;

-- ----------------------------------------------------------------------------
-- 1. ROLES, PERMISSIONS, USERS  (who can log in and what they may do)
-- ----------------------------------------------------------------------------

CREATE TABLE roles (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(30)  NOT NULL,      -- short code used in PHP, e.g. 'bhw'
    label       VARCHAR(60)  NOT NULL,      -- text shown on screen
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_roles_name (name)
) ENGINE=InnoDB;

CREATE TABLE permissions (
    id           SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code         VARCHAR(60)  NOT NULL,     -- e.g. 'consultation.create'
    module       VARCHAR(30)  NOT NULL,
    description  VARCHAR(150) NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_permissions_code (code)
) ENGINE=InnoDB;

-- Which role has which permission (many-to-many)
CREATE TABLE role_permissions (
    role_id        TINYINT UNSIGNED  NOT NULL,
    permission_id  SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role       FOREIGN KEY (role_id)       REFERENCES roles (id)       ON DELETE CASCADE,
    CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- NOTE: users.resident_id links a resident ACCOUNT to a resident RECORD.
-- Its foreign key is added later (after the residents table exists).
CREATE TABLE users (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id               TINYINT UNSIGNED NOT NULL,
    resident_id           INT UNSIGNED NULL,          -- only for role 'resident'
    username              VARCHAR(50)  NOT NULL,
    email                 VARCHAR(100) NOT NULL,
    password_hash         VARCHAR(255) NOT NULL,      -- from password_hash(), never plain text
    full_name             VARCHAR(100) NOT NULL,
    status                ENUM('pending','active','inactive') NOT NULL DEFAULT 'pending',
    must_change_password  TINYINT(1)   NOT NULL DEFAULT 0,
    failed_login_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until          DATETIME NULL,              -- brute-force protection
    last_login_at         DATETIME NULL,
    privacy_consent_at    DATETIME NULL,              -- Data Privacy Act consent record
    privacy_notice_version VARCHAR(10) NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_resident (resident_id),       -- one account per resident
    KEY idx_users_role (role_id),
    KEY idx_users_status (status),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 2. MODULE 1: HOUSEHOLDS, RESIDENTS, HEALTH PROFILES
-- ----------------------------------------------------------------------------

CREATE TABLE households (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    household_no  VARCHAR(20)  NOT NULL,              -- e.g. HH-0001
    purok         VARCHAR(50)  NULL,
    address       VARCHAR(255) NOT NULL,
    remarks       VARCHAR(255) NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,    -- deactivate instead of delete
    created_by    INT UNSIGNED NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_households_no (household_no),
    KEY idx_households_purok (purok),
    CONSTRAINT fk_households_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE residents (
    id                              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_no                     VARCHAR(20)  NOT NULL,   -- e.g. R-2026-0001
    household_id                    INT UNSIGNED NULL,
    relationship_to_head            VARCHAR(30)  NULL,       -- Head, Spouse, Child ...
    first_name                      VARCHAR(60)  NOT NULL,
    middle_name                     VARCHAR(60)  NULL,
    last_name                       VARCHAR(60)  NOT NULL,
    birth_date                      DATE         NOT NULL,
    sex                             ENUM('Male','Female') NOT NULL,
    address                         VARCHAR(255) NOT NULL,
    contact_number                  VARCHAR(15)  NULL,       -- e.g. 09171234567
    emergency_contact_name          VARCHAR(100) NOT NULL,
    emergency_contact_number        VARCHAR(15)  NOT NULL,
    emergency_contact_relationship  VARCHAR(30)  NULL,
    registration_date               DATE         NOT NULL,
    is_active                       TINYINT(1)   NOT NULL DEFAULT 1,
    created_by                      INT UNSIGNED NULL,
    updated_by                      INT UNSIGNED NULL,
    created_at                      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_residents_no (resident_no),
    KEY idx_residents_name (last_name, first_name),
    KEY idx_residents_identity (last_name, first_name, birth_date),  -- duplicate detection
    KEY idx_residents_household (household_id),
    KEY idx_residents_birth (birth_date),
    KEY idx_residents_active (is_active),
    CONSTRAINT fk_residents_household FOREIGN KEY (household_id) REFERENCES households (id),
    CONSTRAINT fk_residents_creator   FOREIGN KEY (created_by)   REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_residents_updater   FOREIGN KEY (updated_by)   REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Now that residents exists, link resident accounts to resident records
ALTER TABLE users
    ADD CONSTRAINT fk_users_resident FOREIGN KEY (resident_id) REFERENCES residents (id) ON DELETE SET NULL;

CREATE TABLE health_profiles (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_id         INT UNSIGNED NOT NULL,
    blood_type          ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-','Unknown') NOT NULL DEFAULT 'Unknown',
    height_cm           DECIMAL(5,1) NULL,
    weight_kg           DECIMAL(5,2) NULL,
    allergies           VARCHAR(255) NULL,
    chronic_conditions  VARCHAR(255) NULL,
    notes               TEXT NULL,
    updated_by          INT UNSIGNED NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_health_profiles_resident (resident_id),   -- one profile per resident
    CONSTRAINT fk_hp_resident FOREIGN KEY (resident_id) REFERENCES residents (id),
    CONSTRAINT fk_hp_updater  FOREIGN KEY (updated_by)  REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 3. MODULE 2: CONSULTATIONS
-- ----------------------------------------------------------------------------

CREATE TABLE consultations (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_id         INT UNSIGNED NOT NULL,
    consultation_date   DATE NOT NULL,
    chief_complaint     VARCHAR(255) NOT NULL,
    symptoms            TEXT NULL,
    blood_pressure      VARCHAR(10)  NULL,            -- e.g. 120/80
    temperature_c       DECIMAL(4,1) NULL,
    pulse_rate          SMALLINT UNSIGNED NULL,
    weight_kg           DECIMAL(5,2) NULL,
    assessment          TEXT NULL,                    -- healthcare worker's assessment
    treatment           TEXT NULL,                    -- treatment / recommendations
    follow_up_date      DATE NULL,
    visible_to_patient  TINYINT(1) NOT NULL DEFAULT 0, -- resident may view only if 1
    status              ENUM('active','voided') NOT NULL DEFAULT 'active', -- no hard delete
    void_reason         VARCHAR(255) NULL,
    created_by          INT UNSIGNED NOT NULL,        -- who created it
    updated_by          INT UNSIGNED NULL,            -- who last changed it
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_consult_resident_date (resident_id, consultation_date),
    KEY idx_consult_date (consultation_date),
    KEY idx_consult_status (status),
    CONSTRAINT fk_consult_resident FOREIGN KEY (resident_id) REFERENCES residents (id),
    CONSTRAINT fk_consult_creator  FOREIGN KEY (created_by)  REFERENCES users (id),
    CONSTRAINT fk_consult_updater  FOREIGN KEY (updated_by)  REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 4. MODULE 3: VACCINATION
-- ----------------------------------------------------------------------------

CREATE TABLE vaccine_types (
    id             SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name           VARCHAR(80)  NOT NULL,
    description    VARCHAR(255) NULL,
    total_doses    TINYINT UNSIGNED NOT NULL DEFAULT 1,       -- doses needed to be "complete"
    interval_days  SMALLINT UNSIGNED NULL,                    -- days until the next dose
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vaccine_name (name)
) ENGINE=InnoDB;

CREATE TABLE vaccination_records (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_id      INT UNSIGNED NOT NULL,
    vaccine_type_id  SMALLINT UNSIGNED NOT NULL,
    dose_number      TINYINT UNSIGNED NOT NULL,
    date_given       DATE NOT NULL,
    next_due_date    DATE NULL,                      -- NULL when no further dose is needed
    batch_lot_no     VARCHAR(50) NULL,
    administered_by  INT UNSIGNED NOT NULL,
    remarks          VARCHAR(255) NULL,
    status           ENUM('valid','voided') NOT NULL DEFAULT 'valid',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_vacc_resident (resident_id, vaccine_type_id),
    KEY idx_vacc_next_due (next_due_date),
    KEY idx_vacc_date_given (date_given),
    CONSTRAINT fk_vacc_resident FOREIGN KEY (resident_id)     REFERENCES residents (id),
    CONSTRAINT fk_vacc_type     FOREIGN KEY (vaccine_type_id) REFERENCES vaccine_types (id),
    CONSTRAINT fk_vacc_admin    FOREIGN KEY (administered_by) REFERENCES users (id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 5. MODULE 4: MATERNAL AND CHILD HEALTH
-- ----------------------------------------------------------------------------

CREATE TABLE pregnancy_records (
    id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_id             INT UNSIGNED NOT NULL,        -- the mother
    lmp_date                DATE NOT NULL,                -- last menstrual period
    expected_delivery_date  DATE NOT NULL,
    gravida                 TINYINT UNSIGNED NULL,        -- number of pregnancies
    para                    TINYINT UNSIGNED NULL,        -- number of births
    risk_level              ENUM('normal','high') NOT NULL DEFAULT 'normal',
    status                  ENUM('ongoing','delivered','closed') NOT NULL DEFAULT 'ongoing',
    delivery_date           DATE NULL,
    outcome_notes           VARCHAR(255) NULL,
    notes                   TEXT NULL,
    created_by              INT UNSIGNED NOT NULL,
    created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_preg_resident (resident_id, status),
    CONSTRAINT fk_preg_resident FOREIGN KEY (resident_id) REFERENCES residents (id),
    CONSTRAINT fk_preg_creator  FOREIGN KEY (created_by)  REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE prenatal_visits (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pregnancy_id      INT UNSIGNED NOT NULL,
    scheduled_date    DATE NOT NULL,
    visit_date        DATE NULL,                          -- filled when the visit happens
    gestational_weeks TINYINT UNSIGNED NULL,
    blood_pressure    VARCHAR(10) NULL,
    weight_kg         DECIMAL(5,2) NULL,
    notes             TEXT NULL,
    status            ENUM('scheduled','completed','missed','cancelled') NOT NULL DEFAULT 'scheduled',
    recorded_by       INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_prenatal_pregnancy (pregnancy_id),
    KEY idx_prenatal_scheduled (scheduled_date, status),
    CONSTRAINT fk_prenatal_pregnancy FOREIGN KEY (pregnancy_id) REFERENCES pregnancy_records (id),
    CONSTRAINT fk_prenatal_recorder  FOREIGN KEY (recorded_by)  REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE child_health_records (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_id           INT UNSIGNED NOT NULL,          -- the child (also a resident)
    mother_resident_id    INT UNSIGNED NULL,
    birth_weight_kg       DECIMAL(4,2) NULL,
    birth_length_cm       DECIMAL(4,1) NULL,
    status                ENUM('active','closed') NOT NULL DEFAULT 'active',
    notes                 TEXT NULL,
    created_by            INT UNSIGNED NOT NULL,
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_child_resident (resident_id),
    KEY idx_child_mother (mother_resident_id),
    CONSTRAINT fk_child_resident FOREIGN KEY (resident_id)        REFERENCES residents (id),
    CONSTRAINT fk_child_mother   FOREIGN KEY (mother_resident_id) REFERENCES residents (id) ON DELETE SET NULL,
    CONSTRAINT fk_child_creator  FOREIGN KEY (created_by)         REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE child_health_visits (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    child_record_id     INT UNSIGNED NOT NULL,
    scheduled_date      DATE NOT NULL,
    visit_date          DATE NULL,
    weight_kg           DECIMAL(5,2) NULL,
    height_cm           DECIMAL(5,1) NULL,
    nutrition_status    ENUM('normal','underweight','severely_underweight','overweight','stunted','not_assessed')
                        NOT NULL DEFAULT 'not_assessed',
    development_notes   TEXT NULL,
    status              ENUM('scheduled','completed','missed','cancelled') NOT NULL DEFAULT 'scheduled',
    recorded_by         INT UNSIGNED NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_childvisit_child (child_record_id),
    KEY idx_childvisit_scheduled (scheduled_date, status),
    CONSTRAINT fk_childvisit_child    FOREIGN KEY (child_record_id) REFERENCES child_health_records (id),
    CONSTRAINT fk_childvisit_recorder FOREIGN KEY (recorded_by)     REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 6. MODULE 5: MEDICINE INVENTORY
-- ----------------------------------------------------------------------------

CREATE TABLE medicines (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name           VARCHAR(100) NOT NULL,           -- e.g. Paracetamol 500 mg
    generic_name   VARCHAR(100) NULL,
    form           VARCHAR(30)  NULL,               -- tablet, capsule, sachet, syrup
    unit           VARCHAR(20)  NOT NULL DEFAULT 'pcs',
    reorder_level  INT UNSIGNED NOT NULL DEFAULT 0, -- at or below this = LOW STOCK
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_medicines_name (name)
) ENGINE=InnoDB;

-- Each delivery of a medicine is a batch with its own expiry date.
-- Total stock of a medicine = SUM(quantity_on_hand) of its batches.
CREATE TABLE medicine_batches (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    medicine_id       INT UNSIGNED NOT NULL,
    batch_no          VARCHAR(50) NOT NULL,
    expiry_date       DATE NOT NULL,
    quantity_on_hand  INT UNSIGNED NOT NULL DEFAULT 0,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_batch (medicine_id, batch_no),
    KEY idx_batch_expiry (expiry_date),
    CONSTRAINT fk_batch_medicine FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT chk_batch_qty CHECK (quantity_on_hand >= 0)   -- the database itself refuses negative stock
) ENGINE=InnoDB;

-- Transaction history: rows are only ADDED, never edited or deleted.
CREATE TABLE medicine_transactions (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_id          INT UNSIGNED NOT NULL,
    transaction_type  ENUM('stock_in','stock_out','distribution') NOT NULL,
    quantity          INT UNSIGNED NOT NULL,                -- always positive; the type gives the direction
    balance_after     INT UNSIGNED NOT NULL,                -- batch stock after this transaction
    resident_id       INT UNSIGNED NULL,                    -- who received it (distribution)
    remarks           VARCHAR(255) NULL,
    performed_by      INT UNSIGNED NOT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_medtx_batch (batch_id),
    KEY idx_medtx_resident (resident_id),
    KEY idx_medtx_type_date (transaction_type, created_at),
    CONSTRAINT fk_medtx_batch    FOREIGN KEY (batch_id)     REFERENCES medicine_batches (id),
    CONSTRAINT fk_medtx_resident FOREIGN KEY (resident_id)  REFERENCES residents (id),
    CONSTRAINT fk_medtx_user     FOREIGN KEY (performed_by) REFERENCES users (id),
    CONSTRAINT chk_medtx_qty CHECK (quantity > 0)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 7. MODULE 6: APPOINTMENTS
-- ----------------------------------------------------------------------------

CREATE TABLE appointments (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    resident_id      INT UNSIGNED NOT NULL,
    service_type     ENUM('consultation','vaccination','prenatal','child_checkup','other') NOT NULL,
    reason           VARCHAR(255) NULL,
    requested_date   DATE NOT NULL,                  -- what the resident asked for
    requested_time   TIME NOT NULL,
    scheduled_date   DATE NOT NULL,                  -- the current agreed schedule
    scheduled_time   TIME NOT NULL,                  -- (starts equal to the request; staff may reschedule)
    status           ENUM('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
    staff_remarks    VARCHAR(255) NULL,
    requested_by     INT UNSIGNED NOT NULL,          -- resident account, or staff booking for a walk-in
    handled_by       INT UNSIGNED NULL,
    handled_at       DATETIME NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_appt_resident (resident_id),
    KEY idx_appt_slot (scheduled_date, scheduled_time, status),   -- conflict checking
    KEY idx_appt_status (status),
    CONSTRAINT fk_appt_resident  FOREIGN KEY (resident_id)  REFERENCES residents (id),
    CONSTRAINT fk_appt_requester FOREIGN KEY (requested_by) REFERENCES users (id),
    CONSTRAINT fk_appt_handler   FOREIGN KEY (handled_by)   REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 8. AUDIT LOGS AND SYSTEM SETTINGS
-- ----------------------------------------------------------------------------

-- Never store passwords, tokens or detailed medical information here.
CREATE TABLE audit_logs (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id            INT UNSIGNED NULL,
    username_attempted VARCHAR(50) NULL,           -- for failed logins (username only)
    action             VARCHAR(50) NOT NULL,       -- e.g. login_success, resident_created
    module             VARCHAR(30) NOT NULL,
    record_type        VARCHAR(30) NULL,
    record_id          INT UNSIGNED NULL,
    description        VARCHAR(255) NULL,
    ip_address         VARCHAR(45) NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_created (created_at),
    KEY idx_audit_user (user_id),
    KEY idx_audit_action (action),
    KEY idx_audit_record (record_type, record_id),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE system_settings (
    setting_key    VARCHAR(50)  NOT NULL,
    setting_value  VARCHAR(255) NOT NULL,
    description    VARCHAR(150) NULL,
    updated_by     INT UNSIGNED NULL,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key),
    CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- ============================================================================
-- SAMPLE DATA (ALL FICTIONAL)
-- ============================================================================

-- Roles --------------------------------------------------------------------
INSERT INTO roles (id, name, label) VALUES
(1, 'admin',    'System Administrator'),
(2, 'bhw',      'Barangay Health Worker'),
(3, 'nurse',    'Barangay Health Center Nurse'),
(4, 'mho',      'Municipal Health Officer'),
(5, 'resident', 'Resident / Patient');

-- Permissions --------------------------------------------------------------
INSERT INTO permissions (code, module, description) VALUES
('user.manage',            'users',         'Create, edit, deactivate users and assign roles'),
('account.verify',         'accounts',      'Verify resident account registrations and link them to resident records'),
('settings.manage',        'settings',      'Change system settings'),
('audit.view',             'audit',         'View audit logs'),
('resident.view',          'residents',     'View resident and household records'),
('resident.create',        'residents',     'Register new residents'),
('resident.update',        'residents',     'Edit resident information and health profiles'),
('resident.deactivate',    'residents',     'Deactivate or reactivate resident records'),
('household.manage',       'residents',     'Create and edit households'),
('consultation.view',      'consultations', 'View consultation records'),
('consultation.create',    'consultations', 'Create consultation records'),
('consultation.update',    'consultations', 'Edit or void consultation records'),
('vaccination.view',       'vaccination',   'View vaccination records'),
('vaccination.record',     'vaccination',   'Record and update vaccinations'),
('vaccination.types',      'vaccination',   'Manage vaccine types'),
('maternal.view',          'maternal_child','View pregnancy and child health records'),
('maternal.record_visit',  'maternal_child','Record prenatal and child health visits'),
('maternal.manage',        'maternal_child','Register and edit pregnancy and child health records'),
('medicine.view',          'medicines',     'View medicine stock and history'),
('medicine.manage',        'medicines',     'Add or edit medicines and record stock-in'),
('medicine.distribute',    'medicines',     'Record stock-out and medicine distribution'),
('appointment.view',       'appointments',  'View all appointments (staff)'),
('appointment.manage',     'appointments',  'Approve, reject, reschedule, complete appointments'),
('appointment.request',    'appointments',  'Submit own appointment requests'),
('appointment.view_own',   'appointments',  'View own appointments'),
('report.view',            'reports',       'View dashboard and reports'),
('report.export',          'reports',       'Export reports to CSV or PDF'),
('own.profile.view',       'own_records',   'View own personal information'),
('own.profile.update',     'own_records',   'Update permitted personal information'),
('own.vaccination.view',   'own_records',   'View own vaccination records'),
('own.consultation.view',  'own_records',   'View own consultations marked visible');

-- Role -> permission mapping (edit here to change what a role may do)
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.code IN ('user.manage','account.verify','settings.manage','audit.view','resident.view','resident.deactivate',
                'consultation.view','vaccination.view','vaccination.types','maternal.view',
                'medicine.view','medicine.manage','appointment.view','report.view','report.export')
WHERE r.name = 'admin';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.code IN ('account.verify','resident.view','resident.create','resident.update','household.manage',
                'consultation.view','consultation.create','vaccination.view','vaccination.record',
                'maternal.view','maternal.record_visit','medicine.view','medicine.distribute',
                'appointment.view','appointment.manage','report.view')
WHERE r.name = 'bhw';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.code IN ('resident.view','resident.update','consultation.view','consultation.create',
                'consultation.update','vaccination.view','vaccination.record','vaccination.types',
                'maternal.view','maternal.record_visit','maternal.manage','medicine.view',
                'medicine.manage','appointment.view','appointment.manage','report.view')
WHERE r.name = 'nurse';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.code IN ('report.view','report.export')
WHERE r.name = 'mho';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
  ON p.code IN ('own.profile.view','own.profile.update','own.vaccination.view',
                'own.consultation.view','appointment.request','appointment.view_own')
WHERE r.name = 'resident';

-- Users (password for all demo accounts: Password@123) ------------------------
INSERT INTO users (id, role_id, resident_id, username, email, password_hash, full_name, status,
                   must_change_password, privacy_consent_at, privacy_notice_version) VALUES
(1, 1, NULL, 'admin',          'admin@example.com',   '$2y$10$CfNVrpaGZvY.guF49BS7Xeg/PHkY1efxtu7IlSSssgzygbCHAfQRi', 'Alex Administrator',   'active',  0, NOW(), '1.0'),
(2, 2, NULL, 'bhw.rosa',       'rosa.bhw@example.com','$2y$10$CfNVrpaGZvY.guF49BS7Xeg/PHkY1efxtu7IlSSssgzygbCHAfQRi', 'Rosa Villanueva',      'active',  0, NOW(), '1.0'),
(3, 3, NULL, 'nurse.liza',     'liza.nurse@example.com','$2y$10$CfNVrpaGZvY.guF49BS7Xeg/PHkY1efxtu7IlSSssgzygbCHAfQRi','Liza Fernandez',      'active',  0, NOW(), '1.0'),
(4, 4, NULL, 'mho.ramos',      'dr.ramos@example.com','$2y$10$CfNVrpaGZvY.guF49BS7Xeg/PHkY1efxtu7IlSSssgzygbCHAfQRi', 'Dr. Miguel Ramos',     'active',  0, NOW(), '1.0'),
(5, 5, NULL, 'maria.delacruz', 'maria.dc@example.com','$2y$10$CfNVrpaGZvY.guF49BS7Xeg/PHkY1efxtu7IlSSssgzygbCHAfQRi', 'Maria Lopez Dela Cruz','active',  0, NOW(), '1.0'),
(6, 5, NULL, 'newresident',    'new.resident@example.com','$2y$10$CfNVrpaGZvY.guF49BS7Xeg/PHkY1efxtu7IlSSssgzygbCHAfQRi','Tina Navarro',      'pending', 0, NOW(), '1.0');

-- Households ---------------------------------------------------------------
INSERT INTO households (id, household_no, purok, address, created_by) VALUES
(1, 'HH-0001', 'Purok 1', '12 Rizal Street, Purok 1', 2),
(2, 'HH-0002', 'Purok 2', '45 Mabini Street, Purok 2', 2),
(3, 'HH-0003', 'Purok 3', '8 Bonifacio Street, Purok 3', 2);

-- Residents ------------------------------------------------------------------
INSERT INTO residents (id, resident_no, household_id, relationship_to_head, first_name, middle_name, last_name,
                       birth_date, sex, address, contact_number, emergency_contact_name,
                       emergency_contact_number, emergency_contact_relationship, registration_date, created_by) VALUES
(1, 'R-2026-0001', 1, 'Head',   'Juan',  'Santos', 'Dela Cruz', '1985-06-20', 'Male',   '12 Rizal Street, Purok 1',  '09170000001', 'Maria Dela Cruz', '09170000002', 'Spouse',  '2026-01-05', 2),
(2, 'R-2026-0002', 1, 'Spouse', 'Maria', 'Lopez',  'Dela Cruz', '1990-03-14', 'Female', '12 Rizal Street, Purok 1',  '09170000002', 'Juan Dela Cruz',  '09170000001', 'Spouse',  '2026-01-05', 2),
(3, 'R-2026-0003', 1, 'Child',  'Jose',  'Lopez',  'Dela Cruz', '2025-02-10', 'Male',   '12 Rizal Street, Purok 1',  NULL,          'Maria Dela Cruz', '09170000002', 'Mother',  '2026-01-05', 2),
(4, 'R-2026-0004', 2, 'Head',   'Ana',   'Marie',  'Reyes',     '1962-11-05', 'Female', '45 Mabini Street, Purok 2', '09170000003', 'Pedro Reyes',     '09170000004', 'Son',     '2026-01-12', 2),
(5, 'R-2026-0005', 2, 'Child',  'Pedro', 'Cruz',   'Reyes',     '1998-09-30', 'Male',   '45 Mabini Street, Purok 2', '09170000004', 'Ana Reyes',       '09170000003', 'Mother',  '2026-01-12', 2),
(6, 'R-2026-0006', 3, 'Head',   'Luz',   'Mendoza','Garcia',    '1978-01-22', 'Female', '8 Bonifacio Street, Purok 3','09170000005','Ramon Garcia',    '09170000006', 'Husband', '2026-01-20', 2),
(7, 'R-2026-0007', 3, 'Child',  'Carlo', 'Mendoza','Garcia',    '2018-07-15', 'Male',   '8 Bonifacio Street, Purok 3',NULL,         'Luz Garcia',      '09170000005', 'Mother',  '2026-01-20', 2),
(8, 'R-2026-0008', 3, 'Child',  'Bea',   'Mendoza','Garcia',    '2026-08-20', 'Female', '8 Bonifacio Street, Purok 3',NULL,         'Luz Garcia',      '09170000005', 'Mother',  '2026-08-25', 2);

-- Link the demo resident account to its resident record
UPDATE users SET resident_id = 2 WHERE id = 5;

-- Health profiles ------------------------------------------------------------
INSERT INTO health_profiles (resident_id, blood_type, height_cm, weight_kg, allergies, chronic_conditions, notes, updated_by) VALUES
(1, 'O+',      170.0, 72.00, 'None known', NULL, NULL, 2),
(2, 'A+',      158.0, 64.00, 'None known', NULL, 'Currently pregnant', 3),
(3, 'Unknown',  82.0, 11.20, 'None known', NULL, NULL, 3),
(4, 'B+',      155.0, 68.00, 'None known', 'Hypertension (under monitoring)', NULL, 3),
(6, 'O-',      160.0, 59.00, 'None known', NULL, NULL, 2);

-- Consultations --------------------------------------------------------------
INSERT INTO consultations (id, resident_id, consultation_date, chief_complaint, symptoms, blood_pressure,
                           temperature_c, pulse_rate, weight_kg, assessment, treatment, follow_up_date,
                           visible_to_patient, created_by, updated_by) VALUES
(1, 6, '2026-09-15', 'Loose bowel movement', 'Watery stools for 2 days, mild abdominal cramps', '110/70', 36.8, 78, 59.00,
    'Acute diarrhea, mild dehydration', 'Oral rehydration salts, increase fluids, return if symptoms worsen', NULL, 1, 2, 3),
(2, 4, '2026-10-20', 'Headache and dizziness', 'Headache for 3 days, occasional dizziness', '150/95', 36.6, 82, 68.00,
    'Elevated blood pressure, for monitoring', 'Paracetamol for headache, reduce salt intake, recheck BP in 1 week', '2026-10-27', 1, 3, NULL),
(3, 3, '2026-10-28', 'Fever and cough', 'Fever for 1 day, dry cough, still feeding well', NULL, 38.1, 110, 11.00,
    'Mild fever with cough', 'Paracetamol as advised, fluids, rest, return if fever lasts more than 3 days', '2026-11-02', 1, 3, NULL),
(4, 2, '2026-11-03', 'Prenatal checkup, mild nausea', 'Occasional nausea in the morning', '110/70', 36.7, 80, 66.00,
    'Normal findings for 22 weeks of pregnancy', 'Continue iron and folic acid, next prenatal visit scheduled', '2026-12-01', 1, 3, NULL),
(5, 5, '2026-11-05', 'Colds and cough', 'Runny nose and cough for 3 days', '120/80', 36.9, 76, 70.00,
    NULL, NULL, NULL, 0, 2, NULL);

-- Vaccine types (demo values; the health center should confirm actual schedules) --
INSERT INTO vaccine_types (id, name, description, total_doses, interval_days) VALUES
(1, 'BCG',                  'Tuberculosis vaccine given at birth',            1, NULL),
(2, 'Hepatitis B',          'Hepatitis B vaccine series',                     3, 28),
(3, 'Pentavalent',          'DPT-Hepatitis B-Hib combination vaccine',        3, 28),
(4, 'OPV',                  'Oral polio vaccine',                             3, 28),
(5, 'MMR',                  'Measles, mumps and rubella vaccine',             2, 90),
(6, 'Tetanus-Diphtheria (Td)', 'Td vaccine for adults and pregnant women',    2, 28);

-- Vaccination records ----------------------------------------------------------
INSERT INTO vaccination_records (resident_id, vaccine_type_id, dose_number, date_given, next_due_date, administered_by, remarks) VALUES
-- Jose (resident 3): BCG, Hep B and Pentavalent complete; OPV and MMR incomplete (overdue)
(3, 1, 1, '2025-02-11', NULL,         3, NULL),
(3, 2, 1, '2025-02-11', '2025-03-11', 3, NULL),
(3, 2, 2, '2025-03-11', '2025-04-08', 3, NULL),
(3, 2, 3, '2025-04-08', NULL,         3, 'Series complete'),
(3, 3, 1, '2025-03-25', '2025-04-22', 3, NULL),
(3, 3, 2, '2025-04-22', '2025-05-20', 3, NULL),
(3, 3, 3, '2025-05-20', NULL,         3, 'Series complete'),
(3, 4, 1, '2025-03-25', '2025-04-22', 3, NULL),
(3, 4, 2, '2025-04-22', '2025-05-20', 3, NULL),
(3, 5, 1, '2026-01-20', '2026-04-20', 2, NULL),
-- Bea (resident 8): newborn
(8, 1, 1, '2026-08-21', NULL,         3, NULL),
(8, 2, 1, '2026-08-21', '2026-09-18', 3, NULL),
(8, 4, 1, '2026-10-22', '2026-11-19', 3, NULL),
-- Carlo (resident 7): complete
(7, 1, 1, '2018-07-16', NULL,         3, 'Historical record'),
(7, 5, 1, '2019-04-10', '2019-07-09', 3, 'Historical record'),
(7, 5, 2, '2019-07-09', NULL,         3, 'Historical record'),
-- Maria (resident 2): Td complete
(2, 6, 1, '2026-07-10', '2026-08-07', 3, NULL),
(2, 6, 2, '2026-08-07', NULL,         3, 'Series complete'),
-- Luz (resident 6): Td dose 2 overdue
(6, 6, 1, '2026-10-05', '2026-11-02', 2, NULL);

-- Pregnancy and prenatal visits -------------------------------------------------
INSERT INTO pregnancy_records (id, resident_id, lmp_date, expected_delivery_date, gravida, para, risk_level, status, created_by) VALUES
(1, 2, '2026-06-01', '2027-03-08', 2, 1, 'normal', 'ongoing', 3);

INSERT INTO prenatal_visits (pregnancy_id, scheduled_date, visit_date, gestational_weeks, blood_pressure, weight_kg, notes, status, recorded_by) VALUES
(1, '2026-07-15', '2026-07-15',  6, '110/70', 62.00, 'First prenatal visit', 'completed', 3),
(1, '2026-09-02', '2026-09-02', 13, '110/70', 63.50, NULL, 'completed', 3),
(1, '2026-10-14', '2026-10-14', 19, '115/75', 65.00, NULL, 'completed', 3),
(1, '2026-11-03', '2026-11-03', 22, '110/70', 66.00, 'Normal findings', 'completed', 3),
(1, '2026-12-01', NULL, NULL, NULL, NULL, NULL, 'scheduled', NULL),
(1, '2027-01-05', NULL, NULL, NULL, NULL, NULL, 'scheduled', NULL);

-- Child health -----------------------------------------------------------------------
INSERT INTO child_health_records (id, resident_id, mother_resident_id, birth_weight_kg, birth_length_cm, created_by) VALUES
(1, 3, 2, 3.10, 49.0, 3),
(2, 8, 6, 2.90, 48.0, 3);

INSERT INTO child_health_visits (child_record_id, scheduled_date, visit_date, weight_kg, height_cm, nutrition_status, development_notes, status, recorded_by) VALUES
(1, '2026-05-12', '2026-05-12',  9.80, 74.0, 'normal', 'Sits and crawls well', 'completed', 3),
(1, '2026-11-10', '2026-11-10', 11.20, 82.0, 'normal', 'Walking, says a few words', 'completed', 3),
(1, '2027-02-10', NULL, NULL, NULL, 'not_assessed', NULL, 'scheduled', NULL),
(2, '2026-09-20', '2026-09-20',  4.40, 55.0, 'normal', 'Feeding well', 'completed', 3),
(2, '2026-11-20', NULL, NULL, NULL, 'not_assessed', NULL, 'scheduled', NULL);

-- Medicines ------------------------------------------------------------------------------
INSERT INTO medicines (id, name, generic_name, form, unit, reorder_level) VALUES
(1, 'Paracetamol 500 mg',               'Paracetamol',                 'tablet',  'tablets',  200),
(2, 'Amoxicillin 500 mg',               'Amoxicillin',                 'capsule', 'capsules', 100),
(3, 'Oral Rehydration Salts',           'Oral rehydration salts',      'sachet',  'sachets',   50),
(4, 'Ferrous Sulfate + Folic Acid',     'Ferrous sulfate / folic acid','tablet',  'tablets',  150),
(5, 'Cetirizine 10 mg',                 'Cetirizine',                  'tablet',  'tablets',   80),
(6, 'Vitamin A 200,000 IU',             'Retinol',                     'capsule', 'capsules',  50);

-- Batches: quantity_on_hand equals the result of all transactions below
-- Batch 7 is EXPIRED and batch 2 is NEAR EXPIRY (for demonstrating expiry alerts);
-- medicine 6 (Vitamin A) is LOW STOCK (39 is below its reorder level of 50).
INSERT INTO medicine_batches (id, medicine_id, batch_no, expiry_date, quantity_on_hand) VALUES
(1, 1, 'PCM-2609',  '2027-08-31', 964),
(2, 2, 'AMX-2509',  '2026-12-15', 264),
(3, 3, 'ORS-2605',  '2028-05-31',  90),
(4, 4, 'FEF-2607',  '2027-12-31', 360),
(5, 5, 'CTZ-2604',  '2027-04-30', 190),
(6, 6, 'VITA-2603', '2027-03-31',  39),
(7, 1, 'PCM-2512',  '2026-10-31',  40);

INSERT INTO medicine_transactions (batch_id, transaction_type, quantity, balance_after, resident_id, remarks, performed_by, created_at) VALUES
(7, 'stock_in',     100,  100, NULL, 'Initial stock (donation)',  3, '2026-01-10 09:00:00'),
(7, 'distribution',  35,   65, 6,    NULL,                        2, '2026-02-12 10:15:00'),
(7, 'distribution',  25,   40, 7,    NULL,                        2, '2026-04-08 14:20:00'),
(1, 'stock_in',    1000, 1000, NULL, 'Delivery from municipal health office', 3, '2026-09-01 08:30:00'),
(2, 'stock_in',     300,  300, NULL, 'Delivery',                  3, '2026-09-15 09:00:00'),
(3, 'stock_in',     100,  100, NULL, 'Delivery',                  3, '2026-09-15 09:05:00'),
(4, 'stock_in',     400,  400, NULL, 'Delivery',                  3, '2026-09-15 09:10:00'),
(5, 'stock_in',     200,  200, NULL, 'Delivery',                  3, '2026-09-15 09:15:00'),
(6, 'stock_in',      40,   40, NULL, 'Delivery',                  3, '2026-09-15 09:20:00'),
(3, 'distribution',  10,   90, 6,    'For diarrhea',              2, '2026-09-15 11:30:00'),
(2, 'distribution',  21,  279, 1,    NULL,                        2, '2026-10-02 10:00:00'),
(5, 'distribution',  10,  190, 1,    NULL,                        2, '2026-10-06 10:20:00'),
(2, 'distribution',  15,  264, 6,    NULL,                        2, '2026-10-14 15:10:00'),
(1, 'distribution',  10,  990, 4,    'For headache',              2, '2026-10-20 10:30:00'),
(1, 'distribution',   6,  984, 3,    'Pediatric dose as advised', 2, '2026-10-28 11:00:00'),
(4, 'distribution',  30,  370, 2,    'Prenatal supplement',       2, '2026-11-03 10:45:00'),
(4, 'stock_out',     10,  360, NULL, 'Damaged packaging',         2, '2026-11-04 08:50:00'),
(1, 'distribution',  20,  964, 5,    NULL,                        2, '2026-11-05 10:40:00'),
(6, 'distribution',   1,   39, 3,    'Vitamin A supplementation', 2, '2026-11-10 14:00:00');

-- Appointments ----------------------------------------------------------------------------------
INSERT INTO appointments (resident_id, service_type, reason, requested_date, requested_time, scheduled_date, scheduled_time,
                          status, staff_remarks, requested_by, handled_by, handled_at) VALUES
(2, 'consultation',  'Prenatal checkup',          '2026-11-03', '09:30:00', '2026-11-03', '09:30:00', 'completed', NULL, 5, 3, '2026-11-02 15:00:00'),
(2, 'prenatal',      'Next prenatal visit',       '2026-12-01', '09:00:00', '2026-12-01', '09:00:00', 'approved',  'See you then', 5, 2, '2026-11-05 10:00:00'),
(5, 'consultation',  'Cough and colds follow-up', '2026-10-30', '10:00:00', '2026-10-30', '10:00:00', 'rejected',  'Fully booked. Please request another date.', 2, 2, '2026-10-29 16:00:00'),
(3, 'vaccination',   'MMR dose 2',                '2026-11-16', '10:00:00', '2026-11-16', '10:00:00', 'approved',  NULL, 2, 2, '2026-11-12 09:00:00'),
(8, 'vaccination',   'OPV dose 2',                '2026-11-19', '09:00:00', '2026-11-19', '09:00:00', 'pending',   NULL, 2, NULL, NULL),
(4, 'consultation',  'BP monitoring',             '2026-11-14', '09:00:00', '2026-11-14', '09:00:00', 'pending',   NULL, 2, NULL, NULL),
(2, 'consultation',  'General checkup',           '2026-11-08', '14:00:00', '2026-11-08', '14:00:00', 'cancelled', 'Cancelled by resident', 5, NULL, NULL);

-- Settings --------------------------------------------------------------------------------------
INSERT INTO system_settings (setting_key, setting_value, description) VALUES
('health_center_name',        'Barangay Sample Health Center', 'Name shown in the header and reports'),
('session_timeout_minutes',   '20',   'Log out after this many minutes of inactivity'),
('max_login_attempts',        '5',    'Failed logins before the account is temporarily locked'),
('lockout_minutes',           '15',   'How long a locked account stays locked'),
('appointment_slot_minutes',  '30',   'Length of one appointment slot'),
('near_expiry_days',          '60',   'Medicines expiring within this many days are flagged'),
('privacy_notice_version',    '1.0',  'Current privacy notice version');

-- A few sample audit entries -----------------------------------------------------------------------
INSERT INTO audit_logs (user_id, username_attempted, action, module, record_type, record_id, description, ip_address, created_at) VALUES
(2, NULL,        'login_success',       'auth',          'user',          2, 'User logged in',            '127.0.0.1', '2026-11-05 08:00:00'),
(NULL, 'unknown','login_failed',        'auth',          NULL,         NULL, 'Failed login attempt',      '127.0.0.1', '2026-11-05 08:10:00'),
(2, NULL,        'resident_created',    'residents',     'resident',      8, 'Resident registered',       '127.0.0.1', '2026-08-25 09:00:00'),
(3, NULL,        'consultation_created','consultations', 'consultation',  4, 'Consultation recorded',     '127.0.0.1', '2026-11-03 09:45:00'),
(3, NULL,        'stock_in',            'medicines',     'medicine_batch',1, 'Stock-in recorded',         '127.0.0.1', '2026-09-01 08:30:00'),
(2, NULL,        'appointment_approved','appointments',  'appointment',   2, 'Appointment approved',      '127.0.0.1', '2026-11-05 10:00:00');
