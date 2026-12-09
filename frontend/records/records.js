import { apiGet, apiGetPage, apiPost } from '../shared/api.js';
import { initProtectedPage } from '../shared/auth-nav.js';
import {
  bindCrudFormReset,
  bindSearchSelect,
  createTableControls,
  loadCrudRows,
  renderCrudRows,
  resetCrudForm
} from '../shared/crud-helpers.js';
import {
  applyFieldErrors,
  clearFieldErrors,
  confirmAction,
  closeDialog,
  openDialog,
  setBanner,
  setTableActionIcon,
  showToast
} from '../shared/ui.js';
import { debounce, isValidPastOrTodayDate } from '../shared/validation.js';

const banner = document.getElementById('page-banner');
const filterPatient = document.getElementById('rec-filter-patient');
const filterAppt = document.getElementById('rec-filter-appt');
const filterQ = document.getElementById('rec-filter-q');
const loadingEl = document.getElementById('records-loading');
const tbody = document.getElementById('records-tbody');
const emptyEl = document.getElementById('records-empty');
const countEl = document.getElementById('records-count');

const formSection = document.getElementById('record-form-section');
const formHeading = document.getElementById('record-form-heading');
const form = document.getElementById('record-form');
const idField = document.getElementById('record-id');
const cancelBtn = document.getElementById('record-cancel');
const appointmentSearchInput = document.getElementById('rec-appt-search');

let currentUser = null;
let tableControls;
let appointmentSearchSelect;

function resetForm() {
  resetCrudForm({
    form,
    formSection,
    idField,
    formHeading,
    heading: 'Create Medical Record',
    cancelBtn,
    fieldsToEnable: []
  });
  appointmentSearchSelect?.clear();
  appointmentSearchInput.readOnly = false;
  form.patientName.value = '';
  form.doctorName.value = '';
}

bindCrudFormReset(formSection, resetForm, cancelBtn);

appointmentSearchSelect = bindSearchSelect({
  input: appointmentSearchInput,
  idField: form.appointmentId,
  list: document.getElementById('rec-appt-options'),
  status: document.getElementById('rec-appt-status'),
  fetchOptions: (q) => apiGet('/appointments/list.php', {
    q,
    status: 'Completed',
    page: 1,
    pageSize: 10
  }),
  getId: (appointment) => appointment.appointmentId,
  getLabel: (appointment) => `Appointment #${appointment.appointmentId} — ${appointment.patientName} / Dr. ${appointment.doctorName} · ${appointment.appointmentDate}`,
  onSelect: (appointment) => {
    form.patientName.value = appointment?.patientName || '';
    form.doctorName.value = appointment?.doctorName || '';
  }
});

function renderRows(records) {
  const role = currentUser?.role;
  const canEdit = role === 'Administrator' || role === 'Doctor';
  const canDelete = role === 'Administrator';

  renderCrudRows(records, {
    tbody,
    countEl,
    emptyEl,
    renderRow(rec) {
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
        editBtn.className = 'btn btn-secondary table-action-btn';
        setTableActionIcon(editBtn, 'edit');
        editBtn.title = `Edit record ${rec.recordId}`;
        editBtn.setAttribute('aria-label', `Edit medical record ${rec.recordId}`);
        editBtn.addEventListener('click', () => {
          openDialog(formSection, editBtn);
          idField.value = rec.recordId;
          appointmentSearchSelect.setSelected({
            appointmentId: rec.appointmentId,
            patientName: rec.patientName,
            doctorName: rec.doctorName,
            appointmentDate: rec.appointmentDate
          });
          appointmentSearchInput.readOnly = true;
          form.patientName.value = rec.patientName || '';
          form.doctorName.value = rec.doctorName || '';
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
        delBtn.className = 'btn btn-ghost table-action-btn';
        delBtn.style.marginInlineStart = '0.35rem';
        setTableActionIcon(delBtn, 'delete');
        delBtn.title = `Delete record ${rec.recordId}`;
        delBtn.setAttribute('aria-label', `Delete medical record ${rec.recordId}`);
        delBtn.addEventListener('click', async () => {
          if (!await confirmAction('Delete medical record?', `Medical record #${rec.recordId} will be permanently removed.`)) return;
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
      Array.from(tr.children).forEach((cell, index) => {
        cell.dataset.label = ['ID', 'Appointment', 'Patient', 'Doctor', 'Date', 'Diagnosis', 'Treatment', 'Actions'][index];
      });
      tbody.appendChild(tr);
    }
  });
}

async function loadRecords() {
  await loadCrudRows({
    loadingEl,
    banner,
    loadingMessage: 'Loading medical records...',
    errorMessage: 'Failed to load medical records.',
    fetchRows: async () => {
      const result = await apiGetPage('/records/list.php', {
        patient: filterPatient.value.trim(),
        appointment: filterAppt.value.trim(),
        q: filterQ.value.trim(),
        ...tableControls.params()
      });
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
    1: { key: 'appointment' },
    2: { key: 'patient' },
    3: { key: 'doctor' },
    4: { key: 'date' },
    5: { key: 'diagnosis' }
  },
  initialSort: 'date',
  initialDirection: 'desc',
  onChange: loadRecords
});

form?.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(form);
  setBanner(banner, '');

  const id = idField.value.trim();
  const appointmentId = Number(form.appointmentId.value);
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
        recordDate,
        symptoms,
        diagnosis,
        treatment,
        notes
      };
      await apiPost('/records/create.php', payload);
      showToast('Medical record created.');
    }
    closeDialog(formSection);
    await loadRecords();
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

const debouncedLoad = debounce(() => {
  tableControls.resetPage();
  loadRecords();
}, 250);
filterPatient?.addEventListener('input', debouncedLoad);
filterAppt?.addEventListener('input', debouncedLoad);
filterQ?.addEventListener('input', debouncedLoad);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (window.location.hash === '#add') {
    document.querySelector('[data-open-form="#record-form-section"]')?.click();
  }
  await loadRecords();
}