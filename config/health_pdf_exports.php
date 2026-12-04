<?php

return [
    // Direct downloads scan/render small batches instead of building one enormous Dompdf document.
    // No queue, cron, or export tables are required by the direct download path.
    // APP_KEY protects temporary manifests; the existing health-file key protects temporary PDF parts.
    'scan_size' => 100,
    'batch_size' => 25,
    'ttl_minutes' => 360, // Legacy queued exports only; direct-export files are deleted immediately.
];
