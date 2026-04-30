<?php
require_once 'config.php';

if (session_status() === PHP_SESSION_NONE) session_start();

function sa_json($arr, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isLoggedIn() || !isSuperAdmin()) {
    sa_json(['success' => false, 'message' => 'Not authenticated'], 401);
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

switch ($action) {
    case 'getLogs': handleGetLogs(); break;
    case 'deleteLog': handleDeleteLog(); break;
    case 'createUser': handleCreateUser(); break;
    case 'getUsers': handleGetUsers(); break;
    case 'deleteUser': handleDeleteUser(); break;
    case 'suspendUser': handleSuspendUser(); break;
    case 'dismissUser': handleDismissUser(); break;
    case 'getAnalytics': handleGetAnalytics(); break;
    case 'getMessageReports': handleGetMessageReports(); break;
    case 'revealReportIdentity': handleRevealReportIdentity(); break;
    case 'suspendReportedStudent': handleSuspendReportedStudent(); break;
    case 'dismissReport': handleDismissReport(); break;
    case 'exportWeeklyReport': handleExportWeeklyReport(); break;
    default: sa_json(['success' => false, 'message' => 'Invalid action'], 400);
}

function fetchOne(mysqli $conn, string $sql, string $types = '', array $params = []) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return null;
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row;
}

function handleGetAnalytics() {
    $conn = getDBConnection();
    if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);

    $weekStart = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $totals = [
        'students' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM users WHERE role='student'")['c'] ?? 0),
        'admins' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM users WHERE role='admin'")['c'] ?? 0),
        'logs' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM activity_logs")['c'] ?? 0),
        'reportsPending' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM message_reports WHERE status='pending'")['c'] ?? 0),
        'reportsSuspended' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM message_reports WHERE status='suspended'")['c'] ?? 0),
        'approved' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM conversations WHERE is_approved = 1")['c'] ?? 0),
        'weeklyMessages' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM messages WHERE created_at >= ?", 's', [$weekStart])['c'] ?? 0),
    ];
    $conn->close();
    sa_json(['success'=>true, 'analytics'=>$totals]);
}

function handleGetLogs() {
    $conn = getDBConnection();
    if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    $sql = "SELECT al.log_id, al.user_id, al.role, al.display_name, al.real_name, u.email AS real_email, al.action, al.target_type, al.target_id, al.channel, al.description, al.created_at FROM activity_logs al LEFT JOIN users u ON al.user_id = u.user_id ORDER BY al.created_at DESC, al.log_id DESC LIMIT 300";
    $res = $conn->query($sql);
    if (!$res) {
        $err = $conn->error; $conn->close(); sa_json(['success'=>false,'message'=>'Query failed','error'=>$err],500);
    }
    $logs=[];
    while($row=$res->fetch_assoc()) {
        $logs[]=[
            'logId'=>(int)$row['log_id'], 'userId'=>(int)$row['user_id'], 'role'=>$row['role'], 'displayName'=>$row['display_name'],
            'realName'=>$row['real_name'], 'realEmail'=>$row['real_email'], 'action'=>$row['action'], 'targetType'=>$row['target_type'],
            'targetId'=>$row['target_id']!==null?(int)$row['target_id']:null, 'channel'=>$row['channel'], 'description'=>$row['description'], 'createdAt'=>$row['created_at']
        ];
    }
    $conn->close();
    sa_json(['success'=>true,'logs'=>$logs]);
}

function handleDeleteLog() {
    $logId = (int)($_POST['logId'] ?? 0);
    if ($logId <= 0) sa_json(['success'=>false,'message'=>'Invalid log ID'],400);
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    $stmt = $conn->prepare("DELETE FROM activity_logs WHERE log_id = ?");
    $stmt->bind_param("i", $logId);
    $ok = $stmt->execute(); $affected = $stmt->affected_rows; $err = $stmt->error; $stmt->close(); $conn->close();
    if (!$ok) sa_json(['success'=>false,'message'=>'Failed to delete log','error'=>$err],500);
    if ($affected < 1) sa_json(['success'=>false,'message'=>'Log not found'],404);
    sa_json(['success'=>true,'message'=>'Log deleted successfully']);
}

function handleCreateUser() {
    $fullName = trim($_POST['fullName'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = trim($_POST['role'] ?? 'student');
    if ($fullName === '' || $email === '' || $password === '') sa_json(['success'=>false,'message'=>'All fields are required'],400);
    if (!isValidInstitutionalEmail($email)) sa_json(['success'=>false,'message'=>'Use a valid institutional email'],400);
    if (!in_array($role, ['student','admin'], true)) sa_json(['success'=>false,'message'=>'Invalid role'],400);
    if (strlen($password) < 8) sa_json(['success'=>false,'message'=>'Password must be at least 8 characters'],400);
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    $check = $conn->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
    $check->bind_param("s", $email); $check->execute(); $exists = $check->get_result()->num_rows > 0; $check->close();
    if ($exists) { $conn->close(); sa_json(['success'=>false,'message'=>'Email already exists'],400); }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (full_name, email, password_hash, role, is_verified, created_at) VALUES (?, ?, ?, ?, 1, NOW())");
    $stmt->bind_param("ssss", $fullName, $email, $hash, $role);
    $ok = $stmt->execute(); $newId = (int)$stmt->insert_id; $err = $stmt->error; $stmt->close(); $conn->close();
    if (!$ok) sa_json(['success'=>false,'message'=>'Failed to create account','error'=>$err],500);
    sa_json(['success'=>true,'message'=>ucfirst($role).' account created successfully','newUserId'=>$newId]);
}

function handleGetUsers() {
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    $res = $conn->query("SELECT user_id, full_name, email, role, is_suspended, suspension_reason, suspended_until, created_at FROM users WHERE role IN ('student','admin') ORDER BY created_at DESC, user_id DESC LIMIT 300");
    if (!$res) { $err=$conn->error; $conn->close(); sa_json(['success'=>false,'message'=>'Query failed','error'=>$err],500);}    
    $users=[]; while($row=$res->fetch_assoc()) {
        $users[]=[
            'userId'=>(int)$row['user_id'],'fullName'=>$row['full_name'],'email'=>$row['email'],'role'=>$row['role'],'createdAt'=>$row['created_at'],
            'isSuspended'=>(int)($row['is_suspended'] ?? 0),'suspensionReason'=>$row['suspension_reason'],'suspendedUntil'=>$row['suspended_until']
        ];
    }
    $conn->close(); sa_json(['success'=>true,'users'=>$users]);
}

function handleDeleteUser() {
    $userId = (int)($_POST['userId'] ?? 0);
    if ($userId <= 0) sa_json(['success'=>false,'message'=>'Invalid user ID'],400);
    if ($userId === (int)$_SESSION['user_id']) sa_json(['success'=>false,'message'=>'You cannot delete your own account while logged in'],400);
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    mysqli_begin_transaction($conn);
    try {
        $u = fetchOne($conn, "SELECT user_id, role FROM users WHERE user_id = ? LIMIT 1", 'i', [$userId]);
        if (!$u) throw new Exception('User not found');
        if ($u['role'] === 'super_admin') throw new Exception('Super admin account cannot be deleted here');
        foreach ([
            ["DELETE FROM activity_logs WHERE user_id = ? OR reported_by = ?", 'ii', [$userId,$userId]],
            ["DELETE FROM message_reports WHERE student_id = ? OR reported_by_admin_id = ? OR reviewed_by_super_admin_id = ?", 'iii', [$userId,$userId,$userId]],
            ["DELETE FROM messages WHERE sender_id = ?", 'i', [$userId]],
            ["DELETE FROM conversations WHERE student_id = ?", 'i', [$userId]],
            ["DELETE FROM users WHERE user_id = ?", 'i', [$userId]],
        ] as $q) {
            $stmt = $conn->prepare($q[0]);
            if ($stmt) { $stmt->bind_param($q[1], ...$q[2]); $stmt->execute(); $stmt->close(); }
        }
        mysqli_commit($conn); $conn->close(); sa_json(['success'=>true,'message'=>'User account permanently deleted']);
    } catch (Exception $e) {
        mysqli_rollback($conn); $conn->close(); sa_json(['success'=>false,'message'=>$e->getMessage()],500);
    }
}

function handleGetMessageReports() {
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    $sql = "SELECT mr.report_id, mr.message_id, mr.conversation_id, mr.student_id, mr.report_type, mr.report_details, mr.status, mr.is_identity_revealed, mr.created_at, mr.reviewed_at, c.channel, COALESCE(m.message_text, mr.reported_message_text) AS message_text, m.original_message_text, m.created_at AS message_created_at, u.full_name AS student_name, u.email AS student_email, u.suspension_reason, u.suspended_until, u.is_suspended, ra.full_name AS admin_name FROM message_reports mr INNER JOIN messages m ON mr.message_id = m.message_id INNER JOIN conversations c ON mr.conversation_id = c.conversation_id INNER JOIN users u ON mr.student_id = u.user_id INNER JOIN users ra ON mr.reported_by_admin_id = ra.user_id ORDER BY FIELD(mr.status, 'pending','suspended','dismissed','resolved_dismissed'), mr.created_at DESC, mr.report_id DESC LIMIT 300";
    $res = $conn->query($sql);
    if (!$res) { $err=$conn->error; $conn->close(); sa_json(['success'=>false,'message'=>'Query failed','error'=>$err],500);}    
    $reports=[];
    while($row=$res->fetch_assoc()) {
        $reports[]=[
            'reportId'=>(int)$row['report_id'], 'messageId'=>(int)$row['message_id'], 'conversationId'=>(int)$row['conversation_id'], 'studentId'=>(int)$row['student_id'],
            'reason'=>$row['report_type'], 'note'=>$row['report_details'], 'status'=>(($row['status']==='resolved_dismissed')?'dismissed':$row['status']), 'revealIdentity'=>(int)$row['is_identity_revealed'],
            'createdAt'=>$row['created_at'], 'updatedAt'=>$row['created_at'], 'reviewedAt'=>$row['reviewed_at'], 'channel'=>$row['channel'],
            'messageText'=>$row['message_text'], 'originalMessageText'=>$row['original_message_text'], 'messageCreatedAt'=>$row['message_created_at'],
            'studentName'=>$row['is_identity_revealed'] ? $row['student_name'] : 'Hidden Student',
            'studentEmail'=>$row['is_identity_revealed'] ? $row['student_email'] : '',
            'realStudentName'=>$row['student_name'], 'realStudentEmail'=>$row['student_email'],
            'adminName'=>$row['admin_name'], 'isSuspended'=>(int)($row['is_suspended'] ?? 0), 'suspensionReason'=>$row['suspension_reason'], 'suspendedUntil'=>$row['suspended_until']
        ];
    }
    $conn->close(); sa_json(['success'=>true,'reports'=>$reports]);
}

function handleRevealReportIdentity() {
    $reportId = (int)($_POST['reportId'] ?? 0);
    if ($reportId <= 0) sa_json(['success'=>false,'message'=>'Invalid report ID'],400);
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    $superId = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare("UPDATE message_reports SET is_identity_revealed = 1, revealed_at = NOW() WHERE report_id = ?");
    $stmt->bind_param("i", $reportId); $ok=$stmt->execute(); $err=$stmt->error; $stmt->close();
    if (!$ok) { $conn->close(); sa_json(['success'=>false,'message'=>'Failed to reveal identity','error'=>$err],500); }
    $row = fetchOne($conn, "SELECT u.full_name, u.email FROM message_reports mr INNER JOIN users u ON mr.student_id = u.user_id WHERE mr.report_id = ? LIMIT 1", 'i', [$reportId]);
    $conn->close();
    sa_json(['success'=>true,'message'=>'Student identity revealed successfully','student'=>$row]);
}

function handleSuspendReportedStudent() {
    $reportId = (int)($_POST['reportId'] ?? 0);
    if ($reportId <= 0) sa_json(['success'=>false,'message'=>'Invalid report ID'],400);
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    mysqli_begin_transaction($conn);
    try {
        $report = fetchOne($conn, "SELECT student_id, report_type, message_id FROM message_reports WHERE report_id = ? LIMIT 1", 'i', [$reportId]);
        if (!$report) throw new Exception('Report not found');
        $reason = trim((string)$report['report_type']);
        if ($reason === '') $reason = 'reported content';
        $until = date('Y-m-d H:i:s', strtotime('+3 days'));
        $superId = (int)$_SESSION['user_id'];
        $stmt = $conn->prepare("UPDATE users SET is_suspended = 1, suspension_reason = ?, suspension_note = ?, suspended_until = ? WHERE user_id = ?");
        $note = 'Suspended by super admin through message report';
        $stmt->bind_param('sssi', $reason, $note, $until, $report['student_id']);
        if (!$stmt->execute()) throw new Exception($stmt->error); $stmt->close();
        $stmt = $conn->prepare("UPDATE message_reports SET status='suspended', reviewed_at = NOW(), reviewed_by_super_admin_id = ? WHERE report_id = ?");
        $stmt->bind_param('ii', $superId, $reportId); if (!$stmt->execute()) throw new Exception($stmt->error); $stmt->close();
        if (function_exists('logActivity')) logActivity($conn, (int)$report['student_id'], 'student', 'reported_suspend', 'message', (int)$report['message_id'], 'anon', 'Student suspended for reported message: '.$reason);
        mysqli_commit($conn); $conn->close(); sa_json(['success'=>true,'message'=>'Student suspended for 3 days','suspendedUntil'=>$until]);
    } catch (Exception $e) {
        mysqli_rollback($conn); $conn->close(); sa_json(['success'=>false,'message'=>$e->getMessage()],500);
    }
}

function handleDismissReport() {
    $reportId = (int)($_POST['reportId'] ?? 0);
    if ($reportId <= 0) sa_json(['success'=>false,'message'=>'Invalid report ID'],400);
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    mysqli_begin_transaction($conn);
    try {
        $report = fetchOne($conn, "SELECT student_id, message_id FROM message_reports WHERE report_id = ? LIMIT 1", 'i', [$reportId]);
        if (!$report) throw new Exception('Report not found');
        $superId = (int)$_SESSION['user_id'];
        $stmt = $conn->prepare("UPDATE users SET is_suspended = 0, suspension_reason = NULL, suspension_note = NULL, suspended_until = NULL WHERE user_id = ?");
        $stmt->bind_param('i', $report['student_id']); if (!$stmt->execute()) throw new Exception($stmt->error); $stmt->close();
        $stmt = $conn->prepare("UPDATE message_reports SET status='resolved_dismissed', reviewed_at = NOW(), reviewed_by_super_admin_id = ? WHERE report_id = ?");
        $stmt->bind_param('ii', $superId, $reportId); if (!$stmt->execute()) throw new Exception($stmt->error); $stmt->close();
        mysqli_commit($conn); $conn->close(); sa_json(['success'=>true,'message'=>'Report dismissed. Student can send messages again.']);
    } catch (Exception $e) {
        mysqli_rollback($conn); $conn->close(); sa_json(['success'=>false,'message'=>$e->getMessage()],500);
    }
}


function handleSuspendUser() {
    $userId = (int)($_POST['userId'] ?? 0);
    $reason = trim($_POST['reason'] ?? 'manual super admin action');
    if ($userId <= 0) sa_json(['success'=>false,'message'=>'Invalid user ID'],400);
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    $until = date('Y-m-d H:i:s', strtotime('+3 days'));
    $stmt = $conn->prepare("UPDATE users SET is_suspended = 1, suspension_reason = ?, suspended_until = ? WHERE user_id = ? AND role = 'student'");
    if (!$stmt) { $err=$conn->error; $conn->close(); sa_json(['success'=>false,'message'=>'Prepare failed','error'=>$err],500); }
    $stmt->bind_param('ssi', $reason, $until, $userId);
    $ok = $stmt->execute(); $affected = $stmt->affected_rows; $err = $stmt->error; $stmt->close(); $conn->close();
    if (!$ok) sa_json(['success'=>false,'message'=>'Failed to suspend user','error'=>$err],500);
    if ($affected < 1) sa_json(['success'=>false,'message'=>'Student not found or cannot be suspended'],404);
    sa_json(['success'=>true,'message'=>'Student suspended for 3 days','suspendedUntil'=>$until]);
}

function handleDismissUser() {
    $userId = (int)($_POST['userId'] ?? 0);
    if ($userId <= 0) sa_json(['success'=>false,'message'=>'Invalid user ID'],400);
    $conn = getDBConnection(); if (!$conn) sa_json(['success'=>false,'message'=>'Database connection failed'],500);
    $stmt = $conn->prepare("UPDATE users SET is_suspended = 0, suspension_reason = NULL, suspended_until = NULL, suspension_note = NULL WHERE user_id = ? AND role = 'student'");
    if (!$stmt) { $err=$conn->error; $conn->close(); sa_json(['success'=>false,'message'=>'Prepare failed','error'=>$err],500); }
    $stmt->bind_param('i', $userId);
    $ok = $stmt->execute(); $affected = $stmt->affected_rows; $err = $stmt->error; $stmt->close(); $conn->close();
    if (!$ok) sa_json(['success'=>false,'message'=>'Failed to dismiss suspension','error'=>$err],500);
    if ($affected < 1) sa_json(['success'=>false,'message'=>'Student not found or already active'],404);
    sa_json(['success'=>true,'message'=>'Student can send messages again.']);
}

function handleExportWeeklyReport() {
    date_default_timezone_set('Asia/Manila');
    $format = strtolower(trim($_GET['format'] ?? $_POST['format'] ?? 'csv'));
    $generatedAt = date('Y-m-d h:i A');
    $generatedAtFile = date('Ymd_His');

    $conn = getDBConnection();
    if (!$conn) { http_response_code(500); exit('DB connection failed'); }

    $weekStart = date('Y-m-d 00:00:00', strtotime('-6 days'));
    $stats = [
        'Students' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM users WHERE role='student'")['c'] ?? 0),
        'Admins' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM users WHERE role='admin'")['c'] ?? 0),
        'Messages This Week' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM messages WHERE created_at >= ?", 's', [$weekStart])['c'] ?? 0),
        'Approved Conversations' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM conversations WHERE is_approved = 1")['c'] ?? 0),
        'Pending Message Reports' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM message_reports WHERE status='pending'")['c'] ?? 0),
        'Suspended Reports' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM message_reports WHERE status='suspended'")['c'] ?? 0),
        'Activity Logs' => (int)(fetchOne($conn, "SELECT COUNT(*) c FROM activity_logs WHERE created_at >= ?", 's', [$weekStart])['c'] ?? 0),
    ];

    $activityLogs=[]; $messages=[]; $reports=[]; $accounts=[];
    if($res=$conn->query("SELECT role, action, channel, description, created_at FROM activity_logs ORDER BY created_at DESC, log_id DESC LIMIT 300")){ while($r=$res->fetch_assoc()) $activityLogs[]=$r; }
    if($res=$conn->query("SELECT sender_role, message_text, status, created_at, edited_at FROM messages ORDER BY created_at DESC, message_id DESC LIMIT 300")){ while($r=$res->fetch_assoc()) $messages[]=$r; }
    if($res=$conn->query("SELECT mr.report_type, mr.report_details, mr.status, mr.created_at AS report_created_at, mr.reviewed_at, c.channel, COALESCE(m.message_text, mr.reported_message_text) AS message_text, m.created_at AS message_created_at FROM message_reports mr LEFT JOIN messages m ON mr.message_id=m.message_id LEFT JOIN conversations c ON mr.conversation_id=c.conversation_id ORDER BY mr.created_at DESC, mr.report_id DESC LIMIT 300")){ while($r=$res->fetch_assoc()) $reports[]=$r; }
    if($res=$conn->query("SELECT role, is_suspended, created_at FROM users WHERE role IN ('student','admin') ORDER BY created_at DESC, user_id DESC LIMIT 300")){ while($r=$res->fetch_assoc()) $accounts[]=$r; }
    $conn->close();

    $filename='weekly_report_'.$generatedAtFile;
    $clean=function($v){ return trim(preg_replace('/\s+/', ' ', (string)($v ?? ''))); };
    $dt=function($v){
        $v=trim((string)($v ?? ''));
        if($v==='' || strtoupper($v)==='NULL') return '';
        $ts=strtotime($v);
        if($ts===false) return $v;
        return date('Y-m-d h:i A', $ts);
    };
    $short=function($v,$n=85) use ($clean){ $s=$clean($v); return strlen($s)>$n ? substr($s,0,$n-3).'...' : $s; };

    if($format==='pdf'){
        $lines=['Digital Suggestion Box Weekly Report','Generated Time: '.$generatedAt,'','Analytics Summary'];
        foreach($stats as $k=>$v) $lines[]=$k.': '.$v;
        $lines[]=''; $lines[]='Chart Summary';
        foreach($stats as $k=>$v){ $lines[]=$k.': '.$v; }
        $lines[]=''; $lines[]='Activity Logs';
        foreach($activityLogs as $r) {
            $lines[]='Role: '.strtoupper($clean($r['role'])).'   Action: '.$clean($r['action']).'   Channel: '.$clean($r['channel']);
            $lines[]='Description: '.$short($r['description'],95);
            $lines[]='Created At: '.$dt($r['created_at']);
        }
        $lines[]=''; $lines[]='Messages';
        foreach($messages as $r) {
            $lines[]='Sender: '.strtoupper($clean($r['sender_role'])).'   Status: '.$clean($r['status']);
            $lines[]='Message: '.$short($r['message_text'],95);
            $lines[]='Created At: '.$dt($r['created_at']).'   Edited At: '.$dt($r['edited_at']);
        }
        $lines[]=''; $lines[]='Message Reports';
        foreach($reports as $r) {
            $lines[]='Type: '.$clean($r['report_type']).'   Status: '.$clean($r['status']).'   Channel: '.$clean($r['channel']);
            $lines[]='Details: '.$short($r['report_details'],80);
            $lines[]='Message Created At: '.$dt($r['message_created_at']).'   Report Created At: '.$dt($r['report_created_at']).'   Reviewed At: '.$dt($r['reviewed_at']);
        }
        $lines[]=''; $lines[]='Manage Accounts';
        foreach($accounts as $r) $lines[]='Role: '.strtoupper($clean($r['role'])).'   Status: '.(((int)($r['is_suspended']??0)===1)?'Suspended':'Active').'   Created At: '.$dt($r['created_at']);
        $pages=array_chunk($lines,52); $pdf="%PDF-1.4\n"; $objs=[]; $objs[]="1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n"; $kids=[]; $objNum=3; $pageObjs=[];
        foreach($pages as $pageLines){ $pageObj=$objNum++; $contentObj=$objNum++; $kids[]=$pageObj.' 0 R'; $content="BT /F1 9 Tf 40 820 Td "; foreach($pageLines as $idx=>$line){ $line=str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], $line); if(strlen($line)>118)$line=substr($line,0,118); $content.=($idx===0?'':'0 -14 Td ').'('.$line.') Tj '; } $content.='ET'; $len=strlen($content); $pageObjs[$pageObj]="$pageObj 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Contents $contentObj 0 R /Resources << /Font << /F1 FONT_OBJ 0 R >> >> >>endobj\n"; $pageObjs[$contentObj]="$contentObj 0 obj<< /Length $len >>stream\n$content\nendstream endobj\n"; }
        $fontObj=$objNum++; $objs[]="2 0 obj<< /Type /Pages /Count ".count($pages)." /Kids [".implode(' ',$kids)."] >>endobj\n"; ksort($pageObjs); foreach($pageObjs as $o) $objs[]=str_replace('FONT_OBJ',(string)$fontObj,$o); $objs[]="$fontObj 0 obj<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>endobj\n";
        $offsets=[]; foreach($objs as $o){ $offsets[]=strlen($pdf); $pdf.=$o; } $xref=strlen($pdf); $pdf.="xref\n0 $objNum\n0000000000 65535 f \n"; foreach($offsets as $off){ $pdf.=sprintf("%010d 00000 n \n",$off); } $pdf.="trailer<< /Size $objNum /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="'.$filename.'.pdf"'); header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); header('Pragma: no-cache'); echo $pdf; exit;
    }

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.$filename.'.xls"');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    $h=function($v){ return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); };
    echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><style>body{font-family:Calibri,Arial,sans-serif;font-size:11pt;} h1{font-size:18pt;} h2{font-size:14pt;margin-top:18px;} table{border-collapse:collapse;margin-bottom:16px;} th{background:#eef2ff;font-weight:bold;} th,td{border:1px solid #cbd5e1;padding:6px 8px;vertical-align:top;} .time{mso-number-format:'\\@';white-space:nowrap;min-width:170px;} .wide{min-width:360px;}.mid{min-width:160px;}</style></head><body>";
    echo "<h1>Digital Suggestion Box Weekly Report</h1><table><tr><th>Generated Time</th><td class='time'>".$h($generatedAt)."</td></tr></table>";
    echo "<h2>Analytics Summary</h2><table><tr><th>Metric</th><th>Value</th></tr>"; foreach($stats as $k=>$v) echo "<tr><td>".$h($k)."</td><td>".$h($v)."</td></tr>"; echo "</table>";
    echo "<h2>Chart Summary</h2><table><tr><th>Metric</th><th>Count</th></tr>"; foreach($stats as $k=>$v) echo "<tr><td>".$h($k)."</td><td>".$h($v)."</td></tr>"; echo "</table>";
    echo "<h2>Activity Logs</h2><table><tr><th>Role</th><th>Action</th><th>Channel</th><th class='wide'>Description</th><th class='time'>Created At</th></tr>"; foreach($activityLogs as $r) echo "<tr><td>".$h(strtoupper($clean($r['role'])))."</td><td>".$h($r['action'])."</td><td>".$h($r['channel'])."</td><td class='wide'>".$h($r['description'])."</td><td class='time'>".$h($dt($r['created_at']))."</td></tr>"; echo "</table>";
    echo "<h2>Messages</h2><table><tr><th>Sender Role</th><th class='wide'>Message</th><th>Status</th><th class='time'>Created At</th><th class='time'>Edited At</th></tr>"; foreach($messages as $r) echo "<tr><td>".$h(strtoupper($clean($r['sender_role'])))."</td><td class='wide'>".$h($r['message_text'])."</td><td>".$h($r['status'])."</td><td class='time'>".$h($dt($r['created_at']))."</td><td class='time'>".$h($dt($r['edited_at']))."</td></tr>"; echo "</table>";
    echo "<h2>Message Reports</h2><table><tr><th>Report Type</th><th class='wide'>Details</th><th>Status</th><th>Channel</th><th class='wide'>Message</th><th class='time'>Message Created At</th><th class='time'>Report Created At</th><th class='time'>Reviewed At</th></tr>"; foreach($reports as $r) echo "<tr><td>".$h($r['report_type'])."</td><td class='wide'>".$h($r['report_details'])."</td><td>".$h($r['status'])."</td><td>".$h($r['channel'])."</td><td class='wide'>".$h($r['message_text'])."</td><td class='time'>".$h($dt($r['message_created_at']))."</td><td class='time'>".$h($dt($r['report_created_at']))."</td><td class='time'>".$h($dt($r['reviewed_at']))."</td></tr>"; echo "</table>";
    echo "<h2>Manage Accounts</h2><table><tr><th>Role</th><th>Status</th><th class='time'>Created At</th></tr>"; foreach($accounts as $r) echo "<tr><td>".$h(strtoupper($clean($r['role'])))."</td><td>".$h(((int)($r['is_suspended']??0)===1?'Suspended':'Active'))."</td><td class='time'>".$h($dt($r['created_at']))."</td></tr>"; echo "</table>";
    echo "</body></html>"; exit;
}
