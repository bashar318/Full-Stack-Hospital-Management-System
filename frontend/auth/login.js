import { apiPost, setCsrfToken } from '../shared/api.js';
import { renderPublicHeader } from '../shared/auth-nav.js';
import { applyFieldErrors, clearFieldErrors, setBanner } from '../shared/ui.js';
import { isNonEmpty } from '../shared/validation.js';

renderPublicHeader(document.querySelector('.public-header'), 'login');

const form = document.getElementById('login-form');
const banner = document.getElementById('login-banner');
const submitBtn = document.getElementById('login-submit');
const passwordInput = document.getElementById('password');
const passwordToggle = document.querySelector('.password-toggle');

passwordToggle?.addEventListener('click', () => {
  const isVisible = passwordInput.type === 'text';
  passwordInput.type = isVisible ? 'password' : 'text';
  passwordToggle.textContent = isVisible ? 'Show' : 'Hide';
  passwordToggle.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
  passwordToggle.setAttribute('aria-pressed', String(!isVisible));
});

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
  submitBtn.innerHTML = '<span class="spinner" aria-hidden="true"></span><span>Signing in…</span>';
  try {
    const data = await apiPost('/auth/login.php', { username, password });
    if (data && data.csrfToken) {
      setCsrfToken(data.csrfToken);
    }
    window.location.href = '../dashboard/dashboard.html';
  } catch (err) {
    const message = err instanceof TypeError
      ? 'We could not reach the hospital server. Check your connection and try again.'
      : /invalid server response/i.test(err.message || '')
        ? 'The server sent an unexpected response. Please try again in a moment.'
        : err.message || 'Those credentials could not be verified. Please try again.';
    setBanner(banner, message, 'error');
    applyFieldErrors(form, err.errors);
  } finally {
    submitBtn.disabled = false;
    submitBtn.textContent = 'Sign In';
  }
});