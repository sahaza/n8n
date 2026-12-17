import { api } from './api.js';

export async function showWorkflows(app) {
  const { workflows } = await api('workflows');
  const rows = workflows.map((w) => `
    <tr>
      <td><a href="#/workflow/${w.id}">${escapeHtml(w.name)}</a></td>
      <td><span class="badge ${w.active ? 'active' : 'inactive'}">${w.active ? 'active' : 'inactive'}</span></td>
      <td class="muted">${w.updated_at}</td>
      <td>
        <a class="btn secondary" href="#/executions/${w.id}">Executions</a>
        <button class="secondary" data-del="${w.id}">Delete</button>
      </td>
    </tr>`).join('');

  app.innerHTML = `
    <h1>Workflows</h1>
    <p><button id="btn-new">+ New workflow</button></p>
    <table class="list">
      <tr><th>Name</th><th>Status</th><th>Updated</th><th></th></tr>
      ${rows || '<tr><td colspan="4" class="muted">No workflows yet.</td></tr>'}
    </table>`;

  document.getElementById('btn-new').addEventListener('click', async () => {
    const name = prompt('Workflow name:', 'My workflow');
    if (!name) return;
    const res = await api('workflow.save', {
      method: 'POST',
      body: { name, active: false, nodes: [], connections: {} },
    });
    location.hash = '#/workflow/' + res.id;
  });

  app.querySelectorAll('[data-del]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!confirm('Delete this workflow and its executions?')) return;
      await api('workflow.delete', { query: { id: btn.dataset.del } });
      location.hash = '#/workflows';
      location.reload();
    });
  });
}

export function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[c]));
}
