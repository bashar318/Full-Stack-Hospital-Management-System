import { apiGet, apiPost } from './api.js';
import { initProtectedPage } from './auth-nav.js';
import {
  applyFieldErrors,
  clearFieldErrors,
  confirmAction,
  setBanner,
  setLoading,
  showToast
} from './ui.js';
import { debounce, isNonEmpty, isValidPhone } from './validation.js';

const banner = document.getElementById('page-banner');
const searchInput = document.getElementById('dept-search');
const loadingEl = document.getElementById('dept-loading');
const tbody = document.getElementById('dept-tbody');
const emptyEl = document.getElementById('dept-empty');

const formSection = document.getElementById('dept-form-section');
const formHeading = document.getElementById('dept-form-heading');
const form = document.getElementById('dept-form');
const idField = document.getElementById('dept-id');
const cancelBtn = document.getElementById('dept-cancel');

let currentUser = null;

function resetForm() {
  form.reset();
  idField.value = '';
  clearFieldErrors(form);
  formHeading.textContent = 'Add Department';
  cancelBtn.classList.add('hidden');
}

function renderRows(items) {
  tbody.innerHTML = '';
  const isAdmin = currentUser?.role === 'Administrator';

  if (!Array.isArray(items) || items.length === 0) {
    emptyEl.classList.remove('hidden');
    return;
  }
  emptyEl.classList.add('hidden');

  items.forEach((dept) => {
    const tr = document.createElement('tr');

    const idTd = document.createElement('td');
    idTd.textContent = dept.departmentId ?? '';

    const nameTd = document.createElement('td');
    nameTd.textContent = dept.departmentName ?? '';

    const locTd = document.createElement('td');
    locTd.textContent = dept.location ?? '';

    const phoneTd = document.createElement('td');
    phoneTd.textContent = dept.phone ?? '';

    tr.append(idTd, nameTd, locTd, phoneTd);

    if (isAdmin) {
      const actionsTd = document.createElement('td');

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn-secondary';
      editBtn.textContent = 'Edit';
      editBtn.addEventListener('click', () => {
        idField.value = dept.departmentId;
        form.departmentName.value = dept.departmentName || '';
        form.location.value = dept.location || '';
        form.phone.value = dept.phone || '';
        formHeading.textContent = `Edit Department #${dept.departmentId}`;
        cancelBtn.classList.remove('hidden');
        form.departmentName.focus();
      });

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-danger';
      delBtn.style.marginLeft = '0.4rem';
      delBtn.textContent = 'Delete';
      delBtn.addEventListener('click', async () => {
        if (!confirmAction(`Delete department "${dept.departmentName}"?`)) return;
        setBanner(banner, '');
        try {
          await apiPost('/departments/delete.php', { id: dept.departmentId });
          showToast('Department deleted.');
          await loadDepartments(searchInput.value.trim());
        } catch (err) {
          setBanner(banner, err.message, 'error');
        }
      });

      actionsTd.append(editBtn, delBtn);
      tr.appendChild(actionsTd);
    }

    tbody.appendChild(tr);
  });
}

async function loadDepartments(q = '') {
  setLoading(loadingEl, true, 'Loading departments...');
  try {
    const rows = await apiGet('/departments/list.php', { q });
    renderRows(rows);
  } catch (err) {
    setBanner(banner, err.message || 'Failed to load departments.', 'error');
  } finally {
    setLoading(loadingEl, false);
  }
}

form?.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(form);
  setBanner(banner, '');

  const id = idField.value.trim();
  const departmentName = form.departmentName.value.trim();
  const location = form.location.value.trim();
  const phone = form.phone.value.trim();
  const errors = {};

  if (!isNonEmpty(departmentName)) errors.departmentName = 'Department name is required.';
  if (!isValidPhone(phone)) errors.phone = 'Invalid phone format.';

  if (Object.keys(errors).length > 0) {
    applyFieldErrors(form, errors);
    return;
  }

  const payload = { departmentName, location, phone };
  try {
    if (id) {
      await apiPost('/departments/update.php', { id: Number(id), ...payload });
      showToast('Department updated.');
    } else {
      await apiPost('/departments/create.php', payload);
      showToast('Department created.');
    }
    resetForm();
    await loadDepartments(searchInput.value.trim());
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

cancelBtn?.addEventListener('click', resetForm);

searchInput?.addEventListener(
  'input',
  debounce(() => loadDepartments(searchInput.value.trim()), 250)
);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (currentUser.role === 'Administrator') {
    formSection?.classList.remove('hidden');
  }
  await loadDepartments();
}