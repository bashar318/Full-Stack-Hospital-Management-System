export function escapeHtml(value) {
  return String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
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

export function showToast(message, durationMs = 3500) {
  const container = getToastContainer();
  const toast = document.createElement('div');
  toast.className = 'toast';
  toast.textContent = message;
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
  containerEl.textContent = message;
  containerEl.className = `banner ${type === 'success' ? 'banner-success' : 'banner-error'}`;
}

export function setLoading(targetEl, isLoading, label = 'Loading...') {
  if (!targetEl) return;
  targetEl.innerHTML = '';
  if (!isLoading) {
    targetEl.classList.add('hidden');
    return;
  }
  targetEl.classList.remove('hidden');
  const spinner = document.createElement('span');
  spinner.className = 'spinner';
  spinner.setAttribute('aria-hidden', 'true');

  const text = document.createElement('span');
  text.textContent = ` ${label}`;

  targetEl.appendChild(spinner);
  targetEl.appendChild(text);
}

export function confirmAction(message) {
  return window.confirm(message);
}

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
      errEl.textContent = String(msg);
    }
  });
}

function startBrandTypewriter() {
  document.querySelectorAll('.typewriter-system').forEach((element) => {
    if (element.dataset.typewriterStarted === 'true') return;

    const text = (element.dataset.typewriterText || element.textContent || 'management system').trim();
    element.dataset.typewriterText = text;
    element.dataset.typewriterStarted = 'true';

    let index = 0;
    let deleting = false;
    element.textContent = '';

    const typeNext = () => {
      if (!deleting) {
        index++;
        element.textContent = text.slice(0, index);

        if (index === text.length) {
          deleting = true;
          window.setTimeout(typeNext, 2200);
          return;
        }
      } else {
        index--;
        element.textContent = text.slice(0, index);

        if (index === 0) {
          deleting = false;
          window.setTimeout(typeNext, 500);
          return;
        }
      }

      window.setTimeout(typeNext, deleting ? 38 : 82);
    };

    window.setTimeout(typeNext, 350);
  });
}

// Follow cursor smoothly spotlight
if (typeof window !== 'undefined' && typeof document !== 'undefined') {
  let rafId = null;
  let dotX = 0;
  let dotY = 0;

  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.querySelectorAll('.typewriter-system').forEach((element) => {
      element.textContent = element.dataset.typewriterText || element.textContent || 'management system';
    });
  } else {
    startBrandTypewriter();
  }

  window.addEventListener('pointermove', (e) => {
    if (rafId) return;
    rafId = window.requestAnimationFrame(() => {
      document.documentElement.style.setProperty('--mouse-x', `${e.clientX}px`);
      document.documentElement.style.setProperty('--mouse-y', `${e.clientY}px`);

      dotX += (e.movementX || 0) * 0.34;
      dotY += (e.movementY || 0) * 0.34;
      dotX = Math.max(-18, Math.min(18, dotX));
      dotY = Math.max(-18, Math.min(18, dotY));
      document.documentElement.style.setProperty('--dot-x', `${dotX.toFixed(1)}px`);
      document.documentElement.style.setProperty('--dot-y', `${dotY.toFixed(1)}px`);

      rafId = null;
    });
  }, { passive: true });

  document.querySelectorAll('.brand').forEach((brand) => {
    brand.addEventListener('pointermove', (e) => {
      const rect = brand.getBoundingClientRect();
      const x = e.clientX - (rect.left + rect.width / 2);
      const y = e.clientY - (rect.top + rect.height / 2);
      const moveX = Math.max(-5, Math.min(5, x * 0.09));
      const moveY = Math.max(-4, Math.min(4, y * 0.12));
      const tilt = Math.max(-8, Math.min(8, x * 0.12));
      brand.style.setProperty('--logo-x', `${moveX.toFixed(1)}px`);
      brand.style.setProperty('--logo-y', `${moveY.toFixed(1)}px`);
      brand.style.setProperty('--logo-tilt', `${tilt.toFixed(1)}deg`);
    }, { passive: true });

    brand.addEventListener('pointerleave', () => {
      brand.style.setProperty('--logo-x', '0px');
      brand.style.setProperty('--logo-y', '0px');
      brand.style.setProperty('--logo-tilt', '0deg');
    });
  });
}