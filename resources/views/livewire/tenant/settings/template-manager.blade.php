@push('head')
<link rel="stylesheet" href="https://unpkg.com/grapesjs@0.21.7/dist/css/grapes.min.css">
<style>
  /* Our own panels replace GrapesJS's, so the canvas takes the whole centre area
     (GrapesJS otherwise makes it 85% wide and offsets it for its built-in panels). */
  .gjs-cv-canvas { background: #e2e8f0 !important; overflow: auto !important;
                   width: 100% !important; height: 100% !important; top: 0 !important; left: 0 !important; }
  /* GrapesJS scales the page around the canvas centre but pins it to the left edge,
     so a page wider than the canvas spills off the right. Centre it instead. */
  .gjs-frame-wrapper { left: 50% !important; transform: translateX(-50%); }
  .gjs-block-category .gjs-title { background:#f1f5f9!important;color:#334155!important;font-size:11px!important;font-weight:700!important;letter-spacing:.5px!important; }
  .gjs-block { border:1px solid #e2e8f0!important;border-radius:8px!important;padding:10px 8px!important;font-size:11px!important; }
  .gjs-block:hover { border-color:#3b82f6!important;background:#eff6ff!important; }
  .gjs-sm-sector-title { background:#f1f5f9!important;color:#334155!important;font-size:11px!important;font-weight:700!important; }
  .gjs-sm-property { padding:4px 10px!important; }
  .gjs-field { background:#fff!important;border:1px solid #e2e8f0!important;border-radius:6px!important;font-size:12px!important; }
  .gjs-toolbar { background:#1e293b!important; }
  #gjs-undo-btn,#gjs-redo-btn { background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.12);color:#e2e8f0;border-radius:6px;padding:4px 12px;font-size:13px;cursor:pointer; }
  #gjs-undo-btn:hover,#gjs-redo-btn:hover { background:rgba(255,255,255,.18); }
</style>
@endpush

@push('body-scripts')
<script src="https://unpkg.com/grapesjs@0.21.7/dist/grapes.min.js"></script>
<script src="https://unpkg.com/grapesjs-blocks-basic@1.0.2/dist/index.js"></script>
<script>
(function () {
  'use strict';

  /* ── Token CSS injected into GrapesJS canvas iframe ─── */
  var CANVAS_CSS =
    '.doc-token{background:#dbeafe;color:#1e40af;padding:1px 7px;border-radius:4px;'
    + 'font-size:9px;font-weight:700;white-space:nowrap;display:inline;'
    + 'font-family:monospace;border:1px solid #bfdbfe}'
    + 'body{background:#e2e8f0;display:flex;justify-content:center;padding:28px 0;min-height:100%;}'
    + '.doc-page{background:#fff;min-width:794px;max-width:794px;min-height:1000px;'
    + 'box-shadow:0 4px 32px rgba(0,0,0,.14);box-sizing:border-box;}';

  /* ── Helper: wrap a token in a chip span ───────────── */
  function tok(t) { return '<span class="doc-token">{{' + t + '}}</span>'; }

  /* ── Medical blocks ────────────────────────────────── */
  function medicalBlocks() {
    return [
      {
        id: 'branch-header', label: 'Branch Header', category: 'Medical',
        content: '<div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #1e40af;padding-bottom:14px;margin-bottom:20px;">'
          + '<div><div style="font-size:22px;font-weight:700;color:#1e40af;">' + tok('branch_name') + '</div>'
          + '<div style="font-size:10px;color:#555;margin-top:3px;">' + tok('branch_address') + '</div>'
          + '<div style="font-size:10px;color:#555;">Tel: ' + tok('branch_phone') + ' &bull; ' + tok('branch_email') + '</div></div>'
          + '<div style="text-align:right;">'
          + '<div style="font-size:16px;font-weight:700;color:#1e40af;">DOCUMENT TITLE</div>'
          + '<div style="font-size:10px;color:#777;margin-top:4px;">No. ' + tok('document_number') + '</div>'
          + '<div style="font-size:10px;color:#777;">' + tok('date') + '</div></div></div>'
      },
      {
        id: 'patient-bar', label: 'Patient Info Row', category: 'Medical',
        content: '<div style="display:flex;border:1px solid #dde;border-radius:4px;overflow:hidden;margin-bottom:18px;">'
          + '<div style="flex:2;padding:10px 14px;border-right:1px solid #dde;background:#f8f9fb;">'
          + '<div style="font-size:9px;text-transform:uppercase;color:#888;margin-bottom:3px;">Patient</div>'
          + '<div style="font-weight:600;">' + tok('patient_name') + '</div></div>'
          + '<div style="flex:1;padding:10px 14px;border-right:1px solid #dde;background:#f8f9fb;">'
          + '<div style="font-size:9px;text-transform:uppercase;color:#888;margin-bottom:3px;">Patient #</div>'
          + '<div style="font-weight:600;">' + tok('patient_number') + '</div></div>'
          + '<div style="flex:1;padding:10px 14px;border-right:1px solid #dde;background:#f8f9fb;">'
          + '<div style="font-size:9px;text-transform:uppercase;color:#888;margin-bottom:3px;">Date of Birth</div>'
          + '<div style="font-weight:600;">' + tok('patient_dob') + '</div></div>'
          + '<div style="flex:2;padding:10px 14px;background:#f8f9fb;">'
          + '<div style="font-size:9px;text-transform:uppercase;color:#888;margin-bottom:3px;">Physician</div>'
          + '<div style="font-weight:600;">' + tok('doctor_name') + '</div></div></div>'
      },
      {
        id: 'content-area', label: 'Content Area', category: 'Medical',
        content: '<div style="margin-bottom:20px;min-height:120px;padding:12px;border:1px dashed #cbd5e1;border-radius:4px;">'
          + '<div style="font-size:9px;color:#94a3b8;text-transform:uppercase;margin-bottom:6px;">'
          + 'Content (populated at print)</div>' + tok('content') + '</div>'
      },
      {
        id: 'signature-block', label: 'Signature Block', category: 'Medical',
        content: '<div style="margin-top:36px;display:flex;justify-content:flex-end;">'
          + '<div style="width:220px;text-align:center;border-top:1px solid #333;padding-top:6px;">'
          + '<div style="font-size:10px;font-weight:600;">' + tok('doctor_name') + '</div>'
          + '<div style="font-size:9px;color:#666;">Authorised Signature</div>'
          + '<div style="font-size:9px;color:#888;margin-top:2px;">' + tok('date') + '</div></div></div>'
      },
      {
        id: 'dual-signature', label: 'Dual Signature', category: 'Medical',
        content: '<div style="margin-top:36px;display:flex;justify-content:space-between;">'
          + '<div style="width:200px;text-align:center;border-top:1px solid #333;padding-top:6px;">'
          + '<div style="font-size:9px;color:#666;">Authorised Physician</div>'
          + '<div style="font-size:10px;font-weight:600;">' + tok('doctor_name') + '</div></div>'
          + '<div style="width:200px;text-align:center;border-top:1px solid #333;padding-top:6px;">'
          + '<div style="font-size:9px;color:#666;">Date</div>'
          + '<div style="font-size:10px;font-weight:600;">' + tok('date') + '</div></div></div>'
      },
      {
        id: 'doc-footer', label: 'Document Footer', category: 'Medical',
        content: '<div style="margin-top:16px;padding-top:12px;border-top:1px solid #dde;display:flex;justify-content:space-between;font-size:9px;color:#888;">'
          + '<span>' + tok('branch_name') + '</span>'
          + '<span>' + tok('document_number') + ' &mdash; ' + tok('date') + '</span></div>'
      },
      {
        id: 'section-title', label: 'Section Title', category: 'Medical',
        content: '<div style="font-size:10px;text-transform:uppercase;color:#1e40af;letter-spacing:.8px;font-weight:700;margin:18px 0 8px;border-bottom:1px solid #dde;padding-bottom:4px;">Section Title</div>'
      },
      {
        id: 'info-box', label: 'Info Box', category: 'Medical',
        content: '<div style="background:#f8f9fb;border:1px solid #dde;border-radius:4px;padding:14px 16px;margin-bottom:14px;line-height:1.65;">Content here</div>'
      },
      {
        id: 'disclaimer', label: 'Disclaimer Box', category: 'Medical',
        content: '<div style="font-size:8.5px;color:#aaa;font-style:italic;padding:8px 10px;border:1px solid #f1f5f9;border-radius:4px;background:#fafafa;margin-bottom:12px;">'
          + 'This document is confidential and intended solely for the named recipient.</div>'
      },
    ];
  }

  /* ── Style manager sectors ─────────────────────────── */
  function styleSectors() {
    return [
      {
        name: 'Layout', open: true,
        properties: [
          { name: 'Display', property: 'display', type: 'select', options: [{id:'block'},{id:'flex'},{id:'inline'},{id:'inline-block'},{id:'none'}] },
          { name: 'Flex Direction', property: 'flex-direction', type: 'select', options: [{id:'row'},{id:'column'}] },
          { name: 'Justify Content', property: 'justify-content', type: 'select', options: [{id:'flex-start'},{id:'center'},{id:'flex-end'},{id:'space-between'},{id:'space-around'}] },
          { name: 'Align Items', property: 'align-items', type: 'select', options: [{id:'flex-start'},{id:'center'},{id:'flex-end'},{id:'stretch'}] },
          { name: 'Gap', property: 'gap', type: 'integer', units: ['px'] },
          { name: 'Width', property: 'width', type: 'integer', units: ['px','%'] },
          { name: 'Flex', property: 'flex', type: 'integer', units: [''] },
          { name: 'Padding', property: 'padding', type: 'integer', units: ['px'] },
          { name: 'Margin', property: 'margin', type: 'integer', units: ['px'] },
        ],
      },
      {
        name: 'Typography', open: true,
        properties: [
          { name: 'Size', property: 'font-size', type: 'integer', units: ['px','pt'] },
          { name: 'Weight', property: 'font-weight', type: 'select', options: [{id:'400',label:'Normal'},{id:'600',label:'Semi-Bold'},{id:'700',label:'Bold'},{id:'900',label:'Black'}] },
          { name: 'Color', property: 'color', type: 'color' },
          { name: 'Align', property: 'text-align', type: 'radio', options: [{id:'left',label:'Left'},{id:'center',label:'Centre'},{id:'right',label:'Right'}] },
          { name: 'Line Height', property: 'line-height', type: 'integer', units: [''] },
          { name: 'Transform', property: 'text-transform', type: 'select', options: [{id:'none'},{id:'uppercase'},{id:'capitalize'},{id:'lowercase'}] },
          { name: 'Letter Spacing', property: 'letter-spacing', type: 'integer', units: ['px'] },
        ],
      },
      {
        name: 'Decoration', open: false,
        properties: [
          { name: 'Background', property: 'background-color', type: 'color' },
          { name: 'Opacity', property: 'opacity', type: 'slider', min: 0, max: 1, step: 0.01, units: [''] },
          { name: 'Border Radius', property: 'border-radius', type: 'integer', units: ['px'] },
          { name: 'Border Width', property: 'border-width', type: 'integer', units: ['px'] },
          { name: 'Border Style', property: 'border-style', type: 'select', options: [{id:'none'},{id:'solid'},{id:'dashed'},{id:'dotted'}] },
          { name: 'Border Color', property: 'border-color', type: 'color' },
        ],
      },
      {
        name: 'Spacing', open: false,
        properties: ['margin-top','margin-right','margin-bottom','margin-left','padding-top','padding-right','padding-bottom','padding-left'],
      },
    ];
  }

  /* ── Extract CSS from embedded <style> in body_html ── */
  function extractParts(html) {
    var css  = '';
    var body = html || '';
    if (body.trim().indexOf('<style>') === 0) {
      var end = body.indexOf('</style>');
      if (end !== -1) {
        css  = body.substring('<style>'.length, end).trim();
        body = body.substring(end + '</style>'.length).trim();
      }
    }
    return { css: css, body: body };
  }

  /* ── Boot editor ───────────────────────────────────── */
  window.boot = function boot(gjsData, bodyHtml) {
    if (!document.getElementById('gjs')) return;

    if (window._ttGjsEditor) {
      try { window._ttGjsEditor.destroy(); } catch (e) {}
      window._ttGjsEditor = null;
    }

    var pluginRef = (typeof window.gjsBlocksBasic === 'function')
      ? window.gjsBlocksBasic
      : 'gjs-blocks-basic';

    // For plain HTML templates (no gjs_data), pass content in init config so
    // GrapesJS sets it before the canvas iframe loads — avoids all race conditions.
    var parts = extractParts(bodyHtml || '');
    var initComponents = (gjsData && Object.keys(gjsData).length > 0) ? undefined : (parts.body || '<div></div>');
    var initStyle     = (gjsData && Object.keys(gjsData).length > 0) ? undefined : (parts.css || '');

    var editor = grapesjs.init({
      container: '#gjs',
      // GrapesJS defaults to a fixed 900px height, which overrides the container
      // and pushes the bottom of the editor off smaller or zoomed screens.
      height: '100%',
      width: 'auto',
      fromElement: false,
      storageManager: false,
      components: initComponents,
      style: initStyle,
      undoManager: { trackChanges: true },
      panels: { defaults: [] },
      canvas: {},
      // Lay the canvas out at A4 width (794px at 96 dpi) so the page is never squeezed
      // or cut off; the zoom then scales the whole page to fit the screen.
      deviceManager: { devices: [{ id: 'a4', name: 'A4 page', width: '794px' }] },
      blockManager: { appendTo: '#gjs-blocks', blocks: medicalBlocks() },
      styleManager: { appendTo: '#gjs-styles', sectors: styleSectors() },
      layerManager:  { appendTo: '#gjs-layers' },
      plugins: [pluginRef],
      pluginsOpts: {
        'gjs-blocks-basic': { flexGrid: true, addBasicStyle: false, category: 'Basic' },
      },
    });

    // Inject canvas CSS and load gjs_data (if any) once iframe is ready
    // Runs once when the editor and its canvas are ready. ('canvas:frame:load' can
    // fire before a listener is attached, so 'load' is the dependable hook.)
    var ready = false;
    function onReady() {
      if (ready) return;
      ready = true;

      try {
        var canvasDoc = editor.Canvas.getDocument();
        var s = canvasDoc.createElement('style');
        s.textContent = CANVAS_CSS;
        canvasDoc.head.appendChild(s);
      } catch (e) {}

      if (gjsData && Object.keys(gjsData).length > 0) {
        try { editor.loadProjectData(gjsData); } catch (e) {}
      }

      try { editor.setDevice('a4'); } catch (e) {}
      window.gjsFit();
    }
    editor.on('load', onReady);
    editor.on('canvas:frame:load', onReady);

    window._ttGjsEditor = editor;

    // Keep the canvas sized to the window when it is resized or zoomed
    if (!window._ttGjsResizeBound) {
      window._ttGjsResizeBound = true;
      var t;
      window.addEventListener('resize', function () {
        clearTimeout(t);
        t = setTimeout(function () { if (window._ttGjsEditor) { window._ttGjsEditor.refresh(); window.gjsFit(); } }, 150);
      });
    }
  }

  /* boot() is called from Alpine x-init on the editor wrapper div */

  /* ── Public API for Alpine.js ──────────────────────── */
  window.gjsSave   = function () {
    if (!window._ttGjsEditor) return { html: '', css: '', gjsJson: '{}' };
    return {
      html:    window._ttGjsEditor.getHtml(),
      css:     window._ttGjsEditor.getCss(),
      gjsJson: JSON.stringify(window._ttGjsEditor.getProjectData()),
    };
  };
  /* Zoom so the whole page width fits the canvas (never above 100%) */
  window.gjsFit = function () {
    var ed = window._ttGjsEditor;
    var cvEl = document.querySelector('#gjs .gjs-cv-canvas');
    if (!ed || !cvEl) return;
    var fit = Math.floor((cvEl.clientWidth - 40) / 794 * 100 / 5) * 5;
    fit = Math.max(40, Math.min(100, fit || 75));
    ed.Canvas.setZoom(fit);
    var label = document.getElementById('gjs-zoom-label');
    if (label) label.textContent = fit + '%';
  };

  window.gjsUndo   = function () { if (window._ttGjsEditor) window._ttGjsEditor.UndoManager.undo(); };
  window.gjsRedo   = function () { if (window._ttGjsEditor) window._ttGjsEditor.UndoManager.redo(); };
  window.gjsZoom   = function (delta) {
    if (!window._ttGjsEditor) return;
    var current = window._ttGjsEditor.Canvas.getZoom();
    var next    = Math.min(150, Math.max(30, current + delta));
    window._ttGjsEditor.Canvas.setZoom(next);
    var label = document.getElementById('gjs-zoom-label');
    if (label) label.textContent = next + '%';
  };

}());
</script>
@endpush

{{-- ═══════════════════════════════════════════════════════════
     COMPONENT ROOT
════════════════════════════════════════════════════════════ --}}
<div class="flex flex-col h-full min-h-0 bg-slate-100">

  {{-- ═══════════════════════════════════════════════════════
       LIST VIEW
  ════════════════════════════════════════════════════════ --}}
  @if(!$editing)

  <div class="page-topbar">
    <div>
      <h1 class="text-lg font-bold">Document Templates</h1>
      <p class="text-xs mt-0.5 opacity-50">Design and customise the layout for every printed document</p>
    </div>
    <button wire:click="newTemplate"
            class="inline-flex items-center gap-2 bg-sky-500 hover:bg-sky-400 text-white text-sm font-semibold px-4 py-2 rounded-lg transition">
      + New Template
    </button>
  </div>

  @if($successMessage)
    <div class="mx-6 mt-4 rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-2 text-sm text-emerald-800 flex justify-between flex-shrink-0"
         x-data x-init="setTimeout(() => $el.remove(), 3500)">
      {{ $successMessage }}
      <button wire:click="$set('successMessage','')" class="text-xs text-emerald-500">✕</button>
    </div>
  @endif

  @php
    $types = \App\Models\Tenant\DocumentTemplate::TYPES;
    $typeGroups = [
      'Clinical'      => ['prescription', 'lab_report', 'imaging_report', 'referral'],
      'Certificates'  => ['certificate', 'sick_leave', 'fit_to_work'],
      'Billing'       => ['invoice', 'receipt'],
      'Purchasing'    => ['purchase_order'],
    ];
    $grouped = array_merge(...array_values($typeGroups));
    $typeGroups['Other'] = array_values(array_diff(array_keys($types), $grouped));
  @endphp

  <div class="flex-1 min-h-0 flex flex-col lg:flex-row">

    {{-- Document types: dropdown on small screens, list on large --}}
    <div class="lg:hidden px-4 pt-4 flex-shrink-0">
      <label class="block text-xs font-semibold text-slate-500 mb-1">Document type</label>
      <select wire:model.live="activeTypeTab" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
        @foreach($typeGroups as $group => $keys)
          @if($keys)
            <optgroup label="{{ $group }}">
              @foreach($keys as $val)
                <option value="{{ $val }}">{{ $types[$val] }} ({{ $typeCounts[$val] ?? 0 }})</option>
              @endforeach
            </optgroup>
          @endif
        @endforeach
      </select>
    </div>

    <nav class="hidden lg:block w-60 flex-shrink-0 border-r border-slate-200 bg-white overflow-y-auto py-3">
      @foreach($typeGroups as $group => $keys)
        @if($keys)
          <p class="px-4 pt-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ $group }}</p>
          @foreach($keys as $val)
            <button wire:click="$set('activeTypeTab', '{{ $val }}')"
                    class="w-full flex items-center justify-between gap-2 px-4 py-2 text-left text-sm transition
                           {{ $activeTypeTab === $val ? 'bg-blue-50 text-blue-700 font-semibold border-r-2 border-blue-600' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
              <span class="truncate">{{ $types[$val] }}</span>
              <span class="flex items-center gap-1.5 flex-shrink-0">
                @if(!empty($typeDefaults[$val]))<span class="w-1.5 h-1.5 rounded-full bg-emerald-500" title="Has a default template"></span>@endif
                <span class="text-xs tabular-nums {{ $activeTypeTab === $val ? 'text-blue-600' : 'text-slate-400' }}">{{ $typeCounts[$val] ?? 0 }}</span>
              </span>
            </button>
          @endforeach
        @endif
      @endforeach
    </nav>

    {{-- Templates for the selected type --}}
    <div class="flex-1 min-w-0 overflow-y-auto px-4 lg:px-6 py-4">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div>
          <h2 class="text-base font-bold text-slate-800">{{ $types[$activeTypeTab] ?? 'Templates' }} templates</h2>
          <p class="text-xs text-slate-500">{{ $templates->count() }} {{ \Illuminate\Support\Str::plural('template', $templates->count()) }} · the one marked Default is used when printing</p>
        </div>
        <button wire:click="newTemplate"
                class="inline-flex items-center gap-1.5 text-sm font-semibold text-blue-700 bg-white border border-blue-200 hover:bg-blue-50 rounded-lg px-3 py-1.5 transition">
          + New {{ strtolower($types[$activeTypeTab] ?? '') }} template
        </button>
      </div>

      @if($templates->isEmpty())
        <div class="bg-white rounded-2xl border border-dashed border-slate-300 px-6 py-14 text-center">
          <p class="text-sm text-slate-500">No {{ strtolower($types[$activeTypeTab] ?? '') }} templates yet.</p>
          <button wire:click="newTemplate" class="mt-3 text-sm font-semibold text-blue-600 hover:text-blue-800">Create one from the standard layout →</button>
        </div>
      @else
        <div class="grid gap-4 grid-cols-1 md:grid-cols-2 2xl:grid-cols-3">
          @foreach($templates as $tpl)
            <div class="group bg-white rounded-2xl border {{ $tpl->is_default ? 'border-blue-300 ring-1 ring-blue-100' : 'border-slate-200' }} shadow-sm overflow-hidden flex flex-col">
              <button wire:click="editTemplate({{ $tpl->id }})" class="text-left flex-1 flex" title="Edit layout">
                <div class="w-2 flex-shrink-0" style="background:{{ $tpl->primary_color }}"></div>
                <div class="flex-1 min-w-0 p-4">
                  <div class="flex items-start justify-between gap-2">
                    <p class="font-semibold text-slate-800 group-hover:text-blue-700 break-words">{{ $tpl->name }}</p>
                    @if($tpl->is_default)
                      <span class="flex-shrink-0 text-[11px] bg-blue-600 text-white px-2 py-0.5 rounded-full font-semibold">Default</span>
                    @endif
                  </div>
                  <div class="mt-2 flex flex-wrap gap-1.5 text-[11px]">
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600">{{ $tpl->branch?->name ?? 'All branches' }}</span>
                    <span class="px-2 py-0.5 rounded {{ $tpl->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $tpl->is_active ? 'Active' : 'Inactive' }}</span>
                    <span class="px-2 py-0.5 rounded {{ is_null($tpl->created_by) ? 'bg-amber-50 text-amber-700' : 'bg-violet-50 text-violet-700' }}">{{ is_null($tpl->created_by) ? 'Built-in' : 'Customised' }}</span>
                    @unless($tpl->body_html)<span class="px-2 py-0.5 rounded bg-slate-100 text-slate-400">No layout</span>@endunless
                  </div>
                  <p class="mt-2 text-xs text-slate-400">{{ $tpl->page_size }} {{ $tpl->orientation }} · updated {{ $tpl->updated_at?->format('d M Y') ?? '—' }}</p>
                </div>
              </button>
              <div class="flex items-center justify-between border-t border-slate-100 px-4 py-2 bg-slate-50/60">
                <button wire:click="editTemplate({{ $tpl->id }})" class="text-xs font-semibold text-blue-600 hover:text-blue-800">Edit layout</button>
                <button wire:click="deleteTemplate({{ $tpl->id }})"
                        wire:confirm="Delete this template? This cannot be undone."
                        class="text-xs text-red-500 hover:text-red-700">Delete</button>
              </div>
            </div>
          @endforeach
        </div>
      @endif

      <div class="mt-5 bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-xs text-blue-700">
        <strong>How it works:</strong> The default template for each type is used automatically when that document is generated.
        A branch-specific default overrides the global default. Editing a built-in template saves a customised copy that becomes the default.
      </div>
    </div>
  </div>
  @endif


  {{-- ═══════════════════════════════════════════════════════
       EDITOR VIEW
  ════════════════════════════════════════════════════════ --}}
  @if($editing)
  <div
    class="flex flex-col flex-1 min-h-0"
    x-data="{
      fs: false,
      init() {
        const bodyHtml = @js($bodyHtml);
        const gjsData  = @js($gjsData ? json_decode($gjsData, true) : null);
        this.$nextTick(() => setTimeout(() => window.boot(gjsData, bodyHtml), 80));
        this.$watch('fs', () => setTimeout(() => { if (window._ttGjsEditor) { window._ttGjsEditor.refresh(); window.gjsFit(); } }, 80));
      },
      async doSave() {
        if (!window._ttGjsEditor) { return; }
        const r = window.gjsSave();
        await $wire.saveWithBody(r.html, r.css, r.gjsJson);
      }
    }"
    :class="fs ? 'fixed inset-0 z-50 bg-white' : ''"
  >

    {{-- System default notice --}}
    @if($isSystemTemplate)
    <div class="flex-shrink-0 bg-amber-50 border-b border-amber-200 px-4 py-2 text-xs text-amber-800 flex items-center gap-2">
      <svg class="w-4 h-4 text-amber-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      <span>You are editing a system default. Saving creates a <strong>Custom</strong> copy that becomes the default and is used from then on. The original stays in the list, so you can make it the default again.</span>
    </div>
    @endif

    {{-- Top toolbar --}}
    <div class="flex-shrink-0 bg-slate-900 text-white px-3 py-2 flex items-center gap-2 flex-wrap">

      <button id="gjs-undo-btn" onclick="window.gjsUndo()" title="Undo" class="text-sm">↩</button>
      <button id="gjs-redo-btn" onclick="window.gjsRedo()" title="Redo" class="text-sm">↪</button>

      <div class="w-px h-5 bg-slate-700 mx-1"></div>

      {{-- Fullscreen toggle --}}
      <button @click="fs = !fs" :title="fs ? 'Exit fullscreen' : 'Fullscreen'"
              class="text-slate-300 hover:text-white px-1" style="font-size:15px; line-height:1;">
        <span x-text="fs ? '✕' : '⛶'"></span>
      </button>

      <div class="w-px h-5 bg-slate-700 mx-1"></div>

      {{-- Zoom --}}
      <button onclick="window.gjsZoom(-10)" title="Zoom out"
              class="text-slate-300 hover:text-white text-sm font-bold leading-none px-1">−</button>
      <span id="gjs-zoom-label" class="text-xs text-slate-400 w-10 text-center">100%</span>
      <button onclick="window.gjsZoom(10)" title="Zoom in"
              class="text-slate-300 hover:text-white text-sm font-bold leading-none px-1">+</button>
      <button onclick="window.gjsFit()" title="Fit the page to the screen"
              class="text-xs text-slate-300 hover:text-white border border-slate-700 rounded px-1.5 py-0.5">Fit</button>

      <div class="w-px h-5 bg-slate-700 mx-1"></div>

      {{-- Name --}}
      <span class="text-xs text-slate-400">Name</span>
      <input wire:model="name" type="text" placeholder="Template name"
             class="bg-slate-800 border border-slate-700 text-white text-xs rounded-lg px-3 py-1.5 w-44 focus:border-blue-500 focus:outline-none" />

      {{-- Type --}}
      <span class="text-xs text-slate-400">Type</span>
      <select wire:model="type"
              class="bg-slate-800 border border-slate-700 text-white text-xs rounded-lg px-2 py-1.5 focus:outline-none">
        @foreach(\App\Models\Tenant\DocumentTemplate::TYPES as $val => $lbl)
          <option value="{{ $val }}">{{ $lbl }}</option>
        @endforeach
      </select>

      {{-- Branch --}}
      <span class="text-xs text-slate-400">Branch</span>
      <select wire:model="branchId"
              class="bg-slate-800 border border-slate-700 text-white text-xs rounded-lg px-2 py-1.5 focus:outline-none">
        <option value="">All Branches</option>
        @foreach($branches as $b)
          <option value="{{ $b->id }}">{{ $b->name }}</option>
        @endforeach
      </select>

      {{-- Page --}}
      <span class="text-xs text-slate-400">Page</span>
      <select wire:model="pageSize"
              class="bg-slate-800 border border-slate-700 text-white text-xs rounded-lg px-2 py-1.5 focus:outline-none">
        <option value="A4">A4</option>
        <option value="Letter">Letter</option>
        <option value="Legal">Legal</option>
        <option value="A5">A5</option>
      </select>
      <select wire:model="orientation"
              class="bg-slate-800 border border-slate-700 text-white text-xs rounded-lg px-2 py-1.5 focus:outline-none">
        <option value="portrait">Portrait</option>
        <option value="landscape">Landscape</option>
      </select>

      {{-- Colour --}}
      <span class="text-xs text-slate-400">Colour</span>
      <input type="color" wire:model="primaryColor"
             class="h-7 w-9 rounded border border-slate-700 cursor-pointer p-0.5 bg-transparent" />

      {{-- Flags --}}
      <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer ml-1">
        <input type="checkbox" wire:model="isDefault" class="rounded accent-blue-500" />
        Default
      </label>
      <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
        <input type="checkbox" wire:model="isActive" class="rounded accent-blue-500" />
        Active
      </label>
      <label class="flex items-center gap-1.5 text-xs text-slate-300 cursor-pointer">
        <input type="checkbox" wire:model="watermarkEnabled" class="rounded accent-blue-500" />
        Watermark
      </label>
      @if($watermarkEnabled)
        <input wire:model="watermarkText" type="text" placeholder="Watermark text"
               class="bg-slate-800 border border-slate-700 text-white text-xs rounded-lg px-2 py-1.5 w-28 focus:border-blue-500 focus:outline-none" />
      @endif

      <div class="ml-auto flex gap-2">
        <button wire:click="cancelEdit"
                class="text-xs font-semibold text-slate-400 hover:text-white px-3 py-1.5 rounded-lg border border-slate-700 transition">
          Cancel
        </button>
        <button @click="doSave()"
                wire:loading.attr="disabled"
                wire:target="saveWithBody"
                class="text-xs font-semibold bg-blue-600 hover:bg-blue-500 text-white px-4 py-1.5 rounded-lg shadow transition disabled:opacity-60">
          <span wire:loading.remove wire:target="saveWithBody">Save Template</span>
          <span wire:loading wire:target="saveWithBody">Saving…</span>
        </button>
      </div>
    </div>

    {{-- Editor body: blocks | canvas | styles/layers/tokens --}}
    <div class="flex flex-1 min-h-0">

      {{-- Left — Blocks --}}
      <div class="w-48 flex-shrink-0 min-h-0 bg-white border-r border-slate-200 flex flex-col overflow-hidden">
        <div class="text-xs font-bold text-slate-500 uppercase tracking-wide px-3 py-2 border-b border-slate-100 flex-shrink-0">
          Blocks
        </div>
        <div id="gjs-blocks" class="flex-1 min-h-0 overflow-y-auto"></div>
      </div>

      {{-- Centre — Canvas (wire:ignore protects GrapesJS from Livewire morphing) --}}
      <div wire:ignore class="flex-1 min-w-0 min-h-0 overflow-hidden">
        <div id="gjs" style="height:100%;width:100%;"></div>
      </div>

      {{-- Right — Styles / Layers / Tokens --}}
      <div class="w-64 flex-shrink-0 min-h-0 bg-white border-l border-slate-200 flex flex-col overflow-hidden"
           x-data="{ panel: 'styles' }">

        {{-- Tab switcher --}}
        <div class="flex border-b border-slate-100 flex-shrink-0">
          <button @click="panel='styles'"
                  :class="panel==='styles' ? 'border-b-2 border-blue-600 text-blue-700 bg-blue-50' : 'text-slate-400 hover:text-slate-700'"
                  class="flex-1 py-2 text-xs font-semibold transition">Styles</button>
          <button @click="panel='layers'"
                  :class="panel==='layers' ? 'border-b-2 border-blue-600 text-blue-700 bg-blue-50' : 'text-slate-400 hover:text-slate-700'"
                  class="flex-1 py-2 text-xs font-semibold transition">Layers</button>
          <button @click="panel='tokens'"
                  :class="panel==='tokens' ? 'border-b-2 border-blue-600 text-blue-700 bg-blue-50' : 'text-slate-400 hover:text-slate-700'"
                  class="flex-1 py-2 text-xs font-semibold transition">Tokens</button>
        </div>

        {{-- Panels (all stay in DOM so GrapesJS can populate them) --}}
        <div x-show="panel==='styles'" class="flex-1 min-h-0 overflow-y-auto">
          <div id="gjs-styles"></div>
        </div>

        <div x-show="panel==='layers'" class="flex-1 min-h-0 overflow-y-auto">
          <div id="gjs-layers"></div>
        </div>

        <div x-show="panel==='tokens'" class="flex-1 min-h-0 overflow-y-auto p-3 space-y-1.5">
          <p class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-2">Available Tokens</p>
          <p class="text-xs text-slate-400 mb-3">Type these into any text block. They are replaced with real values at print time.</p>
          @foreach(\App\Models\Tenant\DocumentTemplate::tokensFor($type) as $token => $desc)
          <div class="flex items-start gap-2 py-1.5 border-b border-slate-50">
            <code class="text-xs bg-blue-50 text-blue-700 px-1.5 py-0.5 rounded border border-blue-200 font-mono whitespace-nowrap flex-shrink-0">
              &#123;&#123;{{ $token }}&#125;&#125;
            </code>
            <span class="text-xs text-slate-500">{{ $desc }}</span>
          </div>
          @endforeach
        </div>

      </div>
    </div>

  </div>
  @endif

</div>
