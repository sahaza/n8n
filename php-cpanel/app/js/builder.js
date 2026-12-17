import { api } from './api.js';
import { escapeHtml } from './workflows.js';
import { Canvas } from './builder/canvas.js';
import { renderPalette } from './builder/palette.js';
import { renderInspector } from './builder/inspector.js';
import { renderJsonView, serialize } from './builder/jsonEditor.js';

const DEFAULT_PARAMS = {
  'n8n-nodes-base.webhook': () => ({ path: '', httpMethod: 'GET', responseMode: 'onReceived' }),
  'n8n-nodes-base.scheduleTrigger': () => ({ rule: { interval: [{ field: 'minutes', minutes: 5 }] } }),
  'n8n-nodes-base.manualTrigger': () => ({}),
  'n8n-nodes-base.set': () => ({ mode: 'manual', values: { values: [] }, options: {} }),
  'n8n-nodes-base.if': () => ({ conditions: { options: { combineOperation: 'AND' }, conditions: [] } }),
  'n8n-nodes-base.httpRequest': () => ({ method: 'GET', url: '', options: {}, credentialId: '' }),
  'n8n-nodes-base.code': () => ({ mode: 'runOnceForAllItems', code: '' }),
  'n8n-nodes-base.switch': () => ({ mode: 'rules', rules: { rules: [], options: { fallbackOutput: 'none' } } }),
  'n8n-nodes-base.mysql': () => ({ operation: 'executeQuery', query: '', table: '', credentialId: '' }),
  'n8n-nodes-base.emailSend': () => ({ from: '', to: '', subject: '', text: '', credentialId: '' }),
  'n8n-nodes-base.noOp': () => ({}),
  'n8n-nodes-base.merge': () => ({ mode: 'append' }),
};

function uid() {
  if (crypto.randomUUID) return crypto.randomUUID();
  return 'n-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
}

export async function showBuilder(app, id) {
  const { workflow } = await api('workflow.get', { query: { id } });
  const wf = {
    id: workflow.id,
    name: workflow.name,
    active: !!Number(workflow.active),
    settings: workflow.settings ? JSON.parse(workflow.settings) : {},
  };
  const state = {
    nodes: JSON.parse(workflow.nodes || '[]'),
    connections: JSON.parse(workflow.connections || '{}'),
  };
  const catalog = await fetch('js/nodes-catalog.json').then((r) => r.json());
  const byType = {};
  for (const n of catalog.nodes) byType[n.type] = n;

  app.innerHTML = `
    <div class="builder">
      <div class="toolbar">
        <a class="btn secondary" href="#/workflows">&larr; Workflows</a>
        <input type="text" id="wf-name" value="${escapeHtml(wf.name)}">
        <label><input type="checkbox" id="wf-active" ${wf.active ? 'checked' : ''}> active</label>
        <button type="button" id="wf-save">Save</button>
        <button type="button" id="wf-run">Run</button>
        <button type="button" id="wf-json" class="secondary">JSON</button>
        <a class="btn secondary" href="#/executions/${wf.id}">Executions</a>
        <span class="muted" id="wf-status"></span>
      </div>
      <div class="builder-body">
        <div class="palette" id="palette"></div>
        <div class="canvas-wrap" id="canvas-wrap">
          <svg id="canvas"></svg>
        </div>
        <div class="inspector" id="inspector"></div>
      </div>
    </div>`;

  const canvasWrap = app.querySelector('#canvas-wrap');
  const svg = app.querySelector('#canvas');
  const inspector = app.querySelector('#inspector');
  const status = app.querySelector('#wf-status');
  let mode = 'canvas';

  const canvas = new Canvas(svg, state, {
    typeLabel: (type) => (byType[type] ? byType[type].displayName : type),
    onSelect: (name) => {
      const node = state.nodes.find((n) => n.name === name) || null;
      renderInspector(inspector, node, byType, onChange, (n) => canvas.deleteNode(n));
    },
    onChange,
  });

  function onChange() {
    status.textContent = 'unsaved changes';
    canvas.render();
  }

  function addNode(type) {
    const meta = byType[type];
    const base = (meta && meta.name) || type.split('.').pop();
    let name = base;
    let i = 2;
    while (state.nodes.some((n) => n.name === name)) {
      name = base + i;
      i++;
    }
    const node = {
      id: uid(),
      name,
      type,
      typeVersion: meta && meta.version && meta.version.length ? Number(meta.version[meta.version.length - 1]) || 1 : 1,
      position: [Math.round((200 - canvas.pan.x) / canvas.scale), Math.round((120 - canvas.pan.y) / canvas.scale)],
      parameters: DEFAULT_PARAMS[type] ? DEFAULT_PARAMS[type]() : {},
    };
    if (type === 'n8n-nodes-base.webhook' && !node.parameters.path) {
      node.parameters.path = 'wh-' + node.id.slice(0, 8);
    }
    state.nodes.push(node);
    onChange();
    canvas.selected = name;
    canvas.render();
    canvas.hooks.onSelect(name);
  }

  renderPalette(app.querySelector('#palette'), addNode);
  canvas.render();
  renderInspector(inspector, null, byType, onChange, () => {});

  app.querySelector('#wf-name').addEventListener('change', (e) => {
    wf.name = e.target.value.trim() || wf.name;
    onChange();
  });
  app.querySelector('#wf-active').addEventListener('change', (e) => {
    wf.active = e.target.checked;
    onChange();
  });

  app.querySelector('#wf-save').addEventListener('click', async () => {
    status.textContent = 'saving...';
    try {
      await api('workflow.save', {
        method: 'POST',
        body: { id: wf.id, name: wf.name, active: wf.active, nodes: state.nodes, connections: state.connections, settings: wf.settings },
      });
      status.textContent = 'saved';
    } catch (e) {
      status.textContent = 'save failed: ' + e.message;
    }
  });

  app.querySelector('#wf-run').addEventListener('click', async () => {
    status.textContent = 'running...';
    try {
      const res = await api('workflow.run', { method: 'POST', body: { id: wf.id } });
      status.innerHTML = `run #${res.execution_id}: <span class="badge ${res.status}">${res.status}</span> ` +
        `<a href="#/execution/${res.execution_id}">view</a>`;
    } catch (e) {
      status.textContent = 'run failed: ' + e.message;
    }
  });

  app.querySelector('#wf-json').addEventListener('click', () => {
    if (mode === 'canvas') {
      mode = 'json';
      svg.style.display = 'none';
      const holder = document.createElement('div');
      holder.id = 'json-holder';
      holder.style.cssText = 'position:absolute;inset:0;padding:10px;display:flex;';
      canvasWrap.appendChild(holder);
      renderJsonView(holder, state, () => {
        mode = 'canvas';
        holder.remove();
        svg.style.display = '';
        canvas.render();
        onChange();
      });
    } else {
      mode = 'canvas';
      const holder = canvasWrap.querySelector('#json-holder');
      if (holder) holder.remove();
      svg.style.display = '';
      canvas.render();
    }
  });

  window.addEventListener('keydown', (e) => {
    if (e.key === 'Delete' && canvas.selected && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
      canvas.deleteNode(canvas.selected);
    }
  });
}
