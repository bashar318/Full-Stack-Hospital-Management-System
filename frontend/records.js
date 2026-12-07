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
import { debounce, isValidPastOrTodayDate } from './validation.js';

const banner = document.getElementById('page-banner');
const filterPatient = document.getElementById('rec-filter-patient');
const filterAppt = document.getElementById('rec-filter-appt');
const filterQ = document.getElementById('rec-filter-q');
const loadingEl = document.getElementById('records-loading');
const tbody = document.getElementById('records-tbody');
const emptyEl = document.getElementById('records-empty');

const formSection = document.getElementById('record-form-section');
const formHeading = document.getElementById('record-form-heading');
const form = document.getElementById('record-form');
const idField = document.getElementById('record-id');
const cancelBtn = document.getElementById('record-cancel');

let currentUser = null;

function resetForm() {
  form.reset();
  idField.value = '';
  form.appointmentId.disabled = false;
  form.patientId.disabled = false;
  clearFieldErrors(form);
  formHeading.textContent = 'Create Medical Record';
  cancelBtn.classList.add('hidden');
}

function renderRows(records) {
  tbody.innerHTML = '';
  const role = currentUser?.role;
  const canEdit = role === 'Administrator' || role === 'Doctor';
  const canDelete = role === 'Administrator';

  if (!Array.isArray(records) || records.length === 0) {
    emptyEl.classList.remove('hidden');
    return;
  }
  emptyEl.classList.add('hidden');

  records.forEach((rec) => {
    const tr = document.createElement('tr');

    const idTd = document.createElement('td');
    idTd.textContent = rec.recordId ?? '';

    const apptTd = document.createElement('td');
    apptTd.textContent = rec.appointmentId ?? '';

    const patientTd = document.createElement('td');
    patientTd.textContent = rec.patientName ?? rec.patientId ?? '';

    const doctorTd = document.createElement('td');
    doctorTd.textContent = rec.doctorName ?? rec.doctorId ?? '';

    const dateTd = document.createElement('td');
    dateTd.textContent = rec.recordDate ?? '';

    const diagTd = document.createElement('td');
    diagTd.textContent = rec.diagnosis ?? '';

    const treatTd = document.createElement('td');
    treatTd.textContent = rec.treatment ?? '';

    const actionsTd = document.createElement('td');

    if (canEdit) {
      const editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn-secondary';
      editBtn.textContent = 'Edit';
      editBtn.addEventListener('click', () => {
        idField.value = rec.recordId;
        form.appointmentId.value = rec.appointmentId || '';
        form.patientId.value = rec.patientId || '';
        form.appointmentId.disabled = true;
        form.patientId.disabled = true;
        if (form.doctorId) form.doctorId.value = rec.doctorId || '';
        form.recordDate.value = rec.recordDate || '';
        form.symptoms.value = rec.symptoms || '';
        form.diagnosis.value = rec.diagnosis || '';
        form.treatment.value = rec.treatment || '';
        form.notes.value = rec.notes || '';
        formHeading.textContent = `Edit Medical Record #${rec.recordId}`;
        cancelBtn.classList.remove('hidden');
        form.recordDate.focus();
      });
      actionsTd.appendChild(editBtn);
    }

    if (canDelete) {
      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn-danger';
      delBtn.style.marginLeft = '0.35rem';
      delBtn.textContent = 'Delete';
      delBtn.addEventListener('click', async () => {
        if (!confirmAction(`Delete medical record #${rec.recordId}?`)) return;
        setBanner(banner, '');
        try {
          await apiPost('/records/delete.php', { id: rec.recordId });
          showToast('Medical record deleted.');
          await loadRecords();
        } catch (err) {
          setBanner(banner, err.message, 'error');
        }
      });
      actionsTd.appendChild(delBtn);
    }

    tr.append(idTd, apptTd, patientTd, doctorTd, dateTd, diagTd, treatTd, actionsTd);
    tbody.appendChild(tr);
  });
}

async function loadRecords() {
  setLoading(loadingEl, true, 'Loading medical records...');
  try {
    const rows = await apiGet('/records/list.php', {
      patient: filterPatient.value.trim(),
      appointment: filterAppt.value.trim(),
      q: filterQ.value.trim()
    });
    renderRows(rows);
  } catch (err) {
    setBanner(banner, err.message || 'Failed to load medical records.', 'error');
  } finally {
    setLoading(loadingEl, false);
  }
}

form?.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(form);
  setBanner(banner, '');

  const id = idField.value.trim();
  const appointmentId = Number(form.appointmentId.value);
  const patientId = Number(form.patientId.value);
  const recordDate = form.recordDate.value;
  const symptoms = form.symptoms.value.trim();
  const diagnosis = form.diagnosis.value.trim();
  const treatment = form.treatment.value.trim();
  const notes = form.notes.value.trim();
  const errors = {};

  if (!id) {
    if (!appointmentId || appointmentId < 1) {
      errors.appointmentId = 'Valid appointment ID is required.';
    }
    if (!patientId || patientId < 1) {
      errors.patientId = 'Valid patient ID is required.';
    }
  }
  if (!isValidPastOrTodayDate(recordDate)) {
    errors.recordDate = 'Valid record date is required.';
  }

  if (Object.keys(errors).length > 0) {
    applyFieldErrors(form, errors);
    return;
  }

  try {
    if (id) {
      await apiPost('/records/update.php', {
        id: Number(id),
        recordDate,
        symptoms,
        diagnosis,
        treatment,
        notes
      });
      showToast('Medical record updated.');
    } else {
      const payload = {
        appointmentId,
        patientId,
        recordDate,
        symptoms,
        diagnosis,
        treatment,
        notes
      };
      if (currentUser?.role === 'Administrator' && form.doctorId?.value) {
        payload.doctorId = Number(form.doctorId.value);
      }
      await apiPost('/records/create.php', payload);
      showToast('Medical record created.');
    }
    resetForm();
    await loadRecords();
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

cancelBtn?.addEventListener('click', resetForm);

const debouncedLoad = debounce(loadRecords, 250);
filterPatient?.addEventListener('input', debouncedLoad);
filterAppt?.addEventListener('input', debouncedLoad);
filterQ?.addEventListener('input', debouncedLoad);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (currentUser.role === 'Administrator' || currentUser.role === 'Doctor') {
    formSection?.classList.remove('hidden');
  }
  await loadRecords();
}