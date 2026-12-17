/**
 * RIICT Intranet – Word functions for the drag-and-drop editor.
 *
 *  - Formatting bar: paragraph style, font, size, bold/italic/underline/
 *    strike, superscript/subscript, colour, highlight, alignment, lists,
 *    indent, line spacing, page break, clear formatting.
 *  - Tab stops like in Word (left, centre, right) per paragraph.
 *  - Import of Word documents (.docx) incl. header and footer.
 *
 * Registered as an extension of the editor (window.RIICT_FPB_extensions),
 * settings in window.RIICT_FPB_CFG (includes/fpb-editor.php).
 */
/**
 * Translates a German source string with the table injected by PHP.
 * Unknown strings and strings inside HTML fragments fall back to the
 * source text; embedded source strings are replaced individually.
 */
window.RIICT_FPB_t = function (s) {
  var table = window.RIICT_FPB_I18N || {};
  if (Object.prototype.hasOwnProperty.call(table, s)) return table[s];
  var text = String(s);
  Object.keys(table).sort(function (a, b) { return b.length - a.length; }).forEach(function (key) {
    text = text.split(key).join(table[key]);
  });
  return text;
};

(function () {
  "use strict";

  var CFG = window.RIICT_FPB_CFG || {};
  var MM = null; // pixels per millimetre

  function pxPerMm() {
    if (MM) return MM;
    var d = document.createElement("div");
    d.style.cssText = "position:absolute;visibility:hidden;width:100mm;height:1px;left:-1000px;top:0;";
    document.body.appendChild(d);
    MM = d.getBoundingClientRect().width / 100 || 3.7795;
    d.remove();
    return MM;
  }

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined) e.textContent = text;
    return e;
  }

  function esc(s) {
    return String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }

  var BLOCK_SEL = "p, h1, h2, h3, h4, h5, h6, li, div:not(.fpb-w-text):not(.fpb-widget-editable)";
  var TAB_HTML = '<span class="fpb-tab" style="width:10mm">\t</span>';
  var DEFAULT_TAB_MM = 12.5;

  /* ==================================================================
   *  Tab stops
   * ================================================================== */

  /** "L:25|C:90|R:170" -> [{t:"L", pos:25}, …] sorted */
  function parseTabs(str) {
    var out = [];
    String(str || "").split("|").forEach(function (part) {
      var m = /^\s*([LCR])\s*:\s*([\d.]+)\s*$/i.exec(part);
      if (m) out.push({ t: m[1].toUpperCase(), pos: parseFloat(m[2]) });
    });
    return out.sort(function (a, b) { return a.pos - b.pos; });
  }

  function formatTabs(list) {
    return list.map(function (s) { return s.t + ":" + (Math.round(s.pos * 10) / 10); }).join("|");
  }

  function blockOf(node, editable) {
    var n = node && (node.nodeType === 1 ? node : node.parentNode);
    while (n && n !== editable) {
      if (n.nodeType === 1 && /^(P|H[1-6]|LI|DIV)$/.test(n.nodeName) && !n.classList.contains("fpb-w-text")) return n;
      n = n.parentNode;
    }
    return editable;
  }

  function stopsFor(block) {
    var own = block && block.getAttribute && block.getAttribute("data-tabs");
    if (own) return parseTabs(own);
    var ed = block && block.closest ? block.closest(".fpb-w-text") : null;
    return ed && ed.getAttribute("data-tabs") ? parseTabs(ed.getAttribute("data-tabs")) : [];
  }

  /** Width of the content that follows a tab up to the next tab / end of the block. */
  function segmentWidth(tab, block) {
    var r = document.createRange();
    r.setStartAfter(tab);
    var next = null, all = block.querySelectorAll(".fpb-tab"), seen = false;
    for (var i = 0; i < all.length; i++) {
      if (seen) { next = all[i]; break; }
      if (all[i] === tab) seen = true;
    }
    if (next) r.setEndBefore(next); else r.setEnd(block, block.childNodes.length);
    var rects = r.getClientRects();
    if (!rects.length) return 0;
    // only the part on the same line as the tab
    var top = tab.getBoundingClientRect().top, w = 0;
    for (var k = 0; k < rects.length; k++) if (Math.abs(rects[k].top - top) < 4) w += rects[k].width;
    return w;
  }

  /** Positions all tabs of a paragraph according to its tab stops. */
  function layoutBlock(block) {
    var tabs = block.querySelectorAll(".fpb-tab");
    if (!tabs.length) return;
    var mm = pxPerMm();
    var stops = stopsFor(block);
    var cs = getComputedStyle(block);
    var left = block.getBoundingClientRect().left + (parseFloat(cs.paddingLeft) || 0);
    // stops beyond the right edge are pulled back so the line does not wrap
    var avail = (block.clientWidth - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0)) / mm - 0.5;
    Array.prototype.forEach.call(tabs, function (t) { t.style.width = "0.1mm"; });
    Array.prototype.forEach.call(tabs, function (t) {
      var x = (t.getBoundingClientRect().left - left) / mm;
      var seg = segmentWidth(t, block) / mm;
      var width = null;
      for (var i = 0; i < stops.length; i++) {
        var s = stops[i], w, pos = avail > 10 ? Math.min(s.pos, avail) : s.pos;
        if (s.t === "R") w = pos - seg - x;
        else if (s.t === "C") w = pos - seg / 2 - x;
        else w = pos - x;
        if (pos > x + 0.3 && w > 0.3) { width = w; break; }
      }
      if (width === null) {
        // default tab stops every 12.5 mm
        var next = (Math.floor(x / DEFAULT_TAB_MM) + 1) * DEFAULT_TAB_MM;
        width = next - x;
        if (width < 1) width += DEFAULT_TAB_MM;
      }
      t.style.width = (Math.round(width * 100) / 100) + "mm";
    });
  }

  function layoutAll(scope) {
    var blocks = [];
    scope.querySelectorAll(".fpb-tab").forEach(function (t) {
      var ed = t.closest(".fpb-w-text") || t.parentNode;
      var b = blockOf(t, ed);
      if (blocks.indexOf(b) === -1) blocks.push(b);
    });
    blocks.forEach(layoutBlock);
  }

  /* ==================================================================
   *  Formatting helpers
   * ================================================================== */

  function exec(cmd, val, css) {
    try { document.execCommand("styleWithCSS", false, !!css); } catch (e) {}
    document.execCommand(cmd, false, val === undefined ? null : val);
    try { document.execCommand("styleWithCSS", false, false); } catch (e) {}
  }

  /** Blocks (paragraphs, list items) touched by the selection. */
  function selectedBlocks(editable, range) {
    if (!range) return [];
    var out = [];
    var start = blockOf(range.startContainer, editable);
    var end = blockOf(range.endContainer, editable);
    if (start === editable || end === editable) {
      // text directly in the editable: wrap it into a paragraph first
      if (!editable.querySelector("p, h1, h2, h3, h4, h5, h6, li, div")) {
        exec("formatBlock", "<p>");
        return selectedBlocks(editable, window.getSelection().rangeCount ? window.getSelection().getRangeAt(0) : null);
      }
      return start === editable ? [] : [start];
    }
    var cands = editable.querySelectorAll("p, h1, h2, h3, h4, h5, h6, li, div");
    var inside = false;
    for (var i = 0; i < cands.length; i++) {
      var c = cands[i];
      if (c.querySelector("p, h1, h2, h3, h4, h5, h6, li, div")) continue; // only innermost blocks
      if (c === start) inside = true;
      if (inside) out.push(c);
      if (c === end) break;
    }
    if (!out.length) out.push(start);
    return out;
  }

  function fontSizePt(px) { return Math.round(px * 0.75 * 2) / 2; }

  /* ==================================================================
   *  Extension
   * ================================================================== */

  function extend(root, api) {
    var page = api.page;
    var lastRange = null;
    var lastEditable = null;

    function currentEditable() {
      var sel = window.getSelection();
      if (sel && sel.rangeCount) {
        var ed = api.editableFrom(sel.getRangeAt(0).startContainer);
        if (ed && page.contains(ed)) return ed;
      }
      return lastEditable && page.contains(lastEditable) ? lastEditable : null;
    }

    document.addEventListener("selectionchange", function () {
      var sel = window.getSelection();
      if (!sel || !sel.rangeCount) return;
      var r = sel.getRangeAt(0);
      if (!page.contains(r.startContainer)) return;
      var ed = api.editableFrom(r.startContainer);
      if (!ed) return;
      lastRange = r.cloneRange();
      lastEditable = ed;
      refreshState();
    });

    function restore() {
      if (!lastRange || !lastEditable || !page.contains(lastEditable)) return false;
      lastEditable.focus({ preventScroll: true });
      var sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(lastRange);
      return true;
    }

    function withSelection(fn) {
      if (!restore()) return;
      api.checkpoint();
      fn(lastEditable, window.getSelection().getRangeAt(0));
      var sel = window.getSelection();
      if (sel.rangeCount) lastRange = sel.getRangeAt(0).cloneRange();
      layoutAll(lastEditable);
      api.sync();
    }

    /* ---------- formatting bar ---------- */
    var bar = el("div", "fpb-ribbon");
    bar.setAttribute("role", "toolbar");
    bar.setAttribute("aria-label", "Formatierung");
    var state = {};

    function sep() { bar.appendChild(el("span", "fpb-rb-sep")); }

    function btn(label, title, fn, cmdState) {
      var b = el("button", "fpb-rb-btn");
      b.type = "button";
      b.innerHTML = label;
      b.title = title;
      b.setAttribute("aria-label", title);
      b.addEventListener("mousedown", function (e) { e.preventDefault(); });
      b.addEventListener("click", function (e) { e.preventDefault(); fn(); });
      if (cmdState) state[cmdState] = b;
      bar.appendChild(b);
      return b;
    }

    function select(title, options, fn, cls) {
      var s = el("select", "fpb-rb-select" + (cls ? " " + cls : ""));
      s.title = title;
      s.setAttribute("aria-label", title);
      options.forEach(function (o) {
        var opt = el("option", null, o[1]);
        opt.value = o[0];
        s.appendChild(opt);
      });
      s.addEventListener("change", function () {
        var v = s.value;
        fn(v);
        if (s.dataset.reset) s.value = "";
      });
      bar.appendChild(s);
      return s;
    }

    function colorBtn(label, title, fn) {
      var wrap = el("label", "fpb-rb-color");
      wrap.title = title;
      wrap.innerHTML = label;
      var inp = el("input");
      inp.type = "color";
      inp.value = "#000000";
      inp.addEventListener("mousedown", function () { /* keep lastRange */ });
      inp.addEventListener("change", function () { fn(inp.value); });
      wrap.appendChild(inp);
      bar.appendChild(wrap);
      return inp;
    }

    var styleSel = select(RIICT_FPB_t("Absatzformat"), [["p", RIICT_FPB_t("Standard")], ["h1", RIICT_FPB_t("Überschrift 1")], ["h2", RIICT_FPB_t("Überschrift 2")], ["h3", RIICT_FPB_t("Überschrift 3")]], function (v) {
      withSelection(function () { exec("formatBlock", "<" + v + ">"); });
    }, "fpb-rb-style");

    var FONTS = [["", "Schriftart"], ["Arial, Helvetica, sans-serif", "Arial"], ["Calibri, Carlito, Arial, sans-serif", "Calibri"], ["Cambria, Caladea, Georgia, serif", "Cambria"], ["Georgia, serif", "Georgia"], ["'Times New Roman', Times, serif", "Times New Roman"], ["Verdana, Geneva, sans-serif", "Verdana"], ["'Courier New', Courier, monospace", "Courier New"]];
    var fontSel = select("Schriftart", FONTS, function (v) {
      if (!v) return;
      withSelection(function () { exec("fontName", v, true); });
    }, "fpb-rb-font");

    var SIZES = [["", RIICT_FPB_t("Grösse")]].concat(["8", "9", "10", "10.5", "11", "12", "14", "16", "18", "20", "24", "28", "32", "36", "40", "44", "54", "60", "72"].map(function (s) { return [s, s + " pt"]; }));
    var sizeSel = select(RIICT_FPB_t("Schriftgrösse"), SIZES, function (v) {
      if (!v) return;
      withSelection(function (ed) {
        exec("fontSize", "7", false);
        var inSlide = !!ed.closest(".fpb-w-slide");
        var office = window.RIICT_FPB_office;
        ed.querySelectorAll('font[size="7"]').forEach(function (f) {
          var span = document.createElement("span");
          span.style.fontSize = inSlide && office ? office.ptToCqw(parseFloat(v)) : v + "pt";
          while (f.firstChild) span.appendChild(f.firstChild);
          f.replaceWith(span);
        });
      });
    }, "fpb-rb-size");
    sep();

    btn("<b>F</b>", RIICT_FPB_t("Fett (Strg+B)"), function () { withSelection(function () { exec("bold"); }); }, "bold");
    btn("<i>K</i>", RIICT_FPB_t("Kursiv (Strg+I)"), function () { withSelection(function () { exec("italic"); }); }, "italic");
    btn("<u>U</u>", RIICT_FPB_t("Unterstrichen (Strg+U)"), function () { withSelection(function () { exec("underline"); }); }, "underline");
    btn("<s>S</s>", RIICT_FPB_t("Durchgestrichen"), function () { withSelection(function () { exec("strikeThrough"); }); }, "strikeThrough");
    btn("x<sup>2</sup>", RIICT_FPB_t("Hochgestellt"), function () { withSelection(function () { exec("superscript"); }); }, "superscript");
    btn("x<sub>2</sub>", RIICT_FPB_t("Tiefgestellt"), function () { withSelection(function () { exec("subscript"); }); }, "subscript");
    colorBtn('<span class="fpb-rb-a">A</span>', RIICT_FPB_t("Schriftfarbe"), function (v) { withSelection(function () { exec("foreColor", v, true); }); });
    colorBtn('<span class="fpb-rb-mark">ab</span>', RIICT_FPB_t("Hervorheben (Textmarker)"), function (v) { withSelection(function () { exec("hiliteColor", v, true); }); });
    sep();

    function align(dir) {
      withSelection(function (ed, r) {
        var blocks = selectedBlocks(ed, r);
        if (!blocks.length) { exec("justify" + dir, null, true); return; }
        blocks.forEach(function (b) { b.style.textAlign = dir === "Full" ? "justify" : dir.toLowerCase(); });
      });
    }
    btn('<svg viewBox="0 0 16 16"><path d="M2 3h12M2 6h8M2 9h12M2 12h8"/></svg>', RIICT_FPB_t("Linksbündig"), function () { align("Left"); });
    btn('<svg viewBox="0 0 16 16"><path d="M2 3h12M4 6h8M2 9h12M4 12h8"/></svg>', "Zentriert", function () { align("Center"); });
    btn('<svg viewBox="0 0 16 16"><path d="M2 3h12M6 6h8M2 9h12M6 12h8"/></svg>', RIICT_FPB_t("Rechtsbündig"), function () { align("Right"); });
    btn('<svg viewBox="0 0 16 16"><path d="M2 3h12M2 6h12M2 9h12M2 12h12"/></svg>', "Blocksatz", function () { align("Full"); });
    sep();

    btn("•≡", RIICT_FPB_t("Aufzählung"), function () { withSelection(function () { exec("insertUnorderedList"); }); });
    btn("1≡", "Nummerierung", function () { withSelection(function () { exec("insertOrderedList"); }); });

    function indent(delta) {
      withSelection(function (ed, r) {
        selectedBlocks(ed, r).forEach(function (b) {
          var cur = parseFloat(b.style.marginLeft) || 0;
          var unit = /mm$/.test(b.style.marginLeft) || !b.style.marginLeft ? "mm" : "px";
          var mmVal = unit === "mm" ? cur : cur / pxPerMm();
          var next = Math.max(0, Math.round((mmVal + delta) * 10) / 10);
          b.style.marginLeft = next ? next + "mm" : "";
        });
      });
    }
    btn("⇤", "Einzug verkleinern", function () { indent(-DEFAULT_TAB_MM); });
    btn("⇥", RIICT_FPB_t("Einzug vergrössern"), function () { indent(DEFAULT_TAB_MM); });

    var lineSel = select("Zeilenabstand", [["", "Zeilenabstand"], ["1", "1,0"], ["1.15", "1,15"], ["1.5", "1,5"], ["2", "2,0"]], function (v) {
      if (!v) return;
      withSelection(function (ed, r) { selectedBlocks(ed, r).forEach(function (b) { b.style.lineHeight = v; }); });
    }, "fpb-rb-line");
    lineSel.dataset.reset = "1";
    sep();

    btn("⇥|", "Tabstopps", function () { openTabs(); });
    btn("↵", RIICT_FPB_t("Seitenumbruch einfügen"), function () { api.appendWidget("pagebreak"); });
    btn("✕", RIICT_FPB_t("Formatierung entfernen"), function () { withSelection(function () { exec("removeFormat"); }); });

    btn('<svg viewBox="0 0 16 16"><path d="M6.5 9.5l3-3M7 4.5l1.2-1.2a2.5 2.5 0 013.5 3.5L10.5 8M9 11.5l-1.2 1.2a2.5 2.5 0 01-3.5-3.5L5.5 8"/></svg>', RIICT_FPB_t("Link einfügen (Strg+K)"), function () {
      if (!restore()) { window.alert(RIICT_FPB_t("Bitte zuerst Text markieren.")); return; }
      if (api.openLink) api.openLink(window.getSelection().getRangeAt(0));
    });

    if (api.role === "content") {
      sep();
      var imp = btn("W", RIICT_FPB_t("Datei öffnen: Word (.docx), Excel (.xlsx, .csv) oder PowerPoint (.pptx)"), function () { pickFile(); });
      imp.classList.add("fpb-rb-word");
      imp.innerHTML = RIICT_FPB_t('<span class="fpb-rb-w">W</span><span class="fpb-rb-x">X</span><span class="fpb-rb-p">P</span> Öffnen');
    }

    var topbar = root.querySelector(".fpb-topbar");
    if (topbar) topbar.after(bar); else root.insertBefore(bar, root.firstChild);
    root.classList.add("fpb-has-ribbon");

    function refreshState() {
      ["bold", "italic", "underline", "strikeThrough", "superscript", "subscript"].forEach(function (c) {
        if (!state[c]) return;
        var on = false;
        try { on = document.queryCommandState(c); } catch (e) {}
        state[c].classList.toggle("fpb-active", !!on);
      });
      var sel = window.getSelection();
      if (!sel || !sel.rangeCount) return;
      var n = sel.getRangeAt(0).startContainer;
      n = n.nodeType === 1 ? n : n.parentNode;
      if (!n || !page.contains(n)) return;
      var cs = getComputedStyle(n);
      var pt = String(fontSizePt(parseFloat(cs.fontSize)));
      var slideEl = n.closest(".fpb-w-slide");
      if (slideEl && window.RIICT_FPB_office && slideEl.clientWidth) {
        pt = String(Math.round(parseFloat(cs.fontSize) / slideEl.clientWidth * window.RIICT_FPB_office.SLIDE_PT));
      }
      sizeSel.value = SIZES.some(function (s) { return s[0] === pt; }) ? pt : "";
      var fam = (cs.fontFamily || "").toLowerCase();
      var match = FONTS.filter(function (f) { return f[0] && fam.indexOf(f[1].toLowerCase()) > -1; })[0];
      fontSel.value = match ? match[0] : "";
      var blk = blockOf(n, api.editableFrom(n) || n);
      var tag = blk && blk.nodeName ? blk.nodeName.toLowerCase() : "p";
      styleSel.value = /^h[1-3]$/.test(tag) ? tag : "p";
    }

    /* ---------- Tab key ---------- */
    page.addEventListener("keydown", function (e) {
      if (e.key !== "Tab" || e.defaultPrevented || e.isComposing) return;
      var ed = api.editableFrom(e.target);
      if (!ed || api.editMode(ed) !== "block") return;
      e.preventDefault();
      api.checkpoint();
      var sel = window.getSelection();
      if (!sel.rangeCount) return;
      if (e.shiftKey) { // Shift+Tab: Einzug verkleinern
        lastRange = sel.getRangeAt(0).cloneRange(); lastEditable = ed;
        indent(-DEFAULT_TAB_MM);
        return;
      }
      var r = sel.getRangeAt(0);
      r.deleteContents();
      var tmp = document.createElement("div");
      tmp.innerHTML = TAB_HTML;
      var tab = tmp.firstChild;
      tab.setAttribute("contenteditable", "false");
      r.insertNode(tab);
      // caret after the tab (zero-width text node so typing continues there)
      var after = document.createTextNode("​");
      tab.after(after);
      var nr = document.createRange();
      nr.setStart(after, 1);
      nr.collapse(true);
      sel.removeAllRanges();
      sel.addRange(nr);
      layoutBlock(blockOf(tab, ed));
    });

    var layoutTimer = null;
    page.addEventListener("input", function (e) {
      var ed = api.editableFrom(e.target);
      if (!ed || !ed.querySelector(".fpb-tab")) return;
      clearTimeout(layoutTimer);
      layoutTimer = setTimeout(function () { layoutAll(ed); }, 60);
    });

    // tabs of saved content: not editable themselves, positions recalculated
    page.querySelectorAll(".fpb-tab").forEach(function (t) { t.setAttribute("contenteditable", "false"); });
    function initialLayout() { layoutAll(page); api.sync(); }
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(initialLayout); else setTimeout(initialLayout, 300);

    /* ---------- tab stop dialog ---------- */
    var dlg = null;
    function closeTabs() { if (dlg) { dlg.remove(); dlg = null; } }

    function openTabs() {
      closeTabs();
      if (!restore()) { window.alert(RIICT_FPB_t("Bitte zuerst in einen Textabsatz klicken.")); return; }
      var ed = lastEditable;
      if (api.editMode(ed) !== "block") { window.alert(RIICT_FPB_t("Tabstopps gibt es in Text-Elementen.")); return; }
      var range = window.getSelection().getRangeAt(0);
      var blocks = selectedBlocks(ed, range);
      if (!blocks.length) blocks = [ed];
      var list = stopsFor(blocks[0]).slice();

      dlg = el("div", "fpb-tabdlg");
      dlg.innerHTML = RIICT_FPB_t('<div class="fpb-tabdlg-head">Tabstopps <small>(gemessen ab linkem Textrand, in mm)</small></div>');
      var ruler = el("div", "fpb-tabdlg-ruler");
      var rows = el("div", "fpb-tabdlg-rows");
      dlg.appendChild(ruler);
      dlg.appendChild(rows);

      function draw() {
        rows.innerHTML = "";
        ruler.innerHTML = "";
        var maxMm = 180;
        for (var m = 0; m <= maxMm; m += 10) {
          var tick = el("span", "fpb-tabdlg-tick", m % 50 === 0 ? String(m) : "");
          tick.style.left = (m / maxMm * 100) + "%";
          ruler.appendChild(tick);
        }
        list.forEach(function (s, i) {
          var mark = el("span", "fpb-tabdlg-mark fpb-tabdlg-" + s.t, s.t === "L" ? "⌊" : (s.t === "R" ? "⌋" : "⊥"));
          mark.style.left = Math.min(100, s.pos / maxMm * 100) + "%";
          ruler.appendChild(mark);

          var row = el("div", "fpb-tabdlg-row");
          var pos = el("input");
          pos.type = "number"; pos.min = "0"; pos.max = "300"; pos.step = "0.5"; pos.value = s.pos;
          pos.addEventListener("input", function () { s.pos = parseFloat(pos.value) || 0; });
          pos.addEventListener("change", function () { list.sort(function (a, b) { return a.pos - b.pos; }); draw(); });
          var type = el("select");
          [["L", "Links"], ["C", "Zentriert"], ["R", "Rechts"]].forEach(function (o) {
            var opt = el("option", null, o[1]); opt.value = o[0]; type.appendChild(opt);
          });
          type.value = s.t;
          type.addEventListener("change", function () { s.t = type.value; draw(); });
          var del = el("button", "fpb-tabdlg-del", "✕");
          del.type = "button"; del.title = RIICT_FPB_t("Tabstopp entfernen");
          del.addEventListener("click", function () { list.splice(i, 1); draw(); });
          row.appendChild(pos); row.appendChild(el("span", null, "mm"));
          row.appendChild(type); row.appendChild(del);
          rows.appendChild(row);
        });
        if (!list.length) rows.appendChild(el("div", "fpb-tabdlg-empty", RIICT_FPB_t("Keine Tabstopps – die Tab-Taste springt alle 12,5 mm weiter.")));
      }

      var tools = el("div", "fpb-tabdlg-tools");
      function tool(label, fn) {
        var b = el("button", null, label); b.type = "button";
        b.addEventListener("click", function () { fn(); list.sort(function (a, b2) { return a.pos - b2.pos; }); draw(); });
        tools.appendChild(b);
      }
      tool("+ Tabstopp", function () { list.push({ t: "L", pos: list.length ? list[list.length - 1].pos + 20 : 40 }); });
      tool("Rechts am Rand (170)", function () { list.push({ t: "R", pos: 170 }); });
      tool("Mitte (85)", function () { list.push({ t: "C", pos: 85 }); });
      dlg.appendChild(tools);

      var foot = el("div", "fpb-tabdlg-foot");
      var all = el("label");
      var allCb = el("input"); allCb.type = "checkbox";
      all.appendChild(allCb); all.appendChild(document.createTextNode(RIICT_FPB_t(" für das ganze Text-Element")));
      var ok = el("button", "fpb-tabdlg-ok", RIICT_FPB_t("Übernehmen")); ok.type = "button";
      var cancel = el("button", null, RIICT_FPB_t("Abbrechen")); cancel.type = "button";
      ok.addEventListener("click", function () {
        api.checkpoint();
        var val = formatTabs(list.filter(function (s) { return s.pos > 0; }));
        var targets = allCb.checked ? [ed] : blocks;
        if (allCb.checked) ed.querySelectorAll("[data-tabs]").forEach(function (b) { b.removeAttribute("data-tabs"); });
        targets.forEach(function (b) { if (val) b.setAttribute("data-tabs", val); else b.removeAttribute("data-tabs"); });
        layoutAll(ed);
        api.sync();
        closeTabs();
      });
      cancel.addEventListener("click", closeTabs);
      foot.appendChild(all); foot.appendChild(ok); foot.appendChild(cancel);
      dlg.appendChild(foot);
      draw();
      root.appendChild(dlg);
    }

    /* ---------- Word import ---------- */
    function pickFile() {
      var input = document.createElement("input");
      input.type = "file";
      input.accept = ".docx,.xlsx,.xlsm,.csv,.pptx";
      input.addEventListener("change", function () {
        var f = input.files && input.files[0];
        if (!f) return;
        if (/\.docx$/i.test(f.name)) openDocx(f);
        else openOffice(f);
      });
      input.click();
    }

    function contentIsEmpty() {
      api.sync();
      var current = (api.field && api.field.value) || "";
      return !(/<img|<table/i.test(current) || current.replace(/<[^>]*>|&nbsp;|[\s\u200b]/g, "").length > 0);
    }

    function openOffice(f) {
      var office = window.RIICT_FPB_office;
      var status = root.querySelector(".fpb-tb-status");
      if (!office) { window.alert(RIICT_FPB_t("Die Office-Funktionen sind nicht geladen.")); return; }
      if (status) status.textContent = RIICT_FPB_t("Datei wird gelesen …");
      office.importFile(f).then(function (res) {
        if (status) status.textContent = "";
        if (res.mode === "replace" && !contentIsEmpty() && !window.confirm(RIICT_FPB_t("Den bisherigen Inhalt durch die Präsentation ersetzen?"))) return;
        if (res.mode === "replace" || contentIsEmpty()) api.setHtml(res.html);
        else api.insertHtml(res.html);
        page.querySelectorAll("table").forEach(function (t) { if (t.querySelector("[data-f]")) office.recalcTable(t, null); });
        var form = root.closest("form");
        var title = form ? form.querySelector('input[name="post_title"]') : null;
        if (title && !title.value) title.value = res.title || f.name.replace(/\.[^.]+$/, "");
        api.sync();
        if (res.warnings && res.warnings.length) window.alert("Hinweis zum Import:\n– " + res.warnings.join("\n– "));
      }).catch(function (err) {
        if (status) status.textContent = "";
        window.alert(RIICT_FPB_t("Die Datei konnte nicht geöffnet werden: ") + (err && err.message ? err.message : err));
      });
    }

    function openDocx(f) {
      (function () {
        var status = root.querySelector(".fpb-tb-status");
        if (status) status.textContent = "Word-Dokument wird gelesen …";
        f.arrayBuffer().then(function (ab) { return docxToHtml(ab); }).then(function (res) {
          if (status) status.textContent = "";
          var hasContent = !contentIsEmpty();
          if (hasContent && !window.confirm(RIICT_FPB_t("Den bisherigen Inhalt durch das Word-Dokument ersetzen?"))) return;
          api.setHtml(res.content || "");
          var form = root.closest("form");
          ["header", "footer"].forEach(function (part) {
            var target = form ? form.querySelector('.fpb-app[data-fpb-role="' + part + '"]') : null;
            if (target && target.fpbApi && res[part]) {
              target.fpbApi.setHtml(res[part]);
              var box = target.closest("details");
              if (box) box.open = true;
            }
          });
          var title = form ? form.querySelector('input[name="post_title"]') : null;
          if (title && !title.value) title.value = res.title || f.name.replace(/\.docx$/i, "");
          setTimeout(function () { layoutAll(page); api.sync(); }, 50);
          if (res.warnings && res.warnings.length) window.alert("Hinweis zum Import:\n– " + res.warnings.join("\n– "));
        }).catch(function (err) {
          if (status) status.textContent = "";
          window.alert(RIICT_FPB_t("Das Word-Dokument konnte nicht geöffnet werden: ") + (err && err.message ? err.message : err));
        });
      })();
    }
  }

  /* ==================================================================
   *  .docx -> editor content
   * ================================================================== */

  var W = "http://schemas.openxmlformats.org/wordprocessingml/2006/main";
  var CONTENT_MM = 178;

  function kids(node, name) {
    var out = [];
    if (!node) return out;
    for (var c = node.firstElementChild; c; c = c.nextElementSibling) if (!name || c.localName === name) out.push(c);
    return out;
  }
  function kid(node, name) {
    if (!node) return null;
    for (var c = node.firstElementChild; c; c = c.nextElementSibling) if (c.localName === name) return c;
    return null;
  }
  function desc(node, name) { return node ? Array.prototype.slice.call(node.getElementsByTagNameNS("*", name)) : []; }
  function wa(node, name) {
    if (!node) return null;
    var v = node.getAttributeNS(W, name);
    if (v === null || v === "") v = node.getAttribute("w:" + name);
    return v === "" ? null : v;
  }
  function anyAttr(node, local) {
    if (!node) return null;
    for (var i = 0; i < node.attributes.length; i++) if (node.attributes[i].localName === local) return node.attributes[i].value;
    return null;
  }
  function onOff(node) {
    if (!node) return null;
    var v = wa(node, "val");
    return !(v === "0" || v === "false" || v === "none");
  }

  async function readXml(zip, path) {
    var f = zip.file(path);
    if (!f) return null;
    return new DOMParser().parseFromString(await f.async("string"), "application/xml");
  }

  function resolvePath(base, target) {
    if (target.charAt(0) === "/") return target.slice(1);
    var parts = base.split("/"); parts.pop();
    target.split("/").forEach(function (p) { if (p === "..") parts.pop(); else if (p !== ".") parts.push(p); });
    return parts.join("/");
  }

  async function readRels(zip, path) {
    var dir = path.substring(0, path.lastIndexOf("/") + 1);
    var doc = await readXml(zip, dir + "_rels/" + path.substring(path.lastIndexOf("/") + 1) + ".rels");
    var rels = {};
    if (!doc) return rels;
    kids(doc.documentElement, "Relationship").forEach(function (r) {
      var ext = r.getAttribute("TargetMode") === "External";
      rels[r.getAttribute("Id")] = { target: ext ? r.getAttribute("Target") : resolvePath(path, r.getAttribute("Target")), external: ext, type: r.getAttribute("Type") || "" };
    });
    return rels;
  }

  function loadJSZip() {
    if (!CFG.jszip) return Promise.reject(new Error("JSZip fehlt"));
    return import(CFG.jszip).then(function (m) { return m.default || m.JSZip || m; });
  }

  /* ---------- styles and numbering ---------- */

  function readRPr(rPr, out) {
    out = out || {};
    if (!rPr) return out;
    var b = kid(rPr, "b"); if (b) out.b = onOff(b);
    var i = kid(rPr, "i"); if (i) out.i = onOff(i);
    var u = kid(rPr, "u"); if (u) out.u = (wa(u, "val") || "single") !== "none";
    var s = kid(rPr, "strike"); if (s) out.s = onOff(s);
    var ds = kid(rPr, "dstrike"); if (ds && onOff(ds)) out.s = true;
    var va = kid(rPr, "vertAlign"); if (va) out.va = wa(va, "val");
    var c = kid(rPr, "color"); if (c && wa(c, "val") && wa(c, "val") !== "auto") out.color = "#" + wa(c, "val");
    var sz = kid(rPr, "sz"); if (sz && wa(sz, "val")) out.sz = parseInt(wa(sz, "val"), 10) / 2;
    var hl = kid(rPr, "highlight"); if (hl && wa(hl, "val") && wa(hl, "val") !== "none") out.hl = HL[wa(hl, "val")] || null;
    var shd = kid(rPr, "shd"); if (shd && wa(shd, "fill") && /^[0-9a-f]{6}$/i.test(wa(shd, "fill"))) out.hl = out.hl || "#" + wa(shd, "fill");
    var f = kid(rPr, "rFonts"); if (f && (wa(f, "ascii") || wa(f, "hAnsi"))) out.font = wa(f, "ascii") || wa(f, "hAnsi");
    var caps = kid(rPr, "caps"); if (caps) out.caps = onOff(caps);
    var vanish = kid(rPr, "vanish"); if (vanish) out.hidden = onOff(vanish);
    return out;
  }

  var HL = { yellow: "#ffff00", green: "#00ff00", cyan: "#00ffff", magenta: "#ff00ff", blue: "#0000ff", red: "#ff0000", darkBlue: "#000080", darkCyan: "#008080", darkGreen: "#008000", darkMagenta: "#800080", darkRed: "#800000", darkYellow: "#808000", darkGray: "#808080", lightGray: "#c0c0c0", black: "#000000", white: "#ffffff" };

  function readPPr(pPr, out) {
    out = out || {};
    if (!pPr) return out;
    var jc = kid(pPr, "jc");
    if (jc) { var v = wa(jc, "val"); out.align = v === "center" ? "center" : (v === "right" || v === "end") ? "right" : (v === "both" || v === "distribute") ? "justify" : "left"; }
    var ind = kid(pPr, "ind");
    if (ind) {
      var l = wa(ind, "left") || wa(ind, "start"); if (l !== null) out.left = parseInt(l, 10) / 56.7;
      var fl = wa(ind, "firstLine"); if (fl !== null) out.first = parseInt(fl, 10) / 56.7;
      var hg = wa(ind, "hanging"); if (hg !== null) out.first = -parseInt(hg, 10) / 56.7;
    }
    var sp = kid(pPr, "spacing");
    if (sp) {
      if (wa(sp, "before") !== null) out.before = parseInt(wa(sp, "before"), 10) / 20;
      if (wa(sp, "after") !== null) out.after = parseInt(wa(sp, "after"), 10) / 20;
      if (wa(sp, "line") !== null) {
        var rule = wa(sp, "lineRule") || "auto";
        if (rule === "auto") out.line = Math.round(parseInt(wa(sp, "line"), 10) / 240 * 100) / 100;
      }
    }
    var tabs = kid(pPr, "tabs");
    if (tabs) {
      out.tabs = (out.tabs || []).slice();
      kids(tabs, "tab").forEach(function (t) {
        var val = wa(t, "val"), pos = parseInt(wa(t, "pos") || "0", 10) / 56.7;
        if (val === "clear") { out.tabs = out.tabs.filter(function (x) { return Math.abs(x.pos - pos) > 0.5; }); return; }
        if (val === "bar") return;
        out.tabs.push({ t: val === "center" ? "C" : (val === "right" || val === "end" || val === "decimal") ? "R" : "L", pos: pos });
      });
    }
    if (kid(pPr, "pageBreakBefore") && onOff(kid(pPr, "pageBreakBefore"))) out.breakBefore = true;
    return out;
  }

  function copy(o) { var r = {}; for (var k in o) if (Object.prototype.hasOwnProperty.call(o, k)) r[k] = o[k]; return r; }

  async function parseStyles(zip) {
    var res = { para: {}, char: {}, defR: {}, defP: {} };
    var doc = await readXml(zip, "word/styles.xml");
    if (!doc) return res;
    var dd = desc(doc, "docDefaults")[0];
    if (dd) {
      res.defR = readRPr(desc(dd, "rPr")[0], {});
      res.defP = readPPr(desc(dd, "pPr")[0], {});
    }
    var raw = {};
    desc(doc, "style").forEach(function (s) {
      var id = wa(s, "styleId");
      var nameEl = kid(s, "name");
      var based = kid(s, "basedOn");
      raw[id] = { type: wa(s, "type"), name: nameEl ? (wa(nameEl, "val") || "").toLowerCase() : "", based: based ? wa(based, "val") : null, p: readPPr(kid(s, "pPr"), {}), r: readRPr(kid(s, "rPr"), {}), isDefault: wa(s, "default") === "1" };
    });
    function resolve(id, depth) {
      var s = raw[id];
      if (!s || depth > 10) return { p: {}, r: {}, name: "" };
      var base = s.based ? resolve(s.based, depth + 1) : { p: {}, r: {}, name: "" };
      var p = copy(base.p), r = copy(base.r), k;
      for (k in s.p) p[k] = s.p[k];
      for (k in s.r) r[k] = s.r[k];
      var heading = /^heading (\d)$/.exec(s.name) || /^(?:berschrift|ueberschrift|überschrift) ?(\d)$/.exec(s.name);
      var level = heading ? parseInt(heading[1], 10) : (s.name === "title" || s.name === "titel" ? 1 : (base.level || 0));
      return { p: p, r: r, name: s.name, level: level };
    }
    Object.keys(raw).forEach(function (id) {
      var r = resolve(id, 0);
      if (raw[id].type === "character") res.char[id] = r; else res.para[id] = r;
      if (raw[id].type === "paragraph" && raw[id].isDefault) res.defaultPara = id;
    });
    return res;
  }

  async function parseNumbering(zip) {
    var res = {};
    var doc = await readXml(zip, "word/numbering.xml");
    if (!doc) return res;
    var abs = {};
    desc(doc, "abstractNum").forEach(function (a) {
      var levels = {};
      kids(a, "lvl").forEach(function (l) {
        var fmt = kid(l, "numFmt");
        levels[wa(l, "ilvl")] = fmt ? wa(fmt, "val") : "bullet";
      });
      abs[wa(a, "abstractNumId")] = levels;
    });
    desc(doc, "num").forEach(function (n) {
      var an = kid(n, "abstractNumId");
      if (an) res[wa(n, "numId")] = abs[wa(an, "val")] || {};
    });
    return res;
  }

  /* ---------- images ---------- */

  var MIME = { png: "image/png", jpg: "image/jpeg", jpeg: "image/jpeg", gif: "image/gif", bmp: "image/bmp", webp: "image/webp" };

  function blobToDataUrl(blob) {
    return new Promise(function (resolve, reject) {
      var fr = new FileReader();
      fr.onload = function () { resolve(fr.result); };
      fr.onerror = reject;
      fr.readAsDataURL(blob);
    });
  }

  function shrink(dataUrl, type, bytes) {
    return new Promise(function (resolve) {
      var img = new Image();
      img.onload = function () {
        var w = img.naturalWidth, h = img.naturalHeight;
        var scale = Math.min(1, 2000 / Math.max(w, h));
        if (scale === 1 && bytes <= 400 * 1024 && type !== "image/bmp") { resolve(dataUrl); return; }
        var c = document.createElement("canvas");
        c.width = Math.max(1, Math.round(w * scale)); c.height = Math.max(1, Math.round(h * scale));
        var ctx = c.getContext("2d");
        var png = (type === "image/png" || type === "image/gif") && bytes <= 1.5 * 1024 * 1024;
        if (!png) { ctx.fillStyle = "#fff"; ctx.fillRect(0, 0, c.width, c.height); }
        ctx.drawImage(img, 0, 0, c.width, c.height);
        resolve(c.toDataURL(png ? "image/png" : "image/jpeg", 0.85));
      };
      img.onerror = function () { resolve(null); };
      img.src = dataUrl;
    });
  }

  async function imageData(ctx, rid) {
    var rel = ctx.rels[rid];
    if (!rel || rel.external) return null;
    if (ctx.imgCache[rel.target] !== undefined) return ctx.imgCache[rel.target];
    var f = ctx.zip.file(rel.target);
    var ext = rel.target.split(".").pop().toLowerCase();
    var type = MIME[ext];
    if (!f || !type) { ctx.warn(RIICT_FPB_t("Ein Bild im Format ") + ext.toUpperCase() + RIICT_FPB_t(" wurde übersprungen.")); ctx.imgCache[rel.target] = null; return null; }
    var bytes = await f.async("uint8array");
    var url = await blobToDataUrl(new Blob([bytes], { type: type }));
    url = await shrink(url, type, bytes.length);
    ctx.imgCache[rel.target] = url;
    return url;
  }

  function drawingInfo(node) {
    var blip = desc(node, "blip")[0];
    var rid = blip ? (anyAttr(blip, "embed") || anyAttr(blip, "link")) : null;
    var ext = desc(node, "extent")[0];
    var wmm = ext ? parseInt(ext.getAttribute("cx") || "0", 10) / 36000 : 0;
    if (!rid) {
      var im = desc(node, "imagedata")[0]; // VML (w:pict)
      rid = im ? anyAttr(im, "id") : null;
    }
    return { rid: rid, wmm: wmm };
  }

  /* ---------- runs and paragraphs ---------- */

  function spanStyle(rp, defR) {
    var st = [];
    if (rp.font && rp.font !== defR.font) st.push("font-family:" + cssFont(rp.font));
    if (rp.sz && rp.sz !== defR.sz) st.push("font-size:" + rp.sz + "pt");
    if (rp.color && rp.color !== "#000000") st.push("color:" + rp.color);
    if (rp.hl) st.push("background-color:" + rp.hl);
    if (rp.caps) st.push("text-transform:uppercase");
    return st.join(";");
  }

  function cssFont(name) {
    var n = String(name).replace(/["';<>]/g, "");
    var generic = /courier|consol|mono/i.test(n) ? "monospace" : (/times|georgia|cambria|garamond|serif|roman/i.test(n) && !/sans/i.test(n) ? "serif" : "sans-serif");
    var alias = /^calibri$/i.test(n) ? ", Carlito" : (/^cambria$/i.test(n) ? ", Caladea" : "");
    return "'" + n + "'" + alias + ", " + generic;
  }

  function wrapRun(html, rp, defR) {
    if (!html) return "";
    if (rp.b) html = "<strong>" + html + "</strong>";
    if (rp.i) html = "<em>" + html + "</em>";
    if (rp.u) html = "<u>" + html + "</u>";
    if (rp.s) html = "<s>" + html + "</s>";
    if (rp.va === "superscript") html = "<sup>" + html + "</sup>";
    if (rp.va === "subscript") html = "<sub>" + html + "</sub>";
    var st = spanStyle(rp, defR);
    if (st) html = '<span style="' + esc(st) + '">' + html + "</span>";
    return html;
  }

  async function runHtml(r, baseR, ctx, info) {
    var rp = copy(baseR);
    var rPr = kid(r, "rPr");
    if (rPr) {
      var rs = kid(rPr, "rStyle");
      if (rs && ctx.styles.char[wa(rs, "val")]) { var cr = ctx.styles.char[wa(rs, "val")].r; for (var k in cr) rp[k] = cr[k]; }
      readRPr(rPr, rp);
    }
    if (rp.hidden) return "";
    var html = "";
    for (var c = r.firstElementChild; c; c = c.nextElementSibling) {
      switch (c.localName) {
        case "t": html += esc(c.textContent); break;
        case "tab": html += TAB_HTML; info.tabs = true; break;
        case "br":
          if (wa(c, "type") === "page") info.pageBreak = true;
          else html += "<br>";
          break;
        case "cr": html += "<br>"; break;
        case "noBreakHyphen": html += "‑"; break;
        case "softHyphen": html += "­"; break;
        case "sym": { var ch = wa(c, "char"); if (ch) html += esc(String.fromCharCode(parseInt(ch, 16) & 0xFFFF)); break; }
        case "fldChar": {
          var t = wa(c, "fldCharType");
          if (t === "begin") info.fld = 1; else if (t === "separate") info.fld = 2; else if (t === "end") info.fld = 0;
          break;
        }
        case "instrText": break;
        case "drawing":
        case "pict": {
          var d = drawingInfo(c);
          var url = d.rid ? await imageData(ctx, d.rid) : null;
          if (url) {
            info.images.push({ url: url, wmm: d.wmm });
            html += "\u0001IMG" + (info.images.length - 1) + "\u0001";
          }
          break;
        }
      }
    }
    if (info.fld === 1) return ""; // field code, not its result
    return wrapRun(html, rp, ctx.styles.defR);
  }

  async function inlineHtml(p, baseR, ctx, info) {
    var html = "";
    for (var c = p.firstElementChild; c; c = c.nextElementSibling) {
      switch (c.localName) {
        case "r": html += await runHtml(c, baseR, ctx, info); break;
        case "hyperlink": {
          var inner = await inlineHtml(c, baseR, ctx, info);
          var rid = anyAttr(c, "id");
          var rel = rid ? ctx.rels[rid] : null;
          var href = rel && rel.external && /^(https?:|mailto:)/i.test(rel.target) ? rel.target : null;
          html += href ? '<a href="' + esc(href) + '">' + inner + "</a>" : inner;
          break;
        }
        case "fldSimple": case "smartTag": case "ins": case "sdt": case "sdtContent": case "customXml":
          html += await inlineHtml(c.localName === "sdt" ? (kid(c, "sdtContent") || c) : c, baseR, ctx, info);
          break;
      }
    }
    return html;
  }

  async function paragraph(p, ctx) {
    var pPr = kid(p, "pPr");
    var styleId = pPr && kid(pPr, "pStyle") ? wa(kid(pPr, "pStyle"), "val") : ctx.styles.defaultPara;
    var st = ctx.styles.para[styleId] || { p: {}, r: {}, level: 0 };
    var pp = copy(ctx.styles.defP);
    var k;
    for (k in st.p) pp[k] = st.p[k];
    readPPr(pPr, pp);
    var baseR = copy(ctx.styles.defR);
    for (k in st.r) baseR[k] = st.r[k];
    // paragraph mark formatting is not applied to the runs

    var info = { images: [], tabs: false, pageBreak: false, fld: 0 };
    var inner = await inlineHtml(p, baseR, ctx, info);

    var css = [];
    if (pp.align && pp.align !== "left") css.push("text-align:" + pp.align);
    if (pp.left) css.push("margin-left:" + (Math.round(pp.left * 10) / 10) + "mm");
    if (pp.first) css.push("text-indent:" + (Math.round(pp.first * 10) / 10) + "mm");
    css.push("margin-top:" + (pp.before || 0) + "pt");
    css.push("margin-bottom:" + (pp.after !== undefined ? pp.after : 0) + "pt");
    if (pp.line) css.push("line-height:" + pp.line);
    var tabs = "";
    if (pp.tabs && pp.tabs.length) {
      var shift = pp.left || 0;
      tabs = formatTabs(pp.tabs.map(function (t) { return { t: t.t, pos: Math.max(0, t.pos - shift) }; }).filter(function (t) { return t.pos > 0; }));
    }
    var numPr = pPr ? kid(pPr, "numPr") : null;
    var list = null;
    if (numPr) {
      var nid = kid(numPr, "numId") ? wa(kid(numPr, "numId"), "val") : null;
      var lvl = kid(numPr, "ilvl") ? wa(kid(numPr, "ilvl"), "val") : "0";
      if (nid && nid !== "0") {
        var fmt = (ctx.numbering[nid] || {})[lvl] || "bullet";
        list = { ordered: fmt !== "bullet" && fmt !== "none", level: parseInt(lvl, 10) || 0 };
      }
    }
    var tag = st.level >= 1 && st.level <= 3 ? "h" + st.level : "p";
    return {
      tag: tag,
      inner: inner,
      style: css.join(";"),
      tabs: tabs,
      images: info.images,
      pageBreak: info.pageBreak,
      breakBefore: !!pp.breakBefore,
      list: list,
      text: inner.replace(/<[^>]*>/g, "").replace(/\u0001IMG\d+\u0001/g, "").replace(/&nbsp;|\s/g, "")
    };
  }

  function imgTag(im) {
    var w = im.wmm ? Math.min(100, Math.round(im.wmm / CONTENT_MM * 100)) : 100;
    return '<span class="fpb-w-image-frame" style="width:' + w + '%"><img class="fpb-w-image" src="' + im.url + '" alt=""></span>';
  }

  function withImages(html, images) {
    return html.replace(/\u0001IMG(\d+)\u0001/g, function (m, i) {
      var im = images[parseInt(i, 10)];
      var mmw = im && im.wmm ? Math.round(im.wmm * 10) / 10 : 40;
      return im ? '<img class="fpb-w-inline-image" src="' + im.url + '" alt="" style="width:' + mmw + 'mm;max-width:100%;height:auto;vertical-align:middle">' : "";
    });
  }

  var uid = 0;
  function wid() { uid++; return "w" + Date.now().toString(36) + uid; }

  function textWidget(blocks, ctx) {
    var st = [];
    if (ctx.styles.defR.sz) st.push("font-size:" + ctx.styles.defR.sz + "pt");
    if (ctx.styles.defR.font) st.push("font-family:" + cssFont(ctx.styles.defR.font));
    st.push("color:#1c1d21", "text-align:left");
    return '<div class="fpb-widget" data-type="text" data-id="' + wid() + '"><div class="fpb-widget-content"><div class="fpb-w-text fpb-widget-editable" style="' + esc(st.join(";")) + '">' + blocks.join("") + "</div></div></div>";
  }

  function imageWidget(im, align) {
    var al = align && align !== "left" ? ' style="text-align:' + align + '"' : "";
    return '<div class="fpb-widget" data-type="image" data-id="' + wid() + '"><div class="fpb-widget-content"' + al + ">" + imgTag(im) + "</div></div>";
  }

  function pageBreakWidget() {
    return '<div class="fpb-widget" data-type="pagebreak" data-id="' + wid() + '"><div class="fpb-widget-content"><div class="fpb-w-pagebreak"></div></div></div>';
  }

  async function tableWidget(tbl, ctx) {
    var rows = kids(tbl, "tr");
    var grid = [];
    for (var ri = 0; ri < rows.length; ri++) {
      var cells = [];
      for (var c = rows[ri].firstElementChild; c; c = c.nextElementSibling) {
        if (c.localName !== "tc") continue;
        var tcPr = kid(c, "tcPr");
        var span = tcPr && kid(tcPr, "gridSpan") ? parseInt(wa(kid(tcPr, "gridSpan"), "val"), 10) || 1 : 1;
        var vm = tcPr ? kid(tcPr, "vMerge") : null;
        var vmerge = vm ? (wa(vm, "val") === "restart" ? "start" : "cont") : null;
        var shd = tcPr ? kid(tcPr, "shd") : null;
        var bg = shd && /^[0-9a-f]{6}$/i.test(wa(shd, "fill") || "") ? "#" + wa(shd, "fill") : null;
        var parts = [], align = null;
        var ps = kids(c, "p");
        for (var pi = 0; pi < ps.length; pi++) {
          var para = await paragraph(ps[pi], ctx);
          if (!align && para.style.indexOf("text-align:") > -1) align = /text-align:(\w+)/.exec(para.style)[1];
          var h = withImages(para.inner, para.images);
          if (para.tag !== "p") h = "<strong>" + h + "</strong>";
          parts.push(h);
        }
        cells.push({ html: parts.join("<br>"), span: span, vmerge: vmerge, bg: bg, align: align, rows: 1 });
      }
      grid.push(cells);
    }
    // vertical merges -> rowspan
    for (var r = 0; r < grid.length; r++) {
      var col = 0;
      grid[r].forEach(function (cell) {
        cell.col = col; col += cell.span;
        if (cell.vmerge === "start") {
          for (var r2 = r + 1; r2 < grid.length; r2++) {
            var below = null, cc = 0;
            for (var i = 0; i < grid[r2].length; i++) { if (cc === col - cell.span) { below = grid[r2][i]; break; } cc += grid[r2][i].span; }
            if (below && below.vmerge === "cont") { cell.rows++; below.skip = true; } else break;
          }
        }
      });
    }
    var firstHeader = rows[0] && kid(rows[0], "trPr") && kid(kid(rows[0], "trPr"), "tblHeader");
    var html = '<div class="fpb-w-table-wrap"><table class="fpb-w-table fpb-tbl-lines">';
    grid.forEach(function (cells, idx) {
      var isHead = idx === 0 && firstHeader;
      if (idx === 0) html += isHead ? "<thead>" : "<tbody>";
      if (idx === 1 && firstHeader) html += "</thead><tbody>";
      html += "<tr>";
      cells.forEach(function (cell) {
        if (cell.vmerge === "cont" && cell.skip) return;
        var t = isHead ? "th" : "td";
        var st = [];
        if (cell.bg) st.push("background-color:" + cell.bg);
        if (cell.align && cell.align !== "left") st.push("text-align:" + cell.align);
        html += "<" + t + ' class="fpb-widget-editable"' + (cell.span > 1 ? ' colspan="' + cell.span + '"' : "") + (cell.rows > 1 ? ' rowspan="' + cell.rows + '"' : "") + (st.length ? ' style="' + esc(st.join(";")) + '"' : "") + ">" + cell.html + "</" + t + ">";
      });
      html += "</tr>";
    });
    html += (grid.length === 1 && firstHeader ? "</thead>" : "</tbody>") + "</table></div>";
    return '<div class="fpb-widget" data-type="table" data-id="' + wid() + '"><div class="fpb-widget-content">' + html + "</div></div>";
  }

  async function convertBody(nodes, ctx) {
    var out = [];
    var buf = [];
    var listStack = []; // [{ordered, level}]

    function closeLists(toLevel) {
      while (listStack.length > toLevel) { buf.push(listStack.pop().ordered ? "</ol>" : "</ul>"); }
    }
    function flush() {
      closeLists(0);
      if (buf.length) out.push(textWidget(buf, ctx));
      buf = [];
    }

    async function handle(node) {
      var name = node.localName;
      if (name === "sdt") {
        var content = kid(node, "sdtContent");
        if (content) for (var c = content.firstElementChild; c; c = c.nextElementSibling) await handle(c);
        return;
      }
      if (name === "tbl") { flush(); out.push(await tableWidget(node, ctx)); return; }
      if (name !== "p") return;

      var para = await paragraph(node, ctx);
      if (para.breakBefore) { flush(); out.push(pageBreakWidget()); }

      if (!para.text && para.images.length) {
        flush();
        var align = /text-align:(\w+)/.exec(para.style);
        para.images.forEach(function (im) { out.push(imageWidget(im, align ? align[1] : "left")); });
        if (para.pageBreak) out.push(pageBreakWidget());
        return;
      }

      var inner = withImages(para.inner, para.images) || "<br>";
      var attrs = (para.style ? ' style="' + esc(para.style) + '"' : "") + (para.tabs ? ' data-tabs="' + esc(para.tabs) + '"' : "");
      if (para.list) {
        var want = para.list.level + 1;
        if (listStack.length > want) closeLists(want);
        while (listStack.length < want) {
          listStack.push({ ordered: para.list.ordered });
          buf.push(para.list.ordered ? "<ol>" : "<ul>");
        }
        if (listStack.length && listStack[listStack.length - 1].ordered !== para.list.ordered) {
          closeLists(want - 1);
          listStack.push({ ordered: para.list.ordered });
          buf.push(para.list.ordered ? "<ol>" : "<ul>");
        }
        buf.push("<li" + attrs + ">" + inner + "</li>");
      } else {
        closeLists(0);
        buf.push("<" + para.tag + attrs + ">" + inner + "</" + para.tag + ">");
      }
      if (para.pageBreak) { flush(); out.push(pageBreakWidget()); }
    }

    for (var i = 0; i < nodes.length; i++) await handle(nodes[i]);
    flush();
    return out.join("");
  }

  async function docxToHtml(ab) {
    var JSZip = await loadJSZip();
    var zip;
    try { zip = await JSZip.loadAsync(ab); } catch (e) { throw new Error(RIICT_FPB_t("keine gültige .docx-Datei (ältere .doc-Dateien zuerst in Word als .docx speichern)")); }
    var doc = await readXml(zip, "word/document.xml");
    if (!doc) throw new Error(RIICT_FPB_t("keine gültige .docx-Datei"));
    var warnings = [];
    var ctx = {
      zip: zip,
      rels: await readRels(zip, "word/document.xml"),
      styles: await parseStyles(zip),
      numbering: await parseNumbering(zip),
      imgCache: {},
      warn: function (m) { if (warnings.indexOf(m) === -1) warnings.push(m); }
    };
    var body = desc(doc, "body")[0];
    var res = { content: await convertBody(kids(body), ctx), header: "", footer: "", warnings: warnings, title: "" };

    // header and footer of the (last) section: the "default" one
    var sect = kids(body, "sectPr")[0] || desc(body, "sectPr").pop();
    if (sect) {
      for (var part of ["header", "footer"]) {
        var refs = kids(sect, part + "Reference");
        var ref = refs.filter(function (r) { return wa(r, "type") === "default"; })[0] || refs[0];
        var rid = ref ? anyAttr(ref, "id") : null;
        var rel = rid ? ctx.rels[rid] : null;
        if (!rel) continue;
        var pdoc = await readXml(zip, rel.target);
        if (!pdoc) continue;
        var pctx = Object.create(ctx);
        pctx.rels = await readRels(zip, rel.target);
        res[part] = await convertBody(kids(pdoc.documentElement), pctx);
      }
    }
    var core = await readXml(zip, "docProps/core.xml");
    if (core) { var t = desc(core, "title")[0]; if (t) res.title = t.textContent.trim(); }
    return res;
  }

  window.RIICT_FPB_extensions = window.RIICT_FPB_extensions || [];
  window.RIICT_FPB_extensions.push(extend);
  window.RIICT_FPB_docxToHtml = docxToHtml; // for tests
})();
