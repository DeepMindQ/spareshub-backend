/* guard.js — brand/model dropdown safety net.
   Why: the vehicle selector uses a custom combobox (views.js cbxBox + app.js
   "cbx-open"). If app.js or styles-x.css is stale/cached/failed (e.g. after a
   deploy, or a flaky connection), the combobox stops responding and the brand
   dropdown looks dead. This guard detects that and swaps in native <select>
   controls that work with zero dependencies — in every browser.
   Loaded last; a no-op when the combobox is healthy. */
"use strict";
(function () {
  var patched = false;

  function cbxHealthy() {
    try {
      if (typeof ACT === "undefined" || typeof ACT["cbx-open"] !== "function") return false;
      if (typeof DB === "undefined" || !DB.carDB) return false;
      var pop = document.querySelector(".cbx-pop");
      if (pop) {
        var pos = window.getComputedStyle(pop).position;
        if (pos !== "absolute" && pos !== "fixed") return false; /* styles-x.css missing/stale */
      }
      return true;
    } catch (e) { return false; }
  }

  /* direct handler for fallback selects — uses only core.js globals (S, save,
     render), so it works even if app.js failed to load/parse */
  window.shNativePick = function (key, v) {
    try {
      if (key === "brand") S.fitDraft = { brand: v, model: "", year: "", fuel: "" };
      else if (key === "model") S.fitDraft = Object.assign(S.fitDraft || {}, { model: v, year: "", fuel: "" });
      save(); render();
    } catch (e) { /* absolute last resort: go to search */ try { location.hash = "#/search?fit=1"; } catch (e2) {} }
  };

  function optHtml(v, sel) { return '<option value="' + esc(v) + '"' + (sel ? " selected" : "") + ">" + esc(v) + "</option>"; }

  function nativeControl(key, val, opts, disabled) {
    var lbl = (typeof t === "function" ? t("sel_" + key) : key);
    var h = '<select onchange="shNativePick(\'' + key + '\', this.value)"' + (disabled ? " disabled" : "") + '>'
      + '<option value="">' + esc(lbl) + "</option>"
      + opts.map(function (v) { return optHtml(v, v === val); }).join("")
      + "</select>"
      + '<svg viewBox="0 0 24 24" class="ic ic-14"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    return h;
  }

  function engageFallback() {
    if (typeof DB === "undefined" || !DB.carDB) return;
    var d = (typeof S !== "undefined" && S.fitDraft) || {};
    var boxes = document.querySelectorAll(".cbx[data-cbx]");
    if (!boxes.length) return;
    boxes.forEach(function (box) {
      var key = box.getAttribute("data-cbx");
      var opts, val, dis = false;
      if (key === "brand") { opts = Object.keys(DB.carDB); val = d.brand || ""; }
      else { opts = (d.brand && DB.carDB[d.brand]) ? DB.carDB[d.brand].map(function (m) { return m.m; }) : []; val = d.model || ""; dis = !d.brand; }
      var span = document.createElement("span");
      span.innerHTML = nativeControl(key, val, opts, dis);
      var parent = box.parentElement;
      if (!parent) return;
      while (span.firstElementChild) parent.insertBefore(span.firstElementChild, box);
      box.remove();
    });
    patched = true;
  }

  function check() {
    patched = false;
    if (!cbxHealthy()) engageFallback();
  }

  /* run after app.js boot render (scripts are at end of <body>) */
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", function () { setTimeout(check, 0); });
  else setTimeout(check, 0);
  /* re-check after every view render (vsel re-renders each view) */
  document.addEventListener("view:rendered", function () { setTimeout(check, 0); });

  /* manual/test hook */
  window.SH_GUARD_FORCE = engageFallback;
})();
