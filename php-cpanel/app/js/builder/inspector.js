import { escapeHtml } from '../workflows.js';

export function renderInspector(container, node, catalogByType, onChange, onDelete) {
  if (!node) {
    container.innerHTML = '<p class="muted">Select a node to edit its parameters.</p>';
    return;
  }
  const meta = catalogByType[node.type] || {};
  const params = node.parameters || {};
  const rows = Object.entries(params).map(([k, v]) => `
    <div class="param-row">
      <input data-key="${escapeHtml(k)}" value="${escapeHtml(k)}" title="key">
      <input data-val="${escapeHtml(k)}" value="${escapeHtml(typeof v === 'string' ? v : JSON.stringify(v))}" title="value (JSON or text; use {{ }} for expressions)">
      <button type="button" data-rm="${escapeHtml(k)}">&times;</button>
    </div>`).join('');

  container.innerHTML = `
    <h2>Node</h2>
    <label>Name</label>
    <input type="text" id="insp-name" value="${escapeHtml(node.name)}">
    <label>Type</label>
    <p class="muted">${escapeHtml(meta.displayName || node.type)}<br>${escapeHtml(node.type)}</p>
    <label>Parameters</label>
    <div id="insp-params">${rows || '<p class="muted">No parameters.</p>'}</div>
    <div class="param-row">
      <input id="insp-new-key" placeholder="new key">
      <button type="button" id="insp-add">+ Add</button>
    </div>
    <p><button type="button" id="insp-delete" class="secondary">Delete node</button></p>`;

  container.querySelector('#insp-name').addEventListener('change', (e) => {
    node.name = e.target.value.trim() || node.name;
    onChange();
  });

  container.querySelectorAll('[data-val]').forEach((input) => {
    input.addEventListener('change', () => {
      const key = input.dataset.val;
      let v = input.value;
      if (v !== '' && (v.startsWith('{') || v.startsWith('['))) {
        try { v = JSON.parse(v); } catch { /* keep string */ }
      }
      node.parameters[key] = v;
      onChange();
    });
  });
  container.querySelectorAll('[data-key]').forEach((input) => {
    input.addEventListener('change', () => {
      const oldKey = input.dataset.key;
      const newKey = input.value.trim();
      if (newKey && newKey !== oldKey) {
        node.parameters[newKey] = node.parameters[oldKey];
        delete node.parameters[oldKey];
        onChange();
        renderInspector(container, node, catalogByType, onChange, onDelete);
      }
    });
  });
  container.querySelectorAll('[data-rm]').forEach((btn) => {
    btn.addEventListener('click', () => {
      delete node.parameters[btn.dataset.rm];
      onChange();
      renderInspector(container, node, catalogByType, onChange, onDelete);
    });
  });
  container.querySelector('#insp-add').addEventListener('click', () => {
    const key = container.querySelector('#insp-new-key').value.trim();
    if (key && !(key in node.parameters)) {
      node.parameters[key] = '';
      onChange();
      renderInspector(container, node, catalogByType, onChange, onDelete);
    }
  });
  container.querySelector('#insp-delete').addEventListener('click', () => onDelete(node.name));
}
