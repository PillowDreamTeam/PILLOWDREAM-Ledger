-- 枕梦记账 PILLOWDREAM Ledger · 数据库结构
-- MySQL 5.7+ / 8.0，字符集 utf8mb4
-- 导入方式：mysql -u root -p < sql/schema.sql
-- 或者直接使用 install.php 安装向导

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `display_name` VARCHAR(50) NOT NULL DEFAULT '',
  `email` VARCHAR(120) NOT NULL DEFAULT '',
  `role_id` INT UNSIGNED NOT NULL DEFAULT 2,
  `status` TINYINT NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `last_login_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_role` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL,
  `slug` VARCHAR(50) NOT NULL,
  `permissions` TEXT NOT NULL,
  `is_system` TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ledgers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(60) NOT NULL,
  `owner_id` INT UNSIGNED NOT NULL,
  `kind` VARCHAR(12) NOT NULL DEFAULT 'personal',
  `currency` CHAR(3) NOT NULL DEFAULT 'CNY',
  `note` VARCHAR(200) NOT NULL DEFAULT '',
  `archived` TINYINT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_owner` (`owner_id`, `archived`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ledger_members` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ledger_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `role` VARCHAR(12) NOT NULL DEFAULT 'viewer',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ledger_user` (`ledger_id`, `user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `accounts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `ledger_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `name` VARCHAR(60) NOT NULL,
  `type` VARCHAR(20) NOT NULL DEFAULT 'cash',
  `initial_balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `currency` CHAR(3) NOT NULL DEFAULT 'CNY',
  `note` VARCHAR(200) NOT NULL DEFAULT '',
  `sort` INT NOT NULL DEFAULT 0,
  `archived` TINYINT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`, `archived`),
  KEY `idx_ledger` (`ledger_id`, `archived`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `ledger_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `name` VARCHAR(60) NOT NULL,
  `type` VARCHAR(10) NOT NULL DEFAULT 'expense',
  `parent_id` INT UNSIGNED NULL,
  `icon` VARCHAR(16) NOT NULL DEFAULT '',
  `sort` INT NOT NULL DEFAULT 0,
  `archived` TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`, `type`, `parent_id`),
  KEY `idx_ledger_type` (`ledger_id`, `type`, `parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `ledger_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `type` VARCHAR(10) NOT NULL,
  `account_id` INT UNSIGNED NULL,
  `to_account_id` INT UNSIGNED NULL,
  `category_id` INT UNSIGNED NULL,
  `amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `fee` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `occurred_at` DATETIME NOT NULL,
  `note` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_date` (`user_id`, `occurred_at`),
  KEY `idx_account` (`user_id`, `account_id`),
  KEY `idx_category` (`user_id`, `category_id`),
  KEY `idx_ledger_date` (`ledger_id`, `occurred_at`),
  KEY `idx_ledger_account` (`ledger_id`, `account_id`),
  KEY `idx_ledger_category` (`ledger_id`, `category_id`),
  KEY `idx_ledger_tx` (`ledger_id`, `to_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `recurring` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `ledger_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `name` VARCHAR(80) NOT NULL,
  `type` VARCHAR(10) NOT NULL DEFAULT 'expense',
  `account_id` INT UNSIGNED NULL,
  `to_account_id` INT UNSIGNED NULL,
  `category_id` INT UNSIGNED NULL,
  `amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `note` VARCHAR(255) NOT NULL DEFAULT '',
  `freq` VARCHAR(10) NOT NULL DEFAULT 'monthly',
  `interval_num` INT NOT NULL DEFAULT 1,
  `next_run` DATE NOT NULL,
  `active` TINYINT NOT NULL DEFAULT 1,
  `last_run` DATE NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`, `active`, `next_run`),
  KEY `idx_ledger` (`ledger_id`, `active`, `next_run`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `budgets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `ledger_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `year` SMALLINT NOT NULL,
  `type` VARCHAR(10) NOT NULL DEFAULT 'expense',
  `category_id` INT UNSIGNED NULL,
  `amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `note` VARCHAR(200) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_user_year` (`user_id`, `year`),
  KEY `idx_ledger_year` (`ledger_id`, `year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `debts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `ledger_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `direction` VARCHAR(5) NOT NULL DEFAULT 'in',
  `counterparty` VARCHAR(80) NOT NULL DEFAULT '',
  `amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `due_date` DATE NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'open',
  `note` VARCHAR(200) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `done_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`, `status`),
  KEY `idx_ledger` (`ledger_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(120) NOT NULL,
  `body` TEXT NULL,
  `link` VARCHAR(255) NOT NULL DEFAULT '',
  `level` VARCHAR(10) NOT NULL DEFAULT 'info',
  `read_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`, `read_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `skey` VARCHAR(64) NOT NULL,
  `svalue` MEDIUMTEXT NULL,
  PRIMARY KEY (`user_id`, `skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ai_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `role` VARCHAR(12) NOT NULL,
  `content` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `backups` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `filename` VARCHAR(120) NOT NULL,
  `size` BIGINT NOT NULL DEFAULT 0,
  `kind` VARCHAR(16) NOT NULL DEFAULT 'manual',
  `status` VARCHAR(16) NOT NULL DEFAULT 'ok',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `ip` VARCHAR(45) NOT NULL DEFAULT '',
  `success` TINYINT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ip` (`ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attachments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `transaction_id` INT UNSIGNED NOT NULL,
  `original_name` VARCHAR(200) NOT NULL DEFAULT '',
  `stored_name` VARCHAR(200) NOT NULL,
  `mime` VARCHAR(80) NOT NULL DEFAULT '',
  `size` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user_tx` (`user_id`, `transaction_id`),
  KEY `idx_tx` (`transaction_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `updates` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `from_version` VARCHAR(30) NOT NULL DEFAULT '',
  `to_version` VARCHAR(30) NOT NULL DEFAULT '',
  `package` VARCHAR(200) NOT NULL DEFAULT '',
  `status` VARCHAR(16) NOT NULL DEFAULT 'success',
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `roles` (`id`, `name`, `slug`, `permissions`, `is_system`) VALUES
  (1, '管理员', 'admin', '["*"]', 1),
  (2, '记账员', 'bookkeeper', '["tx.view","tx.edit","account.manage","category.manage","report.view","report.export","ai.use","budget.manage","debt.manage"]', 1),
  (3, '只读成员', 'viewer', '["tx.view","report.view"]', 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

SET FOREIGN_KEY_CHECKS = 1;
