<?php

/*
 * Fabrication inspections (docs/quality-control-plan.md).
 */
return [
    // Off by default: shipping only tags an elevation with a pending QC inspection (orange hash marks) and the
    // floor is asked to inspect before completing it. QC_ENFORCE_SHIPPING=true also holds a shipment carrying a
    // picked elevation, in full, until it passes.
    'enforce_shipping' => (bool) env('QC_ENFORCE_SHIPPING', false),
];
