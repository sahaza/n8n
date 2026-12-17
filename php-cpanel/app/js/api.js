export async function api(route, opts = {}) {
  const { method = 'GET', body, query } = opts;
  let url = '../api.php?route=' + encodeURIComponent(route);
  if (query) {
    for (const k of Object.keys(query)) {
      url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(query[k]);
    }
  }
  const res = await fetch(url, {
    method,
    headers: body !== undefined ? { 'Content-Type': 'application/json' } : undefined,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    throw new Error(data.error || ('HTTP ' + res.status));
  }
  return data;
}
