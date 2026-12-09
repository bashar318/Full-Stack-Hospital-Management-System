import { apiGetPage, apiPost } from '../shared/api.js';
import { initProtectedPage } from '../shared/auth-nav.js';
import {
  bindCrudFormReset,
  createTableControls,
  loadCrudRows,
  renderCrudRows,
  resetCrudForm
} from '../shared/crud-helpers.js';
import {
  applyFieldErrors,
  clearFieldErrors,
  closeDialog,
  setBanner,
  showToast
} from '../shared/ui.js';
import { debounce, isNonEmpty, validatePasswordPolicy } from '../shared/validation.js';

const banner = document.getElementById('page-banner');
const searchInput = document.getElementById('user-search');
const loadingEl = document.getElementById('users-loading');
const tbody = document.getElementById('users-tbody');
const emptyEl = document.getElementById('users-empty');
const createForm = document.getElementById('create-user-form');
const formSection = document.getElementById('users-form-section');
const countEl = document.getElementById('users-count');

let currentUser = null;
let tableControls;

function resetForm() {
  resetCrudForm({
    form: createForm,
    formSection
  });
}

bindCrudFormReset(formSection, resetForm);

function renderRows(users) {
  renderCrudRows(users, {
    tbody,
    countEl,
    emptyEl,
    renderRow(u) {
      const tr = document.createElement('tr');

      const idTd = document.createElement('td');
      idTd.textContent = u.userId ?? '';

      const userTd = document.createElement('td');
      userTd.textContent = u.username ?? '';

      const nameTd = document.createElement('td');
      nameTd.textContent = u.fullName ?? '';

      const roleTd = document.createElement('td');
      const roleSelect = document.createElement('select');
      roleSelect.setAttribute('aria-label', `Role for ${u.username}`);
      roleSelect.className = `role-${String(u.role || '').toLowerCase()}`;
      ['Administrator', 'Receptionist', 'Doctor'].forEach((r) => {
        const opt = document.createElement('option');
        opt.value = r;
        opt.textContent = r;
        if (r === u.role) opt.selected = true;
        roleSelect.appendChild(opt);
      });
      roleSelect.addEventListener('change', async () => {
        roleSelect.className = `role-${String(roleSelect.value || '').toLowerCase()}`;
        setBanner(banner, '');
        const doctorId =
          roleSelect.value === 'Doctor'
            ? Number(window.prompt('Enter Doctor ID for this Doctor account:', u.doctorId || ''))
            : null;
        if (roleSelect.value === 'Doctor' && (!doctorId || doctorId < 1)) {
          setBanner(banner, 'A valid Doctor ID is required for Doctor role.', 'error');
          await loadUsers(searchInput.value.trim());
          return;
        }
        try {
          await apiPost('/users/set_role.php', {
            id: u.userId,
            role: roleSelect.value,
            doctorId
          });
          showToast('Role updated.');
          await loadUsers(searchInput.value.trim());
        } catch (err) {
          setBanner(banner, err.message, 'error');
          await loadUsers(searchInput.value.trim());
        }
      });
      roleTd.appendChild(roleSelect);

      const docTd = document.createElement('td');
      docTd.textContent = u.doctorId ?? '—';

      const statusTd = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = 'badge';
      badge.className = `badge ${u.isActive ? 'status-active' : 'status-cancelled'}`;
      badge.textContent = u.isActive ? 'Active' : 'Inactive';
      statusTd.appendChild(badge);

      const actionsTd = document.createElement('td');

      const toggleBtn = document.createElement('button');
      toggleBtn.type = 'button';
      toggleBtn.className = 'btn btn-secondary';
      toggleBtn.textContent = u.isActive ? 'Deactivate' : 'Activate';
      toggleBtn.setAttribute('aria-label', `${u.isActive ? 'Deactivate' : 'Activate'} ${u.username}`);
      toggleBtn.addEventListener('click', async () => {
        setBanner(banner, '');
        try {
          await apiPost('/users/set_active.php', {
            id: u.userId,
            isActive: !u.isActive
          });
          showToast('User status updated.');
          await loadUsers(searchInput.value.trim());
        } catch (err) {
          setBanner(banner, err.message, 'error');
        }
      });

      const resetBtn = document.createElement('button');
      resetBtn.type = 'button';
      resetBtn.className = 'btn btn-ghost';
      resetBtn.style.marginInlineStart = '0.35rem';
      resetBtn.textContent = 'Reset Password';
      resetBtn.setAttribute('aria-label', `Reset password for ${u.username}`);
      resetBtn.addEventListener('click', async () => {
        const newPassword = window.prompt(
          `Enter new password for ${u.username} (8-72 bytes, letter + digit):`
        );
        if (newPassword === null) return;
        const pwErr = validatePasswordPolicy(newPassword);
        if (pwErr) {
          setBanner(banner, pwErr, 'error');
          return;
        }
        setBanner(banner, '');
        try {
          await apiPost('/users/reset_password.php', { id: u.userId, newPassword });
          showToast('Password reset.');
        } catch (err) {
          setBanner(banner, err.message, 'error');
        }
      });

      actionsTd.append(toggleBtn, resetBtn);
      tr.append(idTd, userTd, nameTd, roleTd, docTd, statusTd, actionsTd);
      Array.from(tr.children).forEach((cell, index) => {
        cell.dataset.label = ['ID', 'Username', 'Full name', 'Role', 'Doctor ID', 'Status', 'Actions'][index];
      });
      tbody.appendChild(tr);
    }
  });
}

async function loadUsers(q = '') {
  await loadCrudRows({
    loadingEl,
    banner,
    loadingMessage: 'Loading users...',
    errorMessage: 'Failed to load users.',
    fetchRows: async () => {
      const result = await apiGetPage('/users/list.php', { q, ...tableControls.params() });
      tableControls.update(result.meta);
      return result.data;
    },
    renderRows
  });
}

tableControls = createTableControls({
  table: tbody.closest('table'),
  sortOptions: {
    0: { key: 'id' },
    1: { key: 'username' },
    2: { key: 'fullName' },
    3: { key: 'role' },
    4: { key: 'doctorId' },
    5: { key: 'status' }
  },
  initialSort: 'id',
  onChange: () => loadUsers(searchInput.value.trim())
});

createForm?.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(createForm);
  setBanner(banner, '');

  const username = createForm.username.value.trim();
  const fullName = createForm.fullName.value.trim();
  const role = createForm.role.value;
  const doctorIdRaw = createForm.doctorId.value.trim();
  const password = createForm.password.value;
  const errors = {};

  if (!isNonEmpty(username)) errors.username = 'Username is required.';
  if (!isNonEmpty(fullName)) errors.fullName = 'Full name is required.';
  if (!['Administrator', 'Receptionist', 'Doctor'].includes(role)) {
    errors.role = 'Invalid role.';
  }
  if (role === 'Doctor' && (!Number(doctorIdRaw) || Number(doctorIdRaw) < 1)) {
    errors.doctorId = 'Doctor ID is required for Doctor role.';
  }
  const pwErr = validatePasswordPolicy(password);
  if (pwErr) errors.password = pwErr;

  if (Object.keys(errors).length > 0) {
    applyFieldErrors(createForm, errors);
    return;
  }

  const payload = {
    username,
    fullName,
    role,
    doctorId: role === 'Doctor' ? Number(doctorIdRaw) : null,
    password
  };

  try {
    await apiPost('/users/create.php', payload);
    showToast('User account created.');
    closeDialog(formSection);
    await loadUsers(searchInput.value.trim());
  } catch (err) {
    const msg = err.message || 'Could not create user.';
    setBanner(banner, msg, 'error');
    if (err.errors && Object.keys(err.errors).length > 0) {
      applyFieldErrors(createForm, err.errors);
    } else if (/username/i.test(msg)) {
      applyFieldErrors(createForm, { username: msg });
    } else if (/doctor/i.test(msg)) {
      applyFieldErrors(createForm, { doctorId: msg });
    }
  }
});

searchInput?.addEventListener(
  'input',
  debounce(() => {
    tableControls.resetPage();
    loadUsers(searchInput.value.trim());
  }, 250)
);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (currentUser.role !== 'Administrator') {
    setBanner(banner, 'Administrator access required to manage users.', 'error');
  } else {
    await loadUsers();
  }
}