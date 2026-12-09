// Builds public and protected navigation shells and initializes authenticated pages.
import { apiGet, apiPost, setCsrfToken } from './api.js';
import { escapeHtml, setBanner } from './ui.js';
import { navIcons, navLinks } from './nav-config.js';

function addSkipLink() {
  const main = document.querySelector('main');
  if (!main) return;
  if (!main.id) main.id = 'main-content';
  if (!main.hasAttribute('tabindex')) main.setAttribute('tabindex', '-1');
  if (document.querySelector('.skip-link')) return;

  const link = document.createElement('a');
  link.className = 'skip-link';
  link.href = `#${main.id}`;
  link.textContent = 'Skip to main content';
  document.body.prepend(link);
}

function icon(name) {
  return `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">${navIcons[name] || ''}</svg>`;
}

export function renderPublicHeader(header, activePage) {
  addSkipLink();
  const ourDoctorsCurrent = activePage === 'our-doctors' ? ' aria-current="page"' : '';
  const signInCurrent = activePage === 'login' ? ' aria-current="page"' : '';
  header.innerHTML = `
    <a class="brand" href="../public/our-doctors.html" aria-label="Hospital Management System home">
      <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false"><rect width="40" height="40" rx="12" fill="currentColor"/><path d="M17 8h6v9h9v6h-9v9h-6v-9H8v-6h9z" fill="#fff"/></svg>
      <span class="brand-text"><span class="brand-main">Hospital</span><span class="brand-caption">Management System</span></span>
    </a>
    <nav class="public-nav" aria-label="Public navigation">
      <a href="../public/our-doctors.html"${ourDoctorsCurrent}>Our Doctors</a>
      <a href="../auth/login.html"${signInCurrent}>Sign In</a>
    </nav>`;
}

function renderAuthenticatedShell(header, user) {
  addSkipLink();
  document.body.classList.add('app-shell');
  const activePath = window.location.pathname.split('/').pop();
  const pageTitle = activePath === 'dashboard.html'
    ? 'Dashboard'
    : document.querySelector('main h1')?.textContent?.trim() || document.title.split('—')[0].trim();
  const userName = String(user?.fullName || user?.username || 'Staff member');
  const displayName = escapeHtml(userName);
  const initials = userName
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase() || 'U';
  const role = escapeHtml(user?.role || 'Staff');
  const roleClass = String(user?.role || '').toLowerCase().replace(/[^a-z-]/g, '');
  header.classList.add('app-topbar');
  header.innerHTML = `
    <button class="icon-button sidebar-toggle" id="sidebar-toggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="app-sidebar">${icon('menu')}</button>
    <div class="topbar-title">${escapeHtml(pageTitle)}</div>
    <div class="topbar-actions">
      <div class="user-identity"><span class="user-name">${displayName}</span><span class="role-chip role-${roleClass}">${role}</span></div>
      <button type="button" id="open-password-btn" class="btn btn-ghost topbar-password">Change Password</button>
      <button type="button" id="logout-btn" class="btn btn-ghost logout-button">Log out</button>
      <div class="mobile-user-menu">
        <button type="button" class="icon-button user-menu-toggle" id="user-menu-toggle" aria-label="Open user menu" aria-expanded="false" aria-controls="user-menu-panel">
          <span aria-hidden="true">${escapeHtml(initials)}</span>
        </button>
        <div id="user-menu-panel" class="user-menu-panel hidden" aria-label="User menu">
          <div class="user-menu-summary">
            <span class="user-menu-name">${displayName}</span>
            <span class="role-chip role-${roleClass}">${role}</span>
          </div>
          <button type="button" id="mobile-open-password-btn" class="user-menu-action">Change Password</button>
          <button type="button" id="mobile-logout-btn" class="user-menu-action">Log out</button>
        </div>
      </div>
    </div>`;

  const sidebar = document.createElement('aside');
  sidebar.className = 'app-sidebar';
  sidebar.id = 'app-sidebar';
  sidebar.setAttribute('aria-label', 'Main navigation');
  sidebar.innerHTML = `
    <a class="brand" href="../dashboard/dashboard.html" aria-label="Hospital Management System dashboard">
      <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true" focusable="false"><rect width="40" height="40" rx="12" fill="currentColor"/><path d="M17 8h6v9h9v6h-9v9h-6v-9H8v-6h9z" fill="#fff"/></svg>
      <span class="brand-text"><span class="brand-main">Hospital</span><span class="brand-caption">Management System</span></span>
    </a>
    <nav aria-label="Primary navigation"><ul id="nav-list" class="nav-list">
      ${navLinks.map(({ label, href, icon: name, roles, isPublic }) => {
        const roleAttribute = roles ? ` data-role="${roles}"` : '';
        const publicClass = isPublic ? ' class="nav-public-link"' : '';
        const current = href.endsWith(activePath) ? ' aria-current="page"' : '';
        return `<li${publicClass}${roleAttribute}><a href="${href}" aria-label="${label}"${current}>${icon(name)}<span>${label}</span></a></li>`;
      }).join('')}
    </ul></nav>`;
  header.after(sidebar);
  const scrim = document.createElement('button');
  scrim.type = 'button';
  scrim.className = 'sidebar-scrim';
  scrim.setAttribute('aria-label', 'Close navigation');
  sidebar.after(scrim);

  const userMenu = header.querySelector('.mobile-user-menu');
  const userMenuToggle = header.querySelector('#user-menu-toggle');
  const userMenuPanel = header.querySelector('#user-menu-panel');
  const closeUserMenu = () => {
    userMenuPanel.classList.add('hidden');
    userMenuToggle.setAttribute('aria-expanded', 'false');
    userMenuToggle.setAttribute('aria-label', 'Open user menu');
  };
  userMenuToggle.addEventListener('click', () => {
    const isOpen = userMenuToggle.getAttribute('aria-expanded') === 'true';
    userMenuPanel.classList.toggle('hidden', isOpen);
    userMenuToggle.setAttribute('aria-expanded', String(!isOpen));
    userMenuToggle.setAttribute('aria-label', isOpen ? 'Open user menu' : 'Close user menu');
  });
  document.addEventListener('click', (event) => {
    if (!userMenu.contains(event.target)) closeUserMenu();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && userMenuToggle.getAttribute('aria-expanded') === 'true') {
      closeUserMenu();
      userMenuToggle.focus();
    }
  });
  userMenuPanel.querySelectorAll('button').forEach((button) => {
    button.addEventListener('click', closeUserMenu);
  });

  const toggle = header.querySelector('#sidebar-toggle');
  const closeSidebar = () => {
    document.body.classList.remove('sidebar-open');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.setAttribute('aria-label', 'Open navigation');
  };
  toggle.addEventListener('click', () => {
    const open = document.body.classList.toggle('sidebar-open');
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
      closeSidebar();
      toggle.focus();
    }
  });
  scrim.addEventListener('click', closeSidebar);
  sidebar.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeSidebar));

  const passwordButton = header.querySelector('#open-password-btn');
  const mobilePasswordButton = header.querySelector('#mobile-open-password-btn');
  if (activePath !== 'dashboard.html') {
    [passwordButton, mobilePasswordButton].forEach((button) => {
      button.addEventListener('click', () => {
        window.location.href = '../dashboard/dashboard.html#change-password';
      });
    });
  }
}

export function applyRoleVisibility(role) {
  document.querySelectorAll('[data-role]').forEach((el) => {
    const allowed = el.getAttribute('data-role').split(',').map((s) => s.trim());
    if (role && allowed.includes(role)) {
      if (!el.hasAttribute('data-dialog') || el.hasAttribute('data-dialog-open')) {
        el.classList.remove('hidden');
      }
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
    renderAuthenticatedShell(document.querySelector('.app-header'), user);
    applyRoleVisibility(user?.role);

    const logout = async () => {
      try {
        await apiPost('/auth/logout.php', {});
      } finally {
        setCsrfToken('');
        window.location.href = '../auth/login.html';
      }
    };
    [document.getElementById('logout-btn'), document.getElementById('mobile-logout-btn')]
      .filter(Boolean)
      .forEach((button) => button.addEventListener('click', logout));

    return user;
  } catch (err) {
    if (err.status === 403) {
      setBanner(bannerEl, err.message || 'Access forbidden.', 'error');
    }
    return null;
  }
}
