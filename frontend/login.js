import { apiPost, setCsrfToken } from './api.js';
import { applyFieldErrors, clearFieldErrors, setBanner } from './ui.js';
import { isNonEmpty } from './validation.js';

const form = document.getElementById('login-form');
const banner = document.getElementById('login-banner');
const submitBtn = document.getElementById('login-submit');

form.addEventListener('submit', async (e) => {
  e.preventDefault();
  clearFieldErrors(form);
  setBanner(banner, '');

  const username = form.username.value.trim();
  const password = form.password.value;
  const errors = {};

  if (!isNonEmpty(username)) errors.username = 'Username is required.';
  if (!isNonEmpty(password)) errors.password = 'Password is required.';

  if (Object.keys(errors).length > 0) {
    applyFieldErrors(form, errors);
    return;
  }

  submitBtn.disabled = true;
  try {
    const data = await apiPost('/auth/login.php', { username, password });
    if (data && data.csrfToken) {
      setCsrfToken(data.csrfToken);
    }
    window.location.href = './dashboard.html';
  } catch (err) {
    setBanner(banner, err.message || 'Invalid credentials.', 'error');
    applyFieldErrors(form, err.errors);
  } finally {
    submitBtn.disabled = false;
  }
});