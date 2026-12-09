import { apiGet, apiPost } from '../shared/api.js';
import { initProtectedPage } from '../shared/auth-nav.js';
import { applyFieldErrors, clearFieldErrors, setBanner, setLoading, showToast } from '../shared/ui.js';
import { isNonEmpty, validatePasswordPolicy } from '../shared/validation.js';

const banner = document.getElementById('page-banner');
const summaryEl = document.getElementById('user-summary');
const pwSection = document.getElementById('change-password-section');
const pwForm = document.getElementById('change-password-form');
const cancelPwBtn = document.getElementById('cancel-password-btn');
let passwordDialogTrigger = null;
const weatherLoading = document.getElementById('weather-loading');
const weatherContent = document.getElementById('weather-content');
const kpiTargets = {
  patients: document.getElementById('patients-kpi'),
  appointments: document.getElementById('appointments-kpi'),
  doctors: document.getElementById('doctors-kpi'),
  departments: document.getElementById('departments-kpi')
};

function openPasswordDialog() {
  passwordDialogTrigger = document.activeElement;
  pwSection.dataset.dialogOpen = 'true';
  pwSection.classList.remove('hidden');
  pwSection.focus();
  document.getElementById('current-password').focus();
}

function closePasswordDialog() {
  const trigger = passwordDialogTrigger;
  passwordDialogTrigger = null;
  pwSection.classList.add('hidden');
  delete pwSection.dataset.dialogOpen;
  clearFieldErrors(pwForm);
  pwForm.reset();
  if (window.location.hash === '#change-password') {
    window.history.replaceState(null, '', window.location.pathname);
  }
  if (trigger instanceof HTMLElement && trigger.isConnected) trigger.focus();
}

async function loadKpis(role) {
  const config = [
    { key: 'patients', path: '/patients/list.php', roles: ['Administrator', 'Receptionist', 'Doctor'] },
    { key: 'appointments', path: '/appointments/list.php', roles: ['Administrator', 'Receptionist', 'Doctor'], todayOnly: true },
    { key: 'doctors', path: '/doctors/list.php', roles: ['Administrator', 'Receptionist', 'Doctor'] },
    { key: 'departments', path: '/departments/list.php', roles: ['Administrator', 'Receptionist', 'Doctor'] }
  ];

  await Promise.all(config.map(async ({ key, path, roles, todayOnly }) => {
    const target = kpiTargets[key];
    if (!roles.includes(role)) {
      target.closest('[data-role]').classList.add('hidden');
      return;
    }
    try {
      const rows = await apiGet(path);
      const list = Array.isArray(rows) ? rows : [];
      const currentDate = new Date();
      const today = `${currentDate.getFullYear()}-${String(currentDate.getMonth() + 1).padStart(2, '0')}-${String(currentDate.getDate()).padStart(2, '0')}`;
      const count = todayOnly
        ? list.filter((item) => String(item.appointmentDate || '').slice(0, 10) === today).length
        : list.length;
      target.className = '';
      target.textContent = String(count);
      target.removeAttribute('aria-label');
    } catch {
      target.className = '';
      target.textContent = '—';
      target.setAttribute('aria-label', 'Count unavailable');
    }
  }));
}
function getWeatherMeta(code) {
  const n = Number(code);
  if (n === 0) return { icon: '☀️', label: 'Clear sky' };
  if (n === 1 || n === 2) return { icon: '⛅', label: 'Partly cloudy' };
  if (n === 3) return { icon: '☁️', label: 'Overcast' };
  if (n === 45 || n === 48) return { icon: '🌫️', label: 'Fog' };
  if (n >= 51 && n <= 57) return { icon: '🌦️', label: 'Drizzle' };
  if (n >= 61 && n <= 67) return { icon: '🌧️', label: 'Rain' };
  if (n >= 71 && n <= 77) return { icon: '❄️', label: 'Snow' };
  if (n >= 80 && n <= 82) return { icon: '🌧️', label: 'Rain showers' };
  if (n >= 85 && n <= 86) return { icon: '🌨️', label: 'Snow showers' };
  if (n >= 95) return { icon: '⛈️', label: 'Thunderstorm' };
  return { icon: '🌡️', label: 'Current conditions' };
}

async function loadWeather() {
  setLoading(weatherLoading, true, 'Loading weather...');
  weatherContent.innerHTML = '';
  try {
    const url =
      'https://api.open-meteo.com/v1/forecast?latitude=31.70&longitude=35.20&current=temperature_2m,weather_code';
    const res = await fetch(url);
    if (!res.ok) throw new Error('Weather service unavailable');
    const json = await res.json();
    const temp = json?.current?.temperature_2m;
    const unit = json?.current_units?.temperature_2m || '°C';
    const code = json?.current?.weather_code;

    if (temp === undefined) throw new Error('Incomplete weather data');

    const meta = getWeatherMeta(code);

    const iconSpan = document.createElement('span');
    iconSpan.className = 'weather-icon';
    iconSpan.setAttribute('aria-hidden', 'true');
    iconSpan.textContent = meta.icon;

    const textSpan = document.createElement('span');
    textSpan.textContent = `${meta.label}: ${temp}${unit}`;

    weatherContent.append(iconSpan, textSpan);
  } catch {
    const fallbackSpan = document.createElement('span');
    fallbackSpan.textContent = 'Weather information is currently unavailable.';
    weatherContent.appendChild(fallbackSpan);
  } finally {
    setLoading(weatherLoading, false);
  }
}

cancelPwBtn?.addEventListener('click', () => {
  closePasswordDialog();
});

pwForm?.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(pwForm);

  const currentPassword = pwForm.currentPassword.value;
  const newPassword = pwForm.newPassword.value;
  const confirmPassword = pwForm.confirmPassword.value;
  const errors = {};

  if (!isNonEmpty(currentPassword)) errors.currentPassword = 'Current password is required.';
  const pwErr = validatePasswordPolicy(newPassword);
  if (pwErr) errors.newPassword = pwErr;
  if (newPassword !== confirmPassword) {
    errors.confirmPassword = 'Passwords do not match.';
  }

  if (Object.keys(errors).length > 0) {
    applyFieldErrors(pwForm, errors);
    return;
  }

  try {
    await apiPost('/auth/change_password.php', { currentPassword, newPassword });
    showToast('Password updated.');
    closePasswordDialog();
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(pwForm, err.errors);
  }
});

const user = await initProtectedPage(banner);
if (user) {
  summaryEl.textContent = user.fullName || user.username;
  document.getElementById('today-date').textContent = new Intl.DateTimeFormat(undefined, {
    weekday: 'long', month: 'long', day: 'numeric'
  }).format(new Date());
  document.getElementById('today-date').dateTime = new Date().toISOString().slice(0, 10);
  document.getElementById('open-password-btn')?.addEventListener('click', openPasswordDialog);
  document.getElementById('mobile-open-password-btn')?.addEventListener('click', openPasswordDialog);
  await loadKpis(user.role);
  if (user.mustChangePassword) {
    openPasswordDialog();
    setBanner(banner, 'You must change your password before continuing.', 'error');
  } else if (window.location.hash === '#change-password') {
    openPasswordDialog();
  }
}
loadWeather();
