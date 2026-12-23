<?php

/**
 * Akaunting JalaliDate Installer
 * Target: Akaunting 3.x  (run from the Akaunting root: php installer.php)
 */

if (PHP_SAPI !== 'cli') {
    die("Run this script from the command line only.\n");
}
if (!function_exists('exec') || !function_exists('passthru')) {
    die("❌ Error: 'exec' or 'passthru' functions are disabled on this server.\n");
}

define('MODULE_NAME', 'JalaliDate');
define('MODULE_ALIAS', 'jalali-date');
define('REPO_URL', 'https://github.com/Abdipour/akaunting-jalali-date/archive/refs/heads/main.zip');

function fail(string $message): void
{
    echo "❌ Error: $message\n";
    exit(1);
}

function run(string $command): void
{
    passthru($command, $code);
    if ($code !== 0) {
        fail("Command failed (exit $code): $command");
    }
}

function works(string $command): bool
{
    $output = [];
    exec($command . ' --version 2>&1', $output, $code);
    return $code === 0 && stripos(implode("\n", $output), 'Composer') !== false;
}

/** Returns a usable composer command, downloading composer.phar only once. */
function findComposer(string $basePath): string
{
    $php  = escapeshellarg(PHP_BINARY);
    $home = getenv('HOME') ?: $basePath;
    $phar = $home . '/composer.phar';   // outside public_html

    foreach ([$phar, $basePath . '/composer.phar'] as $file) {
        if (is_file($file) && works("$php " . escapeshellarg($file))) {
            return "$php " . escapeshellarg($file);
        }
    }

    $global = trim((string) exec('command -v composer 2>/dev/null'));
    if ($global !== '' && works(escapeshellarg($global))) {
        return escapeshellarg($global);
    }

    echo "⚠️ Composer not found. Downloading to $phar ...\n";
    if (!copy('https://getcomposer.org/download/latest-stable/composer.phar', $phar)) {
        fail('Could not download composer.phar');
    }
    return "$php " . escapeshellarg($phar);
}

echo "🚀 Starting JalaliDate Installation...\n";

$basePath = getcwd();
$php      = escapeshellarg(PHP_BINARY);

if (!is_file("$basePath/artisan")) {
    fail('artisan not found. Run this script from the Akaunting root directory.');
}

// 1. Back up the core Trait (keep the first, untouched backup)
$traitFile = "$basePath/app/Traits/Modules.php";
if (!is_file($traitFile)) {
    fail("Core file not found at $traitFile");
}
if (!is_file("$traitFile.bak") && !copy($traitFile, "$traitFile.bak")) {
    fail('Could not back up Modules.php');
}

// 2. Download and extract into a temporary folder
echo "📦 Downloading module from GitHub...\n";
$tempPath = "$basePath/storage/jalali_temp";
$zipFile  = "$basePath/storage/jalali_temp.zip";
exec('rm -rf ' . escapeshellarg($tempPath));

if (!copy(REPO_URL, $zipFile)) {
    fail('Download failed.');
}
$zip = new ZipArchive;
if ($zip->open($zipFile) !== true) {
    fail('Failed to open ZIP file.');
}
$zip->extractTo($tempPath);
$zip->close();
unlink($zipFile);

$folders = glob("$tempPath/*", GLOB_ONLYDIR);
if (!$folders) {
    fail('ZIP file is empty.');
}
$newModule = $folders[0];

// 3. Install dependencies BEFORE touching the installed module
echo "⏳ Installing module dependencies...\n";
$composer = findComposer($basePath);
run("$composer install --no-dev --no-interaction --working-dir=" . escapeshellarg($newModule));

// 4. Swap in the new module
$modulePath = "$basePath/modules/" . MODULE_NAME;
if (is_dir($modulePath)) {
    echo "⚠️ Module folder already exists. Replacing...\n";
    exec('rm -rf ' . escapeshellarg($modulePath));
}
if (!rename($newModule, $modulePath)) {
    fail('Could not move the module into /modules.');
}
exec('rm -rf ' . escapeshellarg($tempPath));
echo "[✓] Module files placed in /modules/" . MODULE_NAME . "\n";

// 5. Keep the self-made module from being auto-uninstalled
$content = file_get_contents($traitFile);
if (strpos($content, MODULE_ALIAS) !== false) {
    echo "[✓] Modules Trait is already patched.\n";
} else {
    $search  = "if (\$alias == 'core') {";
    $replace = "if (\$alias == 'core' || \$alias == '" . MODULE_ALIAS . "') {";
    $new     = str_replace($search, $replace, $content, $count);

    if ($count === 0) {
        echo "⚠️ Patch target not found in Modules.php (core has changed). Not patched.\n";
    } elseif (file_put_contents($traitFile, $new) === false) {
        fail("Could not write to $traitFile");
    } else {
        echo "[✓] Modules Trait patched.\n";
    }
}

// 6. Activate
echo "🚀 Activating module...\n";
run("$php artisan module:install " . MODULE_NAME . " 1");
run("$php artisan optimize:clear");

echo "\n✨ INSTALLATION COMPLETE! ✨\n";
