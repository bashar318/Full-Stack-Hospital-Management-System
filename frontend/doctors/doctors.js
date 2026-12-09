import { apiGet, apiGetPage, apiPost } from '../shared/api.js';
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
  confirmAction,
  openDialog,
  setBanner,
  setTableActionIcon,
  showToast
} from '../shared/ui.js';
import { debounce, isNonEmpty, isValidEmail, isValidPhone } from '../shared/validation.js';

const banner = document.getElementById('page-banner');
const searchInput = document.getElementById('doctor-search');
const loadingEl = document.getElementById('doctors-loading');
const tbody = document.getElementById('doctors-tbody');
const emptyEl = document.getElementById('doctors-empty');
const countEl = document.getElementById('doctors-count');

const formSection = document.getElementById('doctor-form-section');
const formHeading = document.getElementById('doctor-form-heading');
const form = document.getElementById('doctor-form');
const idField = document.getElementById('doctor-id');
const deptSelect = document.getElementById('doc-department');
const cancelBtn = document.getElementById('doctor-cancel');

let currentUser = null;
let tableControls;

function resetForm() {
  resetCrudForm({
    form,
    formSection,
    idField,
    formHeading,
    heading: 'Add Doctor',
    cancelBtn
  });
}

bindCrudFormReset(formSection, resetForm, cancelBtn);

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
  const isAdmin = currentUser?.role === 'Administrator';

  renderCrudRows(doctors, {
    tbody,
    countEl,
    emptyEl,
    renderRow(doc) {
      const tr = document.createElement('tr');

      const idTd = document.createElement('td');
      idTd.textContent = doc.doctorId ?? '';

      const nameTd = document.createElement('td');
      const nameWrap = document.createElement('span');
      nameWrap.className = 'table-person';
      const avatar = document.createElement('span');
      avatar.className = 'avatar';
      avatar.setAttribute('aria-hidden', 'true');
      avatar.textContent = `${doc.firstName?.[0] || ''}${doc.lastName?.[0] || ''}`.toUpperCase();
      const name = document.createElement('span');
      name.textContent = `${doc.firstName || ''} ${doc.lastName || ''}`.trim();
      nameWrap.append(avatar, name);
      nameTd.appendChild(nameWrap);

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
        editBtn.className = 'btn btn-secondary table-action-btn';
        setTableActionIcon(editBtn, 'edit');
        editBtn.title = `Edit Dr. ${doc.firstName} ${doc.lastName}`;
        editBtn.setAttribute('aria-label', `Edit doctor ${doc.firstName} ${doc.lastName}`);
        editBtn.addEventListener('click', () => {
          openDialog(formSection, editBtn);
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
        delBtn.className = 'btn btn-ghost table-action-btn';
        delBtn.style.marginInlineStart = '0.4rem';
        setTableActionIcon(delBtn, 'delete');
        delBtn.title = `Delete Dr. ${doc.firstName} ${doc.lastName}`;
        delBtn.setAttribute('aria-label', `Delete doctor ${doc.firstName} ${doc.lastName}`);
        delBtn.addEventListener('click', async () => {
          if (!await confirmAction('Delete doctor?', `Dr. ${doc.firstName} ${doc.lastName} will be permanently removed.`)) return;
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

      Array.from(tr.children).forEach((cell, index) => {
        cell.dataset.label = ['ID', 'Doctor', 'Specialization', 'Department', 'Phone', 'Email', 'Actions'][index];
      });
      tbody.appendChild(tr);
    }
  });
}

async function loadDoctors(q = '') {
  await loadCrudRows({
    loadingEl,
    banner,
    loadingMessage: 'Loading doctors...',
    errorMessage: 'Failed to load doctors.',
    fetchRows: async () => {
      const result = await apiGetPage('/doctors/list.php', { q, ...tableControls.params() });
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
    1: { key: 'name' },
    2: { key: 'specialization' },
    3: { key: 'department' },
    4: { key: 'phone' },
    5: { key: 'email' }
  },
  initialSort: 'id',
  onChange: () => loadDoctors(searchInput.value.trim())
});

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
    closeDialog(formSection);
    await loadDoctors(searchInput.value.trim());
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

searchInput?.addEventListener(
  'input',
  debounce(() => {
    tableControls.resetPage();
    loadDoctors(searchInput.value.trim());
  }, 250)
);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (currentUser.role === 'Administrator') {
    await loadDepartmentOptions();
  }
  await loadDoctors();
}