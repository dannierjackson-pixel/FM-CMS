-- Family Market CMS - Client Ad Server
-- Full schema for the multi-tenant advertiser system.
-- Run once (or let install.php run it). Safe to re-run: uses IF NOT EXISTS.
-- Developer Dannie R Jackson Copyright 2026
-- All Rights Reserved.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- users
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    display_name      VARCHAR(100)    NOT NULL,
    email             VARCHAR(254)    NOT NULL,
    password_hash     VARCHAR(255)    NOT NULL,
    role              ENUM('admin', 'advertiser') NOT NULL DEFAULT 'advertiser',
    status            ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    website_url       VARCHAR(2048)   DEFAULT NULL,
    registration_ip   VARCHAR(45)     DEFAULT NULL,
    weekly_summary_enabled         TINYINT(1)    NOT NULL DEFAULT 1,
    auto_reload_enabled            TINYINT(1)    NOT NULL DEFAULT 0,
    auto_reload_amount_cents       INT UNSIGNED  NOT NULL DEFAULT 0,
    stripe_customer_id             VARCHAR(191)  NULL DEFAULT NULL,
    stripe_payment_method_id       VARCHAR(191)  NULL DEFAULT NULL,
    stripe_payment_method_brand    VARCHAR(32)   NOT NULL DEFAULT '',
    stripe_payment_method_last4    VARCHAR(4)    NOT NULL DEFAULT '',
    created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- ads
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ads (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_user_id     BIGINT UNSIGNED NOT NULL,
    zone              VARCHAR(64)     NOT NULL,
    name              VARCHAR(160)    NOT NULL,
    ad_type           ENUM('image', 'video') NOT NULL DEFAULT 'image',
    destination_url   VARCHAR(2048)   NOT NULL,
    image_path        VARCHAR(500)    NOT NULL DEFAULT '',
    video_path        VARCHAR(500)    NOT NULL DEFAULT '',
    duration_seconds  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    daily_budget_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_budget_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at        DATE            NULL DEFAULT NULL,
    target_states     VARCHAR(255)    NOT NULL DEFAULT '',
    alt_text          VARCHAR(255)    NOT NULL DEFAULT '',
    status            ENUM('pending', 'active', 'paused', 'rejected')
                                      NOT NULL DEFAULT 'pending',
    pause_reason      VARCHAR(32)     NOT NULL DEFAULT '',
    created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                      ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ads_owner_status (owner_user_id, status),
    KEY idx_ads_zone_status (zone, status),
    CONSTRAINT fk_ads_owner
        FOREIGN KEY (owner_user_id) REFERENCES users(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- ad_events  (timestamped impressions and clicks for charts / billing)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ad_events (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ad_id       BIGINT UNSIGNED NOT NULL,
    event_type  ENUM('impression', 'click') NOT NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_events_ad_type_date (ad_id, event_type, created_at),
    KEY idx_events_date_type (created_at, event_type),
    CONSTRAINT fk_events_ad
        FOREIGN KEY (ad_id) REFERENCES ads(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- wallet_transactions  (append-only ledger; balance = SUM of amounts)
-- amount_cents is signed: positive for top-ups, negative for charges.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS wallet_transactions (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id             BIGINT UNSIGNED NOT NULL,
    amount_cents        BIGINT          NOT NULL,
    currency            CHAR(3)         NOT NULL DEFAULT 'USD',
    transaction_type    ENUM('top_up', 'ad_charge', 'refund', 'adjustment')
                                        NOT NULL,
    provider_reference  VARCHAR(191)    NULL,
    description         VARCHAR(255)    NOT NULL DEFAULT '',
    created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_wallet_provider_reference (provider_reference),
    KEY idx_wallet_user_date (user_id, created_at),
    CONSTRAINT fk_wallet_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- payment_checkouts  (optional; used when a payment provider is added)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payment_checkouts (
    id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id               BIGINT UNSIGNED NOT NULL,
    provider_session_id   VARCHAR(191)    NOT NULL,
    amount_cents          BIGINT UNSIGNED NOT NULL,
    currency              CHAR(3)         NOT NULL DEFAULT 'USD',
    status                ENUM('pending', 'paid', 'expired')
                                          NOT NULL DEFAULT 'pending',
    created_at            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at               DATETIME        NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_checkout_provider_session (provider_session_id),
    KEY idx_checkout_user_date (user_id, created_at),
    CONSTRAINT fk_checkout_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- settings  (small key/value store; holds the ad prices and the free allowance)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    setting_key    VARCHAR(64)  NOT NULL,
    setting_value  VARCHAR(191) NOT NULL,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Legacy aggregate table (kept for compatibility with older zone scripts)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ad_stats (
    zone         VARCHAR(64)      NOT NULL,
    ad_key       CHAR(64)         NOT NULL,
    ad_url       TEXT             NOT NULL,
    impressions  BIGINT UNSIGNED  NOT NULL DEFAULT 0,
    clicks       BIGINT UNSIGNED  NOT NULL DEFAULT 0,
    PRIMARY KEY (zone, ad_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- ad_daily_stats (daily impressions, clicks and spend for each ad)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ad_daily_stats (
    ad_id         BIGINT UNSIGNED NOT NULL,
    stat_date     DATE            NOT NULL,
    impressions   BIGINT UNSIGNED NOT NULL DEFAULT 0,
    clicks        BIGINT UNSIGNED NOT NULL DEFAULT 0,
    spend_cents   BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (ad_id, stat_date),
    KEY idx_daily_date (stat_date),
    CONSTRAINT fk_daily_ad FOREIGN KEY (ad_id) REFERENCES ads(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- ad_alerts (sent ad alerts; stops duplicate emails)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ad_alerts (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ad_id       BIGINT UNSIGNED NOT NULL,
    alert_type  VARCHAR(32)     NOT NULL,
    alert_key   VARCHAR(128)    NOT NULL,
    sent_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ad_alert (ad_id, alert_type, alert_key),
    CONSTRAINT fk_ad_alerts_ad FOREIGN KEY (ad_id) REFERENCES ads(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- user_alerts (account-level alerts: low wallet, weekly summary)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_alerts (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    alert_type  VARCHAR(32)     NOT NULL,
    alert_key   VARCHAR(128)    NOT NULL,
    sent_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_alert (user_id, alert_type, alert_key),
    CONSTRAINT fk_user_alerts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- auto_reload_log (automatic top-up attempts)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS auto_reload_log (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id           BIGINT UNSIGNED NOT NULL,
    attempt_key       VARCHAR(64)     NOT NULL,
    amount_cents      BIGINT UNSIGNED NOT NULL,
    currency          CHAR(3)         NOT NULL DEFAULT 'USD',
    payment_intent_id VARCHAR(191)    NULL DEFAULT NULL,
    status            ENUM('pending', 'succeeded', 'failed', 'requires_action')
                                      NOT NULL DEFAULT 'pending',
    error_message     VARCHAR(255)    NOT NULL DEFAULT '',
    created_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                      ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_auto_reload_attempt (attempt_key),
    CONSTRAINT fk_auto_reload_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_resets (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NOT NULL,
    token_hash  CHAR(64)        NOT NULL,
    expires_at  DATETIME        NOT NULL,
    used_at     DATETIME        NULL DEFAULT NULL,
    created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reset_token (token_hash),
    KEY idx_reset_user (user_id),
    KEY idx_reset_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ad_admin_audit (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    action        VARCHAR(64)     NOT NULL,
    details       VARCHAR(1000)   NOT NULL DEFAULT '',
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ad_audit_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('video_cpc_cents', '0'),
    ('video_cpm_cents', '0'),
    ('low_budget_alert_percent', '20'),
    ('expiry_alert_days', '3'),
    ('wallet_low_alert_cents', '500');

SET FOREIGN_KEY_CHECKS = 1;
