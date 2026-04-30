<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('html_errors', 0); // ← IMPORTANT

require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

$userId = (int)$_SESSION['user_id'];

// ✅ Support JSON body
$raw = file_get_contents('php://input');
$jsonData = [];
if ($raw) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) $jsonData = $decoded;
}

// ✅ Combine: FormData + JSON + Querystring
$INPUT = array_merge($_GET ?? [], $_POST ?? [], $jsonData ?? []);

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = $INPUT['action'] ?? '';

// ---------- Router ----------
if ($method === 'POST') {
    if ($action === 'send')   { handleSendMessage($INPUT);   exit; }
    if ($action === 'edit')   { handleEditMessage($INPUT);   exit; }
    if ($action === 'delete') { handleDeleteMessage($INPUT); exit; }
    if ($action === 'markConversationSeen') { handleMarkConversationSeen($INPUT); exit; }

    echo json_encode([
        'success' => false,
        'message' => 'Invalid request (missing/unknown action)',
        'debug' => [
            'method' => $method,
            'contentType' => $_SERVER['CONTENT_TYPE'] ?? null,
            'receivedKeys' => array_keys($INPUT),
        ]
    ]);
    exit;
}

if ($method === 'GET') {
    if ($action === 'getMessages') { handleGetMessages($INPUT); exit; }
    if ($action === 'getNewMessages') { handleGetNewMessages($INPUT); exit; }
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid request method']);
exit;


// ---------- Helpers ----------
function toBool($v) {
    if (is_bool($v)) return $v;
    if (is_numeric($v)) return ((int)$v) === 1;
    $s = strtolower(trim((string)$v));
    return in_array($s, ['1','true','yes','on'], true);
}

function respondDbError($connOrStmt, $publicMsg = 'Database error') {
    $err = '';
    if ($connOrStmt instanceof mysqli_stmt) $err = $connOrStmt->error;
    elseif ($connOrStmt instanceof mysqli)  $err = $connOrStmt->error;
    echo json_encode(['success' => false, 'message' => $publicMsg, 'sqlError' => $err]);
}

function normalizeChannel($INPUT): string {
    // Prefer explicit channel
    if (!empty($INPUT['channel'])) {
        $ch = strtolower(trim((string)$INPUT['channel']));
        return ($ch === 'anon') ? 'anon' : 'nonanon';
    }
    // Backward compat: old toggle param isAnonymous
    $isAnon = toBool($INPUT['isAnonymous'] ?? '0');
    return $isAnon ? 'anon' : 'nonanon';
}

function getConversationIdIfExists(mysqli $conn, int $studentId, string $channel): int {
    $channel = ($channel === 'anon') ? 'anon' : 'nonanon';
    $stmt = $conn->prepare("SELECT conversation_id FROM conversations WHERE student_id=? AND channel=? LIMIT 1");
    if (!$stmt) return 0;
    $stmt->bind_param("is", $studentId, $channel);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ? (int)$row['conversation_id'] : 0;
}


// ---------- Handlers ----------

// ✅ SEND message to correct thread (anon/nonanon)
function handleSendMessage($INPUT) {
    global $userId;

    $message = sanitizeInput($INPUT['message'] ?? '');
    if ($message === '') {
        echo json_encode(['success' => false, 'message' => 'Message cannot be empty']);
        return;
    }

    $channel = normalizeChannel($INPUT); // anon | nonanon

    $conn = getDBConnection();
    if (!$conn) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        return;
    }

    // ✅ Create or reuse the correct conversation for this channel
    // (function must be added in config.php Step 3.1)
    $convoId = getOrCreateConversation($conn, $userId, $channel);

    // Chat ended markers are inserted only when admin marks the chat as resolved.
    // Do not insert a marker here, because sending a new student message should only reopen the chat.

    // ✅ Insert message into messages table
    $stmt = $conn->prepare("
        INSERT INTO messages (conversation_id, sender_role, sender_id, message_text, is_deleted, is_edited, created_at, status, delivered_at, seen_at)
        VALUES (?, 'student', ?, ?, 0, 0, NOW(), 'sent', NULL, NULL)
    ");
    if (!$stmt) {
        respondDbError($conn, 'Prepare failed');
        $conn->close();
        return;
    }

    $stmt->bind_param("iis", $convoId, $userId, $message);

    if (!$stmt->execute()) {
        respondDbError($stmt, 'Failed to send message');
        $stmt->close();
        $conn->close();
        return;
    }
    $stmt->close();

    // ✅ Update last_message_at so admin list sorts correctly
    // ✅ If this chat was already resolved, a new student message re-opens it for admin review
    $conn->query("
        UPDATE conversations
        SET is_approved = 0, approved_at = NULL, approved_by = NULL, last_message_at = NOW()
        WHERE conversation_id=" . (int)$convoId . "
    ");

    if (function_exists('logActivity')) {
        logActivity($conn, $userId, 'student', 'submit_feedback', 'message', (int)$convoId, $channel, 'Student sent feedback');
    }

    $conn->close();
    echo json_encode([
        'success' => true,
        'message' => 'Message sent successfully',
        'conversationId' => $convoId,
        'channel' => $channel
    ]);
}


// ✅ EDIT message (only student messages in this convo)
function handleEditMessage($INPUT) {
    global $userId;

    $messageId = (int)($INPUT['messageId'] ?? 0);
    $newMessage = sanitizeInput($INPUT['message'] ?? '');

    if ($messageId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid messageId']);
        return;
    }
    if ($newMessage === '') {
        echo json_encode(['success' => false, 'message' => 'Message cannot be empty']);
        return;
    }

    $conn = getDBConnection();
    if (!$conn) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        return;
    }

    $meta = null;
    $check = $conn->prepare("\n        SELECT m.is_deleted, m.conversation_id, c.channel\n        FROM messages m\n        INNER JOIN conversations c ON c.conversation_id = m.conversation_id\n        WHERE m.message_id=? AND m.sender_role='student' AND m.sender_id=?\n        LIMIT 1\n    ");
    if (!$check) {
        respondDbError($conn, 'Prepare failed');
        $conn->close();
        return;
    }

    $check->bind_param("ii", $messageId, $userId);
    $check->execute();
    $res = $check->get_result();
    $meta = $res ? $res->fetch_assoc() : null;
    $check->close();

    if (!$meta) {
        $conn->close();
        echo json_encode(['success' => false, 'message' => 'Message not found']);
        return;
    }
    if ((int)$meta['is_deleted'] === 1) {
        $conn->close();
        echo json_encode(['success' => false, 'message' => 'You cannot edit a deleted message']);
        return;
    }

    $stmt = $conn->prepare("\n        UPDATE messages\n        SET\n            original_message_text = CASE\n                WHEN original_message_text IS NULL OR original_message_text = ''\n                THEN message_text\n                ELSE original_message_text\n            END,\n            message_text = ?,\n            is_edited = 1,\n            edited_at = NOW()\n        WHERE message_id = ?\n          AND sender_role = 'student'\n          AND sender_id = ?\n          AND (is_deleted IS NULL OR is_deleted = 0)\n    ");
    if (!$stmt) {
        respondDbError($conn, 'Prepare failed');
        $conn->close();
        return;
    }

    $stmt->bind_param("sii", $newMessage, $messageId, $userId);

    if (!$stmt->execute()) {
        respondDbError($stmt, 'Failed to edit message');
        $stmt->close();
        $conn->close();
        return;
    }

    if ($stmt->affected_rows === 0) {
        $stmt->close();
        $conn->close();
        echo json_encode(['success' => false, 'message' => 'No changes were made or message not allowed']);
        return;
    }

    $stmt->close();

    if (function_exists('logActivity')) {
        logActivity(
            $conn,
            $userId,
            'student',
            'edit_feedback',
            'message',
            $messageId,
            $meta['channel'] ?? 'nonanon',
            'Student edited feedback'
        );
    }

    $conn->close();
    echo json_encode(['success' => true, 'message' => 'Message updated']);
}


// ✅ DELETE message (soft delete)
function handleDeleteMessage($INPUT) {
    global $userId;

    $messageId = (int)($INPUT['messageId'] ?? 0);

    if ($messageId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid messageId']);
        return;
    }

    $conn = getDBConnection();
    if (!$conn) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        return;
    }

    $meta = null;
    $metaStmt = $conn->prepare("\n        SELECT m.conversation_id, c.channel\n        FROM messages m\n        INNER JOIN conversations c ON c.conversation_id = m.conversation_id\n        WHERE m.message_id = ?\n          AND m.sender_role = 'student'\n          AND m.sender_id = ?\n          AND (m.is_deleted IS NULL OR m.is_deleted = 0)\n        LIMIT 1\n    ");
    if ($metaStmt) {
        $metaStmt->bind_param("ii", $messageId, $userId);
        $metaStmt->execute();
        $meta = $metaStmt->get_result()->fetch_assoc();
        $metaStmt->close();
    }

    if (!$meta) {
        $conn->close();
        echo json_encode(['success' => false, 'message' => 'Message not found or not allowed']);
        return;
    }

    $stmt = $conn->prepare("\n        UPDATE messages\n        SET is_deleted=1, deleted_at=NOW()\n        WHERE message_id=? AND sender_role='student' AND sender_id=?\n          AND (is_deleted IS NULL OR is_deleted = 0)\n    ");
    if (!$stmt) {
        respondDbError($conn, 'Prepare failed');
        $conn->close();
        return;
    }

    $stmt->bind_param("ii", $messageId, $userId);

    if (!$stmt->execute()) {
        respondDbError($stmt, 'Failed to delete message');
        $stmt->close();
        $conn->close();
        return;
    }

    if ($stmt->affected_rows === 0) {
        $stmt->close();
        $conn->close();
        echo json_encode(['success' => false, 'message' => 'Message not found or not allowed']);
        return;
    }

    $stmt->close();

    $convoId = (int)($meta['conversation_id'] ?? 0);
    if ($convoId > 0) {
        $markSeen = $conn->prepare("\n            UPDATE messages\n            SET\n                status = CASE WHEN sender_role='admin' AND COALESCE(status, 'sent') <> 'seen' THEN 'seen' ELSE COALESCE(status, 'sent') END,\n                delivered_at = CASE WHEN sender_role='admin' AND delivered_at IS NULL THEN NOW() ELSE delivered_at END,\n                seen_at = CASE WHEN sender_role='admin' AND seen_at IS NULL THEN NOW() ELSE seen_at END\n            WHERE conversation_id = ?\n              AND sender_role='admin'\n              AND (is_deleted IS NULL OR is_deleted = 0)\n        ");
        if ($markSeen) {
            $markSeen->bind_param("i", $convoId);
            $markSeen->execute();
            $markSeen->close();
        }
    }

    if (function_exists('logActivity')) {
        logActivity(
            $conn,
            $userId,
            'student',
            'delete_feedback',
            'message',
            $messageId,
            $meta['channel'] ?? 'nonanon',
            'Student deleted feedback'
        );
    }

    $conn->close();

    echo json_encode(['success' => true, 'message' => 'Message deleted']);
}


// ✅ GET messages for the selected channel thread
function handleGetMessages($INPUT) {
    global $userId;

    $channel = normalizeChannel($INPUT); // anon | nonanon

    $conn = getDBConnection();
    if (!$conn) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        return;
    }

    // IMPORTANT: for get, do NOT auto-create convo if none exists.
    $convoId = getConversationIdIfExists($conn, $userId, $channel);
    if ($convoId <= 0) {
        $conn->close();
        echo json_encode(['success' => true, 'channel' => $channel, 'conversationId' => 0, 'isApproved' => 0, 'approvedAt' => null, 'messages' => []]);
        return;
    }

    // Get display name for this convo
    $stmtHeader = $conn->prepare("
        SELECT c.channel, c.anon_alias, c.is_approved, c.approved_at, u.full_name
        FROM conversations c
        JOIN users u ON u.user_id = c.student_id
        WHERE c.conversation_id = ?
        LIMIT 1
    ");
    $displayName = "Student";
    $isApproved = 0;
    $approvedAt = null;
    if ($stmtHeader) {
    $stmtHeader->bind_param("i", $convoId);
    $stmtHeader->execute();
    $resH = $stmtHeader->get_result();

    if ($h = $resH->fetch_assoc()) {
        $isApproved = (int)($h['is_approved'] ?? 0);
        $approvedAt = $h['approved_at'] ?? null;
        if ($h['channel'] === 'anon') {
            $displayName = getOrCreateAnonymousAlias($conn, $userId);
        } else {
            $displayName = $h['full_name'] ?? 'Student';
        }
    }

    $stmtHeader->close();
}

    $stmt = $conn->prepare("
        SELECT message_id, sender_role, message_text, created_at, is_deleted, is_edited, deleted_at, edited_at,
               COALESCE(status, 'sent') AS status, delivered_at, seen_at
        FROM messages
        WHERE conversation_id = ?
        ORDER BY created_at ASC
    ");
    if (!$stmt) {
        respondDbError($conn, 'Prepare failed');
        $conn->close();
        return;
    }

    $stmt->bind_param("i", $convoId);
    $stmt->execute();
    $result = $stmt->get_result();

    $messages = [];
    while ($row = $result->fetch_assoc()) {
        $messages[] = [
            'messageId'   => (int)$row['message_id'],
            'senderRole'  => $row['sender_role'], // student/admin
            'senderName'  => ($row['sender_role'] === 'admin') ? 'Admin' : $displayName,
            'message'     => $row['message_text'],
            'createdAt'   => $row['created_at'],
            'isDeleted'   => ((int)$row['is_deleted'] === 1 ? 1 : 0),
            'isEdited'    => ((int)$row['is_edited'] === 1 ? 1 : 0),
            'deletedAt'   => $row['deleted_at'],
            'editedAt'    => $row['edited_at'],
            'status'      => $row['status'] ?? 'sent',
            'deliveredAt' => $row['delivered_at'] ?? null,
            'seenAt'      => $row['seen_at'] ?? null,
        ];
    }

    $stmt->close();

    $markSeen = $conn->prepare("
        UPDATE messages
        SET
            status = CASE WHEN sender_role='admin' AND COALESCE(status, 'sent') <> 'seen' THEN 'seen' ELSE COALESCE(status, 'sent') END,
            delivered_at = CASE WHEN sender_role='admin' AND delivered_at IS NULL THEN NOW() ELSE delivered_at END,
            seen_at = CASE WHEN sender_role='admin' AND seen_at IS NULL THEN NOW() ELSE seen_at END
        WHERE conversation_id = ?
          AND sender_role='admin'
          AND (is_deleted IS NULL OR is_deleted = 0)
    ");
    if ($markSeen) {
        $markSeen->bind_param("i", $convoId);
        $markSeen->execute();
        $markSeen->close();
    }

    $conn->close();

    echo json_encode([
        'success' => true,
        'channel' => $channel,
        'conversationId' => $convoId,
        'isApproved' => $isApproved,
        'approvedAt' => $approvedAt,
        'messages' => $messages
    ]);
}

function handleGetNewMessages($INPUT) {
    global $userId;

    $channel = normalizeChannel($INPUT);
    $lastId = (int)($INPUT['lastId'] ?? 0);

    $conn = getDBConnection();
    if (!$conn) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        return;
    }

    $convoId = getConversationIdIfExists($conn, $userId, $channel);
    if ($convoId <= 0) {
        $conn->close();
        echo json_encode(['success' => true, 'channel' => $channel, 'conversationId' => 0, 'isApproved' => 0, 'approvedAt' => null, 'messages' => []]);
        return;
    }

    $displayName = 'Student';
    $isApproved = 0;
    $approvedAt = null;
    $stmtHeader = $conn->prepare("\n        SELECT c.channel, c.is_approved, c.approved_at, u.full_name\n        FROM conversations c\n        JOIN users u ON u.user_id = c.student_id\n        WHERE c.conversation_id = ?\n        LIMIT 1\n    ");
    if ($stmtHeader) {
        $stmtHeader->bind_param("i", $convoId);
        $stmtHeader->execute();
        $resH = $stmtHeader->get_result();
        if ($h = $resH->fetch_assoc()) {
            $isApproved = (int)($h['is_approved'] ?? 0);
            $approvedAt = $h['approved_at'] ?? null;
            $displayName = ($h['channel'] === 'anon') ? getOrCreateAnonymousAlias($conn, $userId) : ($h['full_name'] ?? 'Student');
        }
        $stmtHeader->close();
    }

    $stmt = $conn->prepare("\n        SELECT message_id, sender_role, message_text, created_at, is_deleted, is_edited, deleted_at, edited_at,\n               COALESCE(status, 'sent') AS status, delivered_at, seen_at\n        FROM messages\n        WHERE conversation_id = ? AND message_id > ?\n        ORDER BY message_id ASC\n    ");
    if (!$stmt) {
        respondDbError($conn, 'Prepare failed');
        $conn->close();
        return;
    }

    $stmt->bind_param("ii", $convoId, $lastId);
    $stmt->execute();
    $result = $stmt->get_result();

    $messages = [];
    while ($row = $result->fetch_assoc()) {
        $messages[] = [
            'messageId'   => (int)$row['message_id'],
            'senderRole'  => $row['sender_role'],
            'senderName'  => ($row['sender_role'] === 'admin') ? 'Admin' : $displayName,
            'message'     => $row['message_text'],
            'createdAt'   => $row['created_at'],
            'isDeleted'   => ((int)$row['is_deleted'] === 1 ? 1 : 0),
            'isEdited'    => ((int)$row['is_edited'] === 1 ? 1 : 0),
            'deletedAt'   => $row['deleted_at'],
            'editedAt'    => $row['edited_at'],
            'status'      => $row['status'] ?? 'sent',
            'deliveredAt' => $row['delivered_at'] ?? null,
            'seenAt'      => $row['seen_at'] ?? null,
        ];
    }
    $stmt->close();

    $markSeen = $conn->prepare("\n        UPDATE messages\n        SET\n            status = CASE WHEN sender_role='admin' AND COALESCE(status, 'sent') <> 'seen' THEN 'seen' ELSE COALESCE(status, 'sent') END,\n            delivered_at = CASE WHEN sender_role='admin' AND delivered_at IS NULL THEN NOW() ELSE delivered_at END,\n            seen_at = CASE WHEN sender_role='admin' AND seen_at IS NULL THEN NOW() ELSE seen_at END\n        WHERE conversation_id = ?\n          AND sender_role='admin'\n          AND message_id > ?\n          AND (is_deleted IS NULL OR is_deleted = 0)\n    ");
    if ($markSeen) {
        $markSeen->bind_param("ii", $convoId, $lastId);
        $markSeen->execute();
        $markSeen->close();
    }

    $conn->close();

    echo json_encode([
        'success' => true,
        'channel' => $channel,
        'conversationId' => $convoId,
        'isApproved' => $isApproved,
        'approvedAt' => $approvedAt,
        'messages' => $messages
    ]);
}

function handleMarkConversationSeen($INPUT) {
    global $userId;

    $channel = normalizeChannel($INPUT);
    $conn = getDBConnection();
    if (!$conn) {
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        return;
    }

    $convoId = getConversationIdIfExists($conn, $userId, $channel);
    if ($convoId <= 0) {
        $conn->close();
        echo json_encode(['success' => true]);
        return;
    }

    $stmt = $conn->prepare("\n        UPDATE messages\n        SET\n            status = CASE WHEN sender_role='admin' AND COALESCE(status, 'sent') <> 'seen' THEN 'seen' ELSE COALESCE(status, 'sent') END,\n            delivered_at = CASE WHEN sender_role='admin' AND delivered_at IS NULL THEN NOW() ELSE delivered_at END,\n            seen_at = CASE WHEN sender_role='admin' AND seen_at IS NULL THEN NOW() ELSE seen_at END\n        WHERE conversation_id = ?\n          AND sender_role='admin'\n          AND (is_deleted IS NULL OR is_deleted = 0)\n    ");
    if (!$stmt) {
        respondDbError($conn, 'Prepare failed');
        $conn->close();
        return;
    }
    $stmt->bind_param("i", $convoId);
    $stmt->execute();
    $stmt->close();
    $conn->close();

    echo json_encode(['success' => true]);
}

?>
