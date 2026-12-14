/**
 * Vue drops a space that is the first or last thing inside a <template>
 * (its "condense" whitespace rule), so the words around it run together:
 * "Google was asked 56m ago.Check Now" on heera.it, 12-14. A space there
 * must be written as {{ ' ' }} or moved into the words.
 *
 * Reads every .vue under resources/admin and lists each such space.
 *
 * Run: npm run test:js
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from '@vue/compiler-sfc';
import { baseParse } from '@vue/compiler-core';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '../../resources/admin');

function vueFiles(dir) {
  return readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
    const p = resolve(dir, e.name);
    if (e.isDirectory()) return vueFiles(p);
    return e.name.endsWith('.vue') ? [p] : [];
  });
}

// A space with no line break, sitting first or last inside a <template>
// that also holds something else: meant as a gap, and condensed away. The
// parser has already dropped it, so the gap is read from the source between
// the tags and the first and last child.
function dropped(src, node, out) {
  const kids = node.children || [];
  if (node.type === 1 && node.tag === 'template' && kids.length && node.loc.source.endsWith('</template>')) {
    const afterProps = node.props.length ? node.props[node.props.length - 1].loc.end.offset : node.loc.start.offset + '<template'.length;
    const open = src.indexOf('>', afterProps) + 1;
    const close = node.loc.end.offset - '</template>'.length;
    const head = src.slice(open, kids[0].loc.start.offset);
    const tail = src.slice(kids[kids.length - 1].loc.end.offset, close);
    for (const gap of [head, tail]) {
      if (/^[ \t]+$/.test(gap)) out.push(node.loc.start.line);
    }
  }
  for (const k of kids) dropped(src, k, out);
  for (const b of node.branches || []) dropped(src, b, out);
  return out;
}

test('no space is lost at the edge of a <template>', () => {
  const found = [];
  for (const file of vueFiles(root)) {
    const { descriptor } = parse(readFileSync(file, 'utf8'), { filename: file });
    if (!descriptor.template) continue;
    const src = descriptor.template.content;
    const ast = baseParse(src, { whitespace: 'preserve' });
    const offset = descriptor.template.loc.start.line - 1;
    for (const line of dropped(src, ast, [])) found.push(`${relative(root, file)}:${line + offset}`);
  }
  assert.deepEqual(found, []);
});
