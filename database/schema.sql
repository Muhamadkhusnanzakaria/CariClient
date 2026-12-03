CREATE TABLE IF NOT EXISTS admins (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS businesses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    business_name VARCHAR(200) NOT NULL,
    category VARCHAR(100) DEFAULT NULL,
    address TEXT DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    email VARCHAR(150) DEFAULT NULL,
    website VARCHAR(500) DEFAULT NULL,
    instagram_url VARCHAR(500) DEFAULT NULL,
    status ENUM(
        'Belum dihubungi','Perlu verifikasi','Siap dihubungi','Sudah dihubungi',
        'Menunggu respons','Merespons','Follow-up','Negosiasi','Menjadi client',
        'Tidak tertarik','Tidak dapat dihubungi'
    ) NOT NULL DEFAULT 'Perlu verifikasi',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_business_name (business_name),
    INDEX idx_status (status),
    INDEX idx_city (city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lead_sources (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    business_id BIGINT UNSIGNED NOT NULL,
    source_url VARCHAR(1000) NOT NULL,
    source_type VARCHAR(100) DEFAULT NULL,
    evidence_notes TEXT DEFAULT NULL,
    checked_at DATETIME DEFAULT NULL,
    verified TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_source_business FOREIGN KEY (business_id)
        REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS interactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    business_id BIGINT UNSIGNED NOT NULL,
    channel ENUM('WhatsApp','Instagram','Email','Telepon','Lainnya') NOT NULL DEFAULT 'Lainnya',
    interaction_type ENUM('Catatan','Pesan dikirim','Respons diterima','Meeting') NOT NULL DEFAULT 'Catatan',
    interaction_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    details TEXT DEFAULT NULL,
    next_action_date DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_interaction_business FOREIGN KEY (business_id)
        REFERENCES businesses(id) ON DELETE CASCADE,
    INDEX idx_interaction_date (interaction_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS followup_tasks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    business_id BIGINT UNSIGNED NOT NULL,
    task_title VARCHAR(200) NOT NULL,
    due_at DATETIME NOT NULL,
    task_status ENUM('Belum selesai','Selesai','Dibatalkan') NOT NULL DEFAULT 'Belum selesai',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_followup_business FOREIGN KEY (business_id)
        REFERENCES businesses(id) ON DELETE CASCADE,
    INDEX idx_followup_due (due_at, task_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
