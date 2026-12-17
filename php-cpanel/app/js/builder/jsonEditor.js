export function serialize(state) {
  return JSON.stringify({ nodes: state.nodes, connections: state.connections }, null, 2);
}

export function applyJson(state, text) {
  const parsed = JSON.parse(text);
  if (!Array.isArray(parsed.nodes) || typeof parsed.connections !== 'object' || parsed.connections === null) {
    throw new Error('JSON must contain "nodes" (array) and "connections" (object)');
  }
  state.nodes = parsed.nodes;
  state.connections = parsed.connections;
}

export function renderJsonView(container, state, onApply) {
  container.innerHTML = `
    <div class="json-view">
      <div>
        <button type="button" id="json-apply">Apply JSON &amp; show canvas</button>
        <span class="muted">Edit the workflow JSON (n8n format: nodes + connections), then apply.</span>
      </div>
      <textarea id="json-text" spellcheck="false">${serialize(state).replace(/</g, '&lt;')}</textarea>
      <p class="error-text" id="json-error"></p>
    </div>`;
  container.querySelector('#json-apply').addEventListener('click', () => {
    const err = container.querySelector('#json-error');
    err.textContent = '';
    try {
      applyJson(state, container.querySelector('#json-text').value);
      onApply();
    } catch (e) {
      err.textContent = e.message;
    }
  });
}
