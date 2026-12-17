import { escapeHtml } from '../workflows.js';

let catalogPromise = null;

function catalog() {
  if (!catalogPromise) {
    catalogPromise = fetch('js/nodes-catalog.json').then((r) => r.json());
  }
  return catalogPromise;
}

export async function renderPalette(container, onAdd) {
  const data = await catalog();
  const groups = {};
  for (const n of data.nodes) {
    const cat = (n.categories && n.categories[0]) || 'Other';
    groups[cat] = groups[cat] || [];
    groups[cat].push(n);
  }
  const cats = Object.keys(groups).sort();
  container.innerHTML = `
    <input type="text" id="palette-search" placeholder="Search nodes...">
    <div class="palette-list"></div>`;
  const list = container.querySelector('.palette-list');
  const draw = (filter = '') => {
    const f = filter.toLowerCase();
    list.innerHTML = cats.map((cat) => {
      const items = groups[cat].filter((n) => !f || n.displayName.toLowerCase().includes(f) || n.type.includes(f));
      if (!items.length) return '';
      return `<div class="palette-cat">${escapeHtml(cat)}</div>` + items.map((n) => `
        <div class="palette-item" data-type="${escapeHtml(n.type)}" title="${escapeHtml(n.description || '')}">
          ${escapeHtml(n.displayName)} <small>${escapeHtml(n.type)}</small>
        </div>`).join('');
    }).join('');
    list.querySelectorAll('.palette-item').forEach((el) => {
      el.addEventListener('click', () => onAdd(el.dataset.type));
    });
  };
  draw();
  container.querySelector('#palette-search').addEventListener('input', (e) => draw(e.target.value));
}
