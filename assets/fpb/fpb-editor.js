/**
 * RIICT Intranet – drag-and-drop content editor (based on the author's Frontend Page Builder).
 */
window.RIICT_FPB_init = function (root, fieldEl) {
  "use strict";

  var ICONS = {
    heading:'<path d="M6 4v16M18 4v16M6 12h12"/>',
    text:'<line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="16" y2="12"/><line x1="4" y1="18" x2="12" y2="18"/>',
    button:'<rect x="3" y="9" width="18" height="6" rx="3"/>',
    image:'<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
    divider:'<line x1="3" y1="12" x2="21" y2="12"/>',
    spacer:'<path d="M12 3v18M8 7l4-4 4 4M8 17l4 4 4-4"/>',
    icon:'<circle cx="12" cy="12" r="9"/><path d="M9 12l2 2 4-4"/>',
    check:'<circle cx="12" cy="12" r="9"/><path d="M9 12l2 2 4-4"/>',
    columns:'<rect x="3" y="4" width="7" height="16" rx="1"/><rect x="14" y="4" width="7" height="16" rx="1"/>',
    list:'<line x1="9" y1="6" x2="21" y2="6"/><line x1="9" y1="12" x2="21" y2="12"/><line x1="9" y1="18" x2="21" y2="18"/><circle cx="4" cy="6" r="1.4"/><circle cx="4" cy="12" r="1.4"/><circle cx="4" cy="18" r="1.4"/>',
    grouplist:'<circle cx="5" cy="7" r="2"/><line x1="10" y1="7" x2="21" y2="7"/><circle cx="5" cy="17" r="2"/><line x1="10" y1="17" x2="21" y2="17"/>',
    yesno:'<path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/><line x1="16" y1="16" x2="21" y2="21"/>',
    trash:'<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>',
    duplicate:'<rect x="9" y="9" width="12" height="12" rx="1.5"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>',
    move:'<polyline points="5 9 2 12 5 15"/><polyline points="9 5 12 2 15 5"/><polyline points="15 19 12 22 9 19"/><polyline points="19 9 22 12 19 15"/><line x1="2" y1="12" x2="22" y2="12"/><line x1="12" y1="2" x2="12" y2="22"/>',
    alignLeft:'<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="14" y2="12"/><line x1="3" y1="18" x2="18" y2="18"/>',
    alignCenter:'<line x1="3" y1="6" x2="21" y2="6"/><line x1="7" y1="12" x2="17" y2="12"/><line x1="5" y1="18" x2="19" y2="18"/>',
    alignRight:'<line x1="3" y1="6" x2="21" y2="6"/><line x1="10" y1="12" x2="21" y2="12"/><line x1="6" y1="18" x2="21" y2="18"/>',
    star:'<polygon points="12 2 15 8.5 22 9.5 17 14.5 18.5 21.5 12 18 5.5 21.5 7 14.5 2 9.5 9 8.5 12 2"/>',
    heart:'<path d="M12 21s-7-4.5-9.5-9A5.5 5.5 0 0 1 12 6a5.5 5.5 0 0 1 9.5 6c-2.5 4.5-9.5 9-9.5 9z"/>',
    flag:'<path d="M4 3v18"/><path d="M4 4h12l-2 4 2 4H4"/>',
    bell:'<path d="M6 8a6 6 0 0 1 12 0c0 5 2 6 2 6H4s2-1 2-6"/><path d="M10 21a2 2 0 0 0 4 0"/>',
    bulb:'<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.5.4.8 1 .8 1.6v.5h5.4v-.5c0-.6.3-1.2.8-1.6A6 6 0 0 0 12 3z"/>',
    shield:'<path d="M12 2l8 4v6c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6l8-4z"/>',
    gear:'<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
    home:'<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
    userIcon:'<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    mail:'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    phone:'<path d="M4 4h4l2 5-2 2a10 10 0 0 0 5 5l2-2 5 2v4a1 1 0 0 1-1 1C10 21 3 14 3 5a1 1 0 0 1 1-1z"/>',
    calendar:'<rect x="3" y="5" width="18" height="16" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/><line x1="8" y1="3" x2="8" y2="7"/><line x1="16" y1="3" x2="16" y2="7"/>',
    clock:'<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 16 14"/>',
    chart:'<line x1="4" y1="20" x2="4" y2="10"/><line x1="10" y1="20" x2="10" y2="4"/><line x1="16" y1="20" x2="16" y2="13"/><line x1="3" y1="21" x2="21" y2="21"/>',
    lock:'<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    tag:'<path d="M20 12l-8 8-9-9V4h7z"/><circle cx="7.5" cy="7.5" r="1.2"/>',
    folder:'<path d="M3 6a1 1 0 0 1 1-1h5l2 3h9a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/>',
    document:'<path d="M6 2h9l5 5v13a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1z"/><path d="M14 2v5h5"/>',
    globe:'<circle cx="12" cy="12" r="9"/><line x1="3" y1="12" x2="21" y2="12"/><path d="M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18z"/>',
    pin:'<path d="M12 22s7-6.5 7-12a7 7 0 1 0-14 0c0 5.5 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
    chat:'<path d="M21 12a8 8 0 0 1-8 8H7l-4 3 1-5.3A8 8 0 1 1 21 12z"/>',
    search:'<circle cx="10.5" cy="10.5" r="6.5"/><line x1="21" y1="21" x2="15.5" y2="15.5"/>',
    plus:'<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
    arrowRight:'<line x1="4" y1="12" x2="20" y2="12"/><polyline points="14 6 20 12 14 18"/>',
    thumbUp:'<path d="M7 22V11l5-9 1 1a3 3 0 0 1 .8 3l-.8 3H19a2 2 0 0 1 2 2l-1.5 8a2 2 0 0 1-2 1.5H7z"/><path d="M7 11H4v11h3"/>',
    x:'<line x1="5" y1="5" x2="19" y2="19"/><line x1="19" y1="5" x2="5" y2="19"/>',
    undo:'<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
    redo:'<path d="M15 14l5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 0 0 0 11H13"/>',
    eye:'<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    quote:'<path d="M10 8H6a1 1 0 0 0-1 1v4a1 1 0 0 0 1 1h3v1a3 3 0 0 1-3 3"/><path d="M19 8h-4a1 1 0 0 0-1 1v4a1 1 0 0 0 1 1h3v1a3 3 0 0 1-3 3"/>',
    code:'<polyline points="8 6 2 12 8 18"/><polyline points="16 6 22 12 16 18"/>',
    table:'<rect x="3" y="4" width="18" height="16" rx="1.5"/><line x1="3" y1="9.5" x2="21" y2="9.5"/><line x1="3" y1="14.8" x2="21" y2="14.8"/><line x1="9" y1="4" x2="9" y2="20"/><line x1="15" y1="4" x2="15" y2="20"/>',
    link:'<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>'
  };
  function svg(name, size){ size = size || 20;
    return '<svg width="'+size+'" height="'+size+'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'+(ICONS[name]||'')+'</svg>';
  }
  function groupItemHtml(){
    return '<div class="fpb-w-group-item">'
      + '<div class="fpb-w-group-icon" data-icon="check">' + svg("check", 17) + '</div>'
      + '<div class="fpb-w-group-body">'
      + RIICT_FPB_t('<div class="fpb-w-group-title fpb-widget-editable" contenteditable="true" data-placeholder="Titel"></div>')
      + RIICT_FPB_t('<div class="fpb-w-group-text fpb-widget-editable" contenteditable="true" data-placeholder="Kurze Beschreibung"></div>')
      + '</div>'
      + RIICT_FPB_t('<button type="button" class="fpb-w-group-del" title="Punkt entfernen">') + svg("x", 11) + '</button>'
      + '</div>';
  }
  // Auswahl an Icons für das Icon-Widget bzw. die Gruppenliste (Anzeigename -> ICONS-Key)
  var ICON_CHOICES = ["check","star","heart","flag","bell","bulb","shield","gear","home","userIcon","mail","phone","calendar","clock","chart","lock","tag","folder","document","globe","pin","chat","search","plus","arrowRight","thumbUp","x"];

  var LIBRARY = [
    {type:"heading",label:RIICT_FPB_t("Überschrift"),icon:"heading",group:"basis"},
    {type:"text",label:RIICT_FPB_t("Text"),icon:"text",group:"basis"},
    {type:"button",label:RIICT_FPB_t("Button"),icon:"button",group:"basis"},
    {type:"icon",label:RIICT_FPB_t("Icon"),icon:"icon",group:"basis"},
    {type:"list",label:RIICT_FPB_t("Liste"),icon:"list",group:"basis"},
    {type:"grouplist",label:RIICT_FPB_t("Gruppenliste"),icon:"grouplist",group:"basis"},
    {type:"yesno",label:RIICT_FPB_t("Ja / Nein"),icon:"yesno",group:"basis"},
    {type:"quote",label:RIICT_FPB_t("Zitat"),icon:"quote",group:"basis"},
    {type:"code",label:RIICT_FPB_t("Code"),icon:"code",group:"basis"},
    {type:"table",label:RIICT_FPB_t("Tabelle"),icon:"table",group:"layout"},
    {type:"columns",label:RIICT_FPB_t("Spalten"),icon:"columns",group:"layout"},
    {type:"divider",label:RIICT_FPB_t("Trenner"),icon:"divider",group:"layout"},
    {type:"spacer",label:RIICT_FPB_t("Abstand"),icon:"spacer",group:"layout"},
    {type:"pagebreak",label:RIICT_FPB_t("Seitenumbruch"),icon:"divider",group:"layout"},
    {type:"image",label:RIICT_FPB_t("Bild"),icon:"image",group:"medien"}
  ];
  // Element types added by extensions (e.g. slides, fpb-office.js):
  // window.RIICT_FPB_types[type] = { label, iconSvg, group, html(), bind(wrap, root), content(wrap, body, ui), style(wrap, body, ui) }
  var TYPES = window.RIICT_FPB_types || {};
  Object.keys(TYPES).forEach(function(t){
    LIBRARY.push({ type: t, label: TYPES[t].label, icon: "", iconSvg: TYPES[t].iconSvg, group: TYPES[t].group || "medien" });
  });
  var SWATCHES = ["none","#1c1d21","#5b5f66","#ffffff","#ee3b6c","#ff8a65","#ffca28","#66bb6a","#26a69a","#42a5f5","#5c6bc0","#ab47bc","#8d6e63","#ec407a","#29b6f6","#9ccc65"];

  var uid = 1;
  function nextId(){ return "w" + (uid++) + "_" + Math.random().toString(36).slice(2,7); }
  var selectedEl = null;

  var page = root.querySelector(".fpb-page");
  var emptyHint = root.querySelector(".fpb-empty-hint");

  /* ---------- sync to hidden field (Kern für die Formular-Einbettung) ---------- */
  var syncTimer = null;
  function rgbToHexInMarkup(html){
    // Browser normalisieren per JS gesetzte Inline-Farben (auch wenn als Hex
    // gesetzt) beim Serialisieren zu rgb()/rgba(). Vor dem Speichern wird das
    // hier zurück in Hex umgewandelt, damit im gespeicherten Inhalt konsequent
    // #rrggbb (bzw. #rrggbbaa bei Transparenz) steht.
    return html.replace(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)/gi, function(m, r, g, b, a){
      function hx(n){ n = Math.max(0, Math.min(255, parseInt(n, 10))); return n.toString(16).padStart(2, "0"); }
      var hex = "#" + hx(r) + hx(g) + hx(b);
      if (a !== undefined && a !== "" && parseFloat(a) < 1) {
        hex += Math.round(parseFloat(a) * 255).toString(16).padStart(2, "0");
      }
      return hex;
    });
  }
  function syncFieldNow(){
    if (!fieldEl) return;
    fieldEl.value = rgbToHexInMarkup(serializePage());
  }
  function syncFieldDebounced(){
    if (!fieldEl) return;
    clearTimeout(syncTimer);
    syncTimer = setTimeout(syncFieldNow, 250);
  }
  if (fieldEl) {
    var observer = new MutationObserver(syncFieldDebounced);
    observer.observe(page, { childList: true, subtree: true, attributes: true, attributeFilter: ["style","class"], characterData: true });
    // Sicherheitsnetz: beim Abschicken des umgebenden Formulars sofort (unverzögert) synchronisieren.
    var hostForm = root.closest("form");
    if (hostForm) hostForm.addEventListener("submit", syncFieldNow, true);
    syncFieldNow();
  }

  /* ---------- panel state ---------- */
  var leftpanel = root.querySelector(".fpb-leftpanel");
  var toggleBtn = root.querySelector(".fpb-toggle-panel");
  var backdrop  = root.querySelector(".fpb-panel-backdrop");
  var grip      = root.querySelector(".fpb-panel-grip");

  function panelIsOpen(){
    return isSheetLayout()
      ? root.classList.contains("fpb-panel-open")
      : !leftpanel.classList.contains("fpb-hidden");
  }

  function setPanel(open){
    if (isSheetLayout()) {
      // The sheet slides over the canvas; the docked classes stay untouched
      // so the desktop layout is restored unchanged on resize.
      root.classList.toggle("fpb-panel-open", open);
    } else {
      leftpanel.classList.toggle("fpb-hidden", !open);
      root.querySelector(".fpb-canvas-wrap").classList.toggle("fpb-full", !open);
    }

    if (toggleBtn) toggleBtn.setAttribute("aria-expanded", open ? "true" : "false");
  }

  /* ---------- element picker ---------- */
  function renderLibrary(filter){
    filter = filter || "";
    root.querySelectorAll(".fpb-elgrid").forEach(function(g){ g.innerHTML = ""; });
    LIBRARY.filter(function(it){ return it.label.toLowerCase().indexOf(filter.toLowerCase()) !== -1; }).forEach(function(item){
      var grid = root.querySelector('.fpb-elgrid[data-group="'+item.group+'"]');
      if(!grid) return;
      var card = document.createElement("div");
      card.className = "fpb-el-card";
      card.setAttribute("role", "button");
      card.setAttribute("tabindex", "0");
      card.setAttribute("aria-label", window.RIICT_FPB_t("%s hinzufügen").replace("%s", item.label));
      card.innerHTML = (item.iconSvg || svg(item.icon,20)) + "<span>" + item.label + "</span>";
      card.title = item.label;

      // Tapping adds the element; pressing and moving drags it into place.
      card.addEventListener("pointerdown", function(e){
        beginDrag(e, card, { mode:"new", type:item.type, label:item.label });
      });
      card.addEventListener("click", function(){
        if (suppressClick) return;
        appendWidget(item.type);
      });
      card.addEventListener("keydown", function(e){
        if (e.key === "Enter" || e.key === " ") { e.preventDefault(); appendWidget(item.type); }
      });

      grid.appendChild(card);
    });
  }
  var searchInput = root.querySelector(".fpb-panel-search");
  if (searchInput) { renderLibrary(); searchInput.addEventListener("input", function(e){ renderLibrary(e.target.value); }); }


  /* ------------------------------------------------------------------
   *  Einfügen aus der Zwischenablage (2.3.0)
   *
   *  Aus Word, Outlook, Google Docs oder Webseiten kopierter Text bringt
   *  fremdes HTML mit: Inline-Styles (Schriftart, -größe, Farbe, Hinter-
   *  grund), verschachtelte <span>/<font>/<div>, Word-Klassen, <o:p> usw.
   *  Dieses Markup überschreibt die Editor-Einstellungen und lässt sich mit
   *  den Formatierungsknöpfen kaum wieder entfernen. Deshalb wird jeder
   *  Paste abgefangen und auf eine kleine, saubere Struktur reduziert:
   *  Absätze, Listen, Zeilenumbrüche, fett, kursiv, unterstrichen,
   *  durchgestrichen, hoch-/tiefgestellt und Links. Alles andere entfällt.
   * ------------------------------------------------------------------ */
  var PASTE_SKIP  = /^(SCRIPT|STYLE|META|LINK|TITLE|HEAD|NOSCRIPT|TEMPLATE|IFRAME|OBJECT|EMBED|SVG|CANVAS|VIDEO|AUDIO|IMG|PICTURE|SOURCE|INPUT|BUTTON|SELECT|TEXTAREA|XML)$/;
  var PASTE_BLOCK = /^(P|DIV|H[1-6]|BLOCKQUOTE|PRE|SECTION|ARTICLE|HEADER|FOOTER|ASIDE|MAIN|NAV|FIGURE|FIGCAPTION|ADDRESS|DL|DT|DD|TABLE|THEAD|TBODY|TFOOT|TR|CAPTION|FORM|FIELDSET|CENTER|HR)$/;

  // Welche Art Inhalt ein Eingabebereich verträgt.
  function editMode(ed){
    if (!ed) return "inline";
    var cl = ed.classList;
    if (cl.contains("fpb-w-text") || cl.contains("fpb-sl-text")) return "block";
    if (cl.contains("fpb-w-list")) return "list";
    if (cl.contains("fpb-w-code")) return "code";
    if (ed.nodeName === "TD" || ed.nodeName === "TH") return "cell";
    if (cl.contains("fpb-w-group-text") || cl.contains("fpb-w-quote")) return "inline";
    return "plain"; // Überschrift, Button, Icon-Beschriftung, Gruppentitel, Zitat-Quelle
  }

  function editableFrom(node){
    var el = node && (node.nodeType === 1 ? node : node.parentNode);
    if (!el || !el.closest) return null;
    var ed = el.closest('[contenteditable="true"]');
    return (ed && page.contains(ed)) ? ed : null;
  }

  function safeHref(href){
    href = (href || "").trim();
    return /^(https?:|mailto:|tel:|#|\/)/i.test(href) ? href : "";
  }

  // Formate, die ein Element beisteuert – aus dem Tag und aus Inline-Styles
  // (Google Docs markiert Fettes z. B. als <span style="font-weight:700">).
  function formatsOf(el, tag){
    var out = [];
    var st = (el.getAttribute("style") || "").toLowerCase();
    var normalWeight = /font-weight\s*:\s*(normal|[1-5]00)/.test(st);

    if ((tag === "B" || tag === "STRONG") && !normalWeight) out.push({ tag:"b" });
    if (/^H[1-6]$/.test(tag)) out.push({ tag:"b" });
    if (/font-weight\s*:\s*(bold|bolder|[6-9]00)/.test(st)) out.push({ tag:"b" });

    if ((tag === "I" || tag === "EM") && !/font-style\s*:\s*normal/.test(st)) out.push({ tag:"i" });
    if (/font-style\s*:\s*italic/.test(st)) out.push({ tag:"i" });

    if (tag === "U" || tag === "INS" || /text-decoration[^;]*underline/.test(st)) out.push({ tag:"u" });
    if (tag === "S" || tag === "STRIKE" || tag === "DEL" || /text-decoration[^;]*line-through/.test(st)) out.push({ tag:"s" });

    if (tag === "SUB" || /vertical-align\s*:\s*sub/.test(st)) out.push({ tag:"sub" });
    if (tag === "SUP" || /vertical-align\s*:\s*super/.test(st)) out.push({ tag:"sup" });

    if (tag === "A") {
      var href = safeHref(el.getAttribute("href"));
      if (href) out.push({ tag:"a", href:href });
    }
    return out;
  }

  function withFormats(base, extra){
    var res = base.slice();
    extra.forEach(function(f){
      var dup = res.some(function(x){ return x.tag === f.tag; });
      if (!dup) res.push(f);
    });
    return res;
  }

  /*
   * Baut aus einem fremden DOM-Baum ein sauberes Fragment.
   * mode "block"  → <p>, <ul>/<ol>/<li> mit Inline-Formaten
   * mode "list"   → nur <li>-Einträge
   * mode "inline" → nur Inline-Formate, Absätze werden zu <br>
   */
  function cleanTree(srcRoot, mode){
    var frag = document.createDocumentFragment();
    var blockMode = (mode === "block" || mode === "list");
    var block = null, list = null, liDepth = 0, listDepth = 0, pendingBreak = false;

    function container(){
      if (!blockMode) {
        if (pendingBreak) { frag.appendChild(document.createElement("br")); pendingBreak = false; }
        return frag;
      }
      if (!block) {
        if (liDepth > 0 || mode === "list") {
          if (!list) { list = document.createElement("ul"); frag.appendChild(list); }
          block = document.createElement("li");
          list.appendChild(block);
        } else {
          list = null;
          block = document.createElement("p");
          frag.appendChild(block);
        }
      }
      if (pendingBreak) { block.appendChild(document.createElement("br")); pendingBreak = false; }
      return block;
    }

    function hasContent(){
      if (!blockMode) return !!frag.lastChild && !pendingBreak;
      return !!block && !!block.lastChild && !pendingBreak;
    }

    function boundary(){
      if (!blockMode) { if (frag.lastChild) pendingBreak = true; return; }
      if (liDepth > 0) { if (block && block.lastChild) pendingBreak = true; return; }
      block = null; pendingBreak = false;
    }

    function emitText(str, fmt){
      str = str.replace(/[\s ]+/g, " ");
      if (!str) return;
      if (str === " " && !hasContent()) return;
      var node = document.createTextNode(str);
      for (var i = fmt.length - 1; i >= 0; i--) {
        var w = document.createElement(fmt[i].tag);
        if (fmt[i].href) w.setAttribute("href", fmt[i].href);
        w.appendChild(node);
        node = w;
      }
      container().appendChild(node);
    }

    function emitBreak(){
      if (!hasContent()) return;
      if (mode === "list" && liDepth === 0) { block = null; return; } // Zeile = eigener Punkt
      container().appendChild(document.createElement("br"));
    }

    function walk(node, fmt){
      for (var c = node.firstChild; c; c = c.nextSibling) {
        if (c.nodeType === 3) { emitText(c.nodeValue, fmt); continue; }
        if (c.nodeType !== 1) continue;

        var tag = c.nodeName.toUpperCase();
        var style = (c.getAttribute("style") || "").toLowerCase();
        if (PASTE_SKIP.test(tag)) continue;
        if (/mso-list\s*:\s*ignore/.test(style)) continue;       // Word-Aufzählungszeichen
        if (/display\s*:\s*none/.test(style)) continue;
        if (tag === "BR") { emitBreak(); continue; }

        // Word exportiert Listen als Absätze mit Klasse MsoListParagraph*.
        if (/MsoList/i.test(c.getAttribute("class") || "")) tag = "LI";

        var f = withFormats(fmt, formatsOf(c, tag));

        if (tag === "UL" || tag === "OL") {
          if (blockMode) {
            if (listDepth === 0 && liDepth === 0) {
              block = null; pendingBreak = false;
              list = document.createElement(mode === "list" ? "ul" : tag.toLowerCase());
              frag.appendChild(list);
            }
            listDepth++; walk(c, f); listDepth--;
            if (listDepth === 0 && liDepth === 0) { block = null; if (mode !== "list") list = null; }
          } else {
            boundary(); walk(c, f); boundary();
          }
          continue;
        }

        if (tag === "LI") {
          if (blockMode) {
            if (!list) { list = document.createElement("ul"); frag.appendChild(list); }
            liDepth++;
            block = null; pendingBreak = false;
            walk(c, f);
            liDepth--;
            block = null; pendingBreak = false;
          } else {
            boundary(); emitText("• ", []); walk(c, f); boundary();
          }
          continue;
        }

        if (tag === "TD" || tag === "TH") { walk(c, f); emitText(" ", []); continue; }

        if (PASTE_BLOCK.test(tag)) {
          if (mode === "list" && liDepth === 0) block = null;
          boundary(); walk(c, f); boundary();
          continue;
        }

        walk(c, f); // span, font, o:p, a, b, … → nur Inhalt + Formate
      }
    }

    walk(srcRoot, []);
    tidy(frag);
    return frag;
  }

  // Räumt das Ergebnis auf: gleiche Nachbarn zusammenführen, Umbrüche am
  // Blockende entfernen, leere Absätze/Listen verwerfen.
  function tidy(node){
    var c = node.firstChild;
    while (c) {
      var next = c.nextSibling;
      if (c.nodeType === 1) {
        while (next && next.nodeType === 1 && next.nodeName === c.nodeName &&
               /^(B|I|U|S|SUB|SUP|A)$/.test(c.nodeName) &&
               (c.getAttribute("href") || "") === (next.getAttribute("href") || "")) {
          while (next.firstChild) c.appendChild(next.firstChild);
          var gone = next; next = next.nextSibling; gone.remove();
        }
        tidy(c);
        if (/^(P|LI)$/.test(c.nodeName)) {
          while (c.lastChild && c.lastChild.nodeName === "BR") c.lastChild.remove();
          if (c.lastChild && c.lastChild.nodeType === 3) c.lastChild.nodeValue = c.lastChild.nodeValue.replace(/\s+$/, "");
          if (!c.textContent.trim()) c.remove();
        } else if (/^(UL|OL)$/.test(c.nodeName) && !c.querySelector("li")) {
          c.remove();
        }
      }
      c = next;
    }
  }

  function escapeHtml(s){
    return s.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;");
  }

  // Reiner Text → einfaches HTML, das anschließend denselben Filter durchläuft.
  function plainToHtml(text, mode){
    text = text.replace(/\r\n?/g, "\n").trim();
    if (mode === "list") {
      return text.split("\n").map(function(l){ return l.replace(/^\s*([-*•·–]|\d+[.)])\s+/, "").trim(); })
        .filter(Boolean).map(function(l){ return "<li>" + escapeHtml(l) + "</li>"; }).join("");
    }
    if (mode === "inline") return escapeHtml(text).replace(/\n/g, "<br>");
    return text.split(/\n\s*\n/).map(function(p){
      return "<p>" + escapeHtml(p.trim()).replace(/\n/g, "<br>") + "</p>";
    }).join("");
  }

  function cleanHtml(html, mode){
    var doc = new DOMParser().parseFromString(html, "text/html");
    return cleanTree(doc.body, mode);
  }

  // Blockgrenze am Cursor finden (<p>/<li> innerhalb des Eingabebereichs).
  function blockAt(node, ed){
    var el = node.nodeType === 1 ? node : node.parentNode;
    while (el && el !== ed) {
      if (/^(P|LI|H[1-6]|DIV|BLOCKQUOTE)$/.test(el.nodeName)) return el;
      el = el.parentNode;
    }
    return null;
  }

  function wrapLooseInline(ed, marker){
    var run = [];
    function flush(){
      var keep = run.some(function(n){ return n === marker || (n.nodeType === 1 && n.nodeName !== "BR") || (n.nodeType === 3 && n.nodeValue.trim()); });
      if (keep) {
        var p = document.createElement("p");
        ed.insertBefore(p, run[0]);
        run.forEach(function(n){ p.appendChild(n); });
      }
      run = [];
    }
    Array.prototype.slice.call(ed.childNodes).forEach(function(n){
      if (n.nodeType === 1 && /^(P|UL|OL|DIV|H[1-6]|BLOCKQUOTE|TABLE)$/.test(n.nodeName)) flush();
      else run.push(n);
    });
    flush();
  }

  function asListItems(frag){
    var out = document.createDocumentFragment();
    Array.prototype.slice.call(frag.childNodes).forEach(function(n){
      if (n.nodeName === "UL" || n.nodeName === "OL") {
        Array.prototype.slice.call(n.children).forEach(function(li){ out.appendChild(li); });
      } else if (n.nodeName === "P" || n.nodeName === "LI") {
        var li = document.createElement("li");
        while (n.firstChild) li.appendChild(n.firstChild);
        out.appendChild(li);
      } else {
        var li2 = document.createElement("li"); li2.appendChild(n); out.appendChild(li2);
      }
    });
    return out;
  }

  function placeCaretAfter(node){
    var sel = window.getSelection();
    var r = document.createRange();
    if (node.nodeType === 1 && /^(P|LI)$/.test(node.nodeName)) {
      r.selectNodeContents(node); r.collapse(false);
    } else {
      r.setStartAfter(node); r.collapse(true);
    }
    sel.removeAllRanges(); sel.addRange(r);
  }

  function insertClean(ed, frag){
    var sel = window.getSelection();
    if (!sel.rangeCount) return;
    var range = sel.getRangeAt(0);
    if (!ed.contains(range.commonAncestorContainer)) return;
    range.deleteContents();

    var hasBlocks = Array.prototype.some.call(frag.childNodes, function(n){ return /^(P|UL|OL|LI)$/.test(n.nodeName); });
    if (!frag.lastChild) return;

    // Loser Text direkt im Textblock (z. B. "Hallo" ohne <p>) wird zuerst in
    // Absätze gefasst, sonst landen eingefügte Absätze mitten in einer Zeile.
    if (hasBlocks && ed.classList.contains("fpb-w-text")) {
      var marker = document.createTextNode("");
      range.insertNode(marker);
      wrapLooseInline(ed, marker);
      range = document.createRange();
      range.setStart(marker, 0);
      range.collapse(true);
    }

    var blk = hasBlocks ? blockAt(range.startContainer, ed) : null;

    if (blk && blk.nodeName === "LI") frag = asListItems(frag);

    // Einfügen mitten in einem Absatz/Punkt: Block am Cursor teilen, damit
    // keine Absätze ineinander verschachtelt werden.
    if (blk) {
      var tailRange = document.createRange();
      tailRange.setStart(range.startContainer, range.startOffset);
      tailRange.setEnd(blk, blk.childNodes.length);
      var tail = tailRange.extractContents();

      // Erster eingefügter Absatz setzt den aktuellen fort.
      var first = frag.firstChild;
      if (first && first.nodeName === (blk.nodeName === "LI" ? "LI" : "P")) {
        while (first.firstChild) blk.appendChild(first.firstChild);
        first.remove();
      }

      var last = blk;
      var anchor = blk.nextSibling;
      var inserted = Array.prototype.slice.call(frag.childNodes);
      blk.parentNode.insertBefore(frag, anchor);
      if (inserted.length) last = inserted[inserted.length - 1];

      var caretNode = last;
      var tailHasText = tail.textContent.replace(/​/g, "").trim() !== "";
      if (tailHasText) {
        if (/^(P|LI)$/.test(last.nodeName) && last !== blk && last.nodeName === blk.nodeName) {
          var mark = last.lastChild;
          last.appendChild(tail);
          caretNode = mark || last;
        } else {
          var restBlk = document.createElement(blk.nodeName.toLowerCase());
          restBlk.appendChild(tail);
          last.parentNode.insertBefore(restBlk, last.nextSibling);
          caretNode = last;
        }
      }
      if (!blk.textContent.trim() && !blk.querySelector("br,img")) {
        if (blk.nextSibling) blk.remove();
      }
      placeCaretAfter(caretNode);
      return;
    }

    var lastNode = frag.lastChild;
    range.insertNode(frag);
    placeCaretAfter(lastNode);
  }

  function handlePaste(e){
    var ed = editableFrom(e.target);
    if (!ed) return;
    var cd = e.clipboardData || window.clipboardData;
    if (!cd) return;

    var html = cd.getData("text/html") || "";
    var text = cd.getData("text/plain") || cd.getData("Text") || "";
    var mode = editMode(ed);

    e.preventDefault();
    checkpoint();

    if (mode === "code") {
      var codeText = text || (html ? cleanHtml(html, "block").textContent : "");
      if (codeText) insertCodeText(ed, codeText.replace(/\r\n?/g, "\n"));
      return;
    }
    if (mode === "cell" && pasteIntoTable(ed, html, text)) return;
    if (mode === "block" && pasteTableAsWidget(ed, html)) return;
    if (mode === "cell") mode = "inline";

    if (mode === "plain") {
      var line = (text || (html ? cleanHtml(html, "inline").textContent : "")).replace(/\s+/g, " ").trim();
      if (line) document.execCommand("insertText", false, line);
      return;
    }

    var frag = html ? cleanHtml(html, mode) : cleanHtml(plainToHtml(text, mode), mode);

    // Enthält das HTML keinen Text (z. B. nur ein Bild), auf reinen Text ausweichen.
    if (!frag.textContent.trim() && text.trim()) frag = cleanHtml(plainToHtml(text, mode), mode);
    if (!frag.textContent.trim()) return;

    insertClean(ed, frag);
  }

  page.addEventListener("paste", handlePaste);

  // Gezogene Texte (z. B. von einer anderen Webseite) wie einen Paste behandeln.
  page.addEventListener("drop", function(e){
    var ed = editableFrom(e.target);
    if (!ed || !e.dataTransfer) return;
    var html = e.dataTransfer.getData("text/html");
    var text = e.dataTransfer.getData("text/plain");
    if (!html && !text) return;
    e.preventDefault();

    var r = null;
    if (document.caretRangeFromPoint) r = document.caretRangeFromPoint(e.clientX, e.clientY);
    else if (document.caretPositionFromPoint) {
      var p = document.caretPositionFromPoint(e.clientX, e.clientY);
      if (p) { r = document.createRange(); r.setStart(p.offsetNode, p.offset); r.collapse(true); }
    }
    if (r && ed.contains(r.startContainer)) {
      var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r);
    } else return;

    var mode = editMode(ed);
    checkpoint();
    if (mode === "code") { insertCodeText(ed, (text || "").replace(/\r\n?/g, "\n")); return; }
    if (mode === "cell") mode = "inline";
    if (mode === "plain") {
      document.execCommand("insertText", false, (text || "").replace(/\s+/g, " ").trim());
      return;
    }
    var frag = html ? cleanHtml(html, mode) : cleanHtml(plainToHtml(text, mode), mode);
    if (frag.textContent.trim()) insertClean(ed, frag);
  });

  // Enter: einzeilige Felder bleiben einzeilig, Gruppentext bekommt einen
  // einfachen Zeilenumbruch statt verschachtelter <div>-Blöcke.
  page.addEventListener("keydown", function(e){
    if (e.key !== "Enter" || e.isComposing) return;
    var ed = editableFrom(e.target);
    if (!ed) return;
    var mode = editMode(ed);
    if (mode === "plain") {
      e.preventDefault();
      if (ed.classList.contains("fpb-w-heading")) headingEnter(ed);
      return;
    }
    if (mode === "inline" || mode === "cell") { e.preventDefault(); document.execCommand("insertLineBreak"); }
    if (mode === "code") { e.preventDefault(); codeEnter(ed); }
  });

  // Browser sollen Formatierungen als <b>/<i> statt als style-Spans setzen
  // und Enter im Textblock als <p> statt als <div> anlegen.
  try { document.execCommand("styleWithCSS", false, false); } catch (err) {}
  try { document.execCommand("defaultParagraphSeparator", false, "p"); } catch (err) {}

  // Bereits eingefügten, "verschmutzten" Inhalt nachträglich säubern.
  function cleanEditable(ed){
    checkpoint();
    var mode = editMode(ed);
    if (mode === "code") { ed.textContent = ed.textContent; return; }
    if (mode === "cell") mode = "inline";
    if (mode === "plain") { ed.textContent = ed.textContent.replace(/\s+/g, " ").trim(); return; }
    var frag = cleanHtml(ed.innerHTML, mode);
    if (mode === "list") frag = asListItems(frag);
    ed.innerHTML = "";
    ed.appendChild(frag);
    if (mode === "list" && !ed.querySelector("li")) {
      ed.innerHTML = RIICT_FPB_t('<li data-placeholder="Listenpunkt eingeben – Enter für weitere Punkte"></li>');
    }
  }

  // Text-Elemente von früher (<p class="fpb-w-text">) in einen <div> umbauen,
  // damit darin mehrere Absätze und Listen gültig verschachtelt werden können.
  function upgradeTextElements(scope){
    scope.querySelectorAll("p.fpb-w-text").forEach(function(p){
      var d = document.createElement("div");
      Array.prototype.forEach.call(p.attributes, function(a){ d.setAttribute(a.name, a.value); });
      while (p.firstChild) d.appendChild(p.firstChild);
      p.replaceWith(d);
    });
  }


  /* ------------------------------------------------------------------
   *  Direkt bearbeiten (2.4.0)
   * ------------------------------------------------------------------ */
  var EDITABLE_SEL = ".fpb-widget-editable, .fpb-w-heading, .fpb-w-text, .fpb-w-list, .fpb-w-button, .fpb-w-group-title, .fpb-w-group-text, .fpb-w-icon-box > span, .fpb-w-quote, .fpb-w-quote-cite, .fpb-w-code, .fpb-w-table th, .fpb-w-table td, .fpb-sl-text";

  // Gespeicherter Inhalt kann sein contenteditable verloren haben, z. B. wenn
  // das einbindende Formular mit wp_kses_post() statt fpb_sanitize_content()
  // gefiltert hat. Dann wäre der Text gar nicht mehr anklickbar.
  function ensureEditable(scope){
    scope.querySelectorAll(EDITABLE_SEL).forEach(function(el){
      if (el.closest(".fpb-widget-toolbar")) return;
      el.classList.add("fpb-widget-editable");
      if (el.getAttribute("contenteditable") !== "true") el.setAttribute("contenteditable", "true");
      if (el.classList.contains("fpb-w-code")) el.setAttribute("spellcheck", "false");
    });
  }

  function editablesOf(wrap){
    return Array.prototype.filter.call(wrap.querySelectorAll('[contenteditable="true"]'), function(el){
      return el.closest(".fpb-widget") === wrap;
    });
  }

  function nearestEditable(wrap, x, y){
    var best = null, bestD = Infinity;
    editablesOf(wrap).forEach(function(el){
      var r = el.getBoundingClientRect();
      var dx = x < r.left ? r.left - x : (x > r.right ? x - r.right : 0);
      var dy = y < r.top ? r.top - y : (y > r.bottom ? y - r.bottom : 0);
      var d = dx * dx + dy * dy;
      if (d < bestD) { bestD = d; best = el; }
    });
    return best;
  }

  function caretFromPoint(x, y){
    if (document.caretRangeFromPoint) return document.caretRangeFromPoint(x, y);
    if (document.caretPositionFromPoint) {
      var p = document.caretPositionFromPoint(x, y);
      if (!p) return null;
      var r = document.createRange(); r.setStart(p.offsetNode, p.offset); r.collapse(true); return r;
    }
    return null;
  }

  function placeCaretEnd(ed){
    var r = document.createRange();
    r.selectNodeContents(ed);
    r.collapse(false);
    var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(r);
  }

  // Fokus setzen und Cursor an die Stelle, die dem Klickpunkt am nächsten liegt.
  function focusAt(ed, x, y){
    try { ed.focus({ preventScroll: true }); } catch (err) { ed.focus(); }
    var r = ed.getBoundingClientRect();
    var cx = Math.min(Math.max(x, r.left + 1), r.right - 1);
    var cy = Math.min(Math.max(y, r.top + 1), r.bottom - 1);
    var range = caretFromPoint(cx, cy);
    if (range && ed.contains(range.startContainer)) {
      var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(range);
    } else {
      placeCaretEnd(ed);
    }
  }

  function focusFirstEditable(wrap){
    var ed = editablesOf(wrap)[0];
    if (!ed) return;
    try { ed.focus({ preventScroll: true }); } catch (err) { ed.focus(); }
    placeCaretEnd(ed);
  }

  // Das Element, in dem gerade geschrieben wird, markieren und auswählen –
  // auch wenn der Fokus per Tab-Taste oder Programm hineinkommt.
  page.addEventListener("focusin", function(e){
    var ed = editableFrom(e.target);
    if (!ed) return;
    var wrap = ed.closest(".fpb-widget");
    page.querySelectorAll(".fpb-widget.fpb-editing").forEach(function(w){ if (w !== wrap) w.classList.remove("fpb-editing"); });
    if (wrap) {
      wrap.classList.add("fpb-editing");
      if (selectedEl !== wrap && !drag) selectWidget(wrap);
    }
  });
  page.addEventListener("focusout", function(e){
    var wrap = e.target.closest && e.target.closest(".fpb-widget");
    if (wrap && !wrap.contains(e.relatedTarget)) wrap.classList.remove("fpb-editing");
  });

  /* ---------- toolbar ---------- */
  function buildToolbar(type){
    var toolbar = document.createElement("div");
    toolbar.className = "fpb-widget-toolbar";
    var label = (LIBRARY.filter(function(l){return l.type===type;})[0] || {}).label || type;
    toolbar.innerHTML =
      '<span class="fpb-wt-label">'+label+'</span>' +
      '<button class="fpb-wt-btn fpb-wt-settings" title="Einstellungen" type="button" aria-label="Einstellungen">'+svg("gear",13)+'</button>' +
      '<button class="fpb-wt-btn fpb-wt-move" title="Verschieben" type="button" aria-label="Verschieben">'+svg("move",13)+'</button>' +
      RIICT_FPB_t('<button class="fpb-wt-btn fpb-wt-dup" title="Duplizieren" type="button">')+svg("duplicate",13)+'</button>' +
      RIICT_FPB_t('<button class="fpb-wt-btn fpb-wt-del" title="Löschen" type="button">')+svg("trash",13)+'</button>';
    return toolbar;
  }

  function bindWidget(wrap){
    if (!wrap.dataset.id) wrap.dataset.id = nextId();

    var toolbar = wrap.querySelector(":scope > .fpb-widget-toolbar");
    if (!toolbar) {
      toolbar = buildToolbar(wrap.dataset.type);
      wrap.insertBefore(toolbar, wrap.firstChild);
    }

    ensureEditable(wrap);

    // Klick/Tipp in ein Element: Cursor sofort in den Text setzen.
    //  - Direkt in den Text geklickt → der Browser setzt den Cursor selbst,
    //    wir wählen nur das Element aus, ohne den Fokus anzutasten.
    //  - Daneben geklickt (Innenabstand, Icon, Rand) → nächstgelegenes
    //    Textfeld fokussieren und den Cursor an die nächste Stelle setzen.
    // Auf dem Handy bleibt das Einstellungs-Sheet dabei zu, damit es den
    // Text und die Tastatur nicht verdeckt; es öffnet sich über das
    // Zahnrad in der Element-Werkzeugleiste.
    wrap.addEventListener("click", function(e){
      e.stopPropagation();
      if (e.target.closest(".fpb-widget-toolbar")) return;
      if (e.target.closest(".fpb-widget") !== wrap) return; // verschachtelte Elemente regeln das selbst

      var ed = editableFrom(e.target);
      var interactive = e.target.closest("button, a[href], input, select, textarea, .fpb-w-group-icon, .fpb-w-group-add, .fpb-w-group-del, [data-role], .fpb-sl-item, .fpb-w-slide");

      if (!ed && !interactive) {
        ed = nearestEditable(wrap, e.clientX, e.clientY);
        if (ed) focusAt(ed, e.clientX, e.clientY);
      }

      selectWidget(wrap, { openSheet: !ed && !interactive });
    });

    toolbar.querySelector(".fpb-wt-settings").addEventListener("click", function(e){
      e.stopPropagation();
      selectWidget(wrap, { openSheet: true, force: true });
    });

    toolbar.querySelector(".fpb-wt-del").addEventListener("click", function(e){
      e.stopPropagation();
      checkpoint();
      if (selectedEl === wrap) deselect();
      wrap.remove();
      checkEmpty();
    });
    toolbar.querySelector(".fpb-wt-dup").addEventListener("click", function(e){
      e.stopPropagation();
      checkpoint();
      var clone = wrap.cloneNode(true);
      clone.dataset.id = nextId();
      clone.classList.remove("fpb-selected");
      bindWidget(clone);
      wrap.after(clone);
    });
    toolbar.querySelector(".fpb-wt-move").addEventListener("pointerdown", function(e){
      e.stopPropagation();
      var label = (LIBRARY.filter(function(l){ return l.type === wrap.dataset.type; })[0] || {}).label || RIICT_FPB_t("Element");
      beginDrag(e, e.currentTarget, { mode:"move", el:wrap, label:label });
    });

    if (wrap.dataset.type === "image") {
      var dropRole = wrap.querySelector('[data-role="img-drop"]');
      if (dropRole) {
        dropRole.addEventListener("click", function(e){
          e.stopPropagation();
          fpbPickImageFile(wrap);
        });
      }
      fpbImageFrame(wrap);
    }

    if (wrap.dataset.type === "grouplist") {
      var glist = wrap.querySelector(".fpb-w-grouplist");
      if (glist) {
        glist.addEventListener("click", function(e){
          var addBtn = e.target.closest(".fpb-w-group-add");
          if (addBtn) {
            e.stopPropagation();
            addBtn.insertAdjacentHTML("beforebegin", groupItemHtml());
            return;
          }
          var delBtn = e.target.closest(".fpb-w-group-del");
          if (delBtn) {
            e.stopPropagation();
            var item = delBtn.closest(".fpb-w-group-item");
            if (item && glist.querySelectorAll(".fpb-w-group-item").length > 1) item.remove();
            return;
          }
          var iconEl = e.target.closest(".fpb-w-group-icon");
          if (iconEl) {
            e.stopPropagation();
            var cur = iconEl.dataset.icon || "check";
            var idx = ICON_CHOICES.indexOf(cur);
            var next = ICON_CHOICES[(idx + 1) % ICON_CHOICES.length];
            iconEl.dataset.icon = next;
            iconEl.innerHTML = svg(next, 17);
          }
        });
      }
    }

    if (TYPES[wrap.dataset.type] && TYPES[wrap.dataset.type].bind) {
      try { TYPES[wrap.dataset.type].bind(wrap, root); } catch (err) { if (window.console) console.error(err); }
    }
  }

  function createWidget(type){
    var wrap = document.createElement("div");
    wrap.className = "fpb-widget";
    wrap.dataset.type = type;
    wrap.dataset.id = nextId();

    var content = document.createElement("div");
    content.className = "fpb-widget-content";

    if (type === "heading") {
      content.innerHTML = RIICT_FPB_t('<h2 class="fpb-w-heading fpb-widget-editable" contenteditable="true" data-placeholder="Überschrift eingeben" style="text-align:left;color:#1c1d21;"></h2>');
    } else if (type === "text") {
      content.innerHTML = RIICT_FPB_t('<div class="fpb-w-text fpb-widget-editable" contenteditable="true" data-placeholder="Text eingeben…" style="text-align:left;color:#4a4d52;"></div>');
    } else if (type === "button") {
      content.innerHTML = RIICT_FPB_t('<div style="text-align:left;"><span class="fpb-w-button fpb-widget-editable" contenteditable="true" data-placeholder="Button-Text" style="background:#ee3b6c;color:#ffffff;"></span></div>');
    } else if (type === "image") {
      content.innerHTML = '<div class="fpb-w-image-placeholder" data-role="img-drop">'+svg("image",26)+RIICT_FPB_t('<div style="margin-top:8px;">Klicken, um ein Bild einzufügen</div></div>');
    } else if (type === "divider") {
      content.innerHTML = '<hr class="fpb-w-divider">';
    } else if (type === "spacer") {
      content.innerHTML = '<div class="fpb-w-spacer" style="height:40px;"></div>';
    } else if (type === "icon") {
      content.innerHTML = '<div class="fpb-w-icon-box" data-icon="check"><div class="fpb-w-icon-circle">'+svg("check",24)+'</div><span class="fpb-widget-editable" contenteditable="true" data-placeholder="Beschriftung" style="font-size:14px;color:#1c1d21;"></span></div>';
    } else if (type === "columns") {
      content.innerHTML = RIICT_FPB_t('<div class="fpb-w-columns"><div class="fpb-w-col-drop" data-role="col">Spalte 1 — Elemente hier ablegen</div><div class="fpb-w-col-drop" data-role="col">Spalte 2 — Elemente hier ablegen</div></div>');
    } else if (type === "list") {
      content.innerHTML = RIICT_FPB_t('<ul class="fpb-w-list fpb-widget-editable" contenteditable="true"><li data-placeholder="Listenpunkt eingeben – Enter für weitere Punkte"></li></ul>');
    } else if (type === "grouplist") {
      content.innerHTML = '<div class="fpb-w-grouplist">' + groupItemHtml() + groupItemHtml() + RIICT_FPB_t('<button type="button" class="fpb-w-group-add">+ Punkt hinzufügen</button></div>');
    } else if (type === "yesno") {
      content.innerHTML = '<span class="fpb-w-yesno" data-value="ja">'+svg("check",14)+'<span>Ja</span></span>';
    } else if (type === "quote") {
      content.innerHTML = RIICT_FPB_t('<figure class="fpb-w-quote-box"><blockquote class="fpb-w-quote fpb-widget-editable" contenteditable="true" data-placeholder="Zitat eingeben…"></blockquote><figcaption class="fpb-w-quote-cite fpb-widget-editable" contenteditable="true" data-placeholder="Quelle (optional)"></figcaption></figure>');
    } else if (type === "code") {
      content.innerHTML = RIICT_FPB_t('<pre class="fpb-w-code fpb-widget-editable" contenteditable="true" spellcheck="false" data-placeholder="Code eingeben…"></pre>');
    } else if (type === "table") {
      content.innerHTML = tableHtml([["","",""],["","",""],["","",""]], true);
    } else if (type === "pagebreak") {
      content.innerHTML = '<div class="fpb-w-pagebreak"></div>';
    } else if (TYPES[type] && TYPES[type].html) {
      content.innerHTML = TYPES[type].html();
    }

    wrap.appendChild(content);
    bindWidget(wrap);
    return wrap;
  }

  /* ------------------------------------------------------------------
   *  Drag and drop, built on pointer events.
   *
   *  The previous implementation used the HTML5 drag API, which browsers
   *  do not fire on touch screens at all. Pointer events cover mouse, pen
   *  and touch with a single code path, so the editor now works on a
   *  phone. Tapping an element in the library adds it without any drag,
   *  which is the faster route on a small screen anyway.
   * ------------------------------------------------------------------ */
  var indicator = document.createElement("div");
  indicator.className = "fpb-insert-indicator";

  var canvasWrap = root.querySelector(".fpb-canvas-wrap");
  var drag = null;
  var suppressClick = false;
  var autoScrollTimer = null;

  function checkEmpty(){
    if (!emptyHint) return;
    var has = page.querySelectorAll(".fpb-widget").length > 0;
    emptyHint.style.display = has ? "none" : "block";
  }

  function isSheetLayout(){
    return window.matchMedia("(max-width: 782px)").matches;
  }

  /* ---------- insertion indicator ---------- */
  function topLevelWidgets(){
    return Array.prototype.slice.call(page.children).filter(function(el){
      return el.classList && el.classList.contains("fpb-widget");
    });
  }

  function placeIndicator(clientY){
    var widgets = topLevelWidgets().filter(function(w){
      return !drag || drag.mode !== "move" || w !== drag.el;
    });
    var after = null;
    for (var i = 0; i < widgets.length; i++){
      var box = widgets[i].getBoundingClientRect();
      if (clientY < box.top + box.height / 2) { after = widgets[i]; break; }
    }
    if (indicator.parentNode) indicator.remove();
    if (after) page.insertBefore(indicator, after); else page.appendChild(indicator);
  }

  /* ---------- edge auto-scroll while dragging ---------- */
  function updateAutoScroll(clientY){
    var box = canvasWrap.getBoundingClientRect();
    var edge = 56;
    var speed = 0;

    if (clientY < box.top + edge) speed = -Math.ceil((box.top + edge - clientY) / 4);
    else if (clientY > box.bottom - edge) speed = Math.ceil((clientY - (box.bottom - edge)) / 4);

    stopAutoScroll();

    if (speed !== 0) {
      autoScrollTimer = setInterval(function(){
        canvasWrap.scrollTop += speed;
      }, 16);
    }
  }

  function stopAutoScroll(){
    if (autoScrollTimer) { clearInterval(autoScrollTimer); autoScrollTimer = null; }
  }

  /* ---------- drag lifecycle ---------- */
  function beginDrag(e, handle, payload){
    if (e.button !== undefined && e.button !== 0) return;

    /*
     * Dragging a library card with a finger would fight the sheet's own
     * scrolling: whichever of the two wins, the other breaks. Touch users
     * tap instead, which inserts after the current selection and is the
     * quicker gesture on a phone anyway. Reordering existing widgets is
     * unaffected, because its handle is a small dedicated button.
     */
    if (payload.mode === "new" && e.pointerType === "touch") return;

    drag = {
      mode: payload.mode,
      type: payload.type || null,
      el: payload.el || null,
      label: payload.label || RIICT_FPB_t("Element"),
      handle: handle,
      pointerId: e.pointerId,
      startX: e.clientX,
      startY: e.clientY,
      active: false
    };

    try { handle.setPointerCapture(e.pointerId); } catch (err) {}
  }

  function activateDrag(){
    drag.active = true;
    root.classList.add("fpb-dragging");

    drag.ghost = document.createElement("div");
    drag.ghost.className = "fpb-drag-ghost";
    drag.ghost.textContent = drag.label;
    document.body.appendChild(drag.ghost);

    if (drag.mode === "move" && drag.el) drag.el.classList.add("fpb-drag-source");

    // On a phone the sheet covers the canvas; get it out of the way.
    if (isSheetLayout()) setPanel(false);
  }

  function onPointerMove(e){
    if (!drag || e.pointerId !== drag.pointerId) return;

    if (!drag.active) {
      if (Math.abs(e.clientX - drag.startX) + Math.abs(e.clientY - drag.startY) < 8) return;
      activateDrag();
    }

    // Stops the page itself from scrolling under the finger.
    if (e.cancelable) e.preventDefault();

    drag.ghost.style.left = e.clientX + "px";
    drag.ghost.style.top  = e.clientY + "px";

    var box = canvasWrap.getBoundingClientRect();
    var overCanvas = e.clientX >= box.left && e.clientX <= box.right &&
                     e.clientY >= box.top  && e.clientY <= box.bottom;

    if (overCanvas) {
      placeIndicator(e.clientY);
      updateAutoScroll(e.clientY);
    } else {
      if (indicator.parentNode) indicator.remove();
      stopAutoScroll();
    }
  }

  function onPointerUp(e){
    if (!drag || e.pointerId !== drag.pointerId) return;

    var finished = drag;
    drag = null;

    stopAutoScroll();
    root.classList.remove("fpb-dragging");

    try { finished.handle.releasePointerCapture(finished.pointerId); } catch (err) {}
    if (finished.ghost) finished.ghost.remove();
    if (finished.el) finished.el.classList.remove("fpb-drag-source");

    if (finished.active && indicator.parentNode) {
      checkpoint(); // serializePage() ignoriert den Einfüge-Platzhalter
      if (finished.mode === "new") {
        var created = createWidget(finished.type);
        page.insertBefore(created, indicator);
        selectWidget(created);
        focusFirstEditable(created);
      } else if (finished.el) {
        page.insertBefore(finished.el, indicator);
      }
    }

    if (indicator.parentNode) indicator.remove();
    checkEmpty();

    // A finished drag must not also fire the card's click handler.
    if (finished.active) {
      suppressClick = true;
      setTimeout(function(){ suppressClick = false; }, 80);
    }
  }

  function cancelDrag(){
    if (!drag) return;

    var aborted = drag;
    drag = null;

    stopAutoScroll();
    root.classList.remove("fpb-dragging");

    if (aborted.ghost) aborted.ghost.remove();
    if (aborted.el) aborted.el.classList.remove("fpb-drag-source");
    if (indicator.parentNode) indicator.remove();
  }

  document.addEventListener("pointermove", onPointerMove, { passive: false });
  document.addEventListener("pointerup", onPointerUp);
  document.addEventListener("pointercancel", function(e){
    if (drag && e.pointerId === drag.pointerId) cancelDrag();
  });
  document.addEventListener("keydown", function(e){
    if (e.key === "Escape" && drag) cancelDrag();
  });

  /* ---------- adding without dragging ---------- */
  function appendWidget(type){
    checkpoint();
    var widget = createWidget(type);

    // Insert after whatever is selected, so building top to bottom works.
    if (selectedEl && selectedEl.parentNode === page) selectedEl.after(widget);
    else page.appendChild(widget);

    checkEmpty();
    selectWidget(widget);

    if (isSheetLayout()) setPanel(false);
    focusFirstEditable(widget);

    if (widget.scrollIntoView) {
      widget.scrollIntoView({ block: "nearest", behavior: "smooth" });
    }
  }

  canvasWrap.addEventListener("click", function(){
    deselect();
    if (isSheetLayout()) setPanel(false);
  });


  /* ==================================================================
   *  Bilder: vom Computer einfügen, Grösse ändern (RIICT Intranet)
   *  Bilder werden verkleinert und direkt im Inhalt gespeichert (data-URL).
   * ================================================================== */
  var IMG_MAX_SIDE = 2000;
  var IMG_TYPES = /^image\/(png|jpeg|gif|webp)$/;

  function fpbReadImage(file){
    return new Promise(function(resolve, reject){
      if (!file || !IMG_TYPES.test(file.type)) { reject(new Error(RIICT_FPB_t("Bitte ein Bild im Format JPG, PNG, GIF oder WebP wählen."))); return; }
      var reader = new FileReader();
      reader.onerror = function(){ reject(new Error(RIICT_FPB_t("Das Bild konnte nicht gelesen werden."))); };
      reader.onload = function(){
        var original = reader.result;
        var img = new Image();
        img.onerror = function(){ reject(new Error(RIICT_FPB_t("Das Bild konnte nicht gelesen werden."))); };
        img.onload = function(){
          var w = img.naturalWidth, h = img.naturalHeight;
          var scale = Math.min(1, IMG_MAX_SIDE / Math.max(w, h));
          // Kleine Bilder (und animierte GIFs) unverändert übernehmen.
          if (scale === 1 && (file.size <= 400 * 1024 || file.type === "image/gif")) { resolve(original); return; }
          var c = document.createElement("canvas");
          c.width = Math.max(1, Math.round(w * scale)); c.height = Math.max(1, Math.round(h * scale));
          var ctx = c.getContext("2d");
          var keepPng = file.type === "image/png" && file.size <= 1.5 * 1024 * 1024;
          if (!keepPng) { ctx.fillStyle = "#ffffff"; ctx.fillRect(0, 0, c.width, c.height); }
          ctx.drawImage(img, 0, 0, c.width, c.height);
          resolve(c.toDataURL(keepPng ? "image/png" : "image/jpeg", 0.85));
        };
        img.src = original;
      };
      reader.readAsDataURL(file);
    });
  }

  function fpbImageFrame(wrap){
    var content = wrap.querySelector(".fpb-widget-content");
    if (!content) return null;
    var img = content.querySelector("img.fpb-w-image");
    if (!img) return null;
    var frame = img.closest(".fpb-w-image-frame");
    if (!frame) {
      frame = document.createElement("span");
      frame.className = "fpb-w-image-frame";
      frame.style.width = img.style.width || "100%";
      img.style.width = "";
      img.parentNode.insertBefore(frame, img);
      frame.appendChild(img);
    }
    if (!frame.querySelector(".fpb-img-handle")) {
      var h = document.createElement("span");
      h.className = "fpb-img-handle";
      h.setAttribute("contenteditable", "false");
      h.title = RIICT_FPB_t("Ziehen, um die Grösse zu ändern");
      frame.appendChild(h);
      h.addEventListener("pointerdown", function(e){
        e.preventDefault(); e.stopPropagation();
        checkpoint();
        var startX = e.clientX;
        var startW = frame.getBoundingClientRect().width;
        var full = content.clientWidth || startW;
        var centered = (content.style.textAlign === "center");
        try { h.setPointerCapture(e.pointerId); } catch (err) {}
        function move(ev){
          var dx = (ev.clientX - startX) * (centered ? 2 : 1);
          var pct = Math.max(5, Math.min(100, Math.round((startW + dx) / full * 100)));
          frame.style.width = pct + "%";
        }
        function up(){
          h.removeEventListener("pointermove", move);
          h.removeEventListener("pointerup", up);
          h.removeEventListener("pointercancel", up);
          if (selectedEl === wrap) setActiveSettingsTab(currentSettingsTab());
        }
        h.addEventListener("pointermove", move);
        h.addEventListener("pointerup", up);
        h.addEventListener("pointercancel", up);
      });
    }
    return frame;
  }

  function fpbSetImage(wrap, src){
    var content = wrap.querySelector(".fpb-widget-content");
    var old = content.querySelector(".fpb-w-image-frame");
    var width = old ? old.style.width : "100%";
    var alt = content.querySelector("img.fpb-w-image") ? content.querySelector("img.fpb-w-image").getAttribute("alt") : "";
    content.innerHTML = "";
    var frame = document.createElement("span");
    frame.className = "fpb-w-image-frame";
    frame.style.width = width || "100%";
    var img = document.createElement("img");
    img.className = "fpb-w-image";
    img.alt = alt || "";
    img.src = src;
    frame.appendChild(img);
    content.appendChild(frame);
    fpbImageFrame(wrap);
    if (selectedEl === wrap) setActiveSettingsTab(currentSettingsTab());
  }

  function fpbPickImageFile(wrap){
    var input = document.createElement("input");
    input.type = "file";
    input.accept = "image/png,image/jpeg,image/gif,image/webp";
    input.addEventListener("change", function(){
      if (!input.files || !input.files[0]) return;
      fpbReadImage(input.files[0]).then(function(src){ checkpoint(); fpbSetImage(wrap, src); }, function(err){ window.alert(err.message); });
    });
    input.click();
  }

  function fpbAskImageUrl(wrap){
    var url = window.prompt(RIICT_FPB_t("Bild-URL einfügen:"));
    if (!url) return;
    if (!/^https?:\/\//i.test(url)) { window.alert(RIICT_FPB_t("Bitte eine Adresse mit http:// oder https:// angeben.")); return; }
    checkpoint(); fpbSetImage(wrap, url);
  }

  // Bilddatei auf die Seite ziehen: auf ein Bild-Element → ersetzen, sonst neues Bild-Element.
  page.addEventListener("dragover", function(e){
    if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], "Files") > -1) e.preventDefault();
  });
  page.addEventListener("drop", function(e){
    var files = e.dataTransfer && e.dataTransfer.files;
    if (!files || !files.length) return;
    e.preventDefault();
    var target = e.target.closest ? e.target.closest('.fpb-widget[data-type="image"]') : null;
    fpbReadImage(files[0]).then(function(src){
      if (!target) { appendWidget("image"); target = selectedEl; }
      checkpoint(); fpbSetImage(target, src);
    }, function(err){ window.alert(err.message); });
  });

  /* ---------- selection & settings ---------- */
  var elementsview = root.querySelector(".fpb-elementsview");
  var settingsview = root.querySelector(".fpb-settingsview");
  var settingsBody = root.querySelector(".fpb-settings-body");
  var settingsTitle = root.querySelector(".fpb-settings-title");

  // The settings of the selected element are shown in a bar above the
  // page (below the formatting bar); the left panel only lists elements.
  var ctxbar = document.createElement("div");
  ctxbar.className = "fpb-ctxbar";
  if (settingsview) {
    var ctxTop = root.querySelector(".fpb-topbar");
    if (ctxTop) ctxTop.after(ctxbar); else root.insertBefore(ctxbar, root.firstChild);
    ctxbar.appendChild(settingsview);
    root.classList.add("fpb-has-ctxbar");
  }

  function deselect(){
    if (selectedEl) selectedEl.classList.remove("fpb-selected");
    selectedEl = null;
    if (settingsview) settingsview.classList.remove("fpb-show");
    root.classList.remove("fpb-ctx-open");
  }

  function selectWidget(wrap, opts){
    opts = opts || {};
    var already = (selectedEl === wrap);
    if (already && !opts.force) {
      if (opts.openSheet && isSheetLayout() && !drag) setPanel(true);
      return;
    }
    if (selectedEl) selectedEl.classList.remove("fpb-selected");
    selectedEl = wrap;
    wrap.classList.add("fpb-selected");
    if (settingsview) settingsview.classList.add("fpb-show");
    root.classList.add("fpb-ctx-open");
    if (settingsTitle) settingsTitle.textContent = (LIBRARY.filter(function(l){return l.type===wrap.dataset.type;})[0]||{}).label || wrap.dataset.type;
    setActiveSettingsTab("content");

    // On desktop the panel is always docked. On a phone it is a sheet, so
    // only raise it once the user actually taps the widget, never while a
    // drag is still running.
  }

  var backBtn = root.querySelector(".fpb-back");
  if (backBtn) backBtn.addEventListener("click", deselect);

  root.querySelectorAll(".fpb-settings-tab").forEach(function(tab){
    tab.addEventListener("click", function(){ setActiveSettingsTab(tab.dataset.tab); });
  });

  function setActiveSettingsTab(tabName){
    root.querySelectorAll(".fpb-settings-tab").forEach(function(t){ t.classList.toggle("fpb-active", t.dataset.tab === tabName); });
    if (!selectedEl) return;
    settingsBody.innerHTML = "";
    var ext = TYPES[selectedEl.dataset.type];
    if (ext && ext[tabName === "content" ? "content" : "style"]) ext[tabName === "content" ? "content" : "style"](selectedEl, settingsBody, ui);
    else if (tabName === "content") renderContentTab(selectedEl); else renderStyleTab(selectedEl);
    var wrapNow = selectedEl;
    (window.RIICT_FPB_settings || []).forEach(function(fn){
      try { fn(wrapNow, tabName, settingsBody, ui, root); } catch (err) { if (window.console) console.error(err); }
    });
  }
  /** Re-renders the settings of the selected element (e.g. after the caret moved to another table cell). */
  function refreshSettings(){
    if (!selectedEl) return;
    var active = root.querySelector(".fpb-settings-tab.fpb-active");
    setActiveSettingsTab(active ? active.dataset.tab : "content");
  }

  function fieldGroup(label, innerNode){
    var g = document.createElement("div"); g.className = "fpb-field-group";
    var l = document.createElement("div"); l.className = "fpb-field-label"; l.textContent = label;
    g.appendChild(l); g.appendChild(innerNode); return g;
  }

  function colorPicker(label, getVal, setVal){
    var container = document.createElement("div");
    var row = document.createElement("div"); row.className = "fpb-color-field";
    var currentSwatch = document.createElement("div"); currentSwatch.className = "fpb-color-swatch-current";
    var cur = getVal() || "none";
    currentSwatch.style.background = (cur === "none" || cur === "transparent") ? "#2a2e35" : cur;
    var colorInput = document.createElement("input"); colorInput.type = "color";
    colorInput.value = (cur && cur.charAt(0) === "#") ? cur : "#000000";
    currentSwatch.appendChild(colorInput);
    var hex = document.createElement("span"); hex.className = "fpb-color-hex"; hex.textContent = cur;

    colorInput.addEventListener("input", function(e){
      setVal(e.target.value); currentSwatch.style.background = e.target.value; hex.textContent = e.target.value; renderSel();
    });

    row.appendChild(currentSwatch); row.appendChild(hex); container.appendChild(row);

    var grid = document.createElement("div"); grid.className = "fpb-swatch-grid";
    function renderSel(){
      grid.querySelectorAll(".fpb-swatch").forEach(function(s){ s.classList.toggle("fpb-selected", s.dataset.color === (getVal() || "none")); });
    }
    SWATCHES.forEach(function(c){
      var sw = document.createElement("div");
      sw.className = "fpb-swatch" + (c === "none" ? " fpb-swatch-none" : "");
      sw.dataset.color = c;
      if (c !== "none") sw.style.background = c;
      sw.title = c === "none" ? RIICT_FPB_t("Keine Farbe") : c;
      sw.addEventListener("click", function(){
        var v = c === "none" ? "" : c;
        setVal(v); currentSwatch.style.background = c === "none" ? "#2a2e35" : c; hex.textContent = c;
        colorInput.value = c === "none" ? "#000000" : c; renderSel();
      });
      grid.appendChild(sw);
    });
    container.appendChild(grid); renderSel();
    return fieldGroup(label, container);
  }

  function alignField(label, getVal, setVal){
    var row = document.createElement("div"); row.className = "fpb-btn-row";
    [["left","alignLeft"],["center","alignCenter"],["right","alignRight"]].forEach(function(pair){
      var val = pair[0], icon = pair[1];
      var b = document.createElement("button"); b.type = "button";
      b.className = "fpb-icon-toggle" + (getVal() === val ? " fpb-active" : "");
      b.innerHTML = svg(icon, 15);
      b.addEventListener("click", function(){
        setVal(val);
        row.querySelectorAll(".fpb-icon-toggle").forEach(function(x){ x.classList.remove("fpb-active"); });
        b.classList.add("fpb-active");
      });
      row.appendChild(b);
    });
    return fieldGroup(label, row);
  }

  function rangeField(label, min, max, getVal, setVal, unit){
    unit = unit || "";
    var row = document.createElement("div"); row.className = "fpb-range-row";
    var input = document.createElement("input"); input.type = "range"; input.min = min; input.max = max; input.value = getVal();
    var val = document.createElement("span"); val.className = "fpb-range-val"; val.textContent = getVal() + unit;
    input.addEventListener("input", function(){ setVal(input.value); val.textContent = input.value + unit; });
    row.appendChild(input); row.appendChild(val);
    return fieldGroup(label, row);
  }

  function textField(label, getVal, setVal, multiline){
    var input = document.createElement(multiline ? "textarea" : "input");
    input.className = multiline ? "fpb-field-textarea" : "fpb-field-input";
    if (!multiline) input.type = "text";
    input.value = getVal();
    input.addEventListener("input", function(){ setVal(input.value); });
    return fieldGroup(label, input);
  }

  function formatToolbarField(targetEl, noLists){
    if (root.classList.contains("fpb-has-ribbon")) return document.createDocumentFragment();
    var row = document.createElement("div"); row.className = "fpb-format-row";
    var cmds = [
      ["bold","<b>F</b>","Fett"],
      ["italic","<i>K</i>","Kursiv"],
      ["underline","<u>U</u>","Unterstrichen"],
      ["strikeThrough","S",RIICT_FPB_t("Durchgestrichen")],
      ["insertUnorderedList","•",RIICT_FPB_t("Aufzählungsliste")],
      ["insertOrderedList","1.",RIICT_FPB_t("Nummerierte Liste")],
      ["removeFormat","✕",RIICT_FPB_t("Formatierung entfernen")]
    ];
    cmds.forEach(function(c){
      if (noLists && /List$/.test(c[0])) return;
      var b = document.createElement("button"); b.type = "button";
      b.className = "fpb-icon-toggle"; b.title = c[2]; b.innerHTML = c[1];
      b.addEventListener("mousedown", function(e){ e.preventDefault(); });
      b.addEventListener("click", function(){ targetEl.focus(); document.execCommand(c[0], false, null); });
      row.appendChild(b);
    });
    var linkBtn = document.createElement("button"); linkBtn.type = "button";
    linkBtn.className = "fpb-icon-toggle"; linkBtn.title = RIICT_FPB_t("Link einfügen"); linkBtn.textContent = "🔗";
    linkBtn.addEventListener("mousedown", function(e){ e.preventDefault(); });
    linkBtn.addEventListener("click", function(){
      var url = window.prompt("Link-URL:");
      if (url) { targetEl.focus(); document.execCommand("createLink", false, url); }
    });
    row.appendChild(linkBtn);
    return fieldGroup("Formatierung", row);
  }

  function cleanField(ed){
    var b = document.createElement("button"); b.type = "button"; b.className = "fpb-clean-btn";
    b.textContent = RIICT_FPB_t("Eingefügte Formatierung bereinigen");
    b.title = RIICT_FPB_t("Entfernt fremde Schriftarten, Größen, Farben und verschachteltes Markup — Absätze, Listen, fett/kursiv und Links bleiben erhalten.");
    b.addEventListener("click", function(){ cleanEditable(ed); });
    return fieldGroup(RIICT_FPB_t("Aufräumen"), b);
  }

  function iconPickerField(wrap){
    var box = wrap.querySelector(".fpb-w-icon-box");
    var circle = wrap.querySelector(".fpb-w-icon-circle");
    var grid = document.createElement("div"); grid.className = "fpb-icon-picker-grid";
    function render(){
      grid.innerHTML = "";
      ICON_CHOICES.forEach(function(name){
        var b = document.createElement("div");
        b.className = "fpb-icon-pick" + ((box.dataset.icon || "check") === name ? " fpb-active" : "");
        b.innerHTML = svg(name, 15);
        b.title = name;
        b.addEventListener("click", function(){
          box.dataset.icon = name;
          circle.innerHTML = svg(name, 24);
          render();
        });
        grid.appendChild(b);
      });
    }
    render();
    return fieldGroup(RIICT_FPB_t("Icon wählen"), grid);
  }

  function yesNoField(wrap){
    var badge = wrap.querySelector(".fpb-w-yesno");
    var row = document.createElement("div"); row.className = "fpb-btn-row";
    [["ja",RIICT_FPB_t("Ja")],["nein",RIICT_FPB_t("Nein")]].forEach(function(pair){
      var val = pair[0], label = pair[1];
      var b = document.createElement("button"); b.type = "button";
      b.className = "fpb-icon-toggle" + (badge.dataset.value === val ? " fpb-active" : "");
      b.textContent = label;
      b.addEventListener("click", function(){
        badge.dataset.value = val;
        badge.innerHTML = svg(val === "ja" ? "check" : "x", 14) + "<span>" + label + "</span>";
        row.querySelectorAll(".fpb-icon-toggle").forEach(function(x){ x.classList.remove("fpb-active"); });
        b.classList.add("fpb-active");
      });
      row.appendChild(b);
    });
    return fieldGroup("Wert", row);
  }

  var ui = {
    fieldGroup: fieldGroup, colorPicker: colorPicker, alignField: alignField,
    rangeField: rangeField, textField: textField, svg: svg,
    checkpoint: function(){ checkpoint(); }
  };

  function renderContentTab(wrap){
    var type = wrap.dataset.type;
    var editable = wrap.querySelector(".fpb-widget-editable");
    if (/^(quote|code|table)$/.test(type)) { renderExtraContentTab(wrap); return; }
    if (type === "heading" || type === "list") setTimeout(function(){ if (selectedEl === wrap) renderExtraContentTab(wrap); }, 0);
    if (type === "heading") {
      settingsBody.appendChild(textField(RIICT_FPB_t("Text"), function(){ return editable.textContent; }, function(v){ editable.textContent = v; }));
      settingsBody.appendChild(formatToolbarField(editable, true));
    } else if (type === "text") {
      // Kein Textfeld mehr im Panel: das hat beim Tippen per textContent alle
      // Absätze und Formatierungen zerstört. Geschrieben wird direkt im Text.
      settingsBody.appendChild(formatToolbarField(editable));
      settingsBody.appendChild(cleanField(editable));
      var tNote = document.createElement("div"); tNote.className = "fpb-panel-note fpb-ctx-hidden";
      tNote.textContent = RIICT_FPB_t("Schreibe direkt im Textblock. Eingefügter Text aus Word, E-Mails oder Webseiten wird automatisch vereinfacht: Absätze, Listen, fett, kursiv und Links bleiben, fremde Schriften, Größen und Farben fallen weg.");
      settingsBody.appendChild(tNote);
    } else if (type === "icon") {
      settingsBody.appendChild(iconPickerField(wrap));
      settingsBody.appendChild(textField("Beschriftung", function(){ return editable.textContent; }, function(v){ editable.textContent = v; }));
    } else if (type === "list") {
      settingsBody.appendChild(formatToolbarField(wrap.querySelector(".fpb-w-list"), true));
      settingsBody.appendChild(cleanField(wrap.querySelector(".fpb-w-list")));
      var listNote = document.createElement("div"); listNote.className = "fpb-ctx-hidden"; listNote.style.cssText = "font-size:12px;color:var(--fpb-panel-text-dim);margin-top:2px;";
      listNote.textContent = RIICT_FPB_t("Klicke in die Liste und drücke Enter, um weitere Punkte hinzuzufügen.");
      settingsBody.appendChild(listNote);
    } else if (type === "grouplist") {
      var glNote = document.createElement("div"); glNote.className = "fpb-ctx-hidden"; glNote.style.cssText = "font-size:12.5px;color:var(--fpb-panel-text-dim);line-height:1.6;";
      glNote.textContent = RIICT_FPB_t("Klicke auf einen Kreis, um dessen Icon zu wechseln. Über „+ Punkt hinzufügen“ bzw. das ✕ am jeweiligen Punkt lässt sich die Liste erweitern oder kürzen.");
      settingsBody.appendChild(glNote);
    } else if (type === "yesno") {
      settingsBody.appendChild(yesNoField(wrap));
    } else if (type === "button") {
      settingsBody.appendChild(textField(RIICT_FPB_t("Button-Text"), function(){ return editable.textContent; }, function(v){ editable.textContent = v; }));
      var linkInput = document.createElement("input"); linkInput.className = "fpb-field-input"; linkInput.placeholder = "https://";
      linkInput.value = wrap.dataset.href || "";
      linkInput.addEventListener("input", function(){ wrap.dataset.href = linkInput.value; });
      settingsBody.appendChild(fieldGroup("Link", linkInput));
    } else if (type === "image") {
      var srcBox = document.createElement("div"); srcBox.style.cssText = "display:flex;flex-direction:column;gap:6px;";
      var btn = document.createElement("button"); btn.type = "button"; btn.className = "fpb-tb-primary"; btn.style.cssText="width:100%;height:34px;border:none;border-radius:4px;background:var(--fpb-accent);color:#fff;font-size:13px;cursor:pointer;";
      btn.textContent = RIICT_FPB_t("Bild vom Computer wählen…");
      btn.addEventListener("click", function(){ fpbPickImageFile(wrap); });
      var urlBtn = document.createElement("button"); urlBtn.type = "button"; urlBtn.style.cssText="width:100%;height:30px;border:1px solid var(--fpb-panel-border, #3a3f47);border-radius:4px;background:transparent;color:inherit;font-size:12.5px;cursor:pointer;";
      urlBtn.textContent = RIICT_FPB_t("Bild per URL einfügen…");
      urlBtn.addEventListener("click", function(){ fpbAskImageUrl(wrap); });
      srcBox.appendChild(btn); srcBox.appendChild(urlBtn);
      settingsBody.appendChild(fieldGroup("Bildquelle", srcBox));
      var imgEl = wrap.querySelector("img.fpb-w-image");
      if (imgEl) {
        settingsBody.appendChild(textField("Alternativtext", function(){ return imgEl.getAttribute("alt") || ""; }, function(v){ imgEl.setAttribute("alt", v); }));
      }
      var imgNote = document.createElement("div"); imgNote.className = "fpb-panel-note fpb-ctx-hidden";
      imgNote.textContent = RIICT_FPB_t("Tipp: Bilddatei auch direkt auf die Seite ziehen. Die Grösse änderst du im Tab „Stil“ oder am Anfasser unten rechts am Bild.");
      settingsBody.appendChild(imgNote);
    } else if (type === "spacer") {
      var spacerEl = wrap.querySelector(".fpb-w-spacer");
      settingsBody.appendChild(rangeField(RIICT_FPB_t("Höhe"), 0, 200, function(){ return parseInt(spacerEl.style.height)||40; }, function(v){ spacerEl.style.height = v+"px"; }, "px"));
    } else {
      var note = document.createElement("div"); note.style.cssText = "font-size:12.5px;color:var(--fpb-panel-text-dim);";
      note.textContent = RIICT_FPB_t("Für dieses Element sind keine Inhaltsfelder verfügbar.");
      settingsBody.appendChild(note);
    }
  }

  function rgbToHex(rgb){
    if (!rgb) return "";
    if (rgb.charAt(0) === "#") return rgb;
    var m = rgb.match(/\d+/g);
    if (!m) return "";
    return "#" + m.slice(0,3).map(function(x){ return (+x).toString(16).padStart(2,"0"); }).join("");
  }

  function renderStyleTab(wrap){
    var type = wrap.dataset.type;
    var editable = wrap.querySelector(".fpb-widget-editable");
    if (type === "heading" || type === "text") {
      settingsBody.appendChild(alignField("Ausrichtung", function(){ return editable.style.textAlign || "left"; }, function(v){ editable.style.textAlign = v; }));
      settingsBody.appendChild(colorPicker("Textfarbe", function(){ return rgbToHex(editable.style.color); }, function(v){ editable.style.color = v; }));
      settingsBody.appendChild(rangeField(RIICT_FPB_t("Schriftgröße"), type==="heading"?16:12, type==="heading"?64:28, function(){ return parseInt(getComputedStyle(editable).fontSize); }, function(v){ editable.style.fontSize = v+"px"; }, "px"));
      settingsBody.appendChild(colorPicker("Hintergrundfarbe", function(){ return rgbToHex(wrap.style.backgroundColor); }, function(v){ wrap.style.backgroundColor = v; }));
    } else if (type === "button") {
      var btnWrap = wrap.querySelector(".fpb-widget-content > div");
      settingsBody.appendChild(alignField("Ausrichtung", function(){ return btnWrap.style.textAlign || "left"; }, function(v){ btnWrap.style.textAlign = v; }));
      settingsBody.appendChild(colorPicker("Textfarbe", function(){ return rgbToHex(editable.style.color); }, function(v){ editable.style.color = v; }));
      settingsBody.appendChild(colorPicker("Hintergrundfarbe", function(){ return rgbToHex(editable.style.backgroundColor); }, function(v){ editable.style.backgroundColor = v; }));
      settingsBody.appendChild(rangeField("Eckenradius", 0, 30, function(){ return parseInt(editable.style.borderRadius)||4; }, function(v){ editable.style.borderRadius = v+"px"; }, "px"));
    } else if (type === "icon") {
      var circle = wrap.querySelector(".fpb-w-icon-circle");
      settingsBody.appendChild(colorPicker(RIICT_FPB_t("Icon-Farbe"), function(){ return rgbToHex(circle.style.color) || "#ee3b6c"; }, function(v){ circle.style.color = v; }));
      settingsBody.appendChild(colorPicker("Kreisfarbe", function(){ return rgbToHex(circle.style.backgroundColor); }, function(v){ circle.style.backgroundColor = v; }));
    } else if (renderExtraStyleTab(wrap)) {
      // Zitat, Code, Tabelle
    } else if (type === "image" && fpbImageFrame(wrap)) {
      var frameEl = fpbImageFrame(wrap);
      var imgContent = wrap.querySelector(".fpb-widget-content");
      settingsBody.appendChild(rangeField(RIICT_FPB_t("Breite"), 5, 100, function(){ return parseInt(frameEl.style.width) || 100; }, function(v){ frameEl.style.width = v + "%"; }, "%"));
      settingsBody.appendChild(alignField("Ausrichtung", function(){ return imgContent.style.textAlign || "left"; }, function(v){ imgContent.style.textAlign = v; }));
    } else if (type === "divider") {
      var hr = wrap.querySelector(".fpb-w-divider");
      settingsBody.appendChild(colorPicker(RIICT_FPB_t("Farbe"), function(){ return rgbToHex(hr.style.borderTopColor) || "#dfe2e6"; }, function(v){ hr.style.borderTopColor = v; }));
    } else {
      settingsBody.appendChild(colorPicker("Hintergrundfarbe", function(){ return rgbToHex(wrap.style.backgroundColor); }, function(v){ wrap.style.backgroundColor = v; }));
    }
    settingsBody.appendChild(rangeField("Innenabstand", 0, 60, function(){ return parseInt(wrap.style.padding)||12; }, function(v){ wrap.style.padding = v+"px"; }, "px"));
  }

  /* ---------- panel toggle ---------- */
  if (toggleBtn) {
    toggleBtn.addEventListener("click", function(){
      var opening = !panelIsOpen();
      // "Elemente" zeigt immer die Elementliste, auch wenn gerade ein Element
      // ausgewählt ist. Die Auswahl bleibt bestehen, damit Neues darunter landet.
      if (opening) {
        if (elementsview) elementsview.classList.remove("fpb-hide");
        if (settingsview) settingsview.classList.remove("fpb-show");
      }
      setPanel(opening);
    });
  }

  root.querySelectorAll(".fpb-panel-close").forEach(function(btn){
    btn.addEventListener("click", function(){ setPanel(false); });
  });

  if (backdrop) {
    backdrop.removeAttribute("hidden");
    backdrop.addEventListener("click", function(){ setPanel(false); });
  }

  // Swiping the sheet downwards closes it, the way a native sheet behaves.
  if (grip) {
    var swipeStart = null;

    grip.addEventListener("pointerdown", function(e){
      swipeStart = e.clientY;
      try { grip.setPointerCapture(e.pointerId); } catch (err) {}
    });

    grip.addEventListener("pointerup", function(e){
      if (swipeStart !== null && (e.clientY - swipeStart) > 40) setPanel(false);
      swipeStart = null;
    });
  }

  // Coming back from a sheet layout to a wide one must not leave the panel
  // stuck off-screen.
  window.addEventListener("resize", function(){
    if (!isSheetLayout()) root.classList.remove("fpb-panel-open");
  });


  /* ==================================================================
   *  2.5 / 2.6 – Rückgängig, schwebende Formatleiste, Markdown,
   *  Slash-Befehle, Zitat, Code, Tabellen, Vorschau
   * ================================================================== */

  function selRange(){
    var s = window.getSelection();
    return s && s.rangeCount ? s.getRangeAt(0) : null;
  }
  function setRange(r){
    var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
  }
  function isCoarse(){
    return !!(window.matchMedia && window.matchMedia("(pointer:coarse)").matches);
  }
  function norm(s){
    s = (s || "").toLowerCase();
    try { s = s.normalize("NFD").replace(/[̀-ͯ]/g, ""); } catch (err) {}
    return s;
  }
  function focusNoScroll(el){
    try { el.focus({ preventScroll: true }); } catch (err) { el.focus(); }
  }
  function placeCaretStart(ed){
    var r = document.createRange(); r.selectNodeContents(ed); r.collapse(true); setRange(r);
  }
  // Rechteck für eine (auch leere) Cursorposition.
  function caretRect(r){
    var rect = r.getBoundingClientRect();
    if (rect && (rect.width || rect.height)) return rect;
    var rs = r.getClientRects();
    if (rs.length) return rs[0];
    var el = r.startContainer;
    if (el.nodeType === 1 && el.childNodes[r.startOffset] && el.childNodes[r.startOffset].nodeType === 1) el = el.childNodes[r.startOffset];
    if (el.nodeType !== 1) el = el.parentNode;
    return el.getBoundingClientRect();
  }
  // Schwebendes Element relativ zu root an ein Rechteck hängen.
  function floatAt(el, rect, below){
    var rr = root.getBoundingClientRect();
    var top0 = (root.querySelector(".fpb-topbar") || root).getBoundingClientRect().bottom - rr.top;
    el.style.visibility = "hidden"; el.style.display = "flex"; el.style.left = "0px"; el.style.top = "0px";
    var w = el.offsetWidth, h = el.offsetHeight;
    var left = rect.left + rect.width / 2 - rr.left - w / 2;
    left = Math.max(6, Math.min(left, rr.width - w - 6));
    var above = rect.top - rr.top - h - 8;
    var under = rect.bottom - rr.top + 8;
    var top = below ? under : above;
    if (!below && top < top0 + 4) top = under;
    if (below && top + h > rr.height - 4) top = Math.max(top0 + 4, above);
    el.style.left = left + "px"; el.style.top = top + "px";
    el.style.visibility = "";
  }
  function visibleInCanvas(rect){
    var cb = canvasWrap.getBoundingClientRect();
    return rect.bottom > cb.top && rect.top < cb.bottom;
  }

  /* ------------------------------------------------------------------
   *  Rückgängig / Wiederholen
   *
   *  Der Browser kennt nur Änderungen innerhalb eines Textfeldes. Löschen,
   *  Verschieben oder Duplizieren eines Elements ließ sich bisher nicht
   *  rückgängig machen. Deshalb führt der Editor eine eigene Historie aus
   *  Schnappschüssen der ganzen Seite. Tippen wird zu einem Schritt
   *  zusammengefasst, sobald man kurz innehält.
   * ------------------------------------------------------------------ */
  var hist = { stack: [], index: -1, timer: null, restoring: false, max: 100 };

  function serializePage(){
    var clone = page.cloneNode(true);
    clone.querySelectorAll(".fpb-widget-toolbar, .fpb-table-bar, .fpb-empty-hint, .fpb-insert-indicator, .fpb-img-handle, .fpb-ed-only").forEach(function(t){ t.remove(); });
    clone.querySelectorAll(".fpb-widget").forEach(function(w){ w.classList.remove("fpb-selected", "fpb-editing", "fpb-drag-source"); });
    // contenteditable wird beim Laden wieder gesetzt. Gespeichert wird es
    // nicht mehr, damit ausgegebener Inhalt im Frontend nicht editierbar ist.
    clone.querySelectorAll("[contenteditable]").forEach(function(el){ el.removeAttribute("contenteditable"); });
    clone.querySelectorAll("[spellcheck]").forEach(function(el){ el.removeAttribute("spellcheck"); });
    clone.querySelectorAll(".fpb-w-text").forEach(function(el){ if (!el.textContent.replace(/[\u200b\u00a0]/g, "").trim() && !el.querySelector("img, li")) el.innerHTML = ""; });
    return clone.innerHTML;
  }

  function caretInfo(){
    var r = selRange(); if (!r) return null;
    var ed = editableFrom(r.startContainer); if (!ed) return null;
    var w = ed.closest(".fpb-widget"); if (!w) return null;
    var pre = document.createRange();
    pre.selectNodeContents(ed);
    try { pre.setEnd(r.startContainer, r.startOffset); } catch (err) { return null; }
    return { id: w.dataset.id, ed: editablesOf(w).indexOf(ed), off: pre.toString().length };
  }

  function restoreCaret(info){
    if (!info || !info.id) return;
    var w = null;
    page.querySelectorAll(".fpb-widget").forEach(function(x){ if (x.dataset.id === info.id) w = x; });
    if (!w) return;
    var eds = editablesOf(w);
    var ed = eds[info.ed] || eds[0];
    if (!ed) { selectWidget(w); return; }
    focusNoScroll(ed);
    var left = info.off, walker = document.createTreeWalker(ed, NodeFilter.SHOW_TEXT, null), n;
    while ((n = walker.nextNode())) {
      if (left <= n.nodeValue.length) {
        var r = document.createRange(); r.setStart(n, left); r.collapse(true); setRange(r);
        return;
      }
      left -= n.nodeValue.length;
    }
    placeCaretEnd(ed);
  }

  function histRecord(){
    if (hist.restoring) return;
    clearTimeout(hist.timer);
    var html = serializePage();
    var cur = hist.stack[hist.index];
    if (cur && cur.html === html) { cur.caret = caretInfo() || cur.caret; return; }
    hist.stack = hist.stack.slice(0, hist.index + 1);
    hist.stack.push({ html: html, caret: caretInfo() });
    if (hist.stack.length > hist.max) hist.stack.shift();
    hist.index = hist.stack.length - 1;
    updateHistButtons();
  }
  // Vor jeder strukturellen Änderung aufrufen: hält getippten Text als
  // eigenen Schritt fest, damit Rückgängig nicht beides auf einmal entfernt.
  function checkpoint(){ histRecord(); }

  function histApply(entry, caret){
    hist.restoring = true;
    closeBubble(); closeSlash();
    deselect();
    page.innerHTML = entry.html;
    if (emptyHint) page.insertBefore(emptyHint, page.firstChild);
    upgradeTextElements(page);
    ensureEditable(page);
    page.querySelectorAll(".fpb-widget").forEach(function(w){ bindWidget(w); });
    checkEmpty();
    restoreCaret(caret);
    syncFieldDebounced();
    updateHistButtons();
    // Die Mutationen des Neuaufbaus (Microtasks) noch ignorieren.
    setTimeout(function(){ hist.restoring = false; }, 0);
  }

  function undo(){
    checkpoint();
    if (hist.index <= 0) return;
    var undone = hist.stack[hist.index];
    hist.index--;
    histApply(hist.stack[hist.index], undone.caret || hist.stack[hist.index].caret);
  }
  function redo(){
    if (hist.index >= hist.stack.length - 1) return;
    hist.index++;
    histApply(hist.stack[hist.index], hist.stack[hist.index].caret);
  }

  new MutationObserver(function(){
    if (hist.restoring) return;
    if (undoBtn && undoBtn.disabled) undoBtn.disabled = false;
    clearTimeout(hist.timer);
    hist.timer = setTimeout(histRecord, 450);
  }).observe(page, { childList: true, subtree: true, characterData: true, attributes: true });

  // Klicks außerhalb von Textfeldern (Punkt hinzufügen, Icon wechseln …) und
  // jede Einstellung im Panel sind eigene Schritte.
  page.addEventListener("click", function(e){ if (!editableFrom(e.target)) checkpoint(); }, true);
  if (settingsBody) settingsBody.addEventListener("pointerdown", function(){ checkpoint(); }, true);

  /* ---------- Topbar: Rückgängig, Wiederholen, Vorschau ---------- */
  var topbar = root.querySelector(".fpb-topbar");
  function tbButton(cls, icon, title, label){
    var b = document.createElement("button");
    b.type = "button"; b.className = "fpb-tb-btn " + cls; b.title = title;
    b.setAttribute("aria-label", title);
    b.innerHTML = svg(icon, 15) + (label ? '<span class="fpb-tb-label">' + label + "</span>" : "");
    if (topbar) topbar.appendChild(b);
    return b;
  }
  var undoBtn = tbButton("fpb-undo", "undo", RIICT_FPB_t("Rückgängig (Strg+Z)"));
  var redoBtn = tbButton("fpb-redo", "redo", RIICT_FPB_t("Wiederholen (Strg+Umschalt+Z)"));
  var previewBtn = tbButton("fpb-preview-btn", "eye", RIICT_FPB_t("Vorschau: so sieht der Inhalt später aus"), "Vorschau");
  [undoBtn, redoBtn].forEach(function(b){ b.addEventListener("mousedown", function(e){ e.preventDefault(); }); });
  undoBtn.addEventListener("click", undo);
  redoBtn.addEventListener("click", redo);
  function updateHistButtons(){
    undoBtn.disabled = hist.index <= 0 && !(hist.stack[hist.index] && hist.stack[hist.index].html !== serializePage());
    redoBtn.disabled = hist.index >= hist.stack.length - 1;
  }

  root.addEventListener("keydown", function(e){
    if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
    var t = e.target;
    if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.nodeName)) return; // Panel-Felder behalten ihr eigenes Rückgängig
    var k = (e.key || "").toLowerCase();
    if (k === "z" && !e.shiftKey) { e.preventDefault(); undo(); }
    else if ((k === "z" && e.shiftKey) || k === "y") { e.preventDefault(); redo(); }
  });
  // Rückgängig über das Bearbeiten-Menü oder Schütteln (iOS) ebenfalls abfangen.
  page.addEventListener("beforeinput", function(e){
    if (e.inputType === "historyUndo") { e.preventDefault(); undo(); }
    else if (e.inputType === "historyRedo") { e.preventDefault(); redo(); }
  });

  /* ---------- Vorschau ---------- */
  var previewPanelWasOpen = false;
  previewBtn.addEventListener("click", function(){
    var on = !root.classList.contains("fpb-preview");
    if (on) {
      previewPanelWasOpen = !isSheetLayout() && panelIsOpen();
      closeBubble(); closeSlash(); deselect();
      if (document.activeElement && root.contains(document.activeElement)) document.activeElement.blur();
      setPanel(false);
    } else if (previewPanelWasOpen) {
      setPanel(true);
    }
    root.classList.toggle("fpb-preview", on);
    previewBtn.classList.toggle("fpb-active", on);
    previewBtn.title = on ? RIICT_FPB_t("Zurück zum Bearbeiten") : RIICT_FPB_t("Vorschau: so sieht der Inhalt später aus");
    var lbl = previewBtn.querySelector(".fpb-tb-label"); if (lbl) lbl.textContent = on ? RIICT_FPB_t("Bearbeiten") : "Vorschau";
  });

  /* ------------------------------------------------------------------
   *  Schwebende Formatleiste: erscheint nur, wenn Text markiert ist.
   * ------------------------------------------------------------------ */
  var bubble = document.createElement("div");
  bubble.className = "fpb-bubble";
  bubble.setAttribute("role", "toolbar");
  bubble.setAttribute("aria-label", "Textformat");
  root.appendChild(bubble);
  var bubbleRange = null, bubbleLinkMode = false, pointerDownInPage = false;

  var BUBBLE_CMDS = [
    { cmd: "bold", html: "<b>F</b>", title: RIICT_FPB_t("Fett (Strg+B)") },
    { cmd: "italic", html: "<i>K</i>", title: RIICT_FPB_t("Kursiv (Strg+I)") },
    { cmd: "underline", html: "<u>U</u>", title: RIICT_FPB_t("Unterstrichen (Strg+U)") },
    { cmd: "strikeThrough", html: "<s>S</s>", title: RIICT_FPB_t("Durchgestrichen") },
    { cmd: "link", html: svg("link", 14), title: RIICT_FPB_t("Link (Strg+K)"), modes: ["block", "list", "inline", "cell"] },
    { cmd: "insertUnorderedList", html: "•", title: RIICT_FPB_t("Aufzählung"), modes: ["block"] },
    { cmd: "insertOrderedList", html: "1.", title: RIICT_FPB_t("Nummerierte Liste"), modes: ["block"] },
    { cmd: "removeFormat", html: svg("x", 12), title: RIICT_FPB_t("Formatierung entfernen") }
  ];

  function closeBubble(){
    bubble.style.display = "none";
    bubbleLinkMode = false;
    bubbleRange = null;
  }

  function bubbleTarget(){
    var r = selRange();
    if (!r || r.collapsed) return null;
    var ed = editableFrom(r.commonAncestorContainer);
    if (!ed || !page.contains(ed)) return null;
    var mode = editMode(ed);
    if (mode === "code") return null;
    if (!r.toString().trim()) return null;
    return { r: r, ed: ed, mode: mode };
  }

  function renderBubbleButtons(mode){
    bubble.innerHTML = "";
    BUBBLE_CMDS.forEach(function(c){
      if (c.modes && c.modes.indexOf(mode) === -1) return;
      var b = document.createElement("button");
      b.type = "button"; b.className = "fpb-bubble-btn"; b.title = c.title;
      b.setAttribute("aria-label", c.title);
      b.dataset.cmd = c.cmd; b.innerHTML = c.html;
      bubble.appendChild(b);
    });
    refreshBubbleStates();
  }

  function refreshBubbleStates(){
    bubble.querySelectorAll(".fpb-bubble-btn").forEach(function(b){
      var on = false, c = b.dataset.cmd;
      try {
        if (c === "link") { var r = selRange(); on = !!(r && (r.startContainer.parentNode.closest && r.startContainer.parentNode.closest("a"))); }
        else if (c !== "removeFormat") on = document.queryCommandState(c);
      } catch (err) {}
      b.classList.toggle("fpb-on", !!on);
      b.setAttribute("aria-pressed", on ? "true" : "false");
    });
  }

  function showBubble(){
    if (bubbleLinkMode) return;
    if (root.classList.contains("fpb-has-ribbon")) { closeBubble(); return; }
    if (drag || root.classList.contains("fpb-preview")) { closeBubble(); return; }
    var t = bubbleTarget();
    if (!t) { closeBubble(); return; }
    bubbleRange = t.r.cloneRange();
    if (bubble.dataset.mode !== t.mode || !bubble.firstChild) { bubble.dataset.mode = t.mode; renderBubbleButtons(t.mode); }
    else refreshBubbleStates();
    var rect = t.r.getBoundingClientRect();
    if (!visibleInCanvas(rect)) { bubble.style.display = "none"; return; }
    // Auf Touchgeräten zeigt das System sein eigenes Menü über der Markierung.
    floatAt(bubble, rect, isCoarse());
  }

  var bubbleRaf = 0;
  document.addEventListener("selectionchange", function(){
    if (bubbleLinkMode) return;
    cancelAnimationFrame(bubbleRaf);
    bubbleRaf = requestAnimationFrame(function(){
      if (pointerDownInPage) return; // erst nach dem Loslassen der Maus zeigen
      showBubble();
    });
  });
  page.addEventListener("pointerdown", function(e){ if (e.pointerType === "mouse") pointerDownInPage = true; });
  document.addEventListener("pointerup", function(){
    if (!pointerDownInPage) return;
    pointerDownInPage = false;
    setTimeout(showBubble, 0);
  });
  canvasWrap.addEventListener("scroll", function(){
    if (bubble.style.display === "flex" && !bubbleLinkMode) showBubble();
    if (slash) positionSlash();
  }, { passive: true });

  // Klicks in der Leiste dürfen die Markierung nicht aufheben.
  bubble.addEventListener("mousedown", function(e){ if (!e.target.closest("input")) e.preventDefault(); });
  bubble.addEventListener("click", function(e){
    var b = e.target.closest(".fpb-bubble-btn");
    if (!b) return;
    var cmd = b.dataset.cmd;
    if (bubbleRange) setRange(bubbleRange);
    if (cmd === "link") { openLinkInput(); return; }
    checkpoint();
    document.execCommand(cmd, false, null);
    if (cmd === "removeFormat") document.execCommand("unlink", false, null);
    var r = selRange(); if (r) bubbleRange = r.cloneRange();
    refreshBubbleStates();
    showBubble();
  });

  function currentLink(){
    var r = bubbleRange || selRange(); if (!r) return null;
    var n = r.startContainer; n = n.nodeType === 1 ? n : n.parentNode;
    var a = n.closest && n.closest("a");
    return (a && page.contains(a)) ? a : null;
  }

  function openLinkInput(){
    if (!bubbleRange) { var t = bubbleTarget(); if (!t) return; bubbleRange = t.r.cloneRange(); }
    var saved = bubbleRange.cloneRange();
    var existing = currentLink();
    bubbleLinkMode = true;
    bubble.dataset.mode = "";
    bubble.innerHTML = "";
    var input = document.createElement("input");
    input.type = "url"; input.className = "fpb-bubble-input"; input.placeholder = RIICT_FPB_t("https://… oder E-Mail");
    input.setAttribute("aria-label", "Link-Adresse");
    input.value = existing ? (existing.getAttribute("href") || "") : "";
    var ok = document.createElement("button"); ok.type = "button"; ok.className = "fpb-bubble-btn"; ok.innerHTML = "✓"; ok.title = RIICT_FPB_t("Übernehmen");
    var rm = document.createElement("button"); rm.type = "button"; rm.className = "fpb-bubble-btn"; rm.innerHTML = svg("x", 12); rm.title = RIICT_FPB_t("Link entfernen");
    bubble.appendChild(input); bubble.appendChild(ok); if (existing) bubble.appendChild(rm);
    floatAt(bubble, saved.getBoundingClientRect(), isCoarse());
    input.focus();

    function finish(apply, remove){
      bubbleLinkMode = false;
      var ed = editableFrom(saved.commonAncestorContainer);
      if (ed) focusNoScroll(ed);
      setRange(saved);
      if (remove) { checkpoint(); document.execCommand("unlink", false, null); }
      else if (apply) {
        var url = input.value.trim();
        if (url && /^[^\s@:\/]+@[^\s@]+\.[^\s@]+$/.test(url)) url = "mailto:" + url;
        else if (url && /^www\./i.test(url)) url = "https://" + url;
        url = safeHref(url);
        checkpoint();
        if (url) document.execCommand("createLink", false, url);
        else if (!input.value.trim()) document.execCommand("unlink", false, null);
      }
      bubble.dataset.mode = "";
      closeBubble();
      setTimeout(showBubble, 0);
    }
    input.addEventListener("keydown", function(e){
      if (e.key === "Enter") { e.preventDefault(); finish(true); }
      else if (e.key === "Escape") { e.preventDefault(); finish(false); }
    });
    ok.addEventListener("click", function(){ finish(true); });
    rm.addEventListener("click", function(){ finish(false, true); });
  }

  // Strg/Cmd+K öffnet die Link-Eingabe für die Markierung.
  page.addEventListener("keydown", function(e){
    if ((e.ctrlKey || e.metaKey) && (e.key || "").toLowerCase() === "k") {
      var t = bubbleTarget(); if (!t || t.mode === "plain") return;
      e.preventDefault();
      bubbleRange = t.r.cloneRange();
      openLinkInput();
    }
  });
  document.addEventListener("mousedown", function(e){
    if (bubbleLinkMode && !bubble.contains(e.target)) { bubbleLinkMode = false; closeBubble(); }
  });

  /* ------------------------------------------------------------------
   *  Blöcke in Text-Elementen: Hilfen für Markdown und Slash-Befehle
   * ------------------------------------------------------------------ */
  function hasContentNode(n){
    if (n.nodeType === 3) return !!n.nodeValue.trim();
    if (n.nodeType !== 1) return false;
    return !!n.textContent.trim() || !!(n.querySelector && n.querySelector("img"));
  }

  // Aktueller Absatz (direktes Kind des Text-Elements) am Cursor.
  function currentBlock(ed){
    var r = selRange(); if (!r) return null;
    if (!ed.classList.contains("fpb-w-text")) return ed;
    var el = r.startContainer.nodeType === 1 ? r.startContainer : r.startContainer.parentNode;
    while (el && el.parentNode !== ed && el !== ed) el = el.parentNode;
    if (el && el !== ed) return el;
    // Lose Zeile ohne <p>: zuerst in einen Absatz fassen.
    var mk = document.createTextNode("");
    r.insertNode(mk);
    wrapLooseInline(ed, mk);
    var nr = document.createRange(); nr.setStartAfter(mk); nr.collapse(true); setRange(nr);
    var b = mk.parentNode; while (b && b.parentNode !== ed) b = b.parentNode;
    mk.remove();
    return b;
  }

  function textBeforeCaret(block){
    var r = selRange(); if (!r) return "";
    var pre = document.createRange(); pre.selectNodeContents(block);
    try { pre.setEnd(r.startContainer, r.startOffset); } catch (err) { return ""; }
    return pre.toString();
  }
  function deleteBeforeCaret(block){
    var r = selRange(); if (!r) return;
    var pre = document.createRange(); pre.selectNodeContents(block);
    pre.setEnd(r.startContainer, r.startOffset);
    pre.deleteContents();
  }

  // Text-Elemente bestehen immer aus Absätzen. Chrome legt die erste Zeile
  // sonst als losen Text ohne <p> an, und Listen oder Markdown greifen dann
  // auf den falschen Bereich zu.
  function normalizeTextAtCaret(ed){
    var r = selRange();
    if (!r || !(ed === r.startContainer || ed.contains(r.startContainer))) return;
    if (!ed.firstChild || (ed.childNodes.length === 1 && ed.firstChild.nodeName === "BR")) {
      ed.innerHTML = "<p><br></p>";
      var nr = document.createRange(); nr.setStart(ed.firstChild, 0); nr.collapse(true); setRange(nr);
      return;
    }
    var loose = Array.prototype.some.call(ed.childNodes, function(n){
      return n.nodeType === 3 ? n.nodeValue.length > 0 : (n.nodeType === 1 && !/^(P|UL|OL|DIV|H[1-6]|BLOCKQUOTE|TABLE|PRE|FIGURE)$/.test(n.nodeName));
    });
    if (!loose) return;
    if (blockAt(r.startContainer, ed)) wrapLooseInline(ed, null);
    else currentBlock(ed);
  }
  page.addEventListener("beforeinput", function(e){
    if (/^history/.test(e.inputType || "") || hist.restoring) return;
    var ed = editableFrom(e.target);
    if (ed && ed.classList.contains("fpb-w-text")) normalizeTextAtCaret(ed);
  });
  page.addEventListener("focusout", function(e){
    var ed = editableFrom(e.target);
    if (ed && ed.classList.contains("fpb-w-text") && !ed.textContent.replace(/[\u200b\u00a0]/g, "").trim() && !ed.querySelector("img, li")) ed.innerHTML = "";
  });

  // Absatz in eine Liste umwandeln. Bewusst von Hand statt per execCommand:
  // Chrome verschachtelt sonst <ul> in <p> oder erfasst den Absatz davor.
  function blockToList(block, tag){
    checkpoint();
    deleteBeforeCaret(block);
    var list = document.createElement(tag), li = document.createElement("li");
    while (block.firstChild) li.appendChild(block.firstChild);
    if (!li.textContent) { li.innerHTML = ""; li.appendChild(document.createElement("br")); }
    list.appendChild(li);
    var prev = block.previousElementSibling;
    block.replaceWith(list);
    // Direkt an eine gleichartige Liste davor anschließen.
    if (prev && prev.nodeName === list.nodeName) { prev.appendChild(li); list.remove(); }
    var r = document.createRange(); r.setStart(li, 0); r.collapse(true); setRange(r);
  }

  function newTextWidgetLike(wrap){
    var w = createWidget("text");
    var srcEd = wrap && wrap.querySelector(".fpb-w-text"), dstEd = w.querySelector(".fpb-w-text");
    if (srcEd && dstEd && srcEd.getAttribute("style")) dstEd.setAttribute("style", srcEd.getAttribute("style"));
    return w;
  }

  // Teilt ein Text-Element am Absatz `block`: was davor steht, bleibt, der
  // Absatz selbst wird entfernt, alles danach wandert in ein neues
  // Text-Element. Liefert, ob vom ursprünglichen Element etwas übrig bleibt.
  function splitTextAt(wrap, ed, block){
    var after = [];
    if (block !== ed) { for (var n = block.nextSibling; n; n = n.nextSibling) after.push(n); block.remove(); }
    else { ed.innerHTML = ""; }
    if (after.some(hasContentNode)) {
      var rest = newTextWidgetLike(wrap), red = rest.querySelector(".fpb-w-text");
      after.forEach(function(x){ red.appendChild(x); });
      wrap.after(rest);
    } else {
      after.forEach(function(x){ x.remove(); });
    }
    return { beforeEmpty: !Array.prototype.some.call(ed.childNodes, hasContentNode) };
  }

  // Ersetzt einen Absatz durch ein eigenes Element (Überschrift, Zitat …).
  function replaceBlockWithWidget(ed, block, nw){
    var wrap = ed.closest(".fpb-widget");
    var res = splitTextAt(wrap, ed, block);
    wrap.after(nw);
    if (res.beforeEmpty) { if (selectedEl === wrap) deselect(); wrap.remove(); }
    checkEmpty();
    selectWidget(nw);
  }

  // Elemente ohne Textfeld (Trenner, Bild …): darunter direkt weiterschreiben.
  function ensureTextAfter(nw){
    if (editablesOf(nw).length) return null;
    var next = nw.nextElementSibling;
    if (next && next.dataset && next.dataset.type === "text" && !next.textContent.trim()) return next;
    var t = createWidget("text");
    nw.after(t);
    return t;
  }

  function setHeadingLevel(h, level){
    level = Math.max(1, Math.min(4, level | 0));
    if (h.nodeName === "H" + level) return h;
    var n = document.createElement("h" + level);
    Array.prototype.forEach.call(h.attributes, function(a){ n.setAttribute(a.name, a.value); });
    while (h.firstChild) n.appendChild(h.firstChild);
    h.replaceWith(n);
    return n;
  }

  function setListType(list, ordered){
    var tag = ordered ? "OL" : "UL";
    if (list.nodeName === tag) return list;
    var n = document.createElement(tag);
    Array.prototype.forEach.call(list.attributes, function(a){ n.setAttribute(a.name, a.value); });
    while (list.firstChild) n.appendChild(list.firstChild);
    list.replaceWith(n);
    return n;
  }

  function buildWidget(item){
    var nw = createWidget(item.type);
    if (item.type === "heading" && item.level) setHeadingLevel(nw.querySelector(".fpb-w-heading"), item.level);
    if (item.type === "list" && item.ordered) setListType(nw.querySelector(".fpb-w-list"), true);
    return nw;
  }

  /* ------------------------------------------------------------------
   *  Markdown beim Tippen
   *    "# " … "#### "  → Überschrift      "- " "* " → Aufzählung
   *    "1. "           → nummerierte Liste "> "      → Zitat
   *    "``` "          → Code-Block        **fett**  *kursiv*  _kursiv_
   * ------------------------------------------------------------------ */
  function markdownBlock(ed){
    var block = currentBlock(ed); if (!block) return false;
    var before = textBeforeCaret(block).replace(/ /g, " ");
    var m;
    if ((m = before.match(/^(#{1,4}) $/))) {
      convertBlock(ed, block, { type: "heading", level: m[1].length });
      return true;
    }
    if (/^> $/.test(before)) { convertBlock(ed, block, { type: "quote" }); return true; }
    if (/^``` ?$/.test(before)) { convertBlock(ed, block, { type: "code" }); return true; }
    if (block.parentNode === ed && block.nodeName === "P") {
      if (/^[-*+•] $/.test(before)) { blockToList(block, "ul"); return true; }
      if (/^1[.)] $/.test(before)) { blockToList(block, "ol"); return true; }
    }
    return false;
  }

  function convertBlock(ed, block, item){
    checkpoint();
    deleteBeforeCaret(block);
    var html = block === ed ? ed.innerHTML : block.innerHTML;
    var text = (block === ed ? ed : block).textContent;
    var nw = buildWidget(item);
    var target = editablesOf(nw)[0];
    if (item.type === "code") target.textContent = text;
    else if (text.trim()) target.innerHTML = html.replace(/(<br\s*\/?>)+$/i, "");
    replaceBlockWithWidget(ed, block, nw);
    focusNoScroll(target);
    placeCaretStart(target);
  }

  function markdownInline(ed, ch){
    var r = selRange(); if (!r || !r.collapsed) return false;
    var node = r.startContainer; if (node.nodeType !== 3) return false;
    var off = r.startOffset, txt = node.nodeValue.slice(0, off);
    var m, cmd = null, open = 0, inner = "";
    if (ch === "*" && (m = txt.match(/\*\*([^*\s](?:[^*]*[^*\s])?)\*\*$/))) { cmd = "bold"; open = 2; inner = m[1]; }
    else if (ch === "*" && (m = txt.match(/(^|[^*\w])\*([^*\s](?:[^*]*[^*\s])?)\*$/))) { cmd = "italic"; open = 1; inner = m[2]; }
    else if (ch === "_" && (m = txt.match(/(^|[^_\w])_([^_\s](?:[^_]*[^_\s])?)_$/))) { cmd = "italic"; open = 1; inner = m[2]; }
    if (!cmd) return false;
    checkpoint();
    var start = off - inner.length - 2 * open;
    node.nodeValue = node.nodeValue.slice(0, start) + inner + node.nodeValue.slice(off);
    var sr = document.createRange(); sr.setStart(node, start); sr.setEnd(node, start + inner.length); setRange(sr);
    document.execCommand(cmd, false, null);
    window.getSelection().collapseToEnd();
    try { if (document.queryCommandState(cmd)) document.execCommand(cmd, false, null); } catch (err) {}
    return true;
  }

  page.addEventListener("input", function(e){
    if (hist.restoring || e.isComposing) return;
    var ed = editableFrom(e.target && e.target.nodeType ? e.target : null) || editableFrom((selRange() || {}).startContainer);
    if (!ed) return;
    var mode = editMode(ed);
    if (e.inputType !== "insertText") { if (slash) updateSlash(); return; }
    var ch = e.data || "";
    if (ch === "/" && mode === "block") { maybeOpenSlash(ed); return; }
    if (slash) { updateSlash(); return; }
    if (mode === "code" || mode === "plain") return;
    if (ch === " " && mode === "block" && markdownBlock(ed)) return;
    if ((ch === "*" || ch === "_") && markdownInline(ed, ch)) return;
  });

  /* ------------------------------------------------------------------
   *  Slash-Befehle: "/" in einer leeren Zeile öffnet die Elementauswahl.
   * ------------------------------------------------------------------ */
  var SLASH_ITEMS = [
    { type: "text", label: RIICT_FPB_t("Text"), icon: "text", keys: "absatz paragraph" },
    { type: "heading", level: 1, label: RIICT_FPB_t("Überschrift 1"), icon: "heading", keys: "h1 titel title" },
    { type: "heading", level: 2, label: RIICT_FPB_t("Überschrift 2"), icon: "heading", keys: "h2 titel" },
    { type: "heading", level: 3, label: RIICT_FPB_t("Überschrift 3"), icon: "heading", keys: "h3" },
    { type: "list", label: RIICT_FPB_t("Aufzählung"), icon: "list", keys: "liste ul bullet punkte" },
    { type: "list", ordered: true, label: RIICT_FPB_t("Nummerierte Liste"), icon: "list", keys: "liste ol nummer zahlen" },
    { type: "table", label: RIICT_FPB_t("Tabelle"), icon: "table", keys: "table raster" },
    { type: "quote", label: RIICT_FPB_t("Zitat"), icon: "quote", keys: "blockquote" },
    { type: "code", label: RIICT_FPB_t("Code"), icon: "code", keys: "pre quelltext" },
    { type: "grouplist", label: RIICT_FPB_t("Gruppenliste"), icon: "grouplist", keys: "liste icons" },
    { type: "yesno", label: RIICT_FPB_t("Ja / Nein"), icon: "yesno", keys: "badge status" },
    { type: "button", label: RIICT_FPB_t("Button"), icon: "button", keys: "schaltflache knopf link" },
    { type: "icon", label: RIICT_FPB_t("Icon"), icon: "icon", keys: "symbol" },
    { type: "image", label: RIICT_FPB_t("Bild"), icon: "image", keys: "foto image" },
    { type: "divider", label: RIICT_FPB_t("Trenner"), icon: "divider", keys: "linie hr" },
    { type: "spacer", label: RIICT_FPB_t("Abstand"), icon: "spacer", keys: "leer luft" },
    { type: "columns", label: RIICT_FPB_t("Spalten"), icon: "columns", keys: "layout" }
  ];

  var slash = null;
  var slashMenu = document.createElement("div");
  slashMenu.className = "fpb-slash";
  slashMenu.setAttribute("role", "listbox");
  slashMenu.setAttribute("aria-label", RIICT_FPB_t("Element einfügen"));
  root.appendChild(slashMenu);

  function maybeOpenSlash(ed){
    var block = currentBlock(ed); if (!block) return;
    if (block.nodeName === "UL" || block.nodeName === "OL") return;
    if (block.textContent.replace(/ /g, " ").trim() !== "/") return;
    slash = { ed: ed, block: block, query: "", index: 0, items: SLASH_ITEMS.slice() };
    renderSlash();
  }

  function closeSlash(){
    slash = null;
    slashMenu.style.display = "none";
  }

  function updateSlash(){
    if (!slash) return;
    if (!slash.block.isConnected) { closeSlash(); return; }
    var t = slash.block.textContent.replace(/ /g, " ");
    if (t.charAt(0) !== "/" || t.length > 24) { closeSlash(); return; }
    var q = norm(t.slice(1).trim());
    slash.query = q;
    slash.items = SLASH_ITEMS.filter(function(it){
      if (!q) return true;
      return norm(it.label).indexOf(q) !== -1 || norm(it.keys).split(" ").some(function(k){ return k.indexOf(q) === 0; }) || it.type.indexOf(q) === 0;
    });
    if (!slash.items.length && / $/.test(t)) { closeSlash(); return; }
    slash.index = Math.min(slash.index, Math.max(0, slash.items.length - 1));
    renderSlash();
  }

  function renderSlash(){
    slashMenu.innerHTML = "";
    if (!slash.items.length) {
      var none = document.createElement("div"); none.className = "fpb-slash-empty"; none.textContent = RIICT_FPB_t("Kein passendes Element");
      slashMenu.appendChild(none);
    }
    slash.items.forEach(function(it, i){
      var b = document.createElement("button");
      b.type = "button"; b.className = "fpb-slash-item" + (i === slash.index ? " fpb-on" : "");
      b.setAttribute("role", "option");
      b.setAttribute("aria-selected", i === slash.index ? "true" : "false");
      b.innerHTML = svg(it.icon, 15) + "<span></span>";
      b.querySelector("span").textContent = it.label;
      b.addEventListener("mousedown", function(e){ e.preventDefault(); });
      b.addEventListener("click", function(){ runSlash(it); });
      slashMenu.appendChild(b);
    });
    positionSlash();
    var on = slashMenu.querySelector(".fpb-on");
    if (on && on.scrollIntoView) on.scrollIntoView({ block: "nearest" });
  }

  function positionSlash(){
    if (!slash) return;
    var r = selRange();
    var rect = r ? caretRect(r) : slash.block.getBoundingClientRect();
    if (!visibleInCanvas(rect)) { slashMenu.style.display = "none"; return; }
    floatAt(slashMenu, { left: rect.left, right: rect.left + 1, width: 1, top: rect.top, bottom: rect.bottom }, true);
    var rr = root.getBoundingClientRect();
    slashMenu.style.left = Math.max(6, Math.min(rect.left - rr.left - 8, rr.width - slashMenu.offsetWidth - 6)) + "px";
  }

  function runSlash(it){
    if (!slash) return;
    var ed = slash.ed, block = slash.block;
    closeSlash();
    checkpoint();
    block.textContent = "";
    var nw = buildWidget(it);
    replaceBlockWithWidget(ed, block, nw);
    var follow = ensureTextAfter(nw);
    var target = editablesOf(nw)[0] || (follow && editablesOf(follow)[0]);
    if (target) { focusNoScroll(target); placeCaretStart(target); }
    if (nw.scrollIntoView) nw.scrollIntoView({ block: "nearest" });
  }

  page.addEventListener("keydown", function(e){
    if (!slash) return;
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      var n = slash.items.length; if (!n) return;
      slash.index = (slash.index + (e.key === "ArrowDown" ? 1 : -1) + n) % n;
      renderSlash();
    } else if (e.key === "Enter" || e.key === "Tab") {
      if (!slash.items.length) { closeSlash(); return; }
      e.preventDefault(); e.stopImmediatePropagation();
      runSlash(slash.items[slash.index]);
    } else if (e.key === "Escape") {
      e.preventDefault(); closeSlash();
    }
  }, true);
  page.addEventListener("focusout", function(){ setTimeout(function(){ if (slash && !page.contains(document.activeElement)) closeSlash(); }, 0); });

  /* ------------------------------------------------------------------
   *  Schreibfluss zwischen Elementen
   * ------------------------------------------------------------------ */
  // Enter in einer Überschrift: Rest der Zeile in einen neuen Textblock.
  function headingEnter(h){
    var r = selRange(); if (!r) return;
    checkpoint();
    r.deleteContents();
    var tail = document.createRange(); tail.setStart(r.startContainer, r.startOffset); tail.setEnd(h, h.childNodes.length);
    var frag = tail.extractContents();
    var wrap = h.closest(".fpb-widget");
    var nw = createWidget("text");
    var ted = nw.querySelector(".fpb-w-text");
    if (frag.textContent.trim()) { var p = document.createElement("p"); p.appendChild(frag); ted.appendChild(p); }
    wrap.after(nw);
    selectWidget(nw);
    focusNoScroll(ted); placeCaretStart(ted);
  }

  // Text im Code-Block von Hand einfügen: execCommand macht aus "\n" in
  // <pre> mehrere <br>, die den Code beim Speichern verfälschen.
  function insertCodeText(pre, text){
    var r = selRange(); if (!r || !pre.contains(r.startContainer) && r.startContainer !== pre) return;
    r.deleteContents();
    var node = r.startContainer, off = r.startOffset;
    if (node.nodeType !== 3) {
      var t = document.createTextNode("");
      var ref = node.childNodes[off] || null;
      node.insertBefore(t, ref);
      node = t; off = 0;
    }
    node.insertData(off, text);
    var nr = document.createRange(); nr.setStart(node, off + text.length); nr.collapse(true); setRange(nr);
    pre.normalize();
  }

  // Code-Block: Enter = neue Zeile; Enter in einer leeren letzten Zeile verlässt den Block.
  function codeEnter(pre){
    var r = selRange(); if (!r) return;
    checkpoint();
    var all = pre.textContent;
    var pos = textBeforeCaret(pre).length;
    var rest = all.slice(pos);
    if (!rest.replace(/\n/g, "") && /\n$/.test(all.slice(0, pos))) {
      pre.textContent = all.replace(/\n+$/, "");
      var wrap = pre.closest(".fpb-widget");
      var next = wrap.nextElementSibling;
      var nw = (next && next.dataset && next.dataset.type === "text" && !next.textContent.trim()) ? next : createWidget("text");
      if (nw !== next) wrap.after(nw);
      selectWidget(nw);
      var ted = editablesOf(nw)[0]; focusNoScroll(ted); placeCaretStart(ted);
      return;
    }
    // Am Ende braucht <pre> ein zusätzliches "\n", damit die neue Zeile sichtbar wird.
    insertCodeText(pre, rest ? "\n" : "\n\n");
    if (!rest) { var rr = selRange(); rr.setStart(rr.startContainer, rr.startOffset - 1); rr.collapse(true); setRange(rr); }
  }

  function isEmptyEditable(ed){
    return !ed.textContent.replace(/[​ ]/g, "").trim() && !ed.querySelector("img");
  }

  page.addEventListener("keydown", function(e){
    if (e.defaultPrevented || e.isComposing) return;
    var ed = editableFrom(e.target); if (!ed) return;
    var mode = editMode(ed);

    // Tab im Code-Block rückt ein.
    if (e.key === "Tab" && mode === "code") { e.preventDefault(); if (!e.shiftKey) insertCodeText(ed, "  "); return; }

    // Tab in Tabellen: zur nächsten/vorigen Zelle, am Ende neue Zeile.
    if (e.key === "Tab" && mode === "cell") { e.preventDefault(); tableTab(ed, e.shiftKey); return; }

    // Rücktaste in einem leeren Element: Element entfernen, zurück ins vorige.
    if (e.key === "Backspace" && /^(text|heading|quote|code)$/.test((ed.closest(".fpb-widget") || {}).dataset ? ed.closest(".fpb-widget").dataset.type : "")) {
      var wrap = ed.closest(".fpb-widget");
      if (editablesOf(wrap).every(isEmptyEditable) && wrap.parentNode === page) {
        var prev = wrap.previousElementSibling;
        while (prev && !(prev.classList && prev.classList.contains("fpb-widget"))) prev = prev.previousElementSibling;
        var pe = prev && editablesOf(prev);
        if (pe && pe.length) {
          e.preventDefault();
          checkpoint();
          if (selectedEl === wrap) deselect();
          wrap.remove();
          var last = pe[pe.length - 1];
          focusNoScroll(last); placeCaretEnd(last);
          checkEmpty();
        }
      }
    }
  });

  /* ------------------------------------------------------------------
   *  Tabellen (2.6)
   * ------------------------------------------------------------------ */
  function escapeCell(s){ return escapeHtml(String(s == null ? "" : s)); }

  function tableHtml(rows, header){
    var cols = 1;
    rows.forEach(function(r){ cols = Math.max(cols, r.length); });
    var h = '<div class="fpb-w-table-wrap"><table class="fpb-w-table fpb-tbl-lines">';
    var start = 0;
    if (header) {
      h += "<thead><tr>";
      for (var c = 0; c < cols; c++) h += RIICT_FPB_t('<th class="fpb-widget-editable" data-placeholder="Spalte ') + (c + 1) + '">' + escapeCell((rows[0] || [])[c]) + "</th>";
      h += "</tr></thead>";
      start = 1;
    }
    h += "<tbody>";
    if (rows.length <= start) rows = rows.concat([[]]);
    for (var r = start; r < rows.length; r++) {
      h += "<tr>";
      for (var k = 0; k < cols; k++) h += '<td class="fpb-widget-editable">' + escapeCell(rows[r][k]) + "</td>";
      h += "</tr>";
    }
    return h + "</tbody></table></div>";
  }

  function colCount(table){
    var n = 0;
    Array.prototype.forEach.call(table.rows, function(tr){ n = Math.max(n, tr.cells.length); });
    return n;
  }
  function makeCell(tag, like){
    var c = document.createElement(tag);
    c.className = "fpb-widget-editable";
    c.setAttribute("contenteditable", "true");
    if (like && like.getAttribute("style")) c.setAttribute("style", like.getAttribute("style"));
    return c;
  }
  function renumberHeader(table){
    if (!table.tHead) return;
    Array.prototype.forEach.call(table.tHead.rows[0].cells, function(th, i){ th.setAttribute("data-placeholder", RIICT_FPB_t("Spalte ") + (i + 1)); });
  }
  function tAddRow(table, refRow, after){
    var tbody = table.tBodies[0] || table.appendChild(document.createElement("tbody"));
    var cols = colCount(table) || 1;
    var tr = document.createElement("tr");
    var like = refRow && refRow.parentNode.nodeName === "TBODY" ? refRow : tbody.rows[0];
    for (var i = 0; i < cols; i++) tr.appendChild(makeCell("td", like && like.cells[i]));
    if (!refRow || refRow.parentNode.nodeName === "THEAD") tbody.insertBefore(tr, tbody.firstChild);
    else if (after) refRow.after(tr); else refRow.before(tr);
    return tr;
  }
  function tAddCol(table, ci, after){
    Array.prototype.forEach.call(table.rows, function(tr){
      var ref = tr.cells[Math.min(ci, tr.cells.length - 1)];
      var c = makeCell(tr.parentNode.nodeName === "THEAD" ? "th" : "td", ref);
      if (ref) { if (after) ref.after(c); else ref.before(c); } else tr.appendChild(c);
    });
    renumberHeader(table);
  }
  function tDelRow(table, tr){
    if (tr.parentNode.nodeName === "THEAD") { tToggleHeader(table); return true; }
    var body = table.tBodies[0];
    if (!body || body.rows.length <= 1) return false;
    tr.remove(); return true;
  }
  function tDelCol(table, ci){
    if (colCount(table) <= 1) return false;
    Array.prototype.forEach.call(table.rows, function(tr){ if (tr.cells[ci]) tr.cells[ci].remove(); });
    renumberHeader(table);
    return true;
  }
  function swapCell(cell, tag){
    var n = document.createElement(tag);
    Array.prototype.forEach.call(cell.attributes, function(a){ n.setAttribute(a.name, a.value); });
    while (cell.firstChild) n.appendChild(cell.firstChild);
    cell.replaceWith(n);
    return n;
  }
  function tToggleHeader(table){
    var body = table.tBodies[0] || table.appendChild(document.createElement("tbody"));
    if (table.tHead) {
      var hr = table.tHead.rows[0];
      Array.prototype.slice.call(hr.cells).forEach(function(c){ var n = swapCell(c, "td"); n.removeAttribute("data-placeholder"); n.style.backgroundColor = ""; n.style.color = ""; if (!n.getAttribute("style")) n.removeAttribute("style"); });
      body.insertBefore(hr, body.firstChild);
      table.tHead.remove();
    } else {
      var first = body.rows[0];
      if (!first) return;
      if (body.rows.length === 1) tAddRow(table, first, true);
      var thead = table.createTHead();
      thead.appendChild(first);
      Array.prototype.slice.call(first.cells).forEach(function(c){ swapCell(c, "th"); });
      renumberHeader(table);
    }
  }

  var activeCell = null;
  function cellOf(node){
    var el = node && (node.nodeType === 1 ? node : node.parentNode);
    var c = el && el.closest ? el.closest("td, th") : null;
    return (c && page.contains(c) && c.closest(".fpb-w-table")) ? c : null;
  }
  function tableOfWidget(wrap){ return wrap.querySelector(".fpb-w-table"); }
  function currentCellIn(wrap){
    if (activeCell && activeCell.isConnected && wrap.contains(activeCell)) return activeCell;
    var t = tableOfWidget(wrap);
    return t ? (t.querySelector("tbody td") || t.querySelector("th")) : null;
  }
  function focusCell(cell, atEnd){
    if (!cell) return;
    focusNoScroll(cell);
    if (atEnd === false) placeCaretStart(cell); else placeCaretEnd(cell);
    activeCell = cell;
  }

  // Zeilen-/Spaltenaktion auf die zuletzt bearbeitete Zelle anwenden.
  function tableAction(wrap, action){
    var cell = currentCellIn(wrap); if (!cell) return;
    var table = cell.closest("table"), tr = cell.parentNode;
    var ci = Array.prototype.indexOf.call(tr.cells, cell);
    var ri = Array.prototype.indexOf.call(table.rows, tr);
    checkpoint();
    var target = null;
    if (action === "rowAbove") target = tAddRow(table, tr, false).cells[ci];
    else if (action === "rowBelow") target = tAddRow(table, tr, true).cells[ci];
    else if (action === "colLeft") { tAddCol(table, ci, false); target = tr.cells[ci]; }
    else if (action === "colRight") { tAddCol(table, ci, true); target = tr.cells[ci + 1]; }
    else if (action === "delRow") { if (tDelRow(table, tr)) { var rows = table.rows; target = rows[Math.min(ri, rows.length - 1)] && rows[Math.min(ri, rows.length - 1)].cells[ci]; } }
    else if (action === "delCol") { if (tDelCol(table, ci)) target = tr.isConnected ? tr.cells[Math.max(0, ci - 1)] : null; }
    else if (action === "header") { tToggleHeader(table); target = table.rows[0] && table.rows[0].cells[ci]; }
    if (target) focusCell(target);
    else { var any = table.querySelector("td, th"); if (any) focusCell(any); }
    if (selectedEl === wrap) setActiveSettingsTab(currentSettingsTab());
  }

  function tableTab(cell, back){
    var table = cell.closest("table");
    var cells = Array.prototype.slice.call(table.querySelectorAll("th, td"));
    var i = cells.indexOf(cell) + (back ? -1 : 1);
    if (i < 0) return;
    if (i >= cells.length) {
      checkpoint();
      var tr = tAddRow(table, table.rows[table.rows.length - 1], true);
      focusCell(tr.cells[0]);
      return;
    }
    focusCell(cells[i]);
    var r = document.createRange(); r.selectNodeContents(cells[i]); setRange(r);
  }

  // Werkzeugleiste direkt an der Tabelle, solange eine Zelle bearbeitet wird.
  var tableBar = document.createElement("div");
  tableBar.className = "fpb-table-bar";
  tableBar.setAttribute("contenteditable", "false");
  [["rowBelow", RIICT_FPB_t("+ Zeile"), RIICT_FPB_t("Zeile unterhalb einfügen")], ["colRight", RIICT_FPB_t("+ Spalte"), RIICT_FPB_t("Spalte rechts einfügen")], ["delRow", RIICT_FPB_t("− Zeile"), RIICT_FPB_t("Zeile löschen")], ["delCol", RIICT_FPB_t("− Spalte"), RIICT_FPB_t("Spalte löschen")]].forEach(function(a){
    var b = document.createElement("button");
    b.type = "button"; b.className = "fpb-tbar-btn"; b.dataset.action = a[0]; b.textContent = a[1]; b.title = a[2];
    tableBar.appendChild(b);
  });
  tableBar.addEventListener("mousedown", function(e){ e.preventDefault(); });
  tableBar.addEventListener("click", function(e){
    e.stopPropagation();
    var b = e.target.closest(".fpb-tbar-btn"); if (!b) return;
    var wrap = tableBar.closest(".fpb-widget"); if (wrap) tableAction(wrap, b.dataset.action);
  });

  page.addEventListener("focusin", function(e){
    var c = cellOf(e.target);
    if (c) {
      activeCell = c;
      var wrap = c.closest(".fpb-widget");
      if (tableBar.parentNode !== wrap) wrap.appendChild(tableBar);
    }
  });
  page.addEventListener("focusout", function(e){
    setTimeout(function(){
      var a = document.activeElement;
      if (tableBar.parentNode && !(a && tableBar.parentNode.contains(a))) tableBar.remove();
    }, 0);
  });

  // Tabellen aus Excel, Word, Google Sheets: auf Zellen verteilen.
  function parseGrid(html, text){
    var rows = null, header = false;
    if (html && /<table/i.test(html)) {
      var doc = new DOMParser().parseFromString(html, "text/html");
      var t = doc.querySelector("table");
      if (t) {
        header = !!(t.tHead || (t.rows[0] && t.rows[0].querySelector("th")));
        rows = Array.prototype.map.call(t.rows, function(tr){
          return Array.prototype.map.call(tr.cells, function(c){ return c.textContent.replace(/\s+/g, " ").trim(); });
        });
        var outside = doc.body.textContent.replace(/\s+/g, "").length - t.textContent.replace(/\s+/g, "").length;
        rows.outside = outside;
      }
    }
    if (!rows && text && /\t/.test(text)) {
      rows = text.replace(/\r\n?/g, "\n").replace(/\n+$/, "").split("\n").map(function(l){ return l.split("\t").map(function(s){ return s.trim(); }); });
      rows.outside = 0;
    }
    if (!rows || !rows.length) return null;
    var n = 0; rows.forEach(function(r){ n += r.length; });
    if (n < 2) return null;
    rows.header = header;
    return rows;
  }

  function pasteIntoTable(cell, html, text){
    var grid = parseGrid(html, text); if (!grid) return false;
    checkpoint();
    var table = cell.closest("table");
    var r0 = Array.prototype.indexOf.call(table.rows, cell.parentNode);
    var c0 = Array.prototype.indexOf.call(cell.parentNode.cells, cell);
    var maxC = 0; grid.forEach(function(r){ maxC = Math.max(maxC, r.length); });
    while (table.rows.length < r0 + grid.length) tAddRow(table, table.rows[table.rows.length - 1], true);
    while (colCount(table) < c0 + maxC) tAddCol(table, colCount(table) - 1, true);
    grid.forEach(function(row, i){
      row.forEach(function(val, j){ var c = table.rows[r0 + i].cells[c0 + j]; if (c) c.textContent = val; });
    });
    focusCell(table.rows[r0 + grid.length - 1].cells[c0 + Math.max(0, grid[grid.length - 1].length - 1)]);
    return true;
  }

  // Eine Tabelle in einen Textblock eingefügt: als eigenes Tabellen-Element anlegen.
  function pasteTableAsWidget(ed, html){
    if (!html || !/<table/i.test(html)) return false;
    var grid = parseGrid(html, ""); if (!grid || grid.outside > 3) return false;
    checkpoint();
    var wrap = ed.closest(".fpb-widget");
    var nw = createWidget("table");
    nw.querySelector(".fpb-widget-content").innerHTML = tableHtml(grid, grid.header || grid.length > 1);
    ensureEditable(nw);
    if (isEmptyEditable(ed)) { wrap.after(nw); if (selectedEl === wrap) deselect(); wrap.remove(); }
    else wrap.after(nw);
    checkEmpty();
    selectWidget(nw);
    var first = nw.querySelector("td") || nw.querySelector("th");
    focusCell(first);
    return true;
  }

  function currentSettingsTab(){
    var t = root.querySelector(".fpb-settings-tab.fpb-active");
    return t ? t.dataset.tab : "content";
  }

  /* ---------- Panel-Bausteine für die neuen Elemente ---------- */
  function segmented(label, options, getVal, setVal){
    var row = document.createElement("div"); row.className = "fpb-btn-row";
    options.forEach(function(o){
      var b = document.createElement("button"); b.type = "button"; b.className = "fpb-icon-toggle fpb-seg";
      b.textContent = o[1]; b.title = o[2] || o[1];
      if (getVal() === o[0]) b.classList.add("fpb-active");
      b.addEventListener("click", function(){
        setVal(o[0]);
        row.querySelectorAll(".fpb-seg").forEach(function(x){ x.classList.remove("fpb-active"); });
        b.classList.add("fpb-active");
      });
      row.appendChild(b);
    });
    return fieldGroup(label, row);
  }
  function actionGrid(label, defs){
    var grid = document.createElement("div"); grid.className = "fpb-action-grid";
    defs.forEach(function(d){
      var b = document.createElement("button"); b.type = "button"; b.className = "fpb-clean-btn fpb-action";
      b.textContent = d[0];
      b.addEventListener("mousedown", function(e){ e.preventDefault(); });
      b.addEventListener("click", d[1]);
      grid.appendChild(b);
    });
    return fieldGroup(label, grid);
  }
  function panelNote(text){
    var n = document.createElement("div"); n.className = "fpb-panel-note"; n.textContent = text; return n;
  }

  function renderExtraContentTab(wrap){
    var type = wrap.dataset.type;
    if (type === "heading") {
      settingsBody.insertBefore(segmented("Ebene", [[1,"H1",RIICT_FPB_t("Überschrift 1")],[2,"H2",RIICT_FPB_t("Überschrift 2")],[3,"H3",RIICT_FPB_t("Überschrift 3")],[4,"H4",RIICT_FPB_t("Überschrift 4")]],
        function(){ var h = wrap.querySelector(".fpb-w-heading"); return h ? +h.nodeName.charAt(1) : 2; },
        function(v){ checkpoint(); var h = wrap.querySelector(".fpb-w-heading"); if (h) setHeadingLevel(h, v); }), settingsBody.firstChild);
      return true;
    }
    if (type === "list") {
      settingsBody.insertBefore(segmented("Art", [["ul",RIICT_FPB_t("• Aufzählung")],["ol","1. Nummeriert"]],
        function(){ var l = wrap.querySelector(".fpb-w-list"); return l && l.nodeName === "OL" ? "ol" : "ul"; },
        function(v){ checkpoint(); var l = wrap.querySelector(".fpb-w-list"); if (l) setListType(l, v === "ol"); }), settingsBody.firstChild);
      return true;
    }
    if (type === "quote") {
      settingsBody.appendChild(formatToolbarField(wrap.querySelector(".fpb-w-quote"), true));
      settingsBody.appendChild(panelNote(RIICT_FPB_t("Die Quelle unter dem Zitat ist optional und erscheint nur, wenn sie ausgefüllt ist.")));
      return true;
    }
    if (type === "code") {
      settingsBody.appendChild(panelNote(RIICT_FPB_t("Code wird unverändert als Text gespeichert. Tab rückt ein. Enter in einer leeren letzten Zeile beendet den Block.")));
      return true;
    }
    if (type === "table") {
      var t = tableOfWidget(wrap);
      settingsBody.appendChild(actionGrid(RIICT_FPB_t("Zeilen"), [
        [RIICT_FPB_t("Zeile darüber"), function(){ tableAction(wrap, "rowAbove"); }],
        [RIICT_FPB_t("Zeile darunter"), function(){ tableAction(wrap, "rowBelow"); }],
        [RIICT_FPB_t("Zeile löschen"), function(){ tableAction(wrap, "delRow"); }]
      ]));
      settingsBody.appendChild(actionGrid(RIICT_FPB_t("Spalten"), [
        [RIICT_FPB_t("Spalte links"), function(){ tableAction(wrap, "colLeft"); }],
        [RIICT_FPB_t("Spalte rechts"), function(){ tableAction(wrap, "colRight"); }],
        [RIICT_FPB_t("Spalte löschen"), function(){ tableAction(wrap, "delCol"); }]
      ]));
      settingsBody.appendChild(segmented(RIICT_FPB_t("Kopfzeile"), [["on",RIICT_FPB_t("Mit Kopfzeile")],["off","Ohne"]],
        function(){ return t && t.tHead ? "on" : "off"; },
        function(v){ if (t && (v === "on") !== !!t.tHead) tableAction(wrap, "header"); }));
      settingsBody.appendChild(panelNote(RIICT_FPB_t("Tab springt zur nächsten Zelle, in der letzten Zelle entsteht eine neue Zeile. Aus Excel oder Word kopierte Tabellen werden auf die Zellen verteilt.")));
      return true;
    }
    return false;
  }

  function renderExtraStyleTab(wrap){
    var type = wrap.dataset.type;
    if (type === "quote") {
      var bq = wrap.querySelector(".fpb-w-quote");
      settingsBody.appendChild(colorPicker("Linienfarbe", function(){ return rgbToHex(bq.style.borderLeftColor); }, function(v){ bq.style.borderLeftColor = v === "none" ? "" : v; }));
      settingsBody.appendChild(colorPicker("Textfarbe", function(){ return rgbToHex(bq.style.color); }, function(v){ bq.style.color = v; }));
      settingsBody.appendChild(colorPicker("Hintergrundfarbe", function(){ return rgbToHex(wrap.style.backgroundColor); }, function(v){ wrap.style.backgroundColor = v; }));
      return true;
    }
    if (type === "code") {
      var pre = wrap.querySelector(".fpb-w-code");
      settingsBody.appendChild(colorPicker("Hintergrundfarbe", function(){ return rgbToHex(pre.style.backgroundColor); }, function(v){ pre.style.backgroundColor = v; }));
      settingsBody.appendChild(colorPicker("Textfarbe", function(){ return rgbToHex(pre.style.color); }, function(v){ pre.style.color = v; }));
      return true;
    }
    if (type === "table") {
      var t = tableOfWidget(wrap);
      if (!t) return false;
      settingsBody.appendChild(segmented(RIICT_FPB_t("Rahmen"), [["fpb-tbl-lines","Linien"],["fpb-tbl-grid","Gitter"],["fpb-tbl-none","Ohne"]],
        function(){ return t.classList.contains("fpb-tbl-grid") ? "fpb-tbl-grid" : (t.classList.contains("fpb-tbl-none") ? "fpb-tbl-none" : "fpb-tbl-lines"); },
        function(v){ checkpoint(); t.classList.remove("fpb-tbl-lines", "fpb-tbl-grid", "fpb-tbl-none"); t.classList.add(v); }));
      settingsBody.appendChild(segmented(RIICT_FPB_t("Zeilen"), [["plain","Einfarbig"],["striped","Gestreift"]],
        function(){ return t.classList.contains("fpb-tbl-striped") ? "striped" : "plain"; },
        function(v){ checkpoint(); t.classList.toggle("fpb-tbl-striped", v === "striped"); }));
      settingsBody.appendChild(colorPicker(RIICT_FPB_t("Kopfzeile Hintergrund"),
        function(){ var th = t.querySelector("th"); return th ? rgbToHex(th.style.backgroundColor) : ""; },
        function(v){ t.querySelectorAll("th").forEach(function(th){ th.style.backgroundColor = v === "none" ? "" : v; }); }));
      settingsBody.appendChild(colorPicker(RIICT_FPB_t("Kopfzeile Text"),
        function(){ var th = t.querySelector("th"); return th ? rgbToHex(th.style.color) : ""; },
        function(v){ t.querySelectorAll("th").forEach(function(th){ th.style.color = v === "none" ? "" : v; }); }));
      settingsBody.appendChild(rangeField(RIICT_FPB_t("Schriftgröße"), 11, 20, function(){ return parseInt(t.style.fontSize) || 14; }, function(v){ t.style.fontSize = v + "px"; }, "px"));
      return true;
    }
    return false;
  }

  /* ---------- Schrift der Website übernehmen (WYSIWYG) ---------- */
  (function(){
    var host = root.closest(".fpb-field-wrap");
    host = host && host.parentElement;
    if (!host) return;
    var cs = getComputedStyle(host);
    if (!getComputedStyle(root).getPropertyValue("--fpb-content-font").trim() && cs.fontFamily) {
      page.style.setProperty("--fpb-content-font", cs.fontFamily);
    }
  })();

  /* ---------- hydrate widgets already present from saved content ---------- */
  page.classList.add("fpb-content");
  upgradeTextElements(page);
  ensureEditable(page);
  page.querySelectorAll(".fpb-widget").forEach(function(w){ bindWidget(w); });
  checkEmpty();
  histRecord();
  updateHistButtons();

  /* ---------- Schnittstelle für Erweiterungen (Word-Funktionen, Import) ---------- */
  var api = {
    root: root,
    page: page,
    field: fieldEl,
    role: root.getAttribute("data-fpb-role") || "content",
    checkpoint: checkpoint,
    sync: syncFieldNow,
    appendWidget: appendWidget,
    editableFrom: editableFrom,
    editMode: editMode,
    selected: function(){ return selectedEl; },
    select: function(w){ selectWidget(w, { force: true }); },
    refreshSettings: refreshSettings,
    ui: ui,
    bindWidget: bindWidget,
    /** Opens the link input for the current text selection (Ctrl+K). */
    openLink: function(range){
      if (range) setRange(range);
      bubbleRange = null;
      openLinkInput();
    },
    /** Inserts widgets (HTML) after the selected element or at the end. */
    insertHtml: function(html){
      checkpoint();
      var tmp = document.createElement("div");
      tmp.innerHTML = html;
      var ref = (selectedEl && selectedEl.parentNode === page) ? selectedEl : null;
      var added = [];
      Array.prototype.slice.call(tmp.children).forEach(function(n){
        if (ref) { ref.after(n); ref = n; } else page.appendChild(n);
        added.push(n);
      });
      upgradeTextElements(page);
      ensureEditable(page);
      added.forEach(function(w){ if (w.classList.contains("fpb-widget")) bindWidget(w); });
      checkEmpty();
      syncFieldNow();
      histRecord();
      return added;
    },
    /** Replaces the whole content (e.g. after importing a Word document). */
    setHtml: function(html){
      checkpoint();
      deselect();
      page.querySelectorAll(".fpb-widget").forEach(function(w){ w.remove(); });
      var tmp = document.createElement("div");
      tmp.innerHTML = html;
      Array.prototype.slice.call(tmp.children).forEach(function(n){ page.appendChild(n); });
      upgradeTextElements(page);
      ensureEditable(page);
      page.querySelectorAll(".fpb-widget").forEach(function(w){ bindWidget(w); });
      checkEmpty();
      syncFieldNow();
      histRecord();
    }
  };
  root.fpbApi = api;
  (window.RIICT_FPB_extensions || []).forEach(function(ext){
    try { ext(root, api); } catch (err) { if (window.console) console.error(err); }
  });
};

/* Start every editor on the page: <div class="fpb-app" data-fpb-field="…"> */
(function () {
	function initAll() {
		var roots = document.querySelectorAll('.fpb-app[data-fpb-field]');
		Array.prototype.forEach.call(roots, function (root) {
			if (root.getAttribute('data-fpb-initialized') === '1') return;
			var field = document.getElementById(root.getAttribute('data-fpb-field'));
			if (!field) return;
			root.setAttribute('data-fpb-initialized', '1');
			window.RIICT_FPB_init(root, field);
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAll);
	else initAll();
})();
