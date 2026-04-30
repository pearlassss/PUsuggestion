<?php
require_once 'config.php';
requireAdmin();

$conn = getDBConnection();
$userName = $_SESSION['full_name'] ?? 'Administrator';
$userEmail = $_SESSION['email'] ?? '';

if ($conn && empty($userEmail)) {
  $uid = (int)($_SESSION['user_id'] ?? 0);
  if ($uid > 0) {
    $stmt = $conn->prepare("SELECT full_name, email FROM users WHERE user_id = ? LIMIT 1");
    if ($stmt) {
      $stmt->bind_param("i", $uid);
      $stmt->execute();
      $res = $stmt->get_result();
      if ($row = $res->fetch_assoc()) {
        $userName = $row['full_name'] ?? $userName;
        $userEmail = $row['email'] ?? $userEmail;
      }
      $stmt->close();
    }
  }
  $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Dashboard - Digital Suggestion Box</title>
  <link rel="stylesheet" href="styles.css" />

  <style>
.report-modal {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.45);
  backdrop-filter: blur(4px);
  z-index: 2000;
  justify-content: center;
  align-items: center;
}

.report-card {
  background: #ffffff;
  padding: 22px;
  border-radius: 16px;
  width: 420px;
  max-width: 90%;
  box-shadow: 0 20px 40px rgba(0,0,0,0.15);
  animation: popIn 0.25s ease;
}

@keyframes popIn {
  from {
    transform: scale(0.9);
    opacity: 0;
  }
  to {
    transform: scale(1);
    opacity: 1;
  }
}

.report-header h3 {
  margin: 0;
  font-size: 20px;
}

.report-sub {
  font-size: 13px;
  color: #64748b;
}

.report-body {
  margin-top: 16px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.report-body label {
  font-size: 13px;
  font-weight: 500;
  color: #334155;
}

.report-input {
  padding: 10px;
  border-radius: 8px;
  border: 1px solid #e2e8f0;
}

.report-textarea {
  padding: 10px;
  border-radius: 8px;
  border: 1px solid #e2e8f0;
  height: 90px;
  resize: none;
}

.report-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 16px;
}

.btn-cancel {
  background: #f1f5f9;
  border: none;
  padding: 8px 14px;
  border-radius: 8px;
  cursor: pointer;
}

.btn-submit {
  background: #dc2626;
  color: white;
  border: none;
  padding: 8px 14px;
  border-radius: 8px;
  cursor: pointer;
}

.btn-submit:hover {
  background: #b91c1c;
}

.report-btn {
  display: flex;
  align-items: center;
  gap: 6px;
  color: #dc2626;
  font-weight: 500;
  border-radius: 8px;
  transition: 0.2s;
}

.report-btn:hover {
  background: #fee2e2;
  color: #b91c1c;
}

.ds-toast-wrap{position:fixed;top:18px;right:18px;display:grid;gap:10px;z-index:4000}
.ds-toast{min-width:260px;max-width:340px;background:#0f172a;color:#fff;padding:14px 16px;border-radius:16px;box-shadow:0 18px 40px rgba(15,23,42,.22);border:1px solid rgba(255,255,255,.08);opacity:0;transform:translateY(-8px);transition:all .22s ease;font-size:14px}
.ds-toast.show{opacity:1;transform:translateY(0)}
.ds-toast.success{background:linear-gradient(135deg,#0f766e,#0f172a)}
.ds-toast.error{background:linear-gradient(135deg,#b91c1c,#111827)}
.ds-toast.info{background:linear-gradient(135deg,#1d4ed8,#0f172a)}
.ds-modal-overlay{display:none;position:fixed;inset:0;background:rgba(2,6,23,.55);backdrop-filter:blur(6px);z-index:2200;align-items:center;justify-content:center;padding:16px}
.ds-modal-card{background:linear-gradient(180deg,#ffffff,#f8fbff);width:430px;max-width:100%;border-radius:24px;padding:24px;box-shadow:0 26px 70px rgba(15,23,42,.22);border:1px solid rgba(148,163,184,.28)}
.ds-modal-card.danger{border-top:5px solid #dc2626}
.ds-modal-card.primary{border-top:5px solid #0f4c8a}
.ds-modal-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.ds-modal-title{margin:0;font-size:22px;color:#0f172a}
.ds-modal-sub{font-size:13px;color:#64748b;line-height:1.5;margin:2px 0 0}
.ds-icon-btn{width:38px;height:38px;border:none;border-radius:12px;background:#eef2f7;color:#334155;cursor:pointer;font-size:18px;font-weight:700}
.ds-textarea,.ds-select{width:100%;border:1px solid #d9e2ec;background:#fff;border-radius:14px;padding:12px 14px;font-size:14px;outline:none;transition:.2s}
.ds-textarea:focus,.ds-select:focus{border-color:#0f4c8a;box-shadow:0 0 0 4px rgba(15,76,138,.10)}
.ds-textarea{min-height:120px;resize:vertical}
.ds-modal-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:16px}
.ds-btn{border:none;border-radius:14px;padding:11px 16px;font-weight:700;cursor:pointer;transition:.18s;display:inline-flex;align-items:center;justify-content:center;gap:8px}
.ds-btn.secondary{background:#eef2f7;color:#334155}.ds-btn.secondary:hover{background:#e2e8f0}
.ds-btn.primary{background:linear-gradient(135deg,#0f4c8a,#2563eb);color:#fff}.ds-btn.primary:hover{transform:translateY(-1px);box-shadow:0 12px 24px rgba(37,99,235,.22)}
.ds-btn.danger{background:linear-gradient(135deg,#dc2626,#b91c1c);color:#fff}.ds-btn.danger:hover{transform:translateY(-1px);box-shadow:0 12px 24px rgba(220,38,38,.22)}
.thread-menu-btn{box-shadow:0 10px 18px rgba(15,23,42,.10);background:linear-gradient(135deg,#ffffff,#eef4ff);border:1px solid rgba(148,163,184,.35)}
.thread-menu{padding:8px}
.thread-menu button{border-radius:12px;margin:2px 0;font-weight:700;color:#0f172a}
.thread-menu button:hover{background:#eff6ff}
.thread-menu button[data-thread-action="report"]{color:#b91c1c}
.thread-menu button[data-thread-action="delete"]{color:#b91c1c}

.resolve-btn {
  background: #16a34a; /* strong green */
  color: white;
  border: none;
}

.resolve-btn.resolved {
  background: #bbf7d0; /* light green */
  color: #166534;
  cursor: not-allowed;
}

    .date-filter{
      display:flex;
      align-items:center;
      padding:8px 14px;
      border-radius:999px;
      background:#f8fafc;
      border:1px solid rgba(0,0,0,0.04);
      box-shadow:0 2px 6px rgba(0,0,0,0.03);
      transition:all 0.2s ease;
    }

    .date-filter:hover{
      background:#f1f5f9;
    }

    #dateFilter{
      border:none;
      outline:none;
      background:transparent;
      font-size:13px;
      font-weight:500;
      color:#334155;
      cursor:pointer;
      padding:0;
    }

    #dateFilter::-webkit-calendar-picker-indicator{
      opacity:.5;
      cursor:pointer;
      transition:.2s;
    }

    #dateFilter::-webkit-calendar-picker-indicator:hover{
      opacity:.8;
    }

    .messages-header{
      display:flex;
      justify-content:space-between;
      align-items:center;
      gap:12px;
      flex-wrap:wrap;
    }

    .analytics-summary{
      display:grid;
      grid-template-columns:repeat(2, minmax(0, 1fr));
      gap:10px;
      margin-top:14px;
    }

    .analytics-mini-card{
      background:#f8fafc;
      border:1px solid #e2e8f0;
      border-radius:12px;
      padding:10px 12px;
    }

    .analytics-mini-title{
      font-size:12px;
      color:#64748b;
      margin-bottom:4px;
    }

    .analytics-mini-value{
      font-size:20px;
      font-weight:700;
      color:#0f172a;
    }

    @media (max-width: 640px){
      .analytics-summary{
        grid-template-columns:1fr;
      }
    }

    .sidebar-brand{
      display:flex;
      align-items:center;
      gap:35px;
    }

    .sidebar-logo{
      background:transparent !important;
      box-shadow:none !important;
      border:none !important;
      padding:0;
      transform:none !important;
      transition:none !important;
    }

    .sidebar-logo:hover,
    .sidebar-logo:active,
    .sidebar-logo:focus{
      transform:none !important;
      box-shadow:none !important;
    }

    .sidebar-logo img,
    .logo-img{
      width:90px !important;
      height:90px !important;
      object-fit:contain;
      transform:none !important;
      transition:none !important;
      animation:none !important;
      pointer-events:none;
      user-select:none;
    }

    .sidebar-logo img:hover,
    .logo-img:hover,
    .sidebar-logo img:active,
    .logo-img:active,
    .sidebar-logo img:focus,
    .logo-img:focus{
      transform:none !important;
      transition:none !important;
      animation:none !important;
    }

    .sidebar-title{
      color:#fff;
      font-weight:700;
    }


.admin-chat-ended-notice{
  width:fit-content;
  max-width:92%;
  margin:14px auto 10px;
  padding:12px 16px;
  border-radius:16px;
  background:#f3f4f6;
  color:#374151;
  text-align:center;
  font-size:13px;
  line-height:1.4;
  border:1px solid #e5e7eb;
}
.admin-chat-ended-notice strong{
  display:block;
  color:#111827;
  font-size:14px;
  margin-bottom:2px;
}
    .admin-thread-row{
  display:flex;
  flex-direction:column;
  width:100%;
  margin:12px 0;
}

.admin-thread-row.left{
  align-items:flex-start;
}

.admin-thread-row.right{
  align-items:flex-end;
}

.admin-thread-card{
  position:relative;
  display:flex;
  flex-direction:column;
  width:fit-content;
  max-width:430px;
  overflow:visible;
}

.admin-thread-row.right .admin-thread-card{
  align-items:flex-end;
}

.admin-thread-row.left .admin-thread-card{
  align-items:flex-start;
}

.admin-thread-bubble{
  position:relative;
  padding:12px 14px;
  border-radius:14px;
  box-shadow:0 1px 2px rgba(0,0,0,.08);
  display:inline-flex;
  align-items:center;
  gap:8px;
  max-width:100%;
  word-break:break-word;
  overflow:visible;
}

.admin-thread-row:hover .thread-side-actions,
.admin-thread-row.menu-open .thread-side-actions{
  opacity:1;
  pointer-events:auto;
}

.thread-side-actions{
  position:absolute;
  top:50%;
  transform:translateY(-50%);
  opacity:0;
  pointer-events:none;
  transition:opacity .15s ease;
  z-index:60;
}

/* STUDENT = RIGHT 3 dots */
.admin-thread-row.left .thread-side-actions{
  left:auto;
  right:-42px;
}

/* ADMIN = LEFT 3 dots */
.admin-thread-row.right .thread-side-actions{
  right:auto;
  left:-42px;
}

.thread-menu-btn{
  border:none;
  background:rgba(0,0,0,.08);
  cursor:pointer;
  border-radius:50%;
  font-size:18px;
  line-height:1;
  width:32px;
  height:32px;
  display:flex;
  align-items:center;
  justify-content:center;
}

.thread-menu{
  position:absolute;
  top:38px;
  background:#fff;
  border:1px solid rgba(0,0,0,.12);
  border-radius:12px;
  box-shadow:0 12px 30px rgba(0,0,0,.15);
  display:none;
  z-index:9999;
  min-width:max-content;
  width:max-content;
  white-space:nowrap;
  overflow:visible;
}

/* STUDENT menu = right side student */
.admin-thread-row.left .thread-menu{
  left:100%;
  margin-left:8px;
  right:auto;
}

.admin-thread-row.right .thread-menu{
  right:100%;
  margin-right:8px;
  left:auto;
}
.thread-menu.show{
  display:block;
}

.thread-menu button{
  display:block;
  width:100%;
  min-width:max-content;
  text-align:left;
  padding:10px 14px;
  background:#fff;
  border:none;
  cursor:pointer;
  font-size:14px;
  white-space:nowrap;
}

.thread-menu button:hover{
  background:rgba(0,0,0,.05);
}

.admin-msg-meta{display:flex;flex-direction:column;gap:2px;margin-top:4px}
.admin-thread-row.right .admin-msg-meta{align-items:flex-end}
.admin-thread-row.left .admin-msg-meta{align-items:flex-start}
.admin-msg-time{font-size:11px;color:var(--text-muted);line-height:1.2}
.admin-msg-status{display:block;font-size:10px;color:var(--text-muted);line-height:1.15}
  </style>

</head>
<body>

  <button class="mobile-menu-toggle" id="mobileMenuToggle" type="button">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
      <path d="M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z"/>
    </svg>
  </button>

  <div class="dashboard-container">

    <aside class="sidebar" id="sidebar">
      <div class="sidebar-header">
        <div class="sidebar-brand">
          <div class="sidebar-logo">
            <img src="PULOGO.webp" alt="Logo" class="logo-img">
          </div>
          <div class="sidebar-title">Digital Suggestion Box</div>
        </div>
      </div>

      <nav class="sidebar-nav">
        <div class="sidebar-section">
          <div class="sidebar-section-title">Analytics</div>

          <div class="sidebar-item">
            <a href="#" class="sidebar-link" id="anonymousLink">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
              </svg>
              <span>Anonymous</span>
              <span class="badge" id="anonymousCount" style="margin-left:auto;">0</span>
            </a>
          </div>

          <div class="sidebar-item">
            <a href="#" class="sidebar-link" id="nonAnonymousLink">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
              </svg>
              <span>Non-Anonymous</span>
              <span class="badge" id="nonAnonymousCount" style="margin-left:auto;">0</span>
            </a>
          </div>

          <div class="sidebar-item">
            <a href="#" class="sidebar-link" id="pendingLink">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 2a10 10 0 100 20 10 10 0 000-20zm1 11h-4V7h2v4h2v2z"/>
              </svg>
              <span>Pending</span>
              <span class="badge" id="pendingCount" style="margin-left:auto;">0</span>
            </a>
          </div>

          <div class="sidebar-item">
            <a href="#" class="sidebar-link" id="approvedLink">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                <path d="M9 16.17l-3.88-3.88L3.71 13.7 9 19l12-12-1.41-1.41z"/>
              </svg>
              <span>Resolved</span>
              <span class="badge" id="approvedCount" style="margin-left:auto;">0</span>
            </a>
          </div>

          <div class="sidebar-item">
            <a href="#" class="sidebar-link" id="allLink">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                <path d="M4 6h16v2H4V6zm0 5h16v2H4v-2zm0 5h16v2H4v-2z"/>
              </svg>
              <span>All Messages</span>
            </a>
          </div>
        </div>

        <div class="sidebar-section">
          <div class="sidebar-section-title">Account</div>

          <div class="sidebar-item">
            <a href="#" class="sidebar-link" id="profileLink">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
              </svg>
              <span>Administrator</span>
            </a>
          </div>

          <div class="sidebar-item">
            <a href="logout.php" class="sidebar-link" id="logoutLink">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                <path d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h8v-2H4V5z"/>
              </svg>
              <span>Logout</span>
            </a>
          </div>
        </div>
      </nav>
    </aside>

    <main class="main-content">
      <div class="main-body">
        <div class="messages-container">
          <div class="messages-header">
            <div class="header-left">
              <h3 id="messagesTitle">All Messages</h3>
            </div>

            <div class="date-filter">
              <input type="date" id="dateFilter">
            </div>
          </div>

          <div class="analytics-summary" id="analyticsSummary">
            <div class="analytics-mini-card">
              <div class="analytics-mini-title">Anonymous</div>
              <div class="analytics-mini-value" id="summaryAnonymous">0</div>
            </div>
            <div class="analytics-mini-card">
              <div class="analytics-mini-title">Non-Anonymous</div>
              <div class="analytics-mini-value" id="summaryNonAnonymous">0</div>
            </div>
            <div class="analytics-mini-card">
              <div class="analytics-mini-title">Pending</div>
              <div class="analytics-mini-value" id="summaryPending">0</div>
            </div>
            <div class="analytics-mini-card">
              <div class="analytics-mini-title">Resolved</div>
              <div class="analytics-mini-value" id="summaryApproved">0</div>
            </div>
          </div>

          <div class="messages-list" id="messagesList"></div>
        </div>
      </div>
    </main>
  </div>

  <div id="profileModal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center;">
    <div id="profileModalCard" style="background:white; padding:1.8rem; border-radius:14px; width:360px; max-width:90%; text-align:center; transform:scale(.9); opacity:0; transition:all .25s ease; border-top:4px solid var(--primary);">
      <h3 style="margin-bottom:1rem;">Administrator</h3>
      <p><strong>Name:</strong> <?php echo htmlspecialchars($userName); ?></p>
      <p><strong>Email:</strong> <?php echo htmlspecialchars($userEmail); ?></p>
      <p><strong>Role:</strong> Administrator</p>
      <button class="btn btn-primary" style="margin-top:1rem;"
        onclick="
          const m=document.getElementById('profileModal');
          const c=document.getElementById('profileModalCard');
          c.style.transform='scale(.9)';
          c.style.opacity='0';
          setTimeout(()=>{m.style.display='none';},200);
        ">
        Close
      </button>
    </div>
  </div>

  <div id="replyModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.55); z-index:1001; align-items:center; justify-content:center; backdrop-filter: blur(4px);">
    <div id="replyModalCard" style="background:white; padding:2rem; border-radius:1rem; width:900px; max-width:95%; max-height:85vh; overflow:hidden; display:flex; flex-direction:column; transform:scale(0.9); opacity:0; transition:all .25s ease;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.75rem; gap:10px; flex-wrap:wrap;">
        <h3 id="replyTitle">Conversation</h3>

        <button onclick="
          const m=document.getElementById('replyModal');
          const c=document.getElementById('replyModalCard');
          c.style.transform='scale(0.9)';
          c.style.opacity='0';
          setTimeout(()=>{m.style.display='none';},200);
        " style="background:none; border:none; font-size:20px; cursor:pointer; color:#555;">
          ✕
        </button>
      </div>

      <div id="originalMessage" style="flex:1; background:#f7f8fb; padding:1em 4.5em; border-radius:12px; margin-bottom:1em; overflow-y:auto; overflow-x:visible; display:flex; flex-direction:column; gap:8px; position:relative;"></div>

      <textarea id="replyInput" class="form-input" rows="4" placeholder="Type your reply..." style="width:100%;"></textarea>

      <div style="display:flex; justify-content:flex-end; margin-top:1rem; gap:10px; flex-wrap:wrap;">
<button class="btn resolve-btn" id="approveConversationBtn" type="button" style="padding:10px 14px;">Mark as Resolved</button>        <button class="btn btn-primary" id="sendReplyBtn" type="button">Send Reply</button>
      </div>
    </div>
    
  </div>

  <div id="reportModal" class="ds-modal-overlay">
  <div class="ds-modal-card danger">
    <div class="ds-modal-head">
      <div>
        <h3 class="ds-modal-title">Report Message</h3>
        <div class="ds-modal-sub">Send the report to the super admin with a clearer reason.</div>
      </div>
      <button type="button" id="closeReportModal" class="ds-icon-btn">✕</button>
    </div>
    <div class="report-body">
      <label>Reason</label>
      <select id="reportType" class="ds-select">
        <option value="harassment">Harassment</option>
        <option value="badwords">Bad Words</option>
        <option value="spam">Spam</option>
        <option value="offensive">Offensive</option>
        <option value="other">Other</option>
      </select>
      <label>Additional Details</label>
      <textarea id="reportNote" class="ds-textarea" placeholder="Explain the issue..."></textarea>
    </div>
    <div class="ds-modal-actions">
      <button id="cancelReportBtn" class="ds-btn secondary">Cancel</button>
      <button id="submitReportBtn" class="ds-btn danger">Submit Report</button>
    </div>
  </div>
</div>

<div id="editMessageModal" class="ds-modal-overlay">
  <div class="ds-modal-card primary">
    <div class="ds-modal-head">
      <div>
        <h3 class="ds-modal-title">Edit Message</h3>
        <div class="ds-modal-sub">Update your message directly inside the system.</div>
      </div>
      <button type="button" id="closeEditMessageModal" class="ds-icon-btn">✕</button>
    </div>
    <textarea id="editMessageInput" class="ds-textarea"></textarea>
    <div class="ds-modal-actions">
      <button type="button" id="cancelEditMessageBtn" class="ds-btn secondary">Cancel</button>
      <button type="button" id="saveEditMessageBtn" class="ds-btn primary">Save Changes</button>
    </div>
  </div>
</div>

<div id="deleteMessageModal" class="ds-modal-overlay">
  <div class="ds-modal-card danger" style="width:390px;">
    <div class="ds-modal-head">
      <div>
        <h3 class="ds-modal-title">Delete Message</h3>
        <div class="ds-modal-sub">This will hide the message from the conversation thread.</div>
      </div>
      <button type="button" id="closeDeleteMessageModal" class="ds-icon-btn">✕</button>
    </div>
    <p style="margin:0; color:#475569; font-size:14px; line-height:1.6;">Are you sure you want to delete this message? This action cannot be undone from the dashboard.</p>
    <div class="ds-modal-actions">
      <button type="button" id="cancelDeleteMessageBtn" class="ds-btn secondary">Cancel</button>
      <button type="button" id="confirmDeleteMessageBtn" class="ds-btn danger">Delete</button>
    </div>
  </div>
</div>
<div class="ds-toast-wrap" id="toastWrap"></div>

<script>
const API = 'admin-api.php';
let currentFilter = 'all';
let currentConversationId = null;
let selectedDate = '';
let showEditedOnly = false;

function getInitials(name) {
  return String(name || 'U')
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .map(n => n[0])
    .join('')
    .toUpperCase()
    .substring(0, 2) || 'U';
}

function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text ?? '';
  return div.innerHTML;
}

function formatTimestamp(timestamp) {
  const d = new Date(timestamp);
  if (isNaN(d.getTime())) return '';
  const time = d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
  const date = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  return `${time} • ${date}`;
}

document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('sidebar');
  const mobileMenuToggle = document.getElementById('mobileMenuToggle');
  const profileLink = document.getElementById('profileLink');
  const profileModal = document.getElementById('profileModal');
  const replyModal = document.getElementById('replyModal');
  const originalMessage = document.getElementById('originalMessage');
  let realtimeTimer = null;
  let threadLastMessageId = 0;
  let conversationOpen = false;

const editMessageModal = document.getElementById('editMessageModal');
const editMessageInput = document.getElementById('editMessageInput');
const saveEditMessageBtn = document.getElementById('saveEditMessageBtn');
const cancelEditMessageBtn = document.getElementById('cancelEditMessageBtn');
const closeEditMessageModal = document.getElementById('closeEditMessageModal');
function openEditModal(messageId, currentText) {
  selectedAdminMessageId = messageId;
  selectedAdminMessageText = currentText || '';
  if (editMessageInput) editMessageInput.value = selectedAdminMessageText;
  if (editMessageModal) editMessageModal.style.display = 'flex';
}

function closeEditModal() {
  if (editMessageModal) editMessageModal.style.display = 'none';
  selectedAdminMessageId = null;
  selectedAdminMessageText = '';
  if (editMessageInput) editMessageInput.value = '';
}

function openDeleteModal(messageId) {
  selectedAdminMessageId = messageId;
  if (deleteMessageModal) deleteMessageModal.style.display = 'flex';
}

function closeDeleteModal() {
  if (deleteMessageModal) deleteMessageModal.style.display = 'none';
  selectedAdminMessageId = null;
}

const deleteMessageModal = document.getElementById('deleteMessageModal');
const confirmDeleteMessageBtn = document.getElementById('confirmDeleteMessageBtn');
const cancelDeleteMessageBtn = document.getElementById('cancelDeleteMessageBtn');
const closeDeleteMessageModal = document.getElementById('closeDeleteMessageModal');

let selectedAdminMessageId = null;
let selectedAdminMessageText = '';

  const reportModal = document.getElementById('reportModal');
  const reportType = document.getElementById('reportType');
  const reportNote = document.getElementById('reportNote');
  const submitReportBtn = document.getElementById('submitReportBtn');
  const cancelReportBtn = document.getElementById('cancelReportBtn');
  const closeReportModal = document.getElementById('closeReportModal');
  const toastWrap = document.getElementById('toastWrap');
  let selectedMessageId = null;

  function showToast(message, type = 'info') {
    if (!toastWrap || !message) return;
    const toast = document.createElement('div');
    toast.className = `ds-toast ${type}`;
    toast.textContent = message;
    toastWrap.appendChild(toast);
    requestAnimationFrame(() => toast.classList.add('show'));
    setTimeout(() => {
      toast.classList.remove('show');
      setTimeout(() => toast.remove(), 220);
    }, 2600);
  }

  
  const replyInput = document.getElementById('replyInput');
  const sendReplyBtn = document.getElementById('sendReplyBtn');
  const approveConversationBtn = document.getElementById('approveConversationBtn');
  const anonymousLink = document.getElementById('anonymousLink');
  const nonAnonymousLink = document.getElementById('nonAnonymousLink');
  const pendingLink = document.getElementById('pendingLink');
  const approvedLink = document.getElementById('approvedLink');
  const allLink = document.getElementById('allLink');
  const messagesTitle = document.getElementById('messagesTitle');
  const messagesList = document.getElementById('messagesList');
  const replyTitle = document.getElementById('replyTitle');
  const dateFilterInput = document.getElementById('dateFilter');

  function closeMenus() {
    document.querySelectorAll('.thread-menu.show').forEach(m => m.classList.remove('show'));
    document.querySelectorAll('.admin-thread-row.menu-open').forEach(r => r.classList.remove('menu-open'));
  }

  function updateFilterUI() {
    if (anonymousLink) anonymousLink.classList.toggle('active', currentFilter === 'anonymous');
    if (nonAnonymousLink) nonAnonymousLink.classList.toggle('active', currentFilter === 'nonanonymous');
    if (pendingLink) pendingLink.classList.toggle('active', currentFilter === 'pending');
    if (approvedLink) approvedLink.classList.toggle('active', currentFilter === 'approved');
    if (allLink) allLink.classList.toggle('active', currentFilter === 'all');

    if (!messagesTitle) return;
    if (currentFilter === 'all') messagesTitle.textContent = 'All Messages';
    else if (currentFilter === 'anonymous') messagesTitle.textContent = 'Anonymous Messages';
    else if (currentFilter === 'nonanonymous') messagesTitle.textContent = 'Non-Anonymous Messages';
    else if (currentFilter === 'pending') messagesTitle.textContent = 'Pending Messages';
    else if (currentFilter === 'approved') messagesTitle.textContent = 'Resolved Messages';
  }

  async function loadAnalytics() {
    try {
      const res = await fetch(`${API}?action=getAnalytics&date=${encodeURIComponent(selectedDate)}`);
      const data = await res.json();
      if (!(data.success && data.analytics)) return;
      const anonymous = data.analytics.anonymous ?? 0;
      const nonAnonymous = data.analytics.nonAnonymous ?? 0;
      const pending = data.analytics.pending ?? 0;
      const approved = data.analytics.approved ?? 0;
      const setText = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
      setText('anonymousCount', anonymous);
      setText('nonAnonymousCount', nonAnonymous);
      setText('pendingCount', pending);
      setText('approvedCount', approved);
      setText('summaryAnonymous', anonymous);
      setText('summaryNonAnonymous', nonAnonymous);
      setText('summaryPending', pending);
      setText('summaryApproved', approved);
    } catch (err) {
      console.error('Failed to load analytics:', err);
    }
  }

  function displayMessages(convos) {
    if (!messagesList) return;
    if (!Array.isArray(convos) || convos.length === 0) {
      messagesList.innerHTML = `
        <div class="empty-state">
          <h4 class="empty-title">No messages found</h4>
          <p class="empty-description">
            ${currentFilter === 'anonymous' ? 'No anonymous messages yet.' :
              currentFilter === 'nonanonymous' ? 'No non-anonymous messages yet.' :
              currentFilter === 'pending' ? 'No pending messages found.' :
              currentFilter === 'approved' ? 'No resolved messages found.' :
              'Waiting for students to send messages.'}
          </p>
        </div>`;
      return;
    }
    messagesList.innerHTML = convos.map(c => {
      const rawPreview = (c.lastPreview || '').trim();
      const preview = rawPreview === '__CHAT_RESOLVED_MARKER__' ? '(No messages yet)' : (rawPreview || '(No messages yet)');
      const messageCount = c.messageCount || 0;
      const when = c.createdAt ? formatTimestamp(c.createdAt) : '';
      const subtitle = c.isAnonymous ? '' : `<div style="font-size:0.8125rem; color:var(--text-muted);">${escapeHtml(c.email || '')}</div>`;
      return `
        <div class="message convoItem" data-conversation-id="${Number(c.conversationId)}" style="padding:1.5rem; border-bottom:1px solid var(--border-light); margin:0; cursor:pointer;">
          <div style="display:flex; gap:1rem;">
            <div class="message-avatar">${getInitials(c.senderName || 'User')}</div>
            <div style="flex:1;">
              <div style="display:flex; justify-content:space-between; align-items:start; margin-bottom:0.5rem;">
                <div>
                  <div style="font-weight:600; color:var(--text-primary);">${escapeHtml(c.senderName || 'Unknown')}</div>
                  ${subtitle}
                </div>
                <div style="font-size:0.75rem; color:var(--text-muted);">${when}</div>
              </div>
              <div style="background:var(--bg-tertiary); padding:1rem; border-radius:0.5rem;">
                <p style="margin:0; color:var(--text-primary);">${escapeHtml(preview)}</p>
                <div style="margin-top:0.35rem; font-size:0.75rem; color:var(--text-muted); display:flex; justify-content:space-between;">
                  <span>Last sender: ${escapeHtml(c.lastSender || '')}</span>
                  <span>${messageCount} messages</span>
                </div>
              </div>
            </div>
          </div>
        </div>`;
    }).join('');

    messagesList.querySelectorAll('.convoItem').forEach(item => {
      item.addEventListener('click', () => {
        const id = Number(item.dataset.conversationId);
        if (id) openConversation(id, true);
      });
    });
  }

  async function loadMessages() {
    if (!messagesList) return;
    try {
      const url = `${API}?action=listConversations&filter=${encodeURIComponent(currentFilter)}&date=${encodeURIComponent(selectedDate)}`;
      const res = await fetch(url);
      const text = await res.text();
      let data;
      try { data = JSON.parse(text); }
      catch (e) {
        console.error('Admin API did not return JSON. RAW:', text);
        messagesList.innerHTML = `<div class="empty-state"><h4 class="empty-title">Error loading messages</h4><p class="empty-description">Check Console (F12). The API returned non-JSON output.</p></div>`;
        return;
      }
      if (!data.success) {
        messagesList.innerHTML = `<div class="empty-state"><h4 class="empty-title">No messages found</h4><p class="empty-description">${escapeHtml(data.message || 'No conversations')}</p></div>`;
        return;
      }
      displayMessages(Array.isArray(data.messages) ? data.messages : []);
    } catch (err) {
      console.error('Failed to load messages:', err);
      messagesList.innerHTML = `<div class="empty-state"><h4 class="empty-title">Error loading messages</h4><p class="empty-description">Network/server error. Check Console.</p></div>`;
    }
  }

  async function openConversation(conversationId, openModal = true) {
    try {
      const res = await fetch(`${API}?action=getConversation&conversationId=${conversationId}`);
      const data = await res.json();
      if (!data.success) {
        showToast(data.message || 'Failed to open conversation', 'error');
        return;
      }
      if (replyTitle && data.conversation) {
        replyTitle.textContent = data.conversation.senderName || 'Conversation';
      }
      currentConversationId = conversationId;

// FIX BUTTON STATE BASED ON DATABASE
if (approveConversationBtn && data.conversation) {
  const isResolved = Number(data.conversation.is_approved) === 1;

  if (isResolved) {
    approveConversationBtn.textContent = 'Resolved';
    approveConversationBtn.disabled = true;
    approveConversationBtn.classList.add('resolved');
  } else {
    approveConversationBtn.textContent = 'Mark as Resolved';
    approveConversationBtn.disabled = false;
    approveConversationBtn.classList.remove('resolved');
  }
}
      
      let thread = Array.isArray(data.thread) ? data.thread : [];
      threadLastMessageId = thread.length ? Number(thread[thread.length - 1].messageId || 0) : 0;
      conversationOpen = true;
      let html = '';
      let lastWasChatEndedMarker = false;
      thread.forEach(m => {
        if ((m.message || '') === '__CHAT_RESOLVED_MARKER__') {
          if (lastWasChatEndedMarker) return;
          lastWasChatEndedMarker = true;
          html += buildChatEndedNoticeHtml(m.messageId);
          return;
        }
        lastWasChatEndedMarker = false;
        const isAdmin = (m.senderRole === 'admin');
        const isDeleted = (Number(m.isDeleted || 0) === 1);
        const bubbleBg = isDeleted ? 'rgba(0,0,0,0.06)' : (isAdmin ? 'var(--primary)' : '#ffffff');
        const bubbleColor = isDeleted ? 'var(--text-muted)' : (isAdmin ? 'white' : 'var(--text-primary)');
        const safeMessage = escapeHtml(m.message || '');
        const menuHtml = !isDeleted ? `
  <div class="thread-side-actions">
    <button type="button" class="thread-menu-btn" data-thread-action="toggleMenu">⋯</button>
    <div class="thread-menu">
      ${isAdmin && Number(m.canEdit || 0) === 1 ? `<button type="button" data-thread-action="edit">Edit</button><button type="button" data-thread-action="delete">Delete</button>` : ''}
      ${!isAdmin ? `<button type="button" data-thread-action="report">Report</button>` : ''}
    </div>
  </div>` : '';
          
        html += `
          <div class="admin-thread-row ${isAdmin ? 'right' : 'left'}" data-msg-id="${m.messageId}">
            <div class="admin-thread-card">
              <div style="font-size:0.8rem; font-weight:600; margin-bottom:4px; text-align:${isAdmin ? 'right' : 'left'};">${escapeHtml(m.senderName || (isAdmin ? 'Admin' : 'Student'))}</div>
              <div class="admin-thread-bubble" style="background:${bubbleBg};color:${bubbleColor};">
                ${menuHtml}
                ${isDeleted ? '<span style="color:var(--text-muted); font-style:italic;">This message was deleted.</span>' : `<span class="admin-msg-text">${safeMessage}</span>`}
              </div>
              <div class="admin-msg-meta">
                <div class="admin-msg-time">${m.createdAt ? formatTimestamp(m.createdAt) : ''}</div>
                ${isAdmin && !isDeleted ? `<div class="admin-msg-status">${formatMessageStatus(m.status || 'sent')}</div>` : ''}
              </div>
            </div>
          </div>`;
      });
    
  function formatMessageStatus(status) {
    if (status === 'seen') return 'Seen';
    if (status === 'delivered') return 'Delivered';
    return 'Sent';
  }


  function buildChatEndedNoticeHtml(messageId = '') {
    return `
      <div class="admin-chat-ended-notice" data-msg-id="${messageId || ''}">
        <strong>Chat has been resolved.</strong>
        Chat ended.
      </div>`;
  }

  function buildThreadRowHtml(m) {
    if ((m.message || '') === '__CHAT_RESOLVED_MARKER__') {
      return buildChatEndedNoticeHtml(m.messageId);
    }
    const isAdmin = (m.senderRole === 'admin');
    const isDeleted = (Number(m.isDeleted || 0) === 1);
    const bubbleBg = isDeleted ? 'rgba(0,0,0,0.06)' : (isAdmin ? 'var(--primary)' : '#ffffff');
    const bubbleColor = isDeleted ? 'var(--text-muted)' : (isAdmin ? 'white' : 'var(--text-primary)');
    const safeMessage = escapeHtml(m.message || '');
    const menuHtml = !isDeleted ? `
      <div class="thread-side-actions">
        <button type="button" class="thread-menu-btn" data-thread-action="toggleMenu">⋯</button>
        <div class="thread-menu">
          ${isAdmin && Number(m.canEdit || 0) === 1 ? `<button type="button" data-thread-action="edit">Edit</button><button type="button" data-thread-action="delete">Delete</button>` : ''}
          ${!isAdmin ? `<button type="button" data-thread-action="report">Report</button>` : ''}
        </div>
      </div>` : '';

    return `
      <div class="admin-thread-row ${isAdmin ? 'right' : 'left'}" data-msg-id="${m.messageId}">
        <div class="admin-thread-card">
          <div style="font-size:0.8rem; font-weight:600; margin-bottom:4px; text-align:${isAdmin ? 'right' : 'left'};">${escapeHtml(m.senderName || (isAdmin ? 'Admin' : 'Student'))}</div>
          <div class="admin-thread-bubble" style="background:${bubbleBg};color:${bubbleColor};">
            ${menuHtml}
            ${isDeleted ? '<span style="color:var(--text-muted); font-style:italic;">This message was deleted.</span>' : `<span class="admin-msg-text">${safeMessage}</span>`}
          </div>
          <div class="admin-msg-meta">
                <div class="admin-msg-time">${m.createdAt ? formatTimestamp(m.createdAt) : ''}</div>
                ${isAdmin && !isDeleted ? `<div class="admin-msg-status">${formatMessageStatus(m.status || 'sent')}</div>` : ''}
              </div>
        </div>
      </div>`;
  }

  async function fetchNewThreadMessages() {
    if (!conversationOpen || !currentConversationId || !replyModal || replyModal.style.display === 'none') return;
    try {
      const res = await fetch(`${API}?action=getNewMessages&conversationId=${currentConversationId}&lastId=${threadLastMessageId}`);
      const data = await res.json();
      if (!data.success || !Array.isArray(data.messages) || !data.messages.length) return;
      const wasNearBottom = originalMessage ? (originalMessage.scrollHeight - originalMessage.scrollTop - originalMessage.clientHeight < 80) : true;
      data.messages.forEach((m) => {
        if (originalMessage) {
          const isMarker = (m.message || '') === '__CHAT_RESOLVED_MARKER__';
          const lastEl = originalMessage.lastElementChild;
          const lastIsMarker = lastEl && lastEl.classList && lastEl.classList.contains('admin-chat-ended-notice');
          if (!(isMarker && lastIsMarker)) {
            originalMessage.insertAdjacentHTML('beforeend', buildThreadRowHtml(m));
          }
        }
        threadLastMessageId = Math.max(threadLastMessageId, Number(m.messageId || 0));
      });
      if (wasNearBottom && originalMessage) originalMessage.scrollTop = originalMessage.scrollHeight;
      await markConversationSeen();
      await loadMessages();
    } catch (err) {
      console.error('Realtime thread fetch failed:', err);
    }
  }

  function startRealtimeThread() {
    if (realtimeTimer) clearInterval(realtimeTimer);
    realtimeTimer = setInterval(fetchNewThreadMessages, 1000);
  }

  function stopRealtimeThread() {
    conversationOpen = false;
    if (realtimeTimer) {
      clearInterval(realtimeTimer);
      realtimeTimer = null;
    }
  }

  async function markConversationSeen() {
    if (!currentConversationId) return;
    const fd = new FormData();
    fd.append('action', 'markConversationSeen');
    fd.append('conversationId', currentConversationId);
    try { await fetch(API, { method: 'POST', body: fd }); } catch (e) {}
  }

  if (originalMessage) {
        originalMessage.innerHTML = html || `<div style="color:var(--text-muted);">No messages yet.</div>`;
        setTimeout(() => { originalMessage.scrollTop = originalMessage.scrollHeight; }, 50);
      }
      if (openModal && replyModal) {
        replyModal.style.display = 'flex';
        setTimeout(() => {
          const card = document.getElementById('replyModalCard');
          if (card) { card.style.transform = 'scale(1)'; card.style.opacity = '1'; }
        }, 10);
        if (replyInput) { replyInput.value = ''; replyInput.focus(); }
      }
      startRealtimeThread();
      markConversationSeen();
    } catch (err) {
      console.error(err);
      showToast('Error opening conversation', 'error');
    }
  }

  if (originalMessage) {
    originalMessage.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-thread-action]');
      if (!btn) return;
      const row = btn.closest('.admin-thread-row');
      if (!row) return;
      const msgId = Number(row.dataset.msgId || 0);
      const menu = row.querySelector('.thread-menu');
      const action = btn.dataset.threadAction;
      if (action === 'toggleMenu') {
        e.preventDefault();
        e.stopPropagation();
        document.querySelectorAll('.thread-menu.show').forEach(m => { if (m !== menu) m.classList.remove('show'); });
        document.querySelectorAll('.admin-thread-row.menu-open').forEach(r => { if (r !== row) r.classList.remove('menu-open'); });
        if (menu) menu.classList.toggle('show');
        row.classList.toggle('menu-open');
        return;
      }
      if (action === 'report') {
  selectedMessageId = msgId;

  reportType.value = 'harassment';
  reportNote.value = '';

  reportModal.style.display = 'flex';

  closeMenus();
  return;
}
      if (action === 'edit') {
  const textEl = row.querySelector('.admin-msg-text');
  const currentText = textEl ? textEl.textContent : '';
  openEditModal(msgId, currentText);
  closeMenus();
  return;
}
      if (action === 'delete') {
  openDeleteModal(msgId);
  closeMenus();
  return;
}
    });
  }

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.thread-side-actions')) closeMenus();
    if (window.innerWidth <= 768 && sidebar && mobileMenuToggle) {
      if (!sidebar.contains(e.target) && !mobileMenuToggle.contains(e.target)) sidebar.classList.remove('show');
    }
    if (replyModal && e.target === replyModal) replyModal.style.display = 'none';
    if (profileModal && e.target === profileModal) profileModal.style.display = 'none';
    if (editMessageModal && e.target === editMessageModal) closeEditModal();
if (deleteMessageModal && e.target === deleteMessageModal) closeDeleteModal();
  });

  document.querySelectorAll('a.sidebar-link[href="#"]').forEach(a => {
    a.addEventListener('click', (e) => e.preventDefault());
  });

  if (mobileMenuToggle && sidebar) {
    mobileMenuToggle.addEventListener('click', () => sidebar.classList.toggle('show'));
  }

  if (profileLink && profileModal) {
    profileLink.addEventListener('click', (e) => {
      e.preventDefault();
      profileModal.style.display = 'flex';
      setTimeout(() => {
        const card = document.getElementById('profileModalCard');
        if (card) { card.style.transform = 'scale(1)'; card.style.opacity = '1'; }
      }, 10);
    });
  }

  const bindFilter = (el, value) => {
    if (!el) return;
    el.addEventListener('click', () => {
      currentFilter = value === 'all' ? 'all' : (currentFilter === value ? 'all' : value);
      updateFilterUI();
      loadMessages();
      loadAnalytics();
    });
  };

  bindFilter(anonymousLink, 'anonymous');
  bindFilter(nonAnonymousLink, 'nonanonymous');
  bindFilter(pendingLink, 'pending');
  bindFilter(approvedLink, 'approved');
  bindFilter(allLink, 'all');

  if (dateFilterInput) {
    dateFilterInput.addEventListener('change', () => {
      selectedDate = dateFilterInput.value;
      loadMessages();
      loadAnalytics();
    });
  }

  if (saveEditMessageBtn) {
    saveEditMessageBtn.addEventListener('click', async () => {
      const trimmed = (editMessageInput ? editMessageInput.value : '').trim();
      if (!selectedAdminMessageId) return;
      if (!trimmed) {
        showToast('Message cannot be empty.', 'error');
        return;
      }
      saveEditMessageBtn.disabled = true;
      const oldText = saveEditMessageBtn.textContent;
      saveEditMessageBtn.textContent = 'Saving...';
      try {
        const fd = new FormData();
        fd.append('action', 'editMessage');
        fd.append('messageId', selectedAdminMessageId);
        fd.append('message', trimmed);
        const res = await fetch(API, { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) {
          showToast(data.message || 'Failed to edit message', 'error');
          return;
        }
        closeEditModal();
        showToast('Message updated successfully.', 'success');
        await openConversation(currentConversationId, true);
        await loadMessages();
        await loadAnalytics();
      } catch (err) {
        console.error(err);
        showToast('Failed to edit message.', 'error');
      } finally {
        saveEditMessageBtn.disabled = false;
        saveEditMessageBtn.textContent = oldText;
      }
    });
  }

  if (confirmDeleteMessageBtn) {
    confirmDeleteMessageBtn.addEventListener('click', async () => {
      if (!selectedAdminMessageId) return;
      confirmDeleteMessageBtn.disabled = true;
      const oldText = confirmDeleteMessageBtn.textContent;
      confirmDeleteMessageBtn.textContent = 'Deleting...';
      try {
        const fd = new FormData();
        fd.append('action', 'deleteMessage');
        fd.append('messageId', selectedAdminMessageId);
        const res = await fetch(API, { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) {
          showToast(data.message || 'Failed to delete message', 'error');
          return;
        }
        closeDeleteModal();
        showToast('Message deleted.', 'success');
        await openConversation(currentConversationId, true);
        await loadMessages();
        await loadAnalytics();
      } catch (err) {
        console.error(err);
        showToast('Failed to delete message.', 'error');
      } finally {
        confirmDeleteMessageBtn.disabled = false;
        confirmDeleteMessageBtn.textContent = oldText;
      }
    });
  }

  if (cancelEditMessageBtn) cancelEditMessageBtn.addEventListener('click', closeEditModal);
  if (closeEditMessageModal) closeEditMessageModal.addEventListener('click', closeEditModal);
  if (cancelDeleteMessageBtn) cancelDeleteMessageBtn.addEventListener('click', closeDeleteModal);
  if (closeDeleteMessageModal) closeDeleteMessageModal.addEventListener('click', closeDeleteModal);
  if (cancelReportBtn) cancelReportBtn.addEventListener('click', () => { reportModal.style.display = 'none'; selectedMessageId = null; });
  if (closeReportModal) closeReportModal.addEventListener('click', () => { reportModal.style.display = 'none'; selectedMessageId = null; });

  if (sendReplyBtn) {
    sendReplyBtn.style.display = showEditedOnly ? 'none' : 'inline-flex';
    sendReplyBtn.addEventListener('click', async () => {
      const reply = replyInput ? replyInput.value.trim() : '';
      if (!reply) return;
      if (!currentConversationId) { showToast('Walang naka-open na conversation.', 'error'); return; }
      sendReplyBtn.disabled = true;
      const oldText = sendReplyBtn.textContent;
      sendReplyBtn.textContent = 'Sending...';
      const fd = new FormData();
      fd.append('action', 'sendMessage');
      fd.append('conversationId', currentConversationId);
      fd.append('reply', reply);
      try {
        const res = await fetch(API, { method: 'POST', body: fd });
        const data = await res.json();
        if (!data.success) { showToast('Failed to send reply: ' + (data.message || 'Unknown error'), 'error'); return; }
        if (replyInput) replyInput.value = '';
        showToast('Reply sent successfully.', 'success');
        await openConversation(currentConversationId, true);
        await loadMessages();
        await loadAnalytics();
      } catch (err) {
        console.error(err);
        showToast('An error occurred. Please try again.', 'error');
      } finally {
        sendReplyBtn.disabled = false;
        sendReplyBtn.textContent = oldText;
      }
    });
  }

  if (approveConversationBtn) {
    approveConversationBtn.addEventListener('click', async () => {
      if (!currentConversationId) return;
      approveConversationBtn.disabled = true;
      approveConversationBtn.textContent = 'Resolving...';
      try {
        const fd = new FormData();
        fd.append('action', 'approveConversation');
        fd.append('conversationId', currentConversationId);
        const res = await fetch(API, { method: 'POST', body: fd });
        const data = await res.json();
        if (data.success) {
          approveConversationBtn.textContent = 'Resolved';
          approveConversationBtn.classList.add('resolved');
          approveConversationBtn.disabled = true;
          showToast('Conversation marked as resolved.', 'success');
          stopRealtimeThread();
          await openConversation(currentConversationId, false);
          await loadMessages();
          await loadAnalytics();
        } else {
          approveConversationBtn.textContent = 'Mark as Resolved';
          approveConversationBtn.classList.remove('resolved');
          approveConversationBtn.disabled = false;
          showToast(data.message || 'Failed to resolve.', 'error');
        }
      } catch (err) {
        console.error(err);
        approveConversationBtn.textContent = 'Mark as Resolved';
        approveConversationBtn.classList.remove('resolved');
        approveConversationBtn.disabled = false;
        showToast('Failed to resolve.', 'error');
      }
    });
  }

  updateFilterUI();
  loadAnalytics();
  loadMessages();

  if (submitReportBtn) {
    submitReportBtn.addEventListener('click', async () => {
      if (!selectedMessageId) return;
      const fd = new FormData();
      fd.append('action', 'reportMessage');
      fd.append('messageId', selectedMessageId);
      fd.append('reason', reportType.value);
      fd.append('note', reportNote.value.trim());
      try {
        const res = await fetch(API, { method: 'POST', body: fd });
        const data = await res.json();
        showToast(data.message || 'Report submitted', data.success ? 'success' : 'error');
        if (data.success) {
          reportModal.style.display = 'none';
          selectedMessageId = null;
        }
      } catch (err) {
        console.error(err);
        showToast('Failed to submit report', 'error');
      }
    });
  }

  setInterval(loadAnalytics, 5000);
});
</script>
</body>
</html>