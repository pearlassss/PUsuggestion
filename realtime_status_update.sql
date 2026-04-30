
ALTER TABLE messages
  ADD COLUMN status ENUM('sent','delivered','seen') NOT NULL DEFAULT 'sent' AFTER edited_at,
  ADD COLUMN delivered_at DATETIME NULL AFTER status,
  ADD COLUMN seen_at DATETIME NULL AFTER delivered_at;

UPDATE messages
SET status = 'seen',
    delivered_at = COALESCE(delivered_at, created_at),
    seen_at = COALESCE(seen_at, created_at)
WHERE sender_role = 'student';

UPDATE messages
SET status = 'sent'
WHERE sender_role = 'admin' AND (status IS NULL OR status = '');
