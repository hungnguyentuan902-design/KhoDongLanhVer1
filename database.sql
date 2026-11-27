CREATE DATABASE IF NOT EXISTS khodonglanh_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE khodonglanh_db;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    discord_id VARCHAR(32) NULL UNIQUE,
    discord_username VARCHAR(100) NULL,
    discord_token_hash CHAR(64) NULL,
    discord_token_enc TEXT NULL,
    balance INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS task_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token VARCHAR(64) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    source VARCHAR(50) NOT NULL,
    reward INT NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    status ENUM('pending', 'completed', 'expired') NOT NULL DEFAULT 'pending',
    created_at INT UNSIGNED NOT NULL,
    completed_at INT UNSIGNED NULL,
    INDEX idx_user_source_status_time (user_id, source, status, created_at),
    CONSTRAINT fk_task_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pending_rewards (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    source VARCHAR(50) NOT NULL DEFAULT 'pcs_hienthi',
    alias_code VARCHAR(100) NOT NULL,
    reward INT UNSIGNED NOT NULL DEFAULT 20000,
    status ENUM('pending_approval', 'approved', 'rejected') NOT NULL DEFAULT 'pending_approval',
    created_at INT UNSIGNED NOT NULL,
    unlock_at INT UNSIGNED NOT NULL,
    approved_at INT UNSIGNED NULL,
    INDEX idx_pending_status_unlock (status, unlock_at),
    INDEX idx_pending_user (user_id),
    CONSTRAINT fk_pending_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS withdraws (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    method VARCHAR(50) NOT NULL,
    account_info VARCHAR(180) NOT NULL,
    amount INT UNSIGNED NOT NULL,
    status ENUM('pending', 'paid', 'rejected') NOT NULL DEFAULT 'pending',
    pay_deadline DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_withdraw_user (user_id),
    CONSTRAINT fk_wd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
