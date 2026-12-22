-- Family Market CMS - Client Ad Server
-- Update: video ads, daily stats, budgets, expiry alerts, low wallet alerts,
-- weekly summary support and automatic top-up.
-- Run once on an existing database. Safe to run again: columns, tables and
-- settings are kept. Brand Pro features from Dolphin 8 are not included.
-- Developer Dannie R Jackson Copyright 2026
-- All Rights Reserved.

SET SESSION sql_mode = '';

-- ---------------------------------------------------------------------------
-- users: automatic top-up fields
-- ---------------------------------------------------------------------------
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `weekly_summary_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS `auto_reload_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `auto_reload_amount_cents` INT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `stripe_customer_id` VARCHAR(191) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `stripe_payment_method_id` VARCHAR(191) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `stripe_payment_method_brand` VARCHAR(32) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `stripe_payment_method_last4` VARCHAR(4) NOT NULL DEFAULT '';

-- ---------------------------------------------------------------------------
-- ads: video fields, budgets, end date and pause reason
-- ---------------------------------------------------------------------------
ALTER TABLE `ads`
  MODIFY COLUMN `image_path` VARCHAR(500) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `ad_type` ENUM('image', 'video') NOT NULL DEFAULT 'image' AFTER `name`,
  ADD COLUMN IF NOT EXISTS `video_path` VARCHAR(500) NOT NULL DEFAULT '' AFTER `image_path`,
  ADD COLUMN IF NOT EXISTS `duration_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `video_path`,
  ADD COLUMN IF NOT EXISTS `daily_budget_cents` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `duration_seconds`,
  ADD COLUMN IF NOT EXISTS `total_budget_cents` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `daily_budget_cents`,
  ADD COLUMN IF NOT EXISTS `expires_at` DATE NULL DEFAULT NULL AFTER `total_budget_cents`,
  ADD COLUMN IF NOT EXISTS `target_states` VARCHAR(255) NOT NULL DEFAULT '' AFTER `expires_at`,
  ADD COLUMN IF NOT EXISTS `pause_reason` VARCHAR(32) NOT NULL DEFAULT '' AFTER `status`;

-- ---------------------------------------------------------------------------
-- ad_daily_stats: daily impression, click and spend counts for each ad
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_daily_stats` (
  `ad_id` BIGINT UNSIGNED NOT NULL,
  `stat_date` DATE NOT NULL,
  `impressions` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `clicks` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `spend_cents` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`ad_id`, `stat_date`),
  KEY `idx_daily_date` (`stat_date`),
  CONSTRAINT `fk_daily_ad` FOREIGN KEY (`ad_id`) REFERENCES `ads` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- ad_alerts: one row per sent ad alert, stops duplicate emails
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ad_alerts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ad_id` BIGINT UNSIGNED NOT NULL,
  `alert_type` VARCHAR(32) NOT NULL,
  `alert_key` VARCHAR(128) NOT NULL,
  `sent_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ad_alert` (`ad_id`, `alert_type`, `alert_key`),
  KEY `idx_ad_alerts_ad` (`ad_id`),
  CONSTRAINT `fk_ad_alerts_ad` FOREIGN KEY (`ad_id`) REFERENCES `ads` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- user_alerts: account-level alert log (low wallet, weekly summary)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_alerts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `alert_type` VARCHAR(32) NOT NULL,
  `alert_key` VARCHAR(128) NOT NULL,
  `sent_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_alert` (`user_id`, `alert_type`, `alert_key`),
  KEY `idx_user_alerts_user` (`user_id`),
  CONSTRAINT `fk_user_alerts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- auto_reload_log: automatic top-up attempts
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `auto_reload_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `attempt_key` VARCHAR(64) NOT NULL,
  `amount_cents` BIGINT UNSIGNED NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'USD',
  `payment_intent_id` VARCHAR(191) NULL DEFAULT NULL,
  `status` ENUM('pending', 'succeeded', 'failed', 'requires_action') NOT NULL DEFAULT 'pending',
  `error_message` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_auto_reload_attempt` (`attempt_key`),
  KEY `idx_auto_reload_user_date` (`user_id`, `created_at`),
  CONSTRAINT `fk_auto_reload_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- settings
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
  ('video_cpc_cents', '0'),
  ('video_cpm_cents', '0'),
  ('low_budget_alert_percent', '20'),
  ('expiry_alert_days', '3'),
  ('wallet_low_alert_cents', '500');

-- ---------------------------------------------------------------------------
-- Fill daily totals from events that are already stored.
-- ---------------------------------------------------------------------------
INSERT INTO `ad_daily_stats` (`ad_id`, `stat_date`, `impressions`, `clicks`)
SELECT `ad_id`, DATE(`created_at`),
       COALESCE(SUM(`event_type` = 'impression'), 0),
       COALESCE(SUM(`event_type` = 'click'), 0)
FROM `ad_events`
GROUP BY `ad_id`, DATE(`created_at`)
ON DUPLICATE KEY UPDATE
  `impressions` = VALUES(`impressions`),
  `clicks` = VALUES(`clicks`);

-- ---------------------------------------------------------------------------
-- password_resets and ad_admin_audit
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reset_token` (`token_hash`),
  KEY `idx_reset_user` (`user_id`),
  KEY `idx_reset_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ad_admin_audit` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(64) NOT NULL,
  `details` VARCHAR(1000) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ad_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
