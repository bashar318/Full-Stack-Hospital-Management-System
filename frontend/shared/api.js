// Sends same-origin API requests and centralizes response and CSRF handling.
import { API_BASE } from './config.js';

let currentCsrfToken = '';

export function setCsrfToken(token) {
  currentCsrfToken = token || '';
}

export function getCsrfToken() {
  return currentCsrfToken;
}

function buildUrl(path, params = null) {
  const cleanPath = path.startsWith('/') ? path : `/${path}`;
  const url = new URL(`${API_BASE}${cleanPath}`, window.location.href);
  if (params && typeof params === 'object') {
    Object.entries(params).forEach(([key, val]) => {
      if (val !== undefined && val !== null && String(val).trim() !== '') {
        url.searchParams.set(key, String(val));
      }
    });
  }
  return url.toString();
}

async function parseResponse(response, includeMeta = false) {
  const text = await response.text();
  let payload = null;
  try {
    payload = text ? JSON.parse(text) : null;
  } catch {
    payload = { success: false, message: 'Invalid server response format.' };
  }

  if (response.status === 401 && !response.url.endsWith('/auth/login.php')) {
    window.location.href = '../auth/login.html';
    throw new Error('Authentication required.');
  }

  if (!response.ok || (payload && payload.success === false)) {
    const err = new Error(
      (payload && payload.message) || `Request failed (${response.status})`
    );
    err.status = response.status;
    err.errors = (payload && payload.errors) || {};
    throw err;
  }

  if (includeMeta) {
    return {
      data: payload ? payload.data : null,
      meta: payload ? payload.meta : null
    };
  }
  return payload ? payload.data : null;
}

export async function apiGet(path, params = null) {
  const res = await fetch(buildUrl(path, params), {
    method: 'GET',
    credentials: 'same-origin',
    headers: { Accept: 'application/json' }
  });
  return parseResponse(res);
}

export async function apiGetPage(path, params = null) {
  const res = await fetch(buildUrl(path, params), {
    method: 'GET',
    credentials: 'same-origin',
    headers: { Accept: 'application/json' }
  });
  return parseResponse(res, true);
}

export async function apiPost(path, body = {}) {
  const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json'
  };
  if (currentCsrfToken) {
    headers['X-CSRF-Token'] = currentCsrfToken;
  }

  const res = await fetch(buildUrl(path), {
    method: 'POST',
    credentials: 'same-origin',
    headers,
    body: JSON.stringify(body)
  });
  return parseResponse(res);
}