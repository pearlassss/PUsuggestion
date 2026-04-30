<?php
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

function json_out($arr, $code = 200){
  http_response_code($code);
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
  json_out(['success' => false, 'message' => 'Not authenticated'], 401);
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

switch ($action) {
  case 'getAnalytics':
    handleGetAnalytics();
    break;
  case 'listConversations':
    handleListConversations();
    break;
  case 'getConversation':
    handleGetConversation();
    break;
  case 'sendMessage':
    handleSendMessage();
    break;
  case 'editMessage':
    handleEditMessage();
    break;
  case 'deleteMessage':
    handleDeleteMessage();
    break;
  case 'reportMessage':
    handleReportMessage();
    break;
  case 'approveConversation':
    handleApproveConversation();
    break;
  case 'getNewMessages':
    handleGetNewMessages();
    break;
  case 'markConversationSeen':
    handleMarkConversationSeen();
    break;
  default:
    json_out(['success' => false, 'message' => 'Invalid action'], 400);
}

function buildDateCondition($columnName, &$types, &$params) {
  $date = trim($_GET['date'] ?? '');
  if ($date === '') {
    return '';
  }

  $types .= 's';
  $params[] = $date;
  return " AND DATE($columnName) = ? ";
}

function handleGetAnalytics(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);

  $types1 = '';
  $params1 = [];
  $extraConversationWhere = buildDateCondition('c.created_at', $types1, $params1);

  $sqlConvo = "
    SELECT
      SUM(CASE WHEN c.channel = 'anon' THEN 1 ELSE 0 END) AS anonymous_count,
      SUM(CASE WHEN c.channel = 'nonanon' THEN 1 ELSE 0 END) AS nonanonymous_count
    FROM conversations c
    WHERE 1=1
    $extraConversationWhere
  ";

  $stmt1 = $conn->prepare($sqlConvo);
  if (!$stmt1) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  if ($types1 !== '') {
    $stmt1->bind_param($types1, ...$params1);
  }

  if (!$stmt1->execute()) {
    $err = $stmt1->error;
    $stmt1->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'Query failed','error'=>$err], 500);
  }

  $res1 = $stmt1->get_result();
  $convoCounts = $res1 ? ($res1->fetch_assoc() ?: []) : [];
  $stmt1->close();

  $types2 = '';
  $params2 = [];
  $extraConversationStatusWhere = buildDateCondition('c.last_message_at', $types2, $params2);

  $sqlStatus = "
    SELECT
      SUM(CASE WHEN c.is_approved = 0 THEN 1 ELSE 0 END) AS pending_count,

SUM(CASE WHEN c.is_approved = 1 THEN 1 ELSE 0 END) AS approved_count
    FROM conversations c
    WHERE 1=1
    $extraConversationStatusWhere
  ";

  $stmt2 = $conn->prepare($sqlStatus);
  if (!$stmt2) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  if ($types2 !== '') {
    $stmt2->bind_param($types2, ...$params2);
  }

  if (!$stmt2->execute()) {
    $err = $stmt2->error;
    $stmt2->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'Query failed','error'=>$err], 500);
  }

  $res2 = $stmt2->get_result();
  $statusCounts = $res2 ? ($res2->fetch_assoc() ?: []) : [];
  $stmt2->close();

  $conn->close();

  json_out([
    'success' => true,
    'analytics' => [
      'anonymous' => (int)($convoCounts['anonymous_count'] ?? 0),
      'nonAnonymous' => (int)($convoCounts['nonanonymous_count'] ?? 0),
      'pending' => (int)($statusCounts['pending_count'] ?? 0),
      'approved' => (int)($statusCounts['approved_count'] ?? 0),
    ]
  ]);
}

function handleListConversations(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);

  $filter = strtolower(trim($_GET['filter'] ?? 'all'));
  $date = trim($_GET['date'] ?? '');

  $where = [];
  $types = '';
  $params = [];

  if ($filter === 'anonymous') {
    $where[] = "c.channel = ?";
    $types .= 's';
    $params[] = 'anon';
  } elseif ($filter === 'nonanonymous') {
    $where[] = "c.channel = ?";
    $types .= 's';
    $params[] = 'nonanon';
  } elseif ($filter === 'pending') {
    // Pending means not resolved. Even if the admin replied before,
    // a new student message after resolve sets this back to 0.
    $where[] = "c.is_approved = 0";
  } elseif ($filter === 'approved') {
    $where[] = "c.is_approved = 1";
  }

  if ($date !== '') {
    $where[] = "DATE(c.last_message_at) = ?";
    $types .= 's';
    $params[] = $date;
  }

  $whereSql = '';
  if (!empty($where)) {
    $whereSql = ' WHERE ' . implode(' AND ', $where);
  }

  $sql = "
    SELECT
      c.conversation_id,
      c.student_id,
      c.channel,
      c.anon_alias,
      c.last_message_at,
      u.full_name,
      u.email,
      (
        SELECT COUNT(*)
        FROM messages m
        WHERE m.conversation_id = c.conversation_id
          AND (m.is_deleted IS NULL OR m.is_deleted = 0)
      ) AS message_count,
      (
        SELECT m.message_text
        FROM messages m
        WHERE m.conversation_id = c.conversation_id
          AND (m.is_deleted IS NULL OR m.is_deleted = 0)
          AND m.message_text <> '__CHAT_RESOLVED_MARKER__'
        ORDER BY m.created_at DESC, m.message_id DESC
        LIMIT 1
      ) AS last_preview,
      (
        SELECT m.sender_role
        FROM messages m
        WHERE m.conversation_id = c.conversation_id
          AND (m.is_deleted IS NULL OR m.is_deleted = 0)
          AND m.message_text <> '__CHAT_RESOLVED_MARKER__'
        ORDER BY m.created_at DESC, m.message_id DESC
        LIMIT 1
      ) AS last_sender
    FROM conversations c
    JOIN users u ON u.user_id = c.student_id
    $whereSql
    ORDER BY c.last_message_at DESC, c.conversation_id DESC
    LIMIT 200
  ";

  $stmt = $conn->prepare($sql);
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  if ($types !== '') {
    $stmt->bind_param($types, ...$params);
  }

  if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'Query failed','error'=>$err], 500);
  }

  $res = $stmt->get_result();

  $items = [];
  while ($row = $res->fetch_assoc()) {
    $isAnon = ($row['channel'] === 'anon');

    if ($isAnon) {
      $displayName = getOrCreateAnonymousAlias($conn, (int)$row['student_id']);
    } else {
      $displayName = $row['full_name'] ?? 'Unknown';
    }

    $items[] = [
      'conversationId' => (int)$row['conversation_id'],
      'channel' => $row['channel'],
      'isAnonymous' => $isAnon ? 1 : 0,
      'senderName' => $displayName,
      'email' => $isAnon ? '' : ($row['email'] ?? ''),
      'createdAt' => $row['last_message_at'] ?? null,
      'lastPreview' => $row['last_preview'] ?? '',
      'lastSender' => $row['last_sender'] ?? '',
      'messageCount' => (int)($row['message_count'] ?? 0),
    ];
  }

  $stmt->close();
  $conn->close();

  json_out(['success'=>true,'messages'=>$items]);
}

function handleGetConversation(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);

  $conversationId = (int)($_GET['conversationId'] ?? 0);
  if ($conversationId <= 0) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Invalid conversationId'], 400);
  }

  $stmt = $conn->prepare("
  SELECT c.channel, c.anon_alias, c.student_id, c.is_approved, u.full_name, u.email
  FROM conversations c
  JOIN users u ON u.user_id = c.student_id
  WHERE c.conversation_id = ?
  LIMIT 1
");
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  $stmt->bind_param("i", $conversationId);
  $stmt->execute();
  $res = $stmt->get_result();
  $hdr = $res ? $res->fetch_assoc() : null;
  $stmt->close();

  if (!$hdr) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Conversation not found'], 404);
  }

  $isAnon = ($hdr['channel'] === 'anon');
  if ($isAnon) {
    $displayName = getOrCreateAnonymousAlias($conn, (int)($hdr['student_id'] ?? 0));
  } else {
    $displayName = $hdr['full_name'] ?? 'Unknown';
  }

  $adminId = (int)($_SESSION['user_id'] ?? 0);

  $stmt2 = $conn->prepare("
  SELECT message_id, sender_role, sender_id, message_text, original_message_text, created_at, is_deleted, is_edited, deleted_at, edited_at,
         COALESCE(status, 'sent') AS status, delivered_at, seen_at
  FROM messages
  WHERE conversation_id = ?
  ORDER BY created_at ASC, message_id ASC
");
  if (!$stmt2) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  $stmt2->bind_param("i", $conversationId);
  $stmt2->execute();
  $rres = $stmt2->get_result();

  $msgs = [];
  while ($m = $rres->fetch_assoc()) {
    $isOwnAdminMessage = ($m['sender_role'] === 'admin' && (int)$m['sender_id'] === $adminId);

    $msgs[] = [
      'messageId' => (int)$m['message_id'],
      'senderRole' => $m['sender_role'],
      'senderId' => (int)$m['sender_id'],
      'senderName' => ($m['sender_role'] === 'admin') ? 'Admin' : $displayName,
      'message' => $m['message_text'],
      'originalMessage' => $m['original_message_text'] ?? null,
      'createdAt' => $m['created_at'],
      'isDeleted' => ((int)($m['is_deleted'] ?? 0) === 1) ? 1 : 0,
      'isEdited' => ((int)($m['is_edited'] ?? 0) === 1) ? 1 : 0,
      'deletedAt' => $m['deleted_at'] ?? null,
      'editedAt' => $m['edited_at'] ?? null,
      'canEdit' => $isOwnAdminMessage ? 1 : 0,
      'canDelete' => $isOwnAdminMessage ? 1 : 0,
      'status' => $m['status'] ?? 'sent',
      'deliveredAt' => $m['delivered_at'] ?? null,
      'seenAt' => $m['seen_at'] ?? null
    ];
  }

  $stmt2->close();

  $markSeen = $conn->prepare("
    UPDATE messages
    SET
      status = CASE WHEN sender_role = 'student' AND COALESCE(status, 'sent') <> 'seen' THEN 'seen' ELSE COALESCE(status, 'sent') END,
      delivered_at = CASE WHEN sender_role = 'student' AND delivered_at IS NULL THEN NOW() ELSE delivered_at END,
      seen_at = CASE WHEN sender_role = 'student' AND seen_at IS NULL THEN NOW() ELSE seen_at END
    WHERE conversation_id = ?
      AND sender_role = 'student'
      AND (is_deleted IS NULL OR is_deleted = 0)
  ");
  if ($markSeen) {
    $markSeen->bind_param("i", $conversationId);
    $markSeen->execute();
    $markSeen->close();
  }

  $conn->close();

  json_out([
  'success' => true,
  'conversation' => [
    'conversationId' => $conversationId,
    'channel' => $hdr['channel'],
    'senderName' => $displayName,
    'email' => $isAnon ? '' : ($hdr['email'] ?? ''),
    'is_approved' => (int)($hdr['is_approved'] ?? 0)
  ],
  'thread' => $msgs
]);
}

function handleSendMessage(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);

  $conversationId = (int)($_POST['conversationId'] ?? 0);
  $reply = trim($_POST['reply'] ?? '');

  if ($conversationId <= 0 || $reply === '') {
    $conn->close();
    json_out(['success'=>false,'message'=>'Missing conversationId or reply'], 400);
  }

  $adminId = (int)($_SESSION['user_id'] ?? 0);

  $stmt = $conn->prepare("
    INSERT INTO messages (conversation_id, sender_role, sender_id, message_text, created_at, is_deleted, is_edited, status, delivered_at, seen_at)
    VALUES (?, 'admin', ?, ?, NOW(), 0, 0, 'sent', NULL, NULL)
  ");
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  $stmt->bind_param("iis", $conversationId, $adminId, $reply);
  if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'Failed to send','error'=>$err], 500);
  }

  $stmt->close();

  $conn->query("UPDATE conversations SET last_message_at = NOW() WHERE conversation_id=".(int)$conversationId);

  if (function_exists('logActivity')) {
    logActivity($conn, $adminId, 'admin', 'reply_feedback', 'conversation', (int)$conversationId, 'nonanon', 'Admin replied to feedback');
  }

  $conn->close();
  json_out(['success'=>true]);
}

function handleEditMessage(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);

  $messageId = (int)($_POST['messageId'] ?? 0);
  $message = trim($_POST['message'] ?? '');
  $adminId = (int)($_SESSION['user_id'] ?? 0);

  if ($messageId <= 0 || $message === '') {
    $conn->close();
    json_out(['success'=>false,'message'=>'Missing messageId or message'], 400);
  }

  $meta = null;
  $metaStmt = $conn->prepare("\n    SELECT m.message_id, m.conversation_id, c.channel\n    FROM messages m\n    INNER JOIN conversations c ON c.conversation_id = m.conversation_id\n    WHERE m.message_id = ?\n      AND m.sender_role = 'admin'\n      AND m.sender_id = ?\n      AND (m.is_deleted IS NULL OR m.is_deleted = 0)\n    LIMIT 1\n  ");
  if ($metaStmt) {
    $metaStmt->bind_param('ii', $messageId, $adminId);
    $metaStmt->execute();
    $meta = $metaStmt->get_result()->fetch_assoc();
    $metaStmt->close();
  }

  if (!$meta) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Message not found or not allowed'], 403);
  }

  $stmt = $conn->prepare("\n    UPDATE messages\n    SET \n      original_message_text = CASE\n        WHEN original_message_text IS NULL OR original_message_text = ''\n        THEN message_text\n        ELSE original_message_text\n      END,\n      message_text = ?,\n      is_edited = 1,\n      edited_at = NOW()\n    WHERE message_id = ?\n      AND sender_role = 'admin'\n      AND sender_id = ?\n      AND (is_deleted IS NULL OR is_deleted = 0)\n  ");
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  $stmt->bind_param("sii", $message, $messageId, $adminId);

  if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'Failed to edit message','error'=>$err], 500);
  }

  if ($stmt->affected_rows === 0) {
    $stmt->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'No changes were made or message not allowed'], 403);
  }

  $stmt->close();

  if (function_exists('logActivity')) {
    logActivity(
      $conn,
      $adminId,
      'admin',
      'edit_message',
      'message',
      $messageId,
      $meta['channel'] ?? 'nonanon',
      'Admin edited a message'
    );
  }

  $conn->close();
  json_out(['success'=>true, 'message'=>'Admin message edited successfully']);
}

function handleDeleteMessage(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);

  $messageId = (int)($_POST['messageId'] ?? 0);
  $adminId = (int)($_SESSION['user_id'] ?? 0);

  if ($messageId <= 0) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Missing messageId'], 400);
  }

  $meta = null;
  $metaStmt = $conn->prepare("\n    SELECT m.message_id, m.conversation_id, c.channel\n    FROM messages m\n    INNER JOIN conversations c ON c.conversation_id = m.conversation_id\n    WHERE m.message_id = ?\n      AND m.sender_role = 'admin'\n      AND m.sender_id = ?\n      AND (m.is_deleted IS NULL OR m.is_deleted = 0)\n    LIMIT 1\n  ");
  if ($metaStmt) {
    $metaStmt->bind_param('ii', $messageId, $adminId);
    $metaStmt->execute();
    $meta = $metaStmt->get_result()->fetch_assoc();
    $metaStmt->close();
  }

  if (!$meta) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Message not found or not allowed'], 403);
  }

  $stmt = $conn->prepare("\n    UPDATE messages\n    SET is_deleted = 1,\n        deleted_at = NOW()\n    WHERE message_id = ?\n      AND sender_role = 'admin'\n      AND sender_id = ?\n      AND (is_deleted IS NULL OR is_deleted = 0)\n  ");
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  $stmt->bind_param("ii", $messageId, $adminId);

  if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'Failed to delete message','error'=>$err], 500);
  }

  if ($stmt->affected_rows === 0) {
    $stmt->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'Message not found or not allowed'], 403);
  }

  $stmt->close();

  if (function_exists('logActivity')) {
    logActivity(
      $conn,
      $adminId,
      'admin',
      'delete_message',
      'message',
      $messageId,
      $meta['channel'] ?? 'nonanon',
      'Admin deleted a message'
    );
  }

  $conn->close();
  json_out(['success'=>true, 'message'=>'Admin message deleted successfully']);
}


function handleReportMessage(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);
  $messageId = (int)($_POST['messageId'] ?? 0);
  $reason = strtolower(trim($_POST['reason'] ?? 'other'));
  $note = trim($_POST['note'] ?? '');
  $adminId = (int)($_SESSION['user_id'] ?? 0);
  if ($messageId <= 0) { $conn->close(); json_out(['success'=>false,'message'=>'Invalid messageId'],400); }
  if (!in_array($reason, ['harassment','badwords','spam','offensive','other'], true)) $reason = 'other';

  $stmt = $conn->prepare("SELECT m.message_id, m.conversation_id, c.student_id, c.channel, m.message_text FROM messages m INNER JOIN conversations c ON m.conversation_id = c.conversation_id WHERE m.message_id = ? AND m.sender_role = 'student' LIMIT 1");
  if (!$stmt) { $err = $conn->error; $conn->close(); json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err],500); }
  $stmt->bind_param('i', $messageId); $stmt->execute(); $res = $stmt->get_result(); $row = $res ? $res->fetch_assoc() : null; $stmt->close();
  if (!$row) { $conn->close(); json_out(['success'=>false,'message'=>'Student message not found'],404); }

  $check = $conn->prepare("SELECT report_id FROM message_reports WHERE message_id = ? AND reported_by_admin_id = ? LIMIT 1");
  if (!$check) { $err = $conn->error; $conn->close(); json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err],500); }
  $check->bind_param('ii', $messageId, $adminId); $check->execute(); $existing = $check->get_result()->fetch_assoc(); $check->close();

  if ($existing) {
    $stmt = $conn->prepare("UPDATE message_reports SET report_type = ?, report_details = ?, reported_message_text = ?, channel = ?, status = 'pending', reviewed_at = NULL, reviewed_by_super_admin_id = NULL WHERE report_id = ?");
    if (!$stmt) { $err = $conn->error; $conn->close(); json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err],500); }
    $stmt->bind_param('ssssi', $reason, $note, $row['message_text'], $row['channel'], $existing['report_id']);
  } else {
    $stmt = $conn->prepare("INSERT INTO message_reports (message_id, conversation_id, student_id, reported_by_admin_id, report_type, report_details, reported_message_text, channel, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())");
    if (!$stmt) { $err = $conn->error; $conn->close(); json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err],500); }
    $stmt->bind_param('iiiissss', $row['message_id'], $row['conversation_id'], $row['student_id'], $adminId, $reason, $note, $row['message_text'], $row['channel']);
  }

  if (!$stmt->execute()) { $err = $stmt->error; $stmt->close(); $conn->close(); json_out(['success'=>false,'message'=>'Failed to report message','error'=>$err],500); }
  $stmt->close();
  if (function_exists('logActivity')) logActivity($conn, (int)$row['student_id'], 'student', 'message_reported', 'message', (int)$messageId, (string)($row['channel'] ?? 'anon'), 'Student message reported: '.$reason);
  $conn->close();
  json_out(['success'=>true,'message'=>'Message report sent to super admin']);
}


function handleGetNewMessages(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);

  $conversationId = (int)($_GET['conversationId'] ?? 0);
  $lastId = (int)($_GET['lastId'] ?? 0);
  if ($conversationId <= 0) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Invalid conversationId'], 400);
  }

  $stmtHdr = $conn->prepare("SELECT c.channel, c.student_id, u.full_name FROM conversations c JOIN users u ON u.user_id=c.student_id WHERE c.conversation_id=? LIMIT 1");
  if (!$stmtHdr) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }
  $stmtHdr->bind_param("i", $conversationId);
  $stmtHdr->execute();
  $hdrRes = $stmtHdr->get_result();
  $hdr = $hdrRes ? $hdrRes->fetch_assoc() : null;
  $stmtHdr->close();
  if (!$hdr) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Conversation not found'], 404);
  }

  $displayName = ($hdr['channel'] === 'anon') ? getOrCreateAnonymousAlias($conn, (int)$hdr['student_id']) : ($hdr['full_name'] ?? 'Student');
  $adminId = (int)($_SESSION['user_id'] ?? 0);

  $stmt = $conn->prepare("
    SELECT message_id, sender_role, sender_id, message_text, original_message_text, created_at, is_deleted, is_edited, deleted_at, edited_at,
           COALESCE(status, 'sent') AS status, delivered_at, seen_at
    FROM messages
    WHERE conversation_id = ? AND message_id > ?
    ORDER BY message_id ASC
  ");
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }
  $stmt->bind_param("ii", $conversationId, $lastId);
  $stmt->execute();
  $res = $stmt->get_result();
  $msgs = [];
  while ($m = $res->fetch_assoc()) {
    $isOwnAdminMessage = ($m['sender_role'] === 'admin' && (int)$m['sender_id'] === $adminId);
    $msgs[] = [
      'messageId' => (int)$m['message_id'],
      'senderRole' => $m['sender_role'],
      'senderId' => (int)$m['sender_id'],
      'senderName' => ($m['sender_role'] === 'admin') ? 'Admin' : $displayName,
      'message' => $m['message_text'],
      'originalMessage' => $m['original_message_text'] ?? null,
      'createdAt' => $m['created_at'],
      'isDeleted' => ((int)($m['is_deleted'] ?? 0) === 1) ? 1 : 0,
      'isEdited' => ((int)($m['is_edited'] ?? 0) === 1) ? 1 : 0,
      'deletedAt' => $m['deleted_at'] ?? null,
      'editedAt' => $m['edited_at'] ?? null,
      'canEdit' => $isOwnAdminMessage ? 1 : 0,
      'canDelete' => $isOwnAdminMessage ? 1 : 0,
      'status' => $m['status'] ?? 'sent',
      'deliveredAt' => $m['delivered_at'] ?? null,
      'seenAt' => $m['seen_at'] ?? null
    ];
  }
  $stmt->close();

  $markSeen = $conn->prepare("
    UPDATE messages
    SET
      status = CASE WHEN sender_role = 'student' AND COALESCE(status, 'sent') <> 'seen' THEN 'seen' ELSE COALESCE(status, 'sent') END,
      delivered_at = CASE WHEN sender_role = 'student' AND delivered_at IS NULL THEN NOW() ELSE delivered_at END,
      seen_at = CASE WHEN sender_role = 'student' AND seen_at IS NULL THEN NOW() ELSE seen_at END
    WHERE conversation_id = ?
      AND sender_role = 'student'
      AND message_id > ?
      AND (is_deleted IS NULL OR is_deleted = 0)
  ");
  if ($markSeen) {
    $markSeen->bind_param("ii", $conversationId, $lastId);
    $markSeen->execute();
    $markSeen->close();
  }

  $conn->close();
  json_out(['success'=>true,'messages'=>$msgs]);
}

function handleMarkConversationSeen(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);
  $conversationId = (int)($_POST['conversationId'] ?? 0);
  if ($conversationId <= 0) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Invalid conversationId'], 400);
  }

  $stmt = $conn->prepare("
    UPDATE messages
    SET
      status = CASE WHEN sender_role='student' AND COALESCE(status, 'sent') <> 'seen' THEN 'seen' ELSE COALESCE(status, 'sent') END,
      delivered_at = CASE WHEN sender_role='student' AND delivered_at IS NULL THEN NOW() ELSE delivered_at END,
      seen_at = CASE WHEN sender_role='student' AND seen_at IS NULL THEN NOW() ELSE seen_at END
    WHERE conversation_id=?
      AND sender_role='student'
      AND (is_deleted IS NULL OR is_deleted=0)
  ");
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }
  $stmt->bind_param("i", $conversationId);
  $stmt->execute();
  $stmt->close();
  $conn->close();
  json_out(['success'=>true]);
}

function handleApproveConversation(){
  $conn = getDBConnection();
  if (!$conn) json_out(['success'=>false,'message'=>'DB connection failed'], 500);

  $conversationId = (int)($_POST['conversationId'] ?? 0);
  $adminId = (int)($_SESSION['user_id'] ?? 0);

  if ($conversationId <= 0) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Invalid conversationId'], 400);
  }

  $stmt = $conn->prepare("
    SELECT c.conversation_id, c.channel, c.student_id, c.is_approved, u.email, u.full_name
    FROM conversations c
    INNER JOIN users u ON c.student_id = u.user_id
    WHERE c.conversation_id = ?
    LIMIT 1
  ");
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  $stmt->bind_param('i', $conversationId);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $stmt->close();

  if (!$row) {
    $conn->close();
    json_out(['success'=>false,'message'=>'Conversation not found'], 404);
  }

  // Idempotent: if already resolved, return success so the dashboard will not show a false error.
  if ((int)$row['is_approved'] === 1) {
    $conn->close();
    json_out([
      'success' => true,
      'alreadyResolved' => true,
      'message' => 'This conversation is already resolved.'
    ]);
  }

  // Update only if not yet resolved
  $stmt = $conn->prepare("
    UPDATE conversations
    SET is_approved = 1, approved_at = NOW(), approved_by = ?
    WHERE conversation_id = ? AND is_approved = 0
  ");
  if (!$stmt) {
    $err = $conn->error;
    $conn->close();
    json_out(['success'=>false,'message'=>'Prepare failed','error'=>$err], 500);
  }

  $stmt->bind_param('ii', $adminId, $conversationId);

  if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    $conn->close();
    json_out(['success'=>false,'message'=>'Failed to resolve conversation','error'=>$err], 500);
  }

  $affected = $stmt->affected_rows;
  $stmt->close();

  if ($affected > 0) {
    // Save ONE permanent chat-ended divider per resolved segment.
    // Do not add another marker if the latest visible message is already the marker.
    $resolvedMarker = '__CHAT_RESOLVED_MARKER__';
    $lastMsg = '';
    $lastStmt = $conn->prepare("\n      SELECT message_text\n      FROM messages\n      WHERE conversation_id = ?\n        AND (is_deleted IS NULL OR is_deleted = 0)\n      ORDER BY created_at DESC, message_id DESC\n      LIMIT 1\n    ");
    if ($lastStmt) {
      $lastStmt->bind_param('i', $conversationId);
      $lastStmt->execute();
      $lastRow = $lastStmt->get_result()->fetch_assoc();
      $lastMsg = $lastRow['message_text'] ?? '';
      $lastStmt->close();
    }

    if ($lastMsg !== $resolvedMarker) {
      $markerStmt = $conn->prepare("\n        INSERT INTO messages (conversation_id, sender_role, sender_id, message_text, is_deleted, is_edited, created_at, status, delivered_at, seen_at)\n        VALUES (?, 'admin', ?, ?, 0, 0, NOW(), 'seen', NOW(), NOW())\n      ");
      if ($markerStmt) {
        $markerStmt->bind_param('iis', $conversationId, $adminId, $resolvedMarker);
        $markerStmt->execute();
        $markerStmt->close();
      }
    }
  }


  if ($affected < 1) {
    $conn->close();
    json_out([
      'success' => true,
      'alreadyResolved' => true,
      'message' => 'This conversation is already resolved.'
    ]);
  }

  $subject = 'Your suggestion has been approved';
  $body = '<p>Hello dear student,</p>'
        . '<p>We approved your suggestion in the <strong>Digital Suggestion Box</strong>.</p>'
        . '<p>Your identity and email are securely protected by the system. This email was sent automatically by the Digital Suggestion Box, and no anonymous name or identity details are included in this message.</p>'
        . '<p>Thank you for sharing your feedback. Your message helps us improve the school community.</p>'
        . '<p>Best regards,<br>Digital Suggestion Box</p>';

  if (!empty($row['email'])) {
    sendEmail($row['email'], $subject, $body);
  }

  if (function_exists('logActivity')) {
    logActivity(
      $conn,
      $adminId,
      'admin',
      'resolve_feedback',
      'conversation',
      $conversationId,
      $row['channel'],
      'Admin resolved conversation'
    );
  }

  $conn->close();
  json_out(['success'=>true,'message'=>'Suggestion approved and email sent to the student']);
}

?>