const NODE_W = 190;
const NODE_H = 62;
const OUT_DY = 18;
const OUT_TOP = 22;

const SVGNS = 'http://www.w3.org/2000/svg';

function el(tag, attrs = {}) {
  const n = document.createElementNS(SVGNS, tag);
  for (const k of Object.keys(attrs)) n.setAttribute(k, attrs[k]);
  return n;
}

export class Canvas {
  constructor(svg, state, hooks) {
    this.svg = svg;
    this.state = state;
    this.hooks = hooks;
    this.scale = 1;
    this.pan = { x: 40, y: 40 };
    this.dragNode = null;
    this.panning = null;
    this.connecting = null;
    this.selected = null;

    this.view = el('g', {});
    this.connLayer = el('g', {});
    this.nodeLayer = el('g', {});
    this.temp = el('path', { id: 'temp-conn', visibility: 'hidden' });
    this.view.append(this.connLayer, this.nodeLayer, this.temp);
    svg.appendChild(this.view);

    svg.addEventListener('mousedown', (e) => this.onDown(e));
    window.addEventListener('mousemove', (e) => this.onMove(e));
    window.addEventListener('mouseup', (e) => this.onUp(e));
    svg.addEventListener('wheel', (e) => {
      e.preventDefault();
      const factor = e.deltaY < 0 ? 1.1 : 0.9;
      const ns = Math.min(2.5, Math.max(0.2, this.scale * factor));
      const rect = svg.getBoundingClientRect();
      const mx = e.clientX - rect.left;
      const my = e.clientY - rect.top;
      this.pan.x = mx - ((mx - this.pan.x) / this.scale) * ns;
      this.pan.y = my - ((my - this.pan.y) / this.scale) * ns;
      this.scale = ns;
      this.applyTransform();
    }, { passive: false });
  }

  applyTransform() {
    this.view.setAttribute('transform', `translate(${this.pan.x} ${this.pan.y}) scale(${this.scale})`);
  }

  toWorld(e) {
    const rect = this.svg.getBoundingClientRect();
    return {
      x: (e.clientX - rect.left - this.pan.x) / this.scale,
      y: (e.clientY - rect.top - this.pan.y) / this.scale,
    };
  }

  nodeByName(name) {
    return this.state.nodes.find((n) => n.name === name);
  }

  outPortPos(node, idx) {
    return { x: node.position[0] + NODE_W, y: node.position[1] + OUT_TOP + idx * OUT_DY };
  }

  inPortPos(node) {
    return { x: node.position[0], y: node.position[1] + NODE_H / 2 };
  }

  connPath(x1, y1, x2, y2) {
    const dx = Math.max(40, Math.abs(x2 - x1) / 2);
    return `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
  }

  render() {
    this.applyTransform();
    this.connLayer.replaceChildren();
    this.nodeLayer.replaceChildren();

    for (const [srcName, outs] of Object.entries(this.state.connections)) {
      const src = this.nodeByName(srcName);
      if (!src) continue;
      (outs.main || []).forEach((group, idx) => {
        const p1 = this.outPortPos(src, idx);
        for (const t of group) {
          const dst = this.nodeByName(t.node);
          if (!dst) continue;
          const p2 = this.inPortPos(dst);
          this.connLayer.appendChild(el('path', { class: 'conn', d: this.connPath(p1.x, p1.y, p2.x, p2.y) }));
        }
      });
    }

    for (const node of this.state.nodes) {
      const g = el('g', {
        class: 'node' + (this.selected === node.name ? ' selected' : ''),
        transform: `translate(${node.position[0]} ${node.position[1]})`,
        'data-name': node.name,
      });
      g.appendChild(el('rect', { class: 'node-rect', width: NODE_W, height: NODE_H, rx: 8 }));
      const t1 = el('text', { x: 12, y: 24 });
      t1.textContent = node.name;
      const t2 = el('text', { class: 'node-type', x: 12, y: 42 });
      t2.textContent = this.hooks.typeLabel(node.type);
      g.append(t1, t2);
      const inPort = el('circle', { class: 'port', cx: 0, cy: NODE_H / 2, r: 5, 'data-role': 'in', 'data-name': node.name });
      const outCount = Math.max(1, ((this.state.connections[node.name] || {}).main || []).length);
      const ports = [inPort];
      for (let i = 0; i < outCount; i++) {
        ports.push(el('circle', {
          class: 'port', r: 5,
          cx: NODE_W, cy: OUT_TOP + i * OUT_DY,
          'data-role': 'out', 'data-name': node.name, 'data-idx': i,
        }));
      }
      g.append(...ports);
      this.nodeLayer.appendChild(g);
    }
  }

  onDown(e) {
    const port = e.target.closest('.port');
    const nodeG = e.target.closest('.node');
    if (port && port.dataset.role === 'out') {
      const w = this.toWorld(e);
      this.connecting = { src: port.dataset.name, idx: Number(port.dataset.idx), x: w.x, y: w.y };
      return;
    }
    if (nodeG) {
      const name = nodeG.dataset.name;
      this.selected = name;
      this.hooks.onSelect(name);
      const node = this.nodeByName(name);
      const w = this.toWorld(e);
      this.dragNode = { name, dx: w.x - node.position[0], dy: w.y - node.position[1], moved: false };
      this.render();
      return;
    }
    const w = this.toWorld(e);
    this.panning = { sx: e.clientX, sy: e.clientY, px: this.pan.x, py: this.pan.y };
  }

  onMove(e) {
    const w = this.toWorld(e);
    if (this.connecting) {
      const src = this.nodeByName(this.connecting.src);
      const p1 = this.outPortPos(src, this.connecting.idx);
      this.temp.setAttribute('visibility', 'visible');
      this.temp.setAttribute('d', this.connPath(p1.x, p1.y, w.x, w.y));
      return;
    }
    if (this.dragNode) {
      const node = this.nodeByName(this.dragNode.name);
      node.position = [Math.round(w.x - this.dragNode.dx), Math.round(w.y - this.dragNode.dy)];
      this.dragNode.moved = true;
      this.render();
      return;
    }
    if (this.panning) {
      this.pan.x = this.panning.px + (e.clientX - this.panning.sx);
      this.pan.y = this.panning.py + (e.clientY - this.panning.sy);
      this.applyTransform();
    }
  }

  onUp(e) {
    if (this.connecting) {
      const port = e.target.closest ? e.target.closest('.port') : null;
      if (port && port.dataset.role === 'in') {
        const dst = port.dataset.name;
        const src = this.connecting.src;
        if (src !== dst) {
          const conns = this.state.connections;
          conns[src] = conns[src] || { main: [] };
          conns[src].main[this.connecting.idx] = conns[src].main[this.connecting.idx] || [];
          const exists = conns[src].main[this.connecting.idx].some((t) => t.node === dst);
          if (!exists) {
            conns[src].main[this.connecting.idx].push({ node: dst, type: 'main', index: 0 });
            this.hooks.onChange();
          }
        }
      }
      this.connecting = null;
      this.temp.setAttribute('visibility', 'hidden');
      this.render();
      return;
    }
    if (this.dragNode && this.dragNode.moved) {
      this.hooks.onChange();
    }
    this.dragNode = null;
    this.panning = null;
  }

  deleteNode(name) {
    this.state.nodes = this.state.nodes.filter((n) => n.name !== name);
    delete this.state.connections[name];
    for (const outs of Object.values(this.state.connections)) {
      for (const key of Object.keys(outs)) {
        outs[key] = (outs[key] || []).map((group) => group.filter((t) => t.node !== name)).filter((g) => g.length);
      }
    }
    if (this.selected === name) this.selected = null;
    this.hooks.onSelect(null);
    this.render();
    this.hooks.onChange();
  }
}

export { NODE_W, NODE_H };
