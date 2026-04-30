<?php
require_once 'config.php';
requireSuperAdmin();
$userName = $_SESSION['full_name'] ?? 'Super Admin';
$userEmail = $_SESSION['email'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Super Admin Dashboard</title>
  <link rel="stylesheet" href="styles.css">
  <style>
    :root{--sa-bg:#f3f7ff;--sa-card:#fff;--sa-border:#dbe4f0;--sa-text:#0f172a;--sa-muted:#64748b;--sa-primary:#1d4ed8;--sa-primary-dark:#1e3a8a;--sa-danger:#dc2626;--sa-danger-dark:#991b1b;--sa-success:#059669;--sa-success-dark:#065f46;--sa-warning:#d97706;--sa-shadow:0 18px 45px rgba(15,23,42,.10)}
    *{box-sizing:border-box}body{margin:0;background:linear-gradient(180deg,#eef4ff 0%,#f8fbff 100%);color:var(--sa-text);font-family:Arial,sans-serif}
    .sa-shell{display:grid;grid-template-columns:290px 1fr;min-height:100vh}
    .sa-sidebar{background:linear-gradient(180deg,#0f172a,#172554);color:#fff;padding:24px 18px;display:flex;flex-direction:column;gap:20px;box-shadow:18px 0 45px rgba(15,23,42,.14)}
    .sa-brand{display:flex;align-items:center;gap:14px}.sa-brand img{width:58px;height:58px;object-fit:contain}.sa-brand h1{font-size:18px;margin:0}.sa-brand small{color:#bfdbfe}
    .sa-user{padding:14px;border-radius:18px;background:rgba(255,255,255,.09);font-size:14px;line-height:1.5;border:1px solid rgba(255,255,255,.08)}
    .sa-nav-group{display:grid;gap:8px}.sa-group-title{font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#93c5fd;padding:0 10px}
    .sa-link{display:flex;align-items:center;gap:10px;padding:12px 14px;border-radius:16px;color:#e2e8f0;text-decoration:none;font-weight:700;background:transparent;border:1px solid transparent;transition:.18s}.sa-link:hover,.sa-link.active{background:rgba(255,255,255,.10);border-color:rgba(255,255,255,.12);transform:translateX(2px)}
    .sa-main{padding:24px}.sa-top{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:18px}.sa-top h2{margin:0;font-size:30px}.sa-top .muted{color:var(--sa-muted)}
    .sa-card{background:rgba(255,255,255,.9);border:1px solid var(--sa-border);border-radius:26px;padding:22px;box-shadow:var(--sa-shadow);backdrop-filter:blur(8px)}
    .sa-section{display:none}.sa-section.active{display:block}.sa-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
    .sa-stat{padding:18px;border-radius:20px;background:linear-gradient(180deg,#ffffff,#eef5ff);border:1px solid #dbeafe}.sa-stat .label{font-size:13px;color:var(--sa-muted)}.sa-stat .value{font-size:28px;font-weight:800;margin-top:6px}
    .sa-table-wrap{overflow:auto}.sa-table{width:100%;border-collapse:collapse}.sa-table th,.sa-table td{padding:14px 10px;border-bottom:1px solid var(--sa-border);font-size:14px;text-align:left;vertical-align:top}.sa-table th{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:var(--sa-muted)}
    .sa-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}.sa-toolbar .muted{color:var(--sa-muted);font-size:13px}
    .sa-btn{border:none;border-radius:14px;padding:11px 15px;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:8px;transition:.18s}.sa-btn:hover{transform:translateY(-1px)}
    .sa-btn.primary{background:linear-gradient(135deg,var(--sa-primary),var(--sa-primary-dark));color:#fff}.sa-btn.secondary{background:#edf2f7;color:#0f172a}.sa-btn.danger{background:linear-gradient(135deg,var(--sa-danger),var(--sa-danger-dark));color:#fff}.sa-btn.success{background:linear-gradient(135deg,var(--sa-success),var(--sa-success-dark));color:#fff}.sa-btn.warning{background:linear-gradient(135deg,#f59e0b,var(--sa-warning));color:#fff}.sa-btn.ghost{background:#fff;color:#334155;border:1px solid #dbe4f0}
    .sa-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.sa-field{display:grid;gap:6px}.sa-input,.sa-select{width:100%;padding:12px 13px;border-radius:14px;border:1px solid #cbd5e1;background:#fff;outline:none}.sa-input:focus,.sa-select:focus{border-color:#60a5fa;box-shadow:0 0 0 4px rgba(59,130,246,.10)}
    .sa-pill{display:inline-flex;align-items:center;padding:5px 10px;border-radius:999px;background:#eef2ff;color:#3730a3;font-size:12px;font-weight:700}.sa-pill.pending{background:#fef3c7;color:#92400e}.sa-pill.suspended{background:#fee2e2;color:#991b1b}.sa-pill.dismissed{background:#e2e8f0;color:#334155}.sa-pill.active{background:#dcfce7;color:#166534}
    .sa-report-card{border:1px solid #d9dee7;border-radius:24px;padding:20px;background:#fff;display:grid;gap:14px;box-shadow:inset 0 0 0 1px rgba(255,255,255,.45)}
    .sa-report-head{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start}.sa-report-title{font-size:20px;font-weight:800;line-height:1.25;margin:0}.sa-report-sub{color:#64748b;font-size:13px;margin-top:6px}.sa-report-message{background:#f3f6fb;border:1px solid #dbe4f0;border-radius:18px;padding:14px;line-height:1.55}.sa-report-label{font-size:12px;color:#64748b;margin-bottom:8px}.sa-report-text{font-size:15px;color:#0f172a}.sa-report-meta{display:grid;grid-template-columns:1fr;gap:10px}.sa-meta-line{font-size:14px;line-height:1.55}.sa-meta-line strong{font-weight:800}.sa-reveal-box{font-size:14px;background:#edf4ff;border:1px solid #bfd6fb;border-radius:16px;padding:14px}.sa-suspend-box{font-size:14px;background:#fff1f1;border:1px solid #fecaca;border-radius:16px;padding:14px;color:#991b1b}.sa-actions{display:flex;gap:12px;flex-wrap:wrap}.sa-actions .sa-btn{border-radius:14px;padding:11px 18px}
    .sa-filter-group{display:flex;gap:10px;flex-wrap:wrap}.sa-filter-btn{border:none;padding:10px 14px;border-radius:999px;background:#eef2ff;color:#1e3a8a;font-weight:700;cursor:pointer}.sa-filter-btn.active{background:linear-gradient(135deg,#2563eb,#1e40af);color:#fff;box-shadow:0 12px 22px rgba(37,99,235,.18)}
    .sa-toast-wrap{position:fixed;top:18px;right:18px;display:grid;gap:10px;z-index:5000}.sa-toast{min-width:270px;max-width:360px;background:#0f172a;color:#fff;padding:14px 16px;border-radius:16px;box-shadow:0 18px 40px rgba(15,23,42,.22);opacity:0;transform:translateY(-8px);transition:all .22s ease}.sa-toast.show{opacity:1;transform:translateY(0)}.sa-toast.success{background:linear-gradient(135deg,#059669,#064e3b)}.sa-toast.error{background:linear-gradient(135deg,#dc2626,#7f1d1d)}.sa-toast.info{background:linear-gradient(135deg,#2563eb,#172554)}
    .sa-modal{display:none;position:fixed;inset:0;background:rgba(2,6,23,.55);backdrop-filter:blur(8px);z-index:4500;align-items:center;justify-content:center;padding:16px}.sa-modal-card{width:480px;max-width:100%;background:linear-gradient(180deg,#fff,#f8fbff);border-radius:26px;padding:24px;border:1px solid rgba(148,163,184,.30);box-shadow:0 30px 80px rgba(15,23,42,.25)}.sa-modal-card.danger{border-top:5px solid var(--sa-danger)}.sa-modal-card.primary{border-top:5px solid var(--sa-primary)}.sa-modal-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:12px}.sa-modal-title{margin:0;font-size:24px}.sa-modal-sub{margin:4px 0 0;color:var(--sa-muted);font-size:13px;line-height:1.55}.sa-close{width:40px;height:40px;border:none;border-radius:13px;background:#edf2f7;color:#334155;font-weight:700;font-size:18px;cursor:pointer}.sa-modal-body{display:grid;gap:12px}.sa-modal-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:18px}
    .sa-empty{padding:24px;border:1px dashed #cbd5e1;border-radius:18px;text-align:center;color:var(--sa-muted);background:#fff}
    @media (max-width:1100px){.sa-grid{grid-template-columns:1fr 1fr}.sa-form-grid{grid-template-columns:1fr}.sa-shell{grid-template-columns:1fr}.sa-sidebar{position:sticky;top:0;z-index:5}}
    @media (max-width:700px){.sa-grid,.sa-report-meta{grid-template-columns:1fr}.sa-main{padding:16px}.sa-sidebar{padding:18px 14px}.sa-top h2{font-size:24px}.sa-actions{flex-direction:column}.sa-actions .sa-btn{justify-content:center;width:100%}}
  </style>
</head>
<body>
<div class="sa-shell">
  <aside class="sa-sidebar">
    <div class="sa-brand">
      <img src="PULOGO.webp" alt="Logo">
      <div><h1>Super Admin</h1><small>Digital Suggestion Box</small></div>
    </div>
    <div class="sa-user"><strong><?php echo htmlspecialchars($userName); ?></strong><br><?php echo htmlspecialchars($userEmail); ?></div>
    <div class="sa-nav-group">
      <div class="sa-group-title">Sidebar</div>
      <a href="#" class="sa-link active" data-section="logsSection">Activity Logs</a>
      <a href="#" class="sa-link" data-section="reportsSection">Message Reports</a>
      <a href="#" class="sa-link" data-section="accountsSection">Create Account</a>
      <a href="#" class="sa-link" data-section="manageSection">Manage Account</a>
      <a href="#" class="sa-link" data-section="analyticsSection">Analytics</a>
      <a href="#" class="sa-link" data-section="downloadsSection">Downloadable Reports</a>
      <a href="logout.php" class="sa-link">Logout</a>
    </div>
  </aside>
  <main class="sa-main">
    <div class="sa-top"><div><h2>Super Admin Dashboard</h2><div class="muted">Advanced popups, cleaner actions, and quicker account filtering for super admin tasks.</div></div></div>

    <section class="sa-section active" id="logsSection">
      <div class="sa-card">
        <div class="sa-toolbar"><div><h3 style="margin:0;">Activity Logs</h3><div class="muted">Review recent actions across the system.</div></div><button class="sa-btn primary" onclick="loadLogs()">Refresh Logs</button></div>
        <div class="sa-table-wrap"><table class="sa-table"><thead><tr><th>Name</th><th>Role</th><th>Action</th><th>Channel</th><th>Details</th><th>Date</th><th>Options</th></tr></thead><tbody id="logsBody"><tr><td colspan="7">Loading logs...</td></tr></tbody></table></div>
      </div>
    </section>

    <section class="sa-section" id="reportsSection">
      <div class="sa-card">
        <div class="sa-toolbar"><div><h3 style="margin:0;">Message Reports</h3><div class="muted">Review reported student messages, reveal identity, suspend for 3 days, or dismiss.</div></div><button class="sa-btn primary" onclick="loadReports()">Refresh Reports</button></div>
        <div id="reportsWrap" style="display:grid;gap:14px;"></div>
      </div>
    </section>

    <section class="sa-section" id="accountsSection">
      <div class="sa-card">
        <div class="sa-toolbar"><div><h3 style="margin:0;">Create Account</h3><div class="muted">Create student or admin accounts from the dashboard.</div></div></div>
        <div class="sa-form-grid">
          <div class="sa-field"><label>Full Name</label><input id="fullName" class="sa-input" type="text" placeholder="Enter full name"></div>
          <div class="sa-field"><label>School Email</label><input id="email" class="sa-input" type="email" placeholder="example@panpacificu.edu.ph"></div>
          <div class="sa-field"><label>Password</label><input id="password" class="sa-input" type="password" placeholder="Minimum 8 characters"></div>
          <div class="sa-field"><label>Role</label><select id="role" class="sa-select"><option value="student">Student</option><option value="admin">Admin</option></select></div>
        </div>
        <div style="margin-top:14px;"><button class="sa-btn primary" onclick="createUser()">Create Account</button></div>
      </div>
    </section>

    <section class="sa-section" id="manageSection">
      <div class="sa-card">
        <div class="sa-toolbar">
          <div><h3 style="margin:0;">Manage Account</h3><div class="muted">Filter active and suspended students faster, then suspend, unsuspend, or delete directly.</div></div>
          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
            <div class="sa-filter-group">
              <button class="sa-filter-btn active" data-user-filter="all">All</button>
              <button class="sa-filter-btn" data-user-filter="active">Active</button>
              <button class="sa-filter-btn" data-user-filter="suspended">Suspended</button>
            </div>
            <button class="sa-btn primary" onclick="loadUsers()">Refresh Accounts</button>
          </div>
        </div>
        <div class="sa-table-wrap"><table class="sa-table"><thead><tr><th>Full Name</th><th>Email</th><th>Role</th><th>Status</th><th>Created</th><th>Options</th></tr></thead><tbody id="usersBody"><tr><td colspan="6">Loading accounts...</td></tr></tbody></table></div>
      </div>
    </section>

    <section class="sa-section" id="analyticsSection">
      <div class="sa-card"><div class="sa-toolbar"><div><h3 style="margin:0;">Analytics</h3><div class="muted">System overview.</div></div><button class="sa-btn primary" onclick="loadAnalytics()">Refresh Analytics</button></div><div class="sa-grid" id="analyticsGrid"></div></div>
    </section>

    <section class="sa-section" id="downloadsSection">
      <div class="sa-card">
        <div class="sa-toolbar"><div><h3 style="margin:0;">Downloadable Reports</h3><div class="muted">Download weekly reports in Excel-friendly CSV or PDF.</div></div></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;"><a class="sa-btn success" href="super-admin-api.php?action=exportWeeklyReport&format=csv">Download Weekly Excel</a><a class="sa-btn primary" href="super-admin-api.php?action=exportWeeklyReport&format=pdf">Download Weekly PDF</a></div>
      </div>
    </section>
  </main>
</div>

<div class="sa-toast-wrap" id="toastWrap"></div>
<div class="sa-modal" id="actionModal">
  <div class="sa-modal-card primary" id="actionModalCard">
    <div class="sa-modal-head">
      <div>
        <h3 class="sa-modal-title" id="modalTitle">Confirm Action</h3>
        <div class="sa-modal-sub" id="modalSub">Please review this action.</div>
      </div>
      <button class="sa-close" type="button" id="closeActionModal">✕</button>
    </div>
    <div class="sa-modal-body" id="modalBody"></div>
    <div class="sa-modal-actions">
      <button class="sa-btn secondary" type="button" id="cancelActionBtn">Cancel</button>
      <button class="sa-btn primary" type="button" id="confirmActionBtn">Confirm</button>
    </div>
  </div>
</div>

<script>
const API = 'super-admin-api.php';
let usersCache = [];
let currentUserFilter = 'all';
let currentAction = null;
const links = document.querySelectorAll('[data-section]');
const toastWrap = document.getElementById('toastWrap');
const actionModal = document.getElementById('actionModal');
const actionModalCard = document.getElementById('actionModalCard');
const modalTitle = document.getElementById('modalTitle');
const modalSub = document.getElementById('modalSub');
const modalBody = document.getElementById('modalBody');
const confirmActionBtn = document.getElementById('confirmActionBtn');
const cancelActionBtn = document.getElementById('cancelActionBtn');
const closeActionModal = document.getElementById('closeActionModal');

links.forEach(link => link.addEventListener('click', e => {
  e.preventDefault();
  document.querySelectorAll('.sa-link').forEach(l => l.classList.remove('active'));
  link.classList.add('active');
  document.querySelectorAll('.sa-section').forEach(s => s.classList.remove('active'));
  document.getElementById(link.dataset.section).classList.add('active');
}));

document.querySelectorAll('[data-user-filter]').forEach(btn => {
  btn.addEventListener('click', () => {
    currentUserFilter = btn.dataset.userFilter;
    document.querySelectorAll('[data-user-filter]').forEach(b => b.classList.toggle('active', b === btn));
    renderUsers();
  });
});

function escapeHtml(v){const d=document.createElement('div'); d.textContent=v ?? ''; return d.innerHTML;}
async function fetchJson(url, opts){ const res = await fetch(url, opts); return res.json(); }
function showToast(message, type='info'){ if(!message) return; const el=document.createElement('div'); el.className=`sa-toast ${type}`; el.textContent=message; toastWrap.appendChild(el); requestAnimationFrame(()=>el.classList.add('show')); setTimeout(()=>{el.classList.remove('show'); setTimeout(()=>el.remove(),220);},2800); }
function closeModal(){ actionModal.style.display='none'; currentAction=null; modalBody.innerHTML=''; }
function openModal({title, sub='', danger=false, confirmText='Confirm', confirmClass='primary', bodyHtml='', onConfirm}){
  modalTitle.textContent = title;
  modalSub.textContent = sub;
  modalBody.innerHTML = bodyHtml;
  actionModalCard.className = `sa-modal-card ${danger ? 'danger' : 'primary'}`;
  confirmActionBtn.textContent = confirmText;
  confirmActionBtn.className = `sa-btn ${confirmClass}`;
  currentAction = onConfirm;
  actionModal.style.display = 'flex';
}
confirmActionBtn.addEventListener('click', async () => {
  if (!currentAction) return;
  confirmActionBtn.disabled = true;
  const old = confirmActionBtn.textContent;
  confirmActionBtn.textContent = 'Processing...';
  try { await currentAction(); } finally { confirmActionBtn.disabled = false; confirmActionBtn.textContent = old; }
});
[cancelActionBtn, closeActionModal].forEach(btn => btn.addEventListener('click', closeModal));
actionModal.addEventListener('click', e => { if (e.target === actionModal) closeModal(); });

async function doPost(action, entries){
  const fd = new FormData();
  fd.append('action', action);
  Object.entries(entries || {}).forEach(([k,v]) => fd.append(k, v));
  return await fetchJson(API,{method:'POST',body:fd});
}

async function loadLogs(){
  const data = await fetchJson(API+'?action=getLogs');
  const tbody = document.getElementById('logsBody');
  if(!data.success || !data.logs?.length){ tbody.innerHTML='<tr><td colspan="7">No logs found.</td></tr>'; return; }
  tbody.innerHTML = data.logs.map(log => `<tr>
    <td>${escapeHtml(log.fullName || 'Unknown')}</td>
    <td>${escapeHtml(log.role || '')}</td>
    <td>${escapeHtml(log.action || '')}</td>
    <td>${escapeHtml(log.channel || '')}</td>
    <td>${escapeHtml(log.description || '')}</td>
    <td>${escapeHtml(log.createdAt || '')}</td>
    <td><button class="sa-btn danger" onclick="confirmDeleteLog(${Number(log.logId)})">Delete Log</button></td>
  </tr>`).join('');
}

function confirmDeleteLog(id){
  openModal({
    title:'Delete Log', sub:'This will permanently remove the activity log entry.', danger:true, confirmText:'Delete Log', confirmClass:'danger',
    bodyHtml:`<div class="sa-meta-box">Are you sure you want to delete this log entry?</div>`,
    onConfirm: async () => {
      const data = await doPost('deleteLog', {logId:id});
      showToast(data.message || 'Done', data.success ? 'success' : 'error');
      if (data.success) { closeModal(); loadLogs(); }
    }
  });
}

async function createUser(){
  const fd = new FormData();
  fd.append('action','createUser');
  fd.append('fullName',document.getElementById('fullName').value.trim());
  fd.append('email',document.getElementById('email').value.trim());
  fd.append('password',document.getElementById('password').value);
  fd.append('role',document.getElementById('role').value);
  const data = await fetchJson(API,{method:'POST',body:fd});
  showToast(data.message || 'Done', data.success ? 'success' : 'error');
  if(data.success){ document.getElementById('fullName').value=''; document.getElementById('email').value=''; document.getElementById('password').value=''; loadUsers(); }
}

async function loadUsers(){
  const data = await fetchJson(API+'?action=getUsers');
  usersCache = data.success && Array.isArray(data.users) ? data.users : [];
  renderUsers();
}

function renderUsers(){
  const tbody=document.getElementById('usersBody');
  let rows = usersCache.filter(user => {
    if (currentUserFilter === 'active') return Number(user.isSuspended) !== 1;
    if (currentUserFilter === 'suspended') return Number(user.isSuspended) === 1;
    return true;
  });
  if(!rows.length){ tbody.innerHTML='<tr><td colspan="6">No matching accounts found.</td></tr>'; return; }
  tbody.innerHTML = rows.map(user => {
    const suspended = Number(user.isSuspended) === 1;
    const statusHtml = suspended
      ? `<span class="sa-pill suspended">Suspended</span><div style="margin-top:6px;color:#991b1b;font-size:12px;">${escapeHtml(user.suspensionReason || '')}${user.suspendedUntil ? ' • until ' + escapeHtml(user.suspendedUntil) : ''}</div>`
      : `<span class="sa-pill active">Active</span>`;
    const actionButtons = suspended
      ? `<button class="sa-btn warning" onclick="confirmUnsuspendUser(${Number(user.userId)}, '${escapeHtml((user.fullName||'').replace(/'/g, "\\'"))}')">Unsuspend</button><button class="sa-btn danger" onclick="confirmDeleteUser(${Number(user.userId)}, '${escapeHtml((user.fullName||'').replace(/'/g, "\\'"))}')">Delete Account</button>`
      : `${user.role === 'student' ? `<button class="sa-btn secondary" onclick="confirmSuspendUser(${Number(user.userId)}, '${escapeHtml((user.fullName||'').replace(/'/g, "\\'"))}')">Suspend</button>` : ''}<button class="sa-btn danger" onclick="confirmDeleteUser(${Number(user.userId)}, '${escapeHtml((user.fullName||'').replace(/'/g, "\\'"))}')">Delete Account</button>`;
    return `<tr>
      <td>${escapeHtml(user.fullName)}</td>
      <td>${escapeHtml(user.email)}</td>
      <td>${escapeHtml(user.role)}</td>
      <td>${statusHtml}</td>
      <td>${escapeHtml(user.createdAt || '')}</td>
      <td><div class="sa-actions">${actionButtons}</div></td>
    </tr>`;
  }).join('');
}

function confirmDeleteUser(id,name){
  openModal({title:'Delete Account', sub:'This cannot be undone once the account is removed.', danger:true, confirmText:'Delete Account', confirmClass:'danger', bodyHtml:`<div class="sa-meta-box"><strong>${name}</strong> will be removed from the system.</div>`, onConfirm: async()=>{
    const data = await doPost('deleteUser',{userId:id});
    showToast(data.message || 'Done', data.success ? 'success' : 'error');
    if(data.success){ closeModal(); loadUsers(); loadLogs(); loadAnalytics(); }
  }});
}
function confirmSuspendUser(id,name){
  openModal({title:'Suspend Account', sub:'Suspend this student account for 3 days.', danger:false, confirmText:'Suspend Student', confirmClass:'warning', bodyHtml:`<div class="sa-meta-box"><strong>${name}</strong> will be suspended for 3 days.</div>`, onConfirm: async()=>{
    const data = await doPost('suspendUser',{userId:id,reason:'manual super admin action'});
    showToast(data.message || 'Done', data.success ? 'success' : 'error');
    if(data.success){ closeModal(); loadUsers(); loadReports(); loadAnalytics(); }
  }});
}
function confirmUnsuspendUser(id,name){
  openModal({title:'Unsuspend Account', sub:'Allow this student to log in again.', danger:false, confirmText:'Unsuspend Student', confirmClass:'success', bodyHtml:`<div class="sa-meta-box"><strong>${name}</strong> will be restored as an active account.</div>`, onConfirm: async()=>{
    const data = await doPost('dismissUser',{userId:id});
    showToast(data.message || 'Done', data.success ? 'success' : 'error');
    if(data.success){ closeModal(); loadUsers(); loadReports(); loadAnalytics(); }
  }});
}

async function loadAnalytics(){
  const data=await fetchJson(API+'?action=getAnalytics');
  const box=document.getElementById('analyticsGrid');
  if(!data.success){ box.innerHTML='<div>Failed to load analytics.</div>'; return; }
  const a=data.analytics||{};
  box.innerHTML=[['Students',a.students],['Admins',a.admins],['Activity Logs',a.logs],['Pending Reports',a.reportsPending],['Suspended Reports',a.reportsSuspended]].map(item=>`<div class="sa-stat"><div class="label">${item[0]}</div><div class="value">${Number(item[1] || 0)}</div></div>`).join('');
}

async function loadReports(){
  const data=await fetchJson(API+'?action=getMessageReports');
  const wrap=document.getElementById('reportsWrap');
  if(!data.success || !data.reports?.length){ wrap.innerHTML='<div class="sa-empty">No reported messages right now.</div>'; return; }
  wrap.innerHTML=data.reports.map(report=>{
    const suspended = Number(report.isSuspended) === 1;
    const revealed = Number(report.revealIdentity) === 1;
    const status = String(report.status || 'pending').toLowerCase();
    const statusClass = status === 'suspended' ? 'suspended' : (status === 'dismissed' ? 'dismissed' : 'pending');
    const studentName = revealed ? (report.realStudentName || report.studentName || 'Hidden Student') : 'Hidden Student';
    const studentEmail = revealed ? (report.realStudentEmail || report.studentEmail || '') : '';
    const messageText = report.messageText || report.message || '';
    return `<div class="sa-report-card">
      <div class="sa-report-head">
        <div>
          <div class="sa-report-title">${escapeHtml(studentName)}</div>
          <div class="sa-report-sub">Reported by ${escapeHtml(report.adminName || 'System Admin')} • ${escapeHtml(report.createdAt || '')}</div>
        </div>
        <span class="sa-pill ${statusClass}">${escapeHtml(status)}</span>
      </div>
      <div class="sa-report-message">
        <div class="sa-report-label">Reported message</div>
        <div class="sa-report-text">${escapeHtml(messageText)}</div>
      </div>
      <div class="sa-report-meta">
        <div class="sa-meta-line"><strong>Reason:</strong> ${escapeHtml(report.reason || '')}</div>
        ${report.note ? `<div class="sa-meta-line"><strong>Note:</strong> ${escapeHtml(report.note)}</div>` : ''}
        ${revealed ? `<div class="sa-reveal-box"><strong>Real student:</strong> ${escapeHtml(studentName)}<br><strong>Email:</strong> ${escapeHtml(studentEmail)}</div>` : ''}
        ${suspended ? `<div class="sa-suspend-box">Student is suspended for <strong>${escapeHtml(report.suspensionReason || 'reported content')}</strong>${report.suspendedUntil ? ` until <strong>${escapeHtml(report.suspendedUntil)}</strong>.` : '.'}</div>` : ''}
      </div>
      <div class="sa-actions">
        ${revealed ? '<button class="sa-btn ghost" disabled>Identity Revealed</button>' : `<button class="sa-btn secondary" onclick="confirmRevealIdentity(${Number(report.reportId)})">Reveal Identity</button>`}
        ${suspended ? `<button class="sa-btn warning" onclick="confirmUnsuspendReportedStudent(${Number(report.reportId)})">Unsuspend</button>` : `<button class="sa-btn danger" onclick="confirmSuspendReportedStudent(${Number(report.reportId)})">Suspend</button>`}
        <button class="sa-btn success" onclick="confirmDismissReport(${Number(report.reportId)})">Dismiss</button>
      </div>
    </div>`;
  }).join('');
}
function confirmRevealIdentity(reportId){
  openModal({title:'Reveal Student Identity', sub:'This action requires a reason and the super admin password.', confirmText:'Reveal Identity', confirmClass:'primary', bodyHtml:`
    <div class="sa-field"><label>Reason</label><input id="modalReason" class="sa-input" type="text" placeholder="Why are you revealing this identity?"></div>
    <div class="sa-field"><label>Super Admin Password</label><input id="modalPassword" class="sa-input" type="password" placeholder="Enter password"></div>
  `, onConfirm: async()=>{
    const reason = document.getElementById('modalReason').value.trim();
    const password = document.getElementById('modalPassword').value;
    if (!reason) { showToast('Please enter a reason first.', 'error'); return; }
    if (password !== 'SuperAdmin123') { showToast('Incorrect super admin password.', 'error'); return; }
    const data = await doPost('revealReportIdentity',{reportId,reason});
    showToast(data.message || 'Done', data.success ? 'success' : 'error');
    if(data.success){ closeModal(); loadReports(); }
  }});
}
function confirmSuspendReportedStudent(reportId){
  openModal({title:'Suspend Reported Student', sub:'This will suspend the student tied to the report for 3 days.', confirmText:'Suspend Student', confirmClass:'warning', bodyHtml:`<div class="sa-meta-box">The reported student's account will be suspended for 3 days.</div>`, onConfirm: async()=>{
    const data = await doPost('suspendReportedStudent',{reportId});
    showToast(data.message || 'Done', data.success ? 'success' : 'error');
    if(data.success){ closeModal(); loadReports(); loadUsers(); loadAnalytics(); }
  }});
}
function confirmUnsuspendReportedStudent(reportId){
  openModal({title:'Unsuspend Reported Student', sub:'This will dismiss the report and restore access.', confirmText:'Unsuspend Student', confirmClass:'success', bodyHtml:`<div class="sa-meta-box">The student will be allowed to use the system again.</div>`, onConfirm: async()=>{
    const data = await doPost('dismissReport',{reportId});
    showToast(data.message || 'Done', data.success ? 'success' : 'error');
    if(data.success){ closeModal(); loadReports(); loadUsers(); loadAnalytics(); }
  }});
}
function confirmDismissReport(reportId){
  openModal({title:'Dismiss Report', sub:'This will close the report without suspending the student.', confirmText:'Dismiss Report', confirmClass:'secondary', bodyHtml:`<div class="sa-meta-box">The message report will be marked as dismissed.</div>`, onConfirm: async()=>{
    const data = await doPost('dismissReport',{reportId});
    showToast(data.message || 'Done', data.success ? 'success' : 'error');
    if(data.success){ closeModal(); loadReports(); loadUsers(); loadAnalytics(); }
  }});
}

loadLogs();
loadUsers();
loadAnalytics();
loadReports();
setInterval(loadAnalytics, 10000);
</script>
</body>
</html>
