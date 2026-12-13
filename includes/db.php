<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

/**
 * MySQL / MariaDB database layer.
 *
 * The final schema (previously spread across SQLite migrations v1–v23) is
 * declared once in schema_statements(). Every request creates missing tables
 * idempotently; schema_migrations records the logical schema version.
 *
 * To move an existing data/mdd.sqlite into MySQL, run:
 *   php tools/import_sqlite.php
 */
const HRAS_SCHEMA_VERSION = 25;

function db_connect(): PDO {
    $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Emulated prepares are the most compatible setting across the MySQL
        // and MariaDB versions bundled with XAMPP (notably INTERVAL ? MINUTE).
        // LIMIT/OFFSET are always interpolated as validated integers instead.
        PDO::ATTR_EMULATE_PREPARES   => true,
    ]);
    return $pdo;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = db_connect();
        init_schema($pdo);
        migrate($pdo);
        ensure_triggers($pdo);
    }
    return $pdo;
}

/* ─── Schema ───────────────────────────────────────────────────────────── */

/**
 * Final MySQL schema. Kept as one list so a fresh XAMPP install and the SQLite
 * importer always build exactly the same structure.
 *
 * @return string[]
 */
function schema_statements(): array {
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        /* ── Geographic / functional hierarchy ── */
        "CREATE TABLE IF NOT EXISTS regions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            code VARCHAR(191) NOT NULL,
            location VARCHAR(255) NULL,
            UNIQUE KEY uq_regions_name (name),
            UNIQUE KEY uq_regions_code (code)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS divisions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            region_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            code VARCHAR(191) NOT NULL,
            UNIQUE KEY uq_divisions_code (code),
            KEY idx_divisions_region (region_id),
            CONSTRAINT fk_divisions_region FOREIGN KEY (region_id) REFERENCES regions(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS stations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            division_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            code VARCHAR(191) NOT NULL,
            UNIQUE KEY uq_stations_code (code),
            KEY idx_stations_division (division_id),
            CONSTRAINT fk_stations_division FOREIGN KEY (division_id) REFERENCES divisions(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS posts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            station_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            code VARCHAR(191) NOT NULL,
            UNIQUE KEY uq_posts_code (code),
            KEY idx_posts_station (station_id),
            CONSTRAINT fk_posts_station FOREIGN KEY (station_id) REFERENCES stations(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS directorates (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            code VARCHAR(191) NOT NULL,
            description TEXT NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_directorates_name (name),
            UNIQUE KEY uq_directorates_code (code)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS units (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            directorate_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            code VARCHAR(191) NOT NULL,
            description TEXT NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_units_code (code),
            KEY idx_units_directorate (directorate_id),
            CONSTRAINT fk_units_directorate FOREIGN KEY (directorate_id) REFERENCES directorates(id)
        ) $engine",

        /* ── Identity & personnel ── */
        "CREATE TABLE IF NOT EXISTS users (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS employees (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS daily_status (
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
        ) $engine",

        /* ── Reports ── */
        "CREATE TABLE IF NOT EXISTS reports (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS report_actions (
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
        ) $engine",

        /* ── Leave ── */
        "CREATE TABLE IF NOT EXISTS leave_requests (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS leave_types (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            min_role VARCHAR(64) NOT NULL DEFAULT 'station_commander',
            active TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_leave_types_name (name)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS leave_extensions (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS leave_adjustments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            days INT NOT NULL,
            reason TEXT NOT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_leave_adjustments_employee (employee_id),
            CONSTRAINT fk_leave_adjustments_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
            CONSTRAINT fk_leave_adjustments_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS leave_sms_log (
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
        ) $engine",

        /* ── Movements & assignments ── */
        "CREATE TABLE IF NOT EXISTS responsibilities (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            description TEXT NULL,
            active TINYINT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_responsibilities_name (name),
            CONSTRAINT fk_responsibilities_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS transfers (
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
            responsibility_id INT UNSIGNED NULL,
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
            awol_at DATETIME NULL,
            awol_reason VARCHAR(255) NULL,
            movement_type VARCHAR(32) NOT NULL DEFAULT 'transfer',
            KEY idx_transfers_employee (employee_id),
            KEY idx_transfers_status (status),
            KEY idx_transfers_responsibility (responsibility_id),
            KEY idx_transfers_reporting (status, report_status, movement_type),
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
            CONSTRAINT fk_transfers_responsibility FOREIGN KEY (responsibility_id) REFERENCES responsibilities(id),
            CONSTRAINT fk_transfers_requester FOREIGN KEY (requested_by) REFERENCES users(id),
            CONSTRAINT fk_transfers_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
            CONSTRAINT fk_transfers_executor FOREIGN KEY (executed_by) REFERENCES users(id),
            CONSTRAINT fk_transfers_reporter FOREIGN KEY (reported_by) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS special_assignments (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS on_courses (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS discipline_cases (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS undeployments (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS courses (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            nature VARCHAR(64) NOT NULL DEFAULT 'Professional',
            duration_days INT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_courses_name (name),
            CONSTRAINT fk_courses_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS training_schools (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            place VARCHAR(255) NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_training_schools_name (name),
            CONSTRAINT fk_training_schools_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) $engine",

        /* ── Notifications, messaging & audit ── */
        "CREATE TABLE IF NOT EXISTS notifications (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS notification_reads (
            notification_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            read_at DATETIME NOT NULL,
            PRIMARY KEY (notification_id, user_id),
            CONSTRAINT fk_notification_reads_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS notification_deletions (
            notification_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            deleted_at DATETIME NOT NULL,
            PRIMARY KEY (notification_id, user_id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS communications (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS comm_messages (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS comm_attachments (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS comm_reads (
            message_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            read_at DATETIME NOT NULL,
            PRIMARY KEY (message_id, user_id),
            CONSTRAINT fk_comm_reads_message FOREIGN KEY (message_id) REFERENCES comm_messages(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS activity_log (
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
        ) $engine",

        "CREATE TABLE IF NOT EXISTS settings (
            `key` VARCHAR(191) NOT NULL PRIMARY KEY,
            `value` TEXT NULL
        ) $engine",

        "CREATE TABLE IF NOT EXISTS assistant_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            `role` VARCHAR(16) NOT NULL,
            content TEXT NOT NULL,
            model VARCHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_assistant_user (user_id, id),
            CONSTRAINT chk_assistant_role CHECK (`role` IN ('user','assistant')),
            CONSTRAINT fk_assistant_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS login_attempts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(191) NOT NULL,
            ip_address VARCHAR(64) NULL,
            success TINYINT NOT NULL DEFAULT 0,
            attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_login_attempts_user (username, attempted_at)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS schema_migrations (
            version INT NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $engine",
    ];
}

/** Create all tables; seed demo data only on a brand-new database. */
function init_schema(PDO $pdo, bool $seed = true): void {
    foreach (schema_statements() as $sql) {
        $pdo->exec($sql);
    }
    if ($seed && (int)$pdo->query("SELECT COUNT(*) FROM regions")->fetchColumn() === 0) {
        seed_data($pdo);
    }
}

/** Logical schema version (the historical SQLite user_version is retired). */
function migrate(PDO $pdo): void {
    $v = (int)$pdo->query("SELECT COALESCE(MAX(version), 0) FROM schema_migrations")->fetchColumn();

    /* v24 — responsibility master data linked to transfers. CREATE TABLE IF
       NOT EXISTS creates the master table on every request, but an existing
       transfers table still needs the new column, index and foreign key. */
    $exists = function (string $sql, array $params = []) use ($pdo): bool {
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            return (int)$st->fetchColumn() > 0;
        } catch (\Throwable $e) {
            return true; // never block the application on an introspection error
        }
    };
    if (!$exists("SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='transfers' AND COLUMN_NAME='responsibility_id'")) {
        try {
            $pdo->exec("ALTER TABLE transfers ADD COLUMN responsibility_id INT UNSIGNED NULL AFTER reason");
        } catch (\Throwable $e) { /* DDL restrictions are reported by the migration CLI */ }
    }
    if (!$exists("SELECT COUNT(*) FROM information_schema.STATISTICS
                  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='transfers' AND INDEX_NAME='idx_transfers_responsibility'")) {
        try {
            $pdo->exec("ALTER TABLE transfers ADD KEY idx_transfers_responsibility (responsibility_id)");
        } catch (\Throwable $e) { /* index may already exist or DDL is restricted */ }
    }
    if (!$exists("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                  WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='transfers'
                    AND CONSTRAINT_NAME='fk_transfers_responsibility'")) {
        try {
            $pdo->exec("ALTER TABLE transfers ADD CONSTRAINT fk_transfers_responsibility
                        FOREIGN KEY (responsibility_id) REFERENCES responsibilities(id)");
        } catch (\Throwable $e) { /* constraint may already exist or DDL is restricted */ }
    }

    /* Existing installations created before v24 have an empty master list.
       Seed the starting values once; INSERT IGNORE keeps any admin edits. */
    try {
        if ((int)$pdo->query("SELECT COUNT(*) FROM responsibilities")->fetchColumn() === 0) {
            $creator = $pdo->query("SELECT id FROM users WHERE role='superadmin' ORDER BY id LIMIT 1")->fetchColumn();
            $ins = $pdo->prepare("INSERT IGNORE INTO responsibilities (name,description,created_by) VALUES (?,?,?)");
            foreach (default_responsibilities() as [$name, $description]) {
                $ins->execute([$name, $description, $creator ?: null]);
            }
        }
    } catch (\Throwable $e) { /* seeding must never block the application */ }

    /* v25 — transfer reporting compliance. Executed transfers give the officer
       14 days to report; after that the watch marks the officer AWOL and warns
       the destination commanders. Existing installations need the two columns
       and the supporting index added in place. */
    if (!$exists("SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='transfers' AND COLUMN_NAME='awol_at'")) {
        try {
            $pdo->exec("ALTER TABLE transfers ADD COLUMN awol_at DATETIME NULL AFTER report_notes");
        } catch (\Throwable $e) { /* DDL restrictions are reported by the migration CLI */ }
    }
    if (!$exists("SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='transfers' AND COLUMN_NAME='awol_reason'")) {
        try {
            $pdo->exec("ALTER TABLE transfers ADD COLUMN awol_reason VARCHAR(255) NULL AFTER awol_at");
        } catch (\Throwable $e) { /* DDL restrictions are reported by the migration CLI */ }
    }
    if (!$exists("SELECT COUNT(*) FROM information_schema.STATISTICS
                  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='transfers' AND INDEX_NAME='idx_transfers_reporting'")) {
        try {
            $pdo->exec("ALTER TABLE transfers ADD KEY idx_transfers_reporting (status, report_status, movement_type)");
        } catch (\Throwable $e) { /* index may already exist or DDL is restricted */ }
    }

    if ($v < HRAS_SCHEMA_VERSION) {
        $pdo->prepare("INSERT INTO schema_migrations (version) VALUES (?)")
            ->execute([HRAS_SCHEMA_VERSION]);
    }
}

/** MySQL equivalent of the SQLite v22 intake guard (MySQL has no IF NOT EXISTS for triggers). */
function ensure_triggers(PDO $pdo): void {
    $existing = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TRIGGERS
                               WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?");

    $insert = 'trg_on_courses_intake_insert';
    $existing->execute([$insert]);
    if (!(int)$existing->fetchColumn()) {
        $pdo->exec("
            CREATE TRIGGER {$insert}
            BEFORE INSERT ON on_courses
            FOR EACH ROW
            BEGIN
                IF NEW.intake IS NULL OR CHAR_LENGTH(TRIM(NEW.intake)) = 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Course intake is required';
                END IF;
            END
        ");
    }

    $update = 'trg_on_courses_intake_update';
    $existing->execute([$update]);
    if (!(int)$existing->fetchColumn()) {
        $pdo->exec("
            CREATE TRIGGER {$update}
            BEFORE UPDATE ON on_courses
            FOR EACH ROW
            BEGIN
                IF NEW.intake IS NULL OR CHAR_LENGTH(TRIM(NEW.intake)) = 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Course intake is required';
                END IF;
            END
        ");
    }
}

/* ─── Fresh-install seed (MySQL counterpart of the old migration seeds) ── */

/** Starting responsibility list; the Super Admin may rename or replace it. */
function default_responsibilities(): array {
    return [
        ['General Duty', 'General operational deployment'],
        ['Investigator', 'Criminal investigation responsibility'],
        ['Station Duty Officer', 'Station-level duty and coordination'],
        ['Operations', 'Operations and deployment planning'],
        ['Administration', 'Administrative and records responsibility'],
        ['Other', 'Any other responsibility approved by the Super Admin'],
    ];
}

function seed_data(PDO $pdo): void {
    // Geographic hierarchy
    $regionDefs = [
        ['Kampala Metropolitan', 'KLA', 'Kampala'],
        ['Rwizi', 'RWZ', 'Mbarara'],
        ['Northern Kyoga', 'NKY', 'Lira'],
    ];
    $rstmt = $pdo->prepare("INSERT INTO regions (name,code,location) VALUES (?,?,?)");
    foreach ($regionDefs as $r) $rstmt->execute($r);

    $regions = [];
    foreach ($pdo->query("SELECT * FROM regions") as $r) $regions[$r['code']] = (int)$r['id'];

    $hierarchy = [];
    $divDefs = [
        'KLA'=>[['Kampala Central Division','KLA-CD'],['Kampala East Division','KLA-ED']],
        'RWZ'=>[['Mbarara Division','RWZ-MB'],['Ibanda Division','RWZ-IB']],
        'NKY'=>[['Lira Division','NKY-LR'],['Oyam Division','NKY-OY']],
    ];
    $staDefs = [
        'KLA-CD'=>[['Central Police Station','KLA-CPS'],['Kampala South Station','KLA-KSS']],
        'KLA-ED'=>[['Nakawa Station','KLA-NKW'],['Kireka Station','KLA-KRK']],
        'RWZ-MB'=>[['Mbarara Central Station','RWZ-MCS'],['Ruti Station','RWZ-RTI']],
        'RWZ-IB'=>[['Ibanda Station','RWZ-IBS'],['Bushenyi Station','RWZ-BSH']],
        'NKY-LR'=>[['Lira Central Station','NKY-LCS'],['Ojwina Station','NKY-OJW']],
        'NKY-OY'=>[['Oyam Station','NKY-OYS'],['Apac Station','NKY-APC']],
    ];

    $dstmt = $pdo->prepare("INSERT INTO divisions (region_id,name,code) VALUES (?,?,?)");
    $sstmt = $pdo->prepare("INSERT INTO stations (division_id,name,code) VALUES (?,?,?)");
    $pstmt = $pdo->prepare("INSERT INTO posts (station_id,name,code) VALUES (?,?,?)");

    foreach ($regions as $rc => $rid) {
        foreach ($divDefs[$rc] as [$dname,$dcode]) {
            $dstmt->execute([$rid,$dname,$dcode]);
            $did = (int)$pdo->lastInsertId();
            foreach ($staDefs[$dcode] as [$sname,$scode]) {
                $sstmt->execute([$did,$sname,$scode]);
                $stid = (int)$pdo->lastInsertId();
                for ($pi=1; $pi<=2; $pi++) {
                    $pstmt->execute([$stid,"$sname Post $pi","$scode-P$pi"]);
                    $ptid = (int)$pdo->lastInsertId();
                    if (!isset($hierarchy[$rc])) $hierarchy[$rc]=[];
                    $hierarchy[$rc][] = ['region_id'=>$rid,'division_id'=>$did,'station_id'=>$stid,'post_id'=>$ptid,'post_code'=>"$scode-P$pi",'sta_code'=>$scode,'div_code'=>$dcode];
                }
            }
        }
    }

    // Directorates & units (formerly seeded by migrations v8, v12 and v16)
    $dirs = [
        ['Operations','OPS',null], ['Criminal Investigations','CID',null],
        ['Special Branch','SB',null], ['Traffic','TRF',null], ['Fire Brigade','FIRE',null],
        ['Marine','MARINE',null], ['Administration','ADMIN',null], ['Finance','FIN',null],
        ['Human Resource','HR',null], ['Training','TRN',null], ['Logistics','LOG',null],
        ['Media','MEDIA',null], ['Legal','LEGAL',null], ['ICT','ICT','Information and Communication Technology'],
        ['Other','OTHER',null],
        ['Human Resource Development','HRD','Training and courses management'],
    ];
    $dirstmt = $pdo->prepare("INSERT IGNORE INTO directorates (name,code,description) VALUES (?,?,?)");
    foreach ($dirs as $d) $dirstmt->execute($d);

    $opsId = (int)$pdo->query("SELECT id FROM directorates WHERE code='OPS'")->fetchColumn();
    $ictId = (int)$pdo->query("SELECT id FROM directorates WHERE code='ICT'")->fetchColumn();
    $units = [
        ['General Duty','GD'],['Flying Squad','FS'],['Anti-Stock Theft','AST'],
        ['Anti-Terrorism','ATC'],['Border Security','BS'],['K9 Unit','K9'],
        ['Rapid Response','RR'],['VIP Protection','VIP'],['Community Policing','CP'],
    ];
    $ustmt = $pdo->prepare("INSERT IGNORE INTO units (directorate_id,name,code) VALUES (?,?,?)");
    foreach ($units as [$un,$uc]) $ustmt->execute([$opsId,$un,$uc]);
    if ($ictId) {
        $pdo->prepare("INSERT IGNORE INTO units (directorate_id,name,code,description) VALUES (?,'SIGNAL','SIG','Communication and signal transmission')")
            ->execute([$ictId]);
    }

    $gdId = $opsId ? (int)$pdo->query("SELECT id FROM units WHERE code='GD'")->fetchColumn() : 0;

    // Accounts
    $pdo->prepare("INSERT INTO users (username,password_hash,full_name,role) VALUES (?,?,?,?)")
        ->execute(['admin', password_hash('admin123',PASSWORD_DEFAULT), 'Super Administrator', 'superadmin']);
    $adminId = (int)$pdo->lastInsertId();

    // Responsibility master data used by the transfer form. The Super Admin
    // can rename, deactivate or add to this starting list at any time.
    $respStmt = $pdo->prepare("INSERT IGNORE INTO responsibilities (name,description,created_by) VALUES (?,?,?)");
    foreach (default_responsibilities() as [$rname, $rdesc]) {
        $respStmt->execute([$rname, $rdesc, $adminId ?: null]);
    }

    $rcDefs = ['KLA'=>['rcmd_kla','Kampala RC'],'RWZ'=>['rcmd_rwz','Rwizi RC'],'NKY'=>['rcmd_nky','N.Kyoga RC']];
    $userStmt = $pdo->prepare("INSERT INTO users (username,password_hash,full_name,role,region_id,division_id,station_id,post_id) VALUES (?,?,?,?,?,?,?,?)");
    foreach ($rcDefs as $rc => [$uname,$name]) {
        $userStmt->execute([$uname,password_hash('rcmd123',PASSWORD_DEFAULT),$name,'regional_commander',$regions[$rc],null,null,null]);
    }

    $klaFirst     = $hierarchy['KLA'][0];
    $klaCDDiv     = (int)$pdo->query("SELECT id FROM divisions WHERE code='KLA-CD'")->fetchColumn();
    $klaCPSSta    = (int)$pdo->query("SELECT id FROM stations WHERE code='KLA-CPS'")->fetchColumn();
    $klaCPSP1     = (int)$pdo->query("SELECT id FROM posts WHERE code='KLA-CPS-P1'")->fetchColumn();
    $userStmt->execute(['dcmd_kcd',password_hash('dcmd123',PASSWORD_DEFAULT),'Kampala Central DC','division_commander',$klaFirst['region_id'],$klaCDDiv,null,null]);
    $userStmt->execute(['scmd_cps',password_hash('scmd123',PASSWORD_DEFAULT),'KLA CPS Station Cmd','station_commander',$klaFirst['region_id'],$klaCDDiv,$klaCPSSta,null]);
    $userStmt->execute(['pcmd_cps1',password_hash('pcmd123',PASSWORD_DEFAULT),'KLA-CPS Post 1 Commander','post_commander',$klaFirst['region_id'],$klaCDDiv,$klaCPSSta,$klaCPSP1]);
    $userStmt->execute(['offr_cps1',password_hash('offr123',PASSWORD_DEFAULT),'KLA-CPS Field Officer','officer',$klaFirst['region_id'],$klaCDDiv,$klaCPSSta,$klaCPSP1]);

    $functional = $pdo->prepare("INSERT INTO users (username,password_hash,full_name,role,directorate_id,unit_id) VALUES (?,?,?,?,?,?)");
    $functional->execute(['dir_ops',password_hash('dir123',PASSWORD_DEFAULT),'Operations Directorate Commander','directorate_commander',$opsId,null]);
    if ($gdId) {
        $functional->execute(['unit_gd',password_hash('unit123',PASSWORD_DEFAULT),'General Duty Unit Commander','unit_commander',$opsId,$gdId]);
    }

    // Personnel and today's status
    $ranks = ['Constable','Corporal','Sergeant','Inspector','ASP','SP'];
    $firstNames = ['John','Mary','Peter','Grace','Samuel','Esther','David','Joyce','Robert','Sarah','Moses','Ruth','James','Agnes','Paul','Joan'];
    $lastNames  = ['Okello','Nakato','Mugisha','Akello','Kato','Namukasa','Wasswa','Nakimera','Opio','Kintu','Bwambale','Nabukenya'];
    $estmt = $pdo->prepare("INSERT INTO employees (service_no,full_name,gender,rank,region_id,division_id,station_id,post_id,phone,directorate,unit) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $sn = 10001;
    $today = date('Y-m-d');
    $dsStmt = $pdo->prepare("INSERT INTO daily_status (employee_id,date,status,recorded_by) VALUES (?,?,?,1)");
    $allStatuses = ['present','present','present','present','present','awol','leave','sick','on_duty','on_course','suspended','disciplinary'];

    foreach ($regions as $rc => $rid) {
        $chain = $hierarchy[$rc][0];
        for ($i = 0; $i < 12; $i++) {
            $g = $i % 3 === 0 ? 'F' : 'M';
            $name = $firstNames[array_rand($firstNames)].' '.$lastNames[array_rand($lastNames)];
            $estmt->execute([
                'UPF'.$sn++, $name, $g, $ranks[array_rand($ranks)],
                $chain['region_id'], $chain['division_id'], $chain['station_id'], $chain['post_id'],
                '+25670'.random_int(1000000,9999999),
                'Operations', 'General Duty',
            ]);
            $eid = (int)$pdo->lastInsertId();
            $dsStmt->execute([$eid, $today, $allStatuses[$i % count($allStatuses)]]);
        }
    }

    // Leave types registry (formerly v13)
    $leaveTypes = [
        ['Annual','station_commander'], ['Sick','station_commander'],
        ['Compassionate','station_commander'], ['Maternity','station_commander'],
        ['Study','regional_commander'], ['Other','station_commander'],
    ];
    $ltStmt = $pdo->prepare("INSERT IGNORE INTO leave_types (name,min_role) VALUES (?,?)");
    foreach ($leaveTypes as $lt) $ltStmt->execute($lt);
}
