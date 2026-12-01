-- HRAS legacy data dump generated from data/mdd.sqlite
-- This dump creates and selects the `hras` database, so it can be imported
-- directly in phpMyAdmin without selecting a database first.
-- Generated: 2026-11-18 11:17:55

CREATE DATABASE IF NOT EXISTS `hras` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `hras`;

SET NAMES utf8mb4;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET FOREIGN_KEY_CHECKS = 0;

DROP TRIGGER IF EXISTS trg_on_courses_intake_insert;
DROP TRIGGER IF EXISTS trg_on_courses_intake_update;

CREATE TABLE IF NOT EXISTS regions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            code VARCHAR(191) NOT NULL,
            location VARCHAR(255) NULL,
            UNIQUE KEY uq_regions_name (name),
            UNIQUE KEY uq_regions_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS divisions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            region_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            code VARCHAR(191) NOT NULL,
            UNIQUE KEY uq_divisions_code (code),
            KEY idx_divisions_region (region_id),
            CONSTRAINT fk_divisions_region FOREIGN KEY (region_id) REFERENCES regions(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            division_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            code VARCHAR(191) NOT NULL,
            UNIQUE KEY uq_stations_code (code),
            KEY idx_stations_division (division_id),
            CONSTRAINT fk_stations_division FOREIGN KEY (division_id) REFERENCES divisions(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS posts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            station_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            code VARCHAR(191) NOT NULL,
            UNIQUE KEY uq_posts_code (code),
            KEY idx_posts_station (station_id),
            CONSTRAINT fk_posts_station FOREIGN KEY (station_id) REFERENCES stations(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS directorates (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            code VARCHAR(191) NOT NULL,
            description TEXT NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_directorates_name (name),
            UNIQUE KEY uq_directorates_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS units (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            directorate_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            code VARCHAR(191) NOT NULL,
            description TEXT NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_units_code (code),
            KEY idx_units_directorate (directorate_id),
            CONSTRAINT fk_units_directorate FOREIGN KEY (directorate_id) REFERENCES directorates(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(191) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            full_name VARCHAR(255) NOT NULL,
            role VARCHAR(64) NOT NULL,
            region_id INT UNSIGNED NULL,
            division_id INT UNSIGNED NULL,
            station_id INT UNSIGNED NULL,
            post_id INT UNSIGNED NULL,
            email VARCHAR(191) NULL,
            phone VARCHAR(64) NULL,
            directorate_id INT UNSIGNED NULL,
            unit_id INT UNSIGNED NULL,
            UNIQUE KEY uq_users_username (username),
            CONSTRAINT fk_users_directorate FOREIGN KEY (directorate_id) REFERENCES directorates(id),
            CONSTRAINT fk_users_unit FOREIGN KEY (unit_id) REFERENCES units(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS employees (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            service_no VARCHAR(191) NOT NULL,
            full_name VARCHAR(255) NOT NULL,
            gender VARCHAR(1) NOT NULL,
            rank VARCHAR(64) NOT NULL,
            region_id INT UNSIGNED NULL,
            division_id INT UNSIGNED NULL,
            station_id INT UNSIGNED NULL,
            post_id INT UNSIGNED NULL,
            phone VARCHAR(64) NULL,
            active TINYINT NOT NULL DEFAULT 1,
            email VARCHAR(191) NULL,
            directorate VARCHAR(255) NULL,
            unit VARCHAR(255) NULL,
            photo_path VARCHAR(512) NULL,
            annual_leave_days INT NOT NULL DEFAULT 30,
            UNIQUE KEY uq_employees_service_no (service_no),
            KEY idx_employees_active (active),
            KEY idx_employees_region (region_id),
            KEY idx_employees_division (division_id),
            KEY idx_employees_station (station_id),
            KEY idx_employees_post (post_id),
            CONSTRAINT chk_employees_gender CHECK (gender IN ('M','F')),
            CONSTRAINT fk_employees_region FOREIGN KEY (region_id) REFERENCES regions(id),
            CONSTRAINT fk_employees_division FOREIGN KEY (division_id) REFERENCES divisions(id),
            CONSTRAINT fk_employees_station FOREIGN KEY (station_id) REFERENCES stations(id),
            CONSTRAINT fk_employees_post FOREIGN KEY (post_id) REFERENCES posts(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS daily_status (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            `date` VARCHAR(10) NOT NULL,
            status VARCHAR(32) NOT NULL,
            notes TEXT NULL,
            recorded_by INT UNSIGNED NULL,
            auto_status TINYINT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_daily_status_employee_date (employee_id, `date`),
            KEY idx_daily_status_date (`date`),
            CONSTRAINT chk_daily_status CHECK (status IN
                ('present','awol','leave','sick','wounded','suspended','disciplinary',
                 'on_duty','on_course','deserted','special_assignment','undeployed',
                 'death','retired','missing')),
            CONSTRAINT fk_daily_status_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_daily_status_recorder FOREIGN KEY (recorded_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reports (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            post_id INT UNSIGNED NULL,
            station_id INT UNSIGNED NULL,
            division_id INT UNSIGNED NULL,
            region_id INT UNSIGNED NULL,
            scope_level VARCHAR(32) NOT NULL DEFAULT 'post',
            `date` VARCHAR(10) NOT NULL,
            generated_by INT UNSIGNED NULL,
            generated_at DATETIME NOT NULL,
            summary_json TEXT NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'approved',
            reviewed_by INT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            review_notes TEXT NULL,
            current_level VARCHAR(32) NULL,
            revision INT NOT NULL DEFAULT 0,
            directorate_id INT UNSIGNED NULL,
            unit_id INT UNSIGNED NULL,
            KEY idx_reports_status (status),
            KEY idx_reports_current_level (current_level),
            CONSTRAINT fk_reports_post FOREIGN KEY (post_id) REFERENCES posts(id),
            CONSTRAINT fk_reports_station FOREIGN KEY (station_id) REFERENCES stations(id),
            CONSTRAINT fk_reports_division FOREIGN KEY (division_id) REFERENCES divisions(id),
            CONSTRAINT fk_reports_region FOREIGN KEY (region_id) REFERENCES regions(id),
            CONSTRAINT fk_reports_directorate FOREIGN KEY (directorate_id) REFERENCES directorates(id),
            CONSTRAINT fk_reports_unit FOREIGN KEY (unit_id) REFERENCES units(id),
            CONSTRAINT fk_reports_generator FOREIGN KEY (generated_by) REFERENCES users(id),
            CONSTRAINT fk_reports_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS report_actions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            report_id INT UNSIGNED NOT NULL,
            action VARCHAR(64) NOT NULL,
            from_level VARCHAR(32) NULL,
            to_level VARCHAR(32) NULL,
            user_id INT UNSIGNED NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_report_actions_report (report_id),
            CONSTRAINT fk_report_actions_report FOREIGN KEY (report_id) REFERENCES reports(id) ON DELETE CASCADE,
            CONSTRAINT fk_report_actions_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            post_id INT UNSIGNED NULL,
            station_id INT UNSIGNED NULL,
            division_id INT UNSIGNED NULL,
            region_id INT UNSIGNED NULL,
            leave_type VARCHAR(64) NOT NULL DEFAULT 'Annual',
            start_date VARCHAR(10) NOT NULL,
            end_date VARCHAR(10) NOT NULL,
            reason TEXT NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            submitted_by INT UNSIGNED NULL,
            submitted_at DATETIME NOT NULL,
            reviewed_by INT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            review_notes TEXT NULL,
            destination VARCHAR(255) NULL,
            expiry_notified TINYINT NOT NULL DEFAULT 0,
            directorate_id INT UNSIGNED NULL,
            unit_id INT UNSIGNED NULL,
            KEY idx_leave_requests_employee (employee_id),
            KEY idx_leave_requests_status (status),
            CONSTRAINT fk_leave_requests_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_leave_requests_post FOREIGN KEY (post_id) REFERENCES posts(id),
            CONSTRAINT fk_leave_requests_station FOREIGN KEY (station_id) REFERENCES stations(id),
            CONSTRAINT fk_leave_requests_division FOREIGN KEY (division_id) REFERENCES divisions(id),
            CONSTRAINT fk_leave_requests_region FOREIGN KEY (region_id) REFERENCES regions(id),
            CONSTRAINT fk_leave_requests_directorate FOREIGN KEY (directorate_id) REFERENCES directorates(id),
            CONSTRAINT fk_leave_requests_unit FOREIGN KEY (unit_id) REFERENCES units(id),
            CONSTRAINT fk_leave_requests_submitter FOREIGN KEY (submitted_by) REFERENCES users(id),
            CONSTRAINT fk_leave_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_types (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            min_role VARCHAR(64) NOT NULL DEFAULT 'station_commander',
            active TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_leave_types_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_extensions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            leave_request_id INT UNSIGNED NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            old_end_date VARCHAR(10) NOT NULL,
            new_end_date VARCHAR(10) NOT NULL,
            reason TEXT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            requested_by INT UNSIGNED NULL,
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reviewed_by INT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            review_notes TEXT NULL,
            KEY idx_leave_ext_leave (leave_request_id),
            CONSTRAINT chk_leave_extensions_status CHECK (status IN ('pending','approved','rejected')),
            CONSTRAINT fk_leave_ext_request FOREIGN KEY (leave_request_id) REFERENCES leave_requests(id) ON DELETE CASCADE,
            CONSTRAINT fk_leave_ext_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_leave_ext_requester FOREIGN KEY (requested_by) REFERENCES users(id),
            CONSTRAINT fk_leave_ext_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_adjustments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            days INT NOT NULL,
            reason TEXT NOT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_leave_adjustments_employee (employee_id),
            CONSTRAINT fk_leave_adjustments_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_leave_adjustments_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leave_sms_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            leave_request_id INT UNSIGNED NULL,
            employee_id INT UNSIGNED NULL,
            phone VARCHAR(64) NULL,
            status VARCHAR(32) NOT NULL,
            event_type VARCHAR(32) NOT NULL DEFAULT 'leave',
            event_id INT UNSIGNED NULL,
            message TEXT NOT NULL,
            provider VARCHAR(64) NULL,
            response TEXT NULL,
            provider_ref VARCHAR(191) NULL,
            provider_status VARCHAR(191) NULL,
            failure_code INT NULL,
            failure_reason TEXT NULL,
            retry_count INT NOT NULL DEFAULT 0,
            last_retry_at DATETIME NULL,
            sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_leave_sms_request (leave_request_id),
            KEY idx_leave_sms_employee (employee_id),
            KEY idx_leave_sms_event (event_type, event_id),
            KEY idx_leave_sms_retry (failure_code, retry_count, response(64)),
            CONSTRAINT fk_leave_sms_request FOREIGN KEY (leave_request_id) REFERENCES leave_requests(id) ON DELETE CASCADE,
            CONSTRAINT fk_leave_sms_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transfers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            transfer_scope VARCHAR(32) NOT NULL DEFAULT 'hierarchy',
            from_region_id INT UNSIGNED NULL,
            from_division_id INT UNSIGNED NULL,
            from_station_id INT UNSIGNED NULL,
            from_post_id INT UNSIGNED NULL,
            to_region_id INT UNSIGNED NULL,
            to_division_id INT UNSIGNED NULL,
            to_station_id INT UNSIGNED NULL,
            to_post_id INT UNSIGNED NULL,
            from_directorate_id INT UNSIGNED NULL,
            from_unit_id INT UNSIGNED NULL,
            to_directorate_id INT UNSIGNED NULL,
            to_unit_id INT UNSIGNED NULL,
            reason TEXT NULL,
            transfer_date VARCHAR(10) NOT NULL,
            effective_date VARCHAR(10) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            requested_by INT UNSIGNED NULL,
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reviewed_by INT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            review_notes TEXT NULL,
            executed_by INT UNSIGNED NULL,
            executed_at DATETIME NULL,
            report_status VARCHAR(32) NOT NULL DEFAULT 'pending',
            reported_by INT UNSIGNED NULL,
            reported_at DATETIME NULL,
            report_notes TEXT NULL,
            movement_type VARCHAR(32) NOT NULL DEFAULT 'transfer',
            KEY idx_transfers_employee (employee_id),
            KEY idx_transfers_status (status),
            CONSTRAINT chk_transfers_scope CHECK (transfer_scope IN ('hierarchy','directorate')),
            CONSTRAINT chk_transfers_status CHECK (status IN ('pending','approved','rejected','executed','cancelled')),
            CONSTRAINT chk_transfers_report_status CHECK (report_status IN ('pending','reported')),
            CONSTRAINT chk_transfers_movement CHECK (movement_type IN ('transfer','attachment')),
            CONSTRAINT fk_transfers_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_transfers_to_region FOREIGN KEY (to_region_id) REFERENCES regions(id),
            CONSTRAINT fk_transfers_to_division FOREIGN KEY (to_division_id) REFERENCES divisions(id),
            CONSTRAINT fk_transfers_to_station FOREIGN KEY (to_station_id) REFERENCES stations(id),
            CONSTRAINT fk_transfers_to_post FOREIGN KEY (to_post_id) REFERENCES posts(id),
            CONSTRAINT fk_transfers_from_directorate FOREIGN KEY (from_directorate_id) REFERENCES directorates(id),
            CONSTRAINT fk_transfers_from_unit FOREIGN KEY (from_unit_id) REFERENCES units(id),
            CONSTRAINT fk_transfers_to_directorate FOREIGN KEY (to_directorate_id) REFERENCES directorates(id),
            CONSTRAINT fk_transfers_to_unit FOREIGN KEY (to_unit_id) REFERENCES units(id),
            CONSTRAINT fk_transfers_requester FOREIGN KEY (requested_by) REFERENCES users(id),
            CONSTRAINT fk_transfers_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
            CONSTRAINT fk_transfers_executor FOREIGN KEY (executed_by) REFERENCES users(id),
            CONSTRAINT fk_transfers_reporter FOREIGN KEY (reported_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS special_assignments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            nature VARCHAR(255) NULL,
            place VARCHAR(255) NULL,
            start_date VARCHAR(10) NOT NULL,
            end_date VARCHAR(10) NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'active',
            notes TEXT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            ended_at DATETIME NULL,
            end_remarks TEXT NULL,
            KEY idx_special_assignments_employee (employee_id),
            CONSTRAINT chk_special_assignments_status CHECK (status IN ('active','completed','cancelled')),
            CONSTRAINT fk_special_assignments_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_special_assignments_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS on_courses (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            course_name VARCHAR(255) NOT NULL,
            course_nature VARCHAR(64) NOT NULL DEFAULT 'Professional',
            school VARCHAR(255) NULL,
            place VARCHAR(255) NULL,
            intake VARCHAR(191) NULL,
            start_date VARCHAR(10) NOT NULL,
            end_date VARCHAR(10) NOT NULL,
            duration_days INT NULL,
            sponsor VARCHAR(255) NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            notes TEXT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            completed_at DATETIME NULL,
            KEY idx_on_courses_status_dates (status, start_date, end_date),
            KEY idx_on_courses_employee_name (employee_id, course_name),
            CONSTRAINT chk_on_courses_status CHECK (status IN ('pending','ongoing','halted','completed')),
            CONSTRAINT fk_on_courses_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_on_courses_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS discipline_cases (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            case_type VARCHAR(32) NOT NULL,
            case_ref VARCHAR(191) NULL,
            offence TEXT NOT NULL,
            start_date VARCHAR(10) NOT NULL,
            end_date VARCHAR(10) NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'open',
            outcome TEXT NULL,
            notes TEXT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            closed_at DATETIME NULL,
            KEY idx_discipline_employee (employee_id),
            CONSTRAINT chk_discipline_case_type CHECK (case_type IN ('suspension','disciplinary')),
            CONSTRAINT chk_discipline_status CHECK (status IN ('open','closed','reinstated')),
            CONSTRAINT fk_discipline_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_discipline_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS undeployments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            reason TEXT NOT NULL,
            start_date VARCHAR(10) NOT NULL,
            end_date VARCHAR(10) NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'active',
            notes TEXT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            redeployed_at DATETIME NULL,
            KEY idx_undeployments_employee (employee_id),
            CONSTRAINT chk_undeployments_status CHECK (status IN ('active','redeployed')),
            CONSTRAINT fk_undeployments_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_undeployments_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courses (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            nature VARCHAR(64) NOT NULL DEFAULT 'Professional',
            duration_days INT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_courses_name (name),
            CONSTRAINT fk_courses_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_schools (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            place VARCHAR(255) NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_training_schools_name (name),
            CONSTRAINT fk_training_schools_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            link VARCHAR(512) NULL,
            kind VARCHAR(64) NOT NULL DEFAULT 'info',
            audience VARCHAR(32) NOT NULL,
            target_user_id INT UNSIGNED NULL,
            target_role VARCHAR(64) NULL,
            target_region_id INT UNSIGNED NULL,
            target_directorate_id INT UNSIGNED NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            KEY idx_notifications_created (created_at),
            CONSTRAINT fk_notifications_target_user FOREIGN KEY (target_user_id) REFERENCES users(id),
            CONSTRAINT fk_notifications_target_region FOREIGN KEY (target_region_id) REFERENCES regions(id),
            CONSTRAINT fk_notifications_target_directorate FOREIGN KEY (target_directorate_id) REFERENCES directorates(id),
            CONSTRAINT fk_notifications_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_reads (
            notification_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            read_at DATETIME NOT NULL,
            PRIMARY KEY (notification_id, user_id),
            CONSTRAINT fk_notification_reads_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_deletions (
            notification_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            deleted_at DATETIME NOT NULL,
            PRIMARY KEY (notification_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS communications (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            subject VARCHAR(255) NOT NULL,
            body TEXT NOT NULL,
            sender_id INT UNSIGNED NULL,
            recipient_type VARCHAR(32) NOT NULL DEFAULT 'all',
            recipient_id INT UNSIGNED NULL,
            recipient_label VARCHAR(255) NULL,
            channel VARCHAR(32) NOT NULL DEFAULT 'email',
            sent_at DATETIME NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            total_recipients INT NOT NULL DEFAULT 0,
            delivered INT NOT NULL DEFAULT 0,
            failed INT NOT NULL DEFAULT 0,
            error_log TEXT NULL,
            KEY idx_communications_sent (sent_at),
            CONSTRAINT fk_communications_sender FOREIGN KEY (sender_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comm_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            sender_id INT UNSIGNED NULL,
            title VARCHAR(255) NOT NULL,
            body TEXT NOT NULL,
            target_type VARCHAR(32) NOT NULL DEFAULT 'all',
            target_id INT UNSIGNED NULL,
            target_role VARCHAR(64) NULL,
            target_label VARCHAR(255) NULL,
            priority VARCHAR(16) NOT NULL DEFAULT 'normal',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_comm_messages_created (created_at),
            CONSTRAINT chk_comm_messages_priority CHECK (priority IN ('normal','high','urgent')),
            CONSTRAINT fk_comm_messages_sender FOREIGN KEY (sender_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comm_attachments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            message_id INT UNSIGNED NOT NULL,
            file_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(191) NULL,
            size_bytes INT NOT NULL DEFAULT 0,
            kind VARCHAR(32) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_comm_attachments_message (message_id),
            CONSTRAINT fk_comm_attachments_message FOREIGN KEY (message_id) REFERENCES comm_messages(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comm_reads (
            message_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            read_at DATETIME NOT NULL,
            PRIMARY KEY (message_id, user_id),
            CONSTRAINT fk_comm_reads_message FOREIGN KEY (message_id) REFERENCES comm_messages(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            user_name VARCHAR(255) NULL,
            action VARCHAR(255) NOT NULL,
            entity_type VARCHAR(64) NULL,
            entity_id INT UNSIGNED NULL,
            entity_label VARCHAR(255) NULL,
            details TEXT NULL,
            ip_address VARCHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_activity_log_created (created_at),
            KEY idx_activity_log_user (user_id),
            CONSTRAINT fk_activity_log_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
            `key` VARCHAR(191) NOT NULL PRIMARY KEY,
            `value` TEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistant_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            `role` VARCHAR(16) NOT NULL,
            content TEXT NOT NULL,
            model VARCHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_assistant_user (user_id, id),
            CONSTRAINT chk_assistant_role CHECK (`role` IN ('user','assistant')),
            CONSTRAINT fk_assistant_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(191) NOT NULL,
            ip_address VARCHAR(64) NULL,
            success TINYINT NOT NULL DEFAULT 0,
            attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_login_attempts_user (username, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS schema_migrations (
            version INT NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- regions: 3 row(s)
INSERT IGNORE INTO `regions` (`id`, `name`, `code`, `location`) VALUES (1, 'Kampala Metropolitan', 'KMP', 'Kampala');
INSERT IGNORE INTO `regions` (`id`, `name`, `code`, `location`) VALUES (2, 'Rwizi', 'RWZ', 'Mbarara');
INSERT IGNORE INTO `regions` (`id`, `name`, `code`, `location`) VALUES (3, 'Northern Kyoga', 'NKY', 'Lira');

-- divisions: 12 row(s)
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (1, 1, 'Kampala Central Division', 'KLA-CD');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (2, 1, 'Kampala East Division', 'KLA-ED');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (3, 2, 'Mbarara Division', 'RWZ-MB');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (4, 2, 'Ibanda Division', 'RWZ-IB');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (5, 3, 'Lira Division', 'NKY-LR');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (6, 3, 'Oyam Division', 'NKY-OY');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (7, 1, 'Kampala Metropolitan Central Division', 'KLACD');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (8, 1, 'Kampala Metropolitan East Division', 'KLAED');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (9, 2, 'Rwizi Central Division', 'RWZCD');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (10, 2, 'Rwizi East Division', 'RWZED');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (11, 3, 'Northern Kyoga Central Division', 'NKYCD');
INSERT IGNORE INTO `divisions` (`id`, `region_id`, `name`, `code`) VALUES (12, 3, 'Northern Kyoga East Division', 'NKYED');

-- stations: 24 row(s)
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (1, 1, 'Central Police Station', 'KLA-CPS');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (2, 1, 'Kampala South Station', 'KLA-KSS');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (3, 2, 'Nakawa Station', 'KLA-NKW');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (4, 2, 'Kireka Station', 'KLA-KRK');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (5, 3, 'Mbarara Central Station', 'RWZ-MCS');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (6, 3, 'Ruti Station', 'RWZ-RTI');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (7, 4, 'Ibanda Station', 'RWZ-IBS');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (8, 4, 'Bushenyi Station', 'RWZ-BSH');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (9, 5, 'Lira Central Station', 'NKY-LCS');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (10, 5, 'Ojwina Station', 'NKY-OJW');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (11, 6, 'Oyam Station', 'NKY-OYS');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (12, 6, 'Apac Station', 'NKY-APC');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (13, 7, 'Kampala Metropolitan Central Division Station 1', 'KLACDS1');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (14, 7, 'Kampala Metropolitan Central Division Station 2', 'KLACDS2');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (15, 8, 'Kampala Metropolitan East Division Station 1', 'KLAEDS1');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (16, 8, 'Kampala Metropolitan East Division Station 2', 'KLAEDS2');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (17, 9, 'Rwizi Central Division Station 1', 'RWZCDS1');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (18, 9, 'Rwizi Central Division Station 2', 'RWZCDS2');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (19, 10, 'Rwizi East Division Station 1', 'RWZEDS1');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (20, 10, 'Rwizi East Division Station 2', 'RWZEDS2');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (21, 11, 'Northern Kyoga Central Division Station 1', 'NKYCDS1');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (22, 11, 'Northern Kyoga Central Division Station 2', 'NKYCDS2');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (23, 12, 'Northern Kyoga East Division Station 1', 'NKYEDS1');
INSERT IGNORE INTO `stations` (`id`, `division_id`, `name`, `code`) VALUES (24, 12, 'Northern Kyoga East Division Station 2', 'NKYEDS2');

-- posts: 48 row(s)
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (1, 1, 'Central Police Station Post 1', 'KLA-CPS-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (2, 1, 'Central Police Station Post 2', 'KLA-CPS-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (3, 2, 'Kampala South Station Post 1', 'KLA-KSS-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (4, 2, 'Kampala South Station Post 2', 'KLA-KSS-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (5, 3, 'Nakawa Station Post 1', 'KLA-NKW-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (6, 3, 'Nakawa Station Post 2', 'KLA-NKW-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (7, 4, 'Kireka Station Post 1', 'KLA-KRK-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (8, 4, 'Kireka Station Post 2', 'KLA-KRK-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (9, 5, 'Mbarara Central Station Post 1', 'RWZ-MCS-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (10, 5, 'Mbarara Central Station Post 2', 'RWZ-MCS-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (11, 6, 'Ruti Station Post 1', 'RWZ-RTI-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (12, 6, 'Ruti Station Post 2', 'RWZ-RTI-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (13, 7, 'Ibanda Station Post 1', 'RWZ-IBS-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (14, 7, 'Ibanda Station Post 2', 'RWZ-IBS-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (15, 8, 'Bushenyi Station Post 1', 'RWZ-BSH-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (16, 8, 'Bushenyi Station Post 2', 'RWZ-BSH-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (17, 9, 'Lira Central Station Post 1', 'NKY-LCS-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (18, 9, 'Lira Central Station Post 2', 'NKY-LCS-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (19, 10, 'Ojwina Station Post 1', 'NKY-OJW-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (20, 10, 'Ojwina Station Post 2', 'NKY-OJW-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (21, 11, 'Oyam Station Post 1', 'NKY-OYS-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (22, 11, 'Oyam Station Post 2', 'NKY-OYS-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (23, 12, 'Apac Station Post 1', 'NKY-APC-P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (24, 12, 'Apac Station Post 2', 'NKY-APC-P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (25, 13, 'Kampala Metropolitan Central Division Station 1 Post 1', 'KLACDS1P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (26, 13, 'Kampala Metropolitan Central Division Station 1 Post 2', 'KLACDS1P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (27, 14, 'Kampala Metropolitan Central Division Station 2 Post 1', 'KLACDS2P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (28, 14, 'Kampala Metropolitan Central Division Station 2 Post 2', 'KLACDS2P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (29, 15, 'Kampala Metropolitan East Division Station 1 Post 1', 'KLAEDS1P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (30, 15, 'Kampala Metropolitan East Division Station 1 Post 2', 'KLAEDS1P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (31, 16, 'Kampala Metropolitan East Division Station 2 Post 1', 'KLAEDS2P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (32, 16, 'Kampala Metropolitan East Division Station 2 Post 2', 'KLAEDS2P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (33, 17, 'Rwizi Central Division Station 1 Post 1', 'RWZCDS1P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (34, 17, 'Rwizi Central Division Station 1 Post 2', 'RWZCDS1P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (35, 18, 'Rwizi Central Division Station 2 Post 1', 'RWZCDS2P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (36, 18, 'Rwizi Central Division Station 2 Post 2', 'RWZCDS2P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (37, 19, 'Rwizi East Division Station 1 Post 1', 'RWZEDS1P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (38, 19, 'Rwizi East Division Station 1 Post 2', 'RWZEDS1P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (39, 20, 'Rwizi East Division Station 2 Post 1', 'RWZEDS2P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (40, 20, 'Rwizi East Division Station 2 Post 2', 'RWZEDS2P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (41, 21, 'Northern Kyoga Central Division Station 1 Post 1', 'NKYCDS1P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (42, 21, 'Northern Kyoga Central Division Station 1 Post 2', 'NKYCDS1P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (43, 22, 'Northern Kyoga Central Division Station 2 Post 1', 'NKYCDS2P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (44, 22, 'Northern Kyoga Central Division Station 2 Post 2', 'NKYCDS2P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (45, 23, 'Northern Kyoga East Division Station 1 Post 1', 'NKYEDS1P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (46, 23, 'Northern Kyoga East Division Station 1 Post 2', 'NKYEDS1P2');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (47, 24, 'Northern Kyoga East Division Station 2 Post 1', 'NKYEDS2P1');
INSERT IGNORE INTO `posts` (`id`, `station_id`, `name`, `code`) VALUES (48, 24, 'Northern Kyoga East Division Station 2 Post 2', 'NKYEDS2P2');

-- directorates: 17 row(s)
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (1, 'Operations', 'OPS', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (2, 'Criminal Investigations', 'CID', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (3, 'Special Branch', 'SB', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (4, 'Traffic', 'TRF', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (5, 'Fire Brigade', 'FIRE', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (6, 'Marine', 'MARINE', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (7, 'Human Resource Administration', 'ADMIN', '', 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (9, 'Human Resource', 'HR', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (10, 'Training', 'TRN', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (11, 'Logistics', 'LOG', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (12, 'Media', 'MEDIA', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (13, 'Legal', 'LEGAL', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (14, 'ICT', 'ICT', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (15, 'Other', 'OTHER', NULL, 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (16, 'Counter-Terrorism', 'CT', 'Directorates of Counterism', 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (17, 'Human Resource Development', 'HRD', 'Training and courses management', 1);
INSERT IGNORE INTO `directorates` (`id`, `name`, `code`, `description`, `active`) VALUES (20, 'Human Resource Management', 'HRM', 'Human Resource Management', 1);

-- units: 10 row(s)
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (1, 1, 'General Duty', 'GD', NULL, 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (2, 1, 'Flying Squad', 'FS', NULL, 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (3, 1, 'Anti-Stock Theft', 'AST', NULL, 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (4, 16, 'VIPPU/VS', 'VIPPU', 'Directorates of Counterism', 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (5, 1, 'Border Security', 'BS', NULL, 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (6, 1, 'K9 Unit', 'K9', NULL, 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (7, 1, 'Rapid Response', 'RR', NULL, 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (8, 1, 'VIP Protection', 'VIP', NULL, 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (9, 1, 'Community Policing', 'CP', NULL, 1);
INSERT IGNORE INTO `units` (`id`, `directorate_id`, `name`, `code`, `description`, `active`) VALUES (10, 14, 'SIGNAL', 'SIG', 'Communication and signal transmission', 1);

-- users: 15 row(s)
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (1, 'admin', '$2y$10$p5kJoc8truNsqmh5XjVWPuACTAfZ3/EQ.2sIh7Kul0V1huyYUhP9q', 'POLICE HEADQUARTER', 'superadmin', NULL, NULL, NULL, NULL, 'manpoweraudit@upf.go.ug', NULL, NULL, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (2, 'rcmd_kla', '$2y$10$rLrJXpn7tOIvV3/XafjuEOmD/linCjCetBcO5ZHHlf9FDJtF5WkSC', 'KAMPALA METROPOLITANT POLICE', 'regional_commander', 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (3, 'rcmd_rwz', '$2y$10$0hQamWBgGD2xVtCN2hvOKuXOrQxB2nFw5ClvKYeUOK6fjDIr1xTVO', 'Rwizi RC', 'regional_commander', 2, NULL, NULL, NULL, NULL, NULL, NULL, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (4, 'rcmd_nky', '$2y$10$kDaTielnJsyGYIxISQaq.OVd2oz3QypIPUS1sVGxLLhRCLIUFp.Iu', 'N.Kyoga RC', 'regional_commander', 3, NULL, NULL, NULL, NULL, NULL, NULL, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (5, 'dcmd_kcd', '$2y$10$CSfk/mIiNG1IIBlyWTYIyOowUf3VcUFgAMxdxrcYoGPMQe3vjhyra', 'Kampala Central DC', 'division_commander', 1, 1, NULL, NULL, NULL, NULL, NULL, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (6, 'scmd_cps', '$2y$10$fd5gbDz7qwK7gWfdc5Cj5.GP9s/8UkeC34J6N1jP7NCWl7ZWNfzSW', 'KLA CPS Station Cmd', 'station_commander', 1, 1, 1, NULL, NULL, NULL, NULL, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (7, 'pcmd_cps1', '$2y$10$D..bvr75OHSE.ItoIbHEDuKV1YtRfjRyBEBECeQcuCdGRFf31j.hy', 'KLA-CPS Post 1 Commander', 'post_commander', 1, 1, 1, 1, NULL, NULL, NULL, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (8, 'offr_cps1', '$2y$10$1bHRRj5lfD8bzuJD7ohUneC5jaxifFGXMCEAHp881dVWzNNhtmpMy', 'KLA-CPS Field Officer', 'officer', 1, 1, 1, 1, NULL, NULL, NULL, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (10, 'dir_ops', '$2y$10$imNf4tYiTHp578E5.VqkuuCy6KacsGv.uKUVTjcI9jTEonRmWbLLS', 'Directorate of Operation', 'directorate_commander', NULL, NULL, NULL, NULL, NULL, NULL, 1, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (11, 'unit_gd', '$2y$10$leIss4S8u4y6GbWIRa5BRO9V6EX8tFMhZExVQgcT8kKYz7IJZEEY.', 'General Duty Unit Commander', 'unit_commander', NULL, NULL, NULL, NULL, NULL, NULL, 1, 1);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (17, 'HRD', '$2y$10$GvnoqonGFrkHIUhw3oNj4O2h0fCn7F0qc/MpOganeRyemf9oeu5Hq', 'Human Resource Development', 'directorate_commander', NULL, NULL, NULL, NULL, NULL, NULL, 17, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (22, 'signal', '$2y$10$6C/XAC5Rg3nPpfq.ZXdKOueLOZ.8/w0sZEDXNqe3IPq7OBXKv7VEO', 'Signaler', 'signal_incharge', NULL, NULL, NULL, NULL, NULL, NULL, 1, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (23, 'HRA', '$2y$10$IS5pPCPAuxweOYSdt/dwT.4HRm07xKDyklajU528Gj1TJ2rYCxcKe', 'Human Resource Administration', 'directorate_commander', NULL, NULL, NULL, NULL, NULL, NULL, 7, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (25, 'HRM', '$2y$10$6v7gc2.nwN09UgmGFc61.uOrtVSw.sCnWAv6yKhnUM8sR/DQHgDnW', 'Human Resource Management', 'directorate_commander', NULL, NULL, NULL, NULL, NULL, NULL, 20, NULL);
INSERT IGNORE INTO `users` (`id`, `username`, `password_hash`, `full_name`, `role`, `region_id`, `division_id`, `station_id`, `post_id`, `email`, `phone`, `directorate_id`, `unit_id`) VALUES (26, 'signal_hrm', '$2y$10$gD1zM0IDPSqB/8uDDRsUJ.PxHrHj1Ws6C2eBeZlq9IckFO6dOqO5W', 'HRM Signaler', 'signal_incharge', NULL, NULL, NULL, NULL, NULL, NULL, 20, NULL);

-- employees: 37 row(s)
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (1, 'UPF10001', 'Joyce Akello', 'F', 'Inspector', 1, 1, 1, 1, '+256707371631', 1, NULL, 'Operations', 'General Duty', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (2, 'UPF10002', 'Peter Nakato', 'M', 'Corporal', 1, 1, 1, 1, '+256709490811', 1, NULL, 'Operations', 'General Duty', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (3, 'UPF10003', 'Samuel Nakimera', 'M', 'SP', 1, 1, 1, 1, '+256701156040', 1, NULL, 'Operations', 'General Duty', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (4, 'UPF10004', 'Robert Bwambale', 'F', 'CPL', 1, 1, 1, 1, '+256706500752', 1, '', 'Operations', 'General Duty', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (5, 'UPF10005', 'Peter Okello', 'M', 'ASP', 1, 1, 1, 1, '+256708753851', 1, NULL, 'Operations', 'General Duty', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (6, 'UPF10006', 'Joan Nakimera', 'M', 'Corporal', 1, 1, 1, 1, '+256708351731', 1, NULL, 'Operations', 'General Duty', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (7, 'UPF10007', 'David Kato', 'F', 'DIGP', 1, 1, 1, 1, '+256702687751', 1, '', 'Operations', 'General Duty', 'photo_6a4e45751b5d6.png', 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (8, 'UPF10008', 'Joan Wasswa', 'M', 'Corporal', 1, 1, 1, 1, '+256702980603', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (9, 'UPF10009', 'Joan Bwambale', 'M', 'CPL', 1, 1, 1, 1, '+256708828665', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (10, 'UPF10010', 'Peter Nakato', 'F', 'ASP', 1, 1, 1, 1, '+256704157275', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (12, 'UPF10012', 'Paul Kintu', 'M', 'SP', 1, 1, 1, 1, '+256705045164', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (13, 'UPF10013', 'Paul Namukasa', 'F', 'AIGP', 2, 3, 5, 9, '+256702687751', 1, '', '', '', 'photo_6abfdf7f744a0.png', 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (14, 'UPF10014', 'Ruth Akello', 'M', 'PPC', 2, 3, 5, 9, '+256704748283', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (15, 'UPF10015', 'Esther Nakimera', 'M', 'SP', 2, 3, 5, 9, '+256706440061', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (16, 'UPF10016', 'Samuel Wasswa', 'F', 'PC', 2, 3, 5, 9, '+256704285707', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (17, 'UPF10017', 'Sarah Nakato', 'M', 'ASP', 2, 3, 5, 9, '+256706180411', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (18, 'UPF10018', 'David Okello', 'M', 'HCM', 2, 3, 5, 9, '+256704833571', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (19, 'UPF10019', 'James Kintu', 'F', 'CPL', 2, 3, 5, 9, '+256707920561', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (20, 'UPF10020', 'Paul Kato', 'M', 'Corporal', 2, 3, 5, 9, '+256704464750', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (21, 'UPF10021', 'Robert Opio', 'M', 'S/SGT', 2, 3, 5, 9, '+256704584731', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (22, 'UPF10022', 'Samuel Bwambale', 'F', 'SP', 2, 3, 5, 9, '+256706098306', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (23, 'UPF10023', 'Agnes Kintu', 'M', 'SCP', 2, 3, 5, 9, '+256781068086', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (24, 'UPF10024', 'Esther Nakimera', 'M', 'S/SGT', 2, 3, 5, 9, '+256705837795', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (25, 'UPF10025', 'Agnes Mugisha', 'F', 'SSP', 3, 5, 9, 17, '+256706134913', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (26, 'UPF10026', 'Esther Mugisha', 'M', 'HC', 3, 5, 9, 17, '+256707659787', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (27, 'UPF10027', 'Ruth Akello', 'M', 'ASP', 3, 5, 9, 17, '+256708539042', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (28, 'UPF10028', 'David Kintu', 'F', 'IP', 3, 5, 9, 17, '+256704007515', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (29, 'UPF10029', 'David Nakimera', 'M', 'AIP', 3, 5, 9, 17, '+256707195242', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (30, 'UPF10030', 'Grace Opio', 'M', 'IGP', NULL, NULL, NULL, NULL, '+256702687751', 1, 'opio@upf.go.ug', 'Human Resource Administration', '', 'photo_6a60d7750a7a4.jpg', 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (31, 'UPF10031', 'Ruth Akello', 'F', 'SPC', 3, 5, 9, 17, '+256705880428', 1, '', '', '', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (32, 'UPF10032', 'Joyce Kintu', 'M', 'ASP', 3, 5, 9, 17, '+256704677626', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (33, 'UPF10033', 'Robert Akello', 'M', 'Corporal', 3, 5, 9, 17, '+256707094068', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (34, 'UPF10034', 'Joan Namukasa', 'F', 'Constable', 3, 5, 9, 17, '+256706457040', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (35, 'UPF10035', 'Mary Wasswa', 'M', 'Sergeant', 3, 5, 9, 17, '+256708120868', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (36, 'UPF10036', 'Grace Kintu', 'M', 'ASP', 3, 5, 9, 17, '+256708555936', 1, NULL, NULL, NULL, NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (38, '69488', 'OJWANG SAMUEL', 'M', 'PC', 1, 1, 1, 1, '+256781068086', 1, 'ojwang.69488@upf.go.ug', 'Operations', 'General Duty', NULL, 30);
INSERT IGNORE INTO `employees` (`id`, `service_no`, `full_name`, `gender`, `rank`, `region_id`, `division_id`, `station_id`, `post_id`, `phone`, `active`, `email`, `directorate`, `unit`, `photo_path`, `annual_leave_days`) VALUES (44, 'A/0001', 'Andama', 'M', 'AIP', NULL, NULL, NULL, NULL, '+256978662348', 1, '', 'Human Resource Management', '', NULL, 30);

-- daily_status: 499 row(s)
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (1, 1, '2026-05-29', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (2, 2, '2026-05-29', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (3, 3, '2026-05-29', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (4, 4, '2026-05-29', 'leave', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (5, 5, '2026-05-29', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (6, 6, '2026-05-29', 'awol', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (7, 7, '2026-05-29', 'leave', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (8, 8, '2026-05-29', 'sick', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (13, 13, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (14, 14, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (15, 15, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (16, 16, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (17, 17, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (18, 18, '2026-05-29', 'awol', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (19, 19, '2026-05-29', 'leave', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (20, 20, '2026-05-29', 'sick', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (25, 25, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (26, 26, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (27, 27, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (28, 28, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (29, 29, '2026-05-29', 'present', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (30, 30, '2026-05-29', 'awol', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (31, 31, '2026-05-29', 'leave', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (32, 32, '2026-05-29', 'sick', NULL, 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (38, 10, '2026-05-29', 'suspended', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (42, 7, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (43, 9, '2026-07-08', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (44, 6, '2026-07-08', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (45, 8, '2026-07-08', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (46, 1, '2026-07-08', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (47, 12, '2026-07-08', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (48, 2, '2026-07-08', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (49, 10, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (50, 5, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (51, 4, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (52, 3, '2026-07-08', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (66, 25, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (67, 28, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (68, 29, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (69, 26, '2026-07-08', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (70, 36, '2026-07-08', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (71, 30, '2026-07-08', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (72, 34, '2026-07-08', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (73, 32, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (74, 35, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (75, 33, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (76, 27, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (77, 31, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (78, 23, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (79, 18, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (80, 15, '2026-07-08', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (81, 24, '2026-07-08', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (82, 19, '2026-07-08', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (83, 20, '2026-07-08', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (84, 13, '2026-07-08', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (85, 21, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (86, 14, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (87, 22, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (88, 16, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (89, 17, '2026-07-08', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (90, 7, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (91, 9, '2026-07-13', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (92, 6, '2026-07-13', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (93, 8, '2026-07-13', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (94, 1, '2026-07-13', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (95, 12, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (96, 2, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (97, 10, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (98, 5, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (99, 4, '2026-07-13', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (100, 3, '2026-07-13', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (102, 25, '2026-07-13', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (103, 28, '2026-07-13', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (104, 29, '2026-07-13', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (105, 26, '2026-07-13', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (106, 36, '2026-07-13', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (107, 30, '2026-07-13', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (108, 34, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (109, 32, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (110, 35, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (111, 33, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (112, 27, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (113, 31, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (114, 23, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (115, 18, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (116, 15, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (117, 24, '2026-07-13', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (118, 19, '2026-07-13', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (119, 20, '2026-07-13', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (120, 13, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (121, 21, '2026-07-13', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (122, 14, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (123, 22, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (124, 16, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (125, 17, '2026-07-13', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (126, 7, '2026-08-06', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (127, 9, '2026-08-06', 'deserted', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (128, 6, '2026-08-06', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (129, 8, '2026-08-06', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (130, 1, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (131, 12, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (132, 2, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (133, 10, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (134, 5, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (135, 4, '2026-08-06', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (136, 3, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (138, 25, '2026-08-06', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (139, 28, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (140, 29, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (141, 26, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (142, 36, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (143, 30, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (144, 34, '2026-08-06', 'deserted', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (145, 32, '2026-08-06', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (146, 35, '2026-08-06', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (147, 33, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (148, 27, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (149, 31, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (150, 23, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (151, 18, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (152, 15, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (153, 24, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (154, 19, '2026-08-06', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (155, 20, '2026-08-06', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (156, 13, '2026-08-06', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (157, 21, '2026-08-06', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (158, 14, '2026-08-06', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (159, 22, '2026-08-06', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (160, 16, '2026-08-06', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (161, 17, '2026-08-06', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (162, 7, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (163, 9, '2026-08-21', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (164, 6, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (165, 8, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (166, 1, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (167, 12, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (168, 2, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (169, 10, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (170, 5, '2026-08-21', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (171, 4, '2026-08-21', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (172, 3, '2026-08-21', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (198, 25, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (199, 28, '2026-08-21', 'deserted', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (200, 29, '2026-08-21', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (201, 26, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (202, 36, '2026-08-21', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (203, 30, '2026-08-21', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (204, 34, '2026-08-21', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (205, 32, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (206, 35, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (207, 33, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (208, 27, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (209, 31, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (210, 23, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (211, 18, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (212, 15, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (213, 24, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (214, 19, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (215, 20, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (216, 13, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (217, 21, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (218, 14, '2026-08-21', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (219, 22, '2026-08-21', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (220, 16, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (221, 17, '2026-08-21', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (223, 23, '2026-08-28', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (224, 33, '2026-08-28', 'on_course', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (225, 18, '2026-08-28', 'suspended', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (226, 18, '2026-08-30', 'suspended', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (227, 23, '2026-08-30', 'leave', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (228, 33, '2026-08-30', 'on_course', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (229, 7, '2026-08-30', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (230, 9, '2026-08-30', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (231, 6, '2026-08-30', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (232, 8, '2026-08-30', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (233, 1, '2026-08-30', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (234, 12, '2026-08-30', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (235, 2, '2026-08-30', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (236, 10, '2026-08-30', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (237, 5, '2026-08-30', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (238, 4, '2026-08-30', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (242, 18, '2026-09-01', 'suspended', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (243, 23, '2026-09-01', 'leave', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (244, 33, '2026-09-01', 'on_course', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (245, 7, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (246, 9, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (247, 6, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (248, 8, '2026-09-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (249, 1, '2026-09-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (250, 12, '2026-09-01', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (251, 2, '2026-09-01', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (252, 10, '2026-09-01', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (253, 5, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (254, 4, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (255, 3, '2026-09-01', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (256, 25, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (257, 28, '2026-09-01', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (258, 29, '2026-09-01', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (259, 26, '2026-09-01', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (260, 36, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (261, 30, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (262, 34, '2026-09-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (263, 32, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (264, 35, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (266, 27, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (267, 31, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (270, 15, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (271, 24, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (272, 19, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (273, 20, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (274, 13, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (275, 21, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (276, 14, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (277, 22, '2026-09-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (278, 16, '2026-09-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (279, 17, '2026-09-01', 'deserted', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (282, 23, '2026-09-14', 'leave', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (283, 7, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (284, 9, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (285, 6, '2026-09-14', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (286, 8, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (287, 1, '2026-09-14', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (288, 12, '2026-09-14', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (289, 2, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (290, 10, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (291, 5, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (292, 4, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (293, 3, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (294, 25, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (295, 28, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (296, 29, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (297, 26, '2026-09-14', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (298, 36, '2026-09-14', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (299, 30, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (300, 34, '2026-09-14', 'undeployed', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (301, 32, '2026-09-14', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (302, 35, '2026-09-14', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (303, 33, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (304, 27, '2026-09-14', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (305, 31, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (307, 18, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (308, 15, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (309, 24, '2026-09-14', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (310, 19, '2026-09-14', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (311, 20, '2026-09-14', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (312, 13, '2026-09-14', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (313, 21, '2026-09-14', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (314, 14, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (315, 22, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (316, 16, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (317, 17, '2026-09-14', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (318, 23, '2026-09-17', 'leave', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (319, 7, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (320, 9, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (321, 6, '2026-09-17', 'special_assignment', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (322, 8, '2026-09-17', 'deserted', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (323, 1, '2026-09-17', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (324, 12, '2026-09-17', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (325, 2, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (326, 10, '2026-09-17', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (327, 5, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (328, 4, '2026-09-17', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (329, 3, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (330, 25, '2026-09-17', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (331, 28, '2026-09-17', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (332, 29, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (333, 26, '2026-09-17', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (334, 36, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (335, 30, '2026-09-17', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (336, 34, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (337, 32, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (338, 35, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (339, 33, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (340, 27, '2026-09-17', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (341, 31, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (343, 18, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (344, 15, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (345, 24, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (346, 19, '2026-09-17', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (347, 20, '2026-09-17', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (348, 13, '2026-09-17', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (349, 21, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (350, 14, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (351, 22, '2026-09-17', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (352, 16, '2026-09-17', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (353, 17, '2026-09-17', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (354, 23, '2026-09-22', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (355, 7, '2026-09-22', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (356, 9, '2026-09-22', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (357, 6, '2026-09-22', 'leave', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (358, 8, '2026-09-22', 'on_duty', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (359, 1, '2026-09-22', 'sick', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (360, 38, '2026-09-22', 'on_duty', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (361, 12, '2026-09-22', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (362, 2, '2026-09-22', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (363, 10, '2026-09-22', 'present', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (364, 5, '2026-09-22', 'awol', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (365, 4, '2026-09-22', 'awol', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (366, 3, '2026-09-22', 'awol', '', 5, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (368, 23, '2026-09-24', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (369, 23, '2026-10-12', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (370, 23, '2026-10-13', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (371, 38, '2026-10-13', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (372, 38, '2026-10-15', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (373, 38, '2026-10-16', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (374, 23, '2026-10-14', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (375, 38, '2026-10-14', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (376, 38, '2026-10-21', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (377, 38, '2026-10-22', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (378, 38, '2026-10-23', 'leave', '', 1, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (381, 7, '2026-10-23', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (382, 3, '2026-10-23', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (383, 12, '2026-10-23', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (384, 5, '2026-10-23', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (390, 7, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (391, 3, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (392, 12, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (393, 5, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (394, 10, '2026-10-28', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (395, 1, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (396, 2, '2026-10-28', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (397, 4, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (398, 6, '2026-10-28', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (399, 8, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (400, 9, '2026-10-28', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (401, 38, '2026-10-28', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (402, 30, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (403, 25, '2026-10-28', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (404, 27, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (405, 32, '2026-10-28', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (406, 36, '2026-10-28', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (407, 28, '2026-10-28', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (408, 29, '2026-10-28', 'special_assignment', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (409, 26, '2026-10-28', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (410, 35, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (411, 33, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (412, 34, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (413, 31, '2026-10-28', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (414, 23, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (415, 15, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (416, 22, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (417, 17, '2026-10-28', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (418, 18, '2026-10-28', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (419, 24, '2026-10-28', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (420, 19, '2026-10-28', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (421, 38, '2026-10-29', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (423, 38, '2026-10-30', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (425, 7, '2026-10-30', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (426, 30, '2026-10-30', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (427, 30, '2026-10-31', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (428, 7, '2026-10-31', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (429, 13, '2026-10-31', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (431, 30, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (433, 3, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (434, 12, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (435, 5, '2026-11-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (436, 10, '2026-11-01', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (437, 1, '2026-11-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (438, 2, '2026-11-01', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (439, 4, '2026-11-01', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (440, 6, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (441, 8, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (442, 9, '2026-11-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (443, 38, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (444, 25, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (445, 27, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (446, 32, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (447, 36, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (448, 28, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (449, 29, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (450, 26, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (451, 35, '2026-11-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (452, 33, '2026-11-01', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (453, 34, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (454, 31, '2026-11-01', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (455, 13, '2026-11-01', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (456, 23, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (457, 15, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (458, 22, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (459, 17, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (460, 18, '2026-11-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (461, 24, '2026-11-01', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (462, 19, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (463, 20, '2026-11-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (464, 16, '2026-11-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (465, 21, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (466, 14, '2026-11-01', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (467, 23, '2026-09-30', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (470, 7, '2026-11-01', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (505, 30, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (507, 7, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (508, 3, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (509, 12, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (510, 5, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (511, 10, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (512, 1, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (513, 2, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (514, 4, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (515, 6, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (516, 8, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (517, 9, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (518, 38, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (519, 25, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (520, 27, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (521, 32, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (522, 36, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (523, 28, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (524, 29, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (525, 26, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (526, 35, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (527, 33, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (528, 34, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (529, 31, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (530, 13, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (531, 23, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (532, 15, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (533, 22, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (534, 17, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (535, 18, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (536, 21, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (537, 24, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (538, 19, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (539, 20, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (540, 16, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (541, 14, '2026-11-02', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (552, 30, '2026-11-14', 'leave', NULL, NULL, 1);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (553, 30, '2026-11-15', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (555, 7, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (556, 3, '2026-11-15', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (557, 12, '2026-11-15', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (558, 5, '2026-11-15', 'wounded', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (559, 10, '2026-11-15', 'retired', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (560, 1, '2026-11-15', 'retired', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (561, 2, '2026-11-15', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (562, 4, '2026-11-15', 'disciplinary', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (563, 6, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (564, 8, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (565, 9, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (566, 38, '2026-11-15', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (567, 25, '2026-11-15', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (568, 27, '2026-11-15', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (569, 32, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (570, 36, '2026-11-15', 'missing', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (571, 28, '2026-11-15', 'death', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (572, 29, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (573, 26, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (574, 35, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (575, 33, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (576, 34, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (577, 31, '2026-11-15', 'suspended', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (578, 13, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (579, 23, '2026-11-15', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (580, 15, '2026-11-15', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (581, 22, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (582, 17, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (583, 18, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (584, 21, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (585, 24, '2026-11-15', 'missing', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (586, 19, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (587, 20, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (588, 16, '2026-11-15', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (589, 14, '2026-11-15', 'wounded', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (590, 30, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (592, 7, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (593, 3, '2026-11-16', 'special_assignment', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (594, 12, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (595, 5, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (596, 10, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (597, 1, '2026-11-16', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (598, 2, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (599, 4, '2026-11-16', 'retired', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (600, 6, '2026-11-16', 'wounded', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (601, 8, '2026-11-16', 'sick', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (602, 9, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (603, 38, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (604, 25, '2026-11-16', 'missing', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (605, 27, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (606, 32, '2026-11-16', 'death', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (607, 36, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (608, 28, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (609, 29, '2026-11-16', 'on_course', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (610, 26, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (611, 35, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (612, 33, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (613, 34, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (614, 31, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (615, 13, '2026-11-16', 'leave', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (616, 23, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (617, 15, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (618, 22, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (619, 17, '2026-11-16', 'on_duty', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (620, 18, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (621, 21, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (622, 24, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (623, 19, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (624, 20, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (625, 16, '2026-11-16', 'awol', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (626, 14, '2026-11-16', 'present', '', 1, 0);
INSERT IGNORE INTO `daily_status` (`id`, `employee_id`, `date`, `status`, `notes`, `recorded_by`, `auto_status`) VALUES (627, 44, '2026-11-16', 'leave', NULL, NULL, 1);

-- reports: 11 row(s)
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (1, NULL, NULL, 1, 1, 'division', '2026-05-29', 5, '2026-05-29 09:00:32', '[{"unit_id":1,"unit_name":"Central Police Station","unit_level":"station","total":12,"male":8,"female":4,"present":4,"awol":1,"on_leave":2,"sick":1,"suspended":1,"disciplinary":0,"on_duty":0,"on_course":0,"unrecorded":3}]', 'approved', 1, '2026-05-29 10:46:40', '', NULL, 0, NULL, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (2, NULL, NULL, NULL, NULL, 'force', '2026-07-07', 1, '2026-07-07 18:50:24', '[{"unit_id":1,"unit_name":"Kampala Metropolitan","unit_level":"region","total":12,"male":8,"female":4,"present":0,"awol":0,"on_leave":0,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"unrecorded":12},{"unit_id":3,"unit_name":"Northern Kyoga","unit_level":"region","total":12,"male":8,"female":4,"present":0,"awol":0,"on_leave":0,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"unrecorded":12},{"unit_id":2,"unit_name":"Rwizi","unit_level":"region","total":12,"male":8,"female":4,"present":0,"awol":0,"on_leave":0,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"unrecorded":12}]', 'approved', NULL, NULL, NULL, NULL, 0, NULL, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (3, NULL, NULL, NULL, NULL, 'force', '2026-07-08', 1, '2026-07-08 16:17:26', '[{"unit_id":1,"unit_name":"Kampala Metropolitan","unit_level":"region","total":12,"male":8,"female":4,"present":5,"awol":2,"on_leave":2,"sick":0,"suspended":0,"disciplinary":1,"on_duty":1,"on_course":1,"deserted":0,"unrecorded":0},{"unit_id":3,"unit_name":"Northern Kyoga","unit_level":"region","total":12,"male":8,"female":4,"present":8,"awol":1,"on_leave":0,"sick":1,"suspended":1,"disciplinary":0,"on_duty":1,"on_course":0,"deserted":0,"unrecorded":0},{"unit_id":2,"unit_name":"Rwizi","unit_level":"region","total":12,"male":8,"female":4,"present":7,"awol":0,"on_leave":0,"sick":0,"suspended":1,"disciplinary":0,"on_duty":3,"on_course":1,"deserted":0,"unrecorded":0}]', 'approved', NULL, NULL, NULL, NULL, 0, NULL, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (4, NULL, NULL, NULL, NULL, 'region', '2026-08-26', NULL, '2026-08-26 20:56:05', '[]', 'approved', 1, '2026-08-26 21:01:10', '', NULL, 0, NULL, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (5, NULL, NULL, NULL, 1, 'region', '2026-09-22', 2, '2026-09-22 10:21:38', '[{"unit_id":1,"unit_name":"Kampala Central Division","unit_level":"division","total":12,"male":8,"female":4,"present":5,"awol":3,"on_leave":1,"sick":1,"suspended":0,"disciplinary":0,"on_duty":2,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":0}]', 'approved', 1, '2026-09-22 13:30:53', NULL, 'hq', 0, NULL, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (6, NULL, NULL, NULL, NULL, 'force', '2026-09-22', 1, '2026-09-22 10:22:48', '[{"unit_id":1,"unit_name":"Kampala Metropolitan","unit_level":"region","total":12,"male":8,"female":4,"present":5,"awol":3,"on_leave":1,"sick":1,"suspended":0,"disciplinary":0,"on_duty":2,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":0},{"unit_id":3,"unit_name":"Northern Kyoga","unit_level":"region","total":12,"male":8,"female":4,"present":0,"awol":0,"on_leave":0,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":12},{"unit_id":2,"unit_name":"Rwizi","unit_level":"region","total":12,"male":8,"female":4,"present":0,"awol":0,"on_leave":1,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":11}]', 'approved', NULL, NULL, NULL, NULL, 0, NULL, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (7, 1, 1, 1, 1, 'post', '2026-09-22', 7, '2026-09-22 12:52:15', '[{"unit_id":1,"unit_name":"Central Police Station Post 1","unit_level":"post","total":13,"male":8,"female":5,"present":5,"awol":3,"on_leave":1,"sick":1,"suspended":0,"disciplinary":0,"on_duty":2,"on_course":1,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":0}]', 'approved', 1, '2026-09-22 12:52:19', 'Approved at HQ', 'hq', 1, NULL, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (10, NULL, NULL, NULL, NULL, 'hq', '2026-10-29', 1, '2026-10-29 23:00:33', '[{"unit_id":1,"unit_name":"Kampala Metropolitan","unit_level":"region","total":13,"male":9,"female":4,"present":0,"awol":0,"on_leave":2,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":11},{"unit_id":3,"unit_name":"Northern Kyoga","unit_level":"region","total":12,"male":8,"female":4,"present":0,"awol":0,"on_leave":0,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":12},{"unit_id":2,"unit_name":"Rwizi","unit_level":"region","total":12,"male":8,"female":4,"present":0,"awol":0,"on_leave":0,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":12}]', 'approved', NULL, NULL, NULL, 'hq', 1, NULL, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (11, NULL, NULL, NULL, NULL, 'directorate', '2026-10-31', 10, '2026-10-31 18:37:28', '[{"unit_id":1,"unit_name":"Kampala Metropolitan","unit_level":"region","total":8,"male":5,"female":3,"present":0,"awol":0,"on_leave":1,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":7}]', 'approved', 1, '2026-10-31 18:39:11', NULL, 'hq', 1, 1, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (12, NULL, NULL, NULL, NULL, 'directorate', '2026-10-31', 10, '2026-10-31 18:37:47', '[{"unit_id":1,"unit_name":"Kampala Metropolitan","unit_level":"region","total":8,"male":5,"female":3,"present":0,"awol":0,"on_leave":1,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":7}]', 'approved', 1, '2026-10-31 18:38:47', NULL, 'hq', 1, 1, NULL);
INSERT IGNORE INTO `reports` (`id`, `post_id`, `station_id`, `division_id`, `region_id`, `scope_level`, `date`, `generated_by`, `generated_at`, `summary_json`, `status`, `reviewed_by`, `reviewed_at`, `review_notes`, `current_level`, `revision`, `directorate_id`, `unit_id`) VALUES (14, NULL, NULL, NULL, NULL, 'hq', '2026-11-01', 1, '2026-11-01 19:32:46', '[{"unit_id":1,"unit_name":"Kampala Metropolitan","unit_level":"region","total":13,"male":9,"female":4,"present":6,"awol":3,"on_leave":0,"sick":0,"suspended":1,"disciplinary":2,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":1},{"unit_id":3,"unit_name":"Northern Kyoga","unit_level":"region","total":11,"male":7,"female":4,"present":8,"awol":1,"on_leave":1,"sick":0,"suspended":0,"disciplinary":1,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":0},{"unit_id":2,"unit_name":"Rwizi","unit_level":"region","total":12,"male":8,"female":4,"present":6,"awol":4,"on_leave":1,"sick":0,"suspended":0,"disciplinary":1,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":0},{"unit_id":null,"unit_name":"Unassigned","unit_level":"region","total":1,"male":1,"female":0,"present":1,"awol":0,"on_leave":0,"sick":0,"suspended":0,"disciplinary":0,"on_duty":0,"on_course":0,"deserted":0,"special_assignment":0,"undeployed":0,"unrecorded":0}]', 'approved', NULL, NULL, NULL, 'hq', 1, NULL, NULL);

-- report_actions: 12 row(s)
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (1, 7, 'submit', 'post', 'station', 7, 'Report generated', '2026-09-22 12:52:15');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (2, 7, 'forward', 'station', 'division', 6, 'Station reviewed', '2026-09-22 12:52:16');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (3, 7, 'forward', 'division', 'region', 5, 'Division reviewed', '2026-09-22 12:52:16');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (4, 7, 'forward', 'region', 'hq', 2, 'Region reviewed', '2026-09-22 12:52:17');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (5, 7, 'approve', 'hq', NULL, 1, 'Approved at HQ', '2026-09-22 12:52:19');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (10, 5, 'approve', 'hq', NULL, 1, NULL, '2026-09-22 13:30:53');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (11, 10, 'submit', 'hq', 'hq', 1, 'Report generated', '2026-10-29 23:00:33');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (12, 11, 'submit', 'directorate', 'hq', 10, 'Report generated', '2026-10-31 18:37:28');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (13, 12, 'submit', 'directorate', 'hq', 10, 'Report generated', '2026-10-31 18:37:47');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (14, 12, 'approve', 'hq', NULL, 1, NULL, '2026-10-31 18:38:47');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (15, 11, 'approve', 'hq', NULL, 1, NULL, '2026-10-31 18:39:11');
INSERT IGNORE INTO `report_actions` (`id`, `report_id`, `action`, `from_level`, `to_level`, `user_id`, `notes`, `created_at`) VALUES (18, 14, 'submit', 'hq', 'hq', 1, 'Report generated', '2026-11-01 19:32:46');

-- leave_requests: 16 row(s)
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (1, 5, 1, 1, 1, 1, 'Sick', '2026-05-29', '2026-05-29', 'no', 'approved', 5, '2026-05-29 09:01:01', 5, '2026-05-29 09:01:12', '', NULL, 1, NULL, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (2, 23, 9, 5, 3, 2, 'Annual', '2026-07-08', '2026-07-08', 'no', 'approved', 1, '2026-07-08 16:20:39', 1, '2026-07-08 16:20:48', '', NULL, 1, NULL, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (4, 23, 9, 5, 3, 2, 'Study', '2026-08-28', '2026-10-14', 'support wife who just gave birth', 'approved', 1, '2026-08-28 20:14:55', 1, '2026-08-28 20:16:00', '', NULL, 1, NULL, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (7, 38, 1, 1, 1, 1, 'Compassionate', '2026-10-13', '2026-10-30', 'Normal', 'approved', 1, '2026-10-13 10:55:08', 1, '2026-10-13 10:56:23', '', 'GULU', 1, 1, 1);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (9, 30, 17, 9, 5, 3, 'Annual', '2026-10-30', '2026-10-31', 'Normal', 'approved', 1, '2026-10-30 15:48:56', 1, '2026-10-30 15:49:13', '', 'GULU', 1, 7, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (10, 7, 1, 1, 1, 1, 'Other', '2026-10-30', '2026-10-30', 'Normal', 'approved', 1, '2026-10-30 16:17:58', 1, '2026-10-30 16:18:18', '', 'GULU', 1, 1, 1);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (12, 30, 17, 9, 5, 3, 'Sick', '2026-10-31', '2026-10-31', 'Normal', 'approved', 1, '2026-10-31 17:48:53', 1, '2026-10-31 17:49:03', '', 'GULU', 1, 7, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (13, 7, 1, 1, 1, 1, 'Sick', '2026-10-31', '2026-10-31', 'Normal', 'approved', 1, '2026-10-31 17:52:14', 1, '2026-10-31 17:52:58', '', 'GULU', 1, 1, 1);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (14, 13, 9, 5, 3, 2, 'Annual', '2026-10-31', '2026-10-31', 'Normal', 'approved', 1, '2026-10-31 18:43:06', 1, '2026-10-31 18:43:20', '', 'GULU', 1, NULL, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (15, 30, NULL, NULL, NULL, NULL, 'Annual', '2026-10-31', '2026-10-31', 'Normal', 'approved', 1, '2026-10-31 19:26:35', 1, '2026-10-31 19:26:48', '', 'GULU', 1, 7, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (16, 30, NULL, NULL, NULL, NULL, 'Annual', '2026-10-31', '2026-10-31', 'Normal', 'approved', 1, '2026-10-31 19:40:58', 1, '2026-10-31 19:41:06', '', 'GULU', 1, 7, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (17, 30, NULL, NULL, NULL, NULL, 'Annual', '2026-10-31', '2026-10-31', 'Normal', 'approved', 1, '2026-10-31 19:43:40', 1, '2026-10-31 19:43:48', '', 'GULU', 1, 7, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (19, 30, NULL, NULL, NULL, NULL, 'Annual', '2026-11-05', '2026-11-05', 'Normal', 'approved', 1, '2026-11-05 22:26:21', 1, '2026-11-05 22:29:27', '', 'Gulu', 1, 7, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (20, 30, NULL, NULL, NULL, NULL, 'Sick', '2026-11-13', '2026-11-16', 'Normal', 'approved', 1, '2026-11-13 13:00:49', 1, '2026-11-13 13:00:59', '', 'GULU', 1, 7, NULL);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (22, 38, 1, 1, 1, 1, 'Compassionate', '2026-11-16', '2026-11-30', 'Normal', 'approved', 1, '2026-11-16 16:36:01', 1, '2026-11-16 16:36:25', '', 'GULU', 0, 1, 1);
INSERT IGNORE INTO `leave_requests` (`id`, `employee_id`, `post_id`, `station_id`, `division_id`, `region_id`, `leave_type`, `start_date`, `end_date`, `reason`, `status`, `submitted_by`, `submitted_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `destination`, `expiry_notified`, `directorate_id`, `unit_id`) VALUES (23, 44, NULL, NULL, NULL, NULL, 'Annual', '2026-11-16', '2026-11-16', 'Normal', 'approved', 1, '2026-11-16 17:09:35', 1, '2026-11-16 17:10:02', '5 days leave', 'GULU', 1, 20, NULL);

-- leave_types: 6 row(s)
INSERT IGNORE INTO `leave_types` (`id`, `name`, `min_role`, `active`, `created_at`) VALUES (1, 'Annual', 'station_commander', 1, '2026-10-12 16:16:56');
INSERT IGNORE INTO `leave_types` (`id`, `name`, `min_role`, `active`, `created_at`) VALUES (2, 'Sick', 'station_commander', 1, '2026-10-12 16:16:56');
INSERT IGNORE INTO `leave_types` (`id`, `name`, `min_role`, `active`, `created_at`) VALUES (3, 'Compassionate', 'station_commander', 1, '2026-10-12 16:16:56');
INSERT IGNORE INTO `leave_types` (`id`, `name`, `min_role`, `active`, `created_at`) VALUES (4, 'Maternity', 'station_commander', 1, '2026-10-12 16:16:56');
INSERT IGNORE INTO `leave_types` (`id`, `name`, `min_role`, `active`, `created_at`) VALUES (5, 'Study', 'regional_commander', 1, '2026-10-12 16:16:56');
INSERT IGNORE INTO `leave_types` (`id`, `name`, `min_role`, `active`, `created_at`) VALUES (6, 'Other', 'station_commander', 1, '2026-10-12 16:16:56');

-- leave_extensions: 6 row(s)
INSERT IGNORE INTO `leave_extensions` (`id`, `leave_request_id`, `employee_id`, `old_end_date`, `new_end_date`, `reason`, `status`, `requested_by`, `requested_at`, `reviewed_by`, `reviewed_at`, `review_notes`) VALUES (2, 4, 23, '2026-09-28', '2026-10-14', NULL, 'approved', 1, '2026-10-12 16:46:24', 1, '2026-10-12 16:46:59', NULL);
INSERT IGNORE INTO `leave_extensions` (`id`, `leave_request_id`, `employee_id`, `old_end_date`, `new_end_date`, `reason`, `status`, `requested_by`, `requested_at`, `reviewed_by`, `reviewed_at`, `review_notes`) VALUES (3, 7, 38, '2026-10-14', '2026-10-16', 'Normal', 'approved', 10, '2026-10-15 10:00:33', 10, '2026-10-15 10:00:43', NULL);
INSERT IGNORE INTO `leave_extensions` (`id`, `leave_request_id`, `employee_id`, `old_end_date`, `new_end_date`, `reason`, `status`, `requested_by`, `requested_at`, `reviewed_by`, `reviewed_at`, `review_notes`) VALUES (4, 7, 38, '2026-10-16', '2026-10-24', NULL, 'approved', 1, '2026-10-16 11:29:10', 1, '2026-10-21 21:45:23', NULL);
INSERT IGNORE INTO `leave_extensions` (`id`, `leave_request_id`, `employee_id`, `old_end_date`, `new_end_date`, `reason`, `status`, `requested_by`, `requested_at`, `reviewed_by`, `reviewed_at`, `review_notes`) VALUES (5, 7, 38, '2026-10-24', '2026-10-30', NULL, 'approved', 1, '2026-10-28 11:12:09', 1, '2026-10-28 11:14:02', NULL);
INSERT IGNORE INTO `leave_extensions` (`id`, `leave_request_id`, `employee_id`, `old_end_date`, `new_end_date`, `reason`, `status`, `requested_by`, `requested_at`, `reviewed_by`, `reviewed_at`, `review_notes`) VALUES (8, 22, 38, '2026-11-16', '2026-11-23', NULL, 'approved', 1, '2026-11-16 16:37:36', 1, '2026-11-16 16:38:06', NULL);
INSERT IGNORE INTO `leave_extensions` (`id`, `leave_request_id`, `employee_id`, `old_end_date`, `new_end_date`, `reason`, `status`, `requested_by`, `requested_at`, `reviewed_by`, `reviewed_at`, `review_notes`) VALUES (9, 22, 38, '2026-11-23', '2026-11-30', NULL, 'approved', 1, '2026-11-16 17:11:53', 1, '2026-11-16 17:12:08', NULL);

-- leave_adjustments: 1 row(s)
INSERT IGNORE INTO `leave_adjustments` (`id`, `employee_id`, `days`, `reason`, `created_by`, `created_at`) VALUES (1, 34, 7, 'going home gulu to rest', 1, '2026-08-28 20:12:10');

-- leave_sms_log: 15 row(s)
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (1, 9, 30, '+256781068086', 'approved', 'leave', 'Dear No. UPF10030, IGP Grace Opio, your Annual leave has been approved. It ends on 31 Oct 2026.', 'infobip', 'ok', '2026-10-30 15:49:15', '179336455528707951937959', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (2, 10, 7, '+256702687751', 'approved', 'leave', 'Dear No. UPF10007, DIGP David Kato, your Other leave has been approved. It ends on 30 Oct 2026.', 'infobip', 'ok', '2026-10-30 16:18:20', '179336630022107952332667', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (4, 12, 30, '+256781068086', 'approved', 'leave', 'Dear No. UPF10030, IGP Grace Opio, your Sick leave has been approved. It ends on 31 Oct 2026.', 'infobip', 'ok', '2026-10-31 17:49:05', '179345814577807951402715', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (5, 13, 7, '+256702687751', 'approved', 'leave', 'Dear No. UPF10007, DIGP David Kato, your Sick leave has been approved. It ends on 31 Oct 2026.', 'infobip', 'ok', '2026-10-31 17:53:00', '179345838059407951435587', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (6, 14, 13, '+256702687751', 'approved', 'leave', 'Dear No. UPF10013, AIGP Paul Namukasa, your Annual leave has been approved. It ends on 31 Oct 2026.', 'infobip', 'ok', '2026-10-31 18:43:24', '179346140439207950937479', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (7, 15, 30, '+256702687751', 'approved', 'leave', 'Dear No. UPF10030, IGP Grace Opio, your Annual leave has been approved. It ends on 31 Oct 2026.', 'infobip', 'ok', '2026-10-31 19:26:52', '179346401216507950413205', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (8, 16, 30, '+256702687751', 'approved', 'leave', 'Dear No. UPF10030, IGP Grace Opio, your Annual leave has been approved. It ends on 31 Oct 2026.', 'infobip', 'ok', '2026-10-31 19:41:08', '179346486846607952363625', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (9, 17, 30, '+256702687751', 'approved', 'leave', 'Dear No. UPF10030, IGP Grace Opio, your Annual leave has been approved. It ends on 31 Oct 2026.', 'infobip', 'ok', '2026-10-31 19:43:50', '179346503071807950919293', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (10, 17, 30, '+256702687751', 'approved', 'leave', 'Dear No. UPF10030, IGP Grace Opio, your Annual leave has been approved. It ends on 31 Oct 2026.', 'yoola', 'ok', '2026-11-05 22:27:44', '546830', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (11, 19, 30, '+256702687751', 'approved', 'leave', 'Dear No. UPF10030, IGP Grace Opio, your Annual leave has been approved. It ends on 5 Nov 2026.', 'yoola', 'ok', '2026-11-05 22:29:30', '546834', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (12, 20, 30, '+256702687751', 'approved', 'leave', 'Dear No. UPF10030, IGP Grace Opio, your Sick leave has been approved. It ends on 16 Nov 2026.', 'yoola', 'ok', '2026-11-13 13:01:05', '572807', 'PENDING', NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (13, 22, 38, NULL, 'approved', 'leave', 'Dear No. 69488, PC OJWANG SAMUEL, your Compassionate leave has been approved. It ends on 16 Nov 2026.', 'yoola', 'No phone number on record.', '2026-11-16 16:36:25', NULL, NULL, NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (14, 22, 38, '+256781068086', 'approved', 'extension', 'Dear No. 69488, PC OJWANG SAMUEL, your Compassionate leave extension has been approved. Your new end date is 23 Nov 2026.', 'yoola', 'ok', '2026-11-16 16:38:16', '587069', 'PENDING', 8, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (15, 23, 44, '+256978662348', 'approved', 'leave', 'Dear No. A/0001, AIP Andama, your Annual leave has been approved. It ends on 16 Nov 2026.', 'yoola', 'SMS delivery failed: Sent to 0/1 Total Cost: 0', '2026-11-16 17:10:07', NULL, NULL, NULL, 0, NULL, NULL, NULL);
INSERT IGNORE INTO `leave_sms_log` (`id`, `leave_request_id`, `employee_id`, `phone`, `status`, `event_type`, `message`, `provider`, `response`, `sent_at`, `provider_ref`, `provider_status`, `event_id`, `retry_count`, `last_retry_at`, `failure_code`, `failure_reason`) VALUES (16, 22, 38, '+256781068086', 'approved', 'extension', 'Dear No. 69488, PC OJWANG SAMUEL, your Compassionate leave extension has been approved. Your new end date is 30 Nov 2026.', 'yoola', 'ok', '2026-11-16 17:12:10', '587119', 'PENDING', 9, 0, NULL, NULL, NULL);

-- transfers: 1 row(s)
INSERT IGNORE INTO `transfers` (`id`, `employee_id`, `transfer_scope`, `from_region_id`, `from_division_id`, `from_station_id`, `from_post_id`, `to_region_id`, `to_division_id`, `to_station_id`, `to_post_id`, `from_directorate_id`, `from_unit_id`, `to_directorate_id`, `to_unit_id`, `reason`, `transfer_date`, `effective_date`, `status`, `requested_by`, `requested_at`, `reviewed_by`, `reviewed_at`, `review_notes`, `executed_by`, `executed_at`, `report_status`, `reported_by`, `reported_at`, `report_notes`, `movement_type`) VALUES (1, 28, 'directorate', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 16, 4, NULL, '2026-08-28', '2026-08-28', 'rejected', 1, '2026-08-28 20:20:27', 1, '2026-08-28 20:20:47', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, 'transfer');

-- special_assignments: 1 row(s)
INSERT IGNORE INTO `special_assignments` (`id`, `employee_id`, `title`, `nature`, `place`, `start_date`, `end_date`, `status`, `notes`, `created_by`, `created_at`, `ended_at`, `end_remarks`) VALUES (1, 7, 'AMISSOM', 'Peacekeeping Mission', 'Mogadishu, Somalia', '2026-09-14', '2026-09-21', 'completed', NULL, 1, '2026-09-14 19:15:26', '2026-09-14 19:15:48', NULL);

-- on_courses: 1 row(s)
INSERT IGNORE INTO `on_courses` (`id`, `employee_id`, `course_name`, `course_nature`, `school`, `place`, `intake`, `start_date`, `end_date`, `duration_days`, `sponsor`, `status`, `notes`, `created_by`, `created_at`, `completed_at`) VALUES (2, 33, 'Jnco', 'Induction', NULL, NULL, 'Legacy', '2026-08-28', '2026-09-04', 8, NULL, 'completed', NULL, 1, '2026-08-28 20:25:30', '2026-09-14 19:16:04');

-- discipline_cases: 1 row(s)
INSERT IGNORE INTO `discipline_cases` (`id`, `employee_id`, `case_type`, `case_ref`, `offence`, `start_date`, `end_date`, `status`, `outcome`, `notes`, `created_by`, `created_at`, `closed_at`) VALUES (1, 18, 'suspension', 'indiscipline', 'theft', '2026-08-28', NULL, 'reinstated', 'Reinstated to duty', NULL, 1, '2026-08-28 20:33:12', '2026-09-14 19:16:17');

-- undeployments: 1 row(s)
INSERT IGNORE INTO `undeployments` (`id`, `employee_id`, `reason`, `start_date`, `end_date`, `status`, `notes`, `created_by`, `created_at`, `redeployed_at`) VALUES (1, 23, 'Awaiting Posting', '2026-08-28', '2026-08-28', 'redeployed', NULL, 1, '2026-08-28 20:18:55', '2026-08-28 20:19:00');

-- courses: 3 row(s)
INSERT IGNORE INTO `courses` (`id`, `name`, `nature`, `duration_days`, `created_by`, `created_at`) VALUES (4, 'Officer Basic course (OBC)', 'Professional', 180, 1, '2026-09-22 13:05:05');
INSERT IGNORE INTO `courses` (`id`, `name`, `nature`, `duration_days`, `created_by`, `created_at`) VALUES (5, 'Senior Non-Commision Course', 'Promotional', 90, 1, '2026-09-22 13:06:50');
INSERT IGNORE INTO `courses` (`id`, `name`, `nature`, `duration_days`, `created_by`, `created_at`) VALUES (6, 'PPC Initial Training', 'Professional', 270, 1, '2026-09-22 13:08:27');

-- training_schools: 4 row(s)
INSERT IGNORE INTO `training_schools` (`id`, `name`, `place`, `created_by`, `created_at`) VALUES (4, 'Police Training School Kabalye', 'Masindi', 1, '2026-09-22 13:05:38');
INSERT IGNORE INTO `training_schools` (`id`, `name`, `place`, `created_by`, `created_at`) VALUES (5, 'Ikafe Police Training School', 'Yumbe', 1, '2026-09-22 13:07:19');
INSERT IGNORE INTO `training_schools` (`id`, `name`, `place`, `created_by`, `created_at`) VALUES (6, 'Olilim PTS', 'Katakwi', 1, '2026-09-22 13:10:23');
INSERT IGNORE INTO `training_schools` (`id`, `name`, `place`, `created_by`, `created_at`) VALUES (7, 'Senior command and staff college, Bwebaja', 'Wakiso', 1, '2026-09-22 13:11:14');

-- notifications: 148 row(s)
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (1, 'New report awaiting approval', 'Division Commander Kampala Central Division — 29 May 2026', '/history.php?id=1', 'report', 'role', NULL, 'superadmin', NULL, 5, '2026-05-29 09:00:32', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (2, 'Leave request submitted', 'Peter Okello (Sick) from Division Commander', '/leave-requests.php#lr-1', 'leave', 'role', NULL, 'superadmin', NULL, 5, '2026-05-29 09:01:01', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (3, 'Leave request approved', 'Peter Okello — approved by Kampala Central DC', '/leave-requests.php#lr-1', 'leave', 'user', 5, NULL, NULL, 5, '2026-05-29 09:01:12', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (4, 'Leave request submitted', 'Agnes Kintu (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-07-08 16:20:39', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (5, 'Leave request approved', 'Agnes Kintu — approved by Super Administrator', '/leave-requests.php#lr-2', 'leave', 'user', 1, NULL, NULL, 1, '2026-07-08 16:20:48', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (6, 'New report awaiting approval', 'Regional Commander — 26 Aug 2026', NULL, 'report', 'role', NULL, 'superadmin', NULL, NULL, '2026-08-26 20:56:05', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (7, 'Leave adjustment recorded', 'Personnel #34 adjusted by 7 days — going home gulu to rest', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-08-28 20:12:10', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (8, 'Leave request submitted', 'Agnes Kintu (Study) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-08-28 20:14:55', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (9, 'Leave request approved', 'Agnes Kintu — approved by Super Administrator', '/leave-requests.php#lr-4', 'leave', 'user', 1, NULL, NULL, 1, '2026-08-28 20:16:01', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (10, 'Transfer request submitted', 'David Kintu — directorate/unit transfer.', NULL, 'transfer', 'role', NULL, 'superadmin', NULL, 1, '2026-08-28 20:20:27', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (17, 'Transfer approved — ', 'Inspector Joyce Akello (UPF10001) transfer is now approved (to Northern Kyoga › Lira Division › Lira Central Station › Lira Central Station Post 1). Review notes: Approved by admin', '/transfers.php', 'success', 'user', 1, NULL, NULL, 1, '2026-08-28 21:40:34', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (18, 'Transfer approved — ', 'Inspector Joyce Akello (UPF10001) transfer is now approved (to Northern Kyoga › Lira Division › Lira Central Station › Lira Central Station Post 1). Review notes: Approved by admin', '/transfers.php', 'success', 'region', NULL, NULL, 3, 1, '2026-08-28 21:40:34', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (19, 'Transfer approved — ', 'Inspector Joyce Akello (UPF10001) transfer is now approved (to Northern Kyoga › Lira Division › Lira Central Station › Lira Central Station Post 1). Review notes: Approved by admin', '/transfers.php', 'success', 'role', NULL, 'superadmin', NULL, 1, '2026-08-28 21:40:34', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (35, 'New report awaiting approval', 'Regional Commander — 22 Sep 2026', NULL, 'report', 'role', NULL, 'superadmin', NULL, 2, '2026-09-22 10:21:38', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (36, 'Leave expiring — Peter Okello', 'Peter Okello — approved Sick leave has EXPIRED (was due 2026-05-29).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-09-22 12:45:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (37, 'Leave expiring — Peter Okello', 'Peter Okello — approved Sick leave has EXPIRED (was due 2026-05-29).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-09-22 12:45:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (38, 'Leave expiring — Peter Okello', 'Peter Okello — approved Sick leave has EXPIRED (was due 2026-05-29).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-09-22 12:45:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (39, 'Leave expiring — Peter Okello', 'Peter Okello — approved Sick leave has EXPIRED (was due 2026-05-29).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-09-22 12:45:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (40, 'Leave expiring — Agnes Kintu', 'Agnes Kintu — approved Annual leave has EXPIRED (was due 2026-07-08).', '/leave-requests.php', 'leave', 'user', 3, NULL, NULL, NULL, '2026-09-22 12:45:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (41, 'Leave expiring — Agnes Kintu', 'Agnes Kintu — approved Annual leave has EXPIRED (was due 2026-07-08).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-09-22 12:45:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (42, 'New report for review', 'Central Police Station Post 1 — 22 September 2026', '/reports.php', 'report', 'user', 6, NULL, NULL, NULL, '2026-09-22 12:52:15', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (43, 'Report awaiting your review', 'Central Police Station Post 1 — 22 September 2026', '/reports.php', 'report', 'user', 5, NULL, NULL, NULL, '2026-09-22 12:52:16', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (44, 'Report awaiting your review', 'Central Police Station Post 1 — 22 September 2026', '/reports.php', 'report', 'user', 2, NULL, NULL, NULL, '2026-09-22 12:52:16', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (45, 'Report forwarded to HQ', 'Central Police Station Post 1 — 22 September 2026', '/reports.php', 'report', 'role', NULL, 'superadmin', NULL, NULL, '2026-09-22 12:52:17', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (46, 'Report approved', 'Central Police Station Post 1 — 22 September 2026 approved.', '/reports.php', 'report', 'user', 7, NULL, NULL, NULL, '2026-09-22 12:52:19', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (47, 'Leave request submitted', 'Test, E2E Widget (Annual) — submitted by Field Officer', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 8, '2026-09-22 12:52:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (49, 'New report for review', 'Central Police Station Post 1 — 22 September 2026', '/reports.php', 'report', 'user', 6, NULL, NULL, NULL, '2026-09-22 12:53:44', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (50, 'Report returned for correction', 'Central Police Station Post 1 — 22 September 2026', '/reports.php', 'report', 'user', 7, NULL, NULL, NULL, '2026-09-22 12:53:45', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (51, 'Report awaiting your review', 'Central Police Station Post 1 — 22 September 2026', '/reports.php', 'report', 'user', 6, NULL, NULL, NULL, '2026-09-22 12:53:47', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (52, 'New report for review', 'Central Police Station Post 1 — 22 September 2026 · Post level', '/reports.php', 'report', 'role', NULL, 'superadmin', NULL, NULL, '2026-09-22 12:53:50', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (54, 'Report approved', 'Kampala Metropolitan — 22 September 2026 approved.', '/reports.php', 'report', 'user', 2, NULL, NULL, NULL, '2026-09-22 13:30:53', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (55, 'Leave expiring — Agnes Kintu', 'Agnes Kintu — approved Study leave will end in 5 days (was due 2026-09-28).', '/leave-requests.php', 'leave', 'user', 3, NULL, NULL, NULL, '2026-09-24 13:48:05', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (56, 'Leave expiring — Agnes Kintu', 'Agnes Kintu — approved Study leave will end in 5 days (was due 2026-09-28).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-09-24 13:48:05', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (57, 'Leave request submitted', 'UPF10001 — Inspector Joyce Akello (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-12 16:31:53', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (58, 'Leave request approved', 'UPF10001 — Inspector Joyce Akello — approved by Super Administrator', '/leave-requests.php#lr-6', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-12 16:31:53', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (59, 'Leave expiring — UPF10001 — Inspector Joyce Akello', 'UPF10001 — Inspector Joyce Akello — approved Annual leave has EXPIRED (was due 2026-04-10).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-12 16:31:53', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (60, 'Leave expiring — UPF10001 — Inspector Joyce Akello', 'UPF10001 — Inspector Joyce Akello — approved Annual leave has EXPIRED (was due 2026-04-10).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-12 16:31:54', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (61, 'Leave expiring — UPF10001 — Inspector Joyce Akello', 'UPF10001 — Inspector Joyce Akello — approved Annual leave has EXPIRED (was due 2026-04-10).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-12 16:31:54', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (62, 'Leave expiring — UPF10001 — Inspector Joyce Akello', 'UPF10001 — Inspector Joyce Akello — approved Annual leave has EXPIRED (was due 2026-04-10).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-12 16:31:54', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (63, 'Leave extension requested', 'UPF10001 — Inspector Joyce Akello — extension to 2026-04-20 requested by Super Admin', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-12 16:31:54', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (64, 'Leave extension approved', 'UPF10001 — Inspector Joyce Akello — extension to 2026-04-20 approved by Super Administrator', '/leave-requests.php#le-1', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-12 16:31:54', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (65, 'Leave extension approved', 'UPF10001 — Inspector Joyce Akello — 2026-04-20 (approved)', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-12 16:31:54', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (66, 'Leave expiring — UPF10001 — Inspector Joyce Akello', 'UPF10001 — Inspector Joyce Akello — approved Annual leave has EXPIRED (was due 2026-04-20).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-12 16:31:54', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (67, 'Leave expiring — UPF10001 — Inspector Joyce Akello', 'UPF10001 — Inspector Joyce Akello — approved Annual leave has EXPIRED (was due 2026-04-20).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-12 16:31:55', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (68, 'Leave expiring — UPF10001 — Inspector Joyce Akello', 'UPF10001 — Inspector Joyce Akello — approved Annual leave has EXPIRED (was due 2026-04-20).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-12 16:31:55', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (69, 'Leave expiring — UPF10001 — Inspector Joyce Akello', 'UPF10001 — Inspector Joyce Akello — approved Annual leave has EXPIRED (was due 2026-04-20).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-12 16:31:55', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (70, 'Leave extension requested', 'UPF10023 — SCP Agnes Kintu — extension to 2026-10-14 requested by Super Admin', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-12 16:46:24', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (71, 'Leave extension approved', 'UPF10023 — SCP Agnes Kintu — extension to 2026-10-14 approved by Super Administrator', '/leave-requests.php#le-2', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-12 16:46:59', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (72, 'Leave extension approved', 'UPF10023 — SCP Agnes Kintu — 2026-10-14 (approved)', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-12 16:46:59', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (73, 'Leave expiring — UPF10023 — SCP Agnes Kintu', 'UPF10023 — SCP Agnes Kintu — approved Study leave will end in 3 days (was due 2026-10-14).', '/leave-requests.php', 'leave', 'user', 3, NULL, NULL, NULL, '2026-10-12 16:46:59', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (74, 'Leave expiring — UPF10023 — SCP Agnes Kintu', 'UPF10023 — SCP Agnes Kintu — approved Study leave will end in 3 days (was due 2026-10-14).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-12 16:46:59', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (75, 'Leave request submitted', '69488 — PC OJWANG SAMUEL (Compassionate) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-13 10:55:08', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (76, 'Leave request approved', '69488 — PC OJWANG SAMUEL — approved by Super Administrator', '/leave-requests.php#lr-7', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-13 10:56:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (77, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 2 days (was due 2026-10-14).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-13 10:56:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (78, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 2 days (was due 2026-10-14).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-13 10:56:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (79, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 2 days (was due 2026-10-14).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-13 10:56:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (80, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 2 days (was due 2026-10-14).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-13 10:56:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (81, 'Leave extension requested', '69488 — PC OJWANG SAMUEL — extension to 2026-10-16 requested by Directorate Commander', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 10, '2026-10-15 10:00:33', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (82, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — extension to 2026-10-16 approved by Operations Directorate Commander', '/leave-requests.php#le-3', 'leave', 'user', 1, NULL, NULL, 10, '2026-10-15 10:00:43', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (83, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — 2026-10-16 (approved)', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 10, '2026-10-15 10:00:43', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (84, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 2 days (was due 2026-10-16).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-15 10:00:43', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (85, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 2 days (was due 2026-10-16).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-15 10:00:43', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (86, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 2 days (was due 2026-10-16).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-15 10:00:43', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (87, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 2 days (was due 2026-10-16).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-15 10:00:43', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (88, 'Leave extension requested', '69488 — PC OJWANG SAMUEL — extension to 2026-10-24 requested by Super Admin', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-16 11:29:10', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (89, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — extension to 2026-10-24 approved by POLICE HEADQUARTER', '/leave-requests.php#le-4', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-21 21:45:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (90, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — 2026-10-24 (approved)', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-21 21:45:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (91, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave will end in 4 days (was due 2026-10-24).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-21 21:45:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (92, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave will end in 4 days (was due 2026-10-24).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-21 21:45:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (93, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave will end in 4 days (was due 2026-10-24).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-21 21:45:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (94, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave will end in 4 days (was due 2026-10-24).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-21 21:45:23', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (95, 'Leave request submitted', '70000 — ASP OJWANG SAMUEL (Sick) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-23 10:48:02', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (96, 'Leave request approved', '70000 — ASP OJWANG SAMUEL — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-8', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-23 10:49:29', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (97, 'Leave expiring — 70000 — ASP OJWANG SAMUEL', '70000 — ASP OJWANG SAMUEL — approved Sick leave will end in 5 days (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-26 11:33:04', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (98, 'Leave expiring — 70000 — ASP OJWANG SAMUEL', '70000 — ASP OJWANG SAMUEL — approved Sick leave will end in 5 days (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-26 11:33:04', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (99, 'Leave expiring — 70000 — ASP OJWANG SAMUEL', '70000 — ASP OJWANG SAMUEL — approved Sick leave will end in 5 days (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-26 11:33:04', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (100, 'Leave expiring — 70000 — ASP OJWANG SAMUEL', '70000 — ASP OJWANG SAMUEL — approved Sick leave will end in 5 days (was due 2026-10-30).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-26 11:33:04', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (101, 'Leave extension requested', '69488 — PC OJWANG SAMUEL — extension to 2026-10-30 requested by Super Admin', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-28 11:12:09', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (102, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — extension to 2026-10-30 approved by POLICE HEADQUARTER', '/leave-requests.php#le-5', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-28 11:14:02', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (103, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — 2026-10-30 (approved)', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-28 11:14:02', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (104, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave will end in 3 days (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-28 11:14:02', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (105, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave will end in 3 days (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-28 11:14:02', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (106, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave will end in 3 days (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-28 11:14:02', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (107, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave will end in 3 days (was due 2026-10-30).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-28 11:14:02', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (108, 'Leave request submitted', 'UPF10030 — IGP Grace Opio (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-30 15:48:56', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (109, 'Leave request approved', 'UPF10030 — IGP Grace Opio — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-9', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-30 15:49:13', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (110, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Annual leave ends in 2 days (was due 2026-10-31).', '/leave-requests.php', 'leave', 'user', 4, NULL, NULL, NULL, '2026-10-30 15:49:15', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (111, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Annual leave ends in 2 days (was due 2026-10-31).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-30 15:49:15', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (112, 'Leave request submitted', 'UPF10007 — DIGP David Kato (Other) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-30 16:17:58', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (113, 'Leave request approved', 'UPF10007 — DIGP David Kato — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-10', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-30 16:18:18', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (114, 'Leave expiring — UPF10007 — DIGP David Kato', 'UPF10007 — DIGP David Kato — approved Other leave ends in 1 day (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-30 16:18:20', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (115, 'Leave expiring — UPF10007 — DIGP David Kato', 'UPF10007 — DIGP David Kato — approved Other leave ends in 1 day (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-30 16:18:20', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (116, 'Leave expiring — UPF10007 — DIGP David Kato', 'UPF10007 — DIGP David Kato — approved Other leave ends in 1 day (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-30 16:18:20', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (117, 'Leave expiring — UPF10007 — DIGP David Kato', 'UPF10007 — DIGP David Kato — approved Other leave ends in 1 day (was due 2026-10-30).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-30 16:18:20', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (118, 'Leave request submitted', '70000 — ASP OJWANG SAMUEL (Sick) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-30 17:18:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (119, 'Leave request approved', '70000 — ASP OJWANG SAMUEL — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-11', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-30 17:19:39', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (120, 'Leave expiring — 70000 — ASP OJWANG SAMUEL', '70000 — ASP OJWANG SAMUEL — approved Sick leave ends in 1 day (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-30 17:19:41', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (121, 'Leave expiring — 70000 — ASP OJWANG SAMUEL', '70000 — ASP OJWANG SAMUEL — approved Sick leave ends in 1 day (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-30 17:19:41', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (122, 'Leave expiring — 70000 — ASP OJWANG SAMUEL', '70000 — ASP OJWANG SAMUEL — approved Sick leave ends in 1 day (was due 2026-10-30).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-30 17:19:41', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (123, 'Leave expiring — 70000 — ASP OJWANG SAMUEL', '70000 — ASP OJWANG SAMUEL — approved Sick leave ends in 1 day (was due 2026-10-30).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-30 17:19:41', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (124, 'Leave request submitted', 'UPF10030 — IGP Grace Opio (Sick) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-31 17:48:53', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (125, 'Leave request approved', 'UPF10030 — IGP Grace Opio — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-12', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-31 17:49:03', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (126, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Sick leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'user', 4, NULL, NULL, NULL, '2026-10-31 17:49:06', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (127, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Sick leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-31 17:49:06', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (128, 'Leave request submitted', 'UPF10007 — DIGP David Kato (Sick) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-31 17:52:14', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (129, 'Leave request approved', 'UPF10007 — DIGP David Kato — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-13', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-31 17:52:58', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (130, 'Leave expiring — UPF10007 — DIGP David Kato', 'UPF10007 — DIGP David Kato — approved Sick leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-10-31 17:53:00', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (131, 'Leave expiring — UPF10007 — DIGP David Kato', 'UPF10007 — DIGP David Kato — approved Sick leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-10-31 17:53:00', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (132, 'Leave expiring — UPF10007 — DIGP David Kato', 'UPF10007 — DIGP David Kato — approved Sick leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-10-31 17:53:00', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (133, 'Leave expiring — UPF10007 — DIGP David Kato', 'UPF10007 — DIGP David Kato — approved Sick leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-31 17:53:00', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (134, 'New report for review', 'Operations — 31 October 2026 · Directorate level', '/reports.php', 'report', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-31 18:37:28', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (135, 'New report for review', 'Operations — 31 October 2026 · Directorate level', '/reports.php', 'report', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-31 18:37:47', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (136, 'Report approved', 'Operations — 31 October 2026 approved.', '/reports.php', 'report', 'user', 10, NULL, NULL, NULL, '2026-10-31 18:38:47', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (137, 'Report approved', 'Operations — 31 October 2026 approved.', '/reports.php', 'report', 'user', 10, NULL, NULL, NULL, '2026-10-31 18:39:11', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (138, 'Leave request submitted', 'UPF10013 — AIGP Paul Namukasa (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-31 18:43:06', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (139, 'Leave request approved', 'UPF10013 — AIGP Paul Namukasa — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-14', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-31 18:43:20', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (140, 'Leave expiring — UPF10013 — AIGP Paul Namukasa', 'UPF10013 — AIGP Paul Namukasa — approved Annual leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'user', 3, NULL, NULL, NULL, '2026-10-31 18:43:24', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (141, 'Leave expiring — UPF10013 — AIGP Paul Namukasa', 'UPF10013 — AIGP Paul Namukasa — approved Annual leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-31 18:43:24', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (142, 'Leave request submitted', 'UPF10030 — IGP Grace Opio (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-31 19:26:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (143, 'Leave request approved', 'UPF10030 — IGP Grace Opio — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-15', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-31 19:26:49', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (144, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Annual leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-31 19:26:52', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (145, 'Leave request submitted', 'UPF10030 — IGP Grace Opio (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-31 19:40:58', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (146, 'Leave request approved', 'UPF10030 — IGP Grace Opio — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-16', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-31 19:41:06', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (147, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Annual leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-31 19:41:08', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (148, 'Leave request submitted', 'UPF10030 — IGP Grace Opio (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-10-31 19:43:40', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (149, 'Leave request approved', 'UPF10030 — IGP Grace Opio — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-17', 'leave', 'user', 1, NULL, NULL, 1, '2026-10-31 19:43:48', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (150, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Annual leave ends in 1 day (was due 2026-10-31).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-10-31 19:43:50', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (158, 'Leave request submitted', 'UPF10030 — IGP Grace Opio (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-11-05 22:26:21', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (159, 'Leave request approved', 'UPF10030 — IGP Grace Opio — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-19', 'leave', 'user', 1, NULL, NULL, 1, '2026-11-05 22:29:27', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (160, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Annual leave ends in 1 day (was due 2026-11-05).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-11-05 22:29:30', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (161, 'Leave request submitted', 'UPF10030 — IGP Grace Opio (Sick) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-11-13 13:00:49', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (162, 'Leave request approved', 'UPF10030 — IGP Grace Opio — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-20', 'leave', 'user', 1, NULL, NULL, 1, '2026-11-13 13:00:59', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (163, 'Leave expiring — UPF10030 — IGP Grace Opio', 'UPF10030 — IGP Grace Opio — approved Sick leave will end in 4 days (was due 2026-11-16).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-11-13 13:01:05', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (164, 'Leave request submitted', '69488 — PC OJWANG SAMUEL (Compassionate) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-11-16 16:36:01', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (165, 'Leave request approved', '69488 — PC OJWANG SAMUEL — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-22', 'leave', 'user', 1, NULL, NULL, 1, '2026-11-16 16:36:25', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (166, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 1 day (was due 2026-11-16).', '/leave-requests.php', 'leave', 'user', 6, NULL, NULL, NULL, '2026-11-16 16:36:25', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (167, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 1 day (was due 2026-11-16).', '/leave-requests.php', 'leave', 'user', 5, NULL, NULL, NULL, '2026-11-16 16:36:25', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (168, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 1 day (was due 2026-11-16).', '/leave-requests.php', 'leave', 'user', 2, NULL, NULL, NULL, '2026-11-16 16:36:25', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (169, 'Leave expiring — 69488 — PC OJWANG SAMUEL', '69488 — PC OJWANG SAMUEL — approved Compassionate leave ends in 1 day (was due 2026-11-16).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-11-16 16:36:25', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (170, 'Leave extension requested', '69488 — PC OJWANG SAMUEL — extension to 2026-11-23 requested by Super Admin', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-11-16 16:37:36', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (171, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — extension to 2026-11-23 approved by POLICE HEADQUARTER', '/leave-requests.php#le-8', 'leave', 'user', 1, NULL, NULL, 1, '2026-11-16 16:38:06', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (172, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — 2026-11-23 (approved)', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-11-16 16:38:06', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (173, 'Leave request submitted', 'A/0001 — AIP Andama (Annual) — submitted by Super Admin', NULL, 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-11-16 17:09:35', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (174, 'Leave request approved', 'A/0001 — AIP Andama — approved by POLICE HEADQUARTER', '/leave-requests.php#lr-23', 'leave', 'user', 1, NULL, NULL, 1, '2026-11-16 17:10:02', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (175, 'Leave expiring — A/0001 — AIP Andama', 'A/0001 — AIP Andama — approved Annual leave ends in 1 day (was due 2026-11-16).', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, NULL, '2026-11-16 17:10:07', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (176, 'Leave extension requested', '69488 — PC OJWANG SAMUEL — extension to 2026-11-30 requested by Super Admin', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-11-16 17:11:53', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (177, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — extension to 2026-11-30 approved by POLICE HEADQUARTER', '/leave-requests.php#le-9', 'leave', 'user', 1, NULL, NULL, 1, '2026-11-16 17:12:08', NULL);
INSERT IGNORE INTO `notifications` (`id`, `title`, `message`, `link`, `kind`, `audience`, `target_user_id`, `target_role`, `target_region_id`, `created_by`, `created_at`, `target_directorate_id`) VALUES (178, 'Leave extension approved', '69488 — PC OJWANG SAMUEL — 2026-11-30 (approved)', '/leave-requests.php', 'leave', 'role', NULL, 'superadmin', NULL, 1, '2026-11-16 17:12:08', NULL);

-- notification_reads: 16 row(s)
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (3, 5, '2026-05-29 09:01:35');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (85, 5, '2026-10-15 10:08:54');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (78, 5, '2026-10-15 10:08:56');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (67, 5, '2026-10-15 10:08:57');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (60, 5, '2026-10-15 10:09:02');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (43, 5, '2026-10-15 10:09:02');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (37, 5, '2026-10-15 10:09:02');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (133, 1, '2026-10-31 18:07:45');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (137, 10, '2026-10-31 18:40:28');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (136, 10, '2026-10-31 18:40:28');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (158, 1, '2026-11-05 22:28:56');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (160, 1, '2026-11-05 22:30:45');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (159, 1, '2026-11-05 22:30:55');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (163, 1, '2026-11-13 13:01:18');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (162, 1, '2026-11-13 13:01:18');
INSERT IGNORE INTO `notification_reads` (`notification_id`, `user_id`, `read_at`) VALUES (161, 1, '2026-11-13 13:01:18');

-- notification_deletions: 88 row(s)
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (2, 1, '2026-10-27 15:35:52');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (1, 1, '2026-10-27 15:36:02');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (4, 1, '2026-10-27 15:36:11');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (76, 1, '2026-10-27 15:36:18');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (5, 1, '2026-10-28 17:46:08');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (100, 1, '2026-10-28 17:46:14');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (103, 1, '2026-10-28 17:46:18');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (10, 1, '2026-10-29 23:01:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (101, 1, '2026-10-29 23:01:56');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (96, 1, '2026-10-29 23:01:59');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (95, 1, '2026-10-29 23:02:03');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (89, 1, '2026-10-29 23:02:06');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (90, 1, '2026-10-29 23:02:09');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (94, 1, '2026-10-29 23:02:12');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (88, 1, '2026-10-29 23:02:14');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (82, 1, '2026-10-29 23:02:17');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (83, 1, '2026-10-29 23:02:21');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (87, 1, '2026-10-29 23:02:26');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (81, 1, '2026-10-29 23:02:29');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (80, 1, '2026-10-29 23:02:31');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (75, 1, '2026-10-29 23:02:35');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (71, 1, '2026-10-29 23:02:37');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (72, 1, '2026-10-29 23:02:40');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (74, 1, '2026-10-29 23:02:42');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (70, 1, '2026-10-29 23:02:44');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (69, 1, '2026-10-29 23:02:46');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (62, 1, '2026-10-29 23:02:49');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (64, 1, '2026-10-29 23:03:09');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (63, 1, '2026-10-29 23:03:20');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (57, 1, '2026-10-29 23:03:31');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (6, 1, '2026-10-29 23:03:44');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (47, 1, '2026-10-29 23:03:48');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (65, 1, '2026-10-29 23:03:51');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (58, 1, '2026-10-29 23:03:53');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (56, 1, '2026-10-29 23:03:56');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (52, 1, '2026-10-29 23:03:58');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (45, 1, '2026-10-29 23:04:02');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (39, 1, '2026-10-29 23:04:05');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (41, 1, '2026-10-29 23:04:07');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (35, 1, '2026-10-29 23:04:09');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (17, 1, '2026-10-29 23:04:11');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (19, 1, '2026-10-29 23:04:14');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (9, 1, '2026-10-29 23:04:16');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (8, 1, '2026-10-29 23:04:18');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (7, 1, '2026-10-29 23:04:21');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (107, 1, '2026-10-30 17:07:40');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (102, 1, '2026-10-30 17:07:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (108, 1, '2026-10-30 17:07:58');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (119, 1, '2026-10-31 18:07:55');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (127, 1, '2026-10-31 18:08:00');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (128, 1, '2026-10-31 18:08:02');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (125, 1, '2026-10-31 18:08:05');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (124, 1, '2026-10-31 18:08:09');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (123, 1, '2026-10-31 18:08:12');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (118, 1, '2026-10-31 18:08:15');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (117, 1, '2026-10-31 18:08:18');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (113, 1, '2026-10-31 18:08:20');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (112, 1, '2026-10-31 18:08:22');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (111, 1, '2026-10-31 18:08:24');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (109, 1, '2026-10-31 18:08:27');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (134, 1, '2026-10-31 20:04:15');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (150, 1, '2026-10-31 20:04:18');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (149, 1, '2026-10-31 20:04:20');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (148, 1, '2026-10-31 20:04:23');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (147, 1, '2026-10-31 20:04:26');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (146, 1, '2026-10-31 20:04:28');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (145, 1, '2026-10-31 20:04:31');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (144, 1, '2026-10-31 20:04:34');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (143, 1, '2026-10-31 20:04:36');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (142, 1, '2026-10-31 20:04:38');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (141, 1, '2026-10-31 20:04:40');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (139, 1, '2026-10-31 20:04:42');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (138, 1, '2026-10-31 20:04:45');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (135, 1, '2026-10-31 20:04:48');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (129, 1, '2026-10-31 20:04:51');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (163, 1, '2026-11-14 17:49:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (162, 1, '2026-11-14 17:49:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (161, 1, '2026-11-14 17:49:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (160, 1, '2026-11-14 17:49:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (159, 1, '2026-11-14 17:49:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (158, 1, '2026-11-14 17:49:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (133, 1, '2026-11-14 17:49:50');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (171, 1, '2026-11-16 16:39:57');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (172, 1, '2026-11-16 16:39:57');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (170, 1, '2026-11-16 16:39:57');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (165, 1, '2026-11-16 16:39:57');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (169, 1, '2026-11-16 16:39:57');
INSERT IGNORE INTO `notification_deletions` (`notification_id`, `user_id`, `deleted_at`) VALUES (164, 1, '2026-11-16 16:39:57');

-- communications: 3 row(s)
INSERT IGNORE INTO `communications` (`id`, `subject`, `body`, `sender_id`, `recipient_type`, `recipient_id`, `recipient_label`, `channel`, `sent_at`, `status`, `total_recipients`, `delivered`, `failed`, `error_log`) VALUES (2, 'hi', 'hi', 10, 'all', NULL, 'All Personnel', 'email', '2026-10-15 06:53:59', 'failed', 1, 0, 0, 'SMTP not configured');
INSERT IGNORE INTO `communications` (`id`, `subject`, `body`, `sender_id`, `recipient_type`, `recipient_id`, `recipient_label`, `channel`, `sent_at`, `status`, `total_recipients`, `delivered`, `failed`, `error_log`) VALUES (3, 'SMS INTEGRATION TRIALS', 'hello trying this integration', 1, 'employee', 23, 'UPF10023 — SCP Agnes Kintu', 'sms', '2026-11-02 13:59:04', 'sent', 1, 1, 0, NULL);
INSERT IGNORE INTO `communications` (`id`, `subject`, `body`, `sender_id`, `recipient_type`, `recipient_id`, `recipient_label`, `channel`, `sent_at`, `status`, `total_recipients`, `delivered`, `failed`, `error_log`) VALUES (4, 'TRIAL', 'hello we are trying', 1, 'employee', 38, '69488 — PC OJWANG SAMUEL', 'sms', '2026-11-16 14:07:10', 'sent', 1, 1, 0, NULL);

-- comm_messages: 2 row(s)
INSERT IGNORE INTO `comm_messages` (`id`, `sender_id`, `title`, `body`, `target_type`, `target_id`, `target_role`, `target_label`, `priority`, `created_at`) VALUES (4, 1, 'deployment', 'hello', 'user', 10, NULL, 'Directorate of Operation', 'normal', '2026-10-29 23:15:20');
INSERT IGNORE INTO `comm_messages` (`id`, `sender_id`, `title`, `body`, `target_type`, `target_id`, `target_role`, `target_label`, `priority`, `created_at`) VALUES (7, 1, 'operational meassage', 'please receive AND ACKNOWLEDGE', 'all', NULL, NULL, 'All personnel', 'normal', '2026-11-16 17:28:19');

-- comm_attachments: 2 row(s)
INSERT IGNORE INTO `comm_attachments` (`id`, `message_id`, `file_name`, `stored_name`, `mime_type`, `size_bytes`, `kind`, `created_at`) VALUES (1, 4, 'UPF Personnel — On Leave — 2026-10-23.pdf', '20261029_231520_859cab4c817d8dcf.pdf', 'application/pdf', 81879, 'document', '2026-10-29 23:15:21');
INSERT IGNORE INTO `comm_attachments` (`id`, `message_id`, `file_name`, `stored_name`, `mime_type`, `size_bytes`, `kind`, `created_at`) VALUES (2, 7, 'Amazing Grace.pdf', '20261116_172819_0a88c1ee77d7b869.pdf', 'application/pdf', 34690, 'document', '2026-11-16 17:28:19');

-- comm_reads: 3 row(s)
INSERT IGNORE INTO `comm_reads` (`message_id`, `user_id`, `read_at`) VALUES (4, 1, '2026-10-29 23:15:31');
INSERT IGNORE INTO `comm_reads` (`message_id`, `user_id`, `read_at`) VALUES (4, 10, '2026-10-29 23:16:18');
INSERT IGNORE INTO `comm_reads` (`message_id`, `user_id`, `read_at`) VALUES (7, 1, '2026-11-16 17:28:27');

-- activity_log: 545 row(s)
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (80, 1, 'Super Administrator', 'Purge Activity Log', 'system', NULL, 'All logs', 'Admin purged all activity logs', '::1', '2026-08-28 20:31:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (81, 1, 'Super Administrator', 'Opened Suspension case', 'discipline_case', NULL, 'indiscipline', 'Employee #18', '::1', '2026-08-28 20:33:12');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (82, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-08-28 21:39:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (83, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-08-28 21:40:03');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (86, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-08-28 21:40:33');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (90, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-08-28 21:41:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (93, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-08-28 21:41:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (95, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-08-28 21:41:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (96, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-08-28 21:43:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (97, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-08-30 20:39:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (98, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-01 01:33:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (99, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-14 10:39:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (100, 1, 'Super Administrator', 'Edit Region', 'region', 1, 'Kampala Metropolitan', NULL, '::1', '2026-09-14 10:41:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (101, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-14 16:36:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (102, 1, 'Super Administrator', 'Created special assignment', 'special_assignment', NULL, 'AMISSOM', 'Employee #7 from 2026-09-14', '::1', '2026-09-14 19:15:26');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (103, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-17 14:05:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (104, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-17 20:43:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (105, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-22 09:38:11');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (106, 1, 'Super Administrator', 'Logout', 'user', NULL, 'Super Administrator', 'Session ended', '::1', '2026-09-22 09:47:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (107, 5, 'Kampala Central DC', 'Login', 'user', NULL, 'dcmd_kcd', 'Successful login', '::1', '2026-09-22 09:48:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (108, 5, 'Kampala Central DC', 'Add Personnel', 'employee', 38, 'PC OJWANG SAMUEL', 'Service No: 69488', '::1', '2026-09-22 09:50:50');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (109, 5, 'Kampala Central DC', 'Logout', 'user', NULL, 'Kampala Central DC', 'Session ended', '::1', '2026-09-22 09:53:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (110, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-22 09:53:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (111, 1, 'Super Administrator', 'Logout', 'user', NULL, 'Super Administrator', 'Session ended', '::1', '2026-09-22 10:07:40');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (112, 2, 'Kampala RC', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '::1', '2026-09-22 10:07:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (113, 2, 'Kampala RC', 'Logout', 'user', NULL, 'Kampala RC', 'Session ended', '::1', '2026-09-22 10:22:00');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (114, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-22 10:22:11');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (115, 1, 'Super Administrator', 'Logout', 'user', NULL, 'Super Administrator', 'Session ended', '::1', '2026-09-22 10:44:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (116, 5, 'Kampala Central DC', 'Login', 'user', NULL, 'dcmd_kcd', 'Successful login', '::1', '2026-09-22 10:44:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (117, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-22 12:00:03');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (118, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 12:45:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (119, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 12:52:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (120, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'hierarchical', NULL, '127.0.0.1', '2026-09-22 12:52:11');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (121, 1, 'Super Administrator', 'Add Personnel', 'employee', 39, 'CPL Test, E2E Widget', 'Service No: TEST-9901', '127.0.0.1', '2026-09-22 12:52:11');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (122, 1, 'Super Administrator', 'Added course to registry', 'course', NULL, 'E2E Leadership Course', NULL, '127.0.0.1', '2026-09-22 12:52:12');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (123, 1, 'Super Administrator', 'Added training school', 'training_school', NULL, 'E2E Training Institute', NULL, '127.0.0.1', '2026-09-22 12:52:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (124, 1, 'Super Administrator', 'Recorded on-course', 'on_course', NULL, 'E2E Leadership Course', 'Employee #39 · 30 days', '127.0.0.1', '2026-09-22 12:52:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (125, 7, 'KLA-CPS Post 1 Commander', 'Login', 'user', NULL, 'pcmd_cps1', 'Successful login', '127.0.0.1', '2026-09-22 12:52:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (126, 7, 'KLA-CPS Post 1 Commander', 'Generated report', 'report', 7, 'Central Police Station Post 1', '22 September 2026', '127.0.0.1', '2026-09-22 12:52:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (127, 7, 'KLA-CPS Post 1 Commander', 'Created special assignment', 'special_assignment', NULL, 'E2E Task Team', 'Employee #39 from 2026-09-23', '127.0.0.1', '2026-09-22 12:52:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (128, 7, 'KLA-CPS Post 1 Commander', 'Edited special assignment', 'special_assignment', NULL, 'E2E Task Team Updated', NULL, '127.0.0.1', '2026-09-22 12:52:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (129, 7, 'KLA-CPS Post 1 Commander', 'Deleted special assignment', 'special_assignment', NULL, 'E2E Task Team Updated', NULL, '127.0.0.1', '2026-09-22 12:52:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (130, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-09-22 12:52:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (131, 5, 'Kampala Central DC', 'Login', 'user', NULL, 'dcmd_kcd', 'Successful login', '127.0.0.1', '2026-09-22 12:52:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (132, 2, 'Kampala RC', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-09-22 12:52:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (133, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 12:52:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (134, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'direct', NULL, '127.0.0.1', '2026-09-22 12:52:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (135, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'hierarchical', NULL, '127.0.0.1', '2026-09-22 12:52:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (136, 8, 'KLA-CPS Field Officer', 'Login', 'user', NULL, 'offr_cps1', 'Successful login', '127.0.0.1', '2026-09-22 12:52:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (137, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 12:53:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (138, 1, 'Super Administrator', 'Add Personnel', 'employee', 40, 'INSP Test, Dup Person', 'Service No: TEST-9902', '127.0.0.1', '2026-09-22 12:53:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (139, 1, 'Super Administrator', 'Added course to registry', 'course', NULL, 'E2E Refresher', NULL, '127.0.0.1', '2026-09-22 12:53:40');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (140, 1, 'Super Administrator', 'Added training school', 'training_school', NULL, 'E2E School 2', NULL, '127.0.0.1', '2026-09-22 12:53:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (141, 1, 'Super Administrator', 'Recorded on-course', 'on_course', NULL, 'E2E Refresher', 'Employee #40 · 2 days', '127.0.0.1', '2026-09-22 12:53:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (142, 7, 'KLA-CPS Post 1 Commander', 'Login', 'user', NULL, 'pcmd_cps1', 'Successful login', '127.0.0.1', '2026-09-22 12:53:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (143, 7, 'KLA-CPS Post 1 Commander', 'Generated report', 'report', 8, 'Central Police Station Post 1', '22 September 2026', '127.0.0.1', '2026-09-22 12:53:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (144, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-09-22 12:53:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (145, 7, 'KLA-CPS Post 1 Commander', 'Login', 'user', NULL, 'pcmd_cps1', 'Successful login', '127.0.0.1', '2026-09-22 12:53:46');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (146, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 12:53:47');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (147, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'direct', NULL, '127.0.0.1', '2026-09-22 12:53:49');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (148, 7, 'KLA-CPS Post 1 Commander', 'Login', 'user', NULL, 'pcmd_cps1', 'Successful login', '127.0.0.1', '2026-09-22 12:53:49');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (149, 7, 'KLA-CPS Post 1 Commander', 'Generated report', 'report', 9, 'Central Police Station Post 1', '22 September 2026', '127.0.0.1', '2026-09-22 12:53:50');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (150, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'hierarchical', NULL, '127.0.0.1', '2026-09-22 12:53:51');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (151, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 12:55:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (152, 1, 'Super Administrator', 'Add Personnel', 'employee', 41, 'CPL Test, Flash Check', 'Service No: TEST-9903', '127.0.0.1', '2026-09-22 12:55:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (153, 1, 'Super Administrator', 'Added course to registry', 'course', NULL, 'E2E Flash Course', NULL, '127.0.0.1', '2026-09-22 12:55:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (154, 1, 'Super Administrator', 'Added training school', 'training_school', NULL, 'E2E Flash School', NULL, '127.0.0.1', '2026-09-22 12:55:36');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (155, 1, 'Super Administrator', 'Recorded on-course', 'on_course', NULL, 'E2E Flash Course', 'Employee #41 · 3 days', '127.0.0.1', '2026-09-22 12:55:36');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (156, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 12:56:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (157, 8, 'KLA-CPS Field Officer', 'Login', 'user', NULL, 'offr_cps1', 'Successful login', '127.0.0.1', '2026-09-22 12:56:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (158, 1, 'Super Administrator', 'Edit Personnel', 'employee', 30, 'IGP Grace Opio', NULL, '::1', '2026-09-22 12:59:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (159, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 13:03:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (160, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-09-22 13:04:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (161, 1, 'Super Administrator', 'Added course to registry', 'course', NULL, 'Officer Basic course (OBC)', NULL, '::1', '2026-09-22 13:05:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (162, 1, 'Super Administrator', 'Added training school', 'training_school', NULL, 'Police Training School Kabalye', NULL, '::1', '2026-09-22 13:05:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (163, 1, 'Super Administrator', 'Added course to registry', 'course', NULL, 'Senior Non-Commision Course', NULL, '::1', '2026-09-22 13:06:50');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (164, 1, 'Super Administrator', 'Added training school', 'training_school', NULL, 'Ikafe Police Training School', NULL, '::1', '2026-09-22 13:07:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (165, 1, 'Super Administrator', 'Added course to registry', 'course', NULL, 'PPC Initial Training', NULL, '::1', '2026-09-22 13:08:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (166, 1, 'Super Administrator', 'Added training school', 'training_school', NULL, 'Olilim PTS', NULL, '::1', '2026-09-22 13:10:23');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (167, 1, 'Super Administrator', 'Added training school', 'training_school', NULL, 'Senior command and staff college, Bwebaja', NULL, '::1', '2026-09-22 13:11:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (168, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'direct', NULL, '::1', '2026-09-22 13:12:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (169, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'hierarchical', NULL, '::1', '2026-09-22 13:12:09');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (170, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'direct', NULL, '::1', '2026-09-22 13:12:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (171, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'hierarchical', NULL, '::1', '2026-09-22 13:12:12');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (172, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'direct', NULL, '::1', '2026-09-22 13:12:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (173, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'hierarchical', NULL, '::1', '2026-09-22 13:12:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (174, 1, 'Super Administrator', 'Delete User', 'user', 9, 'ojwang samuel', NULL, '::1', '2026-09-22 13:37:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (175, 1, 'Super Administrator', 'Logout', 'user', NULL, 'Super Administrator', 'Session ended', '::1', '2026-09-22 13:49:23');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (176, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-22 14:01:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (177, 10, 'Operations Directorate Commander', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-09-22 14:02:47');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (178, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '127.0.0.1', '2026-09-22 14:04:18');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (179, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '127.0.0.1', '2026-09-22 14:04:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (180, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '127.0.0.1', '2026-09-22 14:06:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (181, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '127.0.0.1', '2026-09-22 14:08:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (182, 1, 'Super Administrator', 'Logout', 'user', NULL, 'Super Administrator', 'Session ended', '::1', '2026-09-22 14:10:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (183, 10, 'Operations Directorate Commander', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '::1', '2026-09-22 14:11:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (184, 10, 'Operations Directorate Commander', 'Edit Personnel', 'employee', 7, 'DIGP David Kato', NULL, '::1', '2026-09-22 14:13:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (185, 10, 'Operations Directorate Commander', 'Logout', 'user', NULL, 'Operations Directorate Commander', 'Session ended', '::1', '2026-09-22 14:32:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (186, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-24 13:48:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (187, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-09-30 22:21:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (188, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-01 22:56:00');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (189, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-02 16:47:49');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (190, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 18:45:46');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (191, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 18:46:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (192, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 18:48:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (193, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 18:50:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (194, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 18:51:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (195, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 18:53:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (196, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 18:54:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (197, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 18:56:28');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (198, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 19:03:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (199, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-02 19:06:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (200, 1, 'Super Administrator', 'Edit Personnel', 'employee', 13, 'IGP Paul Namukasa', NULL, '::1', '2026-10-02 19:44:47');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (201, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-02 20:40:23');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (202, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 20:41:00');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (203, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 20:41:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (204, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 20:46:32');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (205, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 20:46:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (206, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 20:47:09');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (207, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 20:47:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (208, NULL, 'System', 'Logout', 'user', NULL, NULL, 'Session ended', '127.0.0.1', '2026-10-02 20:51:40');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (209, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-02 20:51:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (210, 1, 'Super Administrator', 'Logout', 'user', NULL, 'Super Administrator', 'Session ended', '127.0.0.1', '2026-10-02 20:51:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (211, 10, 'Operations Directorate Commander', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-02 20:51:55');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (212, 10, 'Operations Directorate Commander', 'Logout', 'user', NULL, 'Operations Directorate Commander', 'Session ended', '127.0.0.1', '2026-10-02 20:52:03');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (213, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '127.0.0.1', '2026-10-02 20:52:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (214, 11, 'General Duty Unit Commander', 'Logout', 'user', NULL, 'General Duty Unit Commander', 'Session ended', '127.0.0.1', '2026-10-02 20:52:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (215, 2, 'Kampala RC', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-02 20:52:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (216, 2, 'Kampala RC', 'Logout', 'user', NULL, 'Kampala RC', 'Session ended', '127.0.0.1', '2026-10-02 20:52:31');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (217, 8, 'KLA-CPS Field Officer', 'Login', 'user', NULL, 'offr_cps1', 'Successful login', '127.0.0.1', '2026-10-02 20:52:32');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (218, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-12 13:57:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (219, NULL, 'System', 'Logout', 'user', NULL, NULL, 'Session ended', '127.0.0.1', '2026-10-12 14:50:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (220, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 14:50:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (221, 1, 'Super Administrator', 'Edit Personnel', 'employee', 9, 'UPF10009 — CPL Joan Bwambale', NULL, '::1', '2026-10-12 15:06:36');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (222, 1, 'Super Administrator', 'Edit Personnel', 'employee', 25, 'UPF10025 — SSP Agnes Mugisha', NULL, '::1', '2026-10-12 15:07:01');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (223, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 16:24:57');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (224, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 16:25:31');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (225, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 16:25:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (226, 7, 'KLA-CPS Post 1 Commander', 'Login', 'user', NULL, 'pcmd_cps1', 'Successful login', '127.0.0.1', '2026-10-12 16:27:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (227, 7, 'KLA-CPS Post 1 Commander', 'Login', 'user', NULL, 'pcmd_cps1', 'Successful login', '127.0.0.1', '2026-10-12 16:28:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (228, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '127.0.0.1', '2026-10-12 16:28:24');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (229, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 16:28:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (230, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 16:28:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (231, 1, 'Super Administrator', 'Bulk Import On-Course', 'on_course', 6, 'Import Smoke Course', 'UPF10001 — Inspector Joyce Akello', '127.0.0.1', '2026-10-12 16:28:55');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (232, 7, 'KLA-CPS Post 1 Commander', 'Login', 'user', NULL, 'pcmd_cps1', 'Successful login', '127.0.0.1', '2026-10-12 16:28:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (233, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 16:30:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (234, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 16:31:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (235, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 16:31:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (236, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'direct', NULL, '::1', '2026-10-12 16:50:11');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (237, 1, 'Super Administrator', 'Logout', 'user', NULL, 'Super Administrator', 'Session ended', '::1', '2026-10-12 17:05:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (238, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 17:10:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (245, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 17:10:58');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (246, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 17:11:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (247, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 17:11:55');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (248, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 17:12:29');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (249, 1, 'Super Administrator', 'Add User', 'user', 12, 'Policy Test (zz_policy_ok)', 'Role: Regional Commander', '127.0.0.1', '2026-10-12 17:12:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (250, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 17:13:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (252, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-12 17:15:01');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (254, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'hierarchical', NULL, '127.0.0.1', '2026-10-12 17:15:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (255, 1, 'Super Administrator', 'Changed report submission mode', 'setting', NULL, 'direct', NULL, '127.0.0.1', '2026-10-12 17:15:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (256, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-13 10:43:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (257, 1, 'Super Administrator', 'Edit Personnel', 'employee', 13, 'UPF10013 — AIGP Paul Namukasa', NULL, '::1', '2026-10-13 10:45:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (258, 1, 'Super Administrator', 'Logout', 'user', NULL, 'Super Administrator', 'Session ended', '::1', '2026-10-13 10:59:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (259, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-15 09:49:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (260, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-15 09:49:26');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (261, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-15 09:49:31');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (262, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-15 09:49:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (263, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-15 09:49:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (264, NULL, 'admin', 'Blocked Login', 'user', NULL, 'admin', 'Account locked (too many attempts)', '::1', '2026-10-15 09:50:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (265, NULL, 'admin', 'Blocked Login', 'user', NULL, 'admin', 'Account locked (too many attempts)', '::1', '2026-10-15 09:50:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (266, NULL, 'admin', 'Blocked Login', 'user', NULL, 'admin', 'Account locked (too many attempts)', '::1', '2026-10-15 09:50:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (267, 10, 'Operations Directorate Commander', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '::1', '2026-10-15 09:50:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (268, 10, 'Operations Directorate Commander', 'Logout', 'user', NULL, 'Operations Directorate Commander', 'Session ended', '::1', '2026-10-15 10:01:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (269, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '::1', '2026-10-15 10:01:46');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (270, 11, 'General Duty Unit Commander', 'Logout', 'user', NULL, 'General Duty Unit Commander', 'Session ended', '::1', '2026-10-15 10:07:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (271, NULL, 'admin', 'Blocked Login', 'user', NULL, 'admin', 'Account locked (too many attempts)', '::1', '2026-10-15 10:07:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (272, 5, 'Kampala Central DC', 'Login', 'user', NULL, 'dcmd_kcd', 'Successful login', '::1', '2026-10-15 10:08:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (273, 5, 'Kampala Central DC', 'Logout', 'user', NULL, 'Kampala Central DC', 'Session ended', '::1', '2026-10-15 10:12:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (274, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-15 10:12:55');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (275, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 11:19:57');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (276, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 12:04:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (277, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 12:30:03');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (278, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 12:45:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (279, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 13:05:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (280, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 13:20:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (281, 1, 'Super Administrator', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 13:26:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (282, 1, 'POLICE HEADQUARTER', 'Edit Profile', 'user', 1, 'POLICE HEADQUARTER', 'Self-service profile update', '::1', '2026-10-16 13:26:31');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (283, 1, 'POLICE HEADQUARTER', 'Change Password', 'user', 1, 'POLICE HEADQUARTER', 'Self-service password change', '::1', '2026-10-16 13:27:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (284, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-16 13:27:24');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (285, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-16 13:27:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (286, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-16 13:27:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (287, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 13:27:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (288, 1, 'POLICE HEADQUARTER', 'Edit Profile', 'user', 1, 'POLICE HEADQUARTER', 'Self-service profile update', '::1', '2026-10-16 13:28:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (289, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-16 13:30:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (290, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-16 13:33:26');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (291, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-21 21:42:49');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (292, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-21 21:53:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (293, 10, 'Operations Directorate Commander', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '::1', '2026-10-21 21:53:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (294, 10, 'Directorate of Operation', 'Edit Profile', 'user', 10, 'Directorate of Operation', 'Self-service profile update', '::1', '2026-10-21 21:54:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (295, 10, 'Directorate of Operation', 'Logout', 'user', NULL, 'Directorate of Operation', 'Session ended', '::1', '2026-10-21 21:57:33');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (296, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '::1', '2026-10-21 21:57:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (297, 11, 'General Duty Unit Commander', 'Logout', 'user', NULL, 'General Duty Unit Commander', 'Session ended', '::1', '2026-10-21 21:59:28');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (298, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-21 21:59:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (299, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-21 21:59:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (300, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-21 22:00:47');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (301, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '::1', '2026-10-21 22:00:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (302, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-22 16:04:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (303, 1, 'POLICE HEADQUARTER', 'Changed report submission mode', 'setting', NULL, 'hierarchical', NULL, '::1', '2026-10-22 16:05:03');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (304, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-10-22 16:07:50');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (305, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-22 16:08:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (306, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-22 16:09:26');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (307, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.3-70b-versatile', NULL, '::1', '2026-10-22 16:09:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (308, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.3-70b-versatile', NULL, '::1', '2026-10-22 16:10:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (309, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.3-70b-versatile` does not exist or you do not have access to it.', '::1', '2026-10-22 16:10:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (310, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-22 16:11:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (311, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '127.0.0.1', '2026-10-22 16:11:18');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (312, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: Invalid API Key', '127.0.0.1', '2026-10-22 16:11:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (313, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '::1', '2026-10-22 16:11:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (314, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-10-22 16:12:07');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (315, 6, 'KLA CPS Station Cmd', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: Invalid API Key', '127.0.0.1', '2026-10-22 16:12:08');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (316, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-10-22 16:12:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (317, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-10-22 16:13:08');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (318, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-10-22 16:13:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (319, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-10-22 16:14:00');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (320, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-22 16:17:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (321, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '127.0.0.1', '2026-10-22 16:17:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (322, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'How do I submit the daily strength return?', '127.0.0.1', '2026-10-22 16:17:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (323, 1, 'POLICE HEADQUARTER', 'Cleared the AI assistant API key', 'setting', NULL, 'groq_api_key', NULL, '127.0.0.1', '2026-10-22 16:17:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (324, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-22 16:18:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (325, 1, 'POLICE HEADQUARTER', 'Cleared AI assistant conversation', 'assistant', NULL, 'HRAS Assistant', NULL, '127.0.0.1', '2026-10-22 16:18:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (326, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '127.0.0.1', '2026-10-22 16:18:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (327, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'How do I submit the daily strength return?', '127.0.0.1', '2026-10-22 16:18:46');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (328, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'ping', '127.0.0.1', '2026-10-22 16:18:47');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (329, 1, 'POLICE HEADQUARTER', 'Cleared the AI assistant API key', 'setting', NULL, 'groq_api_key', NULL, '127.0.0.1', '2026-10-22 16:18:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (330, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-10-22 16:19:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (331, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-22 16:21:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (332, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-22 16:22:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (333, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-22 16:24:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (334, 6, 'KLA CPS Station Cmd', 'Login', 'user', NULL, 'scmd_cps', 'Successful login', '127.0.0.1', '2026-10-22 16:24:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (335, 6, 'KLA CPS Station Cmd', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'How do I submit the daily strength return?', '127.0.0.1', '2026-10-22 16:24:57');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (336, 6, 'KLA CPS Station Cmd', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'And how do I approve leave?', '127.0.0.1', '2026-10-22 16:24:58');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (337, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '::1', '2026-10-22 16:25:07');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (338, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '::1', '2026-10-22 16:25:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (339, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'How do I submit the daily status for my unit?', '::1', '2026-10-22 16:25:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (340, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'hello', '::1', '2026-10-22 16:26:08');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (341, 1, 'POLICE HEADQUARTER', 'Cleared AI assistant conversation', 'assistant', NULL, 'HRAS Assistant', NULL, '::1', '2026-10-22 16:26:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (342, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'How do I add a new station to the organisation structure?', '::1', '2026-10-22 16:26:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (343, 1, 'POLICE HEADQUARTER', 'Cleared AI assistant conversation', 'assistant', NULL, 'HRAS Assistant', NULL, '::1', '2026-10-22 16:27:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (344, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'What is a strength return and how do I generate one?', '::1', '2026-10-22 16:27:08');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (345, 1, 'POLICE HEADQUARTER', 'Cleared AI assistant conversation', 'assistant', NULL, 'HRAS Assistant', NULL, '::1', '2026-10-22 16:27:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (346, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-22 22:54:49');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (347, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-22 23:08:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (348, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-22 23:10:01');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (349, 2, 'Kampala RC', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '::1', '2026-10-22 23:10:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (350, 2, 'KAMPALA METROPOLITANT POLICE', 'Edit Profile', 'user', 2, 'KAMPALA METROPOLITANT POLICE', 'Self-service profile update', '::1', '2026-10-22 23:12:49');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (351, 2, 'KAMPALA METROPOLITANT POLICE', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'The AI service could not be reached. Check the server internet connection, then try again.', '::1', '2026-10-22 23:32:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (352, 2, 'KAMPALA METROPOLITANT POLICE', 'Logout', 'user', NULL, 'KAMPALA METROPOLITANT POLICE', 'Session ended', '::1', '2026-10-22 23:33:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (353, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-22 23:34:51');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (354, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '::1', '2026-10-22 23:35:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (355, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'The AI service could not be reached. Check the server internet connection, then try again.', '::1', '2026-10-22 23:36:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (356, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-23 00:04:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (357, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.1-8b-instant` does not exist or you do not have access to it.', '::1', '2026-10-23 00:09:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (358, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.3-70b-versatile', NULL, '::1', '2026-10-23 00:10:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (359, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.3-70b-versatile` does not exist or you do not have access to it.', '::1', '2026-10-23 00:10:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (360, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.3-70b-versatile', NULL, '::1', '2026-10-23 00:11:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (361, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.3-70b-versatile` does not exist or you do not have access to it.', '::1', '2026-10-23 00:11:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (362, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.3-70b-versatile` does not exist or you do not have access to it.', '::1', '2026-10-23 00:17:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (363, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '::1', '2026-10-23 00:18:32');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (364, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.1-8b-instant` does not exist or you do not have access to it.', '::1', '2026-10-23 00:18:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (365, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-23 00:26:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (366, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-23 00:33:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (367, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.1-8b-instant` does not exist or you do not have access to it.', '::1', '2026-10-23 00:33:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (368, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.1-8b-instant` does not exist or you do not have access to it.', '::1', '2026-10-23 00:41:07');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (369, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-23 10:02:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (370, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-23 10:06:28');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (371, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '::1', '2026-10-23 10:06:40');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (372, 2, 'KAMPALA METROPOLITANT POLICE', 'Logout', 'user', NULL, 'KAMPALA METROPOLITANT POLICE', 'Session ended', '::1', '2026-10-23 10:10:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (373, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-23 10:10:29');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (374, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-23 10:43:36');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (375, 1, 'POLICE HEADQUARTER', 'Add Personnel', 'employee', 42, '70000 — ASP OJWANG SAMUEL', 'File/Force No: 70000', '::1', '2026-10-23 10:45:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (376, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-23 11:35:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (377, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-23 17:22:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (378, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-26 11:33:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (379, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-26 12:36:18');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (380, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-26 12:51:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (381, 1, 'POLICE HEADQUARTER', 'Changed report submission mode', 'setting', NULL, 'direct', NULL, '::1', '2026-10-26 12:52:26');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (382, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.1-8b-instant` does not exist or you do not have access to it.', '::1', '2026-10-26 12:53:24');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (383, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-26 13:41:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (384, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-26 13:58:09');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (385, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-26 19:20:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (386, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '127.0.0.1', '2026-10-26 19:52:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (387, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '::1', '2026-10-26 20:27:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (388, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-26 20:36:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (389, 11, 'General Duty Unit Commander', 'Logout', 'user', NULL, 'General Duty Unit Commander', 'Session ended', '::1', '2026-10-26 20:40:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (390, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '::1', '2026-10-26 20:40:29');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (391, 2, 'KAMPALA METROPOLITANT POLICE', 'Logout', 'user', NULL, 'KAMPALA METROPOLITANT POLICE', 'Session ended', '::1', '2026-10-26 20:41:01');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (392, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '::1', '2026-10-26 20:42:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (393, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '::1', '2026-10-26 21:32:49');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (394, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-26 21:53:23');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (395, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-26 21:54:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (396, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-26 21:54:33');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (397, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-26 21:54:51');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (398, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 21:55:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (399, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 21:56:03');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (400, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 21:56:24');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (401, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 21:56:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (402, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 21:57:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (403, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 21:57:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (404, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 21:58:24');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (405, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-26 22:01:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (406, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-26 22:16:23');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (407, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 22:17:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (408, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-26 22:21:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (409, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 22:27:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (410, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 22:28:07');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (411, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-26 22:28:46');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (412, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-26 22:29:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (413, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-26 22:30:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (414, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '127.0.0.1', '2026-10-26 22:31:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (415, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 22:31:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (416, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-10-26 22:32:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (417, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-27 14:49:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (418, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-27 14:54:26');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (419, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '::1', '2026-10-27 14:54:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (420, 10, 'Directorate of Operation', 'Logout', 'user', NULL, 'Directorate of Operation', 'Session ended', '::1', '2026-10-27 14:58:09');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (421, 11, 'General Duty Unit Commander', 'Login', 'user', NULL, 'unit_gd', 'Successful login', '::1', '2026-10-27 14:58:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (422, 11, 'General Duty Unit Commander', 'Logout', 'user', NULL, 'General Duty Unit Commander', 'Session ended', '::1', '2026-10-27 15:10:28');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (423, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-27 15:34:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (424, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-28 10:57:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (425, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'The AI service could not be reached. Check the server internet connection, then try again.', '::1', '2026-10-28 11:49:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (426, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-28 11:59:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (427, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-28 17:44:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (428, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-28 21:00:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (429, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-28 21:00:57');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (430, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-28 21:06:24');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (431, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-29 21:21:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (432, 1, 'POLICE HEADQUARTER', 'Add Directorate', 'directorate', NULL, 'Human Resource Development', NULL, '::1', '2026-10-29 21:23:31');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (433, 1, 'POLICE HEADQUARTER', 'Add Unit', 'unit', NULL, 'SIGNAL', NULL, '::1', '2026-10-29 21:24:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (434, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-29 22:30:28');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (435, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-29 22:31:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (436, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 22:32:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (438, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 22:34:08');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (439, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-29 22:44:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (440, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '::1', '2026-10-29 22:53:53');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (441, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:00:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (442, 1, 'POLICE HEADQUARTER', 'Generated report', 'report', 10, 'Force (HQ)', '29 October 2026', '::1', '2026-10-29 23:00:33');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (443, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:01:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (444, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:01:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (445, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:02:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (446, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:02:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (447, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:03:01');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (448, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:03:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (449, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:03:53');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (450, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:04:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (451, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:06:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (452, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:06:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (453, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:07:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (454, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:07:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (456, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:08:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (458, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-10-29 23:09:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (459, 1, 'POLICE HEADQUARTER', 'Dispatched inbound message', 'communication', 4, 'deployment', 'Directorate of Operation', '::1', '2026-10-29 23:15:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (460, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-29 23:15:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (461, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '::1', '2026-10-29 23:16:12');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (462, 10, 'Directorate of Operation', 'Logout', 'user', NULL, 'Directorate of Operation', 'Session ended', '::1', '2026-10-29 23:31:29');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (463, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-29 23:31:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (464, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-29 23:32:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (465, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-29 23:32:55');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (466, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-30 13:15:40');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (467, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-30 13:52:40');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (469, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-30 13:57:57');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (470, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '::1', '2026-10-30 14:33:51');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (471, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-30 14:34:00');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (474, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-30 14:55:49');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (478, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-30 15:45:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (479, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 30, 'UPF10030 — IGP Grace Opio', NULL, '::1', '2026-10-30 15:47:09');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (480, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 9, 'UPF10030 — IGP Grace Opio', '+256781068086', '::1', '2026-10-30 15:49:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (481, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 7, 'UPF10007 — DIGP David Kato', NULL, '::1', '2026-10-30 16:17:12');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (482, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 10, 'UPF10007 — DIGP David Kato', '+256702687751', '::1', '2026-10-30 16:18:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (483, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-30 17:02:32');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (484, 1, 'POLICE HEADQUARTER', 'Personnel phone number validated and normalized', 'employee', 7, 'UPF10007 — David Kato', NULL, '::1', '2026-10-30 17:03:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (485, 1, 'POLICE HEADQUARTER', 'Personnel phone number validated and normalized', 'employee', 42, '70000 — OJWANG SAMUEL', NULL, '::1', '2026-10-30 17:06:24');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (486, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 11, '70000 — ASP OJWANG SAMUEL', '+256781068068', '::1', '2026-10-30 17:19:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (487, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-30 17:32:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (488, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 16:31:02');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (489, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 17:23:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (490, 1, 'POLICE HEADQUARTER', 'Add User', 'user', 17, 'Human Resource Development (HRD)', 'Created from directorate view', '::1', '2026-10-31 17:26:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (491, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-31 17:26:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (492, 17, 'Human Resource Development', 'Login', 'user', NULL, 'HRD', 'Successful login', '::1', '2026-10-31 17:26:53');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (493, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 17:47:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (494, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 12, 'UPF10030 — IGP Grace Opio', '+256781068086', '::1', '2026-10-31 17:49:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (495, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 30, 'UPF10030 — IGP Grace Opio', NULL, '::1', '2026-10-31 17:51:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (496, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 13, 'UPF10007 — DIGP David Kato', '+256702687751', '::1', '2026-10-31 17:53:00');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (497, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 18:07:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (498, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-10-31 18:13:29');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (499, NULL, 'QA Admin', 'Login', 'user', NULL, 'qa_admin', 'Successful login', '127.0.0.1', '2026-10-31 18:14:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (500, NULL, 'QA Admin', 'Login', 'user', NULL, 'qa_admin', 'Successful login', '127.0.0.1', '2026-10-31 18:15:33');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (501, NULL, 'QA Admin', 'Add User', 'user', 19, 'QA Signal Incharge (qa_signal)', 'Role: Signaler Incharge', '127.0.0.1', '2026-10-31 18:15:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (502, NULL, 'QA Admin', 'Logout', 'user', NULL, 'QA Admin', 'Session ended', '127.0.0.1', '2026-10-31 18:15:38');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (503, NULL, 'QA Signal Incharge', 'Login', 'user', NULL, 'qa_signal', 'Successful login', '127.0.0.1', '2026-10-31 18:15:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (504, NULL, 'QA Signal Incharge', 'Dispatched inbound message', 'communication', 5, 'QA scope test', 'Kampala Metropolitan Region', '127.0.0.1', '2026-10-31 18:15:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (505, NULL, 'QA Admin', 'Login', 'user', NULL, 'qa_admin', 'Successful login', '127.0.0.1', '2026-10-31 18:16:58');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (506, NULL, 'QA Admin', 'Add User', 'user', 20, 'QA Signal Incharge (qa_signal)', 'Role: Signaler Incharge', '127.0.0.1', '2026-10-31 18:17:02');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (507, NULL, 'QA Admin', 'Logout', 'user', NULL, 'QA Admin', 'Session ended', '127.0.0.1', '2026-10-31 18:17:03');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (508, NULL, 'QA Signal Incharge', 'Login', 'user', NULL, 'qa_signal', 'Successful login', '127.0.0.1', '2026-10-31 18:17:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (509, NULL, 'QA Signal Incharge', 'Dispatched inbound message', 'communication', 6, 'QA scope test', 'Kampala Metropolitan Region', '127.0.0.1', '2026-10-31 18:17:08');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (510, NULL, 'QA Signal Incharge', 'Login', 'user', NULL, 'qa_signal', 'Successful login', '127.0.0.1', '2026-10-31 18:20:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (511, NULL, 'QA Signal Incharge', 'Login', 'user', NULL, 'qa_signal', 'Successful login', '127.0.0.1', '2026-10-31 18:20:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (512, NULL, 'QA Unit Signal', 'Login', 'user', NULL, 'qa_signal', 'Successful login', '127.0.0.1', '2026-10-31 18:21:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (513, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 18:27:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (514, 1, 'POLICE HEADQUARTER', 'Add User', 'user', 22, 'Signaler (signal)', 'Role: Signaler Incharge', '::1', '2026-10-31 18:28:51');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (515, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-31 18:28:58');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (516, 22, 'Signaler', 'Login', 'user', NULL, 'signal', 'Successful login', '::1', '2026-10-31 18:29:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (517, 22, 'Signaler', 'Logout', 'user', NULL, 'Signaler', 'Session ended', '::1', '2026-10-31 18:33:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (518, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '::1', '2026-10-31 18:34:09');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (519, 10, 'Directorate of Operation', 'Generated report', 'report', 11, 'Operations', '31 October 2026', '::1', '2026-10-31 18:37:28');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (520, 10, 'Directorate of Operation', 'Generated report', 'report', 12, 'Operations', '31 October 2026', '::1', '2026-10-31 18:37:47');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (521, 10, 'Directorate of Operation', 'Logout', 'user', NULL, 'Directorate of Operation', 'Session ended', '::1', '2026-10-31 18:38:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (522, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 18:38:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (523, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-31 18:39:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (524, 10, 'Directorate of Operation', 'Login', 'user', NULL, 'dir_ops', 'Successful login', '::1', '2026-10-31 18:39:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (525, 10, 'Directorate of Operation', 'Logout', 'user', NULL, 'Directorate of Operation', 'Session ended', '::1', '2026-10-31 18:40:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (526, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 18:40:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (527, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 13, 'UPF10013 — AIGP Paul Namukasa', NULL, '::1', '2026-10-31 18:42:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (528, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 14, 'UPF10013 — AIGP Paul Namukasa', '+256702687751', '::1', '2026-10-31 18:43:24');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (529, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 19:24:47');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (530, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 15, 'UPF10030 — IGP Grace Opio', '+256702687751', '::1', '2026-10-31 19:26:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (531, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 16, 'UPF10030 — IGP Grace Opio', '+256702687751', '::1', '2026-10-31 19:41:08');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (532, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 17, 'UPF10030 — IGP Grace Opio', '+256702687751', '::1', '2026-10-31 19:43:50');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (533, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 20:02:31');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (534, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 20:23:41');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (535, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-31 20:25:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (536, NULL, 'HRA', 'Failed Login', 'user', NULL, 'HRA', 'Invalid credentials', '::1', '2026-10-31 20:25:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (537, 17, 'Human Resource Development', 'Login', 'user', NULL, 'HRD', 'Successful login', '::1', '2026-10-31 20:26:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (538, 17, 'Human Resource Development', 'Logout', 'user', NULL, 'Human Resource Development', 'Session ended', '::1', '2026-10-31 20:27:44');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (539, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 20:27:55');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (540, 1, 'POLICE HEADQUARTER', 'Add User', 'user', 23, 'Human Resource Administration (HRA)', 'Role: Directorate Commander', '::1', '2026-10-31 20:30:00');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (541, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-31 20:30:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (542, 23, 'Human Resource Administration', 'Login', 'user', NULL, 'HRA', 'Successful login', '::1', '2026-10-31 20:30:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (543, 23, 'Human Resource Administration', 'Logout', 'user', NULL, 'Human Resource Administration', 'Session ended', '::1', '2026-10-31 20:33:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (544, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 20:33:12');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (545, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-10-31 20:34:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (546, 22, 'Signaler', 'Login', 'user', NULL, 'signal', 'Successful login', '::1', '2026-10-31 20:34:36');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (547, 22, 'Signaler', 'Logout', 'user', NULL, 'Signaler', 'Session ended', '::1', '2026-10-31 20:35:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (548, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 20:35:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (549, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.1-8b-instant', NULL, '::1', '2026-10-31 20:36:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (550, 1, 'POLICE HEADQUARTER', 'AI assistant error', 'assistant', NULL, 'HRAS Assistant', 'AI service error: The model `llama-3.1-8b-instant` does not exist or you do not have access to it.', '::1', '2026-10-31 20:37:09');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (551, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'hello', '::1', '2026-10-31 20:42:23');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (552, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 20:58:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (553, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'i want a leave', '::1', '2026-10-31 21:10:57');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (554, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'change password', '::1', '2026-10-31 21:11:14');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (555, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-10-31 21:13:29');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (556, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-11-01 17:43:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (557, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-11-01 17:44:36');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (558, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-11-01 17:45:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (559, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-11-01 17:45:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (560, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 17:46:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (561, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 17:47:33');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (562, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-11-01 18:03:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (563, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-11-01 18:04:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (564, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 18:08:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (565, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-11-01 18:27:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (569, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 18:29:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (578, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 18:57:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (579, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'course', '::1', '2026-11-01 19:20:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (580, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'enroll officers in a course', '::1', '2026-11-01 19:20:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (581, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'report', '::1', '2026-11-01 19:21:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (582, 1, 'POLICE HEADQUARTER', 'Generated report', 'report', 14, 'Force (HQ)', '1 November 2026', '::1', '2026-11-01 19:32:46');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (583, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 20:11:56');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (584, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 16, 'UPF10016 — PC Samuel Wasswa', NULL, '::1', '2026-11-01 20:21:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (585, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 21, 'UPF10021 — CIVILIAN Robert Opio', NULL, '::1', '2026-11-01 20:22:08');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (586, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 21, 'UPF10021 — S/SGT Robert Opio', NULL, '::1', '2026-11-01 20:22:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (587, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 20:59:19');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (588, 1, 'POLICE HEADQUARTER', 'Add Directorate', 'directorate', NULL, 'Human Resource Management', NULL, '::1', '2026-11-01 21:04:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (589, 1, 'POLICE HEADQUARTER', 'Add User', 'user', 25, 'Human Resource Management (HRM)', 'Created from directorate view', '::1', '2026-11-01 21:06:01');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (590, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-11-01 21:06:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (591, 25, 'Human Resource Management', 'Login', 'user', NULL, 'HRM', 'Successful login', '::1', '2026-11-01 21:06:20');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (592, 25, 'Human Resource Management', 'Logout', 'user', NULL, 'Human Resource Management', 'Session ended', '::1', '2026-11-01 21:07:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (593, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 21:07:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (594, 1, 'POLICE HEADQUARTER', 'Add User', 'user', 26, 'HRM Signaler (signal_hrm)', 'Role: Signaler Incharge', '::1', '2026-11-01 21:12:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (595, 1, 'POLICE HEADQUARTER', 'Logout', 'user', NULL, 'POLICE HEADQUARTER', 'Session ended', '::1', '2026-11-01 21:12:55');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (596, 26, 'HRM Signaler', 'Login', 'user', NULL, 'signal_hrm', 'Successful login', '::1', '2026-11-01 21:13:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (597, 26, 'HRM Signaler', 'Logout', 'user', NULL, 'HRM Signaler', 'Session ended', '::1', '2026-11-01 21:18:12');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (598, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 21:18:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (599, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 21:19:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (600, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'courses', '::1', '2026-11-01 21:25:52');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (601, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-01 21:30:11');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (602, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'how to get a leave', '::1', '2026-11-01 21:36:40');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (603, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'communication', '::1', '2026-11-01 21:37:51');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (604, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-02 16:08:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (605, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-02 16:54:11');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (606, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 23, 'UPF10023 — SCP Agnes Kintu', NULL, '::1', '2026-11-02 16:58:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (607, 1, 'POLICE HEADQUARTER', 'Sent SMS communication', 'communication', 3, 'SMS INTEGRATION TRIALS', 'UPF10023 — SCP Agnes Kintu', '::1', '2026-11-02 16:59:06');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (608, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-02 17:26:26');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (609, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-11-02 18:08:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (610, NULL, 'admin', 'Failed Login', 'user', NULL, 'admin', 'Invalid credentials', '127.0.0.1', '2026-11-02 18:09:27');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (611, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-11-02 18:10:07');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (612, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-11-02 18:10:18');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (613, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-11-02 18:10:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (614, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-11-02 18:11:43');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (615, 1, 'POLICE HEADQUARTER', 'Cleared the AI assistant API key', 'setting', NULL, 'groq_api_key', NULL, '127.0.0.1', '2026-11-02 18:11:54');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (616, 1, 'POLICE HEADQUARTER', 'Updated AI assistant settings', 'setting', NULL, 'groq_model=llama-3.3-70b-versatile', NULL, '127.0.0.1', '2026-11-02 18:15:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (617, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'i want leave', '127.0.0.1', '2026-11-02 18:15:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (618, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-11-02 18:20:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (619, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-11-02 18:21:33');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (620, 2, 'KAMPALA METROPOLITANT POLICE', 'Login', 'user', NULL, 'rcmd_kla', 'Successful login', '127.0.0.1', '2026-11-02 18:23:23');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (621, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-11-02 18:34:42');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (622, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '127.0.0.1', '2026-11-02 20:19:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (623, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'change password', '127.0.0.1', '2026-11-02 20:21:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (624, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=10', NULL, '127.0.0.1', '2026-11-02 20:24:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (625, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=10', NULL, '127.0.0.1', '2026-11-02 20:25:11');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (626, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '127.0.0.1', '2026-11-02 20:26:04');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (627, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '127.0.0.1', '2026-11-02 20:28:18');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (628, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-03 12:58:36');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (629, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '::1', '2026-11-03 13:11:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (630, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-05 22:22:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (631, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '::1', '2026-11-05 22:22:48');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (632, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 17, 'UPF10030 — IGP Grace Opio', '+256702687751', '::1', '2026-11-05 22:27:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (633, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 19, 'UPF10030 — IGP Grace Opio', '+256702687751', '::1', '2026-11-05 22:29:30');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (634, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-12 21:22:17');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (635, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '::1', '2026-11-12 21:23:28');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (636, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-13 12:58:28');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (637, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 20, 'UPF10030 — IGP Grace Opio', '+256702687751', '::1', '2026-11-13 13:01:05');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (638, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-14 16:17:45');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (639, 1, 'POLICE HEADQUARTER', 'Remove Personnel', 'employee', 42, '70000 — ASP OJWANG SAMUEL', NULL, '::1', '2026-11-14 16:38:32');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (641, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-14 16:54:59');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (642, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-14 17:15:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (643, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-14 17:47:40');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (644, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '::1', '2026-11-14 17:48:01');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (645, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-14 18:51:35');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (646, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-15 20:10:02');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (647, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '::1', '2026-11-15 20:10:37');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (648, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-16 16:07:34');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (649, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '::1', '2026-11-16 16:13:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (650, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'i want a leave', '::1', '2026-11-16 16:28:46');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (651, 1, 'POLICE HEADQUARTER', 'Add Personnel', 'employee', 44, 'A/0001 — AIP Andama', 'File/Force No: A/0001', '::1', '2026-11-16 16:35:22');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (652, 1, 'POLICE HEADQUARTER', 'Leave approved SMS failed', 'leave', 22, '69488 — PC OJWANG SAMUEL', 'no phone — No phone number on record.', '::1', '2026-11-16 16:36:25');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (653, 1, 'POLICE HEADQUARTER', 'Edit Personnel', 'employee', 38, '69488 — PC OJWANG SAMUEL', NULL, '::1', '2026-11-16 16:37:23');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (654, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 22, '69488 — PC OJWANG SAMUEL', '+256781068086', '::1', '2026-11-16 16:38:16');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (655, 1, 'POLICE HEADQUARTER', 'Login', 'user', NULL, 'admin', 'Successful login', '::1', '2026-11-16 17:03:15');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (656, 1, 'POLICE HEADQUARTER', 'Sent SMS communication', 'communication', 4, 'TRIAL', '69488 — PC OJWANG SAMUEL', '::1', '2026-11-16 17:07:13');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (657, 1, 'POLICE HEADQUARTER', 'Leave approved SMS failed', 'leave', 23, 'A/0001 — AIP Andama', '+256978662348 — SMS delivery failed: Sent to 0/1 Total Cost: 0', '::1', '2026-11-16 17:10:07');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (658, 1, 'POLICE HEADQUARTER', 'Leave approved SMS sent', 'leave', 22, '69488 — PC OJWANG SAMUEL', '+256781068086', '::1', '2026-11-16 17:12:10');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (659, 1, 'POLICE HEADQUARTER', 'Updated dashboard slideshow settings', 'setting', NULL, 'interval=5', NULL, '::1', '2026-11-16 17:13:39');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (660, 1, 'POLICE HEADQUARTER', 'Asked the AI assistant', 'assistant', NULL, 'HRAS Assistant', 'i want to get a leave', '::1', '2026-11-16 17:15:21');
INSERT IGNORE INTO `activity_log` (`id`, `user_id`, `user_name`, `action`, `entity_type`, `entity_id`, `entity_label`, `details`, `ip_address`, `created_at`) VALUES (661, 1, 'POLICE HEADQUARTER', 'Dispatched inbound message', 'communication', 7, 'operational meassage', 'All personnel', '::1', '2026-11-16 17:28:19');

-- settings: 22 row(s)
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('smtp_host', '');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('smtp_port', '587');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('smtp_user', '');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('smtp_from_email', '');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('smtp_from_name', '');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('smtp_encryption', 'tls');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('report_submission_mode', 'direct');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('sms_infobip_base_url', 'https://d84exl.api.infobip.com');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('sms_username', '');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('sms_api_secret', 'e957b94199235176448400e3297fff15');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('groq_model', 'llama-3.3-70b-versatile');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('groq_api_key', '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');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('assistant_enabled', '1');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('sms_provider', 'yoola');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('sms_api_key', '123d7j1RPKZD8KAg9Nx320X1DjWyH1iNfyA47SZil1911Xf9vvALfQC54w1t9u91');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('sms_sender_id', 'YoolaSMS');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('slideshow_enabled', '1');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('slideshow_autoplay', '1');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('slideshow_interval', '5');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('slideshow_slide_overview', '1');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('slideshow_slide_distribution', '1');
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('slideshow_slide_breakdown', '1');

-- assistant_messages: 62 row(s)
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (52, 6, 'user', 'How do I submit the daily strength return?', NULL, '2026-10-22 16:24:57');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (53, 6, 'assistant', '### How to submit the daily status\n\n1. Open **Daily Status** from the sidebar.\n2. Pick today''s date and press *Load Unit*.\n3. Press **Save** before the deadline.\n\n> Strength percentages are calculated automatically.', 'llama-3.1-8b-instant', '2026-10-22 16:24:57');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (54, 6, 'user', 'And how do I approve leave?', NULL, '2026-10-22 16:24:58');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (55, 6, 'assistant', '### How to submit the daily status\n\n1. Open **Daily Status** from the sidebar.\n2. Pick today''s date and press *Load Unit*.\n3. Press **Save** before the deadline.\n\n> Strength percentages are calculated automatically.', 'llama-3.1-8b-instant', '2026-10-22 16:24:58');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (64, 2, 'user', 'leave', NULL, '2026-10-22 23:32:42');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (65, 1, 'user', 'hello', NULL, '2026-10-22 23:36:14');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (66, 1, 'user', 'how do i apply for leave', NULL, '2026-10-23 00:09:56');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (67, 1, 'user', 'hello', NULL, '2026-10-23 00:10:47');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (68, 1, 'user', 'hello', NULL, '2026-10-23 00:11:29');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (69, 1, 'user', 'hello', NULL, '2026-10-23 00:17:58');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (70, 1, 'user', 'hello', NULL, '2026-10-23 00:18:40');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (71, 1, 'user', 'hello', NULL, '2026-10-23 00:33:58');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (72, 1, 'user', 'hello', NULL, '2026-10-23 00:41:04');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (73, 1, 'user', 'hello', NULL, '2026-10-26 12:53:19');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (74, 1, 'user', 'hello', NULL, '2026-10-28 11:49:34');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (75, 1, 'user', 'heloo', NULL, '2026-10-31 20:37:06');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (76, 1, 'user', 'hello', NULL, '2026-10-31 20:42:18');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (77, 1, 'assistant', 'To apply for leave in UPF‑HRAS:\n\n1. Log in to the system.  \n2. From the sidebar, click **Leave Management**.  \n3. Click **New Leave Request** (or “Add Leave”).  \n4. Fill in:\n   * **Officer** – select your name or force number.  \n   * **Leave type** – e.g. Annual, Sick, Training.  \n   * **Start date** and **End date** – ensure the dates don’t overlap existing leave.  \n   * **Reason/Notes** – brief description.  \n5. Click **Submit**.  \n6. The request will appear in the pending list for your immediate commander to review.  \n7. You will receive an in‑system notification and an email/SMS when the request is approved or rejected.\n\nIf you need to check your leave balance first, open **Leave Management** → **Leave Balance** (or look under the officer’s profile).  \n\nWould you like help with any other part of the process?', 'openai/gpt-oss-20b', '2026-10-31 20:42:23');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (78, 1, 'user', 'hello', NULL, '2026-10-31 21:10:34');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (79, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-10-31 21:10:34');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (80, 1, 'user', 'hi', NULL, '2026-10-31 21:10:40');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (81, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-10-31 21:10:40');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (82, 1, 'user', 'i want a leave', NULL, '2026-10-31 21:10:50');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (83, 1, 'assistant', 'To apply for leave in UPF‑HRAS:\n\n1. Log in to the system.  \n2. From the sidebar, click **Leave Management**.  \n3. Click **New Leave Request**.  \n4. Enter:\n   * **Officer** – your name/force number.  \n   * **Leave type** (Annual, Sick, Training, etc.).  \n   * **Start date** and **End date** – ensure no overlap with existing leave.  \n   * **Reason/Notes** – brief description.  \n5. Click **Submit**.  \n6. The request will appear in the pending list for your commander to review.  \n7. You’ll receive an in‑system notification and an email/SMS when the request is approved or rejected.  \n\nIf you want to check your remaining leave balance first, open **Leave Management** → **Leave Balance** (or view it in your profile).', 'openai/gpt-oss-20b', '2026-10-31 21:10:57');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (84, 1, 'user', 'change password', NULL, '2026-10-31 21:11:10');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (85, 1, 'assistant', 'To change your password in UPF‑HRAS:\n\n1. Log in to the system.  \n2. Click your name or profile icon in the top‑right corner.  \n3. Select **Profile** from the dropdown.  \n4. On the Profile page, click **Change Password**.  \n5. Enter your **current password**, then type the **new password** twice.  \n6. Click **Save** (or **Update**).  \n\nYour password will be updated immediately. If you encounter any error, let your administrator know.', 'openai/gpt-oss-20b', '2026-10-31 21:11:14');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (86, 1, 'user', 'hi', NULL, '2026-11-01 18:57:57');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (87, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-11-01 18:57:57');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (88, 1, 'user', 'course', NULL, '2026-11-01 19:20:20');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (89, 1, 'assistant', 'Could you let me know what you’d like to do with courses? For example, view existing courses, add a new course, assign it to officers, or enroll officers in a course?', 'openai/gpt-oss-20b', '2026-11-01 19:20:25');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (90, 1, 'user', 'enroll officers in a course', NULL, '2026-11-01 19:20:56');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (91, 1, 'assistant', '**Enroll officers in a course**\n\n1. Log in to UPF‑HRAS.  \n2. From the sidebar, click **Courses / Training**.  \n3. Open the course you want to enroll officers in (click its title).  \n4. Click **Add Officers** (or **Enroll Officers**).  \n5. In the search box, type the officer’s name or force number; select the officer(s) from the list.  \n6. Confirm the selection and click **Enroll**.  \n7. The officers will now appear in the course’s enrolment list and will receive a notification.  \n\nIf you need to enroll multiple officers at once, use the bulk‑enrol option (if available) or repeat the steps for each officer.', 'openai/gpt-oss-20b', '2026-11-01 19:20:59');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (92, 1, 'user', 'report', NULL, '2026-11-01 19:21:42');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (93, 1, 'assistant', 'Which report would you like to generate? (e.g., daily strength return, leave summary, AWOL list, etc.)', 'openai/gpt-oss-20b', '2026-11-01 19:21:45');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (94, 1, 'user', 'courses', NULL, '2026-11-01 21:25:40');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (95, 1, 'assistant', '**Generate a Courses Report**\n\n1. Log in to UPF‑HRAS.  \n2. From the sidebar, click **Reports**.  \n3. In the Reports list, select **Courses / Training Report** (or similar title).  \n4. Set the filter criteria:\n   * **Course name** or **Course ID** (optional).  \n   * **Date range** – start and end dates for the period you want to review.  \n   * **Status** – e.g., Scheduled, Ongoing, Completed.  \n5. Click **Generate** (or **Run Report**).  \n6. The report will display:\n   * Course details (title, dates, instructor).  \n   * List of enrolled officers with their status.  \n   * Attendance and completion rates.  \n7. Export the report by clicking **Export** and choosing CSV, PDF, or Excel.  \n\nIf you need a different view (e.g., enrolment by region or by officer rank), adjust the filters before generating.', 'openai/gpt-oss-20b', '2026-11-01 21:25:52');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (96, 1, 'user', 'hi', NULL, '2026-11-01 21:36:13');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (97, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-11-01 21:36:13');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (98, 1, 'user', 'hello', NULL, '2026-11-01 21:36:19');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (99, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-11-01 21:36:19');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (100, 1, 'user', 'how to get a leave', NULL, '2026-11-01 21:36:35');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (101, 1, 'assistant', '**Requesting Leave**\n\n1. Log in to UPF‑HRAS.  \n2. From the sidebar, click **Leave Management**.  \n3. Click **Submit Leave Request** (or **New Leave**).  \n4. Fill in the form:\n   * **Leave type** (e.g., Annual, Sick, Training).  \n   * **Start date** and **End date**.  \n   * **Reason** (brief note).  \n5. Click **Submit**.  \n6. The request will appear as **Pending** in the system.  \n7. Your immediate superior (the commander who has authority over your scope) will receive a notification and can approve or reject the request.  \n8. Once approved, the leave dates will automatically adjust your daily status and leave balance.  \n\nIf you need to check your leave balance, open **Leave Management** and view the **Leave Balance** tab.', 'openai/gpt-oss-20b', '2026-11-01 21:36:40');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (102, 1, 'user', 'communication', NULL, '2026-11-01 21:36:59');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (103, 1, 'assistant', 'Could you clarify what you’d like to do with communications? For example, send a message, view received messages, or manage notifications?', 'openai/gpt-oss-20b', '2026-11-01 21:37:51');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (104, 1, 'user', 'hello', NULL, '2026-11-02 18:15:42');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (105, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-11-02 18:15:42');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (106, 1, 'user', 'i want leave', NULL, '2026-11-02 18:15:54');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (107, 1, 'assistant', '**Request a Leave**\n\n1. Log in to UPF‑HRAS.  \n2. Click **Leave Management** from the sidebar.  \n3. Press **Submit Leave Request** (or **New Leave**).  \n4. Enter:\n   * Leave type (Annual, Sick, etc.)  \n   * Start and end dates  \n   * Reason (brief note)  \n5. Click **Submit**.  \n6. Your request will appear as **Pending**; your commander will review and approve/reject it.  \n7. Once approved, the system updates your daily status and leave balance automatically.  \n\nTo view your remaining leave, open **Leave Management** and check the **Leave Balance** tab.', 'openai/gpt-oss-20b', '2026-11-02 18:15:59');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (108, 1, 'user', 'hi', NULL, '2026-11-02 20:20:40');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (109, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-11-02 20:20:40');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (110, 1, 'user', 'change password', NULL, '2026-11-02 20:21:09');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (111, 1, 'assistant', '**Changing Your Password**\n\n1. Log in to UPF‑HRAS.  \n2. Click your name or profile icon in the top‑right corner.  \n3. Select **Profile**.  \n4. In the Profile screen, click **Change Password**.  \n5. Enter your current password, then the new password twice.  \n6. Click **Save**.  \n\nYour password is now updated. If you encounter any issues, contact your administrator.', 'openai/gpt-oss-20b', '2026-11-02 20:21:13');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (112, 1, 'user', 'hello', NULL, '2026-11-14 16:28:20');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (113, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-11-14 16:28:20');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (114, 1, 'user', 'hello', NULL, '2026-11-16 16:28:31');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (115, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-11-16 16:28:31');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (116, 1, 'user', 'i want a leave', NULL, '2026-11-16 16:28:41');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (117, 1, 'assistant', '**Request a Leave**\n\n1. Log in to UPF‑HRAS.  \n2. From the sidebar, click **Leave Management**.  \n3. Press **Submit Leave Request** (or **New Leave**).  \n4. Fill in:\n   * **Leave type** (e.g., Annual, Sick, etc.)  \n   * **Start date** and **End date**  \n   * **Reason** (brief note)  \n5. Click **Submit**.  \n\nYour request will appear as **Pending**. The commander with authority over your scope will review it and approve or reject it. Once approved, the system updates your daily status and leave balance automatically.  \n\nTo check your remaining leave balance, open **Leave Management** and view the **Leave Balance** tab.', 'openai/gpt-oss-20b', '2026-11-16 16:28:46');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (118, 1, 'user', 'hello', NULL, '2026-11-16 17:15:00');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (119, 1, 'assistant', 'Hello! How may I help you?', NULL, '2026-11-16 17:15:00');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (120, 1, 'user', 'i want to get a leave', NULL, '2026-11-16 17:15:16');
INSERT IGNORE INTO `assistant_messages` (`id`, `user_id`, `role`, `content`, `model`, `created_at`) VALUES (121, 1, 'assistant', '**Request a Leave**\n\n1. Log in to UPF‑HRAS.  \n2. From the sidebar, click **Leave Management**.  \n3. Press **Submit Leave Request** (or **New Leave**).  \n4. Enter:\n   * **Leave type** (e.g., Annual, Sick, etc.)  \n   * **Start date** and **End date**  \n   * **Reason** (brief note)  \n5. Click **Submit**.  \n\nYour request will appear as **Pending**. The commander with authority over your scope will review it and approve or reject it. Once approved, the system updates your daily status and leave balance automatically.  \n\nTo view your remaining leave balance, open **Leave Management** and check the **Leave Balance** tab.', 'openai/gpt-oss-20b', '2026-11-16 17:15:21');

UPDATE `on_courses` SET `intake` = 'Legacy' WHERE `intake` IS NULL OR CHAR_LENGTH(TRIM(`intake`)) = 0;

INSERT IGNORE INTO `schema_migrations` (`version`) VALUES (23);

DELIMITER //
CREATE TRIGGER trg_on_courses_intake_insert BEFORE INSERT ON on_courses
FOR EACH ROW BEGIN
    IF NEW.intake IS NULL OR CHAR_LENGTH(TRIM(NEW.intake)) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Course intake is required';
    END IF;
END//
CREATE TRIGGER trg_on_courses_intake_update BEFORE UPDATE ON on_courses
FOR EACH ROW BEGIN
    IF NEW.intake IS NULL OR CHAR_LENGTH(TRIM(NEW.intake)) = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Course intake is required';
    END IF;
END//
DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;
