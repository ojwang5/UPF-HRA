<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/db.php';

/**
 * File Management module schema.
 *
 * The HRAS core schema lives in includes/db.php. Everything this module adds
 * is declared here so it can be installed idempotently at runtime and through
 * tools/file_migrate.php. All tables carry the fm_ prefix to keep them clearly
 * separate from the HR records they reference.
 */
const FM_SCHEMA_VERSION = 27;

/** @return string[] */
function fm_schema_statements(): array {
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        "CREATE TABLE IF NOT EXISTS fm_registries (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(32) NOT NULL,
            name VARCHAR(191) NOT NULL,
            description TEXT NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_fm_registries_code (code)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_rank_registry_rules (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            rank VARCHAR(64) NOT NULL,
            registry_code VARCHAR(32) NOT NULL,
            active TINYINT NOT NULL DEFAULT 1,
            notes VARCHAR(255) NULL,
            UNIQUE KEY uq_fm_rank_rules_rank (rank),
            KEY idx_fm_rank_rules_registry (registry_code)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_files (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            file_no VARCHAR(64) NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            qr_token VARCHAR(64) NOT NULL,
            registry_code VARCHAR(32) NOT NULL,
            home_registry_code VARCHAR(32) NOT NULL,
            opened_on DATE NOT NULL,
            file_condition VARCHAR(32) NOT NULL DEFAULT 'good',
            status VARCHAR(32) NOT NULL DEFAULT 'in_registry',
            current_location VARCHAR(512) NULL,
            home_location VARCHAR(512) NULL,
            current_custodian_id INT UNSIGNED NULL,
            remarks TEXT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_fm_files_no (file_no),
            UNIQUE KEY uq_fm_files_qr (qr_token),
            UNIQUE KEY uq_fm_files_employee_registry (employee_id, registry_code),
            KEY idx_fm_files_registry (registry_code),
            KEY idx_fm_files_status (status),
            KEY idx_fm_files_condition (file_condition),
            CONSTRAINT chk_fm_files_condition CHECK (file_condition IN ('good','fair','damaged','poor')),
            CONSTRAINT chk_fm_files_status CHECK (status IN ('in_registry','outside_registry','in_transit','missing','retired','transferred')),
            CONSTRAINT fk_fm_files_employee FOREIGN KEY (employee_id) REFERENCES employees(id),
            CONSTRAINT fk_fm_files_custodian FOREIGN KEY (current_custodian_id) REFERENCES users(id),
            CONSTRAINT fk_fm_files_creator FOREIGN KEY (created_by) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_file_events (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            file_id INT UNSIGNED NOT NULL,
            event_type VARCHAR(48) NOT NULL,
            details TEXT NULL,
            reference VARCHAR(191) NULL,
            actor_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_file_events_file (file_id, id),
            CONSTRAINT fk_fm_file_events_file FOREIGN KEY (file_id) REFERENCES fm_files(id) ON DELETE CASCADE,
            CONSTRAINT fk_fm_file_events_actor FOREIGN KEY (actor_id) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_file_registry_history (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            file_id INT UNSIGNED NOT NULL,
            from_registry VARCHAR(32) NULL,
            to_registry VARCHAR(32) NOT NULL,
            change_type VARCHAR(32) NOT NULL,
            authorisation_ref VARCHAR(191) NULL,
            authorised_by INT UNSIGNED NULL,
            note TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_registry_history_file (file_id, id),
            CONSTRAINT fk_fm_registry_history_file FOREIGN KEY (file_id) REFERENCES fm_files(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_external_institutions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(191) NOT NULL,
            code VARCHAR(32) NOT NULL,
            category VARCHAR(32) NOT NULL DEFAULT 'other',
            contact_person VARCHAR(191) NULL,
            phone VARCHAR(64) NULL,
            email VARCHAR(191) NULL,
            address TEXT NULL,
            active TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fm_institutions_code (code),
            CONSTRAINT chk_fm_institution_category CHECK (category IN ('igg','mps','moi','court','other'))
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_movements (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ref VARCHAR(64) NOT NULL,
            file_id INT UNSIGNED NOT NULL,
            movement_type VARCHAR(16) NOT NULL,
            origin_registry VARCHAR(32) NOT NULL,
            destination_type VARCHAR(32) NOT NULL,
            destination_code VARCHAR(128) NULL,
            destination_label VARCHAR(255) NOT NULL,
            institution_id INT UNSIGNED NULL,
            recipient_name VARCHAR(255) NOT NULL,
            recipient_designation VARCHAR(191) NULL,
            purpose TEXT NOT NULL,
            dispatch_ref VARCHAR(191) NULL,
            requesting_officer VARCHAR(255) NOT NULL,
            requested_by INT UNSIGNED NULL,
            authorising_officer VARCHAR(255) NULL,
            authorised_by INT UNSIGNED NULL,
            dispatching_officer VARCHAR(255) NULL,
            dispatched_by INT UNSIGNED NULL,
            dispatched_at DATETIME NULL,
            dispatch_date DATE NOT NULL,
            expected_return_date DATE NOT NULL,
            acknowledged_at DATETIME NULL,
            acknowledgement_ref VARCHAR(191) NULL,
            actual_return_date DATE NULL,
            receiving_officer_id INT UNSIGNED NULL,
            receiving_officer_name VARCHAR(255) NULL,
            return_condition VARCHAR(32) NULL,
            return_remarks TEXT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            cancelled_reason TEXT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            completed_at DATETIME NULL,
            reason_id INT UNSIGNED NULL,
            reason_label VARCHAR(191) NULL,
            destination_office_id INT UNSIGNED NULL,
            source_office_id INT UNSIGNED NULL,
            current_office_id INT UNSIGNED NULL,
            office_action_status VARCHAR(16) NULL,
            office_action_notes TEXT NULL,
            active_file_id VARCHAR(32) GENERATED ALWAYS AS (
                CASE WHEN status IN ('pending','approved','dispatched','acknowledged')
                     THEN CAST(file_id AS CHAR) ELSE NULL END
            ) STORED,
            UNIQUE KEY uq_fm_movements_ref (ref),
            UNIQUE KEY uq_fm_movements_one_active (active_file_id),
            KEY idx_fm_movements_file (file_id, id),
            KEY idx_fm_movements_status (status),
            KEY idx_fm_movements_dispatch (dispatch_date),
            KEY idx_fm_movements_expected_return (expected_return_date),
            KEY idx_fm_movements_institution (institution_id),
            KEY idx_fm_movements_type (movement_type),
            KEY idx_fm_movements_office (current_office_id, status),
            CONSTRAINT chk_fm_movements_type CHECK (movement_type IN ('internal','external')),
            CONSTRAINT chk_fm_movements_destination CHECK (destination_type IN ('directorate','department','institution','office','officer')),
            CONSTRAINT chk_fm_movements_status CHECK (status IN ('pending','approved','dispatched','acknowledged','returned','cancelled','rejected')),
            CONSTRAINT fk_fm_movements_file FOREIGN KEY (file_id) REFERENCES fm_files(id),
            CONSTRAINT fk_fm_movements_institution FOREIGN KEY (institution_id) REFERENCES fm_external_institutions(id),
            CONSTRAINT fk_fm_movements_receiver FOREIGN KEY (receiving_officer_id) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_movement_approvals (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            movement_id INT UNSIGNED NOT NULL,
            decision VARCHAR(16) NOT NULL,
            actor_id INT UNSIGNED NULL,
            actor_name VARCHAR(255) NOT NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_approvals_movement (movement_id),
            CONSTRAINT chk_fm_approval_decision CHECK (decision IN ('approved','rejected')),
            CONSTRAINT fk_fm_approvals_movement FOREIGN KEY (movement_id) REFERENCES fm_movements(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_movement_events (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            movement_id INT UNSIGNED NOT NULL,
            event_type VARCHAR(48) NOT NULL,
            details TEXT NULL,
            actor_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_movement_events_movement (movement_id, id),
            CONSTRAINT fk_fm_movement_events_movement FOREIGN KEY (movement_id) REFERENCES fm_movements(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_movement_recipients (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            movement_id INT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            designation VARCHAR(191) NULL,
            phone VARCHAR(64) NULL,
            email VARCHAR(191) NULL,
            is_primary TINYINT NOT NULL DEFAULT 0,
            KEY idx_fm_recipients_movement (movement_id),
            CONSTRAINT fk_fm_recipients_movement FOREIGN KEY (movement_id) REFERENCES fm_movements(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_file_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ref VARCHAR(64) NOT NULL,
            file_id INT UNSIGNED NOT NULL,
            requested_by INT UNSIGNED NOT NULL,
            requester_name VARCHAR(255) NOT NULL,
            requester_role VARCHAR(64) NOT NULL,
            requester_scope VARCHAR(255) NULL,
            purpose TEXT NOT NULL,
            needed_by DATE NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            decided_by INT UNSIGNED NULL,
            decided_at DATETIME NULL,
            decision_notes TEXT NULL,
            dispatched_by INT UNSIGNED NULL,
            dispatched_at DATETIME NULL,
            dispatch_ref VARCHAR(191) NULL,
            acknowledged_at DATETIME NULL,
            acknowledgement_note TEXT NULL,
            return_confirmed_at DATETIME NULL,
            return_note TEXT NULL,
            return_condition VARCHAR(32) NULL,
            received_by INT UNSIGNED NULL,
            received_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            active_file_id VARCHAR(32) GENERATED ALWAYS AS (
                CASE WHEN status IN ('pending','approved','dispatched','acknowledged')
                     THEN CAST(file_id AS CHAR) ELSE NULL END
            ) STORED,
            UNIQUE KEY uq_fm_file_requests_ref (ref),
            UNIQUE KEY uq_fm_file_requests_active (active_file_id),
            KEY idx_fm_file_requests_file (file_id, id),
            KEY idx_fm_file_requests_requester (requested_by, id),
            KEY idx_fm_file_requests_status (status),
            CONSTRAINT chk_fm_file_requests_status CHECK (status IN ('pending','approved','dispatched','acknowledged','returned','rejected','cancelled')),
            CONSTRAINT chk_fm_file_requests_condition CHECK (return_condition IS NULL OR return_condition IN ('good','fair','damaged','poor')),
            CONSTRAINT fk_fm_file_requests_file FOREIGN KEY (file_id) REFERENCES fm_files(id),
            CONSTRAINT fk_fm_file_requests_requester FOREIGN KEY (requested_by) REFERENCES users(id),
            CONSTRAINT fk_fm_file_requests_decider FOREIGN KEY (decided_by) REFERENCES users(id),
            CONSTRAINT fk_fm_file_requests_dispatcher FOREIGN KEY (dispatched_by) REFERENCES users(id),
            CONSTRAINT fk_fm_file_requests_receiver FOREIGN KEY (received_by) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_file_request_events (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            request_id INT UNSIGNED NOT NULL,
            event_type VARCHAR(48) NOT NULL,
            details TEXT NULL,
            actor_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_file_request_events_request (request_id, id),
            CONSTRAINT fk_fm_file_request_events_request FOREIGN KEY (request_id) REFERENCES fm_file_requests(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_storage_rooms (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            registry_code VARCHAR(32) NOT NULL,
            code VARCHAR(64) NOT NULL,
            name VARCHAR(191) NOT NULL,
            building VARCHAR(191) NULL,
            capacity INT UNSIGNED NULL,
            active TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fm_rooms_code (registry_code, code),
            KEY idx_fm_rooms_registry (registry_code)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_storage_cabinets (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            room_id INT UNSIGNED NOT NULL,
            code VARCHAR(64) NOT NULL,
            label VARCHAR(191) NULL,
            capacity INT UNSIGNED NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_fm_cabinets_code (room_id, code),
            CONSTRAINT fk_fm_cabinets_room FOREIGN KEY (room_id) REFERENCES fm_storage_rooms(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_storage_racks (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            cabinet_id INT UNSIGNED NOT NULL,
            code VARCHAR(64) NOT NULL,
            capacity INT UNSIGNED NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_fm_racks_code (cabinet_id, code),
            CONSTRAINT fm_fk_racks_cabinet FOREIGN KEY (cabinet_id) REFERENCES fm_storage_cabinets(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_storage_shelves (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            rack_id INT UNSIGNED NOT NULL,
            code VARCHAR(64) NOT NULL,
            capacity INT UNSIGNED NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_fm_shelves_code (rack_id, code),
            CONSTRAINT fm_fk_shelves_rack FOREIGN KEY (rack_id) REFERENCES fm_storage_racks(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_storage_boxes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            shelf_id INT UNSIGNED NOT NULL,
            code VARCHAR(64) NOT NULL,
            label VARCHAR(191) NULL,
            capacity INT UNSIGNED NULL,
            active TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uq_fm_boxes_code (shelf_id, code),
            CONSTRAINT fm_fk_boxes_shelf FOREIGN KEY (shelf_id) REFERENCES fm_storage_shelves(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_file_inventory (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            file_id INT UNSIGNED NOT NULL,
            home_room_id INT UNSIGNED NULL,
            home_cabinet_id INT UNSIGNED NULL,
            home_rack_id INT UNSIGNED NULL,
            home_shelf_id INT UNSIGNED NULL,
            home_box_id INT UNSIGNED NULL,
            current_room_id INT UNSIGNED NULL,
            current_cabinet_id INT UNSIGNED NULL,
            current_rack_id INT UNSIGNED NULL,
            current_shelf_id INT UNSIGNED NULL,
            current_box_id INT UNSIGNED NULL,
            position_no VARCHAR(32) NULL,
            last_verified_at DATETIME NULL,
            last_verified_by INT UNSIGNED NULL,
            UNIQUE KEY uq_fm_inventory_file (file_id),
            KEY idx_fm_inventory_current_box (current_box_id),
            KEY idx_fm_inventory_home_box (home_box_id),
            CONSTRAINT fk_fm_inventory_file FOREIGN KEY (file_id) REFERENCES fm_files(id) ON DELETE CASCADE,
            CONSTRAINT fk_fm_inventory_verifier FOREIGN KEY (last_verified_by) REFERENCES users(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_inventory_sessions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ref VARCHAR(64) NOT NULL,
            registry_code VARCHAR(32) NOT NULL,
            room_id INT UNSIGNED NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            started_by INT UNSIGNED NULL,
            started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            completed_at DATETIME NULL,
            notes TEXT NULL,
            UNIQUE KEY uq_fm_inventory_sessions_ref (ref),
            KEY idx_fm_inventory_sessions_status (status),
            CONSTRAINT chk_fm_inventory_session_status CHECK (status IN ('open','completed','cancelled'))
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_inventory_verification_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            file_id INT UNSIGNED NOT NULL,
            expected_box_id INT UNSIGNED NULL,
            found TINYINT NOT NULL DEFAULT 0,
            found_box_id INT UNSIGNED NULL,
            file_condition VARCHAR(32) NULL,
            notes TEXT NULL,
            verified_by INT UNSIGNED NULL,
            verified_at DATETIME NULL,
            UNIQUE KEY uq_fm_verification_item (session_id, file_id),
            CONSTRAINT fk_fm_verification_session FOREIGN KEY (session_id) REFERENCES fm_inventory_sessions(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_confidential_links (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            confidential_file_id INT UNSIGNED NOT NULL,
            original_file_id INT UNSIGNED NOT NULL,
            authorisation_ref VARCHAR(191) NOT NULL,
            authorised_by INT UNSIGNED NULL,
            reason TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fm_confidential_link (confidential_file_id),
            UNIQUE KEY uq_fm_confidential_original (original_file_id),
            CONSTRAINT fk_fm_confidential_file FOREIGN KEY (confidential_file_id) REFERENCES fm_files(id) ON DELETE CASCADE,
            CONSTRAINT fk_fm_confidential_original FOREIGN KEY (original_file_id) REFERENCES fm_files(id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_documents (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            document_uid VARCHAR(64) NULL,
            file_id INT UNSIGNED NOT NULL,
            category VARCHAR(64) NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            version INT NOT NULL DEFAULT 1,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(191) NOT NULL,
            mime_type VARCHAR(191) NOT NULL,
            size_bytes INT UNSIGNED NOT NULL,
            sha256 CHAR(64) NOT NULL,
            iv VARCHAR(64) NOT NULL,
            is_current TINYINT NOT NULL DEFAULT 1,
            supersedes_id INT UNSIGNED NULL,
            uploaded_by INT UNSIGNED NULL,
            uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fm_documents_stored (stored_name),
            UNIQUE KEY uq_fm_documents_uid (document_uid),
            KEY idx_fm_documents_file (file_id, is_current),
            KEY idx_fm_documents_category (category),
            CONSTRAINT fk_fm_documents_file FOREIGN KEY (file_id) REFERENCES fm_files(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_document_access_logs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            document_id INT UNSIGNED NOT NULL,
            file_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            action VARCHAR(24) NOT NULL,
            ip_address VARCHAR(64) NULL,
            user_agent VARCHAR(512) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_document_access_doc (document_id, id),
            KEY idx_fm_document_access_user (user_id, id),
            CONSTRAINT chk_fm_document_action CHECK (action IN ('preview','download','version_list','delete'))
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_alerts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            file_id INT UNSIGNED NOT NULL,
            movement_id INT UNSIGNED NULL,
            alert_date DATE NOT NULL,
            alert_type VARCHAR(48) NOT NULL,
            severity VARCHAR(16) NOT NULL DEFAULT 'warning',
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            due_date DATE NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            resolved_at DATETIME NULL,
            UNIQUE KEY uq_fm_alerts_once (file_id, alert_date, alert_type),
            KEY idx_fm_alerts_status (status, alert_type),
            KEY idx_fm_alerts_movement (movement_id),
            CONSTRAINT chk_fm_alert_status CHECK (status IN ('open','acknowledged','resolved'))
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_alert_escalations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            alert_id INT UNSIGNED NOT NULL,
            escalation_level INT NOT NULL DEFAULT 1,
            recipient_id INT UNSIGNED NULL,
            channel VARCHAR(24) NOT NULL DEFAULT 'dashboard',
            note TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_escalations_alert (alert_id),
            CONSTRAINT fk_fm_escalations_alert FOREIGN KEY (alert_id) REFERENCES fm_alerts(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_audit_logs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            user_name VARCHAR(255) NULL,
            action VARCHAR(191) NOT NULL,
            entity_type VARCHAR(64) NULL,
            entity_id INT UNSIGNED NULL,
            entity_label VARCHAR(255) NULL,
            details TEXT NULL,
            ip_address VARCHAR(64) NULL,
            user_agent VARCHAR(512) NULL,
            mode VARCHAR(16) NOT NULL DEFAULT 'file',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_audit_created (created_at),
            KEY idx_fm_audit_user (user_id, id),
            KEY idx_fm_audit_entity (entity_type, entity_id)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_auth_attempts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(191) NOT NULL,
            user_id INT UNSIGNED NULL,
            ip_address VARCHAR(64) NULL,
            success TINYINT NOT NULL DEFAULT 0,
            failure_reason VARCHAR(191) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_auth_user (username, created_at),
            KEY idx_fm_auth_ip (ip_address, created_at)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_user_roles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            role_code VARCHAR(64) NOT NULL,
            registry_code VARCHAR(32) NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fm_user_role (user_id, role_code, registry_code),
            KEY idx_fm_user_roles_role (role_code),
            CONSTRAINT fk_fm_user_roles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_permissions (
            role_code VARCHAR(64) NOT NULL,
            permission_code VARCHAR(80) NOT NULL,
            allowed TINYINT NOT NULL DEFAULT 1,
            PRIMARY KEY (role_code, permission_code)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_user_permissions (
            user_id INT UNSIGNED NOT NULL,
            permission_code VARCHAR(80) NOT NULL,
            allowed TINYINT NOT NULL DEFAULT 1,
            PRIMARY KEY (user_id, permission_code)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_settings (
            `key` VARCHAR(191) NOT NULL PRIMARY KEY,
            `value` TEXT NULL,
            updated_at DATETIME NULL
        ) $engine",

        /* v27 — registry-recorded movement reasons and destination offices. */
        "CREATE TABLE IF NOT EXISTS fm_movement_reasons (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(64) NOT NULL,
            label VARCHAR(191) NOT NULL,
            description TEXT NULL,
            requires_action TINYINT NOT NULL DEFAULT 1,
            active TINYINT NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_fm_reasons_code (code),
            KEY idx_fm_reasons_active (active, sort_order)
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_destination_offices (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(64) NOT NULL,
            name VARCHAR(191) NOT NULL,
            directorate_id INT UNSIGNED NULL,
            directorate_name VARCHAR(191) NULL,
            contact_person VARCHAR(191) NULL,
            phone VARCHAR(64) NULL,
            email VARCHAR(191) NULL,
            active TINYINT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_fm_offices_code (code),
            KEY idx_fm_offices_directorate (directorate_id),
            CONSTRAINT fk_fm_offices_directorate FOREIGN KEY (directorate_id) REFERENCES directorates(id) ON DELETE SET NULL
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_office_users (
            office_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            can_action TINYINT NOT NULL DEFAULT 1,
            can_forward TINYINT NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (office_id, user_id),
            KEY idx_fm_office_users_user (user_id),
            CONSTRAINT fk_fm_office_users_office FOREIGN KEY (office_id) REFERENCES fm_destination_offices(id) ON DELETE CASCADE,
            CONSTRAINT fk_fm_office_users_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) $engine",

        "CREATE TABLE IF NOT EXISTS fm_movement_office_actions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            movement_id INT UNSIGNED NOT NULL,
            file_id INT UNSIGNED NOT NULL,
            from_office_id INT UNSIGNED NULL,
            to_office_id INT UNSIGNED NOT NULL,
            reason_id INT UNSIGNED NULL,
            reason_label VARCHAR(191) NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'unactioned',
            notes TEXT NULL,
            expected_return_date DATE NULL,
            forwarded_by INT UNSIGNED NULL,
            forwarded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            actioned_by INT UNSIGNED NULL,
            actioned_at DATETIME NULL,
            returned_at DATETIME NULL,
            is_current TINYINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_fm_office_actions_movement (movement_id, is_current),
            KEY idx_fm_office_actions_current (to_office_id, is_current),
            CONSTRAINT chk_fm_office_action_status CHECK (status IN ('unactioned','actioned','optional')),
            CONSTRAINT fk_fm_office_actions_movement FOREIGN KEY (movement_id) REFERENCES fm_movements(id) ON DELETE CASCADE,
            CONSTRAINT fk_fm_office_actions_file FOREIGN KEY (file_id) REFERENCES fm_files(id) ON DELETE CASCADE,
            CONSTRAINT fk_fm_office_actions_from FOREIGN KEY (from_office_id) REFERENCES fm_destination_offices(id) ON DELETE SET NULL,
            CONSTRAINT fk_fm_office_actions_to FOREIGN KEY (to_office_id) REFERENCES fm_destination_offices(id),
            CONSTRAINT fk_fm_office_actions_reason FOREIGN KEY (reason_id) REFERENCES fm_movement_reasons(id) ON DELETE SET NULL,
            CONSTRAINT fk_fm_office_actions_forwarder FOREIGN KEY (forwarded_by) REFERENCES users(id),
            CONSTRAINT fk_fm_office_actions_actor FOREIGN KEY (actioned_by) REFERENCES users(id)
        ) $engine",
    ];
}

/** Generate the public unique identifier printed on every digital document. */
function fm_new_document_uid(): string {
    return 'DOC/' . date('Y') . '/' . strtoupper(bin2hex(random_bytes(5)));
}

/** @return string[] Column names currently present on a table. */
function fm_table_columns(PDO $pdo, string $table): array {
    try {
        if (db_is_sqlite($pdo)) {
            $rows = $pdo->query("PRAGMA table_info(`{$table}`)")->fetchAll();
            return array_map(static fn($r) => (string)($r['name'] ?? ''), $rows);
        }
        $st = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
        $st->execute([$table]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (\Throwable $e) {
        return [];
    }
}

/** Add a column to an older installation without failing when it already exists. */
function fm_add_column_if_missing(PDO $pdo, string $table, string $column, string $definition): void {
    if (in_array($column, fm_table_columns($pdo, $table), true)) return;
    try {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    } catch (\Throwable $e) {
        // Migration CLI reports schema state; the app keeps running.
    }
}

/** Add an index, tolerating older MySQL versions that lack IF NOT EXISTS. */
function fm_add_index_if_missing(PDO $pdo, string $sql): void {
    try {
        if (db_is_sqlite($pdo) && !stripos($sql, 'IF NOT EXISTS')) {
            $sql = preg_replace('/^CREATE\s+UNIQUE\s+INDEX\s+/i', 'CREATE UNIQUE INDEX IF NOT EXISTS ', $sql) ?: $sql;
        }
        $pdo->exec($sql);
    } catch (\Throwable $e) {
        // Duplicate index on a retried migration is harmless.
    }
}

/**
 * In-place corrections for databases created by an earlier schema build.
 * The generated uniqueness key must keep a file locked until it is physically
 * returned, so an acknowledged movement is still considered active.
 */
function fm_upgrade_schema(PDO $pdo): void {
    if (!db_is_sqlite($pdo)) {
        try {
            $st = $pdo->prepare("SELECT GENERATION_EXPRESSION FROM information_schema.COLUMNS
                                 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='fm_movements'
                                   AND COLUMN_NAME='active_file_id'");
            $st->execute();
            $expr = (string)$st->fetchColumn();
            if ($expr !== '' && !str_contains(strtolower($expr), 'acknowledged')) {
                $pdo->exec("ALTER TABLE fm_movements
                    DROP INDEX uq_fm_movements_one_active,
                    MODIFY active_file_id VARCHAR(32) GENERATED ALWAYS AS (
                        CASE WHEN status IN ('pending','approved','dispatched','acknowledged')
                             THEN CAST(file_id AS CHAR) ELSE NULL END
                    ) STORED,
                    ADD UNIQUE KEY uq_fm_movements_one_active (active_file_id)");
            }
        } catch (\Throwable $e) {
            // A read-only or restricted account cannot alter the table; the
            // application still runs and the migration CLI reports the problem.
        }
    }

    /* Version 25: Officer-in-Charge hierarchy and Pension registry rename.
       Every statement is idempotent so restart/retry is always safe. */
    try {
        $registryColumns = [
            ['fm_registries', 'code'],
            ['fm_rank_registry_rules', 'registry_code'],
            ['fm_files', 'registry_code'],
            ['fm_files', 'home_registry_code'],
            ['fm_file_registry_history', 'from_registry'],
            ['fm_file_registry_history', 'to_registry'],
            ['fm_storage_rooms', 'registry_code'],
            ['fm_inventory_sessions', 'registry_code'],
        ];
        foreach ($registryColumns as [$table, $column]) {
            $pdo->exec("UPDATE IGNORE {$table} SET {$column}='pension' WHERE {$column}='retirement'");
        }
        $pdo->exec("DELETE FROM fm_registries WHERE code='retirement'");
        $pdo->exec("UPDATE fm_registries SET name='Pension Registry',
                       description='Personnel files of retired officers transferred through an authorised process.'
                    WHERE code='pension'");
        $pdo->exec("UPDATE fm_documents SET category='pension' WHERE category='retirement'");

        $roles = [
            ['fm_registry_supervisor', 'fm_registry_incharge', null],
            ['fm_ap_officer', 'fm_oc_ap', 'ap'],
            ['fm_open_officer', 'fm_oc_open', 'open'],
            ['fm_confidential_officer', 'fm_oc_confidential', 'confidential'],
            ['fm_retirement_officer', 'fm_oc_pension', 'pension'],
        ];
        foreach ($roles as [$old, $new, $registry]) {
            $registrySql = $registry === null
                ? 'registry_code=NULL'
                : "registry_code='" . $registry . "'";
            $pdo->exec("UPDATE IGNORE fm_user_roles SET role_code='{$new}', {$registrySql} WHERE role_code='{$old}'");
            $pdo->exec("DELETE FROM fm_user_roles WHERE role_code='{$old}'");
            $pdo->exec("UPDATE IGNORE fm_permissions SET role_code='{$new}' WHERE role_code='{$old}'");
            $pdo->exec("DELETE FROM fm_permissions WHERE role_code='{$old}'");
        }

        $pdo->exec("UPDATE IGNORE fm_permissions SET permission_code='fm.registry.pension'
                    WHERE permission_code='fm.registry.retirement'");
        $pdo->exec("DELETE FROM fm_permissions WHERE permission_code='fm.registry.retirement'");
        $pdo->exec("UPDATE IGNORE fm_user_permissions SET permission_code='fm.registry.pension'
                    WHERE permission_code='fm.registry.retirement'");
        $pdo->exec("DELETE FROM fm_user_permissions WHERE permission_code='fm.registry.retirement'");

        // Fill default grants missing from a migrated role without overwriting
        // permissions an administrator already customised.
        if (function_exists('fm_default_permissions')) {
            $grant = $pdo->prepare("INSERT IGNORE INTO fm_permissions (role_code,permission_code,allowed)
                                    VALUES (?,?,1)");
            foreach (fm_default_permissions() as $role => $perms) {
                foreach ($perms as $permission) $grant->execute([$role, $permission]);
            }
        }
    } catch (\Throwable $e) {
        // The app keeps running; tools/file_migrate.php surfaces schema state.
    }

    /* Version 27: recorded movement reasons, destination offices, office
       forwarding chain, and a public unique ID on every digital document. */
    try {
        foreach ([
            ['reason_id', 'INT UNSIGNED NULL'],
            ['reason_label', 'VARCHAR(191) NULL'],
            ['destination_office_id', 'INT UNSIGNED NULL'],
            ['source_office_id', 'INT UNSIGNED NULL'],
            ['current_office_id', 'INT UNSIGNED NULL'],
            ['office_action_status', 'VARCHAR(16) NULL'],
            ['office_action_notes', 'TEXT NULL'],
        ] as [$column, $definition]) {
            fm_add_column_if_missing($pdo, 'fm_movements', $column, $definition);
        }
        fm_add_column_if_missing($pdo, 'fm_documents', 'document_uid', 'VARCHAR(64) NULL');
        fm_add_index_if_missing($pdo, 'CREATE UNIQUE INDEX uq_fm_documents_uid ON fm_documents (document_uid)');

        $missing = $pdo->query("SELECT id FROM fm_documents WHERE document_uid IS NULL OR document_uid=''")->fetchAll();
        $update = $pdo->prepare('UPDATE fm_documents SET document_uid=? WHERE id=?');
        foreach ($missing as $row) {
            $update->execute([fm_new_document_uid(), (int)$row['id']]);
        }
    } catch (\Throwable $e) {
        // The app keeps running; tools/file_migrate.php surfaces schema state.
    }
}

/** Idempotent runtime installer. Safe to call on every module request. */
function fm_init_schema(?PDO $pdo = null): void {
    static $done = false;
    if ($done) return;
    $pdo = $pdo ?: db();
    // Module installation and reference seeding are not offline user changes.
    $suppress = $pdo instanceof HRAS_PDO;
    if ($suppress) $pdo->hrasSuppressJournal(true);
    try {
        foreach (fm_schema_statements() as $sql) {
            foreach (db_ddl_statements($pdo, $sql) as $ddl) $pdo->exec($ddl);
        }
        fm_upgrade_schema($pdo);
        fm_seed_reference_data($pdo);
        $pdo->prepare("INSERT IGNORE INTO schema_migrations (version, applied_at) VALUES (?, NOW())")
            ->execute([FM_SCHEMA_VERSION]);
    } finally {
        if ($suppress) $pdo->hrasSuppressJournal(false);
    }
    $done = true;
}

/** Reference data only — no personnel, accounts or sample files are created. */
function fm_seed_reference_data(PDO $pdo): void {
    $registries = [
        ['ap', 'AP Registry', 'Personnel files for civilian and junior ranks up to HCM.'],
        ['open', 'Open Registry', 'Personnel files for officers from AIP upwards.'],
        ['confidential', 'Confidential Registry', 'Authorised confidential copies of Open Registry files.'],
        ['pension', 'Pension Registry', 'Personnel files of retired officers transferred through an authorised process.'],
    ];
    $rst = $pdo->prepare("INSERT IGNORE INTO fm_registries (code,name,description) VALUES (?,?,?)");
    foreach ($registries as $r) $rst->execute($r);

    // Seed display rows for the standard rank bands; the classifier keeps these assignments fixed.
    $apRanks = ['CIVILIAN','SPC','PPC','PC','L/CPL','CPL','SGT','S/SGT','HC','HCM',
                'Private','Constable','Corporal','Sergeant'];
    $openRanks = ['AIP','IP','ASP','SP','SSP','ACP','CP','SCP','AIGP','CJS','DIGP','IGP','Inspector'];
    $kst = $pdo->prepare("INSERT IGNORE INTO fm_rank_registry_rules (rank,registry_code,notes) VALUES (?,?,?)");
    foreach ($apRanks as $rank) $kst->execute([$rank, 'ap', 'Junior rank — AP Registry']);
    foreach ($openRanks as $rank) $kst->execute([$rank, 'open', 'Officer rank — Open Registry']);

    $institutions = [
        ['IGG', 'Inspectorate of Government', 'igg'],
        ['MPS', 'Ministry of Public Service', 'mps'],
        ['MOIA', 'Ministry of Internal Affairs', 'moi'],
        ['COURTS', 'Courts of Law', 'court'],
    ];
    $ist = $pdo->prepare("INSERT IGNORE INTO fm_external_institutions (code,name,category) VALUES (?,?,?)");
    foreach ($institutions as $i) $ist->execute($i);

    // v27 — the registry records why a file is leaving and which office owns
    // the next action. These are reference rows only; administrators can edit
    // them from the File Management settings page.
    $reasons = [
        ['loan_application', 'Loan Application', 'File released to support a staff loan application.', 1, 1],
        ['transfer', 'Transfer', 'File released in support of a transfer action.', 1, 2],
        ['study_leave', 'Study Leave', 'File released for study leave processing.', 1, 3],
        ['study_permission', 'Study Permission', 'File released for study permission processing.', 1, 4],
        ['medical', 'Medical', 'File released for medical processing.', 1, 5],
        ['disciplinary', 'Disciplinary', 'File released for disciplinary processing.', 1, 6],
        ['other', 'Other', 'Any other registry-recorded reason.', 0, 7],
    ];
    $rst = $pdo->prepare("INSERT IGNORE INTO fm_movement_reasons
        (code,label,description,requires_action,sort_order) VALUES (?,?,?,?,?)");
    foreach ($reasons as $r) $rst->execute($r);

    $dirLookup = $pdo->prepare('SELECT id FROM directorates WHERE LOWER(name)=LOWER(?) OR LOWER(code)=LOWER(?) LIMIT 1');
    $offices = [
        ['CP_HRM', 'CP/HRM', 'Human Resource'],
        ['DIR_HRA', 'Director/HRA', 'Human Resource'],
        ['DIR_LEGAL', 'Director Legal', 'Legal'],
        ['CP_LEGAL', 'CP/Legal', 'Legal'],
    ];
    $ost = $pdo->prepare("INSERT IGNORE INTO fm_destination_offices
        (code,name,directorate_id,directorate_name) VALUES (?,?,?,?)");
    foreach ($offices as [$code, $name, $directorate]) {
        $dirLookup->execute([$directorate, $directorate]);
        $dirId = (int)$dirLookup->fetchColumn();
        $dirLookup->closeCursor();
        $ost->execute([$code, $name, $dirId ?: null, $directorate]);
    }

    if (function_exists('fm_default_permissions')) {
        foreach (fm_default_permissions() as $role => $perms) {
            $pst = $pdo->prepare("INSERT IGNORE INTO fm_permissions (role_code,permission_code,allowed) VALUES (?,?,1)");
            foreach ($perms as $perm) $pst->execute([$role, $perm]);
        }
    }

    $defaults = [
        'fm_elevated_lifetime' => '7200',   // hard ceiling: 2 hours
        'fm_elevated_idle'     => '900',    // 15 minutes of inactivity
        'fm_verify_max_attempts' => '5',
        'fm_verify_lockout_minutes' => '15',
        'fm_alert_approaching_days' => '7',
        'fm_inventory_stale_days' => '90',
        'fm_document_max_bytes' => '10485760',
        'fm_file_no_prefix' => 'UPF/FM',
        'fm_overdue_escalation_days' => '7',
    ];
    $sst = $pdo->prepare("INSERT IGNORE INTO fm_settings (`key`,`value`) VALUES (?,?)");
    foreach ($defaults as $k => $v) $sst->execute([$k, $v]);
}

/** Drops only this module's tables. Used by tools/file_migrate.php rollback. */
function fm_drop_tables(PDO $pdo): void {
    $names = [];
    foreach (fm_schema_statements() as $sql) {
        if (preg_match('/CREATE TABLE IF NOT EXISTS\s+`?([A-Za-z0-9_]+)`?/i', $sql, $m)) {
            $names[] = $m[1];
        }
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (array_reverse($names) as $name) {
        $pdo->exec("DROP TABLE IF EXISTS `{$name}`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $pdo->prepare("DELETE FROM schema_migrations WHERE version = ?")->execute([FM_SCHEMA_VERSION]);
}
