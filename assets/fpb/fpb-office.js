/**
 * RIICT Intranet – Excel and PowerPoint functions for the editor.
 *
 *  - Calculating tables: formulas in table cells (=SUMME(B2:B5), =B2*C2,
 *    WENN, RUNDEN …), number formats (CHF, %, date …), cell colour,
 *    AutoSum. Excel files (.xlsx, .csv) open as calculating tables.
 *  - Slides: 16:9 slide element with freely placed text boxes, pictures
 *    and shapes, presentation mode (full screen). PowerPoint files (.pptx)
 *    open as slides.
 *
 * Registered as editor extension (window.RIICT_FPB_extensions), as element
 * type "slide" (window.RIICT_FPB_types) and as settings hook
 * (window.RIICT_FPB_settings). Settings: window.RIICT_FPB_CFG.
 */
(function () {
  "use strict";

  var CFG = window.RIICT_FPB_CFG || {};

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined) e.textContent = text;
    return e;
  }

  function esc(s) {
    return String(s == null ? "" : s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }

  function round(n, d) { var f = Math.pow(10, d || 0); return Math.round(n * f) / f; }

  /* ==================================================================
   *  Numbers and formats
   * ================================================================== */

  var NUMBER_FORMATS = [["", RIICT_FPB_t("Standard")], ["n2", RIICT_FPB_t("Zahl 0.00")], ["int", RIICT_FPB_t("Ganzzahl")], ["chf", "CHF"], ["eur", "EUR"], ["pct", RIICT_FPB_t("Prozent")], ["date", "Datum"]];
  var EXCEL_EPOCH = Date.UTC(1899, 11, 30);

  function group(n, dec) {
    try {
      return n.toLocaleString("de-CH", { minimumFractionDigits: dec, maximumFractionDigits: dec });
    } catch (e) {
      return n.toFixed(dec);
    }
  }

  function serialToDate(n) {
    var d = new Date(EXCEL_EPOCH + Math.round(n) * 86400000);
    return ("0" + d.getUTCDate()).slice(-2) + "." + ("0" + (d.getUTCMonth() + 1)).slice(-2) + "." + d.getUTCFullYear();
  }

  function dateToSerial(d, m, y) {
    if (y < 100) y += 2000;
    return Math.round((Date.UTC(y, m - 1, d) - EXCEL_EPOCH) / 86400000);
  }

  function formatValue(v, nf) {
    if (v && v.err) return v.err;
    if (typeof v === "boolean") return v ? "WAHR" : "FALSCH";
    if (typeof v !== "number") return v == null ? "" : String(v);
    if (!isFinite(v)) return "#ZAHL!";
    switch (nf) {
      case "n2": return group(v, 2);
      case "int": return group(round(v, 0), 0);
      case "chf": return "CHF " + group(v, 2);
      case "eur": return "€ " + group(v, 2);
      case "pct":
        var p = round(v * 100, 2);
        return String(p).replace(/(\.\d*?)0+$/, "$1").replace(/\.$/, "") + " %";
      case "date": return serialToDate(v);
      default:
        var g = round(v, 10);
        return Math.abs(g) >= 1e15 ? g.toExponential(6) : String(g);
    }
  }

  /** Number of a cell text ("CHF 1’200.50", "8.1 %", "24.10.2026") or null. */
  function parseNumber(text) {
    var t = String(text == null ? "" : text).replace(/[   ​\s’'`]/g, "");
    if (!t) return null;
    var dm = /^(\d{1,2})\.(\d{1,2})\.(\d{2,4})$/.exec(t);
    if (dm) return dateToSerial(+dm[1], +dm[2], +dm[3]);
    t = t.replace(/^(CHF|Fr\.|SFr\.|EUR|€|\$|USD)/i, "").replace(/(CHF|Fr\.|EUR|€|\.-|\.–)$/i, "");
    var pct = /%$/.test(t);
    if (pct) t = t.slice(0, -1);
    if (/^[+-]?\d{1,3}(\.\d{3})+,\d+$/.test(t)) t = t.replace(/\./g, "").replace(",", ".");
    else if (/^[+-]?\d+,\d+$/.test(t)) t = t.replace(",", ".");
    else if (/^[+-]?\d{1,3}(,\d{3})+(\.\d+)?$/.test(t)) t = t.replace(/,/g, "");
    if (!/^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i.test(t)) return null;
    var n = parseFloat(t);
    return pct ? n / 100 : n;
  }

  /* ==================================================================
   *  Formulas
   * ================================================================== */

  function colName(i) {
    var s = "";
    i++;
    while (i > 0) { var m = (i - 1) % 26; s = String.fromCharCode(65 + m) + s; i = Math.floor((i - 1) / 26); }
    return s;
  }

  function colIndex(name) {
    var n = 0;
    for (var i = 0; i < name.length; i++) n = n * 26 + (name.charCodeAt(i) - 64);
    return n - 1;
  }

  function FErr(code) { this.err = code; }

  function tokenize(src) {
    var out = [], i = 0, m;
    var re = {
      ws: /^\s+/,
      num: /^(\d+\.?\d*|\.\d+)(e[+-]?\d+)?/i,
      str: /^"((?:[^"]|"")*)"/,
      ref: /^\$?([A-Z]{1,3})\$?(\d+)(?![A-Z0-9_(])/i,
      fn: /^([A-Z_][A-Z0-9_.]*)\s*\(/i,
      name: /^([A-Z_][A-Z0-9_.]*)/i,
      op: /^(<>|<=|>=|[-+*/^&=<>%:(),;])/
    };
    while (i < src.length) {
      var rest = src.slice(i);
      if ((m = re.ws.exec(rest))) { i += m[0].length; continue; }
      if ((m = re.str.exec(rest))) { out.push({ t: "str", v: m[1].replace(/""/g, '"') }); i += m[0].length; continue; }
      if ((m = re.ref.exec(rest))) { out.push({ t: "ref", c: colIndex(m[1].toUpperCase()), r: +m[2] - 1 }); i += m[0].length; continue; }
      if ((m = re.num.exec(rest))) { out.push({ t: "num", v: parseFloat(m[0]) }); i += m[0].length; continue; }
      if ((m = re.fn.exec(rest))) { out.push({ t: "fn", v: m[1].toUpperCase().replace(/^_XLFN\./, "") }); i += m[0].length; continue; }
      if ((m = re.name.exec(rest))) { out.push({ t: "name", v: m[1].toUpperCase() }); i += m[0].length; continue; }
      if ((m = re.op.exec(rest))) { out.push({ t: "op", v: m[0] }); i += m[0].length; continue; }
      throw new FErr("#NAME?");
    }
    return out;
  }

  function parseFormula(src) {
    var toks = tokenize(src), p = 0;
    function peek() { return toks[p]; }
    function isOp(v) { var t = toks[p]; return t && t.t === "op" && t.v === v; }
    function take() { return toks[p++]; }
    function expect(v) { if (!isOp(v)) throw new FErr("#WERT!"); p++; }

    function cmp() {
      var a = concat();
      while (peek() && peek().t === "op" && /^(=|<>|<|>|<=|>=)$/.test(peek().v)) { var o = take().v; a = { k: "bin", o: o, a: a, b: concat() }; }
      return a;
    }
    function concat() {
      var a = add();
      while (isOp("&")) { take(); a = { k: "bin", o: "&", a: a, b: add() }; }
      return a;
    }
    function add() {
      var a = mul();
      while (isOp("+") || isOp("-")) { var o = take().v; a = { k: "bin", o: o, a: a, b: mul() }; }
      return a;
    }
    function mul() {
      var a = pow();
      while (isOp("*") || isOp("/")) { var o = take().v; a = { k: "bin", o: o, a: a, b: pow() }; }
      return a;
    }
    function pow() {
      var a = unary();
      while (isOp("^")) { take(); a = { k: "bin", o: "^", a: a, b: unary() }; }
      return a;
    }
    function unary() {
      if (isOp("-")) { take(); return { k: "neg", a: unary() }; }
      if (isOp("+")) { take(); return unary(); }
      return postfix();
    }
    function postfix() {
      var a = primary();
      while (isOp("%")) { take(); a = { k: "pct", a: a }; }
      return a;
    }
    function primary() {
      var t = take();
      if (!t) throw new FErr("#WERT!");
      if (t.t === "num") return { k: "num", v: t.v };
      if (t.t === "str") return { k: "str", v: t.v };
      if (t.t === "ref") {
        if (isOp(":")) {
          take();
          var e = take();
          if (!e || e.t !== "ref") throw new FErr("#BEZUG!");
          return { k: "range", c1: Math.min(t.c, e.c), r1: Math.min(t.r, e.r), c2: Math.max(t.c, e.c), r2: Math.max(t.r, e.r) };
        }
        return { k: "ref", c: t.c, r: t.r };
      }
      if (t.t === "name") {
        if (/^(TRUE|WAHR)$/.test(t.v)) return { k: "bool", v: true };
        if (/^(FALSE|FALSCH)$/.test(t.v)) return { k: "bool", v: false };
        throw new FErr("#NAME?");
      }
      if (t.t === "fn") {
        var args = [];
        if (!isOp(")")) {
          for (;;) {
            if (isOp(";") || isOp(",")) args.push({ k: "empty" });
            else args.push(cmp());
            if (isOp(";") || isOp(",")) { take(); continue; }
            break;
          }
        }
        expect(")");
        return { k: "fn", n: t.v, args: args };
      }
      if (t.t === "op" && t.v === "(") { var x = cmp(); expect(")"); return x; }
      throw new FErr("#WERT!");
    }
    var ast = cmp();
    if (p < toks.length) throw new FErr("#WERT!");
    return ast;
  }

  function num(v) {
    if (v instanceof FErr) throw v;
    if (typeof v === "number") return v;
    if (typeof v === "boolean") return v ? 1 : 0;
    if (v === "" || v == null) return 0;
    var n = parseNumber(v);
    if (n === null) throw new FErr("#WERT!");
    return n;
  }

  function flat(args, ctx) {
    var out = [];
    args.forEach(function (a) {
      if (a.k === "range") {
        for (var r = a.r1; r <= a.r2; r++) for (var c = a.c1; c <= a.c2; c++) {
          var v = ctx.get(c, r);
          if (v instanceof FErr) throw v;
          out.push({ v: v, fromRef: true });
        }
      } else if (a.k === "ref") {
        var w = ctx.get(a.c, a.r);
        if (w instanceof FErr) throw w;
        out.push({ v: w, fromRef: true });
      } else if (a.k !== "empty") {
        out.push({ v: evalNode(a, ctx), fromRef: false });
      }
    });
    return out;
  }

  function numbers(args, ctx) {
    var out = [];
    flat(args, ctx).forEach(function (x) {
      if (typeof x.v === "number") out.push(x.v);
      else if (!x.fromRef) out.push(num(x.v));
    });
    return out;
  }

  function truthy(v) {
    if (v instanceof FErr) throw v;
    if (typeof v === "string") { if (/^(WAHR|TRUE)$/i.test(v)) return true; if (/^(FALSCH|FALSE|)$/i.test(v)) return false; return num(v) !== 0; }
    return !!v;
  }

  var FN = {
    SUM: function (a, c) { return numbers(a, c).reduce(function (s, x) { return s + x; }, 0); },
    AVERAGE: function (a, c) { var n = numbers(a, c); if (!n.length) throw new FErr("#DIV/0!"); return FN.SUM(a, c) / n.length; },
    MIN: function (a, c) { var n = numbers(a, c); return n.length ? Math.min.apply(null, n) : 0; },
    MAX: function (a, c) { var n = numbers(a, c); return n.length ? Math.max.apply(null, n) : 0; },
    COUNT: function (a, c) { return numbers(a, c).length; },
    COUNTA: function (a, c) { return flat(a, c).filter(function (x) { return x.v !== "" && x.v != null; }).length; },
    PRODUCT: function (a, c) { return numbers(a, c).reduce(function (s, x) { return s * x; }, 1); },
    ROUND: function (a, c) { return round(num(evalNode(a[0], c)), a[1] ? num(evalNode(a[1], c)) : 0); },
    ROUNDUP: function (a, c) { var f = Math.pow(10, a[1] ? num(evalNode(a[1], c)) : 0), x = num(evalNode(a[0], c)); return (x < 0 ? -Math.ceil(-x * f - 1e-9) : Math.ceil(x * f - 1e-9)) / f; },
    ROUNDDOWN: function (a, c) { var f = Math.pow(10, a[1] ? num(evalNode(a[1], c)) : 0), x = num(evalNode(a[0], c)); return (x < 0 ? -Math.floor(-x * f + 1e-9) : Math.floor(x * f + 1e-9)) / f; },
    INT: function (a, c) { return Math.floor(num(evalNode(a[0], c))); },
    ABS: function (a, c) { return Math.abs(num(evalNode(a[0], c))); },
    SQRT: function (a, c) { var x = num(evalNode(a[0], c)); if (x < 0) throw new FErr("#ZAHL!"); return Math.sqrt(x); },
    POWER: function (a, c) { return Math.pow(num(evalNode(a[0], c)), num(evalNode(a[1], c))); },
    MOD: function (a, c) { var d = num(evalNode(a[1], c)); if (!d) throw new FErr("#DIV/0!"); var x = num(evalNode(a[0], c)); return x - d * Math.floor(x / d); },
    IF: function (a, c) { return truthy(evalNode(a[0], c)) ? (a[1] ? evalNode(a[1], c) : true) : (a[2] ? evalNode(a[2], c) : false); },
    AND: function (a, c) { return flat(a, c).every(function (x) { return truthy(x.v); }); },
    OR: function (a, c) { return flat(a, c).some(function (x) { return truthy(x.v); }); },
    NOT: function (a, c) { return !truthy(evalNode(a[0], c)); },
    TODAY: function () { var d = new Date(); return dateToSerial(d.getDate(), d.getMonth() + 1, d.getFullYear()); },
    CONCAT: function (a, c) { return flat(a, c).map(function (x) { return x.v instanceof FErr ? "" : formatValue(x.v, ""); }).join(""); }
  };
  var ALIAS = { SUMME: "SUM", MITTELWERT: "AVERAGE", ANZAHL: "COUNT", ANZAHL2: "COUNTA", PRODUKT: "PRODUCT", RUNDEN: "ROUND", AUFRUNDEN: "ROUNDUP", ABRUNDEN: "ROUNDDOWN", GANZZAHL: "INT", WURZEL: "SQRT", POTENZ: "POWER", REST: "MOD", WENN: "IF", UND: "AND", ODER: "OR", NICHT: "NOT", HEUTE: "TODAY", VERKETTEN: "CONCAT", CONCATENATE: "CONCAT", MIN: "MIN", MAX: "MAX" };

  function fnOf(name) { return FN[name] || FN[ALIAS[name]] || null; }

  function evalNode(n, ctx) {
    switch (n.k) {
      case "num": case "str": case "bool": return n.v;
      case "empty": return "";
      case "ref": var v = ctx.get(n.c, n.r); if (v instanceof FErr) throw v; return v;
      case "range": throw new FErr("#WERT!");
      case "neg": return -num(evalNode(n.a, ctx));
      case "pct": return num(evalNode(n.a, ctx)) / 100;
      case "fn":
        var f = fnOf(n.n);
        if (!f) throw new FErr("#NAME?");
        return f(n.args, ctx);
      case "bin":
        var a = evalNode(n.a, ctx), b = evalNode(n.b, ctx);
        switch (n.o) {
          case "+": return num(a) + num(b);
          case "-": return num(a) - num(b);
          case "*": return num(a) * num(b);
          case "/": if (num(b) === 0) throw new FErr("#DIV/0!"); return num(a) / num(b);
          case "^": return Math.pow(num(a), num(b));
          case "&": return formatValue(a, "") + formatValue(b, "");
          default:
            var x = a, y = b;
            if (typeof x !== typeof y) { var nx = typeof x === "number" ? x : parseNumber(x), ny = typeof y === "number" ? y : parseNumber(y); if (nx !== null && ny !== null) { x = nx; y = ny; } }
            if (typeof x === "string" && typeof y === "string") { x = x.toLowerCase(); y = y.toLowerCase(); }
            switch (n.o) {
              case "=": return x === y;
              case "<>": return x !== y;
              case "<": return x < y;
              case ">": return x > y;
              case "<=": return x <= y;
              case ">=": return x >= y;
            }
        }
    }
    throw new FErr("#WERT!");
  }

  /** Functions used in a formula that this engine does not know (for the import). */
  function unknownFunctions(src) {
    var out = [];
    try {
      tokenize(src).forEach(function (t) { if (t.t === "fn" && !fnOf(t.v)) out.push(t.v); });
    } catch (e) { out.push("?"); }
    return out;
  }

  /* ---------- tables ---------- */

  /** Matrix [row][col] -> cell, respecting colspan/rowspan. */
  function tableGrid(table) {
    var m = [], pos = new Map();
    Array.prototype.forEach.call(table.rows, function (tr, r) {
      m[r] = m[r] || [];
      var c = 0;
      Array.prototype.forEach.call(tr.cells, function (cell) {
        while (m[r][c]) c++;
        var cs = cell.colSpan || 1, rs = cell.rowSpan || 1;
        pos.set(cell, { r: r, c: c });
        for (var dr = 0; dr < rs; dr++) {
          m[r + dr] = m[r + dr] || [];
          for (var dc = 0; dc < cs; dc++) m[r + dr][c + dc] = cell;
        }
        c += cs;
      });
    });
    return { m: m, pos: pos };
  }

  function cellText(cell) {
    return (cell.textContent || "").replace(/[​]/g, "").trim();
  }

  function isFormulaCell(cell) { return cell.hasAttribute("data-f"); }

  /** Recalculates all formulas of a table. `editing` stays untouched (it shows the formula). */
  function recalcTable(table, editing) {
    var g = tableGrid(table);
    var cache = new Map(), busy = new Set();
    function valueOf(cell) {
      if (!cell) return "";
      if (cache.has(cell)) return cache.get(cell);
      var v;
      if (isFormulaCell(cell)) {
        if (busy.has(cell)) return new FErr("#ZIRKEL!");
        busy.add(cell);
        try {
          var ast = parseFormula(String(cell.getAttribute("data-f")).replace(/^=/, ""));
          v = evalNode(ast, ctx);
          if (v === "" || v == null) v = 0;
        } catch (err) {
          v = err instanceof FErr ? err : new FErr("#WERT!");
        }
        busy.delete(cell);
      } else {
        var t = cellText(cell);
        var n = parseNumber(t);
        v = n !== null ? n : t;
      }
      cache.set(cell, v);
      return v;
    }
    var ctx = { get: function (c, r) { var row = g.m[r]; return valueOf(row ? row[c] : null); } };
    table.querySelectorAll("td[data-f], th[data-f]").forEach(function (cell) {
      if (cell === editing) return;
      var v = valueOf(cell);
      var txt = v instanceof FErr ? v.err : formatValue(v, cell.getAttribute("data-nf") || "");
      if (cell.textContent !== txt) cell.textContent = txt;
      cell.classList.toggle("fpb-cell-err", v instanceof FErr);
    });
  }

  /** Re-formats a plain number cell according to its number format. */
  function reformatCell(cell) {
    if (isFormulaCell(cell)) return;
    var nf = cell.getAttribute("data-nf");
    if (!nf) return;
    var n = parseNumber(cellText(cell));
    if (n === null) return;
    var txt = formatValue(n, nf);
    if (cellText(cell) !== txt) cell.textContent = txt;
  }

  function cellAddress(cell) {
    var table = cell.closest("table");
    var p = tableGrid(table).pos.get(cell);
    return p ? colName(p.c) + (p.r + 1) : "";
  }

  /** =SUMME(...) over the numbers above (or left of) the cell. */
  function autoSumFormula(cell) {
    var table = cell.closest("table"), g = tableGrid(table), p = g.pos.get(cell);
    if (!p) return "=SUMME()";
    function isNum(c) { return c && (isFormulaCell(c) || parseNumber(cellText(c)) !== null); }
    var r = p.r - 1;
    while (r >= 0 && !isNum(g.m[r] && g.m[r][p.c])) r--;
    if (r >= 0) {
      var end = r;
      while (r - 1 >= 0 && isNum(g.m[r - 1] && g.m[r - 1][p.c])) r--;
      return "=SUMME(" + colName(p.c) + (r + 1) + ":" + colName(p.c) + (end + 1) + ")";
    }
    var c = p.c - 1;
    while (c >= 0 && !isNum(g.m[p.r][c])) c--;
    if (c >= 0) {
      var cend = c;
      while (c - 1 >= 0 && isNum(g.m[p.r][c - 1])) c--;
      return "=SUMME(" + colName(c) + (p.r + 1) + ":" + colName(cend) + (p.r + 1) + ")";
    }
    return "=SUMME()";
  }

  /* ==================================================================
   *  Images
   * ================================================================== */

  var IMG_MIME = { png: "image/png", jpg: "image/jpeg", jpeg: "image/jpeg", gif: "image/gif", webp: "image/webp", bmp: "image/bmp" };

  /** Image bytes -> data URL (PNG/JPEG), longest side at most `max` px. */
  function imageDataUrl(bytes, ext, max) {
    var mime = IMG_MIME[(ext || "").toLowerCase()];
    if (!mime) return Promise.resolve(null);
    return new Promise(function (resolve) {
      var url = URL.createObjectURL(new Blob([bytes], { type: mime }));
      var img = new Image();
      img.onload = function () {
        var w = img.naturalWidth, h = img.naturalHeight, f = Math.min(1, (max || 1600) / Math.max(w, h));
        var cv = document.createElement("canvas");
        cv.width = Math.max(1, Math.round(w * f)); cv.height = Math.max(1, Math.round(h * f));
        cv.getContext("2d").drawImage(img, 0, 0, cv.width, cv.height);
        URL.revokeObjectURL(url);
        var out = mime === "image/jpeg" ? cv.toDataURL("image/jpeg", 0.85) : cv.toDataURL("image/png");
        if (out.length > 1500000 && mime !== "image/jpeg") out = cv.toDataURL("image/jpeg", 0.85);
        resolve(out);
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(null); };
      img.src = url;
    });
  }

  function readImageFile(file, max) {
    return file.arrayBuffer().then(function (ab) { return imageDataUrl(ab, (file.name.split(".").pop() || "").toLowerCase(), max); });
  }

  function pickFile(accept) {
    return new Promise(function (resolve) {
      var input = document.createElement("input");
      input.type = "file";
      input.accept = accept;
      input.addEventListener("change", function () { resolve(input.files && input.files[0] ? input.files[0] : null); });
      input.click();
    });
  }

  /* ==================================================================
   *  ZIP / XML helpers (JSZip from assets/vendor/office)
   * ================================================================== */

  var jszipPromise = null;
  function loadJSZip() {
    if (window.JSZip) return Promise.resolve(window.JSZip);
    if (jszipPromise) return jszipPromise;
    jszipPromise = import(CFG.jszip).then(function (m) { return m.default || m.JSZip || window.JSZip; });
    return jszipPromise;
  }

  function xml(str) { return new DOMParser().parseFromString(str || "<x/>", "application/xml"); }
  function kids(node, name) { return node ? Array.prototype.filter.call(node.childNodes, function (n) { return n.nodeType === 1 && n.localName === name; }) : []; }
  function kid(node, name) { return kids(node, name)[0] || null; }
  function all(node, name) { return node ? Array.prototype.slice.call(node.getElementsByTagNameNS("*", name)) : []; }
  function first(node, name) { return all(node, name)[0] || null; }
  function attr(node, name) {
    if (!node) return null;
    if (node.hasAttribute(name)) return node.getAttribute(name);
    for (var i = 0; i < node.attributes.length; i++) if (node.attributes[i].localName === name) return node.attributes[i].value;
    return null;
  }

  /** r:id of a node (relationship id, not the plain "id" attribute). */
  function rid(node) {
    if (!node) return null;
    var v = node.getAttributeNS("http://schemas.openxmlformats.org/officeDocument/2006/relationships", "id");
    return v || node.getAttribute("r:id");
  }

  function readText(zip, path) { var f = zip.file(path); return f ? f.async("string") : Promise.resolve(null); }

  function relsOf(zip, partPath) {
    var dir = partPath.replace(/[^/]*$/, ""), name = partPath.replace(/^.*\//, "");
    return readText(zip, dir + "_rels/" + name + ".rels").then(function (s) {
      var map = {};
      if (!s) return map;
      all(xml(s), "Relationship").forEach(function (r) {
        var target = r.getAttribute("Target") || "";
        var mode = r.getAttribute("TargetMode");
        map[r.getAttribute("Id")] = { type: r.getAttribute("Type") || "", target: mode === "External" ? target : resolvePath(dir, target), external: mode === "External" };
      });
      return map;
    });
  }

  function resolvePath(dir, target) {
    if (target.charAt(0) === "/") return target.slice(1);
    var parts = (dir + target).split("/"), out = [];
    parts.forEach(function (p) { if (p === "..") out.pop(); else if (p !== "." && p !== "") out.push(p); });
    return out.join("/");
  }

  /* ==================================================================
   *  Excel import (.xlsx, .csv)
   * ================================================================== */

  var MAX_ROWS = 500, MAX_COLS = 40;
  var BUILTIN_NF = { 0: "", 1: "0", 2: "0.00", 3: "#,##0", 4: "#,##0.00", 9: "0%", 10: "0.00%", 14: "dd.mm.yyyy", 15: "d-mmm-yy", 16: "d-mmm", 17: "mmm-yy", 22: "d.m.yy h:mm", 37: "#,##0", 38: "#,##0", 39: "#,##0.00", 40: "#,##0.00", 44: "#,##0.00", 49: "@" };

  function nfFromCode(code) {
    if (!code || code === "General" || code === "@") return "";
    var c = code.replace(/"[^"]*"|\[[^\]]*\]|\\./g, function (m) { return /CHF|Fr\./i.test(m) ? "CHF" : (/€|EUR/.test(m) ? "EUR" : ""); });
    if (/CHF|Fr\./i.test(code)) return "chf";
    if (/€|EUR/.test(code)) return "eur";
    if (/%/.test(c)) return "pct";
    if (/[dmy]/i.test(c) && !/0/.test(c)) return "date";
    if (/0\.0/.test(c)) return "n2";
    if (/#,##0|^0$/.test(c)) return "int";
    return "";
  }

  function argb(rgb) {
    if (!rgb || rgb.length < 6) return null;
    var hex = rgb.length === 8 ? rgb.slice(2) : rgb;
    return /^[0-9a-f]{6}$/i.test(hex) ? "#" + hex.toLowerCase() : null;
  }

  /** Shifts the relative references of a shared formula by (dr, dc). */
  function shiftFormula(f, dr, dc) {
    return f.replace(/("(?:[^"]|"")*")|(\$?)([A-Z]{1,3})(\$?)(\d+)(?![A-Z0-9_(])/g, function (m, str, cAbs, col, rAbs, row) {
      if (str) return str;
      var c = colIndex(col), r = +row - 1;
      if (!cAbs) c += dc;
      if (!rAbs) r += dr;
      if (c < 0 || r < 0) return "#BEZUG!";
      return cAbs + colName(c) + rAbs + (r + 1);
    });
  }

  function xlsxToSheets(ab) {
    var warnings = [];
    return loadJSZip().then(function (JSZip) { return JSZip.loadAsync(ab); }).then(function (zip) {
      return Promise.all([
        readText(zip, "xl/workbook.xml"),
        relsOf(zip, "xl/workbook.xml"),
        readText(zip, "xl/sharedStrings.xml"),
        readText(zip, "xl/styles.xml")
      ]).then(function (res) {
        var wb = xml(res[0]), rels = res[1];
        var shared = all(xml(res[2]), "si").map(function (si) { return all(si, "t").map(function (t) { return t.textContent; }).join(""); });
        var st = xml(res[3]);
        var numFmts = {};
        all(st, "numFmt").forEach(function (n) { numFmts[n.getAttribute("numFmtId")] = n.getAttribute("formatCode"); });
        var fonts = kids(first(st, "fonts"), "font").map(function (f) {
          var color = kid(f, "color");
          return { b: !!kid(f, "b") && attr(kid(f, "b"), "val") !== "0", i: !!kid(f, "i") && attr(kid(f, "i"), "val") !== "0", u: !!kid(f, "u"), color: color ? argb(attr(color, "rgb")) : null };
        });
        var fills = kids(first(st, "fills"), "fill").map(function (f) {
          var pf = kid(f, "patternFill");
          if (!pf || attr(pf, "patternType") !== "solid") return null;
          var fg = kid(pf, "fgColor");
          return fg ? argb(attr(fg, "rgb")) : null;
        });
        var xfs = kids(first(st, "cellXfs"), "xf").map(function (x) {
          var id = attr(x, "numFmtId") || "0";
          var al = kid(x, "alignment");
          return {
            nf: nfFromCode(numFmts[id] !== undefined ? numFmts[id] : BUILTIN_NF[id]),
            font: fonts[+attr(x, "fontId") || 0] || {},
            fill: fills[+attr(x, "fillId") || 0] || null,
            align: al ? attr(al, "horizontal") : null
          };
        });
        var sheets = all(wb, "sheet").filter(function (s) { return attr(s, "state") !== "hidden"; });
        return Promise.all(sheets.map(function (s) {
          var rel = rels[rid(s)];
          return rel ? readText(zip, rel.target).then(function (txt) { return { name: s.getAttribute("name"), doc: xml(txt) }; }) : null;
        })).then(function (list) {
          return list.filter(Boolean).map(function (sh) { return sheetModel(sh, shared, xfs, warnings); });
        });
      });
    }).then(function (sheets) { return { sheets: sheets.filter(function (s) { return s.rows.length; }), warnings: warnings }; });
  }

  function sheetModel(sh, shared, xfs, warnings) {
    var cells = {}, minR = Infinity, minC = Infinity, maxR = -1, maxC = -1, sharedF = {};
    all(sh.doc, "c").forEach(function (c) {
      var ref = /^([A-Z]+)(\d+)$/.exec(c.getAttribute("r") || "");
      if (!ref) return;
      var col = colIndex(ref[1]), row = +ref[2] - 1;
      var t = c.getAttribute("t"), s = +(c.getAttribute("s") || 0);
      var vEl = kid(c, "v"), fEl = kid(c, "f"), isEl = kid(c, "is");
      var v = vEl ? vEl.textContent : null;
      var val;
      if (t === "s") val = shared[+v] || "";
      else if (t === "inlineStr") val = isEl ? all(isEl, "t").map(function (x) { return x.textContent; }).join("") : "";
      else if (t === "b") val = v === "1";
      else if (t === "str" || t === "e") val = v || "";
      else val = v === null || v === "" ? "" : parseFloat(v);
      var f = null;
      if (fEl) {
        f = fEl.textContent || "";
        var si = fEl.getAttribute("si");
        if (fEl.getAttribute("t") === "shared" && si !== null) {
          if (f) sharedF[si] = { f: f, r: row, c: col };
          else if (sharedF[si]) f = shiftFormula(sharedF[si].f, row - sharedF[si].r, col - sharedF[si].c);
        }
      }
      var xf = xfs[s] || {};
      if (val === "" && !f && !xf.fill) return;
      cells[row + ":" + col] = { v: val, f: f, xf: xf };
      if (val !== "" || f) {
        minR = Math.min(minR, row); minC = Math.min(minC, col); maxR = Math.max(maxR, row); maxC = Math.max(maxC, col);
      }
    });
    if (maxR < 0) return { name: sh.name, rows: [] };
    if (maxR - minR + 1 > MAX_ROWS) { warnings.push(RIICT_FPB_t("Blatt „") + sh.name + RIICT_FPB_t("“: nur die ersten ") + MAX_ROWS + RIICT_FPB_t(" Zeilen übernommen.")); maxR = minR + MAX_ROWS - 1; }
    if (maxC - minC + 1 > MAX_COLS) { warnings.push(RIICT_FPB_t("Blatt „") + sh.name + RIICT_FPB_t("“: nur die ersten ") + MAX_COLS + RIICT_FPB_t(" Spalten übernommen.")); maxC = minC + MAX_COLS - 1; }
    var merges = {}, covered = {};
    all(sh.doc, "mergeCell").forEach(function (m) {
      var r = /^([A-Z]+)(\d+):([A-Z]+)(\d+)$/.exec(m.getAttribute("ref") || "");
      if (!r) return;
      var c1 = colIndex(r[1]), r1 = +r[2] - 1, c2 = colIndex(r[3]), r2 = +r[4] - 1;
      merges[r1 + ":" + c1] = { cs: c2 - c1 + 1, rs: r2 - r1 + 1 };
      for (var y = r1; y <= r2; y++) for (var x = c1; x <= c2; x++) if (y !== r1 || x !== c1) covered[y + ":" + x] = true;
    });
    var widths = {};
    all(sh.doc, "col").forEach(function (cEl) {
      var w = parseFloat(cEl.getAttribute("width"));
      for (var i = +cEl.getAttribute("min") - 1; i <= +cEl.getAttribute("max") - 1 && i <= maxC; i++) widths[i] = w;
    });
    var dropped = 0;
    var rows = [];
    for (var r = minR; r <= maxR; r++) {
      var row = [];
      for (var c = minC; c <= maxC; c++) {
        if (covered[r + ":" + c]) { row.push(null); continue; }
        var cell = cells[r + ":" + c] || { v: "", f: null, xf: {} };
        var out = { v: cell.v, xf: cell.xf, span: merges[r + ":" + c] || null, f: null };
        if (cell.f) {
          var shifted = shiftFormula(cell.f, -minR, -minC);
          if (/!|#BEZUG|\[/.test(shifted) || unknownFunctions(shifted).length) dropped++;
          else out.f = "=" + shifted;
        }
        row.push(out);
      }
      rows.push(row);
    }
    if (dropped) warnings.push(RIICT_FPB_t("Blatt „") + sh.name + "“: " + dropped + RIICT_FPB_t(" Formel(n) mit Bezügen auf andere Blätter oder unbekannten Funktionen wurden als Wert übernommen."));
    var colW = [];
    for (var k = minC; k <= maxC; k++) colW.push(widths[k] || 9);
    return { name: sh.name, rows: rows, colW: colW };
  }

  function csvToSheets(text) {
    var sep = (text.split("\n")[0].match(/;/g) || []).length >= (text.split("\n")[0].match(/,/g) || []).length ? ";" : ",";
    if ((text.split("\n")[0].match(/\t/g) || []).length > 0) sep = "\t";
    var rows = [], row = [], cur = "", q = false;
    for (var i = 0; i < text.length; i++) {
      var ch = text[i];
      if (q) {
        if (ch === '"') { if (text[i + 1] === '"') { cur += '"'; i++; } else q = false; }
        else cur += ch;
      } else if (ch === '"') q = true;
      else if (ch === sep) { row.push(cur); cur = ""; }
      else if (ch === "\n" || ch === "\r") {
        if (ch === "\r" && text[i + 1] === "\n") i++;
        row.push(cur); rows.push(row); row = []; cur = "";
      } else cur += ch;
    }
    if (cur || row.length) { row.push(cur); rows.push(row); }
    rows = rows.filter(function (r) { return r.some(function (c) { return c !== ""; }); }).slice(0, MAX_ROWS);
    return {
      sheets: [{ name: "CSV", rows: rows.map(function (r) { return r.slice(0, MAX_COLS).map(function (v) { var n = parseNumber(v); return { v: n !== null && /^[\d\s.,'’+-]+$/.test(v.trim()) ? n : v, xf: {}, f: null }; }); }) }],
      warnings: []
    };
  }

  /** One sheet -> table widget HTML. */
  function sheetToWidget(sheet) {
    var rows = sheet.rows;
    var cols = rows.reduce(function (n, r) { return Math.max(n, r.length); }, 0);
    // first row as header when it is text only and (bold or followed by numbers)
    var head = rows.length > 1 && rows[0].every(function (c) { return !c || typeof c.v === "string" && !c.f; }) &&
      rows[0].some(function (c) { return c && c.v; }) &&
      (rows[0].every(function (c) { return !c || !c.v || (c.xf.font && c.xf.font.b); }) || rows[1].some(function (c) { return c && typeof c.v === "number"; }));
    var total = (sheet.colW || []).reduce(function (s, w) { return s + w; }, 0);
    function cellHtml(c, tag, ci) {
      if (c === null) return "";
      var styles = [], attrs = "";
      var xf = c.xf || {};
      var nf = xf.nf || "";
      if (c.f) attrs += ' data-f="' + esc(c.f) + '"';
      if (nf) attrs += ' data-nf="' + nf + '"';
      if (c.span && c.span.cs > 1) attrs += ' colspan="' + c.span.cs + '"';
      if (c.span && c.span.rs > 1) attrs += ' rowspan="' + c.span.rs + '"';
      var align = xf.align === "center" || xf.align === "right" ? xf.align : (xf.align === "left" ? "left" : (typeof c.v === "number" ? "right" : ""));
      if (align && align !== "left") styles.push("text-align:" + align);
      if (xf.fill) styles.push("background-color:" + xf.fill);
      if (xf.font && xf.font.color && xf.font.color !== "#000000") styles.push("color:" + xf.font.color);
      if (tag === "th" && sheet.colW && total && ci < sheet.colW.length) styles.push("width:" + round(sheet.colW[ci] / total * 100, 1) + "%");
      if (styles.length) attrs += ' style="' + styles.join(";") + '"';
      var txt = typeof c.v === "number" ? formatValue(c.v, nf) : (typeof c.v === "boolean" ? (c.v ? "WAHR" : "FALSCH") : String(c.v == null ? "" : c.v));
      var inner = esc(txt);
      if (xf.font && tag === "td") {
        if (xf.font.b) inner = "<strong>" + inner + "</strong>";
        if (xf.font.i) inner = "<em>" + inner + "</em>";
      }
      return "<" + tag + ' class="fpb-widget-editable"' + attrs + ">" + inner + "</" + tag + ">";
    }
    var h = '<div class="fpb-w-table-wrap"><table class="fpb-w-table fpb-tbl-grid fpb-tbl-calc">';
    var start = 0;
    if (head) {
      h += "<thead><tr>";
      for (var c = 0; c < cols; c++) h += cellHtml(rows[0][c] === undefined ? { v: "", xf: {} } : rows[0][c], "th", c);
      h += "</tr></thead>";
      start = 1;
    }
    h += "<tbody>";
    for (var r = start; r < rows.length; r++) {
      h += "<tr>";
      for (var k = 0; k < cols; k++) h += cellHtml(rows[r][k] === undefined ? { v: "", xf: {} } : rows[r][k], "td", k);
      h += "</tr>";
    }
    h += "</tbody></table></div>";
    return '<div class="fpb-widget" data-type="table"><div class="fpb-widget-content">' + h + "</div></div>";
  }

  function sheetsToHtml(res) {
    var html = "";
    res.sheets.forEach(function (s) {
      if (res.sheets.length > 1) {
        html += '<div class="fpb-widget" data-type="heading"><div class="fpb-widget-content"><h3 class="fpb-w-heading fpb-widget-editable">' + esc(s.name) + "</h3></div></div>";
      }
      html += sheetToWidget(s);
    });
    return html;
  }

  /* ==================================================================
   *  Slides
   * ================================================================== */

  var SLIDE_PT = 720; // nominal slide width in pt (10 in) – font sizes are relative to it
  function ptToCqw(pt) { return round(pt / SLIDE_PT * 100, 3) + "cqw"; }

  var LAYOUTS = {
    title: { label: "Titelfolie", items: [
      { cls: "fpb-sl-box", l: 8, t: 30, w: 84, h: 22, size: 40, align: "center", anchor: "b", html: RIICT_FPB_t("<p>Titel der Präsentation</p>") },
      { cls: "fpb-sl-box", l: 8, t: 56, w: 84, h: 14, size: 20, align: "center", color: "#5b5f66", html: "<p>Untertitel</p>" }
    ] },
    content: { label: RIICT_FPB_t("Titel und Inhalt"), items: [
      { cls: "fpb-sl-box", l: 6, t: 6, w: 88, h: 16, size: 32, anchor: "b", html: RIICT_FPB_t("<p>Titel</p>") },
      { cls: "fpb-sl-box", l: 6, t: 26, w: 88, h: 66, size: 20, html: "<ul><li>Erster Punkt</li><li>Zweiter Punkt</li></ul>" }
    ] },
    two: { label: RIICT_FPB_t("Zwei Inhalte"), items: [
      { cls: "fpb-sl-box", l: 6, t: 6, w: 88, h: 16, size: 32, anchor: "b", html: RIICT_FPB_t("<p>Titel</p>") },
      { cls: "fpb-sl-box", l: 6, t: 26, w: 42, h: 66, size: 18, html: "<ul><li>Links</li></ul>" },
      { cls: "fpb-sl-box", l: 52, t: 26, w: 42, h: 66, size: 18, html: "<ul><li>Rechts</li></ul>" }
    ] },
    titleonly: { label: RIICT_FPB_t("Nur Titel"), items: [
      { cls: "fpb-sl-box", l: 6, t: 6, w: 88, h: 16, size: 32, anchor: "b", html: RIICT_FPB_t("<p>Titel</p>") }
    ] },
    blank: { label: "Leer", items: [] }
  };

  function itemHtml(it) {
    var st = "left:" + it.l + "%;top:" + it.t + "%;width:" + it.w + "%;height:" + it.h + "%";
    if (it.z) st += ";z-index:" + it.z;
    if (it.fill) st += ";background-color:" + it.fill;
    if (it.line) st += ";border:" + it.line;
    if (it.radius) st += ";border-radius:" + it.radius;
    if (it.rot) st += ";rotate:" + it.rot + "deg";
    if (it.img) {
      return '<div class="fpb-sl-item fpb-sl-pic" style="' + st + '"><img src="' + esc(it.img) + '" alt="' + esc(it.alt || "") + '"></div>';
    }
    if (it.tableHtml) {
      return '<div class="fpb-sl-item fpb-sl-tbl" style="' + st + '">' + it.tableHtml + "</div>";
    }
    var ts = "font-size:" + (it.cqw || ptToCqw(it.size || 18));
    if (it.align && it.align !== "left") ts += ";text-align:" + it.align;
    if (it.color) ts += ";color:" + it.color;
    if (it.font) ts += ";font-family:" + it.font;
    var anchor = it.anchor === "b" ? "flex-end" : (it.anchor === "ctr" ? "center" : "");
    if (anchor) st += ";display:flex;flex-direction:column;justify-content:" + anchor;
    return '<div class="' + (it.cls || "fpb-sl-box") + ' fpb-sl-item" style="' + st + '"><div class="fpb-sl-text" style="' + ts + '">' + (it.html || "<p><br></p>") + "</div></div>";
  }

  function slideHtml(layout, bg, items, bgImg) {
    var st = "background-color:" + (bg || "#ffffff");
    return '<div class="fpb-w-slide" data-layout="' + esc(layout || "") + '" style="' + st + '">' +
      (bgImg ? '<img class="fpb-sl-bg" src="' + esc(bgImg) + '" alt="">' : "") +
      items.map(itemHtml).join("") + "</div>";
  }

  function slideWidgetHtml(layout, bg, items, bgImg) {
    return '<div class="fpb-widget" data-type="slide"><div class="fpb-widget-content">' + slideHtml(layout, bg, items, bgImg) + "</div></div>";
  }

  var SLIDE_ICON = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="2" y="4" width="20" height="13" rx="1.5"/><path d="M12 17v3M8 21h8M10 8.5v5l4-2.5z"/></svg>';

  /* ---------- slide editing (frame with move and resize handles) ---------- */

  var frame = null, frameItem = null;

  function hideFrame() {
    if (frame) frame.remove();
    frame = null;
    if (frameItem) frameItem.classList.remove("fpb-sl-active");
    frameItem = null;
  }

  function showFrame(item) {
    if (frameItem === item && frame && frame.parentNode) { placeFrame(); return; }
    hideFrame();
    frameItem = item;
    item.classList.add("fpb-sl-active");
    frame = el("div", "fpb-sl-frame fpb-ed-only");
    frame.setAttribute("contenteditable", "false");
    var move = el("span", "fpb-sl-move", "⠿");
    move.title = "Verschieben";
    var size = el("span", "fpb-sl-size");
    size.title = RIICT_FPB_t("Grösse ändern");
    frame.appendChild(move);
    frame.appendChild(size);
    item.parentNode.appendChild(frame);
    placeFrame();
    move.addEventListener("pointerdown", function (e) { startDrag(e, "move"); });
    size.addEventListener("pointerdown", function (e) { startDrag(e, "size"); });
  }

  function placeFrame() {
    if (!frame || !frameItem) return;
    ["left", "top", "width", "height"].forEach(function (k) { frame.style[k] = frameItem.style[k]; });
    frame.style.zIndex = 50;
  }

  function startDrag(e, mode) {
    if (!frameItem) return;
    e.preventDefault();
    e.stopPropagation();
    var item = frameItem, slide = item.closest(".fpb-w-slide");
    var api = slide.closest(".fpb-app") && slide.closest(".fpb-app").fpbApi;
    if (api) api.checkpoint();
    var box = slide.getBoundingClientRect();
    var start = { x: e.clientX, y: e.clientY, l: parseFloat(item.style.left) || 0, t: parseFloat(item.style.top) || 0, w: parseFloat(item.style.width) || 10, h: parseFloat(item.style.height) || 10 };
    function mv(ev) {
      var dx = (ev.clientX - start.x) / box.width * 100, dy = (ev.clientY - start.y) / box.height * 100;
      if (mode === "move") {
        item.style.left = round(Math.min(100 - 2, Math.max(-start.w + 2, start.l + dx)), 1) + "%";
        item.style.top = round(Math.min(100 - 2, Math.max(-start.h + 2, start.t + dy)), 1) + "%";
      } else {
        var w = Math.max(3, start.w + dx), h = Math.max(3, start.h + dy);
        if (ev.shiftKey && item.classList.contains("fpb-sl-pic")) h = w * start.h / start.w;
        item.style.width = round(w, 1) + "%";
        item.style.height = round(h, 1) + "%";
      }
      placeFrame();
    }
    function up() {
      document.removeEventListener("pointermove", mv);
      document.removeEventListener("pointerup", up);
      if (api) { api.sync(); api.checkpoint(); }
    }
    document.addEventListener("pointermove", mv);
    document.addEventListener("pointerup", up);
  }

  function bindSlide(wrap, root) {
    var slide = wrap.querySelector(".fpb-w-slide");
    if (!slide || slide.fpbBound) return;
    slide.fpbBound = true;
    slide.addEventListener("pointerdown", function (e) {
      if (e.target.closest(".fpb-sl-frame")) return;
      var item = e.target.closest(".fpb-sl-item");
      if (!item) { hideFrame(); return; }
      showFrame(item);
      // pictures and shapes without text: drag directly
      if (!e.target.closest(".fpb-sl-text")) {
        e.preventDefault();
        startDrag(e, "move");
      }
    });
    slide.addEventListener("input", function () { placeFrame(); });
  }

  document.addEventListener("pointerdown", function (e) {
    if (frame && !e.target.closest(".fpb-w-slide") && !e.target.closest(".fpb-ctxbar") && !e.target.closest(".fpb-ribbon")) hideFrame();
  }, true);

  document.addEventListener("keydown", function (e) {
    if (!frameItem || (e.key !== "Delete" && e.key !== "Backspace")) return;
    if (e.target.closest && (e.target.closest(".fpb-sl-text") || /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.nodeName))) return;
    e.preventDefault();
    deleteItem();
  });

  function deleteItem() {
    if (!frameItem) return;
    var app = frameItem.closest(".fpb-app"), api = app && app.fpbApi;
    if (api) api.checkpoint();
    var it = frameItem;
    hideFrame();
    it.remove();
    if (api) api.sync();
  }

  function slideOfSelection(wrap) { return wrap ? wrap.querySelector(".fpb-w-slide") : null; }

  function addItem(slide, html, api) {
    if (api) api.checkpoint();
    var tmp = document.createElement("div");
    tmp.innerHTML = html;
    var item = tmp.firstChild;
    var maxZ = 0;
    slide.querySelectorAll(".fpb-sl-item").forEach(function (i) { maxZ = Math.max(maxZ, +i.style.zIndex || 0); });
    if (maxZ) item.style.zIndex = maxZ + 1;
    slide.appendChild(item);
    item.querySelectorAll(".fpb-sl-text").forEach(function (t) { t.setAttribute("contenteditable", "true"); t.classList.add("fpb-widget-editable"); });
    showFrame(item);
    if (api) api.sync();
    return item;
  }

  /* ---------- presentation ---------- */

  function present(slides, startAt) {
    if (window.RIICT_present) { window.RIICT_present(slides, startAt); return; }
  }

  function slidesIn(page) {
    return Array.prototype.slice.call(page.querySelectorAll(".fpb-w-slide"));
  }

  /* ==================================================================
   *  PowerPoint import (.pptx)
   * ================================================================== */

  var EMU_PER_PT = 12700;

  function pptxToSlides(ab) {
    var warnings = [];
    var zip, theme = { colors: {}, major: "", minor: "" }, sldW = 9144000, sldH = 5143500, slideWPt;
    var images = 0, skippedImages = 0;
    var partCache = {};

    function part(path) {
      if (!partCache[path]) {
        partCache[path] = Promise.all([readText(zip, path), relsOf(zip, path)]).then(function (r) { return { path: path, doc: xml(r[0]), rels: r[1] }; });
      }
      return partCache[path];
    }

    function schemeColor(node) {
      if (!node) return null;
      var c = null;
      var srgb = kid(node, "srgbClr"), sch = kid(node, "schemeClr"), sys = kid(node, "sysClr"), prst = kid(node, "prstClr");
      var base = srgb || sch || sys || prst;
      if (srgb) c = "#" + srgb.getAttribute("val");
      else if (sys) c = "#" + (sys.getAttribute("lastClr") || "000000");
      else if (sch) {
        var v = sch.getAttribute("val");
        var map = { tx1: "dk1", bg1: "lt1", tx2: "dk2", bg2: "lt2" };
        c = theme.colors[map[v] || v] || null;
      } else if (prst) {
        var names = { black: "#000000", white: "#ffffff", red: "#ff0000", blue: "#0000ff", green: "#008000", yellow: "#ffff00", gray: "#808080" };
        c = names[prst.getAttribute("val")] || null;
      }
      if (c && base) c = applyMods(c, base);
      return c && /^#[0-9a-f]{6}$/i.test(c) ? c.toLowerCase() : null;
    }

    function applyMods(hex, node) {
      var r = parseInt(hex.substr(1, 2), 16), g = parseInt(hex.substr(3, 2), 16), b = parseInt(hex.substr(5, 2), 16);
      Array.prototype.forEach.call(node.childNodes, function (m) {
        if (m.nodeType !== 1) return;
        var val = +(m.getAttribute("val") || 0) / 100000;
        if (m.localName === "lumMod") { r *= val; g *= val; b *= val; }
        else if (m.localName === "lumOff") { r += 255 * val; g += 255 * val; b += 255 * val; }
        else if (m.localName === "tint") { r = 255 - (255 - r) * val; g = 255 - (255 - g) * val; b = 255 - (255 - b) * val; }
        else if (m.localName === "shade") { r *= val; g *= val; b *= val; }
      });
      function h(x) { x = Math.max(0, Math.min(255, Math.round(x))); return ("0" + x.toString(16)).slice(-2); }
      return "#" + h(r) + h(g) + h(b);
    }

    function fontName(tf) {
      if (!tf) return null;
      if (tf === "+mj-lt") tf = theme.major;
      else if (tf === "+mn-lt") tf = theme.minor;
      if (!tf || /^\+/.test(tf)) return null;
      return "'" + tf.replace(/'/g, "") + "', Arial, sans-serif";
    }

    /** Placeholder of a shape: {type, idx} or null. */
    function phOf(sp) {
      var nv = kid(sp, "nvSpPr") || kid(sp, "nvPicPr") || kid(sp, "nvGraphicFramePr");
      var ph = nv ? first(nv, "ph") : null;
      if (!ph) return null;
      return { type: ph.getAttribute("type") || "body", idx: ph.getAttribute("idx") };
    }

    function findPh(doc, ph) {
      if (!doc || !ph) return null;
      var sps = all(doc, "sp");
      var hit = null;
      if (ph.idx !== null) hit = sps.filter(function (s) { var p = phOf(s); return p && p.idx === ph.idx; })[0];
      if (!hit) hit = sps.filter(function (s) { var p = phOf(s); return p && (p.type === ph.type || (ph.type === "ctrTitle" && p.type === "title") || (ph.type === "subTitle" && p.type === "body")); })[0];
      return hit || null;
    }

    function xfrmOf(sp) {
      var spPr = kid(sp, "spPr") || kid(sp, "grpSpPr");
      var x = spPr ? kid(spPr, "xfrm") : null;
      if (!x && kid(sp, "xfrm")) x = kid(sp, "xfrm"); // graphicFrame
      if (!x) return null;
      var off = kid(x, "off"), ext = kid(x, "ext");
      if (!off || !ext) return null;
      return { x: +off.getAttribute("x"), y: +off.getAttribute("y"), w: +ext.getAttribute("cx"), h: +ext.getAttribute("cy"), rot: +(x.getAttribute("rot") || 0) / 60000 };
    }

    function lvlProps(listStyle, lvl) {
      return listStyle ? kid(listStyle, "lvl" + (lvl + 1) + "pPr") : null;
    }

    /** Text body -> {html, anchor, scale}. ctx: {chain: [lstStyle…], type} */
    function textBody(txBody, chain, isTitle) {
      var bodyPr = kid(txBody, "bodyPr");
      var anchor = bodyPr ? bodyPr.getAttribute("anchor") : null;
      var scale = 1;
      var fit = bodyPr ? kid(bodyPr, "normAutofit") : null;
      if (fit && fit.getAttribute("fontScale")) scale = +fit.getAttribute("fontScale") / 100000;
      var html = "", listOpen = null;
      var lists = [kid(txBody, "lstStyle")].concat(chain);
      function prop(lvl, name, getter) {
        for (var i = 0; i < lists.length; i++) {
          var p = lvlProps(lists[i], lvl);
          if (p) { var v = getter(p); if (v !== null && v !== undefined) return v; }
        }
        return null;
      }
      kids(txBody, "p").forEach(function (p) {
        var pPr = kid(p, "pPr");
        var lvl = pPr && pPr.getAttribute("lvl") ? +pPr.getAttribute("lvl") : 0;
        var algn = (pPr && pPr.getAttribute("algn")) || prop(lvl, "algn", function (x) { return x.getAttribute("algn"); });
        var bullet = null;
        var own = pPr ? (kid(pPr, "buNone") ? "none" : (kid(pPr, "buAutoNum") ? "num" : (kid(pPr, "buChar") ? "char" : null))) : null;
        bullet = own || prop(lvl, "bu", function (x) { return kid(x, "buNone") ? "none" : (kid(x, "buAutoNum") ? "num" : (kid(x, "buChar") ? "char" : null)); }) || "none";
        if (isTitle) bullet = "none";
        var defSz = prop(lvl, "sz", function (x) { var d = kid(x, "defRPr"); return d && d.getAttribute("sz") ? +d.getAttribute("sz") / 100 : null; }) || (isTitle ? 32 : 18);
        var defColor = prop(lvl, "color", function (x) { var d = kid(x, "defRPr"); return d ? schemeColor(kid(d, "solidFill")) : null; });
        var defFont = prop(lvl, "font", function (x) { var d = kid(x, "defRPr"); return d && kid(d, "latin") ? kid(d, "latin").getAttribute("typeface") : null; });
        var defB = prop(lvl, "b", function (x) { var d = kid(x, "defRPr"); return d && d.getAttribute("b") !== null ? d.getAttribute("b") === "1" : null; });
        var runs = "";
        var maxSz = 0;
        Array.prototype.forEach.call(p.childNodes, function (r) {
          if (r.nodeType !== 1) return;
          if (r.localName === "br") { runs += "<br>"; return; }
          if (r.localName !== "r" && r.localName !== "fld") return;
          var t = kid(r, "t");
          var text = t ? t.textContent : "";
          if (!text) return;
          var rPr = kid(r, "rPr");
          var sz = rPr && rPr.getAttribute("sz") ? +rPr.getAttribute("sz") / 100 : defSz;
          maxSz = Math.max(maxSz, sz);
          var st = [];
          st.push("font-size:" + round(sz * scale / slideWPt * 100, 3) + "cqw");
          var color = rPr ? schemeColor(kid(rPr, "solidFill")) : null;
          color = color || defColor;
          if (color) st.push("color:" + color);
          var font = fontName(rPr && kid(rPr, "latin") ? kid(rPr, "latin").getAttribute("typeface") : defFont);
          if (font) st.push("font-family:" + font);
          var hl = rPr ? kid(rPr, "highlight") : null;
          if (hl && schemeColor(hl)) st.push("background-color:" + schemeColor(hl));
          var inner = esc(text);
          var b = rPr && rPr.getAttribute("b") !== null ? rPr.getAttribute("b") === "1" : defB;
          if (b) inner = "<strong>" + inner + "</strong>";
          if (rPr && rPr.getAttribute("i") === "1") inner = "<em>" + inner + "</em>";
          if (rPr && rPr.getAttribute("u") && rPr.getAttribute("u") !== "none") inner = "<u>" + inner + "</u>";
          if (rPr && rPr.getAttribute("strike") && rPr.getAttribute("strike") !== "noStrike") inner = "<s>" + inner + "</s>";
          if (rPr && rPr.getAttribute("baseline")) inner = +rPr.getAttribute("baseline") > 0 ? "<sup>" + inner + "</sup>" : "<sub>" + inner + "</sub>";
          if (rPr && rPr.getAttribute("cap") === "all") st.push("text-transform:uppercase");
          runs += '<span style="' + st.join(";") + '">' + inner + "</span>";
        });
        if (!runs) runs = '<span style="font-size:' + round(defSz * scale / slideWPt * 100, 3) + 'cqw">​</span>';
        var pst = [];
        if (algn === "ctr") pst.push("text-align:center");
        else if (algn === "r") pst.push("text-align:right");
        else if (algn === "just") pst.push("text-align:justify");
        if (lvl > 0 && bullet === "none") pst.push("margin-left:" + (lvl * 4) + "%");
        var pAttr = pst.length ? ' style="' + pst.join(";") + '"' : "";
        if (bullet === "char" || bullet === "num") {
          var tag = bullet === "num" ? "ol" : "ul";
          if (listOpen !== tag) {
            if (listOpen) html += "</" + listOpen + ">";
            html += "<" + tag + ' style="font-size:' + round((maxSz || defSz) * scale / slideWPt * 100, 3) + 'cqw">';
            listOpen = tag;
          }
          var liStyle = pst.slice();
          if (lvl > 0) liStyle.push("margin-left:" + (lvl * 4) + "%");
          html += "<li" + (liStyle.length ? ' style="' + liStyle.join(";") + '"' : "") + ">" + runs + "</li>";
        } else {
          if (listOpen) { html += "</" + listOpen + ">"; listOpen = null; }
          html += "<p" + pAttr + ">" + runs + "</p>";
        }
      });
      if (listOpen) html += "</" + listOpen + ">";
      return { html: html, anchor: anchor };
    }

    function fillOf(spPr) {
      if (!spPr) return { fill: null };
      if (kid(spPr, "noFill")) return { fill: "none" };
      var sf = kid(spPr, "solidFill");
      if (sf) return { fill: schemeColor(sf) };
      var gf = kid(spPr, "gradFill");
      if (gf) { var gs = first(gf, "gs"); return { fill: gs ? schemeColor(gs) : null }; }
      return { fill: null };
    }

    function lineOf(spPr) {
      var ln = spPr ? kid(spPr, "ln") : null;
      if (!ln || kid(ln, "noFill")) return null;
      var c = schemeColor(kid(ln, "solidFill"));
      if (!c) return null;
      var w = Math.max(1, Math.round((+(ln.getAttribute("w") || 12700)) / EMU_PER_PT));
      return w + "px solid " + c;
    }

    function geomRadius(spPr) {
      var g = spPr ? kid(spPr, "prstGeom") : null;
      var prst = g ? g.getAttribute("prst") : "rect";
      if (prst === "ellipse") return "50%";
      if (prst === "roundRect") return "8%";
      return null;
    }

    /** Converts the shapes of a part (slide, layout or master) into items. */
    function shapes(partObj, tree, layoutDoc, masterDoc, onlyDecor, transform, out) {
      var tasks = [];
      Array.prototype.forEach.call(tree.childNodes, function (sp) {
        if (sp.nodeType !== 1) return;
        var name = sp.localName;
        if (name === "grpSp") {
          var gx = xfrmOf(sp), gPr = kid(sp, "grpSpPr"), gX = gPr ? kid(gPr, "xfrm") : null;
          var chOff = gX ? kid(gX, "chOff") : null, chExt = gX ? kid(gX, "chExt") : null;
          var t2 = transform;
          if (gx && chOff && chExt && +chExt.getAttribute("cx") && +chExt.getAttribute("cy")) {
            var sx = gx.w / +chExt.getAttribute("cx"), sy = gx.h / +chExt.getAttribute("cy");
            var ox = gx.x - (+chOff.getAttribute("x")) * sx, oy = gx.y - (+chOff.getAttribute("y")) * sy;
            t2 = { sx: transform.sx * sx, sy: transform.sy * sy, ox: transform.ox + ox * transform.sx, oy: transform.oy + oy * transform.sy };
          }
          tasks.push(shapes(partObj, sp, layoutDoc, masterDoc, onlyDecor, t2, out));
          return;
        }
        if (name !== "sp" && name !== "pic" && name !== "graphicFrame" && name !== "cxnSp") return;
        var ph = phOf(sp);
        if (onlyDecor && ph) return; // placeholders of layouts/masters are not shown
        var x = xfrmOf(sp);
        var layoutSp = ph ? findPh(layoutDoc, ph) : null;
        var masterSp = ph ? findPh(masterDoc, ph) : null;
        if (!x && layoutSp) x = xfrmOf(layoutSp);
        if (!x && masterSp) x = xfrmOf(masterSp);
        if (!x) return;
        var pos = {
          l: round((transform.ox + x.x * transform.sx) / sldW * 100, 2),
          t: round((transform.oy + x.y * transform.sy) / sldH * 100, 2),
          w: round(x.w * transform.sx / sldW * 100, 2),
          h: round(x.h * transform.sy / sldH * 100, 2),
          rot: x.rot ? round(x.rot, 1) : 0
        };
        var slot = { order: out.length };
        out.push(slot);

        if (name === "pic") {
          var blip = first(sp, "blip");
          var rId = blip ? attr(blip, "embed") : null;
          var rel = rId ? partObj.rels[rId] : null;
          if (!rel) return;
          var ext = rel.target.split(".").pop().toLowerCase();
          var f = zip.file(rel.target);
          if (!f || !IMG_MIME[ext]) { skippedImages++; return; }
          tasks.push(f.async("arraybuffer").then(function (buf) { return imageDataUrl(buf, ext, 1600); }).then(function (url) {
            if (!url) { skippedImages++; return; }
            images++;
            slot.item = { img: url, l: pos.l, t: pos.t, w: pos.w, h: pos.h, rot: pos.rot };
          }));
          return;
        }

        if (name === "graphicFrame") {
          var tbl = first(sp, "tbl");
          if (!tbl) return;
          var h = '<table class="fpb-sl-table">';
          kids(tbl, "tr").forEach(function (tr) {
            h += "<tr>";
            kids(tr, "tc").forEach(function (tc) {
              if (tc.getAttribute("hMerge") === "1" || tc.getAttribute("vMerge") === "1") return;
              var span = tc.getAttribute("gridSpan") ? ' colspan="' + tc.getAttribute("gridSpan") + '"' : "";
              var tcPr = kid(tc, "tcPr");
              var bg = tcPr ? schemeColor(kid(tcPr, "solidFill")) : null;
              var tb = kid(tc, "txBody");
              var inner = tb ? textBody(tb, [], false).html : "";
              h += "<td" + span + (bg ? ' style="background-color:' + bg + '"' : "") + ">" + inner + "</td>";
            });
            h += "</tr>";
          });
          h += "</table>";
          slot.item = { tableHtml: h, l: pos.l, t: pos.t, w: pos.w, h: pos.h };
          return;
        }

        var spPr = kid(sp, "spPr");
        var fill = fillOf(spPr).fill;
        if (!fill && ph === null) {
          // shape style reference (e.g. accent-coloured shapes)
          var style = kid(sp, "style"), fr = style ? kid(style, "fillRef") : null;
          if (fr && +fr.getAttribute("idx") > 0) fill = schemeColor(fr);
        }
        var line = lineOf(spPr);
        var tx = kid(sp, "txBody");
        var chain = [];
        var isTitle = ph && /title/i.test(ph.type);
        if (layoutSp && kid(layoutSp, "txBody")) chain.push(kid(kid(layoutSp, "txBody"), "lstStyle"));
        if (masterSp && kid(masterSp, "txBody")) chain.push(kid(kid(masterSp, "txBody"), "lstStyle"));
        if (masterDoc) {
          var txStyles = first(masterDoc, "txStyles");
          if (txStyles) {
            if (isTitle) chain.push(kid(txStyles, "titleStyle"));
            else if (ph) chain.push(kid(txStyles, "bodyStyle"));
            else chain.push(kid(txStyles, "otherStyle"));
          }
        }
        var text = tx ? textBody(tx, chain.filter(Boolean), isTitle) : { html: "", anchor: null };
        var hasText = text.html.replace(/<[^>]*>|​/g, "").trim().length > 0;
        if (!hasText && (!fill || fill === "none") && !line) { out.splice(out.indexOf(slot), 1); return; }
        if (!text.anchor && layoutSp) { var lb = first(layoutSp, "bodyPr"); if (lb && lb.getAttribute("anchor")) text.anchor = lb.getAttribute("anchor"); }
        if (!text.anchor && masterSp) { var mb = first(masterSp, "bodyPr"); if (mb && mb.getAttribute("anchor")) text.anchor = mb.getAttribute("anchor"); }
        slot.item = {
          cls: "fpb-sl-box", l: pos.l, t: pos.t, w: pos.w, h: pos.h, rot: pos.rot,
          fill: fill && fill !== "none" ? fill : null, line: line, radius: geomRadius(spPr),
          anchor: text.anchor === "ctr" ? "ctr" : (text.anchor === "b" ? "b" : null),
          cqw: round(18 / slideWPt * 100, 3) + "cqw",
          html: hasText ? text.html : "<p>​</p>"
        };
      });
      return Promise.all(tasks);
    }

    function bgOf(doc, partObj) {
      var bg = first(doc, "bg");
      if (!bg) return null;
      var bgPr = kid(bg, "bgPr");
      if (bgPr) {
        var f = fillOf(bgPr).fill;
        if (f && f !== "none") return { color: f };
        var blip = first(bgPr, "blip");
        if (blip) return { image: attr(blip, "embed"), part: partObj };
      }
      var ref = kid(bg, "bgRef");
      if (ref) return { color: schemeColor(ref) };
      return null;
    }

    return loadJSZip().then(function (JSZip) { return JSZip.loadAsync(ab); }).then(function (z) {
      zip = z;
      return Promise.all([readText(zip, "ppt/presentation.xml"), relsOf(zip, "ppt/presentation.xml"), readText(zip, "docProps/core.xml")]);
    }).then(function (res) {
      var pres = xml(res[0]), prels = res[1];
      var sz = first(pres, "sldSz");
      if (sz) { sldW = +sz.getAttribute("cx"); sldH = +sz.getAttribute("cy"); }
      slideWPt = sldW / EMU_PER_PT;
      var title = "";
      var core = res[2] ? xml(res[2]) : null;
      if (core) { var t = first(core, "title"); title = t ? t.textContent : ""; }
      var themeRel = Object.keys(prels).map(function (k) { return prels[k]; }).filter(function (r) { return /\/theme$/.test(r.type); })[0];
      var order = all(pres, "sldId").map(function (s) { return prels[rid(s)]; }).filter(Boolean);
      return readText(zip, themeRel ? themeRel.target : "ppt/theme/theme1.xml").then(function (thTxt) {
        var th = xml(thTxt);
        var cs = first(th, "clrScheme");
        if (cs) Array.prototype.forEach.call(cs.childNodes, function (n) {
          if (n.nodeType !== 1) return;
          var c = kid(n, "srgbClr") ? "#" + kid(n, "srgbClr").getAttribute("val") : (kid(n, "sysClr") ? "#" + (kid(n, "sysClr").getAttribute("lastClr") || "000000") : null);
          if (c) theme.colors[n.localName] = c.toLowerCase();
        });
        var mj = first(th, "majorFont"), mn = first(th, "minorFont");
        theme.major = mj && kid(mj, "latin") ? kid(mj, "latin").getAttribute("typeface") : "";
        theme.minor = mn && kid(mn, "latin") ? kid(mn, "latin").getAttribute("typeface") : "";
        var seq = Promise.resolve([]);
        order.forEach(function (rel) {
          seq = seq.then(function (acc) { return slideToWidget(rel.target).then(function (w) { acc.push(w); return acc; }); });
        });
        return seq.then(function (widgets) {
          if (skippedImages) warnings.push(skippedImages + RIICT_FPB_t(" Bild(er) in einem nicht unterstützten Format (z. B. EMF/WMF) wurden weggelassen."));
          return { html: widgets.join(""), title: title, count: widgets.length, warnings: warnings };
        });
      });
    });

    function slideToWidget(path) {
      return part(path).then(function (slide) {
        var layoutRel = Object.keys(slide.rels).map(function (k) { return slide.rels[k]; }).filter(function (r) { return /\/slideLayout$/.test(r.type); })[0];
        return (layoutRel ? part(layoutRel.target) : Promise.resolve(null)).then(function (layout) {
          var masterRel = layout ? Object.keys(layout.rels).map(function (k) { return layout.rels[k]; }).filter(function (r) { return /\/slideMaster$/.test(r.type); })[0] : null;
          return (masterRel ? part(masterRel.target) : Promise.resolve(null)).then(function (master) {
            var items = [], tasks = [];
            var ident = { sx: 1, sy: 1, ox: 0, oy: 0 };
            var showMaster = function (doc) { var c = first(doc, "sld") || first(doc, "sldLayout"); return !c || c.getAttribute("showMasterSp") !== "0"; };
            var masterItems = [], layoutItems = [], slideItems = [];
            if (master && layout && showMaster(slide.doc) && showMaster(layout.doc)) {
              var mt = first(master.doc, "spTree");
              if (mt) tasks.push(shapes(master, mt, null, null, true, ident, masterItems));
            }
            if (layout && showMaster(slide.doc)) {
              var lt = first(layout.doc, "spTree");
              if (lt) tasks.push(shapes(layout, lt, null, master ? master.doc : null, true, ident, layoutItems));
            }
            var st = first(slide.doc, "spTree");
            if (st) tasks.push(shapes(slide, st, layout ? layout.doc : null, master ? master.doc : null, false, ident, slideItems));
            var bg = bgOf(slide.doc, slide) || (layout && bgOf(layout.doc, layout)) || (master && bgOf(master.doc, master)) || { color: theme.colors.lt1 || "#ffffff" };
            var bgTask = Promise.resolve(null);
            if (bg.image && bg.part && bg.part.rels[bg.image]) {
              var target = bg.part.rels[bg.image].target, ext = target.split(".").pop();
              var f = zip.file(target);
              if (f) bgTask = f.async("arraybuffer").then(function (b) { return imageDataUrl(b, ext, 1600); });
            }
            return Promise.all(tasks.concat([bgTask])).then(function (res) {
              items = masterItems.concat(layoutItems, slideItems).map(function (s) { return s.item; }).filter(Boolean);
              var bgImg = res[res.length - 1];
              return slideWidgetHtml("pptx", bg.color || "#ffffff", items, bgImg);
            });
          });
        });
      });
    }
  }

  /* ==================================================================
   *  Element type "slide"
   * ================================================================== */

  window.RIICT_FPB_types = window.RIICT_FPB_types || {};
  window.RIICT_FPB_types.slide = {
    label: RIICT_FPB_t("Folie"),
    group: "praesentation",
    iconSvg: SLIDE_ICON,
    html: function () { return slideHtml("content", "#ffffff", LAYOUTS.content.items); },
    bind: bindSlide,
    content: function (wrap, body, ui) {
      var app = wrap.closest(".fpb-app"), api = app && app.fpbApi;
      var slide = slideOfSelection(wrap);
      if (!slide) return;
      function action(label, title, fn) {
        var b = el("button", "fpb-ctx-btn", label);
        b.type = "button";
        b.title = title;
        b.addEventListener("mousedown", function (e) { e.preventDefault(); });
        b.addEventListener("click", fn);
        return b;
      }
      var ins = el("div", "fpb-ctx-row");
      ins.appendChild(action(RIICT_FPB_t("+ Textfeld"), RIICT_FPB_t("Textfeld einfügen"), function () {
        addItem(slide, itemHtml({ cls: "fpb-sl-box", l: 20, t: 35, w: 60, h: 20, size: 20, html: RIICT_FPB_t("<p>Text</p>") }), api);
      }));
      ins.appendChild(action(RIICT_FPB_t("+ Aufzählung"), RIICT_FPB_t("Aufzählung einfügen"), function () {
        addItem(slide, itemHtml({ cls: "fpb-sl-box", l: 10, t: 30, w: 80, h: 50, size: 20, html: "<ul><li>Punkt</li></ul>" }), api);
      }));
      ins.appendChild(action(RIICT_FPB_t("+ Bild"), RIICT_FPB_t("Bild vom Computer einfügen"), function () {
        pickFile("image/png,image/jpeg,image/gif,image/webp").then(function (f) {
          if (!f) return null;
          return readImageFile(f, 1600);
        }).then(function (url) {
          if (!url) return;
          var probe = new Image();
          probe.onload = function () {
            var w = 40, h = w * (probe.naturalHeight / probe.naturalWidth) * 16 / 9;
            if (h > 70) { h = 70; w = h / ((probe.naturalHeight / probe.naturalWidth) * 16 / 9); }
            addItem(slide, itemHtml({ img: url, l: round((100 - w) / 2, 1), t: round((100 - h) / 2, 1), w: round(w, 1), h: round(h, 1) }), api);
          };
          probe.src = url;
        });
      }));
      ins.appendChild(action("+ Form", RIICT_FPB_t("Rechteck einfügen"), function () {
        addItem(slide, itemHtml({ cls: "fpb-sl-box", l: 35, t: 35, w: 30, h: 30, fill: "#42a5f5", anchor: "ctr", size: 18, html: '<p style="text-align:center"><br></p>' }), api);
      }));
      body.appendChild(ui.fieldGroup(RIICT_FPB_t("Einfügen"), ins));

      var obj = el("div", "fpb-ctx-row");
      obj.appendChild(action(RIICT_FPB_t("⬆ Nach vorne"), RIICT_FPB_t("Ausgewähltes Objekt nach vorne"), function () {
        if (!frameItem) return;
        if (api) api.checkpoint();
        var maxZ = 0;
        slide.querySelectorAll(".fpb-sl-item").forEach(function (i) { maxZ = Math.max(maxZ, +i.style.zIndex || 0); });
        frameItem.style.zIndex = maxZ + 1;
        if (api) api.sync();
      }));
      obj.appendChild(action(RIICT_FPB_t("⬇ Nach hinten"), RIICT_FPB_t("Ausgewähltes Objekt nach hinten"), function () {
        if (!frameItem) return;
        if (api) api.checkpoint();
        slide.querySelectorAll(".fpb-sl-item").forEach(function (i) { if (i !== frameItem) i.style.zIndex = (+i.style.zIndex || 0) + 1; });
        frameItem.style.zIndex = 0;
        if (api) api.sync();
      }));
      obj.appendChild(action(RIICT_FPB_t("🗑 Objekt"), RIICT_FPB_t("Ausgewähltes Objekt löschen (Entf)"), deleteItem));
      body.appendChild(ui.fieldGroup(RIICT_FPB_t("Objekt"), obj));

      var nw = el("div", "fpb-ctx-row");
      var sel = el("select", "fpb-ctx-select");
      Object.keys(LAYOUTS).forEach(function (k) { var o = el("option", null, LAYOUTS[k].label); o.value = k; sel.appendChild(o); });
      sel.value = "content";
      nw.appendChild(sel);
      nw.appendChild(action(RIICT_FPB_t("+ Neue Folie"), RIICT_FPB_t("Neue Folie nach dieser einfügen"), function () {
        if (!api) return;
        api.select(wrap);
        var bg = slide.style.backgroundColor;
        var added = api.insertHtml(slideWidgetHtml(sel.value, bg || "#ffffff", LAYOUTS[sel.value].items));
        if (added[0]) { api.select(added[0]); added[0].scrollIntoView({ block: "center", behavior: "smooth" }); }
      }));
      body.appendChild(ui.fieldGroup(RIICT_FPB_t("Folie"), nw));

      var pr = el("div", "fpb-ctx-row");
      pr.appendChild(action(RIICT_FPB_t("▶ Ab hier präsentieren"), RIICT_FPB_t("Präsentation ab dieser Folie (Vollbild)"), function () {
        var list = slidesIn(api ? api.page : document);
        present(list, Math.max(0, list.indexOf(slide)));
      }));
      body.appendChild(ui.fieldGroup(RIICT_FPB_t("Präsentation"), pr));
    },
    style: function (wrap, body, ui) {
      var app = wrap.closest(".fpb-app"), api = app && app.fpbApi;
      var slide = slideOfSelection(wrap);
      if (!slide) return;
      function rgbHex(c) {
        var m = String(c || "").match(/\d+/g);
        if (!m) return /^#/.test(c || "") ? c : "";
        return "#" + m.slice(0, 3).map(function (x) { return ("0" + (+x).toString(16)).slice(-2); }).join("");
      }
      body.appendChild(ui.colorPicker("Folienhintergrund", function () { return rgbHex(slide.style.backgroundColor) || "#ffffff"; }, function (v) {
        slide.style.backgroundColor = v || "#ffffff";
        if (api) api.sync();
      }));
      var bgRow = el("div", "fpb-ctx-row");
      var bgBtn = el("button", "fpb-ctx-btn", RIICT_FPB_t("Bild wählen…"));
      bgBtn.type = "button";
      bgBtn.addEventListener("click", function () {
        pickFile("image/png,image/jpeg,image/webp").then(function (f) { return f ? readImageFile(f, 1920) : null; }).then(function (url) {
          if (!url) return;
          if (api) api.checkpoint();
          var img = slide.querySelector(".fpb-sl-bg");
          if (!img) { img = el("img", "fpb-sl-bg"); img.alt = ""; slide.insertBefore(img, slide.firstChild); }
          img.src = url;
          if (api) api.sync();
        });
      });
      var bgDel = el("button", "fpb-ctx-btn", RIICT_FPB_t("Entfernen"));
      bgDel.type = "button";
      bgDel.addEventListener("click", function () { var img = slide.querySelector(".fpb-sl-bg"); if (img) { if (api) api.checkpoint(); img.remove(); if (api) api.sync(); } });
      bgRow.appendChild(bgBtn); bgRow.appendChild(bgDel);
      body.appendChild(ui.fieldGroup("Hintergrundbild", bgRow));
      body.appendChild(ui.colorPicker(RIICT_FPB_t("Objekt: Füllung"), function () { return frameItem ? rgbHex(frameItem.style.backgroundColor) : ""; }, function (v) {
        if (!frameItem) return;
        frameItem.style.backgroundColor = v || "";
        if (api) api.sync();
      }));
      var anchorRow = el("div", "fpb-ctx-row");
      [["", "Oben"], ["center", "Mitte"], ["flex-end", "Unten"]].forEach(function (a) {
        var b = el("button", "fpb-ctx-btn", a[1]);
        b.type = "button";
        b.addEventListener("click", function () {
          if (!frameItem || frameItem.classList.contains("fpb-sl-pic")) return;
          if (api) api.checkpoint();
          if (a[0]) { frameItem.style.display = "flex"; frameItem.style.flexDirection = "column"; frameItem.style.justifyContent = a[0]; }
          else { frameItem.style.display = ""; frameItem.style.flexDirection = ""; frameItem.style.justifyContent = ""; }
          if (api) api.sync();
        });
        anchorRow.appendChild(b);
      });
      body.appendChild(ui.fieldGroup(RIICT_FPB_t("Objekt: Text vertikal"), anchorRow));
    }
  };

  /* ==================================================================
   *  Settings hook: calculating tables
   * ================================================================== */

  var activeCell = null;
  var fxUi = null;

  function updateFx() {
    if (!fxUi || !activeCell || !document.body.contains(activeCell)) return;
    fxUi.addr.textContent = cellAddress(activeCell);
    if (document.activeElement !== fxUi.input) fxUi.input.value = activeCell.getAttribute("data-f") || cellText(activeCell);
    fxUi.nf.value = activeCell.getAttribute("data-nf") || "";
  }

  window.RIICT_FPB_settings = window.RIICT_FPB_settings || [];
  window.RIICT_FPB_settings.push(function (wrap, tab, body, ui, root) {
    if (wrap.dataset.type !== "table" || tab !== "content") return;
    var api = root.fpbApi;
    var table = wrap.querySelector("table");
    if (!table) return;
    if (!activeCell || !table.contains(activeCell)) activeCell = table.querySelector("td") || table.querySelector("th");
    var box = el("div", "fpb-ctx-fx");
    var addr = el("span", "fpb-fx-addr");
    var fxLabel = el("span", "fpb-fx-label", "fx");
    var input = el("input", "fpb-fx-input");
    input.type = "text";
    input.placeholder = RIICT_FPB_t("Wert oder =SUMME(B2:B5)");
    input.setAttribute("aria-label", RIICT_FPB_t("Formel"));
    function apply() {
      if (!activeCell) return;
      if (api) api.checkpoint();
      var v = input.value.trim();
      if (/^=/.test(v)) activeCell.setAttribute("data-f", v);
      else { activeCell.removeAttribute("data-f"); activeCell.textContent = v; reformatCell(activeCell); }
      recalcTable(table, null);
      if (api) api.sync();
    }
    input.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); apply(); } });
    input.addEventListener("change", apply);
    box.appendChild(addr); box.appendChild(fxLabel); box.appendChild(input);
    var firstGroup = body.firstChild;
    body.insertBefore(ui.fieldGroup(RIICT_FPB_t("Zelle"), box), firstGroup);

    var tools = el("div", "fpb-ctx-row");
    var sum = el("button", "fpb-ctx-btn", RIICT_FPB_t("Σ Summe"));
    sum.type = "button";
    sum.title = RIICT_FPB_t("AutoSumme: Summe der Zahlen darüber (oder links)");
    sum.addEventListener("mousedown", function (e) { e.preventDefault(); });
    sum.addEventListener("click", function () {
      if (!activeCell) return;
      if (api) api.checkpoint();
      activeCell.setAttribute("data-f", autoSumFormula(activeCell));
      if (!activeCell.style.textAlign) activeCell.style.textAlign = "right";
      recalcTable(table, null);
      updateFx();
      if (api) api.sync();
    });
    tools.appendChild(sum);
    var nf = el("select", "fpb-ctx-select");
    nf.title = RIICT_FPB_t("Zahlenformat");
    NUMBER_FORMATS.forEach(function (o) { var opt = el("option", null, o[1]); opt.value = o[0]; nf.appendChild(opt); });
    nf.addEventListener("change", function () {
      if (!activeCell) return;
      if (api) api.checkpoint();
      if (nf.value) activeCell.setAttribute("data-nf", nf.value); else activeCell.removeAttribute("data-nf");
      if (nf.value && nf.value !== "date" && !activeCell.style.textAlign) activeCell.style.textAlign = "right";
      reformatCell(activeCell);
      recalcTable(table, null);
      if (api) api.sync();
    });
    tools.appendChild(nf);
    var colBtn = el("button", "fpb-ctx-btn", RIICT_FPB_t("→ ganze Spalte"));
    colBtn.type = "button";
    colBtn.title = RIICT_FPB_t("Zahlenformat, Ausrichtung und Farbe dieser Zelle auf die ganze Spalte übertragen (ohne Kopfzeile)");
    colBtn.addEventListener("click", function () {
      if (!activeCell) return;
      if (api) api.checkpoint();
      var g = tableGrid(table), p = g.pos.get(activeCell);
      if (!p) return;
      g.m.forEach(function (row) {
        var c = row[p.c];
        if (!c || c === activeCell || c.nodeName === "TH" || c.colSpan > 1) return;
        var f = activeCell.getAttribute("data-nf");
        if (f) c.setAttribute("data-nf", f); else c.removeAttribute("data-nf");
        c.style.textAlign = activeCell.style.textAlign;
        c.style.backgroundColor = activeCell.style.backgroundColor;
        reformatCell(c);
      });
      recalcTable(table, null);
      if (api) api.sync();
    });
    tools.appendChild(colBtn);
    var fill = el("label", "fpb-ctx-color");
    fill.title = "Zellfarbe";
    fill.innerHTML = '<span class="fpb-ctx-fill">▧</span>';
    var fillIn = el("input");
    fillIn.type = "color";
    fillIn.value = "#fff2cc";
    fillIn.addEventListener("change", function () {
      if (!activeCell) return;
      if (api) api.checkpoint();
      activeCell.style.backgroundColor = fillIn.value;
      if (api) api.sync();
    });
    fill.appendChild(fillIn);
    tools.appendChild(fill);
    var noFill = el("button", "fpb-ctx-btn", "∅");
    noFill.type = "button";
    noFill.title = RIICT_FPB_t("Zellfarbe entfernen");
    noFill.addEventListener("click", function () { if (activeCell) { activeCell.style.backgroundColor = ""; if (api) api.sync(); } });
    tools.appendChild(noFill);
    body.insertBefore(ui.fieldGroup("Rechnen", tools), firstGroup);

    fxUi = { addr: addr, input: input, nf: nf };
    updateFx();
  });

  /* ==================================================================
   *  Extension (per editor)
   * ================================================================== */

  function extend(root, api) {
    var page = api.page;

    // initial calculation (values may be outdated, e.g. after the import)
    page.querySelectorAll("table").forEach(function (t) { if (t.querySelector("[data-f]")) recalcTable(t, null); });

    /* ---------- formulas in cells ---------- */
    // While the mouse button is down the formula is not shown yet: the
    // changed text would move the columns and the click would end up in
    // another cell.
    var pointerDown = false, pendingCell = null;
    page.addEventListener("pointerdown", function () { pointerDown = true; }, true);
    document.addEventListener("pointerup", function () {
      if (!pointerDown) return;
      pointerDown = false;
      var c = pendingCell;
      pendingCell = null;
      if (c && document.activeElement === c) setTimeout(function () { showFormula(c, true); }, 0);
    }, true);
    function showFormula(cell, caretEnd) {
      if (!cell.hasAttribute("data-f") || cell.classList.contains("fpb-cell-editing")) return;
      // keep the column width: a long formula must not move the other cells
      var w = cell.getBoundingClientRect().width;
      cell._fpbPrevW = [cell.style.width, cell.style.maxWidth];
      cell.style.width = w + "px";
      cell.style.maxWidth = w + "px";
      cell.textContent = cell.getAttribute("data-f");
      cell.classList.add("fpb-cell-editing");
      if (caretEnd && document.activeElement === cell) {
        var r = document.createRange();
        r.selectNodeContents(cell);
        r.collapse(false);
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(r);
      }
    }
    page.addEventListener("focusin", function (e) {
      var cell = e.target.closest && e.target.closest("td, th");
      if (!cell || !page.contains(cell)) return;
      activeCell = cell;
      if (cell.hasAttribute("data-f")) {
        if (pointerDown) pendingCell = cell;
        else showFormula(cell, false);
      }
      updateFx();
    });
    page.addEventListener("focusout", function (e) {
      var cell = e.target.closest && e.target.closest("td, th");
      if (!cell || !page.contains(cell)) return;
      commitCell(cell);
    });
    function commitCell(cell) {
      var txt = cellText(cell);
      cell.classList.remove("fpb-cell-editing");
      if (cell._fpbPrevW) { cell.style.width = cell._fpbPrevW[0]; cell.style.maxWidth = cell._fpbPrevW[1]; cell._fpbPrevW = null; }
      if (/^=/.test(txt)) {
        cell.setAttribute("data-f", txt);
        if (!cell.style.textAlign) cell.style.textAlign = "right";
      } else if (cell.hasAttribute("data-f")) {
        cell.removeAttribute("data-f");
      }
      reformatCell(cell);
      var t = cell.closest("table");
      if (t) recalcTable(t, null);
      updateFx();
    }
    var calcTimer = null;
    page.addEventListener("input", function (e) {
      var cell = e.target.closest && e.target.closest("td, th");
      if (!cell) return;
      var t = cell.closest("table");
      clearTimeout(calcTimer);
      calcTimer = setTimeout(function () {
        if (t.querySelector("[data-f]")) recalcTable(t, document.activeElement && document.activeElement.closest ? document.activeElement.closest("td, th") : null);
        if (fxUi && activeCell === cell && document.activeElement !== fxUi.input) fxUi.input.value = cellText(cell);
      }, 250);
    });
    // before saving: a cell that is being edited shows its formula – show the value again
    document.addEventListener("submit", function (e) {
      if (!e.target.contains(root)) return;
      var a = document.activeElement;
      var cell = a && a.closest ? a.closest("td, th") : null;
      if (cell && page.contains(cell)) { commitCell(cell); api.sync(); }
    }, true);

    /* ---------- formatting bar: link, open, present ---------- */
    var ribbon = root.querySelector(".fpb-ribbon");
    if (ribbon) {
      var presentBtn = el("button", "fpb-rb-btn fpb-rb-present");
      presentBtn.type = "button";
      presentBtn.innerHTML = RIICT_FPB_t("▶ Präsentieren");
      presentBtn.title = RIICT_FPB_t("Folien als Präsentation zeigen (Vollbild)");
      presentBtn.addEventListener("mousedown", function (e) { e.preventDefault(); });
      presentBtn.addEventListener("click", function () {
        var list = slidesIn(page);
        if (!list.length) { window.alert(RIICT_FPB_t("Dieses Dokument enthält noch keine Folien. Füge über „Elemente → Folie“ eine Folie ein oder öffne eine PowerPoint-Datei.")); return; }
        var sel = api.selected();
        var cur = sel ? sel.querySelector(".fpb-w-slide") : null;
        present(list, cur ? Math.max(0, list.indexOf(cur)) : 0);
      });
      var openBtn = ribbon.querySelector(".fpb-rb-word");
      if (openBtn) openBtn.after(presentBtn); else ribbon.appendChild(presentBtn);
      function refreshPresent() { presentBtn.hidden = !page.querySelector(".fpb-w-slide"); }
      refreshPresent();
      new MutationObserver(function () { refreshPresent(); }).observe(page, { childList: true });
    }

    /* ---------- keep the slide frame in place when the layout changes ---------- */
    window.addEventListener("resize", placeFrame);
  }

  /* ==================================================================
   *  File import entry point (called by the "Open" button in fpb-word.js)
   * ================================================================== */

  /**
   * Opens an Excel, CSV or PowerPoint file in the editor.
   * @return Promise<{mode: "insert"|"replace", html, title, warnings}>
   */
  function importOffice(file) {
    var ext = (file.name.split(".").pop() || "").toLowerCase();
    if (ext === "csv" || ext === "txt") {
      return file.text().then(function (t) { var r = csvToSheets(t); return { mode: "insert", html: sheetsToHtml(r), warnings: r.warnings }; });
    }
    if (ext === "xlsx" || ext === "xlsm") {
      return file.arrayBuffer().then(xlsxToSheets).then(function (r) {
        if (!r.sheets.length) throw new Error(RIICT_FPB_t("Die Datei enthält keine Daten."));
        return { mode: "insert", html: sheetsToHtml(r), warnings: r.warnings };
      });
    }
    if (ext === "pptx") {
      return file.arrayBuffer().then(pptxToSlides).then(function (r) {
        if (!r.count) throw new Error(RIICT_FPB_t("Die Präsentation enthält keine Folien."));
        return { mode: "replace", html: r.html, title: r.title, warnings: r.warnings };
      });
    }
    return Promise.reject(new Error(RIICT_FPB_t("Dieses Format wird nicht unterstützt (.xlsx, .csv oder .pptx).")));
  }

  window.RIICT_FPB_office = {
    importFile: importOffice,
    recalcTable: recalcTable,
    parseFormula: parseFormula,
    parseNumber: parseNumber,
    formatValue: formatValue,
    xlsxToSheets: xlsxToSheets,
    pptxToSlides: pptxToSlides,
    slideHtml: slideHtml,
    ptToCqw: ptToCqw,
    SLIDE_PT: SLIDE_PT
  };

  window.RIICT_FPB_extensions = window.RIICT_FPB_extensions || [];
  window.RIICT_FPB_extensions.push(extend);
})();
