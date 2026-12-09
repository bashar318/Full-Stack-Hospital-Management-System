// Provides reusable DOM UI elements and behaviors such as dialogs, banners, and toasts.
export function escapeHtml(value) {
  return String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
}

const tableActionIconPaths = {
  edit: 'M15.5 5.5l3 3M5 19l4-.8L20 7.2a2.1 2.1 0 0 0-3-3L6 15.9 5 19z',
  delete: 'M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5'
};

export function setTableActionIcon(button, name) {
  const pathData = tableActionIconPaths[name];
  if (!pathData) throw new Error(`Unknown table action icon: ${name}`);

  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');
  const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
  path.setAttribute('d', pathData);
  svg.appendChild(path);
  button.replaceChildren(svg);
}

function getToastContainer() {
  let el = document.getElementById('toast-container');
  if (!el) {
    el = document.createElement('div');
    el.id = 'toast-container';
    el.className = 'toast-region';
    el.setAttribute('aria-live', 'polite');
    document.body.appendChild(el);
  }
  return el;
}

export function showToast(message, durationMs = 3500, type = 'success') {
  const container = getToastContainer();
  const toast = document.createElement('div');
  toast.className = `toast toast-${type}`;
  toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
  const icon = document.createElement('span');
  icon.className = 'toast-icon';
  icon.setAttribute('aria-hidden', 'true');
  icon.textContent = type === 'error' ? '!' : type === 'info' ? 'i' : '✓';
  const text = document.createElement('span');
  text.textContent = message;
  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'toast-close';
  close.setAttribute('aria-label', 'Dismiss notification');
  close.textContent = '×';
  close.addEventListener('click', () => toast.remove());
  toast.append(icon, text, close);
  container.appendChild(toast);

  setTimeout(() => {
    toast.remove();
  }, durationMs);
}

export function setBanner(containerEl, message, type = 'error') {
  if (!containerEl) return;
  if (!message) {
    containerEl.textContent = '';
    containerEl.className = 'banner hidden';
    return;
  }
  containerEl.setAttribute('role', type === 'error' ? 'alert' : 'status');
  containerEl.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');
  const icon = document.createElement('span');
  icon.className = 'banner-icon';
  icon.setAttribute('aria-hidden', 'true');
  icon.textContent = type === 'success' ? '✓' : type === 'info' ? 'i' : '!';
  const text = document.createElement('span');
  text.textContent = message;
  containerEl.replaceChildren(icon, text);
  const bannerType = type === 'success' ? 'banner-success' : type === 'info' ? 'banner-info' : 'banner-error';
  containerEl.className = `banner ${bannerType}`;
}

export function setLoading(targetEl, isLoading, label = 'Loading...') {
  if (!targetEl) return;
  targetEl.innerHTML = '';
  if (!isLoading) {
    targetEl.classList.add('hidden');
    return;
  }
  targetEl.classList.remove('hidden');
  if (targetEl.classList.contains('weather-loading')) {
    const status = document.createElement('span');
    status.className = 'weather-loading-status';
    status.setAttribute('role', 'status');
    const spinner = document.createElement('span');
    spinner.className = 'spinner';
    spinner.setAttribute('aria-hidden', 'true');
    const text = document.createElement('span');
    text.textContent = label;
    status.append(spinner, text);
    targetEl.appendChild(status);
    return;
  }
  const skeleton = document.createElement('div');
  skeleton.className = 'loading-skeleton';
  skeleton.setAttribute('role', 'status');
  skeleton.setAttribute('aria-label', label);
  for (let index = 0; index < 3; index += 1) {
    const row = document.createElement('div');
    row.className = 'loading-skeleton-row';
    for (let cellIndex = 0; cellIndex < 4; cellIndex += 1) {
      const cell = document.createElement('span');
      cell.setAttribute('aria-hidden', 'true');
      row.appendChild(cell);
    }
    skeleton.appendChild(row);
  }
  targetEl.appendChild(skeleton);
}

export function confirmAction(title, consequence = 'This action cannot be undone.') {
  return new Promise((resolve) => {
    const previousFocus = document.activeElement;
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    backdrop.innerHTML = `
      <section class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-description">
        <div class="modal-symbol" aria-hidden="true">!</div>
        <h2 id="confirm-title"></h2>
        <p id="confirm-description"></p>
        <div class="modal-actions">
          <button type="button" class="btn btn-ghost" data-confirm-cancel>Cancel</button>
          <button type="button" class="btn btn-danger" data-confirm-delete>Delete</button>
        </div>
      </section>`;
    backdrop.querySelector('#confirm-title').textContent = title;
    backdrop.querySelector('#confirm-description').textContent = consequence;
    document.body.appendChild(backdrop);
    const dialog = backdrop.querySelector('[role="dialog"]');
    const cancel = backdrop.querySelector('[data-confirm-cancel]');
    const confirm = backdrop.querySelector('[data-confirm-delete]');
    const finish = (result) => {
      document.removeEventListener('keydown', onKeydown, true);
      backdrop.remove();
      if (previousFocus instanceof HTMLElement) previousFocus.focus();
      resolve(result);
    };
    const onKeydown = (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        finish(false);
      } else if (event.key === 'Tab') {
        const focusable = Array.from(dialog.querySelectorAll('button:not([disabled])'));
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    };
    cancel.addEventListener('click', () => finish(false));
    confirm.addEventListener('click', () => finish(true));
    backdrop.addEventListener('click', (event) => {
      if (event.target === backdrop) finish(false);
    });
    document.addEventListener('keydown', onKeydown, true);
    cancel.focus();
  });
}

const dialogTriggers = new WeakMap();

export function openDialog(dialog, trigger = document.activeElement) {
  if (!dialog || dialog.classList.contains('hidden')) {
    if (!dialog?.hasAttribute('data-role')) return;
    const role = document.querySelector('.user-identity .role-chip')?.textContent;
    const allowed = dialog.getAttribute('data-role').split(',').map((item) => item.trim());
    if (!allowed.includes(role)) return;
  }
  resetDialogForm(dialog);
  dialog.dispatchEvent(new CustomEvent('dialog:opening', { bubbles: true }));
  dialogTriggers.set(dialog, trigger);
  dialog.dataset.dialogOpen = 'true';
  dialog.classList.remove('hidden');
  if (!dialog.querySelector('[data-close-dialog]')) {
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'icon-button modal-close';
    close.dataset.closeDialog = '';
    close.setAttribute('aria-label', 'Close dialog');
    close.textContent = '×';
    dialog.prepend(close);
  }
  const firstInput = dialog.querySelector('input:not([type="hidden"]), select, textarea, button:not([data-close-dialog])');
  (firstInput || dialog).focus();
}

function resetDialogForm(dialog) {
  if (!dialog?.classList.contains('form-modal')) return;
  dialog.querySelectorAll('form').forEach((form) => {
    form.reset();
    form.querySelectorAll('input[type="hidden"]').forEach((input) => {
      if (input.name.toLowerCase() === 'id' || /(?:^|[-_])id$/i.test(input.id)) {
        input.value = '';
      }
    });
    clearFieldErrors(form);
  });
}

export function closeDialog(dialog) {
  if (!dialog) return;
  if (dialog.id === 'change-password-section') {
    dialog.querySelector('#cancel-password-btn')?.click();
    return;
  }
  dialog.classList.add('hidden');
  delete dialog.dataset.dialogOpen;
  resetDialogForm(dialog);
  dialog.dispatchEvent(new CustomEvent('dialog:closed', { bubbles: true }));
  const trigger = dialogTriggers.get(dialog);
  if (trigger instanceof HTMLElement && trigger.isConnected) trigger.focus();
}

const dialogsBeforeClick = new WeakMap();

document.addEventListener('click', (event) => {
  const dialog = document.querySelector('.form-modal[data-dialog-open="true"]');
  if (dialog) dialogsBeforeClick.set(event, dialog);
}, true);

document.addEventListener('click', (event) => {
  const openButton = event.target.closest('[data-open-form]');
  if (openButton) {
    openDialog(document.querySelector(openButton.dataset.openForm), openButton);
    return;
  }
  const closeButton = event.target.closest('[data-close-dialog]');
  if (closeButton) {
    closeDialog(closeButton.closest('[role="dialog"]'));
    return;
  }
  const openDialogEl = dialogsBeforeClick.get(event);
  if (openDialogEl && !openDialogEl.contains(event.target)) closeDialog(openDialogEl);
});

document.querySelectorAll('.form-modal').forEach((dialog) => {
  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'icon-button modal-close';
  close.dataset.closeDialog = '';
  close.setAttribute('aria-label', 'Close dialog');
  close.textContent = '×';
  dialog.prepend(close);
});

document.addEventListener('keydown', (event) => {
  const dialog = Array.from(document.querySelectorAll('[role="dialog"]:not(.hidden)'))
    .find((item) => item.classList.contains('modal-backdrop') || item.hasAttribute('data-dialog-open') || item.id === 'change-password-section');
  if (!dialog) return;
  if (event.key === 'Escape') {
    event.preventDefault();
    closeDialog(dialog);
    return;
  }
  if (event.key !== 'Tab') return;
  const focusable = Array.from(dialog.querySelectorAll('button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), a[href]'));
  if (!focusable.length) return;
  const first = focusable[0];
  const last = focusable[focusable.length - 1];
  const activeIsInside = dialog.contains(document.activeElement);
  if (event.shiftKey && (!activeIsInside || document.activeElement === first)) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && (!activeIsInside || document.activeElement === last)) {
    event.preventDefault();
    first.focus();
  }
}, true);

export function clearFieldErrors(formEl) {
  if (!formEl) return;
  formEl.querySelectorAll('.field-error').forEach((el) => {
    el.textContent = '';
  });
}

export function applyFieldErrors(formEl, errorsObj = {}) {
  clearFieldErrors(formEl);
  if (!formEl || !errorsObj) return;
  Object.entries(errorsObj).forEach(([field, msg]) => {
    const errEl = formEl.querySelector(`[data-error-for="${field}"]`);
    if (errEl) {
      errEl.setAttribute('role', 'alert');
      errEl.setAttribute('aria-live', 'assertive');
      errEl.textContent = String(msg);
    }
  });
}