-- CrewSync HR Operational Management Database Schema
CREATE DATABASE IF NOT EXISTS `crewsync_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `crewsync_db`;

CREATE TABLE IF NOT EXISTS `divisions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `code` VARCHAR(20) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `employee_code` VARCHAR(20) NOT NULL UNIQUE,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(120) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `password_plain` VARCHAR(255) NULL,
    `role` ENUM('karyawan', 'kepala_divisi', 'anggota_hrd', 'kepala_hrd') NOT NULL DEFAULT 'karyawan',
    `division_id` INT NULL,
    `position` VARCHAR(100) NOT NULL,
    `base_salary` DECIMAL(15,2) NOT NULL DEFAULT 6000000.00,
    `leave_quota` INT NOT NULL DEFAULT 12,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`division_id`) REFERENCES `divisions`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `request_code` VARCHAR(30) NOT NULL UNIQUE,
    `user_id` INT NOT NULL,
    `category` ENUM('izin', 'lembur') NOT NULL,
    `sub_type` VARCHAR(60) NOT NULL COMMENT 'e.g. Cuti Tahunan, Izin Sakit, Izin Keluar, Dinas Luar, Lembur Hari Kerja, Lembur Akhir Pekan',
    `start_date` DATE NOT NULL,
    `end_date` DATE NOT NULL,
    `start_time` TIME NULL,
    `end_time` TIME NULL,
    `duration_hours` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `duration_days` INT NOT NULL DEFAULT 1,
    `reason` TEXT NOT NULL,
    `attachment_path` VARCHAR(255) NULL,
    `status` ENUM('pending_kadiv', 'pending_hrd', 'pending_kepala_hrd', 'approved', 'rejected') NOT NULL DEFAULT 'pending_kadiv',
    `kadiv_id` INT NULL,
    `kadiv_note` TEXT NULL,
    `kadiv_action_at` DATETIME NULL,
    `hrd_id` INT NULL,
    `hrd_note` TEXT NULL,
    `hrd_action_at` DATETIME NULL,
    `payroll_period` VARCHAR(7) NOT NULL COMMENT 'YYYY-MM',
    `is_payroll_synced` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`kadiv_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`hrd_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `request_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `request_id` INT NOT NULL,
    `actor_id` INT NULL,
    `actor_name` VARCHAR(120) NOT NULL,
    `action` VARCHAR(60) NOT NULL,
    `note` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`request_id`) REFERENCES `requests`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `app_settings` (
    `setting_key` VARCHAR(100) PRIMARY KEY,
    `setting_value` TEXT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
