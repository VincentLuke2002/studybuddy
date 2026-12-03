<?php
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
        if (DB_SSL) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = getenv('DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt';
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $connectionError) {
            if ((int) ($connectionError->errorInfo[1] ?? 0) !== 1049) throw $connectionError;
            $server = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, $options);
            $database = str_replace('`', '``', DB_NAME);
            $server->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        }

        ensure_schema($pdo);

        return $pdo;
    } catch (PDOException $e) {
        $message = APP_ENV === 'production'
            ? 'Service temporarily unavailable.'
            : 'Database connection failed. Make sure MySQL is running in XAMPP and check includes/config.php.';

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $message . PHP_EOL);
            exit(1);
        }

        http_response_code(500);
        exit($message);
    }
}

function ensure_schema(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            first_name VARCHAR(80) NOT NULL,
            last_name VARCHAR(80) NOT NULL,
            school VARCHAR(160) NOT NULL,
            course_strand VARCHAR(160) NOT NULL,
            year_level VARCHAR(40) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            bio TEXT NULL,
            avatar_path VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS app_sessions (
            id VARCHAR(128) PRIMARY KEY,
            data MEDIUMBLOB NOT NULL,
            last_activity INT UNSIGNED NOT NULL,
            INDEX idx_app_sessions_activity (last_activity)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS stored_files (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            owner_id INT UNSIGNED NOT NULL,
            purpose ENUM('avatar','message') NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(100) NOT NULL,
            file_size INT UNSIGNED NOT NULL,
            content MEDIUMBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_stored_files_owner (owner_id, purpose),
            CONSTRAINT fk_stored_files_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS study_buddy_relationships (
            user_one_id INT UNSIGNED NOT NULL,
            user_two_id INT UNSIGNED NOT NULL,
            requested_by INT UNSIGNED NOT NULL,
            status ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            responded_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (user_one_id, user_two_id),
            INDEX idx_buddy_requests_inbox (status, requested_by, created_at),
            CONSTRAINT fk_buddy_one FOREIGN KEY (user_one_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_buddy_two FOREIGN KEY (user_two_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_buddy_requester FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT chk_buddy_pair CHECK (user_one_id < user_two_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS schema_migrations (
            migration_key VARCHAR(100) PRIMARY KEY,
            applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS study_sessions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            host_id INT UNSIGNED NOT NULL,
            title VARCHAR(180) NOT NULL,
            subject VARCHAR(120) NOT NULL,
            course_strand VARCHAR(160) NOT NULL,
            description TEXT NOT NULL,
            location VARCHAR(220) NOT NULL,
            session_date DATE NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            capacity INT UNSIGNED NOT NULL,
            estimated_expenses DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_study_sessions_host
                FOREIGN KEY (host_id) REFERENCES users(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_participants (
            session_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (session_id, user_id),
            CONSTRAINT fk_session_participants_session
                FOREIGN KEY (session_id) REFERENCES study_sessions(id)
                ON DELETE CASCADE,
            CONSTRAINT fk_session_participants_user
                FOREIGN KEY (user_id) REFERENCES users(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notifications (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            actor_id INT UNSIGNED NULL,
            session_id INT UNSIGNED NULL,
            title VARCHAR(160) NOT NULL,
            body VARCHAR(255) NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_notifications_user
                FOREIGN KEY (user_id) REFERENCES users(id)
                ON DELETE CASCADE,
            CONSTRAINT fk_notifications_actor
                FOREIGN KEY (actor_id) REFERENCES users(id)
                ON DELETE SET NULL,
            CONSTRAINT fk_notifications_session
                FOREIGN KEY (session_id) REFERENCES study_sessions(id)
                ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $addedEmailVerification = ensure_column($pdo, 'users', 'email_verified_at', 'TIMESTAMP NULL DEFAULT NULL AFTER email');
    ensure_column($pdo, 'users', 'last_login_at', 'TIMESTAMP NULL DEFAULT NULL AFTER password_hash');
    ensure_column($pdo, 'users', 'last_seen_at', 'TIMESTAMP NULL DEFAULT NULL AFTER last_login_at');
    ensure_column($pdo, 'users', 'location', "VARCHAR(160) NULL AFTER year_level");
    ensure_column($pdo, 'users', 'is_discoverable', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER location');
    ensure_column($pdo, 'users', 'show_online_status', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER is_discoverable');
    ensure_column($pdo, 'users', 'profile_visibility', "ENUM('public','buddies') NOT NULL DEFAULT 'public' AFTER show_online_status");
    ensure_column($pdo, 'users', 'message_privacy', "ENUM('buddies','nobody') NOT NULL DEFAULT 'buddies' AFTER profile_visibility");
    ensure_column($pdo, 'users', 'group_invite_privacy', "ENUM('everyone','buddies','nobody') NOT NULL DEFAULT 'everyone' AFTER message_privacy");
    ensure_column($pdo, 'users', 'show_school', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER group_invite_privacy');
    ensure_column($pdo, 'users', 'show_course', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER show_school');
    ensure_column($pdo, 'users', 'show_location', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER show_course');
    ensure_column($pdo, 'users', 'show_availability', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER show_location');
    ensure_column($pdo, 'users', 'notify_buddy_requests', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER show_availability');
    ensure_column($pdo, 'users', 'notify_session_invites', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER notify_buddy_requests');
    ensure_column($pdo, 'users', 'notify_mentions', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER notify_session_invites');
    ensure_column($pdo, 'study_sessions', 'join_mode', "ENUM('open','approval') NOT NULL DEFAULT 'open' AFTER capacity");
    if ($addedEmailVerification) {
        $pdo->exec('UPDATE users SET email_verified_at = NOW()');
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS account_tokens (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            purpose ENUM('verify_email', 'reset_password') NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_account_tokens_user_purpose (user_id, purpose),
            CONSTRAINT fk_account_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS login_attempts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_login_attempts_lookup (email, ip_address, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_invitations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            inviter_id INT UNSIGNED NOT NULL,
            invitee_id INT UNSIGNED NOT NULL,
            status ENUM('pending', 'accepted', 'declined', 'canceled') NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            responded_at DATETIME NULL,
            UNIQUE KEY unique_session_invitee (session_id, invitee_id),
            INDEX idx_invitation_inbox (invitee_id, status, created_at),
            CONSTRAINT fk_session_invitations_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_session_invitations_inviter FOREIGN KEY (inviter_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_session_invitations_invitee FOREIGN KEY (invitee_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS direct_messages (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            sender_id INT UNSIGNED NOT NULL,
            recipient_id INT UNSIGNED NOT NULL,
            body VARCHAR(2000) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            read_at DATETIME NULL,
            INDEX idx_dm_conversation (sender_id, recipient_id, created_at),
            INDEX idx_dm_inbox (recipient_id, read_at),
            CONSTRAINT fk_direct_messages_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_direct_messages_recipient FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_messages (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            sender_id INT UNSIGNED NOT NULL,
            body VARCHAR(2000) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_session_messages_feed (session_id, created_at),
            CONSTRAINT fk_session_messages_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_session_messages_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    ensure_column($pdo, 'direct_messages', 'reply_to_id', 'BIGINT UNSIGNED NULL AFTER body');
    ensure_column($pdo, 'direct_messages', 'edited_at', 'DATETIME NULL AFTER read_at');
    ensure_column($pdo, 'direct_messages', 'deleted_at', 'DATETIME NULL AFTER edited_at');
    ensure_column($pdo, 'direct_messages', 'attachment_path', 'VARCHAR(255) NULL AFTER deleted_at');
    ensure_column($pdo, 'direct_messages', 'attachment_name', 'VARCHAR(255) NULL AFTER attachment_path');
    ensure_column($pdo, 'direct_messages', 'attachment_mime', 'VARCHAR(100) NULL AFTER attachment_name');
    ensure_column($pdo, 'direct_messages', 'attachment_size', 'INT UNSIGNED NULL AFTER attachment_mime');
    ensure_column($pdo, 'session_messages', 'reply_to_id', 'BIGINT UNSIGNED NULL AFTER body');
    ensure_column($pdo, 'session_messages', 'edited_at', 'DATETIME NULL AFTER created_at');
    ensure_column($pdo, 'session_messages', 'deleted_at', 'DATETIME NULL AFTER edited_at');
    ensure_column($pdo, 'session_messages', 'attachment_path', 'VARCHAR(255) NULL AFTER deleted_at');
    ensure_column($pdo, 'session_messages', 'attachment_name', 'VARCHAR(255) NULL AFTER attachment_path');
    ensure_column($pdo, 'session_messages', 'attachment_mime', 'VARCHAR(100) NULL AFTER attachment_name');
    ensure_column($pdo, 'session_messages', 'attachment_size', 'INT UNSIGNED NULL AFTER attachment_mime');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_message_reads (
            session_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            last_read_message_id BIGINT UNSIGNED NULL,
            read_at DATETIME NOT NULL,
            PRIMARY KEY (session_id, user_id),
            CONSTRAINT fk_session_reads_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_session_reads_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_session_reads_message FOREIGN KEY (last_read_message_id) REFERENCES session_messages(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS saved_sessions (
            user_id INT UNSIGNED NOT NULL,
            session_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, session_id),
            CONSTRAINT fk_saved_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_saved_sessions_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_waitlist (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_waitlist_member (session_id, user_id),
            INDEX idx_waitlist_user (user_id, created_at),
            CONSTRAINT fk_waitlist_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_waitlist_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_blocks (
            blocker_id INT UNSIGNED NOT NULL,
            blocked_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (blocker_id, blocked_id),
            CONSTRAINT fk_user_blocks_blocker FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_user_blocks_blocked FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS reports (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            reporter_id INT UNSIGNED NOT NULL,
            target_user_id INT UNSIGNED NULL,
            session_id INT UNSIGNED NULL,
            reason ENUM('spam', 'harassment', 'unsafe', 'impersonation', 'other') NOT NULL,
            details VARCHAR(1000) NULL,
            status ENUM('open', 'reviewing', 'resolved', 'dismissed') NOT NULL DEFAULT 'open',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_reports_status (status, created_at),
            CONSTRAINT fk_reports_reporter FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_reports_target FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT fk_reports_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_resources (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            added_by INT UNSIGNED NOT NULL,
            label VARCHAR(160) NOT NULL,
            resource_url VARCHAR(1000) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_session_resources (session_id, created_at),
            CONSTRAINT fk_resources_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_resources_user FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_tasks (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            title VARCHAR(220) NOT NULL,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            completed_by INT UNSIGNED NULL,
            completed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_session_tasks (session_id, is_done, created_at),
            CONSTRAINT fk_tasks_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_tasks_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_tasks_completer FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_reminders (
            user_id INT UNSIGNED NOT NULL,
            session_id INT UNSIGNED NOT NULL,
            remind_minutes INT UNSIGNED NOT NULL DEFAULT 120,
            sent_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, session_id),
            INDEX idx_due_reminders (user_id, sent_at),
            CONSTRAINT fk_reminders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_reminders_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_availability (
            user_id INT UNSIGNED NOT NULL,
            weekday TINYINT UNSIGNED NOT NULL,
            period ENUM('morning','afternoon','evening') NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, weekday, period),
            INDEX idx_availability_match (weekday, period, user_id),
            CONSTRAINT fk_availability_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_announcements (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            author_id INT UNSIGNED NOT NULL,
            body VARCHAR(1000) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_session_announcements (session_id, created_at),
            CONSTRAINT fk_announcements_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_announcements_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_polls (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            question VARCHAR(300) NOT NULL,
            is_closed TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_session_polls (session_id, is_closed, created_at),
            CONSTRAINT fk_polls_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_polls_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_poll_options (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            poll_id BIGINT UNSIGNED NOT NULL,
            label VARCHAR(180) NOT NULL,
            position TINYINT UNSIGNED NOT NULL DEFAULT 0,
            CONSTRAINT fk_poll_options_poll FOREIGN KEY (poll_id) REFERENCES session_polls(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_poll_votes (
            poll_id BIGINT UNSIGNED NOT NULL,
            option_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (poll_id, user_id),
            INDEX idx_poll_votes_option (option_id),
            CONSTRAINT fk_poll_votes_poll FOREIGN KEY (poll_id) REFERENCES session_polls(id) ON DELETE CASCADE,
            CONSTRAINT fk_poll_votes_option FOREIGN KEY (option_id) REFERENCES session_poll_options(id) ON DELETE CASCADE,
            CONSTRAINT fk_poll_votes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_member_restrictions (
            session_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            removed_by INT UNSIGNED NOT NULL,
            reason VARCHAR(300) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (session_id, user_id),
            INDEX idx_removed_members_user (user_id, created_at),
            CONSTRAINT fk_restrictions_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_restrictions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_restrictions_remover FOREIGN KEY (removed_by) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_attendance (
            session_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            status ENUM('present','excused') NOT NULL DEFAULT 'present',
            checked_in_at DATETIME NULL,
            marked_by INT UNSIGNED NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (session_id, user_id),
            INDEX idx_attendance_user (user_id, status),
            CONSTRAINT fk_attendance_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_attendance_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_attendance_marker FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_join_requests (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            message VARCHAR(500) NULL,
            status ENUM('pending','approved','declined','canceled') NOT NULL DEFAULT 'pending',
            reviewed_by INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reviewed_at DATETIME NULL,
            UNIQUE KEY unique_session_join_request (session_id, user_id),
            INDEX idx_join_requests_host (session_id, status, created_at),
            INDEX idx_join_requests_user (user_id, status, created_at),
            CONSTRAINT fk_join_requests_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_join_requests_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_join_requests_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS message_reactions (
            context_type ENUM('direct','group') NOT NULL,
            message_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            emoji VARCHAR(16) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (context_type,message_id,user_id,emoji),
            INDEX idx_message_reactions (context_type,message_id),
            CONSTRAINT fk_message_reactions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS message_pins (
            context_type ENUM('direct','group') NOT NULL,
            message_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (context_type,message_id,user_id),
            INDEX idx_message_pins_user (user_id,context_type,created_at),
            CONSTRAINT fk_message_pins_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS message_typing (
            scope_key VARCHAR(80) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (scope_key,user_id),
            INDEX idx_message_typing_fresh (updated_at),
            CONSTRAINT fk_message_typing_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS personal_study_tasks (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            title VARCHAR(220) NOT NULL,
            subject VARCHAR(120) NULL,
            due_at DATETIME NULL,
            priority ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
            estimated_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 25,
            is_done TINYINT(1) NOT NULL DEFAULT 0,
            completed_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_personal_tasks_user (user_id, is_done, due_at, priority),
            CONSTRAINT fk_personal_tasks_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS focus_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            task_id BIGINT UNSIGNED NULL,
            duration_minutes SMALLINT UNSIGNED NOT NULL,
            completed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_focus_logs_user_date (user_id, completed_at),
            CONSTRAINT fk_focus_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_focus_logs_task FOREIGN KEY (task_id) REFERENCES personal_study_tasks(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS session_reviews (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            session_id INT UNSIGNED NOT NULL,
            reviewer_id INT UNSIGNED NOT NULL,
            reviewee_id INT UNSIGNED NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            feedback VARCHAR(600) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_session_review (session_id, reviewer_id, reviewee_id),
            INDEX idx_session_reviews_profile (reviewee_id, created_at),
            CONSTRAINT fk_session_reviews_session FOREIGN KEY (session_id) REFERENCES study_sessions(id) ON DELETE CASCADE,
            CONSTRAINT fk_session_reviews_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_session_reviews_reviewee FOREIGN KEY (reviewee_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT chk_session_review_rating CHECK (rating BETWEEN 1 AND 5)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    ensure_index($pdo, 'study_sessions', 'idx_sessions_schedule', '(session_date, start_time)');
    ensure_index($pdo, 'study_sessions', 'idx_sessions_course', '(course_strand)');
    ensure_index($pdo, 'session_participants', 'idx_participants_user', '(user_id, joined_at)');
    ensure_index($pdo, 'notifications', 'idx_notifications_inbox', '(user_id, is_read, created_at)');
    ensure_index($pdo, 'users', 'idx_users_discovery', '(is_discoverable, school, course_strand, location)');
    ensure_index($pdo, 'login_attempts', 'idx_login_attempts_cleanup', '(attempted_at)');
    ensure_index($pdo, 'direct_messages', 'idx_dm_reply', '(reply_to_id)');
    ensure_index($pdo, 'direct_messages', 'idx_dm_sender_feed', '(sender_id, recipient_id, id)');
    ensure_index($pdo, 'direct_messages', 'idx_dm_recipient_feed', '(recipient_id, sender_id, id)');
    ensure_index($pdo, 'session_messages', 'idx_group_reply', '(reply_to_id)');
    ensure_index($pdo, 'session_messages', 'idx_group_message_feed', '(session_id, id)');
    foreach (['direct_messages', 'session_messages'] as $messageTable) {
        ensure_column($pdo, $messageTable, 'client_request_id', 'CHAR(32) NULL');
        ensure_index($pdo, $messageTable, 'idx_message_request', '(sender_id, client_request_id)', true);
        ensure_index($pdo, $messageTable, 'idx_message_sender_time', '(sender_id, created_at)');
    }

    $migration = $pdo->prepare("INSERT IGNORE INTO schema_migrations (migration_key) VALUES ('20260904_existing_dm_buddies')");
    $migration->execute();
    if ($migration->rowCount()) {
        $pdo->exec("INSERT IGNORE INTO study_buddy_relationships (user_one_id,user_two_id,requested_by,status,responded_at)
            SELECT LEAST(sender_id,recipient_id),GREATEST(sender_id,recipient_id),MIN(sender_id),'accepted',NOW()
            FROM direct_messages WHERE sender_id<>recipient_id GROUP BY LEAST(sender_id,recipient_id),GREATEST(sender_id,recipient_id)");
    }

    $done = true;
}

function ensure_column(PDO $pdo, string $table, string $column, string $definition): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $stmt->execute([DB_NAME, $table, $column]);
    if ((int) $stmt->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        return true;
    }
    return false;
}

function ensure_index(PDO $pdo, string $table, string $index, string $columns, bool $unique = false): void
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND INDEX_NAME=?');
    $stmt->execute([DB_NAME, $table, $index]);
    if ((int)$stmt->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE `' . $table . '` ADD ' . ($unique ? 'UNIQUE ' : '') . "INDEX `{$index}` {$columns}");
    }
}
