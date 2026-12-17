import { readdirSync, readFileSync, statSync, writeFileSync, existsSync } from 'node:fs';
import { join, dirname, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const repoRoot = join(here, '..', '..');
const nodesBase = join(repoRoot, 'packages', 'nodes-base', 'nodes');
const outFile = join(here, '..', 'app', 'js', 'nodes-catalog.json');

function walk(dir) {
  const out = [];
  for (const entry of readdirSync(dir)) {
    const full = join(dir, entry);
    if (statSync(full).isDirectory()) out.push(...walk(full));
    else out.push(full);
  }
  return out;
}

function unquote(s) {
  return s.replace(/\\'/g, "'").replace(/\\"/g, '"').replace(/\\\\/g, '\\');
}

function extractField(src, field, { multiline = false } = {}) {
  const flags = multiline ? 'gs' : 'g';
  const re = new RegExp(field + "\\s*:\\s*'((?:[^'\\\\]|\\\\.)*)'", flags);
  const m = re.exec(src);
  if (m) return unquote(m[1]);
  const re2 = new RegExp(field + '\\s*:\\s*"((?:[^"\\\\]|\\\\.)*)"', flags);
  const m2 = re2.exec(src);
  return m2 ? unquote(m2[1]) : null;
}

function extractList(src, field) {
  const m = new RegExp(field + '\\s*:\\s*\\[([^\\]]*)\\]').exec(src);
  if (!m) return [];
  return [...m[1].matchAll(/'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)"|(\d+(?:\.\d+)?)/g)]
    .map((x) => x[1] ?? x[2] ?? x[3]);
}

function describeNodeFile(file, typeName) {
  const src = readFileSync(file, 'utf8');
  const name = extractField(src, 'name');
  if (name && name !== typeName) return null;
  return {
    displayName: extractField(src, 'displayName'),
    name,
    description: extractField(src, 'description', { multiline: true }),
    icon: extractField(src, 'icon'),
    group: extractList(src, 'group'),
    version: extractList(src, 'version'),
  };
}

const allFiles = walk(nodesBase);
const jsonFiles = allFiles.filter((f) => f.endsWith('.node.json'));
const tsFiles = allFiles.filter((f) => f.endsWith('.node.ts'));

const catalog = new Map();

for (const jf of jsonFiles) {
  let meta;
  try {
    meta = JSON.parse(readFileSync(jf, 'utf8'));
  } catch {
    continue;
  }
  const type = meta.node;
  if (!type || catalog.has(type)) continue;
  const shortName = type.split('.').pop();
  const dir = dirname(jf);
  const candidates = tsFiles.filter((f) => f.startsWith(dir + '/'));
  candidates.sort((a, b) => {
    const va = (a.match(/V(\d+)/)?.[1] ?? '0');
    const vb = (b.match(/V(\d+)/)?.[1] ?? '0');
    return Number(vb) - Number(va);
  });
  let desc = null;
  for (const c of candidates) {
    desc = describeNodeFile(c, shortName);
    if (desc) break;
  }
  const docs = meta.resources?.primaryDocumentation?.[0]?.url ?? null;
  catalog.set(type, {
    type,
    displayName: desc?.displayName ?? meta.alias?.[0] ?? shortName,
    name: desc?.name ?? shortName,
    description: desc?.description ?? null,
    icon: desc?.icon ?? null,
    group: desc?.group?.length ? desc.group : [],
    version: desc?.version ?? [meta.nodeVersion ?? '1'],
    categories: meta.categories ?? [],
    subcategories: meta.subcategories ?? [],
    docs,
    source: relative(repoRoot, jf),
  });
}

const nodes = [...catalog.values()].sort((a, b) =>
  a.displayName.localeCompare(b.displayName)
);

const out = {
  generatedAt: new Date().toISOString(),
  source: 'packages/nodes-base (n8n codebase)',
  count: nodes.length,
  nodes,
};

writeFileSync(outFile, JSON.stringify(out));
console.log(`Wrote ${nodes.length} nodes to ${relative(repoRoot, outFile)}`);
