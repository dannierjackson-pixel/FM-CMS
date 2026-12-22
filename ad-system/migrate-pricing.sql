-- Family Market CMS - Client Ad Server
-- Run this once in phpMyAdmin on an existing database to add ad prices.
-- Safe to run more than once: it only creates the table and default rows.
--
-- Developer Dannie R Jackson Copyright 2026
-- All Rights Reserved.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
    setting_key    VARCHAR(64)  NOT NULL,
    setting_value  VARCHAR(191) NOT NULL,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- These rows are optional. The pages use 1,000 free impressions and no charge
-- until the admin saves the prices page.
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('free_impressions', 1000),
    ('cpm_cents', 0),
    ('cpc_cents', 0);
