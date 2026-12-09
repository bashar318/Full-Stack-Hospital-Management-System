import { apiGet } from '../shared/api.js';
import { renderPublicHeader } from '../shared/auth-nav.js';
import { setBanner, setLoading } from '../shared/ui.js';

renderPublicHeader(document.querySelector('.public-header'), 'our-doctors');

const selectEl = document.getElementById('department-filter');
const searchEl = document.getElementById('doctor-search');
const tbody = document.getElementById('public-doctors-body');
const banner = document.getElementById('public-banner');
const loading = document.getElementById('public-loading');
const emptyEl = document.getElementById('public-empty');

let allDoctors = [];

function renderDoctors(list) {
  tbody.replaceChildren();
  if (!Array.isArray(list) || list.length === 0) {
    emptyEl.classList.remove('hidden');
    return;
  }
  emptyEl.classList.add('hidden');

  list.forEach((doc) => {
    const name = `${doc.firstName || ''} ${doc.lastName || ''}`.trim();
    const card = document.createElement('article');
    card.className = 'doctor-card';
    const avatar = document.createElement('span');
    avatar.className = 'avatar doctor-avatar';
    avatar.setAttribute('aria-hidden', 'true');
    avatar.textContent = name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
    const heading = document.createElement('h2');
    heading.textContent = name;
    const specialization = document.createElement('p');
    specialization.className = 'doctor-specialization';
    specialization.textContent = doc.specialization || 'Medical specialist';
    const department = document.createElement('span');
    department.className = 'department-chip';
    department.textContent = doc.departmentName || 'Department';
    card.append(avatar, heading, specialization, department);
    tbody.appendChild(card);
  });
}

function filterDoctors() {
  const department = selectEl.value;
  const query = searchEl.value.trim().toLowerCase();
  renderDoctors(allDoctors.filter((doctor) => {
    const departmentMatch = !department || doctor.departmentName === department;
    const searchable = `${doctor.firstName || ''} ${doctor.lastName || ''} ${doctor.specialization || ''}`.toLowerCase();
    return departmentMatch && searchable.includes(query);
  }));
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

selectEl.addEventListener('change', filterDoctors);
searchEl.addEventListener('input', filterDoctors);

init();