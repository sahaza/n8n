import { api } from './api.js';
import { escapeHtml } from './workflows.js';

export async function showExecutions(app, workflowId) {
  const { executions } = await api('executions', { query: { workflow_id: workflowId } });
  const rows = executions.map((e) => `
    <tr>
      <td><a href="#/execution/${e.id}">#${e.id}</a></td>
      <td><span class="badge ${e.status}">${e.status}</span></td>
      <td class="muted">${e.mode}</td>
      <td class="muted">${e.started_at}</td>
      <td class="muted">${e.finished_at || ''}</td>
      <td class="muted">${escapeHtml(e.error || '')}</td>
    </tr>`).join('');
  app.innerHTML = `
    <h1>Executions</h1>
    <p><a class="btn secondary" href="#/workflow/${workflowId}">&larr; Back to workflow</a></p>
    <table class="list">
      <tr><th>ID</th><th>Status</th><th>Mode</th><th>Started</th><th>Finished</th><th>Error</th></tr>
      ${rows || '<tr><td colspan="6" class="muted">No executions yet.</td></tr>'}
    </table>`;
}

export async function showExecution(app, id) {
  const { execution, nodes } = await api('execution', { query: { id } });
  const rows = nodes.map((n) => `
    <details>
      <summary><span class="badge ${n.status}">${n.status}</span> ${escapeHtml(n.node_name)}
        <span class="muted">${escapeHtml(n.error || '')}</span></summary>
      <p class="muted">Input</p><div class="detail-json">${escapeHtml(n.json_in || '[]')}</div>
      <p class="muted">Output</p><div class="detail-json">${escapeHtml(n.json_out || '[]')}</div>
    </details>`).join('');
  app.innerHTML = `
    <h1>Execution #${execution.id}</h1>
    <p class="muted">Workflow #${execution.workflow_id} &middot; <span class="badge ${execution.status}">${execution.status}</span>
      &middot; ${execution.mode} &middot; ${execution.started_at}</p>
    <p><a class="btn secondary" href="#/executions/${execution.workflow_id}">&larr; Back</a></p>
    ${rows || '<p class="muted">No node data.</p>'}`;
}
