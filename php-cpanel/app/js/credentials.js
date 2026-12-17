import { api } from './api.js';
import { escapeHtml } from './workflows.js';

const TYPES = ['httpBasicAuth', 'httpHeaderAuth', 'smtp', 'mysql'];

const TYPE_FIELDS = {
  httpBasicAuth: ['user', 'password'],
  httpHeaderAuth: ['headerName', 'headerValue'],
  smtp: ['host', 'port', 'secure', 'user', 'password'],
  mysql: ['host', 'port', 'database', 'user', 'password'],
};

export async function showCredentials(app) {
  const { credentials } = await api('credentials');
  const rows = credentials.map((c) => `
    <tr>
      <td>${escapeHtml(c.name)}</td>
      <td class="muted">${escapeHtml(c.type)}</td>
      <td class="muted">${c.updated_at}</td>
      <td><button class="secondary" data-edit="${c.id}" data-name="${escapeHtml(c.name)}" data-type="${escapeHtml(c.type)}">Edit</button>
      <button class="secondary" data-del="${c.id}">Delete</button></td>
    </tr>`).join('');

  app.innerHTML = `
    <h1>Credentials</h1>
    <p class="muted">Stored encrypted (AES-256-CBC). Values are never sent back to the browser.</p>
    <table class="list">
      <tr><th>Name</th><th>Type</th><th>Updated</th><th></th></tr>
      ${rows || '<tr><td colspan="4" class="muted">No credentials yet.</td></tr>'}
    </table>
    <h2 id="cred-form-title">New credential</h2>
    <div class="login-box" style="margin:0;max-width:520px">
      <input type="hidden" id="cred-id">
      <label>Name</label><input type="text" id="cred-name">
      <label>Type</label>
      <select id="cred-type" style="width:100%;padding:8px;border:1px solid #ccc;border-radius:6px">
        ${TYPES.map((t) => `<option value="${t}">${t}</option>`).join('')}
      </select>
      <label>Data (JSON)</label>
      <textarea id="cred-data" style="width:100%;min-height:120px;font-family:ui-monospace,monospace;font-size:12px;padding:8px;border:1px solid #ccc;border-radius:6px" placeholder='{"user":"...","password":"..."}'></textarea>
      <p class="muted" id="cred-fields"></p>
      <button type="button" id="cred-save">Save credential</button>
      <p class="error-text" id="cred-error"></p>
    </div>`;

  const typeSel = app.querySelector('#cred-type');
  const updateFields = () => {
    const fields = TYPE_FIELDS[typeSel.value] || [];
    app.querySelector('#cred-fields').textContent = 'Expected fields: ' + fields.join(', ');
  };
  typeSel.addEventListener('change', updateFields);
  updateFields();

  app.querySelector('#cred-save').addEventListener('click', async () => {
    const err = app.querySelector('#cred-error');
    err.textContent = '';
    let data;
    try {
      data = JSON.parse(app.querySelector('#cred-data').value || '{}');
    } catch (e) {
      err.textContent = 'Invalid JSON: ' + e.message;
      return;
    }
    try {
      await api('credential.save', {
        method: 'POST',
        body: {
          id: Number(app.querySelector('#cred-id').value || 0),
          name: app.querySelector('#cred-name').value.trim(),
          type: typeSel.value,
          data,
        },
      });
      location.hash = '#/credentials';
      location.reload();
    } catch (e) {
      err.textContent = e.message;
    }
  });

  app.querySelectorAll('[data-del]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!confirm('Delete this credential?')) return;
      await api('credential.delete', { query: { id: btn.dataset.del } });
      location.reload();
    });
  });

  app.querySelectorAll('[data-edit]').forEach((btn) => {
    btn.addEventListener('click', () => {
      app.querySelector('#cred-id').value = btn.dataset.edit;
      app.querySelector('#cred-name').value = btn.dataset.name;
      typeSel.value = btn.dataset.type;
      app.querySelector('#cred-data').value = '{}';
      app.querySelector('#cred-form-title').textContent = 'Edit credential #' + btn.dataset.edit + ' (re-enter secret values)';
      updateFields();
      window.scrollTo(0, document.body.scrollHeight);
    });
  });
}
