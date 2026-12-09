-- Infeg Subscription Management Software — complete database (single file, safe for a live server)
-- • Select your database first (phpMyAdmin: click the database, then Import). No CREATE DATABASE / DROP statements.
-- • Uses IF NOT EXISTS, so re-running never deletes or overwrites existing data.
-- • Replaces every earlier migration file (migration*.sql) — you do not need them.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS organization_settings (id INT PRIMARY KEY, company_name VARCHAR(150) NOT NULL, company_logo VARCHAR(255) NULL, company_email VARCHAR(191) NOT NULL, gstin VARCHAR(15) NULL, state_code CHAR(2) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS admins (id INT AUTO_INCREMENT PRIMARY KEY, role ENUM('super_admin','project_admin') NOT NULL DEFAULT 'project_admin', username VARCHAR(80) NOT NULL UNIQUE, email VARCHAR(191) NULL, password_hash VARCHAR(255) NOT NULL, full_name VARCHAR(120) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS password_resets (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, used_at DATETIME NULL, INDEX(token_hash), FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS applications (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, url VARCHAR(255) NULL, description TEXT NULL, deleted_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS plans (id INT AUTO_INCREMENT PRIMARY KEY, application_id INT NOT NULL, name VARCHAR(80) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'INR', amount_paise BIGINT NOT NULL, qty INT NOT NULL DEFAULT 1, months INT NOT NULL DEFAULT 1, deleted_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (application_id) REFERENCES applications(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS subscriptions (id INT AUTO_INCREMENT PRIMARY KEY, subscriber_id CHAR(10) NOT NULL UNIQUE, site_id VARCHAR(60) NOT NULL, subscriber_name VARCHAR(120) NOT NULL, subscriber_address TEXT NULL, email VARCHAR(191) NOT NULL, phone VARCHAR(20) NULL,
 plan_id INT NOT NULL, license_key VARCHAR(32) NOT NULL UNIQUE, status ENUM('trial','pending_payment','active','inactive','cancelled') NOT NULL DEFAULT 'trial',
 trial_ends_at DATETIME NULL, period_start DATETIME NOT NULL, period_end DATETIME NULL, activated_at DATETIME NULL, inactivated_at DATETIME NULL, deleted_at DATETIME NULL,
 rem_trial TINYINT(1) NOT NULL DEFAULT 1, rem_payment TINYINT(1) NOT NULL DEFAULT 1, rem_overdue TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (plan_id) REFERENCES plans(id), INDEX(status), INDEX(deleted_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS charges (id INT AUTO_INCREMENT PRIMARY KEY, subscription_id INT NOT NULL, order_id VARCHAR(30) NOT NULL UNIQUE, status ENUM('paid','pending','failed') NOT NULL DEFAULT 'paid', months INT NOT NULL, list_paise BIGINT NOT NULL, amount_paise BIGINT NOT NULL, adjustment_paise BIGINT NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL,
 period_start DATETIME NULL, period_end DATETIME NULL, mode ENUM('upi','bank','cash','card','other') NOT NULL, reference VARCHAR(80) NULL, charged_at DATETIME NOT NULL, FOREIGN KEY (subscription_id) REFERENCES subscriptions(id), INDEX(charged_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS notification_settings (id INT PRIMARY KEY, trial_days_before INT NOT NULL DEFAULT 3, payment_days_before INT NOT NULL DEFAULT 5, overdue_days_after INT NOT NULL DEFAULT 1, trial_on TINYINT(1) NOT NULL DEFAULT 1, payment_on TINYINT(1) NOT NULL DEFAULT 1, overdue_on TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS notification_log (id INT AUTO_INCREMENT PRIMARY KEY, subscription_id INT NOT NULL, type VARCHAR(10) NOT NULL, ref_date DATE NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY u (subscription_id,type,ref_date), FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS mail_logs (id INT AUTO_INCREMENT PRIMARY KEY, to_email VARCHAR(191), subject VARCHAR(255), type VARCHAR(40), sent TINYINT(1), error VARCHAR(255) NULL, subscription_id INT NULL, channel VARCHAR(10) NOT NULL DEFAULT 'email', body TEXT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(subscription_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_logs (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT NULL, action VARCHAR(60), detail VARCHAR(255), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS activity_log (id INT AUTO_INCREMENT PRIMARY KEY, subscription_id INT NOT NULL, activity_date DATE NOT NULL, sessions INT NOT NULL DEFAULT 0, minutes INT NOT NULL DEFAULT 0, UNIQUE KEY u (subscription_id, activity_date), FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS churn_scores (subscription_id INT PRIMARY KEY, risk DECIMAL(5,3) NOT NULL, level VARCHAR(8) NOT NULL, reasons TEXT NULL, method VARCHAR(20) NOT NULL, computed_at DATETIME NOT NULL, FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Starting data (only inserted if missing)
INSERT IGNORE INTO organization_settings (id, company_name, company_email, state_code) VALUES (1, 'Infeg Technologies', 'admin@infegtech.com', '');
INSERT IGNORE INTO notification_settings (id) VALUES (1);
-- First login: username  superadmin   password  Infeg@63EefaIt
-- CHANGE IT IMMEDIATELY: Settings > My account (also set your real email there for password-reset links).
INSERT INTO admins (role, username, email, password_hash, full_name)
SELECT 'super_admin', 'superadmin', 'admin@infegtech.com', '$2y$10$TBWeaFtaIsnPgnHNjjm/p.g3uplr8Zg9ytSAaVleBpbGfYTee3VdS', 'Super Admin' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM admins WHERE username = 'superadmin');
