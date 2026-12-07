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
import {
  debounce,
  isNonEmpty,
  isValidEmail,
  isValidPastOrTodayDate,
  isValidPhone
} from './validation.js';

const banner = document.getElementById('page-banner');
const searchInput = document.getElementById('patient-search');
const loadingEl = document.getElementById('patients-loading');
const tbody = document.getElementById('patients-tbody');
const emptyEl = document.getElementById('patients-empty');

const formSection = document.getElementById('patient-form-section');
const formHeading = document.getElementById('patient-form-heading');
const form = document.getElementById('patient-form');
const idField = document.getElementById('patient-id');
const cancelBtn = document.getElementById('patient-cancel');

let currentUser = null;

function resetForm() {
  form.reset();
  idField.value = '';
  clearFieldErrors(form);
  formHeading.textContent = 'Add Patient';
  cancelBtn.classList.add('hidden');
}

function renderRows(patients) {
  tbody.innerHTML = '';
  const role = currentUser?.role;
  const canEdit = role === 'Administrator' || role === 'Receptionist';
  const canDelete = role === 'Administrator';

  if (!Array.isArray(patients) || patients.length === 0) {
    emptyEl.classList.remove('hidden');
    return;
  }
  emptyEl.classList.add('hidden');

  patients.forEach((p) => {
    const tr = document.createElement('tr');

    const idTd = document.createElement('td');
    idTd.textContent = p.patientId ?? '';

    const nameTd = document.createElement('td');
    nameTd.textContent = `${p.firstName || ''} ${p.lastName || ''}`.trim();

    const dobTd = document.createElement('td');
    dobTd.textContent = p.dateOfBirth ?? '';

    const genderTd = document.createElement('td');
    genderTd.textContent = p.gender ?? '';

    const bloodTd = document.createElement('td');
    bloodTd.textContent = p.bloodType ?? '';

    const phoneTd = document.createElement('td');
    phoneTd.textContent = p.phone ?? '';

    const emailTd = document.createElement('td');
    emailTd.textContent = p.email ?? '';

    tr.append(idTd, nameTd, dobTd, genderTd, bloodTd, phoneTd, emailTd);

    if (canEdit) {
      const actionsTd = document.createElement('td');

      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn-secondary';
      editBtn.textContent = 'Edit';
      editBtn.addEventListener('click', () => {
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
        delBtn.className = 'btn btn-danger';
        delBtn.style.marginLeft = '0.4rem';
        delBtn.textContent = 'Delete';
        delBtn.addEventListener('click', async () => {
          if (!confirmAction(`Delete patient "${p.firstName} ${p.lastName}"?`)) return;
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

    tbody.appendChild(tr);
  });
}

async function loadPatients(q = '') {
  setLoading(loadingEl, true, 'Loading patients...');
  try {
    const rows = await apiGet('/patients/list.php', { q });
    renderRows(rows);
  } catch (err) {
    setBanner(banner, err.message || 'Failed to load patients.', 'error');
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
    resetForm();
    await loadPatients(searchInput.value.trim());
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

cancelBtn?.addEventListener('click', resetForm);

searchInput?.addEventListener(
  'input',
  debounce(() => loadPatients(searchInput.value.trim()), 250)
);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (currentUser.role === 'Administrator' || currentUser.role === 'Receptionist') {
    formSection?.classList.remove('hidden');
  }
  await loadPatients();
}