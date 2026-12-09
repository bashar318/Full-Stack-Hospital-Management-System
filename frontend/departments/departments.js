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
import { debounce, isNonEmpty, isValidPhone } from '../shared/validation.js';

const banner = document.getElementById('page-banner');
const searchInput = document.getElementById('dept-search');
const loadingEl = document.getElementById('dept-loading');
const tbody = document.getElementById('dept-tbody');
const emptyEl = document.getElementById('dept-empty');
const countEl = document.getElementById('dept-count');

const formSection = document.getElementById('dept-form-section');
const formHeading = document.getElementById('dept-form-heading');
const form = document.getElementById('dept-form');
const idField = document.getElementById('dept-id');
const cancelBtn = document.getElementById('dept-cancel');

let currentUser = null;
let tableControls;

function resetForm() {
  resetCrudForm({
    form,
    formSection,
    idField,
    formHeading,
    heading: 'Add Department',
    cancelBtn
  });
}

bindCrudFormReset(formSection, resetForm, cancelBtn);

function renderRows(items) {
  const isAdmin = currentUser?.role === 'Administrator';

  renderCrudRows(items, {
    tbody,
    countEl,
    emptyEl,
    renderRow(dept) {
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
        editBtn.className = 'btn btn-secondary table-action-btn';
        setTableActionIcon(editBtn, 'edit');
        editBtn.title = `Edit ${dept.departmentName}`;
        editBtn.setAttribute('aria-label', `Edit department ${dept.departmentName}`);
        editBtn.addEventListener('click', () => {
          openDialog(formSection, editBtn);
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
        delBtn.className = 'btn btn-ghost table-action-btn';
        delBtn.style.marginInlineStart = '0.4rem';
        setTableActionIcon(delBtn, 'delete');
        delBtn.title = `Delete ${dept.departmentName}`;
        delBtn.setAttribute('aria-label', `Delete department ${dept.departmentName}`);
        delBtn.addEventListener('click', async () => {
          if (!await confirmAction('Delete department?', `${dept.departmentName} will be permanently removed.`)) return;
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

      Array.from(tr.children).forEach((cell, index) => {
        cell.dataset.label = ['ID', 'Department', 'Location', 'Phone', 'Actions'][index];
      });
      tbody.appendChild(tr);
    }
  });
}

async function loadDepartments(q = '') {
  await loadCrudRows({
    loadingEl,
    banner,
    loadingMessage: 'Loading departments...',
    errorMessage: 'Failed to load departments.',
    fetchRows: async () => {
      const result = await apiGetPage('/departments/list.php', { q, ...tableControls.params() });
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
    2: { key: 'location' },
    3: { key: 'phone' }
  },
  initialSort: 'name',
  onChange: () => loadDepartments(searchInput.value.trim())
});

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
    closeDialog(formSection);
    await loadDepartments(searchInput.value.trim());
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(form, err.errors);
  }
});

searchInput?.addEventListener(
  'input',
  debounce(() => {
    tableControls.resetPage();
    loadDepartments(searchInput.value.trim());
  }, 250)
);

currentUser = await initProtectedPage(banner);
if (currentUser) {
  await loadDepartments();
}