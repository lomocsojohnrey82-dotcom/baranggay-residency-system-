// Barangay Residency System - front-end logic
// Works for both index.html (resident) and admin.html (staff).

const API = 'php/api.php';

/* ---------- Helpers ---------- */

async function api(action, { method = 'GET', body, query = '' } = {}) {
  const res = await fetch(`${API}?action=${action}${query}`, {
    method,
    credentials: 'same-origin',
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.error || 'Something went wrong.');
  return data;
}

// Escapes text before inserting it into HTML to prevent XSS.
function esc(value) {
  const div = document.createElement('div');
  div.textContent = value ?? '';
  return div.innerHTML;
}

function setMessage(el, text, type = 'error') {
  el.textContent = text;
  el.className = `message ${type}`;
}

function formatDate(str) {
  return str ? new Date(str.replace(' ', 'T')).toLocaleString() : '';
}

function formToObject(form) {
  return Object.fromEntries(new FormData(form).entries());
}

/* ---------- Resident page (index.html) ---------- */

async function initResidentPage() {
  const authView = document.getElementById('auth-view');
  const dashView = document.getElementById('dash-view');
  const authMsg  = document.getElementById('auth-message');

  const loginForm    = document.getElementById('login-form');
  const registerForm = document.getElementById('register-form');
  const requestForm  = document.getElementById('request-form');
  const typeSelect   = document.getElementById('certificate_type_id');

  // Tab switching
  document.querySelectorAll('.tab').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
      btn.classList.add('active');
      loginForm.classList.toggle('hidden', btn.dataset.tab !== 'login');
      registerForm.classList.toggle('hidden', btn.dataset.tab !== 'register');
      setMessage(authMsg, '');
    });
  });

  async function showDashboard(user) {
    authView.classList.add('hidden');
    dashView.classList.remove('hidden');
    document.getElementById('welcome').textContent = `Welcome, ${user.name}`;
    await loadTypes();
    await loadRequests();
  }

  async function loadTypes() {
    const { types } = await api('request_types');
    typeSelect.innerHTML = '<option value="">-- Select certificate --</option>' +
      types.map(t => `<option value="${t.id}">${esc(t.name)} (₱${Number(t.fee).toFixed(2)})</option>`).join('');
  }

  async function loadRequests() {
    const { requests } = await api('my_requests');
    const tbody = document.getElementById('my-requests-body');
    if (!requests.length) {
      tbody.innerHTML = '<tr><td colspan="5" class="empty">No requests yet.</td></tr>';
      return;
    }
    tbody.innerHTML = requests.map(r => `
      <tr>
        <td>${esc(r.reference_no)}</td>
        <td>${esc(r.certificate)}</td>
        <td>${esc(r.purpose)}</td>
        <td><span class="badge ${esc(r.status)}">${esc(r.status)}</span>
            ${r.admin_remarks ? `<br><small>${esc(r.admin_remarks)}</small>` : ''}</td>
        <td>${formatDate(r.requested_at)}</td>
      </tr>`).join('');
  }

  // Check existing session
  try {
    const { user } = await api('me');
    if (user) return showDashboard(user);
  } catch (_) { /* not logged in */ }

  loginForm.addEventListener('submit', async e => {
    e.preventDefault();
    try {
      const { user } = await api('login', { method: 'POST', body: formToObject(loginForm) });
      if (user.role === 'admin') { location.href = 'admin.html'; return; }
      showDashboard(user);
    } catch (err) {
      setMessage(authMsg, err.message);
    }
  });

  registerForm.addEventListener('submit', async e => {
    e.preventDefault();
    try {
      const data = await api('register', { method: 'POST', body: formToObject(registerForm) });
      setMessage(authMsg, data.message, 'success');
      registerForm.reset();
      document.querySelector('.tab[data-tab="login"]').click();
    } catch (err) {
      setMessage(authMsg, err.message);
    }
  });

  requestForm.addEventListener('submit', async e => {
    e.preventDefault();
    const msg = document.getElementById('request-message');
    const btn = requestForm.querySelector('button');
    btn.disabled = true;
    try {
      const data = await api('create_request', { method: 'POST', body: formToObject(requestForm) });
      setMessage(msg, `${data.message} Reference: ${data.reference_no}`, 'success');
      requestForm.reset();
      loadRequests();
    } catch (err) {
      setMessage(msg, err.message);
    } finally {
      btn.disabled = false;
    }
  });

  document.getElementById('logout-btn').addEventListener('click', async () => {
    await api('logout');
    location.reload();
  });
}

/* ---------- Admin page (admin.html) ---------- */

async function initAdminPage() {
  const loginBox = document.getElementById('admin-login');
  const panel    = document.getElementById('admin-panel');
  const filter   = document.getElementById('status-filter');
  const tbody    = document.getElementById('admin-requests-body');
  const msg      = document.getElementById('admin-message');

  async function loadStats() {
    const { stats } = await api('stats');
    document.getElementById('stats').innerHTML = [
      ['Total', stats.total], ['Pending', stats.pending],
      ['Approved', stats.approved], ['Ready', stats.ready], ['Rejected', stats.rejected],
    ].map(([label, num]) => `
      <div class="stat"><div class="num">${num}</div><div class="label">${label}</div></div>`).join('');
  }

  async function loadRequests() {
    const { requests } = await api('admin_requests', { query: `&status=${encodeURIComponent(filter.value)}` });
    if (!requests.length) {
      tbody.innerHTML = '<tr><td colspan="6" class="empty">No requests found.</td></tr>';
      return;
    }
    tbody.innerHTML = requests.map(r => `
      <tr data-id="${r.id}">
        <td>${esc(r.reference_no)}<br><small>${formatDate(r.requested_at)}</small></td>
        <td>${esc(r.full_name)}<br><small>${esc(r.email)}</small></td>
        <td>${esc(r.certificate)}<br><small>${esc(r.purpose)}</small></td>
        <td><span class="badge ${esc(r.status)}">${esc(r.status)}</span></td>
        <td>
          <div class="inline-edit">
            <select class="status-select">
              ${['pending', 'approved', 'rejected', 'ready'].map(s =>
                `<option value="${s}" ${s === r.status ? 'selected' : ''}>${s}</option>`).join('')}
            </select>
            <input class="remarks-input" placeholder="Remarks" value="${esc(r.admin_remarks || '')}">
            <button class="btn small save-btn">Save</button>
          </div>
        </td>
      </tr>`).join('');
  }

  async function loadAll() {
    await Promise.all([loadStats(), loadRequests()]);
  }

  // Login check
  try {
    const { user } = await api('me');
    if (user && user.role === 'admin') {
      loginBox.classList.add('hidden');
      panel.classList.remove('hidden');
      document.getElementById('admin-name').textContent = user.name;
      return loadAll();
    }
  } catch (_) { /* not logged in */ }

  loginBox.classList.remove('hidden');

  document.getElementById('admin-login-form').addEventListener('submit', async e => {
    e.preventDefault();
    const loginMsg = document.getElementById('admin-login-message');
    try {
      const { user } = await api('login', { method: 'POST', body: formToObject(e.target) });
      if (user.role !== 'admin') throw new Error('This account does not have admin access.');
      location.reload();
    } catch (err) {
      setMessage(loginMsg, err.message);
    }
  });

  filter.addEventListener('change', loadRequests);

  tbody.addEventListener('click', async e => {
    if (!e.target.classList.contains('save-btn')) return;
    const row = e.target.closest('tr');
    try {
      await api('update_request', {
        method: 'POST',
        body: {
          id: row.dataset.id,
          status: row.querySelector('.status-select').value,
          remarks: row.querySelector('.remarks-input').value,
        },
      });
      setMessage(msg, 'Request updated.', 'success');
      loadAll();
    } catch (err) {
      setMessage(msg, err.message);
    }
  });

  document.getElementById('logout-btn').addEventListener('click', async () => {
    await api('logout');
    location.href = 'index.html';
  });
}

/* ---------- Boot ---------- */

document.addEventListener('DOMContentLoaded', () => {
  const page = document.body.dataset.page;
  if (page === 'resident') initResidentPage();
  if (page === 'admin') initAdminPage();
});
