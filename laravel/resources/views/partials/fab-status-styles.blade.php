{{-- Shared stage-status vocabulary for the fabrication screens.
     One colour treatment per status, built from Tabler's theme tokens so it follows
     light/dark mode and the user's theme choices without per-mode colour pairs.
     Text is the status colour mixed toward the body colour to keep contrast on the
     light tint. Pairs with the FabStage.LABEL / FabStage.className helpers in
     public/js/fab-shared.js. --}}
<style>
  .fab-stage {
    --fab-stage-color: var(--tblr-secondary);
    display: inline-flex; align-items: center; gap: .25rem;
    padding: .2rem .5rem; border-radius: var(--tblr-border-radius);
    font-size: .75rem; font-weight: 600; line-height: 1.2;
    border: 1px solid transparent; white-space: nowrap;
    background: color-mix(in oklab, var(--fab-stage-color) 14%, transparent);
    color: color-mix(in oklab, var(--fab-stage-color) 70%, var(--tblr-body-color));
  }

  .fab-stage.pending      { --fab-stage-color: var(--tblr-secondary); }
  .fab-stage.in_progress  { --fab-stage-color: var(--tblr-yellow); }
  .fab-stage.complete     { --fab-stage-color: var(--tblr-green); }
  .fab-stage.blocked      { --fab-stage-color: var(--tblr-red); }
  .fab-stage.not_required { --fab-stage-color: var(--tblr-blue); }
  .fab-stage.on_hold      { --fab-stage-color: var(--tblr-orange); border-style: dashed; border-color: var(--fab-stage-color); }
  /* Safari before 16.2 (older iPads) has no color-mix(): tint with the status colour's rgb channels instead. */
  @supports not (color: color-mix(in oklab, red 50%, blue)) {
    .fab-stage { background: rgba(var(--fab-stage-rgb, var(--tblr-secondary-rgb)), .14); color: var(--tblr-body-color); }
    .fab-stage.pending      { --fab-stage-rgb: var(--tblr-secondary-rgb); }
    .fab-stage.in_progress  { --fab-stage-rgb: var(--tblr-yellow-rgb); }
    .fab-stage.complete     { --fab-stage-rgb: var(--tblr-green-rgb); }
    .fab-stage.blocked      { --fab-stage-rgb: var(--tblr-red-rgb); }
    .fab-stage.not_required { --fab-stage-rgb: var(--tblr-blue-rgb); }
    .fab-stage.on_hold      { --fab-stage-rgb: var(--tblr-orange-rgb); }
  }
</style>
