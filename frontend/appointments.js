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
import { debounce } from './validation.js';

const banner = document.getElementById('page-banner');
const filterForm = document.getElementById('appt-filter-form');
const loadingEl = document.getElementById('appt-loading');
const tbody = document.getElementById('appt-tbody');
const emptyEl = document.getElementById('appt-empty');

const formSection = document.getElementById('appt-form-section');
const formHeading = document.getElementById('appt-form-heading');
const form = document.getElementById('appt-form');
const idField = document.getElementById('appt-id');
const cancelBtn = document.getElementById('appt-cancel');

let currentUser = null;

function resetForm() {
  form.reset();
  idField.value = '';
  clearFieldErrors(form);
  formHeading.textContent = 'Schedule Appointment';
  cancelBtn.classList.add('hidden');
}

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
  tbody.innerHTML = '';
  const role = currentUser?.role;
  const canEdit = role === 'Administrator' || role === 'Receptionist';
  const canDelete = role === 'Administrator';
  const canChangeStatus =
    role === 'Administrator' || role === 'Receptionist' || role === 'Doctor';

  if (!Array.isArray(appointments) || appointments.length === 0) {
    emptyEl.classList.remove('hidden');
    return;
  }
  emptyEl.classList.add('hidden');

  appointments.forEach((appt) => {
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
    badge.className = 'badge';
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
      editBtn.className = 'btn btn-secondary';
      editBtn.style.marginLeft = '0.35rem';
      editBtn.textContent = 'Edit';
      editBtn.addEventListener('click', () => {
        idField.value = appt.appointmentId;
        form.patientId.value = appt.patientId || '';
        form.doctorId.value = appt.doctorId || '';
        form.appointmentDate.value = String(appt.appointmentDate || '')
          .replace(' ', 'T')
          .slice(0, 16);
        form.reason.value = appt.reason || '';
        form.status.value = appt.status || 'Scheduled';
        formHeading.textContent = `Edit Appointment #${appt.appointmentId}`;
        cancelBtn.classList.remove('hidden');
        form.patientId.focus();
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
        if (!confirmAction(`Delete appointment #${appt.appointmentId}?`)) return;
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
    tbody.appendChild(tr);
  });
}

async function loadAppointments() {
  setLoading(loadingEl, true, 'Loading appointments...');
  try {
    const rows = await apiGet('/appointments/list.php', getFilters());
    renderRows(rows);
  } catch (err) {
    setBanner(banner, err.message || 'Failed to load appointments.', 'error');
  } finally {
    setLoading(loadingEl, false);
  }
}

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
    resetForm();
    await loadAppointments();
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

cancelBtn?.addEventListener('click', resetForm);

const debouncedLoad = debounce(loadAppointments, 250);
filterForm?.addEventListener('input', debouncedLoad);
filterForm?.addEventListener('change', loadAppointments);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  if (currentUser.role === 'Administrator' || currentUser.role === 'Receptionist') {
    formSection?.classList.remove('hidden');
  }
  await loadAppointments();
}