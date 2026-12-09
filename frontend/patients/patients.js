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
  confirmAction,
  openDialog,
  setBanner,
  setTableActionIcon,
  showToast
} from '../shared/ui.js';
import {
  debounce,
  isNonEmpty,
  isValidEmail,
  isValidPastOrTodayDate,
  isValidPhone
} from '../shared/validation.js';

const banner = document.getElementById('page-banner');
const searchInput = document.getElementById('patient-search');
const loadingEl = document.getElementById('patients-loading');
const tbody = document.getElementById('patients-tbody');
const emptyEl = document.getElementById('patients-empty');
const countEl = document.getElementById('patients-count');

const formSection = document.getElementById('patient-form-section');
const formHeading = document.getElementById('patient-form-heading');
const form = document.getElementById('patient-form');
const idField = document.getElementById('patient-id');
const cancelBtn = document.getElementById('patient-cancel');

let currentUser = null;
let tableControls;

function resetForm() {
  resetCrudForm({
    form,
    formSection,
    idField,
    formHeading,
    heading: 'Add Patient',
    cancelBtn
  });
}

bindCrudFormReset(formSection, resetForm, cancelBtn);

function renderRows(patients) {
  const role = currentUser?.role;
  const canEdit = role === 'Administrator' || role === 'Receptionist';
  const canDelete = role === 'Administrator';

  renderCrudRows(patients, {
    tbody,
    countEl,
    emptyEl,
    renderRow(p) {
      const tr = document.createElement('tr');

      const idTd = document.createElement('td');
      idTd.textContent = p.patientId ?? '';

      const nameTd = document.createElement('td');
      const nameWrap = document.createElement('span');
      nameWrap.className = 'table-person';
      const avatar = document.createElement('span');
      avatar.className = 'avatar';
      avatar.setAttribute('aria-hidden', 'true');
      avatar.textContent = `${p.firstName?.[0] || ''}${p.lastName?.[0] || ''}`.toUpperCase();
      const name = document.createElement('span');
      name.textContent = `${p.firstName || ''} ${p.lastName || ''}`.trim();
      nameWrap.append(avatar, name);
      nameTd.appendChild(nameWrap);

      const dobTd = document.createElement('td');
      dobTd.textContent = p.dateOfBirth ?? '';

      const genderTd = document.createElement('td');
      genderTd.textContent = p.gender ?? '';

      const bloodTd = document.createElement('td');
      if (p.bloodType) {
        const bloodChip = document.createElement('span');
        bloodChip.className = 'blood-chip';
        bloodChip.textContent = p.bloodType;
        bloodTd.appendChild(bloodChip);
      } else {
        bloodTd.textContent = '—';
      }

      const phoneTd = document.createElement('td');
      phoneTd.textContent = p.phone ?? '';

      const emailTd = document.createElement('td');
      emailTd.textContent = p.email ?? '';

      tr.append(idTd, nameTd, dobTd, genderTd, bloodTd, phoneTd, emailTd);

      if (canEdit) {
        const actionsTd = document.createElement('td');

        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'btn btn-secondary table-action-btn';
        setTableActionIcon(editBtn, 'edit');
        editBtn.title = `Edit ${p.firstName} ${p.lastName}`;
        editBtn.setAttribute('aria-label', `Edit patient ${p.firstName} ${p.lastName}`);
        editBtn.addEventListener('click', () => {
          openDialog(formSection, editBtn);
          idField.value = p.patientId;
          form.firstName.value = p.firstName || '';
          form.lastName.value = p.lastName || '';
          form.dateOfBirth.value = p.dateOfBirth || '';
          form.gender.value = p.gender || '';
          form.bloodType.value = p.bloodType || '';
          form.phone.value = p.phone || '';
          form.email.value = p.email || '';
          form.address.value = p.address || '';
          formHeading.textContent = `Edit Patient #${p.patientId}`;
          cancelBtn.classList.remove('hidden');
          form.firstName.focus();
        });
        actionsTd.appendChild(editBtn);

        if (canDelete) {
          const delBtn = document.createElement('button');
          delBtn.type = 'button';
          delBtn.className = 'btn btn-ghost table-action-btn';
          delBtn.style.marginInlineStart = '0.4rem';
          setTableActionIcon(delBtn, 'delete');
          delBtn.title = `Delete ${p.firstName} ${p.lastName}`;
          delBtn.setAttribute('aria-label', `Delete patient ${p.firstName} ${p.lastName}`);
          delBtn.addEventListener('click', async () => {
            if (!await confirmAction('Delete patient?', `The profile for ${p.firstName} ${p.lastName} will be permanently removed.`)) return;
            setBanner(banner, '');
            try {
              await apiPost('/patients/delete.php', { id: p.patientId });
              showToast('Patient deleted.');
              await loadPatients(searchInput.value.trim());
            } catch (err) {
              setBanner(banner, err.message, 'error');
            }
          });
          actionsTd.appendChild(delBtn);
        }

        tr.appendChild(actionsTd);
      }

      Array.from(tr.children).forEach((cell, index) => {
        cell.dataset.label = ['ID', 'Name', 'Date of birth', 'Gender', 'Blood type', 'Phone', 'Email', 'Actions'][index];
      });
      tbody.appendChild(tr);
    }
  });
}

async function loadPatients(q = '') {
  await loadCrudRows({
    loadingEl,
    banner,
    loadingMessage: 'Loading patients...',
    errorMessage: 'Failed to load patients.',
    fetchRows: async () => {
      const result = await apiGetPage('/patients/list.php', { q, ...tableControls.params() });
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
    2: { key: 'dateOfBirth' },
    3: { key: 'gender' },
    4: { key: 'bloodType' },
    5: { key: 'phone' },
    6: { key: 'email' }
  },
  initialSort: 'id',
  onChange: () => loadPatients(searchInput.value.trim())
});

form?.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(form);
  setBanner(banner, '');

  const id = idField.value.trim();
  const firstName = form.firstName.value.trim();
  const lastName = form.lastName.value.trim();
  const dateOfBirth = form.dateOfBirth.value;
  const gender = form.gender.value;
  const bloodType = form.bloodType.value;
  const phone = form.phone.value.trim();
  const email = form.email.value.trim();
  const address = form.address.value.trim();
  const errors = {};

  if (!isNonEmpty(firstName)) errors.firstName = 'First name is required.';
  if (!isNonEmpty(lastName)) errors.lastName = 'Last name is required.';
  if (!isValidPastOrTodayDate(dateOfBirth)) {
    errors.dateOfBirth = 'Valid date of birth (not in the future) is required.';
  }
  if (!['Male', 'Female', 'Other'].includes(gender)) {
    errors.gender = 'Please select a valid gender.';
  }
  if (bloodType && !['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'].includes(bloodType)) {
    errors.bloodType = 'Invalid blood type.';
  }
  if (!isValidPhone(phone)) errors.phone = 'Invalid phone format.';
  if (email && !isValidEmail(email)) errors.email = 'Invalid email address.';

  if (Object.keys(errors).length > 0) {
    applyFieldErrors(form, errors);
    return;
  }

  const payload = {
    firstName,
    lastName,
    dateOfBirth,
    gender,
    bloodType: bloodType || null,
    phone,
    email: email || null,
    address
  };

  try {
    if (id) {
      await apiPost('/patients/update.php', { id: Number(id), ...payload });
      showToast('Patient updated.');
    } else {
      await apiPost('/patients/create.php', payload);
      showToast('Patient created.');
    }
    closeDialog(formSection);
    await loadPatients(searchInput.value.trim());
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

searchInput?.addEventListener(
  'input',
  debounce(() => {
    tableControls.resetPage();
    loadPatients(searchInput.value.trim());
  }, 250)
);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (window.location.hash === '#add') {
    document.querySelector('[data-open-form="#patient-form-section"]')?.click();
  }
  await loadPatients();
}