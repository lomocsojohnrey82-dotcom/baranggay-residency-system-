-- =========================================================
-- Barangay Residency System - MySQL / MariaDB schema
-- =========================================================
DROP DATABASE IF EXISTS barangay_residency;
CREATE DATABASE barangay_residency
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE barangay_residency;

-- ---------------------------------------------------------
-- 1. users: login accounts for residents and barangay staff
-- ---------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(120)  NOT NULL,
  email         VARCHAR(120)  NOT NULL UNIQUE,
  password_hash VARCHAR(255)  NOT NULL,
  role          ENUM('resident','admin') NOT NULL DEFAULT 'resident',
  created_at    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- 2. residents: profile data for each resident user (1 : 1)
-- ---------------------------------------------------------
CREATE TABLE residents (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id            INT UNSIGNED NOT NULL UNIQUE,
  birthdate          DATE         NOT NULL,
  gender             ENUM('Male','Female','Other') NOT NULL,
  contact_no         VARCHAR(20),
  address            VARCHAR(255) NOT NULL,
  years_of_residence TINYINT UNSIGNED NOT NULL DEFAULT 0,
  is_verified        TINYINT(1)   NOT NULL DEFAULT 0,
  CONSTRAINT fk_residents_user
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- 3. certificate_types: catalog of requestable documents
-- ---------------------------------------------------------
CREATE TABLE certificate_types (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30)  NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  fee  DECIMAL(8,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- 4. requests: certificate requests filed by residents
-- ---------------------------------------------------------
CREATE TABLE requests (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference_no        VARCHAR(20)  NOT NULL UNIQUE,
  resident_id         INT UNSIGNED NOT NULL,
  certificate_type_id INT UNSIGNED NOT NULL,
  purpose             VARCHAR(255) NOT NULL,
  status              ENUM('pending','approved','rejected','ready') NOT NULL DEFAULT 'pending',
  admin_remarks       VARCHAR(255),
  processed_by        INT UNSIGNED NULL,
  requested_at        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_requests_resident
    FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE CASCADE,
  CONSTRAINT fk_requests_type
    FOREIGN KEY (certificate_type_id) REFERENCES certificate_types(id),
  CONSTRAINT fk_requests_admin
    FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- 5. request_logs: status history for each request
-- ---------------------------------------------------------
CREATE TABLE request_logs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id  INT UNSIGNED NOT NULL,
  old_status  VARCHAR(20),
  new_status  VARCHAR(20)  NOT NULL,
  changed_by  INT UNSIGNED NULL,
  remarks     VARCHAR(255),
  changed_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_logs_request
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_logs_user
    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- Seed data
-- ---------------------------------------------------------
INSERT INTO certificate_types (code, name, fee) VALUES
  ('BRGY_CLEARANCE', 'Barangay Clearance',        50.00),
  ('CERT_RESIDENCY', 'Certificate of Residency',  30.00),
  ('CERT_INDIGENCY', 'Certificate of Indigency',   0.00),
  ('BUSINESS_PERMIT','Barangay Business Clearance',100.00);

-- Admin account: register normally through the site, then run:
--   UPDATE users SET role = 'admin' WHERE email = 'you@example.com';
