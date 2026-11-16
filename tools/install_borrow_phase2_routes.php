<?php
/**
 * Safely replaces previous LocalOnly admin route group in existing routes/web.php.
 * Leaves storefront, booking, PayMongo webhook, and other routes unchanged.
 */
$root = dirname(__DIR__);
$file = $root.'/routes/web.php';
if (!is_file($file) || !is_file($root.'/routes/admin.php')) {
    fwrite(STDERR, "Missing routes/web.php or routes/admin.php. Run from Laravel root.\n");
    exit(1);
}
$code = file_get_contents($file);
if (str_contains($code, "require __DIR__.'/admin.php';")) {
    echo "Admin routes already registered; no change.\n";
    exit(0);
}
$pattern = "~Route::middleware\\(LocalOnly::class\\)->prefix\\('admin'\\)->name\\('admin\\.'\\)->group\\(function\\s*\\(\\)\\s*\\{.*?\\n\\}\\);~s";
$new = preg_replace($pattern, '', $code, -1, $count);
if ($count !== 1) {
    fwrite(STDERR, "Safe installer stopped: expected the previous LocalOnly admin route group. No files changed.\n");
    fwrite(STDERR, "Manually remove that group in routes/web.php and add: require __DIR__.'/admin.php';\n");
    exit(1);
}
$backup = $file.'.before-borrow-phase2-'.date('Ymd-His').'.bak';
if (!copy($file, $backup)) {
    fwrite(STDERR, "Could not create routes backup. No files changed.\n");
    exit(1);
}
$new = rtrim($new)."\n\n// All administrator routes are session-authenticated.\nrequire __DIR__.'/admin.php';\n";
if (file_put_contents($file, $new, LOCK_EX) === false) {
    fwrite(STDERR, "Failed to write routes/web.php. Backup: $backup\n");
    exit(1);
}
echo "Admin routes registered and old local-only group removed.\n";
echo "Backup: $backup\n";
