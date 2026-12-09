// Provides shared input validators, password policy checks, and debounce behavior.
const textEncoder = new TextEncoder();

export function utf8ByteLength(str) {
  return textEncoder.encode(String(str ?? '')).length;
}

export function isNonEmpty(val) {
  return String(val ?? '').trim().length > 0;
}

export function isValidEmail(val) {
  const s = String(val ?? '').trim();
  if (!s) return false;
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(s);
}

export function isValidPhone(val) {
  const s = String(val ?? '').trim();
  if (!s) return true; // optional unless required
  return /^[0-9+\-\s]{6,25}$/.test(s);
}

export function isValidPastOrTodayDate(dateStr) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(String(dateStr ?? ''))) return false;
  const d = new Date(`${dateStr}T00:00:00`);
  if (Number.isNaN(d.getTime())) return false;
  const today = new Date();
  today.setHours(23, 59, 59, 999);
  return d <= today;
}

export function validatePasswordPolicy(password) {
  const pw = String(password ?? '');
  const bytes = utf8ByteLength(pw);
  if (pw.length < 8 || bytes < 8) {
    return 'Password must be at least 8 characters long.';
  }
  if (bytes > 72) {
    return 'Password must not exceed 72 bytes.';
  }
  if (!/[A-Za-z]/.test(pw) || !/[0-9]/.test(pw)) {
    return 'Password must include at least one letter and one digit.';
  }
  return '';
}

export function debounce(fn, delayMs = 300) {
  let timer = null;
  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => fn(...args), delayMs);
  };
}