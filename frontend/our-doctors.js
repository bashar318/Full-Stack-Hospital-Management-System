import { apiGet } from './api.js';
import { setBanner, setLoading } from './ui.js';

const selectEl = document.getElementById('department-filter');
const tbody = document.getElementById('public-doctors-body');
const banner = document.getElementById('public-banner');
const loading = document.getElementById('public-loading');
const emptyEl = document.getElementById('public-empty');

let allDoctors = [];

function renderDoctors(list) {
  tbody.innerHTML = '';
  if (!Array.isArray(list) || list.length === 0) {
    emptyEl.classList.remove('hidden');
    return;
  }
  emptyEl.classList.add('hidden');

  list.forEach((doc) => {
    const tr = document.createElement('tr');

    const nameTd = document.createElement('td');
    nameTd.textContent = `${doc.firstName || ''} ${doc.lastName || ''}`.trim();

    const specTd = document.createElement('td');
    specTd.textContent = doc.specialization || '';

    const deptTd = document.createElement('td');
    deptTd.textContent = doc.departmentName || '';

    tr.append(nameTd, specTd, deptTd);
    tbody.appendChild(tr);
  });
}

async function init() {
  setLoading(loading, true, 'Loading doctors and departments...');
  setBanner(banner, '');
  try {
    const [doctors, departments] = await Promise.all([
      apiGet('/public/doctors.php'),
      apiGet('/public/departments.php')
    ]);

    if (Array.isArray(departments)) {
      departments.forEach((dept) => {
        const opt = document.createElement('option');
        opt.value = dept.departmentName || '';
        opt.textContent = dept.departmentName || '';
        selectEl.appendChild(opt);
      });
    }

    allDoctors = Array.isArray(doctors) ? doctors : [];
    renderDoctors(allDoctors);
  } catch (err) {
    setBanner(banner, err.message || 'Failed to load public directory.', 'error');
  } finally {
    setLoading(loading, false);
  }
}

selectEl.addEventListener('change', () => {
  const chosen = selectEl.value;
  if (!chosen) {
    renderDoctors(allDoctors);
    return;
  }
  renderDoctors(allDoctors.filter((d) => d.departmentName === chosen));
});

init();