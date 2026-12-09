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
  closeDialog,
  confirmAction,
  openDialog,
  setBanner,
  setTableActionIcon,
  showToast
} from '../shared/ui.js';
import { debounce } from '../shared/validation.js';

const banner = document.getElementById('page-banner');
const filterForm = document.getElementById('appt-filter-form');
const loadingEl = document.getElementById('appt-loading');
const tbody = document.getElementById('appt-tbody');
const emptyEl = document.getElementById('appt-empty');
const countEl = document.getElementById('appt-count');

const formSection = document.getElementById('appt-form-section');
const formHeading = document.getElementById('appt-form-heading');
const form = document.getElementById('appt-form');
const idField = document.getElementById('appt-id');
const cancelBtn = document.getElementById('appt-cancel');
const patientSearchInput = document.getElementById('appt-patient-search');
const doctorSearchInput = document.getElementById('appt-doctor-search');

let currentUser = null;
let tableControls;
let patientSearchSelect;
let doctorSearchSelect;

function resetForm() {
  resetCrudForm({
    form,
    formSection,
    idField,
    formHeading,
    heading: 'Schedule Appointment',
    cancelBtn
  });
  patientSearchSelect?.clear();
  doctorSearchSelect?.clear();
}

bindCrudFormReset(formSection, resetForm, cancelBtn);

patientSearchSelect = bindSearchSelect({
  input: patientSearchInput,
  idField: form.patientId,
  list: document.getElementById('appt-patient-options'),
  status: document.getElementById('appt-patient-status'),
  fetchOptions: (q) => apiGet('/patients/list.php', { q, page: 1, pageSize: 10 }),
  getId: (patient) => patient.patientId,
  getLabel: (patient) => `${patient.firstName} ${patient.lastName} (#${patient.patientId})`
});

doctorSearchSelect = bindSearchSelect({
  input: doctorSearchInput,
  idField: form.doctorId,
  list: document.getElementById('appt-doctor-options'),
  status: document.getElementById('appt-doctor-status'),
  fetchOptions: (q) => apiGet('/doctors/list.php', { q, page: 1, pageSize: 10 }),
  getId: (doctor) => doctor.doctorId,
  getLabel: (doctor) => `${doctor.firstName} ${doctor.lastName} (#${doctor.doctorId})`
});

function getFilters() {
  return {
    patient: filterForm.patient.value.trim(),
    doctor: filterForm.doctor.value.trim(),
    status: filterForm.status.value,
    dateFrom: filterForm.dateFrom.value,
    dateTo: filterForm.dateTo.value
  };
}

function renderRows(appointments) {
  const role = currentUser?.role;
  const canEdit = role === 'Administrator' || role === 'Receptionist';
  const canDelete = role === 'Administrator';
  const canChangeStatus =
    role === 'Administrator' || role === 'Receptionist' || role === 'Doctor';

  renderCrudRows(appointments, {
    tbody,
    countEl,
    emptyEl,
    renderRow(appt) {
      const tr = document.createElement('tr');

      const idTd = document.createElement('td');
      idTd.textContent = appt.appointmentId ?? '';

      const patientTd = document.createElement('td');
      patientTd.textContent = appt.patientName ?? appt.patientId ?? '';

      const doctorTd = document.createElement('td');
      doctorTd.textContent = appt.doctorName ?? appt.doctorId ?? '';

      const dateTd = document.createElement('td');
      dateTd.textContent = appt.appointmentDate ?? '';

      const reasonTd = document.createElement('td');
      reasonTd.textContent = appt.reason ?? '';

      const statusTd = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `badge status-${String(appt.status || '').toLowerCase()}`;
      badge.textContent = appt.status ?? '';
      statusTd.appendChild(badge);

      const actionsTd = document.createElement('td');

      if (canChangeStatus) {
        const statusSelect = document.createElement('select');
        statusSelect.setAttribute('aria-label', `Status for appointment ${appt.appointmentId}`);
        ['Scheduled', 'Completed', 'Cancelled'].forEach((st) => {
          const opt = document.createElement('option');
          opt.value = st;
          opt.textContent = st;
          if (st === appt.status) opt.selected = true;
          statusSelect.appendChild(opt);
        });
        statusSelect.addEventListener('change', async () => {
          setBanner(banner, '');
          try {
            await apiPost('/appointments/set_status.php', {
              id: appt.appointmentId,
              status: statusSelect.value
            });
            showToast('Appointment status updated.');
            await loadAppointments();
          } catch (err) {
            setBanner(banner, err.message, 'error');
            await loadAppointments();
          }
        });
        actionsTd.appendChild(statusSelect);
      }

      if (canEdit) {
        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'btn btn-secondary table-action-btn';
        editBtn.style.marginInlineStart = '0.35rem';
        setTableActionIcon(editBtn, 'edit');
        editBtn.title = `Edit appointment ${appt.appointmentId}`;
        editBtn.setAttribute('aria-label', `Edit appointment ${appt.appointmentId}`);
        editBtn.addEventListener('click', () => {
          openDialog(formSection, editBtn);
          idField.value = appt.appointmentId;
          patientSearchSelect.setSelected({
            patientId: appt.patientId,
            firstName: appt.patientName.split(' ')[0],
            lastName: appt.patientName.split(' ').slice(1).join(' ')
          });
          doctorSearchSelect.setSelected({
            doctorId: appt.doctorId,
            firstName: appt.doctorName.split(' ')[0],
            lastName: appt.doctorName.split(' ').slice(1).join(' ')
          });
          form.appointmentDate.value = String(appt.appointmentDate || '')
            .replace(' ', 'T')
            .slice(0, 16);
          form.reason.value = appt.reason || '';
          form.status.value = appt.status || 'Scheduled';
          formHeading.textContent = `Edit Appointment #${appt.appointmentId}`;
          cancelBtn.classList.remove('hidden');
          patientSearchInput.focus();
        });
        actionsTd.appendChild(editBtn);
      }

      if (canDelete) {
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-ghost table-action-btn';
        delBtn.style.marginInlineStart = '0.35rem';
        setTableActionIcon(delBtn, 'delete');
        delBtn.title = `Delete appointment ${appt.appointmentId}`;
        delBtn.setAttribute('aria-label', `Delete appointment ${appt.appointmentId}`);
        delBtn.addEventListener('click', async () => {
          if (!await confirmAction('Delete appointment?', `Appointment #${appt.appointmentId} will be permanently removed.`)) return;
          setBanner(banner, '');
          try {
            await apiPost('/appointments/delete.php', { id: appt.appointmentId });
            showToast('Appointment deleted.');
            await loadAppointments();
          } catch (err) {
            setBanner(banner, err.message, 'error');
          }
        });
        actionsTd.appendChild(delBtn);
      }

      tr.append(idTd, patientTd, doctorTd, dateTd, reasonTd, statusTd, actionsTd);
      Array.from(tr.children).forEach((cell, index) => {
        cell.dataset.label = ['ID', 'Patient', 'Doctor', 'Date & time', 'Reason', 'Status', 'Actions'][index];
      });
      tbody.appendChild(tr);
    }
  });
}

async function loadAppointments() {
  await loadCrudRows({
    loadingEl,
    banner,
    loadingMessage: 'Loading appointments...',
    errorMessage: 'Failed to load appointments.',
    fetchRows: async () => {
      const result = await apiGetPage('/appointments/list.php', {
        ...getFilters(),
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
    1: { key: 'patient' },
    2: { key: 'doctor' },
    3: { key: 'date' },
    4: { key: 'reason' },
    5: { key: 'status' }
  },
  initialSort: 'date',
  initialDirection: 'desc',
  onChange: loadAppointments
});

form?.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(form);
  setBanner(banner, '');

  const id = idField.value.trim();
  const patientId = Number(form.patientId.value);
  const doctorId = Number(form.doctorId.value);
  const appointmentDate = form.appointmentDate.value.replace('T', ' ').trim();
  const reason = form.reason.value.trim();
  const status = form.status.value;
  const errors = {};

  if (!patientId || patientId < 1) errors.patientId = 'Valid patient ID is required.';
  if (!doctorId || doctorId < 1) errors.doctorId = 'Valid doctor ID is required.';
  if (!appointmentDate) errors.appointmentDate = 'Date and time are required.';
  if (!['Scheduled', 'Completed', 'Cancelled'].includes(status)) {
    errors.status = 'Invalid status.';
  }

  if (Object.keys(errors).length > 0) {
    applyFieldErrors(form, errors);
    return;
  }

  try {
    if (id) {
      await apiPost('/appointments/update.php', {
        id: Number(id),
        patientId,
        doctorId,
        appointmentDate,
        reason
      });
      showToast('Appointment updated.');
    } else {
      await apiPost('/appointments/create.php', {
        patientId,
        doctorId,
        appointmentDate,
        reason,
        status
      });
      showToast('Appointment created.');
    }
    closeDialog(formSection);
    tableControls.resetPage();
    await loadAppointments();
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

const debouncedLoad = debounce(() => {
  tableControls.resetPage();
  loadAppointments();
}, 250);
filterForm?.addEventListener('input', debouncedLoad);
filterForm?.addEventListener('change', () => {
  tableControls.resetPage();
  loadAppointments();
});

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (window.location.hash === '#add') {
    document.querySelector('[data-open-form="#appt-form-section"]')?.click();
  }
  await loadAppointments();
}