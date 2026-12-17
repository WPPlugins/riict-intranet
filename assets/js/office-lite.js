/**
 * RIICT Intranet – lightweight readers for spreadsheets and presentations.
 *
 * Renders XLSX, XLS (BIFF8), ODS and CSV files as HTML tables and PPTX
 * files as positioned slides. Everything runs in the browser; all text is
 * inserted with textContent, never as HTML.
 *
 * License: GPLv2 or later (part of RIICT Intranet).
 */

/* ======================================================================
 * Helpers
 * ==================================================================== */

function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined && text !== null) e.textContent = text;
    return e;
}

function xml(str) {
    return new DOMParser().parseFromString(str, 'application/xml');
}

/** Child elements by local name (namespace prefixes are ignored). */
function kids(node, name) {
    var out = [];
    if (!node) return out;
    for (var c = node.firstElementChild; c; c = c.nextElementSibling) {
        if (c.localName === name) out.push(c);
    }
    return out;
}
function kid(node, name) {
    if (!node) return null;
    for (var c = node.firstElementChild; c; c = c.nextElementSibling) {
        if (c.localName === name) return c;
    }
    return null;
}
/** All descendants by local name. */
function all(node, name) {
    if (!node) return [];
    return Array.prototype.slice.call(node.getElementsByTagNameNS('*', name));
}
function attr(node, name) {
    if (!node) return null;
    if (node.hasAttribute(name)) return node.getAttribute(name);
    // attribute with any prefix, e.g. r:id
    for (var i = 0; i < node.attributes.length; i++) {
        var a = node.attributes[i];
        if (a.localName === name) return a.value;
    }
    return null;
}

/** Relationship attribute (r:id, r:embed), ignoring plain attributes of the same name. */
function relAttr(node, name) {
    if (!node) return null;
    for (var i = 0; i < node.attributes.length; i++) {
        var a = node.attributes[i];
        if (a.localName === name && a.prefix) return a.value;
    }
    return null;
}

/** Excel column letters -> 0-based index. */
function colIndex(letters) {
    var n = 0;
    for (var i = 0; i < letters.length; i++) n = n * 26 + (letters.charCodeAt(i) - 64);
    return n - 1;
}
function parseRef(ref) {
    var m = /^\$?([A-Z]+)\$?(\d+)$/.exec(ref || '');
    return m ? { c: colIndex(m[1]), r: parseInt(m[2], 10) - 1 } : null;
}

function resolvePath(base, target) {
    if (target.charAt(0) === '/') return target.slice(1);
    var parts = base.split('/');
    parts.pop();
    target.split('/').forEach(function (p) {
        if (p === '..') parts.pop();
        else if (p !== '.') parts.push(p);
    });
    return parts.join('/');
}

async function readRels(zip, path) {
    var dir = path.substring(0, path.lastIndexOf('/') + 1);
    var file = dir + '_rels/' + path.substring(path.lastIndexOf('/') + 1) + '.rels';
    var f = zip.file(file);
    var rels = {};
    if (!f) return rels;
    kids(xml(await f.async('string')).documentElement, 'Relationship').forEach(function (r) {
        var mode = r.getAttribute('TargetMode');
        rels[r.getAttribute('Id')] = {
            target: mode === 'External' ? r.getAttribute('Target') : resolvePath(path, r.getAttribute('Target')),
            type: r.getAttribute('Type') || '',
            external: mode === 'External'
        };
    });
    return rels;
}

/* ======================================================================
 * Number and date formatting
 * ==================================================================== */

var LOCALE = (typeof document !== 'undefined' && document.documentElement.lang) || undefined;

var DATE_IDS = { 14: 1, 15: 1, 16: 1, 17: 1, 18: 2, 19: 2, 20: 2, 21: 2, 22: 3, 45: 2, 46: 2, 47: 2 };

function isDateFormat(code) {
    if (!code) return 0;
    var c = code.replace(/"[^"]*"/g, '').replace(/\[[^\]]*\]/g, '').replace(/\\./g, '');
    var hasDate = /[dy]/i.test(c) || /m{3,}/i.test(c);
    var hasTime = /[hs]/i.test(c);
    if (hasDate && hasTime) return 3;
    if (hasDate) return 1;
    if (hasTime) return 2;
    return 0;
}

function serialToDate(v, date1904) {
    var ms = Math.round((v - (date1904 ? -1462 : 0) - 25569) * 86400000);
    return new Date(ms);
}

function fmtDate(v, kind, date1904) {
    var d = serialToDate(v, date1904);
    if (isNaN(d.getTime())) return String(v);
    var o = { timeZone: 'UTC' };
    if (kind === 2) return d.toLocaleTimeString(LOCALE, Object.assign(o, { hour: '2-digit', minute: '2-digit' }));
    if (kind === 3) return d.toLocaleString(LOCALE, Object.assign(o, { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' }));
    return d.toLocaleDateString(LOCALE, Object.assign(o, { year: 'numeric', month: '2-digit', day: '2-digit' }));
}

function fmtNumber(v, code) {
    if (typeof v !== 'number' || !isFinite(v)) return String(v);
    if (code && /%/.test(code.replace(/"[^"]*"/g, ''))) {
        var dec = (/0\.(0+)%/.exec(code) || [, ''])[1].length;
        return (v * 100).toFixed(dec) + '%';
    }
    var m = code ? /0\.(0+)/.exec(code) : null;
    if (m) {
        var s = v.toFixed(m[1].length);
        return /#,##/.test(code) ? Number(s).toLocaleString(LOCALE, { minimumFractionDigits: m[1].length, maximumFractionDigits: m[1].length }) : s;
    }
    if (code && /#,##0/.test(code)) return Math.round(v).toLocaleString(LOCALE);
    // general: avoid floating point artefacts
    return String(Math.abs(v) < 1e15 ? parseFloat(v.toPrecision(12)) : v);
}

/* ======================================================================
 * Table rendering
 * ==================================================================== */

/**
 * sheet = { name, rows: [[text, ...], ...], merges: [{r1,c1,r2,c2}], truncated }
 */
function sheetTable(sheet) {
    var table = el('table', 'riict-viewer-table');
    var rows = sheet.rows;
    var cols = 0;
    rows.forEach(function (r) { if (r && r.length > cols) cols = r.length; });
    var cover = {};
    var span = {};
    (sheet.merges || []).forEach(function (m) {
        if (m.r1 >= rows.length) return;
        span[m.r1 + ':' + m.c1] = { rs: m.r2 - m.r1 + 1, cs: m.c2 - m.c1 + 1 };
        for (var r = m.r1; r <= m.r2; r++) {
            for (var c = m.c1; c <= m.c2; c++) {
                if (r !== m.r1 || c !== m.c1) cover[r + ':' + c] = 1;
            }
        }
    });
    var tb = el('tbody');
    for (var r = 0; r < rows.length; r++) {
        var tr = el('tr');
        var th = el('th', 'riict-viewer-rownum', String(r + 1));
        tr.appendChild(th);
        var row = rows[r] || [];
        for (var c = 0; c < cols; c++) {
            if (cover[r + ':' + c]) continue;
            var td = el('td', null, row[c] === undefined || row[c] === null ? '' : String(row[c]));
            var sp = span[r + ':' + c];
            if (sp) {
                if (sp.rs > 1) td.rowSpan = Math.min(sp.rs, rows.length - r);
                if (sp.cs > 1) td.colSpan = sp.cs;
            }
            tr.appendChild(td);
        }
        tb.appendChild(tr);
    }
    table.appendChild(tb);
    return table;
}

/* ======================================================================
 * XLSX
 * ==================================================================== */

async function readXlsx(JSZip, ab, maxRows) {
    var zip = await JSZip.loadAsync(ab);
    var wbPath = 'xl/workbook.xml';
    var wbFile = zip.file(wbPath);
    if (!wbFile) throw new Error('not a valid XLSX file');
    var wb = xml(await wbFile.async('string'));
    var rels = await readRels(zip, wbPath);
    var pr = all(wb, 'workbookPr')[0];
    var date1904 = pr && (pr.getAttribute('date1904') === '1' || pr.getAttribute('date1904') === 'true');

    // shared strings
    var sst = [];
    var sf = zip.file('xl/sharedStrings.xml');
    if (sf) {
        kids(xml(await sf.async('string')).documentElement, 'si').forEach(function (si) {
            var t = kid(si, 't');
            if (t) { sst.push(t.textContent); return; }
            sst.push(kids(si, 'r').map(function (r) { var x = kid(r, 't'); return x ? x.textContent : ''; }).join(''));
        });
    }

    // styles -> number format per xf
    var xfFmt = [];
    var stf = zip.file('xl/styles.xml');
    if (stf) {
        var st = xml(await stf.async('string'));
        var custom = {};
        all(st, 'numFmt').forEach(function (n) { custom[n.getAttribute('numFmtId')] = n.getAttribute('formatCode'); });
        var cellXfs = all(st, 'cellXfs')[0];
        kids(cellXfs, 'xf').forEach(function (x) {
            var id = parseInt(x.getAttribute('numFmtId') || '0', 10);
            var code = custom[id] || '';
            var kind = DATE_IDS[id] || isDateFormat(code);
            if (id === 9) code = '0%';
            if (id === 10) code = '0.00%';
            if (id === 2) code = '0.00';
            if (id === 4) code = '#,##0.00';
            if (id === 3) code = '#,##0';
            xfFmt.push({ kind: kind, code: code });
        });
    }

    var sheets = [];
    var list = all(wb, 'sheet');
    for (var i = 0; i < list.length; i++) {
        var s = list[i];
        var rel = rels[relAttr(s, 'id')];
        var name = s.getAttribute('name') || ('Sheet ' + (i + 1));
        if (!rel || !zip.file(rel.target)) { sheets.push({ name: name, rows: [], merges: [] }); continue; }
        var doc = xml(await zip.file(rel.target).async('string'));
        var rows = [];
        var truncated = false;
        all(doc, 'row').forEach(function (rowEl, idx) {
            var rn = parseInt(rowEl.getAttribute('r') || String(idx + 1), 10) - 1;
            if (rn >= maxRows) { truncated = true; return; }
            var row = rows[rn] = rows[rn] || [];
            var next = 0;
            kids(rowEl, 'c').forEach(function (c) {
                var ref = parseRef(c.getAttribute('r'));
                var col = ref ? ref.c : next;
                next = col + 1;
                var t = c.getAttribute('t');
                var vEl = kid(c, 'v');
                var v = vEl ? vEl.textContent : null;
                var out = '';
                if (t === 's') out = v !== null ? (sst[parseInt(v, 10)] || '') : '';
                else if (t === 'inlineStr') {
                    var is = kid(c, 'is');
                    out = is ? all(is, 't').map(function (x) { return x.textContent; }).join('') : '';
                } else if (t === 'b') out = v === '1' ? 'TRUE' : 'FALSE';
                else if (t === 'str' || t === 'e') out = v || '';
                else if (v !== null && v !== '') {
                    var num = parseFloat(v);
                    var f = xfFmt[parseInt(c.getAttribute('s') || '0', 10)] || { kind: 0, code: '' };
                    out = f.kind ? fmtDate(num, f.kind, date1904) : fmtNumber(num, f.code);
                }
                row[col] = out;
            });
        });
        var merges = all(doc, 'mergeCell').map(function (m) {
            var p = (m.getAttribute('ref') || '').split(':');
            var a = parseRef(p[0]), b = parseRef(p[1] || p[0]);
            return a && b ? { r1: a.r, c1: a.c, r2: b.r, c2: b.c } : null;
        }).filter(Boolean);
        sheets.push({ name: name, rows: trimRows(rows), merges: merges, truncated: truncated });
    }
    return sheets;
}

function trimRows(rows) {
    for (var i = 0; i < rows.length; i++) if (!rows[i]) rows[i] = [];
    while (rows.length && !rows[rows.length - 1].some(function (x) { return x !== undefined && x !== ''; })) rows.pop();
    return rows;
}

/* ======================================================================
 * ODS
 * ==================================================================== */

async function readOds(JSZip, ab, maxRows) {
    var zip = await JSZip.loadAsync(ab);
    var f = zip.file('content.xml');
    if (!f) throw new Error('not a valid ODS file');
    var doc = xml(await f.async('string'));
    var sheets = [];
    all(doc, 'table').forEach(function (t) {
        if (t.parentNode && t.parentNode.localName !== 'spreadsheet') return;
        var rows = [], merges = [], truncated = false;
        var r = 0;
        var rowEls = [];
        (function collect(node) {
            for (var c = node.firstElementChild; c; c = c.nextElementSibling) {
                if (c.localName === 'table-row') rowEls.push(c);
                else if (c.localName === 'table-row-group' || c.localName === 'table-header-rows' || c.localName === 'table-rows') collect(c);
            }
        })(t);
        rowEls.forEach(function (rowEl) {
            var rep = Math.min(parseInt(attr(rowEl, 'number-rows-repeated') || '1', 10), 1000);
            var cells = [];
            var col = 0;
            for (var c = rowEl.firstElementChild; c; c = c.nextElementSibling) {
                if (c.localName !== 'table-cell' && c.localName !== 'covered-table-cell') continue;
                var crep = Math.min(parseInt(attr(c, 'number-columns-repeated') || '1', 10), 1024);
                var text = kids(c, 'p').map(function (p) { return p.textContent; }).join('\n');
                if (c.localName === 'table-cell') {
                    var rs = parseInt(attr(c, 'number-rows-spanned') || '1', 10);
                    var cs = parseInt(attr(c, 'number-columns-spanned') || '1', 10);
                    if (rs > 1 || cs > 1) merges.push({ r1: r, c1: col, r2: r + rs - 1, c2: col + cs - 1 });
                }
                for (var k = 0; k < crep; k++) cells[col++] = c.localName === 'table-cell' ? text : '';
            }
            while (cells.length && (cells[cells.length - 1] === '' || cells[cells.length - 1] === undefined)) cells.pop();
            for (var k2 = 0; k2 < rep; k2++) {
                if (r >= maxRows) { truncated = true; break; }
                rows[r++] = cells.slice();
            }
        });
        sheets.push({ name: attr(t, 'name') || ('Sheet ' + (sheets.length + 1)), rows: trimRows(rows), merges: merges, truncated: truncated });
    });
    return sheets;
}

/* ======================================================================
 * CSV
 * ==================================================================== */

function readCsv(text, maxRows) {
    if (text.charCodeAt(0) === 0xFEFF) text = text.slice(1);
    var first = text.split(/\r?\n/, 1)[0] || '';
    var cand = [';', ',', '\t', '|'];
    var sep = cand.reduce(function (best, s) {
        return first.split(s).length > first.split(best).length ? s : best;
    }, ';');
    var rows = [], row = [], cur = '', q = false, truncated = false;
    for (var i = 0; i < text.length; i++) {
        var ch = text.charAt(i);
        if (q) {
            if (ch === '"') {
                if (text.charAt(i + 1) === '"') { cur += '"'; i++; }
                else q = false;
            } else cur += ch;
        } else if (ch === '"') q = true;
        else if (ch === sep) { row.push(cur); cur = ''; }
        else if (ch === '\n' || ch === '\r') {
            if (ch === '\r' && text.charAt(i + 1) === '\n') i++;
            row.push(cur); cur = '';
            rows.push(row); row = [];
            if (rows.length >= maxRows) { truncated = i < text.length - 1; break; }
        } else cur += ch;
    }
    if (!truncated && (cur !== '' || row.length)) { row.push(cur); rows.push(row); }
    return [{ name: 'CSV', rows: trimRows(rows), merges: [], truncated: truncated }];
}

/* ======================================================================
 * XLS (BIFF8 inside a compound file)
 * ==================================================================== */

function readCfb(buf) {
    var dv = new DataView(buf);
    var sig = [0xD0, 0xCF, 0x11, 0xE0, 0xA1, 0xB1, 0x1A, 0xE1];
    for (var i = 0; i < 8; i++) if (dv.getUint8(i) !== sig[i]) throw new Error('not a valid XLS file');
    var secShift = dv.getUint16(30, true), miniShift = dv.getUint16(32, true);
    var secSize = 1 << secShift, miniSize = 1 << miniShift;
    var nFat = dv.getUint32(44, true), dirStart = dv.getUint32(48, true);
    var miniCutoff = dv.getUint32(56, true), miniFatStart = dv.getUint32(60, true);
    var difStart = dv.getUint32(68, true), nDif = dv.getUint32(72, true);
    function secOff(s) { return (s + 1) * secSize; }
    var fatSecs = [];
    for (i = 0; i < 109 && fatSecs.length < nFat; i++) fatSecs.push(dv.getUint32(76 + i * 4, true));
    var d = difStart, guard = 0;
    while (fatSecs.length < nFat && d < 0xFFFFFFFA && guard++ < nDif + 1) {
        var per = secSize / 4 - 1;
        for (i = 0; i < per && fatSecs.length < nFat; i++) fatSecs.push(dv.getUint32(secOff(d) + i * 4, true));
        d = dv.getUint32(secOff(d) + per * 4, true);
    }
    var fat = [];
    fatSecs.forEach(function (s) {
        for (var k = 0; k < secSize / 4; k++) fat.push(dv.getUint32(secOff(s) + k * 4, true));
    });
    function chain(start, table) {
        var out = [], s = start, n = 0;
        while (s < 0xFFFFFFFA && n++ < table.length + 1) { out.push(s); s = table[s]; }
        return out;
    }
    function readChain(start, size) {
        var secs = chain(start, fat);
        var out = new Uint8Array(secs.length * secSize);
        secs.forEach(function (s, k) {
            out.set(new Uint8Array(buf, secOff(s), Math.min(secSize, buf.byteLength - secOff(s))), k * secSize);
        });
        return size !== undefined ? out.subarray(0, size) : out;
    }
    var dirBytes = readChain(dirStart);
    var ddv = new DataView(dirBytes.buffer, dirBytes.byteOffset, dirBytes.byteLength);
    var entries = [];
    for (var off = 0; off + 128 <= dirBytes.length; off += 128) {
        var nameLen = ddv.getUint16(off + 64, true);
        var name = '';
        for (var c = 0; c < Math.max(0, nameLen / 2 - 1); c++) name += String.fromCharCode(ddv.getUint16(off + c * 2, true));
        entries.push({ name: name, type: ddv.getUint8(off + 66), start: ddv.getUint32(off + 116, true), size: ddv.getUint32(off + 120, true) });
    }
    var root = entries[0];
    var miniStream = root ? readChain(root.start, root.size) : new Uint8Array(0);
    var miniFat = [];
    if (miniFatStart < 0xFFFFFFFA) {
        var mfb = readChain(miniFatStart);
        var mdv = new DataView(mfb.buffer, mfb.byteOffset, mfb.byteLength);
        for (i = 0; i + 4 <= mfb.length; i += 4) miniFat.push(mdv.getUint32(i, true));
    }
    return function stream(want) {
        var e = entries.filter(function (x) { return x.type === 2 && x.name.toLowerCase() === want.toLowerCase(); })[0];
        if (!e) return null;
        if (e.size < miniCutoff) {
            var secs = chain(e.start, miniFat);
            var out = new Uint8Array(secs.length * miniSize);
            secs.forEach(function (s, k) { out.set(miniStream.subarray(s * miniSize, (s + 1) * miniSize), k * miniSize); });
            return out.subarray(0, e.size);
        }
        return readChain(e.start, e.size);
    };
}

function readXls(ab, maxRows) {
    var stream = readCfb(ab);
    var wbBytes = stream('Workbook') || stream('Book');
    if (!wbBytes) throw new Error('not a valid XLS file');
    var dv = new DataView(wbBytes.buffer, wbBytes.byteOffset, wbBytes.byteLength);
    var len = wbBytes.length;

    // Records, CONTINUE records are joined to their predecessor (with boundaries for SST).
    var recs = [];
    for (var p = 0; p + 4 <= len;) {
        var type = dv.getUint16(p, true), size = dv.getUint16(p + 2, true);
        var data = wbBytes.subarray(p + 4, p + 4 + size);
        if (type === 0x003C && recs.length) {
            recs[recs.length - 1].parts.push(data);
        } else {
            recs.push({ type: type, pos: p, parts: [data] });
        }
        p += 4 + size;
    }

    function u16(b, o) { return b[o] | (b[o + 1] << 8); }
    function u32(b, o) { return (b[o] | (b[o + 1] << 8) | (b[o + 2] << 16)) + b[o + 3] * 16777216; }
    function f64(b, o) { return new DataView(b.buffer, b.byteOffset + o, 8).getFloat64(0, true); }
    function rk(v) {
        var n;
        if (v & 2) { n = v >> 2; }
        else {
            var tmp = new DataView(new ArrayBuffer(8));
            tmp.setUint32(4, v & 0xFFFFFFFC, true);
            n = tmp.getFloat64(0, true);
        }
        return (v & 1) ? n / 100 : n;
    }
    function str16(b, o, cch, high) {
        var s = '';
        if (high) { for (var i = 0; i < cch; i++) s += String.fromCharCode(u16(b, o + i * 2)); }
        else { for (var j = 0; j < cch; j++) s += String.fromCharCode(b[o + j]); }
        return s;
    }
    // XLUnicodeString (16-bit length)
    function xlString(b, o) {
        var cch = u16(b, o), fl = b[o + 2];
        var off = o + 3, rt = 0, sz = 0;
        if (fl & 0x08) { rt = u16(b, off); off += 2; }
        if (fl & 0x04) { sz = u32(b, off); off += 4; }
        return str16(b, off, cch, fl & 1);
    }

    var formats = {}, xfs = [], sst = [], sheets = [], date1904 = false;
    recs.forEach(function (r) {
        var b = r.parts[0];
        if (r.type === 0x0022) date1904 = u16(b, 0) === 1;
        else if (r.type === 0x041E) { formats[u16(b, 0)] = xlString(b, 2); }
        else if (r.type === 0x00E0) xfs.push(u16(b, 2));
        else if (r.type === 0x0085) {
            var nl = b[6], fl = b[7];
            sheets.push({ pos: u32(b, 0), name: str16(b, 8, nl, fl & 1), visible: b[4] === 0, type: b[5] });
        } else if (r.type === 0x00FC) {
            // SST, strings may continue across CONTINUE boundaries
            var parts = r.parts, pi = 0, buf = parts[0], o = 8;
            var total = u32(buf, 4);
            function need(n) {
                if (o + n <= buf.length) return;
                if (o >= buf.length && pi + 1 < parts.length) { buf = parts[++pi]; o = 0; }
            }
            for (var k = 0; k < total; k++) {
                need(3);
                if (o + 3 > buf.length) break;
                var cch = u16(buf, o), flg = buf[o + 2];
                o += 3;
                var rt = 0, sz = 0;
                if (flg & 0x08) { need(2); rt = u16(buf, o); o += 2; }
                if (flg & 0x04) { need(4); sz = u32(buf, o); o += 4; }
                var high = flg & 1, s = '', left = cch;
                while (left > 0) {
                    if (o >= buf.length) {
                        if (pi + 1 >= parts.length) break;
                        buf = parts[++pi]; o = 0;
                        high = buf[o] & 1; o += 1;
                    }
                    var avail = high ? Math.floor((buf.length - o) / 2) : (buf.length - o);
                    var take = Math.min(left, avail);
                    s += str16(buf, o, take, high);
                    o += take * (high ? 2 : 1);
                    left -= take;
                }
                var skip = rt * 4 + sz;
                while (skip > 0) {
                    var a = Math.min(skip, buf.length - o);
                    o += a; skip -= a;
                    if (skip > 0) { if (pi + 1 >= parts.length) break; buf = parts[++pi]; o = 0; }
                }
                sst.push(s);
            }
        }
    });

    function cellText(xf, v) {
        var fid = xfs[xf] || 0;
        var code = formats[fid] || '';
        var kind = DATE_IDS[fid] || isDateFormat(code);
        if (fid === 9) code = '0%';
        if (fid === 10) code = '0.00%';
        if (fid === 2) code = '0.00';
        return kind ? fmtDate(v, kind, date1904) : fmtNumber(v, code);
    }

    var byPos = {};
    recs.forEach(function (r, i) { byPos[r.pos] = i; });

    return sheets.filter(function (s) { return s.type === 0; }).map(function (sh) {
        var rows = [], merges = [], truncated = false;
        var i = byPos[sh.pos];
        if (i === undefined) return { name: sh.name, rows: [], merges: [] };
        var pendingFormula = null;
        function put(r, c, v) {
            if (r >= maxRows) { truncated = true; return; }
            (rows[r] = rows[r] || [])[c] = v;
        }
        for (i = i + 1; i < recs.length; i++) {
            var rec = recs[i], b = rec.parts[0];
            if (rec.type === 0x000A) break; // EOF
            switch (rec.type) {
                case 0x00FD: put(u16(b, 0), u16(b, 2), sst[u32(b, 6)] || ''); break; // LABELSST
                case 0x0204: put(u16(b, 0), u16(b, 2), xlString(b, 6)); break;     // LABEL
                case 0x0203: put(u16(b, 0), u16(b, 2), cellText(u16(b, 4), f64(b, 6))); break; // NUMBER
                case 0x027E: put(u16(b, 0), u16(b, 2), cellText(u16(b, 4), rk(u32(b, 6)))); break; // RK
                case 0x00BD: { // MULRK
                    var row = u16(b, 0), c1 = u16(b, 2), n = (b.length - 6) / 6;
                    for (var k = 0; k < n; k++) put(row, c1 + k, cellText(u16(b, 4 + k * 6), rk(u32(b, 6 + k * 6))));
                    break;
                }
                case 0x0205: { // BOOLERR
                    put(u16(b, 0), u16(b, 2), b[7] ? '#ERR' : (b[6] ? 'TRUE' : 'FALSE'));
                    break;
                }
                case 0x0006: { // FORMULA with cached result
                    var fr = u16(b, 0), fc = u16(b, 2), xf = u16(b, 4);
                    if (b[12] === 0xFF && b[13] === 0xFF) {
                        if (b[6] === 0) pendingFormula = { r: fr, c: fc };
                        else if (b[6] === 1) put(fr, fc, b[8] ? 'TRUE' : 'FALSE');
                        else if (b[6] === 2) put(fr, fc, '#ERR');
                    } else {
                        put(fr, fc, cellText(xf, f64(b, 6)));
                    }
                    break;
                }
                case 0x0207: // STRING (result of the preceding formula)
                    if (pendingFormula) { put(pendingFormula.r, pendingFormula.c, xlString(b, 0)); pendingFormula = null; }
                    break;
                case 0x00E5: { // MERGEDCELLS
                    var cnt = u16(b, 0);
                    for (var m = 0; m < cnt; m++) {
                        var o2 = 2 + m * 8;
                        merges.push({ r1: u16(b, o2), r2: u16(b, o2 + 2), c1: u16(b, o2 + 4), c2: u16(b, o2 + 6) });
                    }
                    break;
                }
            }
        }
        return { name: sh.name, rows: trimRows(rows), merges: merges, truncated: truncated };
    });
}

/* ======================================================================
 * Public: spreadsheets
 * ==================================================================== */

/**
 * @param {ArrayBuffer} ab
 * @param {string} ext  xlsx | xls | ods | csv
 * @param {HTMLElement} body
 * @param {object} opts { JSZip, maxRows, i18n: { empty, truncated } }
 */
export async function renderSheet(ab, ext, body, opts) {
    var maxRows = opts.maxRows || 2000;
    var sheets;
    if (ext === 'csv') {
        var text;
        try { text = new TextDecoder('utf-8', { fatal: true }).decode(ab); }
        catch (e) { text = new TextDecoder('windows-1252').decode(ab); }
        sheets = readCsv(text, maxRows);
    } else if (ext === 'xls') {
        sheets = readXls(ab, maxRows);
    } else if (ext === 'ods') {
        sheets = await readOds(opts.JSZip, ab, maxRows);
    } else {
        sheets = await readXlsx(opts.JSZip, ab, maxRows);
    }

    body.innerHTML = '';
    body.classList.add('is-sheet');
    var tabs = el('div', 'riict-viewer-tabs');
    var note = el('div', 'riict-viewer-note');
    var wrap = el('div', 'riict-viewer-sheet');
    body.appendChild(tabs); body.appendChild(note); body.appendChild(wrap);

    function show(i) {
        var s = sheets[i];
        Array.prototype.forEach.call(tabs.children, function (b, j) { b.classList.toggle('is-active', i === j); });
        wrap.innerHTML = '';
        if (!s || !s.rows.length) wrap.appendChild(el('p', 'riict-viewer-empty', opts.i18n.empty));
        else wrap.appendChild(sheetTable(s));
        note.textContent = s && s.truncated ? opts.i18n.truncated.replace('%d', String(maxRows)) : '';
        note.hidden = !note.textContent;
    }
    sheets.forEach(function (s, i) {
        var b = el('button', 'riict-viewer-tab', s.name);
        b.type = 'button';
        b.addEventListener('click', function () { show(i); });
        tabs.appendChild(b);
    });
    tabs.hidden = sheets.length < 2;
    show(0);
}

/* ======================================================================
 * PPTX
 * ==================================================================== */

var EMU_PER_PX = 9525;

function hexColor(node, theme) {
    if (!node) return null;
    var c = kid(node, 'srgbClr');
    if (c) return '#' + c.getAttribute('val');
    c = kid(node, 'schemeClr');
    if (c) {
        var v = c.getAttribute('val');
        var map = { tx1: 'dk1', tx2: 'dk2', bg1: 'lt1', bg2: 'lt2' };
        v = map[v] || v;
        return theme[v] ? '#' + theme[v] : null;
    }
    c = kid(node, 'sysClr');
    if (c) return '#' + (c.getAttribute('lastClr') || '000000');
    c = kid(node, 'prstClr');
    if (c) return c.getAttribute('val');
    return null;
}

function xfrmOf(sp) {
    var x = all(sp, 'xfrm')[0];
    if (!x) return null;
    var off = kid(x, 'off'), ext = kid(x, 'ext');
    if (!off || !ext) return null;
    return {
        x: parseInt(off.getAttribute('x'), 10) || 0, y: parseInt(off.getAttribute('y'), 10) || 0,
        w: parseInt(ext.getAttribute('cx'), 10) || 0, h: parseInt(ext.getAttribute('cy'), 10) || 0,
        rot: parseInt(x.getAttribute('rot') || '0', 10) / 60000
    };
}

function phKey(sp) {
    var ph = all(sp, 'ph')[0];
    if (!ph) return null;
    return { type: ph.getAttribute('type') || 'body', idx: ph.getAttribute('idx') };
}

function findPh(doc, key) {
    if (!doc || !key) return null;
    var sps = all(doc, 'sp');
    var byIdx = null, byType = null;
    sps.forEach(function (sp) {
        var k = phKey(sp);
        if (!k) return;
        if (key.idx !== null && k.idx === key.idx && !byIdx) byIdx = sp;
        if (k.type === key.type && !byType) byType = sp;
    });
    return byIdx || byType;
}

export async function renderPptx(ab, body, opts) {
    var zip = await opts.JSZip.loadAsync(ab);
    var presPath = 'ppt/presentation.xml';
    var pf = zip.file(presPath);
    if (!pf) throw new Error('not a valid PPTX file');
    var pres = xml(await pf.async('string'));
    var presRels = await readRels(zip, presPath);
    var sz = all(pres, 'sldSz')[0];
    var SW = sz ? parseInt(sz.getAttribute('cx'), 10) : 9144000;
    var SH = sz ? parseInt(sz.getAttribute('cy'), 10) : 6858000;

    // theme colors
    var theme = {};
    var themeRel = Object.keys(presRels).map(function (k) { return presRels[k]; }).filter(function (r) { return /theme$/.test(r.type); })[0];
    var tf = themeRel ? zip.file(themeRel.target) : zip.file('ppt/theme/theme1.xml');
    if (tf) {
        var td = xml(await tf.async('string'));
        var cs = all(td, 'clrScheme')[0];
        if (cs) {
            for (var c = cs.firstElementChild; c; c = c.nextElementSibling) {
                var col = kid(c, 'srgbClr');
                var sys = kid(c, 'sysClr');
                theme[c.localName] = col ? col.getAttribute('val') : (sys ? (sys.getAttribute('lastClr') || '000000') : '000000');
            }
        }
    }

    var cache = {};
    async function loadDoc(path) {
        if (!(path in cache)) {
            var f = zip.file(path);
            cache[path] = f ? xml(await f.async('string')) : null;
        }
        return cache[path];
    }
    var blobs = [];
    async function mediaUrl(path) {
        var f = zip.file(path);
        if (!f) return null;
        var ext = path.split('.').pop().toLowerCase();
        var types = { png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', gif: 'image/gif', svg: 'image/svg+xml', bmp: 'image/bmp', webp: 'image/webp' };
        if (!types[ext]) return null;
        var url = URL.createObjectURL(new Blob([await f.async('arraybuffer')], { type: types[ext] }));
        blobs.push(url);
        return url;
    }

    body.innerHTML = '';
    body.classList.add('is-doc');
    var list = el('div', 'riict-viewer-pptx');
    body.appendChild(list);
    var width = Math.max(320, Math.min(1000, (body.clientWidth || 1000) - 40));
    var scale = width / (SW / EMU_PER_PX);
    function px(emu) { return (emu / EMU_PER_PX * scale) + 'px'; }

    var phDocs = [];
    var ids = all(pres, 'sldId');
    for (var i = 0; i < ids.length; i++) {
        var rel = presRels[relAttr(ids[i], 'id')];
        if (!rel) continue;
        var slidePath = rel.target;
        var slide = await loadDoc(slidePath);
        if (!slide) continue;
        var srels = await readRels(zip, slidePath);
        var layoutRel = Object.keys(srels).map(function (k) { return srels[k]; }).filter(function (r) { return /slideLayout$/.test(r.type); })[0];
        var layout = layoutRel ? await loadDoc(layoutRel.target) : null;
        var lrels = layoutRel ? await readRels(zip, layoutRel.target) : {};
        var masterRel = Object.keys(lrels).map(function (k) { return lrels[k]; }).filter(function (r) { return /slideMaster$/.test(r.type); })[0];
        var master = masterRel ? await loadDoc(masterRel.target) : null;

        var page = el('div', 'riict-viewer-slide');
        page.style.position = 'relative';
        page.style.width = width + 'px';
        page.style.height = (SH / EMU_PER_PX * scale) + 'px';
        page.style.overflow = 'hidden';
        page.style.background = '#fff';
        page.style.margin = '0 auto 16px';
        page.style.boxShadow = '0 1px 4px rgba(0,0,0,.25)';
        [master, layout, slide].forEach(function (d) {
            var bg = d ? all(d, 'bg')[0] : null;
            var fill = bg ? all(bg, 'solidFill')[0] : null;
            var colr = hexColor(fill, theme);
            if (colr) page.style.background = colr;
        });
        list.appendChild(page);

        phDocs = [layout, master].filter(Boolean);
        var tree = all(slide, 'spTree')[0];
        await drawTree(tree, page, srels, { x: 0, y: 0, sx: 1, sy: 1 });
    }

    async function drawTree(tree, page, rels, tr) {
        if (!tree) return;
        for (var n = tree.firstElementChild; n; n = n.nextElementSibling) {
            var name = n.localName;
            if (name === 'grpSp') {
                var gx = all(kid(n, 'grpSpPr'), 'xfrm')[0];
                var t2 = tr;
                if (gx) {
                    var off = kid(gx, 'off'), ext = kid(gx, 'ext'), coff = kid(gx, 'chOff'), cext = kid(gx, 'chExt');
                    if (off && ext && coff && cext) {
                        var sx = (parseInt(ext.getAttribute('cx'), 10) || 1) / (parseInt(cext.getAttribute('cx'), 10) || 1);
                        var sy = (parseInt(ext.getAttribute('cy'), 10) || 1) / (parseInt(cext.getAttribute('cy'), 10) || 1);
                        t2 = {
                            x: tr.x + (parseInt(off.getAttribute('x'), 10) - parseInt(coff.getAttribute('x'), 10) * sx) * tr.sx,
                            y: tr.y + (parseInt(off.getAttribute('y'), 10) - parseInt(coff.getAttribute('y'), 10) * sy) * tr.sy,
                            sx: tr.sx * sx, sy: tr.sy * sy
                        };
                    }
                }
                await drawTree(n, page, rels, t2);
            } else if (name === 'sp' || name === 'pic' || name === 'graphicFrame' || name === 'cxnSp') {
                await drawShape(n, page, rels, tr);
            }
        }
    }

    async function drawShape(sp, page, rels, tr) {
        var key = phKey(sp);
        var x = xfrmOf(sp);
        if (!x && key) {
            // inherit position from the layout / master placeholder
            for (var k = 0; k < phDocs.length && !x; k++) {
                var ph = findPh(phDocs[k], key);
                if (ph) x = xfrmOf(ph);
            }
        }
        if (!x) return;
        var box = el('div');
        box.style.position = 'absolute';
        box.style.left = px(tr.x + x.x * tr.sx);
        box.style.top = px(tr.y + x.y * tr.sy);
        box.style.width = px(x.w * tr.sx);
        box.style.height = px(x.h * tr.sy);
        box.style.boxSizing = 'border-box';
        box.style.overflow = 'hidden';
        if (x.rot) box.style.transform = 'rotate(' + x.rot + 'deg)';

        var spPr = kid(sp, 'spPr');
        if (spPr) {
            var fill = kid(spPr, 'solidFill');
            var fc = hexColor(fill, theme);
            if (fc) box.style.background = fc;
            var ln = kid(spPr, 'ln');
            var lc = ln ? hexColor(kid(ln, 'solidFill'), theme) : null;
            if (lc) box.style.border = Math.max(1, Math.round((parseInt(ln.getAttribute('w') || '9525', 10) / EMU_PER_PX) * scale)) + 'px solid ' + lc;
            var geom = kid(spPr, 'prstGeom');
            if (geom && geom.getAttribute('prst') === 'ellipse') box.style.borderRadius = '50%';
            if (geom && geom.getAttribute('prst') === 'roundRect') box.style.borderRadius = '8px';
        }

        if (sp.localName === 'pic') {
            var blip = all(sp, 'blip')[0];
            var r = blip ? rels[relAttr(blip, 'embed')] : null;
            var url = r && !r.external ? await mediaUrl(r.target) : null;
            if (url) {
                var img = el('img');
                img.src = url;
                img.alt = '';
                img.style.width = '100%';
                img.style.height = '100%';
                img.style.objectFit = 'fill';
                box.appendChild(img);
            }
        } else if (sp.localName === 'graphicFrame') {
            var tbl = all(sp, 'tbl')[0];
            if (tbl) {
                var t = el('table', 'riict-viewer-table');
                t.style.width = '100%';
                t.style.fontSize = Math.max(8, 14 * scale) + 'px';
                kids(tbl, 'tr').forEach(function (row) {
                    var trEl = el('tr');
                    kids(row, 'tc').forEach(function (tc) {
                        if (tc.getAttribute('hMerge') || tc.getAttribute('vMerge')) return;
                        var td = el('td', null, all(tc, 'p').map(function (p) { return all(p, 't').map(function (x) { return x.textContent; }).join(''); }).join('\n'));
                        var gs = parseInt(tc.getAttribute('gridSpan') || '1', 10);
                        if (gs > 1) td.colSpan = gs;
                        trEl.appendChild(td);
                    });
                    t.appendChild(trEl);
                });
                box.appendChild(t);
            }
        }

        var txBody = kid(sp, 'txBody');
        if (txBody) {
            var anchor = (kid(txBody, 'bodyPr') || { getAttribute: function () { return null; } }).getAttribute('anchor');
            box.style.display = 'flex';
            box.style.flexDirection = 'column';
            box.style.justifyContent = anchor === 'ctr' ? 'center' : (anchor === 'b' ? 'flex-end' : 'flex-start');
            box.style.padding = (3.6 * scale) + 'px ' + (7.2 * scale) + 'px';
            var isTitle = key && (key.type === 'title' || key.type === 'ctrTitle');
            var defSize = isTitle ? 40 : (key && key.type === 'subTitle' ? 24 : 18);
            kids(txBody, 'p').forEach(function (p) {
                var pEl = el('p');
                pEl.style.margin = '0';
                pEl.style.lineHeight = '1.15';
                var pPr = kid(p, 'pPr');
                var algn = pPr ? pPr.getAttribute('algn') : null;
                pEl.style.textAlign = algn === 'ctr' ? 'center' : (algn === 'r' ? 'right' : (algn === 'just' ? 'justify' : 'left'));
                var lvl = pPr ? parseInt(pPr.getAttribute('lvl') || '0', 10) : 0;
                if (lvl) pEl.style.paddingLeft = (lvl * 24 * scale) + 'px';
                var bullet = pPr && kid(pPr, 'buChar') ? kid(pPr, 'buChar').getAttribute('char') : (!isTitle && key && key.type === 'body' && !(pPr && kid(pPr, 'buNone')) ? '•' : '');
                var runs = kids(p, 'r').concat(kids(p, 'fld'));
                var size = defSize;
                if (!runs.length) {
                    var end = kid(p, 'endParaRPr');
                    if (end && end.getAttribute('sz')) size = parseInt(end.getAttribute('sz'), 10) / 100;
                    pEl.style.fontSize = (size * scale * 1.333) + 'px';
                    pEl.appendChild(document.createElement('br'));
                    box.appendChild(pEl);
                    return;
                }
                if (bullet) pEl.appendChild(el('span', null, bullet + ' '));
                runs.forEach(function (r) {
                    var rPr = kid(r, 'rPr');
                    var t = kid(r, 't');
                    var span = el('span', null, t ? t.textContent : '');
                    var s = rPr && rPr.getAttribute('sz') ? parseInt(rPr.getAttribute('sz'), 10) / 100 : size;
                    span.style.fontSize = (s * scale * 1.333) + 'px';
                    if (rPr) {
                        if (rPr.getAttribute('b') === '1') span.style.fontWeight = 'bold';
                        if (rPr.getAttribute('i') === '1') span.style.fontStyle = 'italic';
                        if (rPr.getAttribute('u') && rPr.getAttribute('u') !== 'none') span.style.textDecoration = 'underline';
                        var cc = hexColor(kid(rPr, 'solidFill'), theme);
                        if (cc) span.style.color = cc;
                    }
                    pEl.appendChild(span);
                });
                box.appendChild(pEl);
            });
        }
        page.appendChild(box);
    }

    return function cleanup() { blobs.forEach(function (u) { URL.revokeObjectURL(u); }); };
}
