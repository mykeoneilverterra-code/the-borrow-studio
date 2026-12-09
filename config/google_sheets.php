<?php

// Compatibility alias: existing booking code and tests use google_sheets.*.
// The environment variable definitions are centralized in services.php.
return (require __DIR__.'/services.php')['google_sheets'];
