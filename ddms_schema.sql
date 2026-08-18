-- ============================================================
-- ddms_schema.sql — Dealer Delivery Management System (DDMS)
-- Additive migration on top of your LIVE database
-- (u303828830_mauryamobility.sql). Verified table-by-table against
-- that export: every table this file creates is IF NOT EXISTS, every
-- seed row is INSERT IGNORE, and none of the 18 new table names
-- collide with anything already in your live schema. This file does
-- NOT alter, drop, or rename any existing table — users, price_list,
-- stock, sales, audit_log, etc. are all left completely untouched.
-- Import via phpMyAdmin directly on your live database.
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+05:30";

-- ── BRANCHES (promotes the hardcoded BRANCHES[] list to a real table) ──
CREATE TABLE IF NOT EXISTS `branches` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(80)  NOT NULL UNIQUE,
  `address`     VARCHAR(255) NOT NULL DEFAULT '',
  `gstin`       VARCHAR(20)  NOT NULL DEFAULT '',
  `active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  BIGINT       NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `branches` (`name`,`address`,`gstin`,`active`,`created_at`) VALUES
('Anishabad',          'Bhattacharya Road, Zero Mile, Patna City', '10AABCN2683C1Z2', 1, 1700000000000),
('Bhattacharya Road',  'Bhattacharya Road, Patna City',            '10AABCN2683C1Z2', 1, 1700000000001),
('Patna City',         'Patna City',                               '10AABCN2683C1Z2', 1, 1700000000002),
('Zero Mile',          'Zero Mile, Patna City',                    '10AABCN2683C1Z2', 1, 1700000000003);

-- ── EMPLOYEE MASTER (dropdown source for Sales Executive / CRE) ──
CREATE TABLE IF NOT EXISTS `employee_master` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `emp_code`    VARCHAR(30)  NOT NULL UNIQUE,
  `name`        VARCHAR(120) NOT NULL,
  `designation` VARCHAR(60)  NOT NULL,   -- sales_executive | cre | pdi_technician | telecaller | showroom_manager | branch_manager | other
  `branch`      VARCHAR(80)  NOT NULL,
  `phone`       VARCHAR(20)  NOT NULL DEFAULT '',
  `active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  BIGINT       NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── VEHICLE BOOKING (root of the delivery workflow) ──
CREATE TABLE IF NOT EXISTS `vehicle_booking` (
  `id`               INT AUTO_INCREMENT PRIMARY KEY,
  `booking_no`       VARCHAR(30)  NOT NULL UNIQUE,
  `branch`           VARCHAR(80)  NOT NULL,
  `customer_name`    VARCHAR(150) NOT NULL,
  `customer_phone`   VARCHAR(20)  NOT NULL DEFAULT '',
  `customer_address` VARCHAR(255) NOT NULL DEFAULT '',
  `model`            VARCHAR(120) NOT NULL DEFAULT '',
  `chassis_no`       VARCHAR(60)  NOT NULL DEFAULT '',
  `engine_no`        VARCHAR(60)  NOT NULL DEFAULT '',
  `sales_executive`  VARCHAR(120) NOT NULL DEFAULT '',
  `cre`              VARCHAR(120) NOT NULL DEFAULT '',
  `booking_date`     DATE         NULL,
  -- workflow stage per spec:
  -- booking -> registration -> insurance -> pdi -> documents_ready ->
  -- gatepass_generated -> pending_gm_approval -> gm_approved -> delivered ->
  -- document_handover -> whatsapp_ack -> otp_verified -> signed -> closed
  `status`           VARCHAR(30)  NOT NULL DEFAULT 'booking',
  `created_by`       VARCHAR(80)  NOT NULL DEFAULT '',
  `created_at`       BIGINT       NOT NULL DEFAULT 0,
  `updated_at`       BIGINT       NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `vehicle_registration` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id`      INT NOT NULL,
  `reg_no`          VARCHAR(30) NOT NULL DEFAULT '',
  `temp_regn_no`    VARCHAR(30) NOT NULL DEFAULT '',
  `temp_valid_upto` DATE NULL,
  `reg_date`        DATE NULL,
  `created_at`      BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`booking_id`) REFERENCES `vehicle_booking`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `insurance` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id`    INT NOT NULL,
  `insurance_co`  VARCHAR(120) NOT NULL DEFAULT '',
  `policy_no`     VARCHAR(60)  NOT NULL DEFAULT '',
  `ir_no`         VARCHAR(60)  NOT NULL DEFAULT '',
  `premium`       DECIMAL(10,2) NOT NULL DEFAULT 0,
  `policy_date`   DATE NULL,
  `created_at`    BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`booking_id`) REFERENCES `vehicle_booking`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `pdi_checklist` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id`   INT NOT NULL,
  `technician`   VARCHAR(120) NOT NULL DEFAULT '',
  `pdi_date`     DATE NULL,
  `items_json`   TEXT NULL,          -- JSON array of {item, ok, remark}
  `remarks`      VARCHAR(255) NOT NULL DEFAULT '',
  `status`       VARCHAR(20)  NOT NULL DEFAULT 'pending', -- pending|passed|failed
  `created_at`   BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`booking_id`) REFERENCES `vehicle_booking`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── GATEPASS — mirrors the physical Vehicle Delivery Order (VDO) slip ──
CREATE TABLE IF NOT EXISTS `gatepass` (
  `id`                       INT AUTO_INCREMENT PRIMARY KEY,
  `gatepass_no`              VARCHAR(30)  NOT NULL UNIQUE,   -- "VDO Sr. No."
  `booking_id`               INT          NULL,
  `branch`                   VARCHAR(80)  NOT NULL,
  -- vehicle block
  `model`                    VARCHAR(120) NOT NULL DEFAULT '',
  `chassis_no`               VARCHAR(60)  NOT NULL DEFAULT '',
  `engine_no`                VARCHAR(60)  NOT NULL DEFAULT '',
  `bajaj_inv_no`             VARCHAR(60)  NOT NULL DEFAULT '',
  `bajaj_inv_date`           DATE NULL,
  `our_inv_no`               VARCHAR(60)  NOT NULL DEFAULT '',
  `our_inv_date`             DATE NULL,
  `del_reg_sr_no`            VARCHAR(60)  NOT NULL DEFAULT '',
  `temp_regn_no`             VARCHAR(30)  NOT NULL DEFAULT '',
  `temp_valid_upto`          DATE NULL,
  `selling_staff_name`       VARCHAR(120) NOT NULL DEFAULT '',
  `staff_code`               VARCHAR(30)  NOT NULL DEFAULT '',
  `veh_application`          VARCHAR(120) NOT NULL DEFAULT '',
  `ex_change_veh`            VARCHAR(120) NOT NULL DEFAULT '',
  `pbs_no`                   VARCHAR(60)  NOT NULL DEFAULT '',
  `loyalty_card`             VARCHAR(60)  NOT NULL DEFAULT '',
  `bajaj_scheme_campaign_code` VARCHAR(60) NOT NULL DEFAULT '',
  -- customer block
  `customer_name`            VARCHAR(150) NOT NULL DEFAULT '',
  `pan_no`                   VARCHAR(20)  NOT NULL DEFAULT '',
  `fh_name`                  VARCHAR(150) NOT NULL DEFAULT '',
  `address`                  VARCHAR(255) NOT NULL DEFAULT '',
  `ps`                       VARCHAR(80)  NOT NULL DEFAULT '',
  `distt`                    VARCHAR(80)  NOT NULL DEFAULT '',
  `state`                    VARCHAR(80)  NOT NULL DEFAULT '',
  `pin_code`                 VARCHAR(10)  NOT NULL DEFAULT '',
  `whatsapp_no`              VARCHAR(20)  NOT NULL DEFAULT '',
  `mobile_no`                VARCHAR(20)  NOT NULL DEFAULT '',
  `email`                    VARCHAR(120) NOT NULL DEFAULT '',
  `cus_gstin`                VARCHAR(20)  NOT NULL DEFAULT '',
  `aadhar_no`                VARCHAR(20)  NOT NULL DEFAULT '',
  `ir_no`                    VARCHAR(60)  NOT NULL DEFAULT '',
  `nominee_name`             VARCHAR(150) NOT NULL DEFAULT '',
  `relationship`             VARCHAR(60)  NOT NULL DEFAULT '',
  `loyalty_card_no`          VARCHAR(60)  NOT NULL DEFAULT '',
  `pan_link_aadhar`          VARCHAR(5)   NOT NULL DEFAULT '',   -- Yes/No
  `pan_copy_received`        TINYINT(1)   NOT NULL DEFAULT 0,
  `aadhar_copy_received`     TINYINT(1)   NOT NULL DEFAULT 0,
  `uf_with`                  VARCHAR(120) NOT NULL DEFAULT '',
  `ro_no`                    VARCHAR(60)  NOT NULL DEFAULT '',
  `hp_file_no`               VARCHAR(60)  NOT NULL DEFAULT '',
  -- delivery confirmation slip
  `items_supplied_short`     TEXT NULL,   -- JSON array of strings
  `delivery_incharge`        VARCHAR(120) NOT NULL DEFAULT '',
  -- approvals (mirrors "Approved by Sales / Accounts / Finance")
  `approved_by_sales`        VARCHAR(120) NOT NULL DEFAULT '',
  `approved_by_sales_at`     BIGINT NULL,
  `approved_by_accounts`     VARCHAR(120) NOT NULL DEFAULT '',
  `approved_by_accounts_at`  BIGINT NULL,
  `approved_by_finance`      VARCHAR(120) NOT NULL DEFAULT '',
  `approved_by_finance_at`   BIGINT NULL,
  -- workflow status (subset of vehicle_booking.status relevant to gatepass)
  `status` VARCHAR(30) NOT NULL DEFAULT 'gatepass_generated',
  -- gatepass_generated | pending_gm_approval | gm_approved | gm_rejected |
  -- delivered | document_handover | whatsapp_ack | otp_verified | signed | closed
  `created_by`   VARCHAR(80) NOT NULL DEFAULT '',
  `created_at`   BIGINT NOT NULL DEFAULT 0,
  `updated_at`   BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`booking_id`) REFERENCES `vehicle_booking`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── GM GATEPASS APPROVAL ──
CREATE TABLE IF NOT EXISTS `gm_approval` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `gatepass_id`  INT NOT NULL,
  `approver`     VARCHAR(120) NOT NULL DEFAULT '',
  `decision`     VARCHAR(20)  NOT NULL DEFAULT 'pending', -- pending|approved|rejected
  `remarks`      VARCHAR(255) NOT NULL DEFAULT '',
  `decided_at`   BIGINT NULL,
  `created_at`   BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`gatepass_id`) REFERENCES `gatepass`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── DOCUMENT HANDOVER CHECKLIST ──
CREATE TABLE IF NOT EXISTS `document_handover` (
  `id`               INT AUTO_INCREMENT PRIMARY KEY,
  `gatepass_id`      INT NOT NULL,
  `checklist_json`   TEXT NULL,   -- JSON array of {doc_name, handed_over}
  `handed_over_by`   VARCHAR(120) NOT NULL DEFAULT '',
  `handover_date`    DATE NULL,
  `customer_present` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at`       BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`gatepass_id`) REFERENCES `gatepass`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── WHATSAPP ACKNOWLEDGEMENT ──
CREATE TABLE IF NOT EXISTS `whatsapp_logs` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `gatepass_id`  INT NOT NULL,
  `phone`        VARCHAR(20) NOT NULL DEFAULT '',
  `message`      VARCHAR(500) NOT NULL DEFAULT '',
  `pdf_path`     VARCHAR(255) NOT NULL DEFAULT '',
  `status`       VARCHAR(20) NOT NULL DEFAULT 'queued', -- queued|sent|failed
  `provider_ref` VARCHAR(120) NOT NULL DEFAULT '',
  `sent_at`      BIGINT NULL,
  `created_at`   BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`gatepass_id`) REFERENCES `gatepass`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `acknowledgement` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `gatepass_id`  INT NOT NULL,
  `acknowledged` TINYINT(1) NOT NULL DEFAULT 0,
  `acknowledged_at` BIGINT NULL,
  `created_at`   BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`gatepass_id`) REFERENCES `gatepass`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── OTP-BASED E-SIGNATURE ──
CREATE TABLE IF NOT EXISTS `otp_logs` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `gatepass_id`   INT NOT NULL,
  `phone`         VARCHAR(20) NOT NULL DEFAULT '',
  `otp_hash`      VARCHAR(128) NOT NULL DEFAULT '',
  `purpose`       VARCHAR(40) NOT NULL DEFAULT 'esign', -- esign|satisfaction_note
  `expires_at`    BIGINT NOT NULL DEFAULT 0,
  `verified`      TINYINT(1) NOT NULL DEFAULT 0,
  `verified_at`   BIGINT NULL,
  `attempts`      INT NOT NULL DEFAULT 0,
  `created_at`    BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`gatepass_id`) REFERENCES `gatepass`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `esignatures` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `gatepass_id`   INT NOT NULL,
  `signer_name`   VARCHAR(150) NOT NULL DEFAULT '',
  `signer_role`   VARCHAR(40)  NOT NULL DEFAULT 'customer',
  `signature_data` LONGTEXT NULL,   -- base64 PNG from signature-pad, or typed name fallback
  `otp_log_id`    INT NULL,
  `ip_address`    VARCHAR(60) NOT NULL DEFAULT '',
  `signed_at`     BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`gatepass_id`) REFERENCES `gatepass`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`otp_log_id`) REFERENCES `otp_logs`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── TELECALLING (D+15 / D+24 / D+25 follow-ups) ──
CREATE TABLE IF NOT EXISTS `telecalling` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id`      INT NOT NULL,
  `follow_up_type`  VARCHAR(10) NOT NULL,   -- D15 | D24 | D25
  `scheduled_date`  DATE NOT NULL,
  `telecaller`      VARCHAR(120) NOT NULL DEFAULT '',
  `status`          VARCHAR(20) NOT NULL DEFAULT 'pending', -- pending|done|not_reachable|escalated
  `remarks`         VARCHAR(255) NOT NULL DEFAULT '',
  `completed_at`    BIGINT NULL,
  `created_at`      BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`booking_id`) REFERENCES `vehicle_booking`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `customer_feedback` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id`   INT NOT NULL,
  `rating`       TINYINT NOT NULL DEFAULT 0,
  `comments`     VARCHAR(500) NOT NULL DEFAULT '',
  `created_at`   BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (`booking_id`) REFERENCES `vehicle_booking`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── NOTIFICATIONS ──
CREATE TABLE IF NOT EXISTS `notifications` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `username`     VARCHAR(60)  NOT NULL DEFAULT '',  -- target user, or '' for role-wide
  `role`         VARCHAR(40)  NOT NULL DEFAULT '',
  `branch`       VARCHAR(80)  NOT NULL DEFAULT '',
  `title`        VARCHAR(150) NOT NULL DEFAULT '',
  `message`      VARCHAR(500) NOT NULL DEFAULT '',
  `link_type`    VARCHAR(30)  NOT NULL DEFAULT '',   -- gatepass|booking|telecalling
  `link_id`      INT NULL,
  `is_read`      TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`   BIGINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── ROLES / PERMISSIONS (reference tables — access itself is still
--    enforced in PHP via require_role(), same pattern as the existing app) ──
CREATE TABLE IF NOT EXISTS `roles` (
  `id`    INT AUTO_INCREMENT PRIMARY KEY,
  `code`  VARCHAR(40) NOT NULL UNIQUE,
  `label` VARCHAR(80) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `roles` (`code`,`label`) VALUES
('admin','Administrator'),
('director','Managing Director'),
('gm_sales','General Manager'),
('branch_manager','Branch Manager'),
('showroom_manager','Showroom Manager'),
('sales_executive','Sales Executive'),
('cre','CRE'),
('pdi_technician','PDI Technician'),
('telecaller','Telecaller');

CREATE TABLE IF NOT EXISTS `permissions` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `role_code`  VARCHAR(40) NOT NULL,
  `module`     VARCHAR(60) NOT NULL,   -- e.g. ddms.gatepass, ddms.gm_approval
  `can_view`   TINYINT(1) NOT NULL DEFAULT 1,
  `can_edit`   TINYINT(1) NOT NULL DEFAULT 0,
  `can_approve` TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `permissions` (`role_code`,`module`,`can_view`,`can_edit`,`can_approve`) VALUES
('branch_manager','ddms.gatepass',1,1,0),
('showroom_manager','ddms.gatepass',1,1,0),
('sales_executive','ddms.gatepass',1,1,0),
('gm_sales','ddms.gm_approval',1,1,1),
('director','ddms.gm_approval',1,1,1),
('admin','ddms.gm_approval',1,1,1),
('cre','ddms.telecalling',1,1,0),
('telecaller','ddms.telecalling',1,1,0),
('pdi_technician','ddms.pdi',1,1,0);

-- ── audit_log already exists in your live database — reused as-is, untouched ──
-- ── Verified against your live u303828830_mauryamobility.sql export:
--    `users`.`role` is ALREADY `varchar(40)`, which comfortably fits every new
--    DDMS role code (longest is 'showroom_manager' = 16 chars). No ALTER to
--    `users`, or to any other existing table, is performed by this file. ──
