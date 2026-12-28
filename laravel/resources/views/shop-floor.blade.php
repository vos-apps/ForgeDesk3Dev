<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="color-scheme" content="light dark">
  <title>Shop Floor — ForgeDesk</title>
  {{-- Apply the persisted/OS theme before first paint to avoid a flash of light. --}}
  <script src="{{ asset('assets/tabler/js/tabler-theme.min.js') }}"></script>
  <link href="{{ asset('assets/tabler/css/tabler.min.css') }}" rel="stylesheet">
  {{-- Colour fallbacks for Safari before 15.4 (older iPads); newer browsers skip it. --}}
  <link href="{{ asset('assets/tabler/css/tabler-compat.css') }}" rel="stylesheet">
  <link href="{{ asset('assets/tabler/css/tabler-themes.min.css') }}" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.49.0/dist/tabler-icons.min.css" rel="stylesheet">
  <style>
    body { background: var(--tblr-bg-surface); color: var(--tblr-body-color); font-size: 16px; -webkit-tap-highlight-color: transparent; overflow-x: clip; }

    /* ── Header ── */
    .sf-header {
      position: sticky; top: 0; z-index: 100;
      background: var(--tblr-bg-surface);
      border-bottom: 1px solid var(--tblr-border-color);
      padding: .55rem 1rem;
      display: flex; align-items: center; gap: .75rem;
    }
    .sf-logo { font-weight: 700; font-size: 1.05rem; letter-spacing: .03em; white-space: nowrap; }
    .sf-logo .accent { color: var(--tblr-primary); }
    .sf-logo .sub { font-weight: 400; color: var(--tblr-secondary); font-size: .88rem; margin-left: .3rem; }

    /* ── Filter bar — sticky directly below header ── */
    .sf-filters {
      position: sticky; top: 0; z-index: 90;   /* JS sets real top after measuring header */
      padding: .45rem 1rem;
      display: flex; align-items: center; gap: .4rem; flex-wrap: wrap;
      border-bottom: 1px solid var(--tblr-border-color);
      background: var(--tblr-bg-surface-secondary);
    }
    .sf-filter-label { font-size: .8rem; color: var(--tblr-secondary); white-space: nowrap; }
    .sf-theme-toggle {
      border: 1px solid var(--tblr-border-color); background: transparent;
      color: var(--tblr-body-color); border-radius: var(--tblr-border-radius-lg);
      width: 2.1rem; height: 2.1rem; display: inline-flex;
      align-items: center; justify-content: center; cursor: pointer; font-size: 1.1rem;
    }

    /* ── Pills ── */
    .pill {
      padding: .3rem .8rem; border-radius: var(--tblr-border-radius-pill);
      border: 1.5px solid var(--tblr-border-color);
      background: transparent; font-size: .85rem; cursor: pointer; white-space: nowrap;
      color: var(--tblr-body-color);
      transition: background .1s, border-color .1s, color .1s;
    }
    .pill.active { background: var(--tblr-primary); border-color: var(--tblr-primary); color: var(--tblr-primary-fg); }

    .pill { min-height: 2.5rem; }   /* comfortable touch target */
    .sf-search {
      border: 1.5px solid var(--tblr-border-color); border-radius: var(--tblr-border-radius-pill);
      background: var(--tblr-bg-surface); color: var(--tblr-body-color);
      padding: .3rem .9rem; min-height: 2.5rem; width: 12rem; font-size: .9rem; outline: none;
    }
    .sf-search:focus { border-color: var(--tblr-primary); }
    .wo-due { font-size: .78rem; color: var(--tblr-secondary); }
    .wo-due.late { color: var(--tblr-danger); font-weight: 600; }
    #sf-summary .sf-chip { margin-left: .25rem; }

    /* ── WO table ── */
    .sf-table { width: 100%; border-collapse: collapse; }
    .sf-table th {
      font-size: .74rem; text-transform: uppercase; letter-spacing: .06em;
      color: var(--tblr-secondary); font-weight: 600;
      padding: .45rem .9rem;
      border-bottom: 2px solid var(--tblr-border-color);
      background: var(--tblr-bg-surface);
    }

    /* ── WO summary row ── */
    .wo-row {
      cursor: pointer;
      transition: background .1s;
    }
    .wo-row:hover { background: var(--tblr-active-bg, transparent); }
    .wo-row td {
      padding: .75rem .9rem;
      border-bottom: 1px solid var(--tblr-border-color);
      vertical-align: middle;
    }
    .wo-row.expanded td { border-bottom: none; }
    .wo-chevron {
      transition: transform .18s;
      color: var(--tblr-secondary);
    }
    .wo-row.expanded .wo-chevron { transform: rotate(90deg); }

    /* ── Progress by step ── */
    .sf-steps { display: flex; flex-wrap: wrap; gap: .3rem; }
    .sf-steps .sf-chip { font-size: .85rem; font-weight: 500; }
    .sf-steps .sf-chip b { font-weight: 700; font-variant-numeric: tabular-nums; }

    /* ── Connection problem / undo ── */
    .sf-error {
      flex: 0 0 100%; align-items: center; gap: .75rem;
      padding: .4rem .75rem; border-radius: var(--tblr-border-radius);
      background: var(--tblr-danger); color: var(--tblr-danger-fg); font-weight: 600;
    }
    .sf-undo {
      position: fixed; left: 50%; bottom: 1.25rem; transform: translateX(-50%); z-index: 4500;
      align-items: center; gap: 1rem; max-width: 92vw;
      padding: .6rem .6rem .6rem 1.1rem; border-radius: var(--tblr-border-radius-lg);
      background: var(--tblr-body-color); color: var(--tblr-bg-surface);
      box-shadow: 0 8px 28px rgba(0,0,0,.35); font-weight: 500;
    }
    .sf-undo .btn { min-height: 2.75rem; }

    /* ── Packet viewer (the printed door / frame sheet, with the inspection sign-off live) ── */
    .sf-packet { position: fixed; inset: 0; z-index: 3000; background: var(--tblr-bg-surface-secondary); flex-direction: column; }
    .sf-packet-bar, .sf-packet-foot {
      display: flex; align-items: center; gap: .75rem; padding: .55rem 1rem;
      background: var(--tblr-bg-surface); border-color: var(--tblr-border-color);
    }
    .sf-packet-bar { border-bottom: 1px solid var(--tblr-border-color); }
    .sf-packet-foot { border-top: 1px solid var(--tblr-border-color); flex-wrap: wrap; }
    .sf-packet-bar .btn, .sf-packet-foot .btn { min-height: 2.75rem; }
    .sf-packet-body { flex: 1; overflow-y: auto; padding: 1rem; -webkit-overflow-scrolling: touch; }
    .sf-packet-body .xpage { max-width: 900px; margin: 0 auto; }
    /* Inside the (always white) sheet, so fixed paper colours rather than theme tokens. */
    .sf-qc-btn { position: relative; }
    .sf-qc-btn .badge { position: absolute; top: -6px; right: -8px; }
    .sf-qc-chip { display: inline-block; font-size: .68rem; font-weight: 700; padding: .05rem .4rem; border-radius: 4px; background: #fde68a; color: #7c2d12; }
    .sf-qc-chip.fail { background: #fecaca; color: #7f1d1d; }
    /* Admin-only QC step at the end of a picked line */
    .stage-btn.sf-qc-step { --sf-c: var(--tblr-orange); border-style: dashed; }
    .stage-btn.sf-qc-step.failed { --sf-c: var(--tblr-red); }
    .sf-qc-list .item { display: flex; gap: .75rem; align-items: center; padding: .75rem; border: 1px solid var(--tblr-border-color); border-radius: 8px; margin-bottom: .5rem; background: var(--tblr-bg-surface); }
    .ins-row td { vertical-align: middle !important; }
    .ins-row.fail td { background: #fdecee; }
    .ins-btns { display: inline-flex; gap: .35rem; }
    .ins-btn {
      min-width: 4.2rem; min-height: 2.75rem; border: 2px solid #9a9a9a; background: #fff; color: #111;
      border-radius: 6px; font-weight: 700; font-size: 14px; cursor: pointer;
    }
    .ins-btn.pass.on { background: #1a7f37; border-color: #1a7f37; color: #fff; }
    .ins-btn.fail.on { background: #b00020; border-color: #b00020; color: #fff; }
    .ins-btn.na.on   { background: #555;    border-color: #555;    color: #fff; }
    .ins-btn:disabled { cursor: default; opacity: .75; }
    .ins-btn:disabled:not(.on) { opacity: .35; }
    .ins-who { font-size: 11px; color: #555; margin-top: 2px; }
    .ins-note { width: 100%; margin-top: 4px; font-size: 14px; padding: 6px 8px; border: 1.5px solid #b00020; border-radius: 6px; background: #fff; color: #111; }
    .stage-btn .sins { font-size: .7rem; font-weight: 600; }

    /* ── Expanded detail panel ── */
    .wo-detail-row { display: none; }
    .wo-detail-row.open { display: table-row; }
    .wo-detail-cell {
      padding: 0 0 .5rem 2.5rem !important;
      border-bottom: 2px solid var(--tblr-border-color);
      background: var(--tblr-bg-surface-secondary);
    }

    /* ── Elevation block ── */
    .elev-block {
      padding: .55rem .75rem .55rem 0;
      display: flex; align-items: flex-start; gap: .75rem; flex-wrap: wrap;
      border-bottom: 1px solid var(--tblr-border-color);
    }
    .elev-block:last-child { border-bottom: none; }
    .elev-meta { min-width: 150px; padding-top: .15rem; }
    .elev-tag { font-weight: 700; font-size: .95rem; }
    .elev-stages { flex: 1 1 200px; display: flex; gap: .4rem; flex-wrap: wrap; align-items: center; padding-top: .1rem; }

    /* ── Stage buttons (big tap targets) ── */
    .stage-btn {
      display: inline-flex; flex-direction: column; align-items: center;
      padding: .4rem .7rem; border-radius: var(--tblr-border-radius-lg); border: none;
      cursor: pointer; min-width: 88px;
      transition: filter .1s, transform .07s;
      line-height: 1.3;
      -webkit-touch-callout: none; -webkit-user-select: none; user-select: none;
      touch-action: manipulation;
    }
    .stage-btn.pressing { filter: brightness(.9); transform: scale(.97); }
    .stage-btn:active { transform: scale(.94); filter: brightness(.88); }
    .stage-btn .sname { font-size: .8rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
    .stage-btn .sstatus { font-size: .95rem; font-weight: 700; }
    /* Status colours come from Tabler tokens (one --sf-c per status), so they follow
       light/dark mode and the user's theme without per-mode hex pairs. */
    .stage-btn, .sf-chip {
      --sf-c: var(--tblr-secondary);
      background: color-mix(in oklab, var(--sf-c) 18%, transparent);
      color: color-mix(in oklab, var(--sf-c) 68%, var(--tblr-body-color));
    }
    .stage-btn.pending,      .sf-chip.pending      { --sf-c: var(--tblr-secondary); }
    .stage-btn.in_progress,  .sf-chip.in_progress  { --sf-c: var(--tblr-yellow); }
    .stage-btn.complete,     .sf-chip.complete     { --sf-c: var(--tblr-green); }
    .stage-btn.blocked,      .sf-chip.blocked      { --sf-c: var(--tblr-red); }
    .stage-btn.not_required, .sf-chip.not_required { --sf-c: var(--tblr-blue); }
    .stage-btn.on_hold,      .sf-chip.on_hold      { --sf-c: var(--tblr-orange); }
    /* Safari before 16.2 (older iPads) has no color-mix(): tint with the status colour's rgb channels instead. */
    @supports not (color: color-mix(in oklab, red 50%, blue)) {
      .stage-btn, .sf-chip { background: rgba(var(--sf-rgb, var(--tblr-secondary-rgb)), .18); color: var(--tblr-body-color); }
      .stage-btn.pending,      .sf-chip.pending      { --sf-rgb: var(--tblr-secondary-rgb); }
      .stage-btn.in_progress,  .sf-chip.in_progress  { --sf-rgb: var(--tblr-yellow-rgb); }
      .stage-btn.complete,     .sf-chip.complete     { --sf-rgb: var(--tblr-green-rgb); }
      .stage-btn.blocked,      .sf-chip.blocked      { --sf-rgb: var(--tblr-red-rgb); }
      .stage-btn.not_required, .sf-chip.not_required { --sf-rgb: var(--tblr-blue-rgb); }
      .stage-btn.on_hold,      .sf-chip.on_hold      { --sf-rgb: var(--tblr-orange-rgb); }
    }
    .stage-btn.on_hold { border: 2px dashed var(--sf-c); }

    /* ── Status summary chips ── */
    .sf-chip {
      font-size: .78rem; padding: .15rem .45rem; border-radius: var(--tblr-border-radius-sm);
      font-weight: 600; white-space: nowrap;
    }
    /* ── locked stages ── */
    .stage-btn.locked { opacity: .5; }
    .stage-btn.locked:active { transform: none; filter: none; }

    /* ── PIN overlay ── */
    .sf-pin-overlay {
      position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 9999;
      background: rgba(0,0,0,.55); backdrop-filter: blur(3px);
      display: flex; align-items: center; justify-content: center;
    }
    .sf-pin-card {
      background: var(--tblr-bg-surface);
      border: 1px solid var(--tblr-border-color);
      border-radius: var(--tblr-border-radius-lg); padding: 2rem 2.5rem;
      width: min(380px, 90vw); text-align: center;
      box-shadow: 0 12px 40px rgba(0,0,0,.5);
    }
    .sf-pin-card h3 { margin-bottom: 1.25rem; font-size: 1.2rem; }
    .sf-pin-input {
      width: 100%; font-size: 1.5rem; letter-spacing: .3em; text-align: center;
      border: 2px solid var(--tblr-border-color); border-radius: var(--tblr-border-radius-lg);
      padding: .6rem 1rem; background: var(--tblr-bg-surface);
      color: var(--tblr-body-color); outline: none; margin-bottom: 1rem;
    }
    .sf-pin-input:focus { border-color: var(--tblr-primary); }
    .sf-pin-error { color: var(--tblr-danger); font-size: .85rem; min-height: 1.2em; margin-top: .5rem; }

    /* ── Shared prompt overlay ── */
    .sf-prompt {
      position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 4000;
      background: rgba(0,0,0,.5);
      align-items: center; justify-content: center;
    }
    .sf-prompt-card {
      background: var(--tblr-bg-surface);
      border: 1px solid var(--tblr-border-color);
      border-radius: var(--tblr-border-radius-lg); padding: 2rem; width: min(380px, 90vw);
      box-shadow: 0 12px 40px rgba(0,0,0,.5); text-align: center;
    }

    /* ── Misc ── */
    .sf-loading { text-align: center; padding: 5rem; }
    .sf-empty   { text-align: center; padding: 4rem; color: var(--tblr-secondary); }
    @media (max-width: 600px) {
      .hide-sm { display: none !important; }
    }
  </style>
  @include('partials.fab-status-styles')
</head>
<body>
<script src="{{ asset('js/fab-shared.js') }}"></script>

<!-- ── PIN login overlay ── -->
<div class="sf-pin-overlay" id="sf-pin-overlay">
  <div class="sf-pin-card">
    <h3>Shop Floor Login</h3>
    <input class="sf-pin-input" type="password" id="sf-pin-input" inputmode="numeric"
      maxlength="8" placeholder="••••" autocomplete="off"
      onkeydown="if(event.key==='Enter')pinLogin()">
    <button class="btn btn-primary w-100" onclick="pinLogin()">Login</button>
    <div class="sf-pin-error" id="sf-pin-error"></div>
  </div>
</div>

<!-- ── Elevation complete prompt ── -->
<div id="sf-elev-complete-prompt" class="sf-prompt" style="display:none">
  <div class="sf-prompt-card">
    <div style="font-size:2.5rem;margin-bottom:.75rem">✅</div>
    <h4 style="margin-bottom:.5rem">All stages done!</h4>
    <p style="color:var(--tblr-secondary);margin-bottom:1.5rem">
      Mark <strong id="sf-elev-cp-tag"></strong> as complete?
      <br><small id="sf-elev-cp-user" style="font-size:.8rem"></small>
    </p>
    <div class="d-flex gap-2 justify-content-center">
      <button class="btn btn-ghost-secondary" onclick="sfDismissElevComplete()">Not Yet</button>
      <button class="btn btn-success" onclick="sfConfirmElevComplete()">Mark Complete</button>
    </div>
  </div>
</div>

<!-- ── Elevation reopen prompt ── -->
<div id="sf-elev-reopen-prompt" class="sf-prompt" style="display:none">
  <div class="sf-prompt-card">
    <div style="font-size:2.5rem;margin-bottom:.75rem">⚠️</div>
    <h4 style="margin-bottom:.5rem">Elevation is complete</h4>
    <p style="color:var(--tblr-secondary);margin-bottom:1.5rem">
      <strong id="sf-elev-rp-tag"></strong> is already marked complete.<br>Do you want to reopen it?
    </p>
    <div class="d-flex gap-2 justify-content-center">
      <button class="btn btn-ghost-secondary" onclick="sfDismissElevReopen()">Cancel</button>
      <button class="btn btn-warning" onclick="sfConfirmElevReopen()">Yes, Reopen</button>
    </div>
  </div>
</div>

<!-- ── On-hold stage prompt ── -->
<div id="sf-hold-prompt" class="sf-prompt" style="display:none">
  <div class="sf-prompt-card">
    <div style="font-size:2.5rem;margin-bottom:.75rem">🚧</div>
    <h4 style="margin-bottom:.5rem">Stage is on hold</h4>
    <p style="color:var(--tblr-secondary);margin-bottom:1.5rem">
      <strong id="sf-hold-name"></strong> was put on hold by the office.<br>Take it off hold and start work?
    </p>
    <div class="d-flex gap-2 justify-content-center">
      <button class="btn btn-ghost-secondary" onclick="sfDismissHold()">Cancel</button>
      <button class="btn btn-warning" onclick="sfConfirmHold()">Yes, Take Off Hold</button>
    </div>
  </div>
</div>

<!-- ── Stage press-and-hold menu ── -->
<div id="sf-stage-menu" class="sf-prompt" style="display:none">
  <div class="sf-prompt-card">
    <div id="sf-sm-title" style="font-weight:700;font-size:1.1rem"></div>
    <div id="sf-sm-sub" class="text-secondary" style="font-size:.9rem;margin-bottom:1.25rem"></div>
    <div class="d-grid gap-2" id="sf-sm-actions"></div>
    <button class="btn btn-ghost-secondary w-100 mt-2" onclick="sfCloseStageMenu()">Cancel</button>
  </div>
</div>

<!-- ── Packet viewer ── -->
<div id="sf-packet" class="sf-packet" style="display:none">
  <div class="sf-packet-bar">
    <div>
      <div id="sf-packet-title" style="font-weight:700;font-size:1.1rem"></div>
      <div id="sf-packet-sub" class="text-secondary small"></div>
    </div>
    <button class="btn ms-auto" onclick="sfClosePacket()"><i class="ti ti-x me-1"></i>Close</button>
  </div>
  <div id="sf-packet-body" class="sf-packet-body"></div>
  <div id="sf-packet-foot" class="sf-packet-foot"></div>
</div>

<!-- ── QC / first article inspections ── -->
<div id="sf-qc" class="sf-packet" style="display:none">
  <div class="sf-packet-bar">
    <div>
      <div id="sf-qc-title" style="font-weight:700;font-size:1.1rem">Inspections due</div>
      <div id="sf-qc-sub" class="text-secondary small"></div>
    </div>
    <button class="btn ms-auto" onclick="sfCloseQc()"><i class="ti ti-x me-1"></i>Close</button>
  </div>
  <div class="sf-packet-body"><div style="max-width:900px;margin:0 auto">
    <div id="sf-qc-fai-head" class="row g-2 mb-2" style="display:none">
      <div class="col-md-3"><label class="form-label">Machine</label><select class="form-select" id="sf-qc-machine"><option value="">—</option></select></div>
      <div class="col-md-3"><label class="form-label">Part / profile</label><input class="form-control" id="sf-qc-part"></div>
      <div class="col-md-3"><label class="form-label">Finish</label><input class="form-control" id="sf-qc-finish"></div>
      <div class="col-md-3"><label class="form-label">Operator</label><input class="form-control" id="sf-qc-operator"></div>
    </div>
    <div id="sf-qc-body"></div>
  </div></div>
  <div id="sf-qc-foot" class="sf-packet-foot"></div>
</div>

<!-- ── "Picked for QC" prompt when a finished line turns out to be picked ── -->
<div id="sf-qc-prompt" class="sf-prompt" style="display:none">
  <div class="sf-prompt-card" style="width:min(480px,92vw)">
    <div style="font-size:2.5rem;margin-bottom:.5rem">🔍</div>
    <h4 style="margin-bottom:.5rem">QC inspection needed</h4>
    <p class="text-secondary" style="margin-bottom:1.25rem"><strong id="sf-qc-prompt-what"></strong> was picked for a QC inspection. Until it passes it is flagged on its shipment.</p>
    <div class="d-flex gap-2 justify-content-center">
      <button class="btn btn-ghost-secondary" onclick="sfQcPromptLater()">Later</button>
      <button class="btn btn-primary" onclick="sfQcPromptNow()">Inspect now</button>
    </div>
  </div>
</div>

<!-- ── QC before completing a picked line (non-admins: they don't see the QC step) ── -->
<div id="sf-qc-gate" class="sf-prompt" style="display:none">
  <div class="sf-prompt-card" style="width:min(500px,92vw)">
    <div style="font-size:2.5rem;margin-bottom:.5rem">🔍</div>
    <h4 style="margin-bottom:.5rem">QC inspection before completing</h4>
    <p class="text-secondary" style="margin-bottom:1.25rem"><strong id="sf-qc-gate-what"></strong>
      <span id="sf-qc-gate-verb">was</span> picked for a QC inspection. Inspect it now, before it is marked complete.</p>
    <div class="d-flex gap-2 justify-content-center flex-wrap">
      <button class="btn btn-ghost-secondary" onclick="sfQcGateAnswer(null)">Cancel</button>
      <button class="btn btn-outline-warning" onclick="sfQcGateAnswer('skip')">Complete without it</button>
      <button class="btn btn-primary" onclick="sfQcGateAnswer('inspect')">Inspect now</button>
    </div>
  </div>
</div>

<!-- ── Supervisor check prompt ── -->
<div id="sf-verify" class="sf-prompt" style="display:none">
  <div class="sf-prompt-card" style="width:min(460px,92vw)">
    <h4 style="margin-bottom:.35rem">Supervisor check</h4>
    <div id="sf-verify-sub" class="text-secondary" style="margin-bottom:1rem"></div>
    <textarea id="sf-verify-note" class="form-control" rows="3" style="margin-bottom:1rem" placeholder="Note (required when there is an issue)"></textarea>
    <div class="d-flex gap-2 justify-content-center flex-wrap">
      <button class="btn btn-ghost-secondary" onclick="sfCloseVerify()">Cancel</button>
      <button class="btn btn-danger" onclick="sfSendVerify('issue')">Issue found</button>
      <button class="btn btn-success" onclick="sfSendVerify('ok')">Checked OK</button>
    </div>
  </div>
</div>

<!-- ── Undo bar ── -->
<div id="sf-undo" class="sf-undo" style="display:none" role="status">
  <span id="sf-undo-text"></span>
  <button class="btn btn-primary" onclick="sfUndo()"><i class="ti ti-arrow-back-up me-1"></i>Undo</button>
</div>

<!-- ── Header ── -->
<div class="sf-header">
  <div class="sf-logo">Forge<span class="accent">Desk</span><span class="sub">Shop Floor</span></div>
  <div class="ms-auto d-flex align-items-center gap-3">
    <span class="text-secondary" id="sf-clock"></span>
    <span id="sf-summary" class="d-none d-md-inline"></span>
    <span class="text-secondary" id="sf-wo-count"></span>
    <span class="text-secondary small d-none d-lg-inline" id="sf-updated" title="Board refreshes every minute"></span>
    <label class="d-none align-items-center gap-1 mb-0" id="sf-printer-wrap" title="Labels from this tablet print here">
      <i class="ti ti-printer text-secondary"></i>
      <select class="form-select form-select-sm" id="sf-printer" onchange="sfSetPrinter(this.value)" aria-label="Label printer for this tablet"></select>
    </label>
    <button type="button" class="btn sf-qc-btn" onclick="sfOpenQcList()" title="QC and first article inspections due">
      <i class="ti ti-clipboard-check me-1"></i>Inspections<span class="badge bg-red text-white" id="sf-qc-count" style="display:none"></span>
    </button>
    <button type="button" class="sf-theme-toggle" id="sf-theme-toggle" onclick="sfToggleTheme()" title="Toggle light / dark" aria-label="Toggle light / dark">
      <i class="ti ti-sun-moon"></i>
    </button>
    <span id="sf-user-badge" style="display:none" class="d-flex align-items-center gap-2">
      <span class="badge bg-blue-lt text-blue" id="sf-user-name"></span>
      <button class="btn btn-sm btn-ghost-secondary" onclick="sfLogout()" title="Log out">
        <i class="ti ti-logout"></i>
      </button>
    </span>
  </div>
</div>

<!-- ── Filter bar ── -->
<div class="sf-filters">
  <div class="sf-error" id="sf-error" style="display:none" role="alert">
    <span id="sf-error-text"></span>
    <button class="btn btn-sm ms-auto" onclick="reload()">Try again</button>
  </div>
  <div class="d-flex gap-1 me-2">
    <button class="pill active" id="view-all" onclick="sfSetView('all', this)">All Work Orders</button>
    <button class="pill" id="view-mine" onclick="sfSetView('mine', this)">My Work</button>
  </div>
  <span class="sf-filter-label" id="user-pills-label">User:</span>
  <div id="user-pills" class="d-flex gap-1 flex-wrap">
    <button class="pill active" data-uid="" onclick="setUser('', this)">All</button>
  </div>
  <div class="ms-auto d-flex gap-1 align-items-center">
    <input type="search" class="sf-search" id="sf-search" placeholder="Search job / release / tag" autocomplete="off" oninput="sfOnSearch()">
    <button class="pill" id="btn-expand-all" onclick="sfSetAllExpanded(true)" title="Expand all"><i class="ti ti-arrows-diagonal"></i></button>
    <button class="pill" id="btn-collapse-all" onclick="sfSetAllExpanded(false)" title="Collapse all"><i class="ti ti-arrows-diagonal-minimize-2"></i></button>
    <button class="pill" id="btn-hide-done" onclick="toggleHideDone(this)">Hide Complete</button>
  </div>
</div>

<!-- ── Loading ── -->
<div id="sf-loading" class="sf-loading">
  <div class="spinner-border text-primary" role="status"></div>
  <p class="mt-2 text-secondary">Loading…</p>
</div>

<!-- ── Table ── -->
<div id="sf-content" style="display:none">
  <table class="sf-table">
    <thead>
      <tr>
        <th style="width:36px"></th>
        <th style="width:44px" class="hide-sm">#</th>
        <th style="width:110px">Work Order</th>
        <th>Job</th>
        <th class="hide-sm" style="width:130px">Assigned</th>
        <th style="width:42%">Progress</th>
        <th class="hide-sm" style="width:120px">Status</th>
      </tr>
    </thead>
    <tbody id="sf-tbody"></tbody>
  </table>
  <div id="sf-empty" class="sf-empty" style="display:none">
    <i class="ti ti-clipboard-check" style="font-size:3rem;opacity:.45"></i>
    <p class="mt-2">No work orders to show</p>
  </div>
</div>

<!-- ── My Work queue ── -->
<div id="sf-myqueue" style="display:none;padding:.5rem 1rem 2rem"></div>

@include('configurator.partials.package-sheet')
@include('partials.qc-inspection-form')

<script>
// ── State ─────────────────────────────────────────────────────────────────
let sfWOs      = [];
let sfUsers    = [];
let activeUser = '';
let hideDone   = false;
let sfFabUser  = null;  // { user_id, name, initials, role }
let sfView     = 'all'; // 'all' | 'mine'
let sfQueue    = [];
const expandedWOs = new Set();
let sfSearch = '';
let sfVisibleWoIds = [];
let sfSearchTimer = null;
let sfLoadedAt = null;   // when the board last loaded; null until the first success

// Remember the board filters on this device (kiosk reloads / tablet sleeps)
const sfPref = {
  get(k) { try { return localStorage.getItem('sf_' + k); } catch (e) { return null; } },
  set(k, v) { try { localStorage.setItem('sf_' + k, v); } catch (e) { /* private mode */ } },
};

const STATUS_LABEL = { pending: 'Pending', in_progress: 'In Progress', complete: 'Complete', blocked: 'Blocked', not_required: 'N/R', on_hold: 'On Hold' };

const API = (path, opts = {}) =>
  fetch('/api/v1' + path, {
    ...opts,
    credentials: 'include',
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
      // Proves the PIN sign-in happened on this device; the server only honours
      // a manager/admin gate override when this matches the fab_user_id sent.
      ...(typeof sfFabUser !== 'undefined' && sfFabUser?.kiosk_token ? { 'X-Kiosk-Token': sfFabUser.kiosk_token } : {}),
      ...(opts.headers || {}),
    },
  });

// ── Clock ──────────────────────────────────────────────────────────────────
function updateClock() {
  document.getElementById('sf-clock').textContent =
    new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}
updateClock(); setInterval(updateClock, 10000);

// ── Theme toggle ──────────────────────────────────────────────────────────
// Persist under the same key Tabler's theme bootstrapper reads, so the choice
// sticks across reloads on this kiosk browser.
function sfToggleTheme() {
  const el = document.documentElement;
  const next = el.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
  el.setAttribute('data-bs-theme', next);
  try { localStorage.setItem('tabler-theme', next); } catch (e) { /* private mode */ }
}

// ── Sticky offset calibration ──────────────────────────────────────────────
// Measure actual rendered heights of the header and filter bar, then set
// the correct `top` on both the filter bar and table column headers so
// nothing overlaps during scroll.
function calibrateSticky() {
  const header  = document.querySelector('.sf-header');
  const filters = document.querySelector('.sf-filters');
  if (!header || !filters) return;
  const hH = header.getBoundingClientRect().height;
  filters.style.top = hH + 'px';
}
// Run after fonts/layout settle, and on resize
window.addEventListener('load',   calibrateSticky);
window.addEventListener('resize', calibrateSticky);

// ── PIN auth ───────────────────────────────────────────────────────────────
function sfLoadSession() {
  try {
    const stored = sessionStorage.getItem('sf_fab_user');
    if (stored) sfFabUser = JSON.parse(stored);
  } catch {}
}

function sfApplySession() {
  const overlay = document.getElementById('sf-pin-overlay');
  const badge   = document.getElementById('sf-user-badge');
  const nameEl  = document.getElementById('sf-user-name');
  if (sfFabUser) {
    overlay.style.display = 'none';
    badge.style.display   = '';
    nameEl.textContent    = sfFabUser.initials || sfFabUser.name;
  } else {
    overlay.style.display = '';
    badge.style.display   = 'none';
    document.getElementById('sf-pin-input').focus();
  }
}

async function pinLogin() {
  const pin  = document.getElementById('sf-pin-input').value.trim();
  const errEl = document.getElementById('sf-pin-error');
  errEl.textContent = '';
  if (!pin) return;
  const btn = document.querySelector('.sf-pin-card .btn-primary');
  btn.disabled = true;
  try {
    const r = await API('/shop/fab-pin-login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ pin }),
    });
    if (!r.ok) { errEl.textContent = 'Invalid PIN. Try again.'; document.getElementById('sf-pin-input').value = ''; return; }
    sfFabUser = await r.json();
    sessionStorage.setItem('sf_fab_user', JSON.stringify(sfFabUser));
    document.getElementById('sf-pin-input').value = '';
    sfApplySession();
    reload();
  } catch (e) {
    errEl.textContent = 'Login failed. Try again.';
  } finally {
    btn.disabled = false;
  }
}

function sfLogout() {
  sfFabUser = null;
  sessionStorage.removeItem('sf_fab_user');
  // Never leave one person's queue up for the next to tap on
  sfQueue = [];
  document.getElementById('sf-myqueue').innerHTML = '';
  sfHideUndo();
  sfApplySession();
  sfLoadQcDue();   // drop any admin-only QC list from the screen
}

// ── Init ───────────────────────────────────────────────────────────────────
async function init() {
  sfLoadSession();
  sfApplySession();
  if (sfPref.get('hide_done') === '1') { hideDone = true; document.getElementById('btn-hide-done').classList.add('active'); }
  sfLoadPrinters();
  await reload();
}

// ── Label printer ──────────────────────────────────────────────────────────
// Labels go to the PIN-signed-in fab user's printer (Admin > Fab Users). With no one signed in, or a
// fab user without one, they go to this tablet's choice here, kept on the device. Blank = company default.
async function sfLoadPrinters() {
  try {
    const r = await API('/shop/printers');
    if (!r.ok) return;
    const { printers = [], default_printer } = await r.json();
    if (!printers.length) return;
    const saved = sfPref.get('printer');
    // A printer removed in Admin falls back to the default rather than failing every print.
    if (saved && !printers.some(p => String(p.id) === saved)) sfPref.set('printer', '');
    const def = printers.find(p => p.id === default_printer);
    const select = document.getElementById('sf-printer');
    select.innerHTML = `<option value="">${esc(def ? `Default (${def.name})` : 'Default printer')}</option>` +
      printers.map(p => `<option value="${p.id}">${esc(p.name)}</option>`).join('');
    select.value = sfPref.get('printer') || '';
    document.getElementById('sf-printer-wrap').classList.replace('d-none', 'd-flex');
  } catch (e) {
    console.error('Could not load printers', e);
  }
}

function sfSetPrinter(id) {
  sfPref.set('printer', id || '');
  const name = document.getElementById('sf-printer').selectedOptions[0]?.textContent || '';
  fabToast(`Labels from this tablet now print to ${name}.`, 'success');
}

async function sfLoadUsers() {
  const users = (await sfGet('/shop/fab-users')).users || [];
  if (!users.length) return;
  sfUsers = users;
  buildUserPills();
  const savedUser = sfPref.get('user');
  if (savedUser && sfUsers.some(u => String(u.id) === savedUser)) {
    const btn = document.querySelector(`.pill[data-uid="${savedUser}"]`);
    if (btn) { activeUser = savedUser; document.querySelectorAll('.pill[data-uid]').forEach(p => p.classList.remove('active')); btn.classList.add('active'); }
  }
}

// ── User pills ─────────────────────────────────────────────────────────────
function buildUserPills() {
  const container = document.getElementById('user-pills');
  container.innerHTML = '<button class="pill active" data-uid="" onclick="setUser(\'\', this)">All</button>';
  sfUsers.forEach(u => {
    const btn = document.createElement('button');
    btn.className   = 'pill';
    btn.dataset.uid = u.id;
    btn.title       = u.name;
    btn.textContent = u.initials || u.name.split(' ').map(w => w[0]).join('').toUpperCase().slice(0, 2);
    btn.onclick     = () => setUser(u.id, btn);
    container.appendChild(btn);
  });
}

function setUser(uid, btn) {
  activeUser = String(uid);
  sfPref.set('user', activeUser);
  document.querySelectorAll('.pill[data-uid]').forEach(p => p.classList.remove('active'));
  btn.classList.add('active');
  render();
}

function sfSetView(view, btn) {
  if (view === 'mine' && !sfFabUser) {
    document.getElementById('sf-pin-overlay').style.display = 'flex';
    return;
  }
  sfView = view;
  document.getElementById('view-all').classList.toggle('active', view === 'all');
  document.getElementById('view-mine').classList.toggle('active', view === 'mine');
  // The operator filter only makes sense on the full board.
  const showUserFilter = view === 'all';
  document.getElementById('user-pills').style.display = showUserFilter ? '' : 'none';
  document.getElementById('user-pills-label').style.display = showUserFilter ? '' : 'none';
  document.getElementById('btn-hide-done').style.display = showUserFilter ? '' : 'none';
  reload();
}

function toggleHideDone(btn) {
  hideDone = !hideDone;
  sfPref.set('hide_done', hideDone ? '1' : '0');
  btn.classList.toggle('active', hideDone);
  render();
}

// ── Render ─────────────────────────────────────────────────────────────────
function render() {
  if (!sfLoadedAt) return;   // nothing loaded yet: an empty board would be a lie
  document.getElementById('sf-myqueue').style.display = 'none';
  document.getElementById('sf-content').style.display = '';
  const tbody = document.getElementById('sf-tbody');
  let   woCount = 0;
  const rows = [];
  const sum = { active: 0, blocked: 0, hold: 0 };
  sfVisibleWoIds = [];

  sfWOs.forEach(wo => {
    const allStages = wo.elevations.flatMap(e => e.stages.map(s => ({ ...s, elev: e })));

    // User filter: match WO-level assignment OR stage-level assignment
    let woVisible = true;
    if (activeUser) {
      const woAssigned = (wo.assigned_users || []).some(u => String(u.id) === activeUser);
      const stageAssigned = allStages.some(s =>
        String(s.assigned_to_id) === activeUser ||
        (s.assignee_ids || []).map(String).includes(activeUser));
      woVisible = woAssigned || stageAssigned;
    }
    if (!woVisible) return;

    if (sfSearch) {
      if (!fdSearch.match(sfSearch, wo.release_label, wo.job_name, wo.job_number, wo.elevations.map(e => e.elevation_tag))) return;
    }

    const visStages = allStages.filter(s => !(hideDone && ['complete','not_required'].includes(s.status)));
    if (!visStages.length && hideDone) return;

    woCount++;
    sfVisibleWoIds.push(wo.id);
    const totalStages = allStages.length;
    const doneStages  = allStages.filter(s => ['complete','not_required'].includes(s.status)).length;
    const inProg      = allStages.filter(s => s.status === 'in_progress').length;
    const blocked     = allStages.filter(s => s.status === 'blocked').length;
    const onHold      = allStages.filter(s => s.status === 'on_hold').length;
    const pct         = totalStages ? Math.round((doneStages / totalStages) * 100) : 0;
    sum.active += inProg; sum.blocked += blocked; sum.hold += onHold;
    const dueHtml = wo.due_date
      ? `<div class="wo-due${pct < 100 && isPast(wo.due_date) ? ' late' : ''}">${pct < 100 && isPast(wo.due_date) ? 'Overdue · ' : 'Due '}${wo.due_date}</div>` : '';

    const chips = [
      inProg  ? `<span class="sf-chip in_progress">${inProg} active</span>` : '',
      blocked ? `<span class="sf-chip blocked">${blocked} blocked</span>` : '',
      onHold  ? `<span class="sf-chip on_hold">${onHold} on hold</span>` : '',
    ].filter(Boolean).join(' ');

    const assignedBadges = (wo.assigned_users || []).map(u =>
      `<span style="font-size:.75rem;padding:.1rem .35rem;border-radius: var(--tblr-border-radius-sm);background:var(--tblr-blue-lt);color:var(--tblr-blue);font-weight:600" title="${esc(u.name)}">${esc(u.initials || u.name.slice(0,2))}</span>`
    ).join(' ') || '<span class="text-secondary small">—</span>';

    const priorityBadge = wo.priority != null
      ? `<span style="font-size:.78rem;padding:.1rem .4rem;border-radius: var(--tblr-border-radius-sm);background:var(--tblr-bg-surface-secondary);color:var(--tblr-body-color)">${wo.priority}</span>`
      : '<span class="text-secondary small">—</span>';

    const isOpen = expandedWOs.has(wo.id);
    rows.push(`
      <tr class="wo-row${isOpen ? ' expanded' : ''}" onclick="toggleWO(${wo.id})">
        <td class="ps-3" style="width:36px">
          <i class="ti ti-chevron-right wo-chevron" style="${isOpen ? 'transform:rotate(90deg)' : ''}"></i>
        </td>
        <td class="hide-sm">${priorityBadge}</td>
        <td><strong>${esc(wo.release_label)}</strong></td>
        <td>${esc(wo.job_name)}${dueHtml}<div class="wo-due">${wo.elevations.length} elevation${wo.elevations.length !== 1 ? 's' : ''}</div></td>
        <td class="hide-sm">${assignedBadges}</td>
        <td>
          <div class="sf-steps">${sfStepProgress(allStages)}</div>
        </td>
        <td class="hide-sm">${chips || '<span class="text-secondary small">—</span>'}</td>
      </tr>
      <tr class="wo-detail-row${isOpen ? ' open' : ''}" id="wo-detail-${wo.id}">
        <td colspan="7" class="wo-detail-cell">
          ${wo.elevations.map(e => elevBlock(e)).join('')}
        </td>
      </tr>`);
  });

  document.getElementById('sf-wo-count').textContent = `${woCount} WO${woCount !== 1 ? 's' : ''}`;
  document.getElementById('sf-summary').innerHTML = [
    sum.active  ? `<span class="sf-chip in_progress">${sum.active} active</span>` : '',
    sum.blocked ? `<span class="sf-chip blocked">${sum.blocked} blocked</span>` : '',
    sum.hold    ? `<span class="sf-chip on_hold">${sum.hold} on hold</span>` : '',
  ].join('');
  document.getElementById('sf-updated').textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

  if (!rows.length) {
    tbody.innerHTML = '';
    document.getElementById('sf-empty').style.display = '';
  } else {
    document.getElementById('sf-empty').style.display = 'none';
    tbody.innerHTML = rows.join('');
  }
  calibrateSticky();
}

// "Cut 12/30" per step, in shop order. Steps marked N/R aren't counted.
function sfStepProgress(stages) {
  const steps = new Map();
  stages.forEach(s => {
    if (s.status === 'not_required') return;
    const key = s.name.trim().toLowerCase();
    const st = steps.get(key) || { name: s.name, order: Infinity, total: 0, done: 0, active: 0 };
    st.order = Math.min(st.order, s.sort_order);
    st.total++;
    if (s.status === 'complete') st.done++;
    if (s.status === 'in_progress') st.active++;
    steps.set(key, st);
  });
  return [...steps.values()].sort((a, b) => a.order - b.order).map(st => {
    const cls = st.done === st.total ? 'complete' : (st.done || st.active ? 'in_progress' : 'pending');
    return `<span class="sf-chip ${cls}">${esc(st.name)} <b>${st.done}/${st.total}</b></span>`;
  }).join('') || '<span class="text-secondary small">—</span>';
}

function elevBlock(e) {
  const typeColor = e.elevation_type?.color || '#6b7280';
  const typeName  = e.elevation_type?.name  || '—';
  const typeBadge = `<span class="badge" style="background:${esc(typeColor)};color:${pickTextColor(typeColor)};border:1px solid var(--tblr-border-color);font-size:.72rem">${esc(typeName)}</span>`;
  const scopeBadge = e.scope === 'kit'
    ? '<span class="badge bg-orange-lt text-orange" style="font-size:.72rem">Kit</span>' : '';
  const dateLabel = e.date_requested
    ? `<span class="small ${isPast(e.date_requested) ? 'text-danger' : 'text-secondary'}">${e.date_requested}</span>` : '';

  const allStages = e.stages || [];
  const stagesBtns = allStages.map(s => {
    // Only a completer is named as such; an assignee is labelled, not credited with the work.
    const who = s.completed_by_name || (s.assigned_name ? `Assigned: ${s.assigned_name}` : '');
    const blocker = sfStageBlocker(s, allStages);
    const tip  = blocker
      ? `Blocked by “${blocker.name}” · hold for options`
      : (who ? `${who} · tap to advance, hold for options` : 'tap to advance, hold for options');
    const byLine = s.completed_by_name
      ? `<span style="font-size:.7rem;opacity:.85">${esc(s.completed_by_name)}</span>`
      : '';
    const insLine = sfIsInspectionStage(s) && e.has_packet ? sfInspectionChip(e.inspection) : '';
    return `<button class="stage-btn ${s.status}${blocker ? ' locked' : ''}"
        onclick="cycleStage(event, ${s.id})"
        onpointerdown="sfStagePressStart(event, ${s.id})"
        onpointerup="sfStagePressEnd(event)"
        onpointercancel="sfStagePressEnd(event)"
        onpointerleave="sfStagePressEnd(event)"
        oncontextmenu="sfStageContextMenu(event, ${s.id})"
        title="${esc(tip)}">
      <span class="sname">${esc(s.name)}</span>
      <span class="sstatus">${blocker ? '🔒 ' : ''}${STATUS_LABEL[s.status] || s.status}</span>
      ${byLine}${insLine}
    </button>`;
  }).join('') + sfQcStep(e);

  return `<div class="elev-block">
    <div class="elev-meta">
      <div class="elev-tag">${esc(e.elevation_tag)} ${scopeBadge}</div>
      <div class="d-flex gap-1 mt-1 flex-wrap">${typeBadge}${dateLabel}${sfQcChip(e.id)}</div>
    </div>
    <div class="elev-stages">${stagesBtns || '<span class="text-secondary small">No stages</span>'}</div>
    <div class="ms-auto align-self-center flex-shrink-0 d-flex gap-2">
      ${e.has_packet ? `<button class="btn" onclick="sfOpenPacket(${e.id})"><i class="ti ti-file-text me-1"></i>Packet</button>` : ''}
      <button class="btn" onclick="sfPrintLabel(this, ${e.id})"><i class="ti ti-tag me-1"></i>Print label</button>
    </div>
  </div>`;
}

async function sfPrintLabel(btn, elevId) {
  btn.disabled = true;
  try {
    // A PIN-signed-in fab user's own printer wins on the server; else this tablet's choice; else the company default.
    const printer = sfPref.get('printer');
    const body = { ...(printer ? { printer } : {}), ...(sfFabUser ? { fab_user_id: sfFabUser.user_id } : {}) };
    const r = await API(`/shop/elevations/${elevId}/label`, { method: 'POST', body: JSON.stringify(body) });
    const data = await r.json().catch(() => ({}));
    const sent = data.fake ? 'Simulated print (printer disabled).' : `Label sent to ${data.printer_name || 'the shop printer'}.`;
    fabToast(r.ok ? sent : (data.message || 'Could not print the label.'), r.ok ? 'success' : 'error');
  } catch (e) {
    console.error(e);
    fabToast('Could not print — check your connection.', 'error');
  } finally {
    btn.disabled = false;
  }
}

// Today as YYYY-MM-DD on this tablet's clock. toISOString() would give the UTC date.
function sfToday() {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function isPast(dateStr) {
  return !!dateStr && dateStr < sfToday();
}

// The first earlier blocking stage in the same elevation that isn't done yet,
// or null. Mirrors StageGateService::blockingStageFor on the server.
function sfStageBlocker(stage, siblings) {
  const done = st => st === 'complete' || st === 'not_required';
  const ph = s => (s.phase ?? s.sort_order);   // steps sharing a phase run concurrently
  return (siblings || []).find(p =>
    p.id !== stage.id &&
    p.blocks_next &&
    ph(p) < ph(stage) &&
    !done(p.status)
  ) || null;
}

// A gate refusal as words: the blocking step, or the server's reason when it isn't a step (configurator, inspection).
function sfGateMsg(data) {
  return data.blocking_stage?.id === 0 && data.message
    ? data.message
    : `Blocked by “${data.blocking_stage?.name || 'an earlier stage'}”.`;
}

function sfIsInspectionStage(s) {
  return (s?.name || '').trim().toLowerCase() === 'inspection';
}

// Under the Inspection cell: progress until signed off, then who signed and any supervisor check.
function sfInspectionChip(ins) {
  if (!ins) return '<span class="sins">Open packet</span>';
  if (ins.status !== 'signed_off') {
    return `<span class="sins">${ins.checked}/${ins.total} checked${ins.failed ? ` · ${ins.failed} fail` : ''}</span>`;
  }
  const sup = ins.verify_result === 'ok' ? ' · Sup ✓' : (ins.verify_result === 'issue' ? ' · Sup ⚠' : '');
  return `<span class="sins">Signed${sup}</span>`;
}

function sfIsManager() {
  return sfFabUser && (sfFabUser.role === 'manager' || sfFabUser.role === 'admin');
}

function esc(str) {
  if (str == null) return '';
  const d = document.createElement('div'); d.textContent = String(str); return d.innerHTML;
}

// ── Expand / collapse WO ───────────────────────────────────────────────────
function toggleWO(woId) {
  if (expandedWOs.has(woId)) expandedWOs.delete(woId);
  else expandedWOs.add(woId);
  // Toggle without full re-render for snappiness
  const row    = document.querySelector(`.wo-row[onclick="toggleWO(${woId})"]`);
  const detail = document.getElementById(`wo-detail-${woId}`);
  if (!row || !detail) return;
  const opening = expandedWOs.has(woId);
  row.classList.toggle('expanded', opening);
  detail.classList.toggle('open', opening);
}

// ── Stage cycling ──────────────────────────────────────────────────────────
let _sfLastCycledStageId = null;
let _sfLastCycledStatus  = null;

// ── Press-and-hold on a stage button → bulk actions menu ───────────────────
const SF_LONGPRESS_MS = 500;
let _sfPressTimer     = null;
let _sfLongPressFired = false;
let _sfPressBtn       = null;

function sfStagePressStart(event, stageId) {
  // Left button / touch / pen only.
  if (event.pointerType === 'mouse' && event.button !== 0) return;
  event.stopPropagation();
  _sfLongPressFired = false;
  _sfPressBtn = event.currentTarget;
  clearTimeout(_sfPressTimer);
  _sfPressTimer = setTimeout(() => {
    _sfLongPressFired = true;
    _sfPressBtn?.classList.remove('pressing');
    if (navigator.vibrate) { try { navigator.vibrate(15); } catch (e) {} }
    sfOpenStageMenu(stageId);
  }, SF_LONGPRESS_MS);
  _sfPressBtn.classList.add('pressing');
}

function sfStagePressEnd() {
  clearTimeout(_sfPressTimer);
  _sfPressBtn?.classList.remove('pressing');
  _sfPressBtn = null;
}

// Right-click (desktop) opens the same bulk-actions menu; also suppresses the
// browser's native context menu on a touch long-press.
function sfStageContextMenu(event, stageId) {
  event.preventDefault();
  clearTimeout(_sfPressTimer);
  _sfPressBtn?.classList.remove('pressing');
  _sfLongPressFired = true;   // swallow any click the gesture leaves behind
  sfOpenStageMenu(stageId);
}

async function cycleStage(event, stageId) {
  event.stopPropagation();
  const btn = event.currentTarget;

  // A long-press opened the actions menu — swallow the click that follows it.
  if (_sfLongPressFired) { _sfLongPressFired = false; return; }

  // The Inspection step on a configured line is done on the packet: check every point, then sign off.
  const pStage = sfFindStage(stageId);
  const pElev  = sfFindElevForStage(stageId);
  if (pStage && pElev?.has_packet && sfIsInspectionStage(pStage) && pStage.status !== 'not_required') {
    // Already signed off but the step is open again (reopened by the office), or no sheet can be built: tap it like any step.
    const signedOff = pElev.inspection?.status === 'signed_off';
    if (!signedOff || pStage.status === 'complete') {
      if ((await sfOpenPacket(pElev.id)) !== false) return;
    }
  }

  // If the stage is on hold, require explicit confirmation before clearing it —
  // a single tap should never silently erase a PM's hold.
  if (btn.classList.contains('on_hold')) {
    const sname = btn.querySelector('.sname')?.textContent || 'This stage';
    const ok = await sfHoldPrompt(sname);
    if (!ok) return;
  }

  // Sequential gate: a blocking earlier stage isn't done. Workers are stopped;
  // managers/admins may override (logged server-side).
  let override = false;
  const gStage = sfFindStage(stageId);
  const gElev  = sfFindElevForStage(stageId);
  const gBlocker = gStage && gElev ? sfStageBlocker(gStage, gElev.stages || []) : null;
  if (gBlocker) {
    if (!sfIsManager()) {
      fabToast(`Blocked by “${gBlocker.name}” — ask a manager to override.`, 'error');
      return;
    }
    const ok = await fabConfirm({
      title: 'Override gate',
      message: `“${gBlocker.name}” isn’t complete. Proceed with this stage anyway?`,
      confirmLabel: 'Override',
      confirmClass: 'btn-warning',
    });
    if (!ok) return;
    override = true;
  }

  // Find the elevation for this stage to check if it's complete
  const elev = sfFindElevForStage(stageId);
  if (elev && elev.date_completed) {
    // Elevation is marked complete — confirm intent to reopen
    const ok = await sfElevReopenPrompt(elev);
    if (!ok) return;
    // Clear elevation completion before cycling stage
    await API(`/shop/elevations/${elev.id}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ date_completed: null, completed_by_id: null }),
    });
  } else if (btn.classList.contains('complete')) {
    const ok = await fabConfirm({
      title: 'Step is complete',
      message: `Set “${gStage?.name || 'this step'}” back to pending?`,
      confirmLabel: 'Set to Pending',
      confirmClass: 'btn-warning',
    });
    if (!ok) return;
  }

  btn.disabled = true; btn.style.opacity = '.55';
  try {
    const payload = {};
    if (sfFabUser) payload.fab_user_id = sfFabUser.user_id;
    if (override)  payload.override = true;
    const send = () => API(`/shop/stages/${stageId}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    let r = await send();
    let result = await r.json().catch(() => ({}));
    // The last step of a line picked for QC: inspect first (or complete without it), then finish the step.
    if (sfIsQcAsk(r, result)) {
      if (!(await sfQcBeforeComplete(result))) { btn.disabled = false; btn.style.opacity = ''; return; }
      payload.qc_ack = true;
      r = await send();
      result = await r.json().catch(() => ({}));
    }
    if (!r.ok) {
      fabToast(result.code === 'stage_gated'
        ? sfGateMsg(result)
        : (result.message || 'Failed to update stage.'), 'error');
      btn.disabled = false; btn.style.opacity = '';
      return;
    }
    _sfLastCycledStageId = stageId;
    _sfLastCycledStatus  = result.status;
    sfShowUndo(result.undo_token, `${gElev ? gElev.elevation_tag + ' · ' : ''}${gStage?.name || 'Step'}: ${STATUS_LABEL[result.status] || result.status}`);
    await reload();
    sfCheckElevationCompletion();
  } catch (e) {
    console.error(e);
    fabToast('Failed to update stage — check your connection and try again.', 'error');
    btn.disabled = false; btn.style.opacity = '';
  }
}

// ── Stage press-and-hold menu ─────────────────────────────────────────────
function sfOpenStageMenu(stageId) {
  const stage = sfFindStage(stageId);
  const elev  = sfFindElevForStage(stageId);
  const wo    = sfFindWoForStage(stageId);
  if (!stage || !elev || !wo) return;

  const OPEN = s => s.status === 'pending' || s.status === 'in_progress';

  document.getElementById('sf-sm-title').textContent = stage.name;
  document.getElementById('sf-sm-sub').textContent = `${wo.release_label} · ${elev.elevation_tag}`;

  const actions = document.getElementById('sf-sm-actions');
  actions.innerHTML = '';
  const addBtn = (cls, label, fn) => {
    const b = document.createElement('button');
    b.className = `btn ${cls} w-100`;
    b.style.whiteSpace = 'normal';
    b.textContent = label;
    b.onclick = fn;
    actions.appendChild(b);
  };

  if (elev.has_packet) {
    addBtn('btn-outline-primary', 'Open packet', () => { sfCloseStageMenu(); sfOpenPacket(elev.id); });
  }
  // Supervisor double-check of a signed-off inspection (right-click / press-and-hold the Inspection cell).
  if (sfIsInspectionStage(stage) && elev.inspection?.status === 'signed_off') {
    addBtn('btn-primary', elev.inspection.verify_result ? 'Supervisor check (again)' : 'Supervisor check',
      () => { sfCloseStageMenu(); sfOpenVerify(elev.id); });
  }

  // Per-stage: hold / release (not a bulk action).
  if (stage.status === 'on_hold') {
    addBtn('btn-outline-warning', `Take “${stage.name}” off hold`, () => sfSetStageHold(stage.id, 'pending'));
  } else if (!['complete', 'not_required'].includes(stage.status)) {
    addBtn('btn-outline-warning', `Put “${stage.name}” on hold`, () => sfSetStageHold(stage.id, 'on_hold'));
  }

  // Bulk: this named step across the whole work order.
  const sameOpen = (wo.elevations || []).reduce((n, ev) =>
    n + (ev.stages || []).filter(s => s.name.toLowerCase() === stage.name.toLowerCase() && OPEN(s)).length, 0);
  // Inspection is signed off one sheet at a time on the packet, never in bulk.
  if (sameOpen > 0 && !(sfIsInspectionStage(stage) && elev.has_packet)) {
    addBtn('btn-success', `Complete “${stage.name}” on all elevations (${sameOpen})`,
      () => sfBulkCompleteWoStage(wo.id, stage.name));
  }

  // Bulk: every remaining stage on this elevation.
  const elevOpen = (elev.stages || []).filter(OPEN).length;
  if (elevOpen > 0) {
    addBtn('btn-outline-success', `Complete all ${elevOpen} remaining stage${elevOpen !== 1 ? 's' : ''} on ${elev.elevation_tag}`,
      () => sfBulkCompleteElev(elev.id));
  }

  if (!actions.children.length) {
    const p = document.createElement('div');
    p.className = 'text-secondary';
    p.textContent = 'No actions available for this stage.';
    actions.appendChild(p);
  }

  document.getElementById('sf-stage-menu').style.display = 'flex';
}

function sfCloseStageMenu() {
  document.getElementById('sf-stage-menu').style.display = 'none';
}

// Shared: fire a bulk-complete request, retrying once with an override if a
// gate blocks it and the logged-in fab user is a manager/admin.
async function sfSendBulk(url, basePayload) {
  let qcAck = false;
  const send = async (override) => {
    const payload = { ...basePayload };
    if (sfFabUser) payload.fab_user_id = sfFabUser.user_id;
    if (override)  payload.override = true;
    if (qcAck)     payload.qc_ack = true;
    const r = await API(url, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    return { r, data: await r.json().catch(() => ({})) };
  };

  let { r, data } = await send(false);
  if (sfIsQcAsk(r, data)) {
    if (!(await sfQcBeforeComplete(data))) return { r: { ok: false, status: 0 }, data: { cancelled: true } };
    qcAck = true;
    ({ r, data } = await send(false));
  }
  if (!r.ok && data.code === 'stage_gated' && sfIsManager()) {
    const ok = await fabConfirm({
      title: 'Override gate',
      message: `“${data.blocking_stage?.name || 'An earlier stage'}” isn’t complete. Complete anyway?`,
      confirmLabel: 'Override & Complete',
      confirmClass: 'btn-warning',
    });
    if (ok) ({ r, data } = await send(true));
  }
  return { r, data };
}

async function sfBulkCompleteWoStage(woId, stageName) {
  sfCloseStageMenu();

  const wo = sfWOs.find(w => w.id === woId);
  const open = (wo?.elevations || []).flatMap(e => e.stages || []).filter(s =>
    s.name.toLowerCase() === stageName.toLowerCase() && ['pending', 'in_progress'].includes(s.status)).length;
  const ok = await fabConfirm({
    title: `Complete “${stageName}”`,
    message: `Mark ${open} “${stageName}” step${open !== 1 ? 's' : ''} complete on ${wo?.release_label || 'this work order'}?`,
    confirmLabel: `Complete ${open}`,
    confirmClass: 'btn-success',
  });
  if (!ok) return;

  try {
    const { r, data } = await sfSendBulk(`/shop/work-orders/${woId}/stages/bulk-complete`, { stage_name: stageName, today: sfToday() });
    if (data.cancelled) return;
    if (!r.ok) {
      fabToast(data.code === 'stage_gated'
        ? sfGateMsg(data)
        : (data.message || 'Failed to complete steps.'), 'error');
      return;
    }
    await reload();
    const closed = data.elevations_completed || 0;
    if (data.updated) {
      sfShowUndo(data.undo_token, `Completed ${data.updated} “${stageName}” step${data.updated !== 1 ? 's' : ''}.` +
        (closed ? ` ${closed} elevation${closed !== 1 ? 's' : ''} done.` : ''));
    } else {
      fabToast('No open steps matched.', 'info');
    }
  } catch (e) {
    console.error(e);
    fabToast('Failed to complete steps — check your connection and try again.', 'error');
  }
}

async function sfBulkCompleteElev(elevId) {
  sfCloseStageMenu();

  const elev = sfWOs.flatMap(wo => wo.elevations || []).find(e => e.id === elevId);
  const tag = elev ? elev.elevation_tag : 'this elevation';

  const ok = await fabConfirm({
    title: 'Complete All Stages',
    message: `Mark all remaining stages on ${tag} complete? Blocked or on-hold stages are left untouched.`,
    confirmLabel: 'Mark All Complete',
    confirmClass: 'btn-success',
  });
  if (!ok) return;

  try {
    const { r, data } = await sfSendBulk(`/shop/elevations/${elevId}/complete-stages`, {});
    if (data.cancelled) return;
    if (!r.ok) {
      fabToast(data.code === 'stage_gated'
        ? sfGateMsg(data)
        : (data.message || 'Failed to complete stages.'), 'error');
      return;
    }
    await reload();
    sfCheckElevationCompletionById(elevId);
    sfShowUndo(data.undo_token, `${tag}: ${data.updated} stage${data.updated !== 1 ? 's' : ''} marked complete.`);
  } catch (e) {
    console.error(e);
    fabToast('Failed to complete stages — check your connection and try again.', 'error');
  }
}

// Put one stage on hold, or take it back off hold. Not a bulk action.
async function sfSetStageHold(stageId, status) {
  sfCloseStageMenu();
  try {
    const payload = { status };
    if (sfFabUser) payload.fab_user_id = sfFabUser.user_id;
    const r = await API(`/shop/stages/${stageId}/status`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) {
      fabToast(data.message || 'Failed to update stage.', 'error');
      return;
    }
    await reload();
    fabToast(status === 'on_hold' ? 'Stage put on hold.' : 'Stage taken off hold.', 'success');
  } catch (e) {
    console.error(e);
    fabToast('Failed to update stage — check your connection and try again.', 'error');
  }
}

// ── Elevation helpers ──────────────────────────────────────────────────────
function sfFindElevForStage(stageId) {
  for (const wo of sfWOs) {
    for (const e of wo.elevations || []) {
      if ((e.stages || []).some(s => s.id === stageId)) return e;
    }
  }
  return null;
}

function sfFindWoForStage(stageId) {
  for (const wo of sfWOs) {
    for (const e of wo.elevations || []) {
      if ((e.stages || []).some(s => s.id === stageId)) return wo;
    }
  }
  return null;
}

function sfFindStage(stageId) {
  const elev = sfFindElevForStage(stageId);
  return elev ? (elev.stages || []).find(s => s.id === stageId) || null : null;
}

function sfCheckElevationCompletion() {
  if (!_sfLastCycledStageId) return;
  const elev = sfFindElevForStage(_sfLastCycledStageId);
  if (!elev) return;
  sfCheckElevationCompletionById(elev.id);
}

function sfCheckElevationCompletionById(elevId) {
  const elev = sfWOs.flatMap(wo => wo.elevations || []).find(e => e.id === elevId);
  if (!elev || !(elev.stages || []).length) return;
  const TERMINAL = ['complete', 'not_required'];
  const allTerminal = elev.stages.every(s => TERMINAL.includes(s.status));
  // The server completes it with its last step; ask only when every step was "not required".
  if (allTerminal && !elev.date_completed) {
    sfShowElevCompletePrompt(elev);
  }
}

// ── Elevation complete/reopen overlays ─────────────────────────────────────
let _sfElevPromptId     = null;
let _sfElevReopenResolve = null;

function sfShowElevCompletePrompt(elev) {
  _sfElevPromptId = elev.id;
  document.getElementById('sf-elev-cp-tag').textContent = elev.elevation_tag;
  document.getElementById('sf-elev-cp-user').textContent =
    sfFabUser ? `Logged in as: ${sfFabUser.name}` : '';
  document.getElementById('sf-elev-complete-prompt').style.display = 'flex';
}

async function sfElevReopenPrompt(elev) {
  document.getElementById('sf-elev-rp-tag').textContent = elev.elevation_tag;
  document.getElementById('sf-elev-reopen-prompt').style.display = 'flex';
  return new Promise(resolve => { _sfElevReopenResolve = resolve; });
}

async function sfConfirmElevComplete() {
  if (!_sfElevPromptId) return;
  const fabId = sfFabUser?.user_id || null;
  const elevId = _sfElevPromptId;
  document.getElementById('sf-elev-complete-prompt').style.display = 'none';
  try {
    const body = { date_completed: sfToday(), completed_by_id: fabId, fab_user_id: fabId };
    const send = () => API(`/shop/elevations/${elevId}`, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    let r = await send();
    const data = await r.json().catch(() => ({}));
    if (sfIsQcAsk(r, data)) {
      if (!(await sfQcBeforeComplete(data))) { _sfElevPromptId = null; return; }
      body.qc_ack = true;
      r = await send();
    }
  } catch (e) {
    console.error(e);
    fabToast('Failed to mark elevation complete — check your connection and try again.', 'error');
  }
  document.getElementById('sf-elev-complete-prompt').style.display = 'none';
  _sfElevPromptId = null;
  await reload();
}

function sfDismissElevComplete() {
  document.getElementById('sf-elev-complete-prompt').style.display = 'none';
  _sfElevPromptId = null;
}

function sfConfirmElevReopen() {
  document.getElementById('sf-elev-reopen-prompt').style.display = 'none';
  if (_sfElevReopenResolve) { _sfElevReopenResolve(true); _sfElevReopenResolve = null; }
}

function sfDismissElevReopen() {
  document.getElementById('sf-elev-reopen-prompt').style.display = 'none';
  if (_sfElevReopenResolve) { _sfElevReopenResolve(false); _sfElevReopenResolve = null; }
}

// ── On-hold confirm overlay ────────────────────────────────────────────────
let _sfHoldResolve = null;

async function sfHoldPrompt(stageName) {
  document.getElementById('sf-hold-name').textContent = stageName;
  document.getElementById('sf-hold-prompt').style.display = 'flex';
  return new Promise(resolve => { _sfHoldResolve = resolve; });
}

function sfConfirmHold() {
  document.getElementById('sf-hold-prompt').style.display = 'none';
  if (_sfHoldResolve) { _sfHoldResolve(true); _sfHoldResolve = null; }
}

function sfDismissHold() {
  document.getElementById('sf-hold-prompt').style.display = 'none';
  if (_sfHoldResolve) { _sfHoldResolve(false); _sfHoldResolve = null; }
}

// ── Undo ───────────────────────────────────────────────────────────────────
let _sfUndoToken = null;
let _sfUndoTimer = null;

function sfShowUndo(token, text) {
  sfHideUndo();
  if (!token) return;
  _sfUndoToken = token;
  document.getElementById('sf-undo-text').textContent = text;
  document.getElementById('sf-undo').style.display = 'flex';
  _sfUndoTimer = setTimeout(sfHideUndo, 10000);
}

function sfHideUndo() {
  clearTimeout(_sfUndoTimer);
  _sfUndoToken = null;
  document.getElementById('sf-undo').style.display = 'none';
}

async function sfUndo() {
  const token = _sfUndoToken;
  if (!token) return;
  sfHideUndo();
  sfDismissElevComplete();   // the step that finished the elevation is being taken back
  try {
    const r = await API('/shop/undo', {
      method: 'POST',
      body: JSON.stringify({ token, fab_user_id: sfFabUser?.user_id || null }),
    });
    const data = await r.json().catch(() => ({}));
    fabToast(r.ok ? 'Undone.' : (data.message || 'Could not undo that change.'), r.ok ? 'success' : 'error');
  } catch (e) {
    console.error(e);
    fabToast('Could not undo — check your connection.', 'error');
  }
  await reload();
}

// ── Packet viewer & inspection sign-off ────────────────────────────────────
let sfPk = null;   // { elevId, data, dirty }

function sfTime(iso) {
  return iso ? new Date(iso).toLocaleString([], { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
}

// A write the server refused for want of a PIN sign-in (kiosk token missing or expired).
function sfNeedsSignIn(r, data) {
  if (r.status !== 401 || data.code !== 'kiosk_sign_in') return false;
  fabToast('Please sign in again with your PIN.', 'error');
  sfLogout();
  return true;
}

// Resolves false when the line has no packet sheet to show.
async function sfOpenPacket(elevId) {
  document.getElementById('sf-packet-title').textContent = 'Loading packet…';
  document.getElementById('sf-packet-sub').textContent = '';
  document.getElementById('sf-packet-body').innerHTML = '<div class="text-center p-5"><div class="spinner-border text-primary" role="status"></div></div>';
  document.getElementById('sf-packet-foot').innerHTML = '';
  document.getElementById('sf-packet').style.display = 'flex';
  sfPk = { elevId, data: null, dirty: false };
  try {
    const r = await API(`/shop/elevations/${elevId}/packet`);
    const data = await r.json().catch(() => ({}));
    if (sfPk?.elevId !== elevId) return;
    if (!r.ok) { sfClosePacket(); fabToast(data.message || 'Could not load the packet.', 'error'); return r.status === 404 ? false : undefined; }
    sfPk.data = data;
    sfRenderPacket();
  } catch (e) {
    console.error(e);
    sfClosePacket();
    fabToast('Could not load the packet — check your connection.', 'error');
  }
}

function sfClosePacket() {
  document.getElementById('sf-packet').style.display = 'none';
  const was = sfPk;
  sfPk = null;
  if (was?.dirty) reload();
}

function sfRenderPacket() {
  const { data } = sfPk;
  pkJobName = data.meta?.job || '';
  pkWorkOrder = data.meta?.work_order || '';
  document.getElementById('sf-packet-title').textContent = `${data.elevation.type || ''} ${data.elevation.tag || ''}`.trim();
  document.getElementById('sf-packet-sub').textContent = [data.meta?.work_order, data.meta?.job].filter(Boolean).join(' · ');
  let html = pkRecordPage(data.sheet, data.layouts, data.blocks, { inspection: () => '<div id="sf-ins-block"></div>' });
  // The saved layout may leave the paper sign-off block out; the digital one always shows.
  if (!html.includes('sf-ins-block') && data.inspection?.items?.length) html = html.replace(/<\/div>$/, '<div id="sf-ins-block"></div></div>');
  document.getElementById('sf-packet-body').innerHTML = html;
  sfRenderInspection();
}

function sfRenderInspection() {
  const ins = sfPk.data.inspection;
  const box = document.getElementById('sf-ins-block');
  const locked = !ins || ins.status === 'signed_off';
  if (box && ins) {
    box.innerHTML = `<div class="rb-block"><div class="rb-title">${PK_TITLES.hwlib_inspection}</div><table class="rb-table">
      <thead><tr><th>Check</th><th class="rb-right">Should be</th><th>Result</th></tr></thead>
      <tbody>${ins.items.map(it => sfInsRow(it, locked)).join('')}</tbody></table></div>`;
  }
  sfRenderPacketFoot();
}

function sfInsRow(it, locked) {
  const b = (res, label) => `<button type="button" class="ins-btn ${res}${it.result === res ? ' on' : ''}" ${locked ? 'disabled' : ''}
      onclick="sfMarkPoint(${it.id}, '${res}')">${label}</button>`;
  const who = it.checked_by
    ? `<div class="ins-who">${esc(it.checked_by)} · ${esc(sfTime(it.checked_at))}${it.ever_failed && it.result !== 'fail' ? ' · failed earlier' : ''}</div>` : '';
  const note = it.result === 'fail' && !locked
    ? `<input class="ins-note" placeholder="What's wrong? (optional)" value="${esc(it.note || '')}" onchange="sfNotePoint(${it.id}, this.value)">`
    : (it.note ? `<div class="ins-who"><em>${esc(it.note)}</em></div>` : '');
  return `<tr class="ins-row ${it.result || ''}">
    <td>${pkText(it.label)}${note}</td>
    <td class="num rb-right">${pkEsc(it.expected)}</td>
    <td style="white-space:nowrap"><span class="ins-btns">${b('pass', 'Pass')}${b('fail', 'Fail')}${b('na', 'N/A')}</span>${who}</td>
  </tr>`;
}

function sfRenderPacketFoot() {
  const foot = document.getElementById('sf-packet-foot');
  const ins = sfPk.data.inspection;
  const stage = sfPk.data.stage;
  if (!ins) {
    foot.innerHTML = '<span class="text-secondary">This sheet has no inspection.</span>';
    return;
  }
  if (ins.status === 'signed_off') {
    const sup = ins.verify_result
      ? ` · Supervisor: <strong class="${ins.verify_result === 'ok' ? 'text-success' : 'text-danger'}">${ins.verify_result === 'ok' ? 'OK' : 'Issue'}</strong>
          (${esc(ins.verified_by || '')})${ins.verify_note ? ' — ' + esc(ins.verify_note) : ''}` : '';
    foot.innerHTML = `<span><i class="ti ti-circle-check text-success"></i> Signed off by <strong>${esc(ins.signed_off_by || '')}</strong>
        ${esc(sfTime(ins.signed_off_at))}${sup}</span>
      ${sfIsManager() ? `<button class="btn btn-outline-primary ms-auto" onclick="sfOpenVerify(${sfPk.elevId})">Supervisor check</button>` : ''}`;
    return;
  }
  const open = ins.total - ins.checked;
  const ready = open === 0 && ins.failed === 0;
  const msg = ins.total === 0 ? 'No inspection points on this sheet.'
    : open ? `${ins.checked} of ${ins.total} checked`
    : ins.failed ? `${ins.failed} failing — fix and re-check before signing off`
    : 'All points checked';
  const completes = stage && !['complete', 'not_required'].includes(stage.status);
  foot.innerHTML = `<span class="${ins.failed && !open ? 'text-danger fw-bold' : ''}">${msg}</span>
    <button class="btn btn-success ms-auto" ${ready ? '' : 'disabled'} onclick="sfSignOff()">
      <i class="ti ti-signature me-1"></i>Sign off${completes ? ' &amp; complete Inspection' : ''}</button>`;
}

async function sfMarkPoint(itemId, res) {
  if (!sfFabUser) { document.getElementById('sf-pin-overlay').style.display = 'flex'; return; }
  const it = sfPk.data.inspection.items.find(i => i.id === itemId);
  if (!it) return;
  await sfSendMark(itemId, { result: it.result === res ? null : res });   // tapping the lit result clears it
}

async function sfNotePoint(itemId, note) {
  const it = sfPk?.data?.inspection?.items.find(i => i.id === itemId);
  if (it) await sfSendMark(itemId, { result: it.result, note });
}

async function sfSendMark(itemId, body) {
  const pk = sfPk;
  try {
    const r = await API(`/shop/inspection-items/${itemId}`, {
      method: 'PATCH',
      body: JSON.stringify({ ...body, fab_user_id: sfFabUser.user_id }),
    });
    const data = await r.json().catch(() => ({}));
    if (sfNeedsSignIn(r, data)) return;
    if (!r.ok) { fabToast(data.message || 'Could not save that check.', 'error'); return; }
    if (sfPk !== pk) return;
    const items = pk.data.inspection.items;
    const i = items.findIndex(x => x.id === itemId);
    if (i >= 0) items[i] = data.item;
    Object.assign(pk.data.inspection, data.inspection);
    pk.dirty = true;
    sfRenderInspection();
  } catch (e) {
    console.error(e);
    fabToast('Could not save that check — check your connection.', 'error');
  }
}

async function sfSignOff(override = false) {
  if (!sfFabUser) { document.getElementById('sf-pin-overlay').style.display = 'flex'; return; }
  const pk = sfPk;
  const what = `${pk.data.elevation.type || ''} ${pk.data.elevation.tag || ''}`.trim();
  if (!override) {
    const ok = await fabConfirm({
      title: 'Sign off inspection',
      message: `Sign off ${what} as ${sfFabUser.name}? Your sign-off is final.`,
      confirmLabel: 'Sign off',
      confirmClass: 'btn-success',
    });
    if (!ok) return;
  }
  try {
    const r = await API(`/shop/elevations/${pk.elevId}/inspection/sign-off`, {
      method: 'POST',
      body: JSON.stringify({ fab_user_id: sfFabUser.user_id, ...(override ? { override: true } : {}) }),
    });
    const data = await r.json().catch(() => ({}));
    if (sfNeedsSignIn(r, data)) return;
    if (!r.ok) {
      if (data.code === 'stage_gated' && sfIsManager() && !override) {
        const ok = await fabConfirm({
          title: 'Override gate',
          message: `${sfGateMsg(data)} Sign off and complete Inspection anyway?`,
          confirmLabel: 'Override & sign off',
          confirmClass: 'btn-warning',
        });
        if (ok) await sfSignOff(true);
        return;
      }
      fabToast(data.code === 'stage_gated' ? sfGateMsg(data) : (data.message || 'Could not sign off.'), 'error');
      return;
    }
    fabToast(`${what} inspection signed off.`, 'success');
    if (sfPk === pk) sfClosePacket();
    await reload();
    sfCheckElevationCompletionById(pk.elevId);
    // The sign-off finished a line picked for QC: its QC re-check of the packet points comes now.
    if (data.qc_due) { sfQcPromptQueue.push(data.qc_due); sfShowNextQcPrompt(); }
  } catch (e) {
    console.error(e);
    fabToast('Could not sign off — check your connection and try again.', 'error');
  }
}

// ── Supervisor check (optional double-check after the fabricator's final sign-off) ──
let _sfVerifyElevId = null;

function sfOpenVerify(elevId) {
  if (!sfIsManager()) {
    fabToast('Sign in as a manager or admin to check an inspection.', 'error');
    return;
  }
  const elev = sfWOs.flatMap(w => w.elevations || []).find(e => e.id === elevId);
  const ins = (sfPk?.elevId === elevId ? sfPk.data?.inspection : null) || elev?.inspection;
  _sfVerifyElevId = elevId;
  document.getElementById('sf-verify-sub').textContent =
    `${elev?.elevation_type?.name || ''} ${elev?.elevation_tag || ''}`.trim()
    + (ins?.signed_off_by ? ` · signed off by ${ins.signed_off_by}` : '');
  document.getElementById('sf-verify-note').value = ins?.verify_note || '';
  document.getElementById('sf-verify').style.display = 'flex';
}

function sfCloseVerify() {
  document.getElementById('sf-verify').style.display = 'none';
  _sfVerifyElevId = null;
}

async function sfSendVerify(result) {
  const elevId = _sfVerifyElevId;
  if (!elevId) return;
  const note = document.getElementById('sf-verify-note').value.trim();
  if (result === 'issue' && !note) {
    fabToast('Describe the issue in the note.', 'error');
    document.getElementById('sf-verify-note').focus();
    return;
  }
  try {
    const r = await API(`/shop/elevations/${elevId}/inspection/verify`, {
      method: 'POST',
      body: JSON.stringify({ fab_user_id: sfFabUser.user_id, result, note: note || null }),
    });
    const data = await r.json().catch(() => ({}));
    if (sfNeedsSignIn(r, data)) { sfCloseVerify(); return; }
    if (!r.ok) { fabToast(data.message || 'Could not save the check.', 'error'); return; }
    sfCloseVerify();
    fabToast(result === 'ok' ? 'Inspection checked OK.' : 'Issue recorded on the inspection.', result === 'ok' ? 'success' : 'warning');
    if (sfPk?.elevId === elevId && sfPk.data) {
      sfPk.data.inspection = data.inspection;
      sfPk.dirty = true;
      sfRenderInspection();
    } else {
      await reload();
    }
  } catch (e) {
    console.error(e);
    fabToast('Could not save the check — check your connection.', 'error');
  }
}

// ── Loading ────────────────────────────────────────────────────────────────
async function sfGet(path) {
  const r = await API(path);
  if (!r.ok) throw new Error(`${path} returned ${r.status}`);
  return r.json();
}

function sfShowError(text) {
  document.getElementById('sf-error-text').textContent = text;
  document.getElementById('sf-error').style.display = text ? 'flex' : 'none';
  calibrateSticky();
}

async function reload() {
  const uid = sfView === 'mine' && sfFabUser ? sfFabUser.user_id : null;
  try {
    // My Work needs the board too: gate checks and the "elevation done" prompt read it.
    const [board, mine] = await Promise.all([
      sfGet('/shop/work-orders'),
      uid ? sfGet(`/shop/my-queue?fab_user_id=${uid}`) : null,
      sfUsers.length ? null : sfLoadUsers().catch(console.error),
    ]);
    sfWOs = board.work_orders || [];
    sfLoadedAt = new Date();
    sfLoadQcDue();
    sfShowError('');
    // The view or the person may have changed while this was loading
    if (uid !== (sfView === 'mine' && sfFabUser ? sfFabUser.user_id : null)) return;
    if (uid) {
      sfQueue = mine.queue || [];
      renderMyQueue();
    } else {
      render();
    }
  } catch (e) {
    console.error(e);
    sfShowError(sfLoadedAt
      ? `Can’t reach the server. Showing work as of ${sfLoadedAt.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}.`
      : 'Can’t load the work orders.');
  } finally {
    document.getElementById('sf-loading').style.display = 'none';
  }
}

function renderMyQueue() {
  document.getElementById('sf-content').style.display = 'none';
  const box = document.getElementById('sf-myqueue');
  box.style.display = '';
  document.getElementById('sf-wo-count').textContent =
    `${sfQueue.length} task${sfQueue.length !== 1 ? 's' : ''}`;

  if (!sfQueue.length) {
    box.innerHTML = `<div class="sf-empty"><i class="ti ti-checklist" style="font-size:3rem;opacity:.45"></i>
      <p class="mt-2">Nothing in your queue — you're all caught up.</p></div>`;
    return;
  }

  box.innerHTML = sfQueue.map(t => {
    const due = t.due_date
      ? `<span class="small ${isPast(t.due_date) ? 'text-danger' : 'text-secondary'}">due ${t.due_date}</span>` : '';
    const prio = t.priority != null
      ? `<span style="font-size:.75rem;padding:.05rem .35rem;border-radius: var(--tblr-border-radius-sm);background:var(--tblr-bg-surface-secondary);color:var(--tblr-body-color)">#${t.priority}</span>` : '';
    const mates = (t.assignee_names || []).filter(n => n && n !== sfFabUser?.name);
    const shared = mates.length
      ? `<span class="badge bg-purple-lt text-purple" style="font-size:.7rem" title="Working with ${esc(mates.join(', '))}">
           <i class="ti ti-users"></i> with ${esc(mates.join(', '))}</span>` : '';
    return `<button class="stage-btn ${t.status}" style="display:block;width:100%;text-align:left;margin-bottom:.5rem;padding:.7rem .9rem"
        onclick="cycleStage(event, ${t.stage_id})">
      <div class="d-flex align-items-center gap-2 flex-wrap">
        ${prio}
        <strong>${esc(t.release_label)}</strong>
        <span class="text-secondary small">${esc(t.job_name || '')}</span>
        <span class="badge bg-blue-lt text-blue" style="font-size:.7rem">${esc(t.elevation_tag)}</span>
        ${due}
        ${shared}
        <span class="ms-auto sstatus">${STATUS_LABEL[t.status] || t.status}</span>
      </div>
      <div class="sname mt-1">${esc(t.name)}</div>
    </button>`;
  }).join('');
}

function sfOnSearch() {
  clearTimeout(sfSearchTimer);
  sfSearchTimer = setTimeout(() => {
    sfSearch = document.getElementById('sf-search').value.trim();
    if (sfView === 'all') render();
  }, 200);
}

function sfSetAllExpanded(open) {
  if (sfView !== 'all') return;
  expandedWOs.clear();
  if (open) sfVisibleWoIds.forEach(id => expandedWOs.add(id));
  render();
}

// Don't rebuild the board under an operator who is mid-interaction
function sfBusy() {
  return ['sf-elev-complete-prompt', 'sf-elev-reopen-prompt', 'sf-hold-prompt', 'sf-stage-menu', 'sf-pin-overlay', 'fab-confirm-overlay', 'sf-packet', 'sf-verify', 'sf-qc', 'sf-qc-prompt', 'sf-qc-gate']
    .some(id => { const el = document.getElementById(id); return el && getComputedStyle(el).display !== 'none'; })
    || document.activeElement === document.getElementById('sf-search');
}
async function sfAutoRefresh() { if (!sfBusy()) await reload(); }

// ── QC (finished elevation) and first article inspections ──────────────────
// Which lines were picked for QC is shown only to an admin signed in on this tablet: a QC step at the end of the
// line. Anyone else completing a picked line is asked to inspect it first (the server answers 409 qc_before_complete).
let sfQcDue = { elevations: [], fai: [], picked: [] }, sfQcSeen = null, sfQcTarget = null, sfQcPromptQueue = [], sfQcWaiter = null;

async function sfLoadQcDue() {
  try {
    // QC-picked lines come back only for an admin signed in on this tablet (fab_user_id + kiosk token).
    const d = await sfGet('/shop/quality-inspections/due' + (sfFabUser ? `?fab_user_id=${sfFabUser.user_id}` : ''));
    sfQcDue = d;
    const n = d.elevations.length + d.fai.length;
    const badge = document.getElementById('sf-qc-count');
    badge.textContent = n; badge.style.display = n ? '' : 'none';
    const ids = d.elevations.map(e => e.elevation_id);
    if (!d.qc_visible) sfQcSeen = null;   // a non-admin: no prompts, and a later admin sign-in starts fresh
    else if (sfQcSeen !== null) {
      // Newly finished picked lines since the last look: ask right away.
      const fresh = d.elevations.filter(e => !sfQcSeen.has(e.elevation_id) && e.status === 'required');
      if (fresh.length) { sfQcPromptQueue.push(...fresh); sfShowNextQcPrompt(); }
    }
    if (d.qc_visible) sfQcSeen = new Set(ids);
    if (sfView !== 'mine') render();
  } catch (e) { console.error(e); }
}

function sfQcChip(elevId) {
  const f = sfQcDue.fai.find(x => x.elevation_id === elevId);
  return f ? `<span class="sf-qc-chip" role="button" onclick="sfStartFai(${f.requirement_id})" title="Program ${esc(f.program)}">FAI pending</span>` : '';
}

// Admins only: the line's QC inspection as a step after its others. Tap to inspect (before or after completion).
function sfQcStep(e) {
  const q = (sfQcDue.picked || []).find(x => x.elevation_id === e.id);
  if (!q) return '';
  const failed = q.status === 'failed';
  return `<button class="stage-btn sf-qc-step ${failed ? 'failed' : (q.complete ? 'in_progress' : 'pending')}" onclick="event.stopPropagation(); sfStartQc(${e.id})"
      title="Picked for QC — visible to admins only. Tap to inspect.">
    <span class="sname">QC inspection</span>
    <span class="sstatus">${failed ? 'Failed — re-inspect' : (q.complete ? 'Due' : 'Pending')}</span>
  </button>`;
}

// ── Asking for QC before a picked line is completed ──
let _sfQcGateResolve = null;
function sfQcGatePrompt(data) {
  const lines = data.lines || [];
  document.getElementById('sf-qc-gate-what').textContent = lines.length === 1
    ? [lines[0].type, lines[0].tag].filter(Boolean).join(' ') || 'This elevation'
    : lines.map(l => l.tag || '#' + l.elevation_id).join(', ');
  document.getElementById('sf-qc-gate-verb').textContent = lines.length === 1 ? 'was' : 'were';
  document.getElementById('sf-qc-gate').style.display = 'flex';
  return new Promise(resolve => { _sfQcGateResolve = resolve; });
}
function sfQcGateAnswer(choice) {
  document.getElementById('sf-qc-gate').style.display = 'none';
  if (_sfQcGateResolve) { _sfQcGateResolve(choice); _sfQcGateResolve = null; }
}

// Opens the check sheet and resolves true once it is recorded (pass or fail), false if it is closed unsaved.
async function sfInspectAndWait(elevId) {
  if (!sfFabUser) {
    fabToast('Sign in with your PIN to record the inspection.', 'error');
    document.getElementById('sf-pin-overlay').style.display = 'flex';
    return false;
  }
  if (!(await sfStartQc(elevId))) return false;
  return new Promise(resolve => { sfQcWaiter = resolve; });
}

/**
 * The server's 409 qc_before_complete: offer the check sheet. True to repeat the call with qc_ack (inspected, or
 * completing without it), false when cancelled.
 */
async function sfQcBeforeComplete(data) {
  const choice = await sfQcGatePrompt(data);
  if (!choice) return false;
  if (choice === 'inspect') {
    for (const line of data.lines || []) {
      if (!(await sfInspectAndWait(line.elevation_id))) return false;
    }
  }
  return true;
}
const sfIsQcAsk = (r, data) => r.status === 409 && data?.code === 'qc_before_complete';

function sfShowNextQcPrompt() {
  if (document.getElementById('sf-qc-prompt').style.display !== 'none' || !sfQcPromptQueue.length) return;
  const e = sfQcPromptQueue[0];
  document.getElementById('sf-qc-prompt-what').textContent = [e.type, e.tag, e.work_order ? `(${e.job_number ? e.job_number + '-' : ''}${e.work_order})` : ''].filter(Boolean).join(' ');
  document.getElementById('sf-qc-prompt').style.display = 'flex';
}
function sfQcPromptLater() {
  document.getElementById('sf-qc-prompt').style.display = 'none';
  sfQcPromptQueue.shift();
  sfShowNextQcPrompt();
}
function sfQcPromptNow() {
  const e = sfQcPromptQueue.shift();
  sfQcPromptQueue = [];
  document.getElementById('sf-qc-prompt').style.display = 'none';
  if (e) sfStartQc(e.elevation_id);
}

function sfOpenQcList() {
  sfQcTarget = null;
  sfQcSettle(false);   // backing out of the sheet a completion was waiting for
  document.getElementById('sf-qc-title').textContent = 'Inspections due';
  document.getElementById('sf-qc-sub').textContent = sfQcDue.qc_visible
    ? 'Finished elevations picked for QC, and first articles of CNC programs new to a job'
    : 'First articles of CNC programs new to a job';
  document.getElementById('sf-qc-fai-head').style.display = 'none';
  const { elevations, fai } = sfQcDue;
  const row = (title, sub, badge, onclick) => `<div class="item"><div class="flex-fill"><div style="font-weight:700">${title}</div><div class="text-secondary small">${sub}</div></div>${badge}<button class="btn btn-primary" onclick="${onclick}">Inspect</button></div>`;
  document.getElementById('sf-qc-body').innerHTML = `<div class="sf-qc-list">
    ${sfQcDue.qc_visible ? `<h4 class="mt-1">QC inspections</h4>
    ${elevations.map(e => row(esc(`${e.type || ''} ${e.tag || ''}`), esc([e.job_number && e.work_order ? `${e.job_number}-${e.work_order}` : e.work_order, e.job_name, e.completed_on ? 'completed ' + e.completed_on : ''].filter(Boolean).join(' · ')),
        e.status === 'failed' ? '<span class="sf-qc-chip fail">failed — re-inspect</span>' : '', `sfStartQc(${e.elevation_id})`)).join('') || '<p class="text-secondary">None waiting.</p>'}` : ''}
    <h4 class="mt-3">First article inspections</h4>
    ${fai.map(f => row(`Program ${esc(f.program)}`, esc([`${f.job_number || ''} ${f.job_name || ''}`.trim(), f.machine, f.tag ? `first line ${f.tag}` : ''].filter(Boolean).join(' · ')),
        f.status === 'failed' ? '<span class="sf-qc-chip fail">failed — new first part</span>' : '', `sfStartFai(${f.requirement_id})`)).join('') || '<p class="text-secondary">None waiting.</p>'}
  </div>`;
  document.getElementById('sf-qc-foot').innerHTML = '';
  document.getElementById('sf-qc').style.display = 'flex';
}

function sfCloseQc(saved = false) {
  document.getElementById('sf-qc').style.display = 'none';
  sfQcTarget = null;
  sfQcSettle(saved);
}

function sfQcSettle(saved) {
  if (sfQcWaiter) { const w = sfQcWaiter; sfQcWaiter = null; w(saved); }
}

async function sfStartQc(elevId) {
  if (!sfFabUser) { document.getElementById('sf-pin-overlay').style.display = 'flex'; return false; }
  try {
    const self = await sfGet(`/shop/elevations/${elevId}/qc-self-check?fab_user_id=${sfFabUser.user_id}`);
    if (self.worked_on) {
      const ok = await fabConfirm({ title: 'You worked on this line', message: 'Someone who did not build it should inspect it when possible. Inspect it anyway? It will be noted as a self-inspection.', confirmLabel: 'Inspect anyway', confirmClass: 'btn-warning' });
      if (!ok) return false;
    }
    const r = await API(`/shop/elevations/${elevId}/qc-checklist?fab_user_id=${sfFabUser.user_id}`);
    const d = await r.json().catch(() => ({}));
    if (sfNeedsSignIn(r, d)) return false;
    if (!r.ok) { fabToast(d.message || 'Could not load the check sheet.', 'error'); return false; }
    sfQcTarget = { kind: 'elevation', id: elevId };
    const t = d.target;
    document.getElementById('sf-qc-title').textContent = `QC inspection — ${t.type || ''} ${t.tag || ''}`.trim();
    document.getElementById('sf-qc-sub').textContent = [t.job_number && t.work_order ? `${t.job_number}-${t.work_order}` : t.work_order, t.job_name,
      t.quantity > 1 ? `check one of the ${t.quantity} units` : '', d.source === 'packet' ? 're-check the packet points the fabricator signed off' : ''].filter(Boolean).join(' · ');
    document.getElementById('sf-qc-fai-head').style.display = 'none';
    sfShowQcForm(d);
    return true;
  } catch (e) { console.error(e); fabToast('Could not load the check sheet — check your connection.', 'error'); return false; }
}

async function sfStartFai(requirementId) {
  if (!sfFabUser) { document.getElementById('sf-pin-overlay').style.display = 'flex'; return; }
  try {
    const r = await API(`/shop/fai/${requirementId}/checklist`);
    const d = await r.json().catch(() => ({}));
    if (!r.ok) { fabToast(d.message || 'Could not load the check sheet.', 'error'); return; }
    sfQcTarget = { kind: 'fai', id: requirementId };
    const t = d.target;
    document.getElementById('sf-qc-title').textContent = `First article — program ${t.program}`;
    document.getElementById('sf-qc-sub').textContent = [`${t.job_number || ''} ${t.job_name || ''}`.trim(), t.work_order, t.tag ? `line ${t.tag}` : '', 'inspect the first part before running the rest'].filter(Boolean).join(' · ');
    const sel = document.getElementById('sf-qc-machine');
    sel.innerHTML = '<option value="">—</option>' + (d.machines || []).map(m => `<option value="${m.id}">${esc(m.name)}</option>`).join('');
    sel.value = t.machine_id || '';
    ['part', 'finish'].forEach(k => document.getElementById('sf-qc-' + k).value = '');
    document.getElementById('sf-qc-operator').value = sfFabUser?.name || '';
    document.getElementById('sf-qc-fai-head').style.display = '';
    sfShowQcForm(d);
  } catch (e) { console.error(e); fabToast('Could not load the check sheet — check your connection.', 'error'); }
}

function sfShowQcForm(sheet) {
  QcForm.render(document.getElementById('sf-qc-body'), sheet);
  document.getElementById('sf-qc-foot').innerHTML = `<span class="text-secondary">${esc(sfFabUser?.name || '')} · ${sheet.items.length} checks</span>
    <button class="btn btn-ghost-secondary ms-auto" onclick="sfOpenQcList()">Back</button>
    <button class="btn btn-success" id="sf-qc-submit" onclick="sfSubmitQc()"><i class="ti ti-check me-1"></i>Submit inspection</button>`;
  document.getElementById('sf-qc').style.display = 'flex';
}

async function sfSubmitQc() {
  if (!sfQcTarget || !sfFabUser) return;
  let fd;
  try {
    fd = await QcForm.formData({
      fab_user_id: sfFabUser.user_id, signed_by: sfFabUser.name,
      ...(sfQcTarget.kind === 'fai' ? {
        machine_id: document.getElementById('sf-qc-machine').value, part: document.getElementById('sf-qc-part').value.trim(),
        finish: document.getElementById('sf-qc-finish').value.trim(), operator: document.getElementById('sf-qc-operator').value.trim(),
      } : {}),
    });
  } catch (e) { fabToast(e.message, 'error'); return; }
  const btn = document.getElementById('sf-qc-submit');
  btn.disabled = true;
  try {
    const url = sfQcTarget.kind === 'fai' ? `/shop/fai/${sfQcTarget.id}/inspection` : `/shop/elevations/${sfQcTarget.id}/qc-inspection`;
    // Multipart: no JSON Content-Type, but the same CSRF and kiosk token as every kiosk write.
    const r = await fetch('/api/v1' + url, { method: 'POST', body: fd, credentials: 'include', headers: {
      'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
      'X-Kiosk-Token': sfFabUser.kiosk_token || '' } });
    const data = await r.json().catch(() => ({}));
    if (sfNeedsSignIn(r, data)) return;
    if (!r.ok) { fabToast(data.message || 'Could not save the inspection.', 'error'); return; }
    fabToast(data.result === 'pass' ? 'Inspection passed.' : (sfQcTarget.kind === 'fai'
      ? 'First article failed. Correct the program and inspect a new first part.'
      : 'Inspection failed. Fix the unit and inspect it again — it stays flagged on its shipment until it passes.'), data.result === 'pass' ? 'success' : 'error');
    sfCloseQc(true);
    await sfLoadQcDue();
  } catch (e) {
    console.error(e);
    fabToast('Could not save the inspection — check your connection.', 'error');
  } finally { if (btn) btn.disabled = false; }
}

// ── Auto-refresh every 60 s ────────────────────────────────────────────────
setInterval(sfAutoRefresh, 60000);
// A tablet that slept shows stale data — refresh as soon as it wakes
document.addEventListener('visibilitychange', () => { if (!document.hidden) sfAutoRefresh(); });

init();
</script>
</body>
</html>
