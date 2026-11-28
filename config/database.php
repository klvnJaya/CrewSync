<?php
/**
 * CrewSync Database Connection & Auto-Initializer
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'crewsync_db');
define('DB_USER', 'root');
define('DB_PASS', '');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    try {
        // First connect without DB name to ensure database exists
        $rootPdo = new PDO(
            "mysql:host=" . DB_HOST . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
        $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );

        initializeSchemaAndSeed($pdo);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Koneksi database gagal. Pastikan MySQL di XAMPP sudah berjalan. Detail: ' . $e->getMessage()
        ]);
        exit;
    }
}

function initializeSchemaAndSeed(PDO $pdo): void {
    // Check if users table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'users'");
    if ($stmt->rowCount() > 0) {
        return;
    }

    // Create tables
    $pdo->exec("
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
            `role` ENUM('karyawan', 'kepala_divisi', 'hrd') NOT NULL DEFAULT 'karyawan',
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
            `sub_type` VARCHAR(60) NOT NULL,
            `start_date` DATE NOT NULL,
            `end_date` DATE NOT NULL,
            `start_time` TIME NULL,
            `end_time` TIME NULL,
            `duration_hours` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `duration_days` INT NOT NULL DEFAULT 1,
            `reason` TEXT NOT NULL,
            `attachment_path` VARCHAR(255) NULL,
            `status` ENUM('pending_kadiv', 'pending_hrd', 'approved', 'rejected') NOT NULL DEFAULT 'pending_kadiv',
            `kadiv_id` INT NULL,
            `kadiv_note` TEXT NULL,
            `kadiv_action_at` DATETIME NULL,
            `hrd_id` INT NULL,
            `hrd_note` TEXT NULL,
            `hrd_action_at` DATETIME NULL,
            `payroll_period` VARCHAR(7) NOT NULL,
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
    ");

    // Seed Divisions
    $pdo->exec("
        INSERT INTO `divisions` (`id`, `name`, `code`) VALUES
        (1, 'Teknologi Informasi (IT)', 'IT'),
        (2, 'Marketing & Growth', 'MKT'),
        (3, 'Operasional & Logistik', 'OPS'),
        (4, 'Human Resources & Payroll', 'HRD')
    ");

    // Seed Users (password for all demo accounts: "crewsync123")
    $defaultHash = password_hash('crewsync123', PASSWORD_DEFAULT);
    $stmtUser = $pdo->prepare("
        INSERT INTO `users` (`id`, `employee_code`, `name`, `email`, `password_hash`, `role`, `division_id`, `position`, `base_salary`, `leave_quota`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $users = [
        [1, 'EMP-001', 'Budi Santoso', 'budi@crewsync.id', $defaultHash, 'karyawan', 1, 'Software Engineer', 8500000, 10],
        [2, 'EMP-002', 'Siti Aminah', 'siti@crewsync.id', $defaultHash, 'karyawan', 2, 'Digital Marketing Specialist', 7000000, 12],
        [3, 'EMP-003', 'Andi Wijaya', 'andi@crewsync.id', $defaultHash, 'karyawan', 3, 'Staff Operasional', 6000000, 11],
        [4, 'EMP-004', 'Rizky Pratama', 'rizky@crewsync.id', $defaultHash, 'kepala_divisi', 1, 'Kepala Divisi IT', 14000000, 12],
        [5, 'EMP-005', 'Dewi Lestari', 'dewi@crewsync.id', $defaultHash, 'kepala_divisi', 2, 'Kepala Divisi Marketing', 13500000, 12],
        [6, 'EMP-006', 'Nadia Kusuma', 'nadia@crewsync.id', $defaultHash, 'hrd', 4, 'HRD & Payroll Manager', 13000000, 12],
    ];
    foreach ($users as $u) {
        $stmtUser->execute($u);
    }

    // Seed realistic requests for current month
    $ym = date('Y-m');
    $d1 = date('Y-m-04');
    $d2 = date('Y-m-05');
    $d3 = date('Y-m-10');
    $d4 = date('Y-m-12');
    $d5 = date('Y-m-14');
    $d6 = date('Y-m-16');

    $stmtReq = $pdo->prepare("
        INSERT INTO `requests`
        (`id`, `request_code`, `user_id`, `category`, `sub_type`, `start_date`, `end_date`, `start_time`, `end_time`, `duration_hours`, `duration_days`, `reason`, `attachment_path`, `status`, `kadiv_id`, `kadiv_note`, `kadiv_action_at`, `hrd_id`, `hrd_note`, `hrd_action_at`, `payroll_period`, `is_payroll_synced`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $requests = [
        // 1. Budi - Lembur Hari Kerja (Sudah Approved & Sinkron Siap Gaji)
        [1, 'LMB-' . date('ym') . '-001', 1, 'lembur', 'Lembur Hari Kerja', $d1, $d1, '18:00:00', '21:30:00', 3.5, 1, 'Deploy update modul autentikasi dan perbaikan bug produksi.', null, 'approved', 4, 'Disetujui, memang ada rilis malam.', $d1 . ' 22:00:00', 6, 'Terverifikasi masuk rekap lembur.', $d2 . ' 09:30:00', $ym, 1],
        // 2. Budi - Izin Sakit 2 hari tanpa lampiran (Pending HRD -> akan terdeteksi AI sebagai perlu crosscheck lampiran surat dokter!)
        [2, 'IZN-' . date('ym') . '-002', 1, 'izin', 'Izin Sakit', $d3, date('Y-m-d', strtotime($d3 . ' +1 day')), null, null, 0, 2, 'Demam tinggi dan flu berat, istirahat di rumah.', null, 'pending_hrd', 4, 'Oke lekas sembuh, Budi.', $d3 . ' 10:15:00', null, null, null, $ym, 0],
        // 3. Siti - Lembur Akhir Pekan (Masih Pending Kepala Divisi -> akan ditandai AI belum disetujui Kadiv)
        [3, 'LMB-' . date('ym') . '-003', 2, 'lembur', 'Lembur Akhir Pekan', $d4, $d4, '09:00:00', '14:00:00', 5.0, 1, 'Persiapan materi kampanye promo akhir bulan.', null, 'pending_kadiv', null, null, null, null, null, null, $ym, 0],
        // 4. Siti - Cuti Tahunan (Approved & Synced)
        [4, 'IZN-' . date('ym') . '-004', 2, 'izin', 'Cuti Tahunan', $d5, $d5, null, null, 0, 1, 'Acara keluarga di luar kota.', null, 'approved', 5, 'Approved, pekerjaan sudah didelegasikan.', $d4 . ' 16:00:00', 6, 'Kuota cuti terpotong 1 hari. Sinkron.', $d5 . ' 08:45:00', $ym, 1],
        // 5. Andi - Lembur Hari Kerja (Pending Kadiv)
        [5, 'LMB-' . date('ym') . '-005', 3, 'lembur', 'Lembur Hari Kerja', $d6, $d6, '17:30:00', '21:00:00', 3.5, 1, 'Stock opname gudang dan rekonsiliasi pengiriman.', null, 'pending_kadiv', null, null, null, null, null, null, $ym, 0],
        // 6. Budi - Lembur di tanggal yang sama dengan Izin Sakit (Anomali overlap untuk dideteksi AI!)
        [6, 'LMB-' . date('ym') . '-006', 1, 'lembur', 'Lembur Hari Kerja', $d3, $d3, '19:00:00', '21:00:00', 2.0, 1, 'Cek hotfix server sebentar dari rumah.', null, 'pending_hrd', 4, 'Disetujui karena urgent.', $d3 . ' 21:30:00', null, null, null, $ym, 0],
    ];

    foreach ($requests as $r) {
        $stmtReq->execute($r);
    }

    // Seed Request Logs for Status Tracker
    $stmtLog = $pdo->prepare("INSERT INTO `request_logs` (`request_id`, `actor_id`, `actor_name`, `action`, `note`, `created_at`) VALUES (?, ?, ?, ?, ?, ?)");
    $logs = [
        [1, 1, 'Budi Santoso', 'Diajukan', 'Pengajuan lembur dikirim ke Kepala Divisi IT.', $d1 . ' 17:45:00'],
        [1, 4, 'Rizky Pratama', 'Disetujui Kepala Divisi', 'Disetujui, memang ada rilis malam.', $d1 . ' 22:00:00'],
        [1, 6, 'Nadia Kusuma', 'Diverifikasi HRD & Siap Gaji', 'Terverifikasi masuk rekap lembur.', $d2 . ' 09:30:00'],

        [2, 1, 'Budi Santoso', 'Diajukan', 'Pengajuan izin sakit 2 hari.', $d3 . ' 08:00:00'],
        [2, 4, 'Rizky Pratama', 'Disetujui Kepala Divisi', 'Oke lekas sembuh, Budi.', $d3 . ' 10:15:00'],

        [3, 2, 'Siti Aminah', 'Diajukan', 'Pengajuan lembur akhir pekan menunggu persetujuan Kadiv Marketing.', $d4 . ' 08:50:00'],

        [4, 2, 'Siti Aminah', 'Diajukan', 'Pengajuan cuti tahunan 1 hari.', $d4 . ' 11:00:00'],
        [4, 5, 'Dewi Lestari', 'Disetujui Kepala Divisi', 'Approved, pekerjaan sudah didelegasikan.', $d4 . ' 16:00:00'],
        [4, 6, 'Nadia Kusuma', 'Diverifikasi HRD & Siap Gaji', 'Kuota cuti terpotong 1 hari. Sinkron.', $d5 . ' 08:45:00'],

        [5, 3, 'Andi Wijaya', 'Diajukan', 'Pengajuan lembur stock opname gudang.', $d6 . ' 17:20:00'],

        [6, 1, 'Budi Santoso', 'Diajukan', 'Pengajuan lembur hotfix server.', $d3 . ' 18:55:00'],
        [6, 4, 'Rizky Pratama', 'Disetujui Kepala Divisi', 'Disetujui karena urgent.', $d3 . ' 21:30:00'],
    ];
    foreach ($logs as $l) {
        $stmtLog->execute($l);
    }

    // Default settings
    $pdo->exec("INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES ('gemini_api_key', ''), ('overtime_rate_per_hour', '50000'), ('payroll_cutoff_day', '25')");
}
