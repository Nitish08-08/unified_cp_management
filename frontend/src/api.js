const API_BASE = '/api';

export async function apiFetch(path, options = {}) {
  const token = localStorage.getItem('cp_token');
  const headers = {
    'Content-Type': 'application/json',
    ...(options.headers || {}),
  };
  if (token) {
    headers['Authorization'] = `Token ${token}`;
  }

  const resp = await fetch(`${API_BASE}${path}`, {
    ...options,
    headers,
  });

  const data = await resp.json().catch(() => ({}));
  if (!resp.ok) {
    throw new Error(data.error || data.detail || `Request failed (${resp.status})`);
  }
  return data;
}
