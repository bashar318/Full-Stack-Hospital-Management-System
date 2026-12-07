import { apiGet, apiPost, setCsrfToken } from './api.js';
import { setBanner } from './ui.js';

export function applyRoleVisibility(role) {
  document.querySelectorAll('[data-role]').forEach((el) => {
    const allowed = el.getAttribute('data-role').split(',').map((s) => s.trim());
    if (role && allowed.includes(role)) {
      el.classList.remove('hidden');
    } else {
      el.classList.add('hidden');
    }
  });
}

export async function initProtectedPage(bannerEl) {
  try {
    const data = await apiGet('/auth/me.php');
    const user = data && data.user ? data.user : data;
    if (data && data.csrfToken) {
      setCsrfToken(data.csrfToken);
    }
    applyRoleVisibility(user?.role);

    const logoutBtn = document.getElementById('logout-btn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', async () => {
        try {
          await apiPost('/auth/logout.php', {});
        } finally {
          setCsrfToken('');
          window.location.href = './login.html';
        }
      });
    }

    return user;
  } catch (err) {
    if (err.status === 403) {
      setBanner(bannerEl, err.message || 'Access forbidden.', 'error');
    }
    return null;
  }
}