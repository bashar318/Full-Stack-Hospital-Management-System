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
import { debounce, isNonEmpty, isValidEmail, isValidPhone } from './validation.js';

const banner = document.getElementById('page-banner');
const searchInput = document.getElementById('doctor-search');
const loadingEl = document.getElementById('doctors-loading');
const tbody = document.getElementById('doctors-tbody');
const emptyEl = document.getElementById('doctors-empty');

const formSection = document.getElementById('doctor-form-section');
const formHeading = document.getElementById('doctor-form-heading');
const form = document.getElementById('doctor-form');
const idField = document.getElementById('doctor-id');
const deptSelect = document.getElementById('doc-department');
const cancelBtn = document.getElementById('doctor-cancel');

let currentUser = null;

function resetForm() {
  form.reset();
  idField.value = '';
  clearFieldErrors(form);
  formHeading.textContent = 'Add Doctor';
  cancelBtn.classList.add('hidden');
}

async function loadDepartmentOptions() {
  try {
    const depts = await apiGet('/departments/list.php');
    deptSelect.innerHTML = '<option value="">Select Department</option>';
    (depts || []).forEach((d) => {
      const opt = document.createElement('option');
      opt.value = d.departmentId;
      opt.textContent = d.departmentName;
      deptSelect.appendChild(opt);
    });
  } catch {
    // Non-blocking if dropdown fails to load initially
  }
}

function renderRows(doctors) {
  tbody.innerHTML = '';
  const isAdmin = currentUser?.role === 'Administrator';

  if (!Array.isArray(doctors) || doctors.length === 0) {
    emptyEl.classList.remove('hidden');
    return;
  }
  emptyEl.classList.add('hidden');

  doctors.forEach((doc) => {
    const tr = document.createElement('tr');

    const idTd = document.createElement('td');
    idTd.textContent = doc.doctorId ?? '';

    const nameTd = document.createElement('td');
    nameTd.textContent = `${doc.firstName || ''} ${doc.lastName || ''}`.trim();

    const specTd = document.createElement('td');
    specTd.textContent = doc.specialization ?? '';

    const deptTd = document.createElement('td');
    deptTd.textContent = doc.departmentName ?? doc.departmentId ?? '';

    const phoneTd = document.createElement('td');
    phoneTd.textContent = doc.phone ?? '';

    const emailTd = document.createElement('td');
    emailTd.textContent = doc.email ?? '';

    tr.append(idTd, nameTd, specTd, deptTd, phoneTd, emailTd);

    if (isAdmin) {
      const actionsTd = document.createElement('td');

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn-secondary';
      editBtn.textContent = 'Edit';
      editBtn.addEventListener('click', () => {
        idField.value = doc.doctorId;
        form.firstName.value = doc.firstName || '';
        form.lastName.value = doc.lastName || '';
        form.specialization.value = doc.specialization || '';
        form.departmentId.value = doc.departmentId || '';
        form.phone.value = doc.phone || '';
        form.email.value = doc.email || '';
        formHeading.textContent = `Edit Doctor #${doc.doctorId}`;
        cancelBtn.classList.remove('hidden');
        form.firstName.focus();
      });

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-danger';
      delBtn.style.marginLeft = '0.4rem';
      delBtn.textContent = 'Delete';
      delBtn.addEventListener('click', async () => {
        if (!confirmAction(`Delete Dr. ${doc.firstName} ${doc.lastName}?`)) return;
        setBanner(banner, '');
        try {
          await apiPost('/doctors/delete.php', { id: doc.doctorId });
          showToast('Doctor deleted.');
          await loadDoctors(searchInput.value.trim());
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

async function loadDoctors(q = '') {
  setLoading(loadingEl, true, 'Loading doctors...');
  try {
    const rows = await apiGet('/doctors/list.php', { q });
    renderRows(rows);
  } catch (err) {
    setBanner(banner, err.message || 'Failed to load doctors.', 'error');
  } finally {
    setLoading(loadingEl, false);
  }
}

form?.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(form);
  setBanner(banner, '');

  const id = idField.value.trim();
  const firstName = form.firstName.value.trim();
  const lastName = form.lastName.value.trim();
  const specialization = form.specialization.value.trim();
  const departmentId = Number(form.departmentId.value);
  const phone = form.phone.value.trim();
  const email = form.email.value.trim();
  const errors = {};

  if (!isNonEmpty(firstName)) errors.firstName = 'First name is required.';
  if (!isNonEmpty(lastName)) errors.lastName = 'Last name is required.';
  if (!isNonEmpty(specialization)) errors.specialization = 'Specialization is required.';
  if (!departmentId || departmentId < 1) errors.departmentId = 'Department is required.';
  if (!isValidPhone(phone)) errors.phone = 'Invalid phone format.';
  if (email && !isValidEmail(email)) errors.email = 'Invalid email address.';

  if (Object.keys(errors).length > 0) {
    applyFieldErrors(form, errors);
    return;
  }

  const payload = { firstName, lastName, specialization, departmentId, phone, email };
  try {
    if (id) {
      await apiPost('/doctors/update.php', { id: Number(id), ...payload });
      showToast('Doctor updated.');
    } else {
      await apiPost('/doctors/create.php', payload);
      showToast('Doctor created.');
    }
    resetForm();
    await loadDoctors(searchInput.value.trim());
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

cancelBtn?.addEventListener('click', resetForm);

searchInput?.addEventListener(
  'input',
  debounce(() => loadDoctors(searchInput.value.trim()), 250)
);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (currentUser.role === 'Administrator') {
    formSection?.classList.remove('hidden');
    await loadDepartmentOptions();
  }
  await loadDoctors();
}