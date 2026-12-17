/*!
 * DXF → draw.io Konverter (aus "DWG zu draw.io")
 * Used by RIICT Intranet for the DWG/DXF preview and the import into draw.io.
 * Globale API: window.Dxf2Drawio.convert(dxf, optionen)
 */
// DXF -> draw.io converter core (no dependencies)
// Works in browser and node.
(function (root) {
  'use strict';

  // ---------- ACI colours ----------
  const ACI = (() => {
    const t = new Array(256).fill('#000000');
    const base = { 1: '#FF0000', 2: '#FFFF00', 3: '#00FF00', 4: '#00FFFF', 5: '#0000FF', 6: '#FF00FF', 7: '#000000', 8: '#808080', 9: '#C0C0C0' };
    Object.keys(base).forEach(k => (t[k] = base[k]));
    const vals = [255, 204, 153, 127, 76];
    const hex = n => Math.round(n).toString(16).padStart(2, '0');
    for (let i = 10; i <= 249; i++) {
      const hue = Math.floor((i - 10) / 10) * 15;
      const sub = i % 10;
      const v = vals[Math.floor(sub / 2)];
      const s = sub % 2 === 0 ? 1 : 0.5;
      const c = v * s, x = c * (1 - Math.abs(((hue / 60) % 2) - 1)), m = v - c;
      let r, g, b;
      if (hue < 60) [r, g, b] = [c, x, 0];
      else if (hue < 120) [r, g, b] = [x, c, 0];
      else if (hue < 180) [r, g, b] = [0, c, x];
      else if (hue < 240) [r, g, b] = [0, x, c];
      else if (hue < 300) [r, g, b] = [x, 0, c];
      else [r, g, b] = [c, 0, x];
      t[i] = '#' + hex(r + m) + hex(g + m) + hex(b + m);
    }
    ['#333333', '#505050', '#696969', '#828282', '#BEBEBE', '#000000'].forEach((c, k) => (t[250 + k] = c));
    return t;
  })();

  // ---------- low level DXF reading ----------
  function decode(buf) {
    if (typeof buf === 'string') return buf;
    const bytes = buf instanceof Uint8Array ? buf : new Uint8Array(buf);
    const head = String.fromCharCode.apply(null, bytes.subarray(0, 22));
    if (head.startsWith('AutoCAD Binary DXF')) throw new Error('Binary DXF files are not supported. Please save as ASCII DXF.');
    try { return new TextDecoder('utf-8', { fatal: true }).decode(bytes); }
    catch (e) { return new TextDecoder('windows-1252').decode(bytes); }
  }

  function readPairs(text) {
    const lines = text.split(/\r\n|\n|\r/);
    const pairs = [];
    for (let i = 0; i + 1 < lines.length; i += 2) {
      const code = parseInt(lines[i].trim(), 10);
      if (isNaN(code)) { i -= 1; continue; } // resync
      let v = lines[i + 1];
      if (!(code === 1 || code === 3)) v = v.trim();
      pairs.push([code, v]);
    }
    return pairs;
  }

  class Rec {
    constructor(type) { this.type = type; this.p = []; }
    first(code) { for (const q of this.p) if (q[0] === code) return q[1]; return undefined; }
    num(code, def = 0) { const v = this.first(code); const n = v === undefined ? NaN : parseFloat(v); return isNaN(n) ? def : n; }
    str(code, def = '') { const v = this.first(code); return v === undefined ? def : v; }
    all(code) { return this.p.filter(q => q[0] === code).map(q => q[1]); }
  }

  function splitRecords(pairs, from, to) {
    const recs = [];
    let cur = null;
    for (let i = from; i < to; i++) {
      const [c, v] = pairs[i];
      if (c === 0) { cur = new Rec(v.trim()); recs.push(cur); }
      else if (cur) cur.p.push([c, v]);
    }
    return recs;
  }

  // merge POLYLINE/VERTEX/SEQEND and INSERT/ATTRIB/SEQEND
  function groupEntities(recs) {
    const out = [];
    for (let i = 0; i < recs.length; i++) {
      const r = recs[i];
      if (r.type === 'POLYLINE') {
        r.vertices = [];
        while (i + 1 < recs.length && recs[i + 1].type === 'VERTEX') r.vertices.push(recs[++i]);
        if (i + 1 < recs.length && recs[i + 1].type === 'SEQEND') i++;
        out.push(r);
      } else if (r.type === 'INSERT') {
        r.attribs = [];
        if (r.num(66) === 1) {
          while (i + 1 < recs.length && recs[i + 1].type === 'ATTRIB') r.attribs.push(recs[++i]);
          if (i + 1 < recs.length && recs[i + 1].type === 'SEQEND') i++;
        }
        out.push(r);
      } else if (r.type === 'VERTEX' || r.type === 'SEQEND' || r.type === 'ATTRIB') {
        // stray – ignore
      } else out.push(r);
    }
    return out;
  }

  function parseDXF(input) {
    const text = decode(input);
    const pairs = readPairs(text);
    const doc = { layers: {}, blocks: {}, entities: [], header: {} };
    let i = 0;
    while (i < pairs.length) {
      if (pairs[i][0] === 0 && pairs[i][1].trim() === 'SECTION') {
        const name = (pairs[i + 1] && pairs[i + 1][1] || '').trim();
        let j = i + 2;
        while (j < pairs.length && !(pairs[j][0] === 0 && pairs[j][1].trim() === 'ENDSEC')) j++;
        if (name === 'HEADER') {
          for (let k = i + 2; k < j; k++) if (pairs[k][0] === 9) doc.header[pairs[k][1]] = pairs[k + 1] ? pairs[k + 1][1] : '';
        } else if (name === 'TABLES') {
          for (const r of splitRecords(pairs, i + 2, j)) {
            if (r.type === 'LAYER') {
              const nm = r.str(2);
              const col = r.num(62, 7);
              doc.layers[nm] = {
                name: nm,
                color: Math.abs(col) || 7,
                trueColor: r.first(420) !== undefined ? parseInt(r.first(420), 10) : null,
                off: col < 0,
                frozen: (r.num(70) & 1) === 1,
                linetype: r.str(6, 'CONTINUOUS'),
                lineweight: r.num(370, -3),
              };
            }
          }
        } else if (name === 'BLOCKS') {
          const recs = splitRecords(pairs, i + 2, j);
          let cur = null, buf = [];
          for (const r of recs) {
            if (r.type === 'BLOCK') { cur = { name: r.str(2), base: [r.num(10), r.num(20)], flags: r.num(70) }; buf = []; }
            else if (r.type === 'ENDBLK') { if (cur) { cur.entities = groupEntities(buf); doc.blocks[cur.name] = cur; } cur = null; }
            else if (cur) buf.push(r);
          }
        } else if (name === 'ENTITIES') {
          doc.entities = groupEntities(splitRecords(pairs, i + 2, j));
        }
        i = j + 1;
      } else i++;
    }
    return doc;
  }

  // ---------- geometry helpers ----------
  const I = [1, 0, 0, 1, 0, 0];
  const mul = (m, n) => [
    m[0] * n[0] + m[2] * n[1], m[1] * n[0] + m[3] * n[1],
    m[0] * n[2] + m[2] * n[3], m[1] * n[2] + m[3] * n[3],
    m[0] * n[4] + m[2] * n[5] + m[4], m[1] * n[4] + m[3] * n[5] + m[5]];
  const tr = (x, y) => [1, 0, 0, 1, x, y];
  const rot = a => [Math.cos(a), Math.sin(a), -Math.sin(a), Math.cos(a), 0, 0];
  const scl = (sx, sy) => [sx, 0, 0, sy, 0, 0];
  const ap = (m, x, y) => [m[0] * x + m[2] * y + m[4], m[1] * x + m[3] * y + m[5]];
  const apv = (m, x, y) => [m[0] * x + m[2] * y, m[1] * x + m[3] * y];
  const det = m => m[0] * m[3] - m[1] * m[2];
  const D2R = Math.PI / 180;

  function isSimilarity(m) {
    const s1 = m[0] * m[0] + m[1] * m[1], s2 = m[2] * m[2] + m[3] * m[3];
    const dot = m[0] * m[2] + m[1] * m[3];
    return Math.abs(s1 - s2) <= 1e-9 * Math.max(s1, s2, 1e-30) && Math.abs(dot) <= 1e-9 * Math.max(s1, 1e-30);
  }

  function arcPoints(cx, cy, r, a0, a1) { // radians, ccw from a0 to a1
    let sweep = a1 - a0;
    while (sweep <= 0) sweep += 2 * Math.PI;
    const n = Math.max(4, Math.min(96, Math.ceil(sweep / (7.5 * D2R))));
    const pts = [];
    for (let k = 0; k <= n; k++) { const a = a0 + sweep * k / n; pts.push([cx + r * Math.cos(a), cy + r * Math.sin(a)]); }
    return pts;
  }

  function bulgeSegment(p0, p1, b) {
    // returns intermediate points (excluding p0, including p1)
    const theta = 4 * Math.atan(b);
    const dx = p1[0] - p0[0], dy = p1[1] - p0[1];
    const chord = Math.hypot(dx, dy);
    if (chord < 1e-12) return [p1];
    const r = chord / (2 * Math.sin(Math.abs(theta) / 2));
    const mx = (p0[0] + p1[0]) / 2, my = (p0[1] + p1[1]) / 2;
    const h = Math.sqrt(Math.max(0, r * r - chord * chord / 4));
    // centre is to the left of chord for positive bulge (ccw), if |theta|<pi
    const sgn = (b > 0 ? 1 : -1) * (Math.abs(theta) > Math.PI ? -1 : 1);
    const cx = mx - sgn * h * dy / chord, cy = my + sgn * h * dx / chord;
    const a0 = Math.atan2(p0[1] - cy, p0[0] - cx);
    const n = Math.max(2, Math.min(64, Math.ceil(Math.abs(theta) / (7.5 * D2R))));
    const pts = [];
    for (let k = 1; k <= n; k++) { const a = a0 + theta * k / n; pts.push([cx + r * Math.cos(a), cy + r * Math.sin(a)]); }
    pts[pts.length - 1] = p1;
    return pts;
  }

  function bspline(ctrl, degree, knots, weights, closed) {
    const n = ctrl.length;
    if (n < 2) return ctrl.slice();
    let p = Math.min(degree || 3, n - 1);
    let U = knots && knots.length === n + p + 1 ? knots.slice() : null;
    if (!U) { // clamped uniform
      U = [];
      for (let k = 0; k <= p; k++) U.push(0);
      for (let k = 1; k < n - p; k++) U.push(k / (n - p));
      for (let k = 0; k <= p; k++) U.push(1);
    }
    const w = weights && weights.length === n ? weights : ctrl.map(() => 1);
    const u0 = U[p], u1 = U[n];
    const steps = Math.min(400, Math.max(16, n * 8));
    const out = [];
    for (let s = 0; s <= steps; s++) {
      let u = u0 + (u1 - u0) * s / steps;
      if (s === steps) u = u1 - 1e-10 * (u1 - u0);
      let k = p;
      while (k < n - 1 && u >= U[k + 1]) k++;
      const d = [];
      for (let j = 0; j <= p; j++) { const c = ctrl[k - p + j], ww = w[k - p + j]; d.push([c[0] * ww, c[1] * ww, ww]); }
      for (let r = 1; r <= p; r++)
        for (let j = p; j >= r; j--) {
          const i = k - p + j;
          const den = U[i + p - r + 1] - U[i];
          const a = den === 0 ? 0 : (u - U[i]) / den;
          for (let t = 0; t < 3; t++) d[j][t] = (1 - a) * d[j - 1][t] + a * d[j][t];
        }
      out.push([d[p][0] / d[p][2], d[p][1] / d[p][2]]);
    }
    return out;
  }

  function cleanMText(s) {
    let t = s;
    t = t.replace(/\\U\+([0-9A-Fa-f]{4})/g, (m, h) => String.fromCharCode(parseInt(h, 16)));
    t = t.replace(/\\P/g, '\n').replace(/\\~/g, ' ');
    t = t.replace(/\\S([^;]*?)[\^#\/]([^;]*?);/g, '$1/$2');
    t = t.replace(/\\[ACFfHQTWp][^;]*;/g, '');
    t = t.replace(/\\[LlOoKkNX]/g, '');
    t = t.replace(/\\([\\{}])/g, '$1');
    t = t.replace(/[{}]/g, '');
    return cleanText(t);
  }
  function cleanText(s) {
    return s
      .replace(/\\U\+([0-9A-Fa-f]{4})/g, (m, h) => String.fromCharCode(parseInt(h, 16)))
      .replace(/%%[cC]/g, 'Ø').replace(/%%[dD]/g, '°').replace(/%%[pP]/g, '±')
      .replace(/%%[uUoO]/g, '').replace(/%%%/g, '%');
  }

  // ---------- explode doc into world primitives ----------
  function explode(doc, opts) {
    const prims = [];
    const stats = { skipped: {}, count: {} };
    const skip = t => (stats.skipped[t] = (stats.skipped[t] || 0) + 1);
    const layerOf = n => doc.layers[n] || { name: n, color: 7, linetype: 'CONTINUOUS', lineweight: -3 };

    function resolve(e, ctx) {
      let layer = e.str(8, '0');
      if (layer === '0' && ctx.layer) layer = ctx.layer;
      const L = layerOf(layer);
      let color, ci = e.num(62, 256);
      const tc = e.first(420);
      if (tc !== undefined) color = '#' + (parseInt(tc, 10) & 0xffffff).toString(16).padStart(6, '0');
      else if (ci === 0) color = ctx.color || ACI[7];
      else if (ci === 256 || ci < 0) color = L.trueColor != null ? '#' + (L.trueColor & 0xffffff).toString(16).padStart(6, '0') : ACI[L.color] || '#000000';
      else color = ACI[ci] || '#000000';
      let lt = e.str(6, 'BYLAYER').toUpperCase();
      if (lt === 'BYBLOCK') lt = ctx.linetype || 'CONTINUOUS';
      if (lt === 'BYLAYER') lt = (L.linetype || 'CONTINUOUS').toUpperCase();
      let lw = e.num(370, -1);
      if (lw === -2) lw = ctx.lineweight != null ? ctx.lineweight : -3;
      if (lw === -1) lw = L.lineweight;
      return { layer, color, linetype: lt, lineweight: lw };
    }

    function ocs(e, m) {
      const ez = e.num(230, 1);
      return ez < 0 ? mul(m, scl(-1, 1)) : m;
    }

    function addPoly(pts, closed, st, ctx) {
      if (pts.length < 2) return;
      prims.push({ kind: 'poly', pts, closed, ...st, group: ctx.group });
    }

    function walk(list, m, ctx, depth) {
      for (const e of list) {
        if (e.num(67) === 1 && depth === 0) { skip('Papierbereich'); continue; }
        stats.count[e.type] = (stats.count[e.type] || 0) + 1;
        const st = resolve(e, ctx);
        const M = ocs(e, m);
        switch (e.type) {
          case 'LINE': {
            addPoly([ap(m, e.num(10), e.num(20)), ap(m, e.num(11), e.num(21))], false, st, ctx);
            break;
          }
          case 'LWPOLYLINE': {
            const verts = []; let cur = null;
            for (const [c, v] of e.p) {
              if (c === 10) { cur = { x: parseFloat(v), y: 0, b: 0 }; verts.push(cur); }
              else if (c === 20 && cur) cur.y = parseFloat(v);
              else if (c === 42 && cur) cur.b = parseFloat(v);
            }
            polyFromVerts(verts, (e.num(70) & 1) === 1, M, st, ctx);
            break;
          }
          case 'POLYLINE': {
            const fl = e.num(70);
            if (fl & 16 || fl & 64) { // mesh / polyface: draw vertex outline only roughly
              const pts = e.vertices.filter(v => !(v.num(70) & 128)).map(v => ap(m, v.num(10), v.num(20)));
              addPoly(pts, false, st, ctx); break;
            }
            const verts = e.vertices.filter(v => !(v.num(70) & 16)).map(v => ({ x: v.num(10), y: v.num(20), b: v.num(42) }));
            polyFromVerts(verts, (fl & 1) === 1, (fl & 8) ? m : M, st, ctx);
            break;
          }
          case 'CIRCLE': {
            const c = [e.num(10), e.num(20)], r = e.num(40);
            if (isSimilarity(M)) {
              const wc = ap(M, c[0], c[1]);
              prims.push({ kind: 'circle', c: wc, r: r * Math.sqrt(Math.abs(det(M))), ...st, group: ctx.group });
            } else addPoly(arcPoints(c[0], c[1], r, 0, 2 * Math.PI).map(p => ap(M, p[0], p[1])), true, st, ctx);
            break;
          }
          case 'ARC': {
            const pts = arcPoints(e.num(10), e.num(20), e.num(40), e.num(50) * D2R, e.num(51) * D2R);
            addPoly(pts.map(p => ap(M, p[0], p[1])), false, st, ctx);
            break;
          }
          case 'ELLIPSE': {
            const cx = e.num(10), cy = e.num(20), mx = e.num(11), my = e.num(21), ratio = e.num(40, 1);
            let t0 = e.num(41, 0), t1 = e.num(42, 2 * Math.PI);
            let sweep = t1 - t0; while (sweep <= 0) sweep += 2 * Math.PI;
            const full = Math.abs(sweep - 2 * Math.PI) < 1e-6;
            const n = Math.max(8, Math.ceil(sweep / (5 * D2R)));
            const ez = e.num(230, 1);
            const nx = -my * ratio * (ez < 0 ? -1 : 1), ny = mx * ratio * (ez < 0 ? -1 : 1);
            const pts = [];
            for (let k = 0; k <= (full ? n - 1 : n); k++) {
              const t = t0 + sweep * k / n;
              pts.push(ap(m, cx + Math.cos(t) * mx + Math.sin(t) * nx, cy + Math.cos(t) * my + Math.sin(t) * ny));
            }
            addPoly(pts, full, st, ctx);
            break;
          }
          case 'SPLINE': {
            const xs = [], fit = [];
            let cx = null, fx = null;
            for (const [c, v] of e.p) {
              if (c === 10) cx = parseFloat(v); else if (c === 20) xs.push([cx, parseFloat(v)]);
              else if (c === 11) fx = parseFloat(v); else if (c === 21) fit.push([fx, parseFloat(v)]);
            }
            const knots = e.all(40).map(parseFloat), w = e.all(41).map(parseFloat);
            let pts = xs.length >= 2 ? bspline(xs, e.num(71, 3), knots, w) : fit;
            addPoly(pts.map(p => ap(m, p[0], p[1])), (e.num(70) & 1) === 1 && xs.length < 2, st, ctx);
            break;
          }
          case 'SOLID': case 'TRACE': case '3DFACE': {
            const q = [[e.num(10), e.num(20)], [e.num(11), e.num(21)], [e.num(12), e.num(22)], [e.num(13, e.num(12)), e.num(23, e.num(22))]];
            const order = e.type === '3DFACE' ? [0, 1, 2, 3] : [0, 1, 3, 2];
            const T = e.type === '3DFACE' ? m : M;
            addPoly(order.map(k => ap(T, q[k][0], q[k][1])), true, { ...st, fill: e.type !== '3DFACE' }, ctx);
            break;
          }
          case 'LEADER': {
            const pts = []; let x = null;
            for (const [c, v] of e.p) { if (c === 10) x = parseFloat(v); else if (c === 20) pts.push(ap(m, x, parseFloat(v))); }
            if (pts.length >= 2) prims.push({ kind: 'poly', pts, closed: false, arrow: e.num(71, 1) === 1, ...st, group: ctx.group });
            break;
          }
          case 'TEXT': case 'ATTRIB': case 'ATTDEF': {
            if (e.type === 'ATTDEF') { skip('ATTDEF'); break; }
            if (e.type === 'ATTRIB' && (e.num(70) & 1)) break; // invisible
            const h = e.num(72), v = e.num(e.type === 'TEXT' ? 73 : 74);
            const useAlign = (h !== 0 || v !== 0) && e.first(11) !== undefined;
            const px = useAlign ? e.num(11) : e.num(10), py = useAlign ? e.num(21) : e.num(20);
            let ax = 0, ay = 1;
            if (h === 1) ax = 0.5; else if (h === 2) ax = 1; else if (h === 4) { ax = 0.5; ay = 0.5; }
            if (h !== 4) { if (v === 2) ay = 0.5; else if (v === 3) ay = 0; }
            addText(cleanText(e.str(1)), px, py, e.num(40, 1), e.num(50) * D2R, ax, ay, M, st, ctx);
            break;
          }
          case 'MTEXT': {
            const raw = e.all(3).join('') + e.str(1);
            let ang = e.num(50) * D2R;
            if (e.first(11) !== undefined) ang = Math.atan2(e.num(21), e.num(11));
            const at = e.num(71, 1);
            const ax = [0, 0.5, 1][(at - 1) % 3], ay = [0, 0.5, 1][Math.floor((at - 1) / 3)];
            addText(cleanMText(raw), e.num(10), e.num(20), e.num(40, 1), ang, ax, ay, m, st, ctx);
            break;
          }
          case 'INSERT': {
            const blk = doc.blocks[e.str(2)];
            if (!blk || depth > 16) { skip('INSERT (Block fehlt)'); break; }
            const sx = e.num(41, 1), sy = e.num(42, 1);
            const cols = Math.max(1, e.num(70, 1)), rows = Math.max(1, e.num(71, 1));
            const cs = e.num(44), rs = e.num(45);
            const R = e.num(50) * D2R;
            const top = depth === 0 && opts.groups;
            const group = top ? { id: null, name: blk.name, layer: st.layer } : ctx.group;
            const sub = { layer: st.layer, color: st.color, linetype: st.linetype, lineweight: st.lineweight, group };
            for (let rI = 0; rI < rows; rI++) for (let cI = 0; cI < cols; cI++) {
              const off = apv(rot(R), cI * cs, rI * rs);
              let BM = mul(tr(e.num(10) + off[0], e.num(20) + off[1]), mul(rot(R), mul(scl(sx, sy), tr(-blk.base[0], -blk.base[1]))));
              BM = mul(M, BM);
              walk(blk.entities, BM, sub, depth + 1);
            }
            if (e.attribs.length) walk(e.attribs, m, { ...ctx, group }, depth + 1);
            break;
          }
          case 'DIMENSION': {
            const blk = doc.blocks[e.str(2)];
            if (!blk) { skip('DIMENSION'); break; }
            const group = depth === 0 && opts.groups ? { id: null, name: 'Bemassung', layer: st.layer } : ctx.group;
            walk(blk.entities, m, { layer: st.layer, color: st.color, linetype: st.linetype, lineweight: st.lineweight, group }, depth + 1);
            break;
          }
          case 'POINT': case 'VIEWPORT': case 'XLINE': case 'RAY': case 'HATCH': default:
            skip(e.type);
        }
      }
    }

    function polyFromVerts(verts, closed, M, st, ctx) {
      if (verts.length < 2) return;
      const pts = [[verts[0].x, verts[0].y]];
      const n = verts.length;
      const segs = closed ? n : n - 1;
      for (let k = 0; k < segs; k++) {
        const a = verts[k], b = verts[(k + 1) % n];
        const p1 = [b.x, b.y];
        if (Math.abs(a.b) > 1e-9) pts.push(...bulgeSegment([a.x, a.y], p1, a.b));
        else pts.push(p1);
      }
      if (closed) pts.pop(); // last equals first
      addPoly(pts.map(p => ap(M, p[0], p[1])), closed, st, ctx);
    }

    function addText(str, x, y, h, ang, ax, ay, M, st, ctx) {
      if (!str || !str.trim()) return;
      const p = ap(M, x, y);
      const d = apv(M, Math.cos(ang), Math.sin(ang));
      const s = Math.sqrt(Math.abs(det(M)));
      prims.push({ kind: 'text', text: str, p, h: h * s, ang: Math.atan2(d[1], d[0]), ax, ay, ...st, group: ctx.group });
    }

    walk(doc.entities, I, { layer: null, group: null }, 0);
    return { prims, stats };
  }

  // ---------- draw.io writer ----------
  function esc(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/\n/g, '&#xa;');
  }
  const f = n => (Math.round(n * 100) / 100).toString();

  function toDrawio(doc, prims, opts) {
    const o = Object.assign({ targetWidth: 3000, scale: null, margin: 40, mono: false, groups: true, hiddenLayers: true, name: 'Zeichnung' }, opts || {});
    // bounding box
    let x0 = Infinity, y0 = Infinity, x1 = -Infinity, y1 = -Infinity;
    const ext = (x, y) => { if (!isFinite(x) || !isFinite(y)) return; if (x < x0) x0 = x; if (y < y0) y0 = y; if (x > x1) x1 = x; if (y > y1) y1 = y; };
    for (const p of prims) {
      if (p.kind === 'poly') p.pts.forEach(q => ext(q[0], q[1]));
      else if (p.kind === 'circle') { ext(p.c[0] - p.r, p.c[1] - p.r); ext(p.c[0] + p.r, p.c[1] + p.r); }
      else if (p.kind === 'text') ext(p.p[0], p.p[1]);
    }
    if (!isFinite(x0)) { x0 = y0 = 0; x1 = y1 = 1; }
    const span = Math.max(x1 - x0, y1 - y0, 1e-9);
    const s = o.scale || o.targetWidth / span;
    const X = x => (x - x0) * s + o.margin, Y = y => (y1 - y) * s + o.margin;

    const color = c => {
      if (o.mono) return '#000000';
      const u = (c || '#000000').toUpperCase();
      return u === '#FFFFFF' ? '#000000' : u;
    };
    const lineStyle = p => {
      let st = `endArrow=none;startArrow=none;html=1;rounded=0;strokeColor=${color(p.color)};`;
      const lw = p.lineweight > 0 ? Math.min(6, Math.max(1, p.lineweight / 25)) : 1;
      st += `strokeWidth=${f(lw)};`;
      const lt = p.linetype || '';
      if (/DOT/.test(lt) && !/DASH/.test(lt)) st += 'dashed=1;dashPattern=1 3;';
      else if (/DASH|HIDDEN|CENTER|PHANTOM|BORDER|DIVIDE|ACAD_ISO/.test(lt) && !/CONTINUOUS/.test(lt)) st += 'dashed=1;';
      if (p.arrow) st += 'startArrow=block;startFill=1;startSize=4;';
      return st;
    };

    let nid = 2;
    const id = () => 'c' + (nid++);
    const cells = [];
    // layers
    const usedLayers = [];
    const layerIds = {};
    const pushLayer = name => {
      if (layerIds[name]) return layerIds[name];
      const L = doc.layers[name] || {};
      const lid = name === '0' ? '1' : id();
      layerIds[name] = lid;
      usedLayers.push(name);
      return lid;
    };
    pushLayer('0');
    for (const p of prims) pushLayer(p.group ? p.group.layer : p.layer);

    // groups: compute bbox in screen coords
    const groups = new Map();
    if (o.groups) {
      for (const p of prims) if (p.group) {
        let g = groups.get(p.group);
        if (!g) { g = { x0: Infinity, y0: Infinity, x1: -Infinity, y1: -Infinity, meta: p.group }; groups.set(p.group, g); }
        const e2 = (x, y) => { g.x0 = Math.min(g.x0, x); g.y0 = Math.min(g.y0, y); g.x1 = Math.max(g.x1, x); g.y1 = Math.max(g.y1, y); };
        if (p.kind === 'poly') p.pts.forEach(q => e2(X(q[0]), Y(q[1])));
        else if (p.kind === 'circle') { e2(X(p.c[0] - p.r), Y(p.c[1] + p.r)); e2(X(p.c[0] + p.r), Y(p.c[1] - p.r)); }
        else e2(X(p.p[0]), Y(p.p[1]));
      }
    }
    const groupCells = [];
    for (const [k, g] of groups) {
      g.id = id();
      const w = Math.max(1, g.x1 - g.x0), h = Math.max(1, g.y1 - g.y0);
      groupCells.push({ layer: g.meta.layer, xml: `<mxCell id="${g.id}" value="" style="group;" vertex="1" connectable="0" parent="${layerIds[g.meta.layer]}"><mxGeometry x="${f(g.x0)}" y="${f(g.y0)}" width="${f(w)}" height="${f(h)}" as="geometry"/></mxCell>` });
    }

    for (const p of prims) {
      const g = p.group && groups.get(p.group);
      const parent = g ? g.id : layerIds[p.layer];
      const ox = g ? g.x0 : 0, oy = g ? g.y0 : 0;
      const cid = id();
      if (p.kind === 'poly') {
        let pts = p.pts.map(q => [X(q[0]) - ox, Y(q[1]) - oy]);
        if (p.closed) pts.push(pts[0]);
        if (p.fill) {
          // filled polygon -> still an edge outline, use thicker stroke look
        }
        const a = pts[0], b = pts[pts.length - 1];
        const mid = pts.slice(1, -1).map(q => `<mxPoint x="${f(q[0])}" y="${f(q[1])}"/>`).join('');
        cells.push(`<mxCell id="${cid}" style="${lineStyle(p)}" edge="1" parent="${parent}"><mxGeometry relative="1" as="geometry"><mxPoint x="${f(a[0])}" y="${f(a[1])}" as="sourcePoint"/><mxPoint x="${f(b[0])}" y="${f(b[1])}" as="targetPoint"/>${mid ? `<Array as="points">${mid}</Array>` : ''}</mxGeometry></mxCell>`);
      } else if (p.kind === 'circle') {
        const r = p.r * s;
        const st = lineStyle(p).replace('endArrow=none;startArrow=none;html=1;rounded=0;', '');
        cells.push(`<mxCell id="${cid}" value="" style="ellipse;html=1;fillColor=none;aspect=fixed;${st}" vertex="1" parent="${parent}"><mxGeometry x="${f(X(p.c[0]) - r - ox)}" y="${f(Y(p.c[1]) - r - oy)}" width="${f(2 * r)}" height="${f(2 * r)}" as="geometry"/></mxCell>`);
      } else if (p.kind === 'text') {
        const fs = Math.max(1, p.h * s * 1.4);
        const lines = p.text.split('\n');
        const w = Math.max(fs, Math.max(...lines.map(l => l.length)) * fs * 0.6);
        const h = lines.length * fs * 1.2;
        let deg = -p.ang / D2R; deg = ((deg % 360) + 360) % 360;
        const rad = deg * D2R;
        const ax = X(p.p[0]), ay = Y(p.p[1]);
        const offx = (0.5 - p.ax) * w, offy = (0.5 - p.ay) * h;
        const cx = ax + offx * Math.cos(rad) - offy * Math.sin(rad);
        const cy = ay + offx * Math.sin(rad) + offy * Math.cos(rad);
        const align = p.ax === 0 ? 'left' : p.ax === 1 ? 'right' : 'center';
        const valign = p.ay === 0 ? 'top' : p.ay === 1 ? 'bottom' : 'middle';
        const rotS = deg > 0.01 && deg < 359.99 ? `rotation=${f(deg)};` : '';
        cells.push(`<mxCell id="${cid}" value="${esc(p.text)}" style="text;html=0;whiteSpace=nowrap;spacing=0;spacingTop=0;spacingBottom=0;overflow=visible;fillColor=none;strokeColor=none;align=${align};verticalAlign=${valign};fontSize=${f(fs)};fontColor=${color(p.color)};${rotS}" vertex="1" parent="${parent}"><mxGeometry x="${f(cx - w / 2 - ox)}" y="${f(cy - h / 2 - oy)}" width="${f(w)}" height="${f(h)}" as="geometry"/></mxCell>`);
      }
    }

    const layerXml = usedLayers.map(n => {
      const L = doc.layers[n] || {};
      const hidden = o.hiddenLayers && (L.off || L.frozen);
      return `<mxCell id="${layerIds[n]}" value="${esc(n)}" parent="0"${hidden ? ' visible="0"' : ''}/>`;
    });

    const W = Math.ceil((x1 - x0) * s + 2 * o.margin), H = Math.ceil((y1 - y0) * s + 2 * o.margin);
    const xml = `<mxfile host="dwg2drawio" type="device"><diagram id="dxf" name="${esc(o.name)}"><mxGraphModel dx="${W}" dy="${H}" grid="0" gridSize="10" guides="1" tooltips="1" connect="0" arrows="0" fold="1" page="1" pageScale="1" pageWidth="${W}" pageHeight="${H}" math="0" shadow="0"><root><mxCell id="0"/>${layerXml.join('')}${groupCells.map(g => g.xml).join('')}${cells.join('')}</root></mxGraphModel></diagram></mxfile>`;
    return { xml, scale: s, width: W, height: H, bbox: [x0, y0, x1, y1], cellCount: cells.length, layerCount: usedLayers.length, groupCount: groups.size };
  }

  function convert(input, opts) {
    const o = Object.assign({ groups: true }, opts || {});
    const doc = parseDXF(input);
    const { prims, stats } = explode(doc, o);
    const out = toDrawio(doc, prims, o);
    out.stats = stats;
    out.prims = prims;
    out.doc = doc;
    return out;
  }

  const api = { convert, parseDXF, explode, toDrawio, ACI };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.Dxf2Drawio = api;
})(typeof window !== 'undefined' ? window : globalThis);
