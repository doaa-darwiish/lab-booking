CREATE DATABASE IF NOT EXISTS lab_booking_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE lab_booking_db;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'supervisor') NOT NULL DEFAULT 'student',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS resources (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    category ENUM('study_room', 'lab_station', 'meeting_room') NOT NULL DEFAULT 'study_room',
    location_code VARCHAR(50) NOT NULL,
    capacity INT NOT NULL DEFAULT 4,
    equipment_tags VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    resource_id INT NOT NULL,
    user_id INT NOT NULL,
    booking_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    duration_minutes INT NOT NULL,
    team_members VARCHAR(255) NULL,
    purpose VARCHAR(200) NOT NULL,
    status ENUM('confirmed', 'cancelled') NOT NULL DEFAULT 'confirmed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_bookings_resource FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE,
    CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_resource_date_status (resource_id, booking_date, status),
    INDEX idx_user_week_status (user_id, booking_date, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO resources (name, category, location_code, capacity, equipment_tags, is_active) VALUES
('غرفة النقاش الذكية A1', 'study_room', 'مبنى الهندسة - ط2', 6, 'شاشة 4K، سبورة تفاعلية، HDMI', 1),
('محطة مختبر الحوسبة L-04', 'lab_station', 'مختبر النظم - ط1', 2, 'RTX Workstation، Linux/Docker، شاشة مزدوجة', 1),
('قاعة اجتماعات المشاريع M-10', 'meeting_room', 'مركز الابتكار - ط3', 10, 'نظام عرض لاسلكي، سبورة زجاجية، مقابس متعددة', 1),
('غرفة الدراسة الهادئة S-07', 'study_room', 'المكتبة المركزية - ط1', 4, 'إضاءة مكتبية، مقابس طاقة، عزل صوتي', 1),
('محطة مختبر الشبكات L-12', 'lab_station', 'مختبر الشبكات - ط2', 2, 'راوترات وأجهزة اختبار، محلل حزم', 1);
```[cite: 6]