-- ==========================================
-- DIGITAL SUGGESTION BOX - SUPER ADMIN UPDATE
-- ==========================================

ALTER TABLE users
MODIFY COLUMN role VARCHAR(30) NOT NULL DEFAULT 'student';

ALTER TABLE users
ADD COLUMN IF NOT EXISTS anonymous_alias VARCHAR(255) NULL AFTER role,
ADD COLUMN IF NOT EXISTS is_suspended TINYINT(1) NOT NULL DEFAULT 0 AFTER anonymous_alias,
ADD COLUMN IF NOT EXISTS suspension_reason VARCHAR(255) NULL AFTER is_suspended,
ADD COLUMN IF NOT EXISTS suspended_until DATETIME NULL AFTER suspension_reason,
ADD COLUMN IF NOT EXISTS suspension_note TEXT NULL AFTER suspended_until;

ALTER TABLE conversations
ADD COLUMN IF NOT EXISTS is_approved TINYINT(1) NOT NULL DEFAULT 0,
ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL,
ADD COLUMN IF NOT EXISTS approved_by INT NULL;

ALTER TABLE messages
ADD COLUMN IF NOT EXISTS original_message_text TEXT NULL AFTER message_text,
ADD COLUMN IF NOT EXISTS edited_at DATETIME NULL AFTER is_edited,
ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL AFTER is_deleted;

CREATE TABLE IF NOT EXISTS activity_logs (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    role VARCHAR(30) NOT NULL,
    display_name VARCHAR(255) NOT NULL,
    real_name VARCHAR(255) NOT NULL,
    action VARCHAR(100) NOT NULL,
    target_type VARCHAR(100) DEFAULT 'system',
    target_id INT NULL,
    channel VARCHAR(20) DEFAULT 'nonanon',
    description TEXT NULL,
    is_reported TINYINT(1) NOT NULL DEFAULT 0,
    report_reason TEXT NULL,
    reported_by INT NULL,
    show_real_name TINYINT(1) NOT NULL DEFAULT 0,
    is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_activity_logs_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS message_reports (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    message_id INT NOT NULL,
    conversation_id INT NOT NULL,
    student_id INT NOT NULL,
    reported_by_admin_id INT NOT NULL,
    report_reason VARCHAR(100) NOT NULL,
    report_note TEXT NULL,
    status ENUM('pending','dismissed','suspended') NOT NULL DEFAULT 'pending',
    reveal_identity TINYINT(1) NOT NULL DEFAULT 0,
    revealed_at DATETIME NULL,
    revealed_by INT NULL,
    reviewed_at DATETIME NULL,
    reviewed_by INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_message_pending_report (message_id, reported_by_admin_id),
    KEY idx_report_status (status),
    CONSTRAINT fk_message_reports_message FOREIGN KEY (message_id) REFERENCES messages(message_id) ON DELETE CASCADE,
    CONSTRAINT fk_message_reports_conversation FOREIGN KEY (conversation_id) REFERENCES conversations(conversation_id) ON DELETE CASCADE,
    CONSTRAINT fk_message_reports_student FOREIGN KEY (student_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_message_reports_admin FOREIGN KEY (reported_by_admin_id) REFERENCES users(user_id) ON DELETE CASCADE
);

INSERT INTO users (full_name, email, password_hash, role, is_verified, created_at)
SELECT 'System Super Admin', 'superadmin@panpacificu.edu.ph', '$2y$10$K0HhCqPd4.kc1I9g0wNfVeyhXupCSvJzpuG1HsfrN7kYM/qfNwCuK', 'super_admin', 1, NOW()
WHERE NOT EXISTS (
    SELECT 1 FROM users WHERE email = 'superadmin@panpacificu.edu.ph'
);
