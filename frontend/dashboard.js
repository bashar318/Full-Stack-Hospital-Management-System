import { apiPost } from './api.js';
import { initProtectedPage } from './auth-nav.js';
import { applyFieldErrors, clearFieldErrors, setBanner, setLoading, showToast } from './ui.js';
import { isNonEmpty, validatePasswordPolicy } from './validation.js';

const banner = document.getElementById('page-banner');
const summaryEl = document.getElementById('user-summary');
const pwSection = document.getElementById('change-password-section');
const pwForm = document.getElementById('change-password-form');
const openPwBtn = document.getElementById('open-password-btn');
const cancelPwBtn = document.getElementById('cancel-password-btn');

const weatherLoading = document.getElementById('weather-loading');
const weatherContent = document.getElementById('weather-content');
const waterWords = Array.from(document.querySelectorAll('#water-motto .water-word'));
const heroBanner = document.querySelector('.hero-banner');

if (waterWords.length > 0 && heroBanner) {
  heroBanner.addEventListener('pointermove', (e) => {
    waterWords.forEach((wordEl) => {
      const rect = wordEl.getBoundingClientRect();
      const centerX = rect.left + rect.width / 2;
      const centerY = rect.top + rect.height / 2;
      const dx = e.clientX - centerX;
      const dy = e.clientY - centerY;
      const dist = Math.hypot(dx, dy);

      if (dist < 115) {
        const pull = (115 - dist) / 115;
        const moveX = Math.max(-9, Math.min(9, -(dx / 115) * 11 * pull));
        const moveY = Math.max(-9, Math.min(9, -(dy / 115) * 10 * pull));
        const tilt = Math.max(-7, Math.min(7, (dx / 115) * 8 * pull));
        wordEl.classList.add('is-hovered');
        wordEl.style.transform = `translate(${moveX.toFixed(1)}px, ${moveY.toFixed(1)}px) skewX(${tilt.toFixed(1)}deg)`;
      } else {
        wordEl.classList.remove('is-hovered');
        wordEl.style.transform = '';
      }
    });
  });

  heroBanner.addEventListener('pointerleave', () => {
    waterWords.forEach((wordEl) => {
      wordEl.classList.remove('is-hovered');
      wordEl.style.transform = '';
    });
  });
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

openPwBtn?.addEventListener('click', () => {
  pwSection.classList.remove('hidden');
  document.getElementById('current-password').focus();
});

cancelPwBtn?.addEventListener('click', () => {
  pwSection.classList.add('hidden');
  clearFieldErrors(pwForm);
  pwForm.reset();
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
    pwSection.classList.add('hidden');
    pwForm.reset();
  } catch (err) {
    setBanner(banner, err.message, 'error');
    applyFieldErrors(pwForm, err.errors);
  }
});

const user = await initProtectedPage(banner);
if (user) {
  summaryEl.textContent = `Signed in as ${user.fullName || user.username} (${user.role}).`;
  if (user.mustChangePassword) {
    pwSection.classList.remove('hidden');
    setBanner(banner, 'You must change your password before continuing.', 'error');
  }
}
loadWeather();
