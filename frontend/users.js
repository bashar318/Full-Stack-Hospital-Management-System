import { apiGet, apiPost } from './api.js';
import { initProtectedPage } from './auth-nav.js';
import {
  applyFieldErrors,
  clearFieldErrors,
  setBanner,
  setLoading,
  showToast
} from './ui.js';
import { debounce, isNonEmpty, validatePasswordPolicy } from './validation.js';

const banner = document.getElementById('page-banner');
const searchInput = document.getElementById('user-search');
const loadingEl = document.getElementById('users-loading');
const tbody = document.getElementById('users-tbody');
const emptyEl = document.getElementById('users-empty');
const createForm = document.getElementById('create-user-form');

let currentUser = null;
let loadedUsers = [];

function findExistingUserConflict({ username, fullName, role, doctorId }) {
  const normUsername = String(username || '').trim().toLowerCase();
  const normFullName = String(fullName || '').trim().toLowerCase();
  const numDoctorId = doctorId ? Number(doctorId) : null;

  const duplicateUsername = loadedUsers.find(
    (u) => String(u.username || '').trim().toLowerCase() === normUsername
  );
  if (duplicateUsername) {
    return {
      field: 'username',
      message: `Username "${username}" is already taken by another user.`
    };
  }

  if (role === 'Doctor' && numDoctorId) {
    const duplicateDoctor = loadedUsers.find(
      (u) => Number(u.doctorId) === numDoctorId
    );
    if (duplicateDoctor) {
      return {
        field: 'doctorId',
        message: `Doctor ID ${numDoctorId} is already linked to user "${duplicateDoctor.username}".`
      };
    }
  }

  if (normFullName) {
    const sameName = loadedUsers.find(
      (u) => String(u.fullName || '').trim().toLowerCase() === normFullName
    );
    if (sameName) {
      return {
        field: 'fullName',
        message: `A user with the full name "${fullName}" already exists (${sameName.username}).`
      };
    }
  }

  return null;
}

function renderRows(users) {
  tbody.innerHTML = '';

  if (!Array.isArray(users) || users.length === 0) {
    emptyEl.classList.remove('hidden');
    return;
  }
  emptyEl.classList.add('hidden');

  users.forEach((u) => {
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
    ['Administrator', 'Receptionist', 'Doctor'].forEach((r) => {
      const opt = document.createElement('option');
      opt.value = r;
      opt.textContent = r;
      if (r === u.role) opt.selected = true;
      roleSelect.appendChild(opt);
    });
    roleSelect.addEventListener('change', async () => {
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
    badge.textContent = u.isActive ? 'Active' : 'Inactive';
    statusTd.appendChild(badge);

    const actionsTd = document.createElement('td');

    const toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.className = 'btn btn-secondary';
    toggleBtn.textContent = u.isActive ? 'Deactivate' : 'Activate';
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
    resetBtn.className = 'btn btn-danger';
    resetBtn.style.marginLeft = '0.35rem';
    resetBtn.textContent = 'Reset Password';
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
    tbody.appendChild(tr);
  });
}

async function loadUsers(q = '') {
  setLoading(loadingEl, true, 'Loading users...');
  try {
    const rows = await apiGet('/users/list.php', { q });
    loadedUsers = Array.isArray(rows) ? rows : [];
    renderRows(loadedUsers);
  } catch (err) {
    setBanner(banner, err.message || 'Failed to load users.', 'error');
  } finally {
    setLoading(loadingEl, false);
  }
}

// Live warning while typing username
createForm?.username?.addEventListener('input', () => {
  const errEl = createForm.querySelector('[data-error-for="username"]');
  if (!errEl) return;
  const val = createForm.username.value.trim().toLowerCase();
  if (!val) {
    errEl.textContent = '';
    return;
  }
  const exists = loadedUsers.some(
    (u) => String(u.username || '').trim().toLowerCase() === val
  );
  errEl.textContent = exists ? 'Warning: this username already exists.' : '';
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

  const localConflict = findExistingUserConflict(payload);
  if (localConflict) {
    applyFieldErrors(createForm, { [localConflict.field]: localConflict.message });
    setBanner(banner, localConflict.message, 'error');
    return;
  }

  try {
    await apiPost('/users/create.php', payload);
    showToast('User account created.');
    createForm.reset();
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
  debounce(() => loadUsers(searchInput.value.trim()), 250)
);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (currentUser.role !== 'Administrator') {
    setBanner(banner, 'Administrator access required to manage users.', 'error');
  } else {
    await loadUsers();
  }
}