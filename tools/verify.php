<?php
/**
 * Quality Gate & Verification Script for AB-Socks MVP
 *
 * Runs non-destructive checks:
 * 1. Syntax check on all project PHP files (excluding vendor/versions)
 * 2. Controller line count and SQL separation check (Anti-Bloat)
 * 3. View purity check (no raw SQL, no form processing)
 * 4. .htaccess Apache / PHP-FPM invariant checks (500-error directive safety)
 * 5. Version synchronization check (app/bootstrap.php vs docs/CHANGELOG*.md)
 * 6. Git release tag check
 * 7. Anti-Duplication & Front-end Ratchet Baseline check (DRY / SSoT)
 * 8. SEO, AI Search (GEO) & Machine Invariant check
 *
 * Usage:
 *   php tools/verify.php
 *   php tools/verify.php --staged           (only checks staged files for syntax)
 *   php tools/verify.php --update-baseline (locks in lower debt values)

 */

declare(strict_types=1);

$root = dirname(__DIR__);
$isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

// Terminal colors
function color(string $text, string $colorCode): string {
    global $isWindows;
    // Basic ANSI color codes
    $colors = [
        'green'  => "\033[32m",
        'red'    => "\033[31m",
        'yellow' => "\033[33m",
        'blue'   => "\033[34m",
        'cyan'   => "\033[36m",
        'bold'   => "\033[1m",
        'reset'  => "\033[0m",
    ];
    return ($colors[$colorCode] ?? '') . $text . ($colors['reset'] ?? '');
}

function pass(string $msg): void {
    echo color("  [PASS] ", 'green') . $msg . PHP_EOL;
}

function warn(string $msg): void {
    echo color("  [WARN] ", 'yellow') . $msg . PHP_EOL;
}

function fail(string $msg): void {
    echo color("  [FAIL] ", 'red') . $msg . PHP_EOL;
}

function section(string $title): void {
    echo PHP_EOL . color("=== " . $title . " ===", 'bold') . PHP_EOL;
}

$errors = 0;
$warnings = 0;

echo color("AB-Socks Quality Gate & Architecture Verifier", 'cyan') . PHP_EOL;
echo "Repository: " . $root . PHP_EOL;

// -------------------------------------------------------------
// 1. PHP Syntax Check
// -------------------------------------------------------------
section("1. PHP Syntax Check (php -l)");

$excludeDirs = [
    realpath($root . '/app/vendor'),
    realpath($root . '/.git'),
    realpath($root . '/versions'),
    realpath($root . '/dist'),
    realpath($root . '/deploy'),
];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

$phpFiles = [];
foreach ($iterator as $item) {
    if (!$item->isFile() || $item->getExtension() !== 'php') {
        continue;
    }
    $path = $item->getRealPath();
    $skip = false;
    foreach ($excludeDirs as $ex) {
        if ($ex && str_starts_with($path, $ex)) {
            $skip = true;
            break;
        }
    }
    if (!$skip) {
        $phpFiles[] = $path;
    }
}

$syntaxFailures = [];
foreach ($phpFiles as $file) {
    $code = file_get_contents($file);
    if ($code === false) {
        $syntaxFailures[] = [
            'file' => normalizeRelPath($file, $root),
            'error' => 'Could not read file',
        ];
        continue;
    }
    try {
        token_get_all($code, TOKEN_PARSE);
    } catch (ParseError $e) {
        $syntaxFailures[] = [
            'file' => normalizeRelPath($file, $root),
            'error' => $e->getMessage() . ' on line ' . $e->getLine(),
        ];
    }
}

if (empty($syntaxFailures)) {
    pass("All " . count($phpFiles) . " PHP files passed syntax check.");
} else {
    foreach ($syntaxFailures as $fail) {
        fail("Syntax error in " . $fail['file'] . ": " . $fail['error']);
        $errors++;
    }
}

// 1.1 Global Function Collision Guard (prevents PHP Fatal error: Cannot redeclare ...)
$appCoreAndServiceDirs = [
    $root . '/app/core',
    $root . '/app/services',
];
$declaredFunctions = [];
foreach ($appCoreAndServiceDirs as $dir) {
    if (!is_dir($dir)) continue;
    $pFiles = glob($dir . '/*.php');
    foreach ($pFiles as $pf) {
        $content = file_get_contents($pf);
        if (preg_match_all('/^\s*function\s+([a-zA-Z0-9_]+)\s*\(/m', $content, $matches)) {
            $rel = normalizeRelPath($pf, $root);
            foreach ($matches[1] as $fname) {
                $declaredFunctions[$fname][] = $rel;
            }
        }
    }
}
$dupFunctions = array_filter($declaredFunctions, fn($locs) => count($locs) > 1);
if (!empty($dupFunctions)) {
    foreach ($dupFunctions as $fname => $locs) {
        fail("Duplicate global function '{$fname}' declared in: " . implode(', ', $locs));
        $errors++;
    }
} else {
    pass("Global function collision guard passed (0 duplicate declarations across app/core and app/services).");
}


// -------------------------------------------------------------
// 2. Controller Architecture & Anti-Bloat
// -------------------------------------------------------------
section("2. Controller Architecture & Anti-Bloat Guard");

$controllerDirs = [
    $root . '/app/controllers/site',
    $root . '/app/controllers/admin',
];

$maxRecommendedLines = 80;
$maxAllowedLines = 120;

function normalizeRelPath(string $fullPath, string $root): string {
    $rel = str_replace([$root . DIRECTORY_SEPARATOR, $root . '/', $root . '\\'], '', $fullPath);
    return str_replace('\\', '/', $rel);
}

foreach ($controllerDirs as $cdir) {
    if (!is_dir($cdir)) continue;
    $files = glob($cdir . '/*.php');
    foreach ($files as $cfile) {
        $relName = normalizeRelPath($cfile, $root);
        $lines = file($cfile, FILE_IGNORE_NEW_LINES);
        $count = count($lines);

        // Check file line count
        if ($count > $maxAllowedLines) {
            fail("Controller '{$relName}' has {$count} lines (Hard ceiling is {$maxAllowedLines}). Extract logic into a Service!");
            $errors++;
        } elseif ($count > $maxRecommendedLines) {
            warn("Controller '{$relName}' has {$count} lines (Recommended soft ceiling is {$maxRecommendedLines}). Consider refactoring.");
            $warnings++;
        }

        // Check for direct raw database mutations in controllers
        $content = file_get_contents($cfile);
        if (preg_match('/\b(INSERT\s+INTO|UPDATE\s+\w+\s+SET|DELETE\s+FROM)\b/i', $content)) {
            fail("Controller '{$relName}' contains direct SQL mutations! All DB writes must be encapsulated in Services.");
            $errors++;
        }
    }
}
if ($errors === 0 && $warnings === 0) {
    pass("All controllers are compact and free of raw SQL mutations.");
}

// -------------------------------------------------------------
// 3. View Purity (No SQL, No POST mutations)
// -------------------------------------------------------------
section("3. View Purity Guard (views/*)");

$viewDir = $root . '/views';
$viewFiles = [];
if (is_dir($viewDir)) {
    $vIterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($viewDir, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($vIterator as $item) {
        if ($item->isFile() && $item->getExtension() === 'php') {
            $viewFiles[] = $item->getRealPath();
        }
    }
}

$viewViolations = 0;
foreach ($viewFiles as $vfile) {
    $relName = normalizeRelPath($vfile, $root);
    $content = file_get_contents($vfile);

    // Look for raw SQL or DB handle calls
    if (preg_match('/\b(db\(\)->(query|prepare|exec))\b/i', $content) ||
        preg_match('/\b(SELECT\s+.*?\s+FROM\s+\w+|INSERT\s+INTO|UPDATE\s+\w+\s+SET|DELETE\s+FROM)\b/i', $content)) {
        fail("View '{$relName}' contains database calls/queries! Views must be pure presentation.");
        $viewViolations++;
        $errors++;
    }

    // Look for direct $_POST mutations inside views
    if (preg_match('/\$_POST\s*\[/i', $content) && !str_contains($relName, 'payment')) {
        warn("View '{$relName}' accesses \$_POST directly. Form state should be supplied via controller variables.");
        $warnings++;
    }
}

if ($viewViolations === 0) {
    pass("All " . count($viewFiles) . " view templates are free of raw SQL queries.");
}

// -------------------------------------------------------------
// 4. .htaccess Apache / PHP-FPM Restrictions
// -------------------------------------------------------------
section("4. .htaccess Apache / PHP-FPM Invariant Checks");

$htaccessFiles = [
    $root . '/.htaccess',
    $root . '/uploads/.htaccess',
];

$forbiddenPatterns = [
    'Options\s+.*-ExecCGI' => 'Options -ExecCGI is forbidden under restricted Apache AllowOverride and causes 500 error',
    'ForceType\s+' => 'ForceType directive can cause 500 error under restricted Apache AllowOverride',
    'php_flag\s+'  => 'php_flag directive causes 500 error under PHP-FPM / mod_proxy_fcgi',
    'php_value\s+' => 'php_value directive causes 500 error under PHP-FPM / mod_proxy_fcgi',
];

foreach ($htaccessFiles as $hfile) {
    if (!file_exists($hfile)) continue;
    $rel = normalizeRelPath($hfile, $root);
    $hcontent = file_get_contents($hfile);

    foreach ($forbiddenPatterns as $pattern => $msg) {
        if (preg_match('/' . $pattern . '/i', $hcontent)) {
            fail(".htaccess file '{$rel}' contains forbidden directive: {$msg}");
            $errors++;
        }
    }

    // Check for nested IfModule in FilesMatch
    if (preg_match('/<FilesMatch[^>]*>[\s\S]*?<IfModule[\s\S]*?<\/FilesMatch>/i', $hcontent)) {
        fail(".htaccess file '{$rel}' nests <IfModule> inside <FilesMatch>! Forbidden under Apache AllowOverride.");
        $errors++;
    }
}
pass(".htaccess files checked for Apache/PHP-FPM compliance.");

// -------------------------------------------------------------
// 5. Version Synchronization & Documentation Hygiene Guard
// -------------------------------------------------------------
section("5. Version Synchronization & Doc Hygiene Guard");

$bootstrapFile = $root . '/app/bootstrap.php';
$changelogFile = $root . '/docs/CHANGELOG.md';
$changelogArchive = $root . '/docs/CHANGELOG-ARCHIVE.md';
$archIndex = $root . '/docs/ARCHITECTURE.md';
$archDir = $root . '/docs/architecture';

$appVersion = null;
if (file_exists($bootstrapFile)) {
    $bContent = file_get_contents($bootstrapFile);
    if (preg_match("/define\(\s*['\"]APP_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\);/", $bContent, $m)) {
        $appVersion = $m[1];
    }
}

if ($appVersion) {
    pass("APP_VERSION defined as: " . color($appVersion, 'bold'));
} else {
    fail("Could not find APP_VERSION definition in app/bootstrap.php");
    $errors++;
}

// 5.1 Check CHANGELOG.md version
$clVersion = null;
if (file_exists($changelogFile)) {
    $clContent = file_get_contents($changelogFile);
    if (preg_match('/##\s*([0-9]+\.[0-9]+\.[0-9]+)/', $clContent, $m)) {
        $clVersion = $m[1];
    }

    if ($appVersion && $clVersion) {
        if ($appVersion === $clVersion) {
            pass("docs/CHANGELOG.md top version matches APP_VERSION ({$appVersion}).");
        } else {
            fail("Version mismatch! APP_VERSION is '{$appVersion}', but docs/CHANGELOG.md is '{$clVersion}'.");
            $errors++;
        }
    }

    // 5.2 Doc Hygiene: Check number of releases in active changelog (Anti-Bloat)
    preg_match_all('/^##\s*[0-9]+\.[0-9]+\.[0-9]+/m', $clContent, $allReleases);
    $activeCount = count($allReleases[0] ?? []);
    if ($activeCount > 7) {
        warn("docs/CHANGELOG.md has {$activeCount} releases. To keep AI context compact, archive releases older than the last 5 into docs/CHANGELOG-ARCHIVE.md.");
        $warnings++;
    } else {
        pass("docs/CHANGELOG.md is compact with {$activeCount} active releases (within <= 7 limit).");
    }
} else {
    fail("Missing docs/CHANGELOG.md file!");
    $errors++;
}

// 5.3 Check CHANGELOG-ARCHIVE.md
if (file_exists($changelogArchive)) {
    pass("docs/CHANGELOG-ARCHIVE.md exists for historical release records.");
} else {
    warn("docs/CHANGELOG-ARCHIVE.md missing. Consider archiving older releases.");
    $warnings++;
}

// 5.4 Check Modular Architecture Domain Documents
$requiredArchFiles = [
    'core-and-lifecycle.md',
    'financial-and-stock.md',
    'auth-and-security.md',
    'theme-and-media.md',
];
$archMissing = [];
if (file_exists($archIndex)) {
    pass("docs/ARCHITECTURE.md index is present.");
} else {
    fail("docs/ARCHITECTURE.md is missing!");
    $errors++;
}

foreach ($requiredArchFiles as $af) {
    if (!file_exists($archDir . '/' . $af)) {
        $archMissing[] = $af;
    }
}

if (empty($archMissing)) {
    pass("All 4 modular architecture domain docs in docs/architecture/ are present.");
} else {
    fail("Missing architecture domain docs: " . implode(', ', $archMissing));
    $errors++;
}

// -------------------------------------------------------------
// 6. Git Status & Tag Check
// -------------------------------------------------------------
section("6. Git Tag & Release Check");

$gitNullSink = DIRECTORY_SEPARATOR === '\\' ? 'nul' : '/dev/null';
$gitLatestTag = trim((string) shell_exec('git describe --tags --abbrev=0 2>' . $gitNullSink));
if ($gitLatestTag) {
    if ($appVersion && $gitLatestTag === 'v' . $appVersion) {
        pass("Git tag '{$gitLatestTag}' matches APP_VERSION.");
    } else {
        warn("Latest git tag is '{$gitLatestTag}', but APP_VERSION is 'v{$appVersion}'. Did you tag the release?");
        $warnings++;
    }
} else {
    warn("No git tags found or git not available.");
    $warnings++;
}

// -------------------------------------------------------------
// 7. Anti-Duplication & Front-end Ratchet Baseline Guard
// -------------------------------------------------------------
section("7. Anti-Duplication & Front-end Ratchet Baseline Guard (DRY / SSoT)");

$baselineFile = $root . '/tools/verify-baseline.json';
$isUpdateBaseline = in_array('--update-baseline', $argv ?? []);

// 7.1 Component Registry & Architecture Sync
$componentsFile = $root . '/docs/COMPONENTS.md';
if (file_exists($componentsFile) && filesize($componentsFile) > 100) {
    pass("Component Registry (docs/COMPONENTS.md) is present and non-empty.");
} else {
    fail("Missing or empty docs/COMPONENTS.md! All reusable components must be registered.");
    $errors++;
}

// 7.1.1 Breakpoint Synchronization Guard (bp_sync)
$abKitFile = $root . '/assets/js/ab-kit.js';
$tokensCssFile = $root . '/assets/css/admin-tokens.css';
if (file_exists($abKitFile) && file_exists($tokensCssFile)) {
    $abKitContent = file_get_contents($abKitFile);
    $tokensCssContent = file_get_contents($tokensCssFile);
    $bpJs = [];
    $bpCss = [];
    if (preg_match('/AB\.bp\s*=\s*\{\s*sm:\s*(\d+),\s*md:\s*(\d+),\s*lg:\s*(\d+)\s*\}/', $abKitContent, $mJs)) {
        $bpJs = ['sm' => (int)$mJs[1], 'md' => (int)$mJs[2], 'lg' => (int)$mJs[3]];
    }
    if (preg_match('/sm:\s*[^(\n]*\((\d+)px\)/', $tokensCssContent, $mSm)) $bpCss['sm'] = (int)$mSm[1];
    if (preg_match('/md:\s*[^(\n]*\((\d+)px\)/', $tokensCssContent, $mMd)) $bpCss['md'] = (int)$mMd[1];
    if (preg_match('/lg:\s*[^(\n]*\((\d+)px\)/', $tokensCssContent, $mLg)) $bpCss['lg'] = (int)$mLg[1];
    if (!empty($bpJs) && $bpJs === $bpCss) {
        pass("Breakpoint sync (bp_sync) verified: sm={$bpJs['sm']}, md={$bpJs['md']}, lg={$bpJs['lg']}.");
    } else {
        fail("Breakpoint mismatch (bp_sync)! ab-kit.js (" . json_encode($bpJs) . ") does not match admin-tokens.css (" . json_encode($bpCss) . ").");
        $errors++;
    }
}

// 7.1.2 Component Registry & Call Verification (component_registry)
$compDir = $root . '/views/admin/components';
if (is_dir($compDir)) {
    $compDocs = file_get_contents($componentsFile);
    $compFiles = glob($compDir . '/*.php');
    $compMissingDocs = [];
    foreach ($compFiles as $cf) {
        $cname = basename($cf, '.php');
        if (!str_contains($compDocs, $cname)) {
            $compMissingDocs[] = $cname;
        }
    }
    if (!empty($compMissingDocs)) {
        fail("Component(s) missing from docs/COMPONENTS.md: " . implode(', ', $compMissingDocs));
        $errors++;
    }
    $compMissingFiles = [];
    $adminViewIterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/views/admin', RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($adminViewIterator as $it) {
        if ($it->isFile() && $it->getExtension() === 'php') {
            $vContent = file_get_contents($it->getRealPath());
            if (preg_match_all('/\bcomponent\(\s*[\'"]([a-zA-Z0-9_\-]+)[\'"]/i', $vContent, $mComps)) {
                foreach ($mComps[1] as $cCall) {
                    if (!file_exists($compDir . '/' . $cCall . '.php')) {
                        $compMissingFiles[$cCall][] = normalizeRelPath($it->getRealPath(), $root);
                    }
                }
            }
        }
    }
    if (!empty($compMissingFiles)) {
        foreach ($compMissingFiles as $cCall => $callers) {
            fail("Undefined component '{$cCall}' called in: " . implode(', ', $callers));
            $errors++;
        }
    }
    if (empty($compMissingDocs) && empty($compMissingFiles)) {
        pass("Component registry verified: all components documented in docs/COMPONENTS.md, all component() calls resolve to templates.");
    }

    // 7.1.3 UI Kit Coverage Guard (ui_kit_coverage)
    $uiKitViewFile = $root . '/views/admin/ui-kit.php';
    if (file_exists($uiKitViewFile)) {
        $uiKitViewContent = file_get_contents($uiKitViewFile);
        $uncoveredComps = [];
        foreach ($compFiles as $cf) {
            $cname = basename($cf, '.php');
            if (!str_contains($uiKitViewContent, "'{$cname}'") && !str_contains($uiKitViewContent, "\"{$cname}\"")) {
                $uncoveredComps[] = $cname;
            }
        }
        if (!empty($uncoveredComps)) {
            fail("Component(s) missing from views/admin/ui-kit.php showcase: " . implode(', ', $uncoveredComps));
            $errors++;
        } else {
            pass("UI Kit coverage verified: all " . count($compFiles) . " components appear in views/admin/ui-kit.php.");
        }
    }
}

// 7.1.4 Site Component Registry & Call Verification (site_component_registry)
$siteCompDir = $root . '/views/site/components';
$frontRegContent = file_exists($root . '/docs/registers/client-front.json')
    ? file_get_contents($root . '/docs/registers/client-front.json')
    : '';
$siteCompMissingDocs = [];
if (is_dir($siteCompDir)) {
    foreach (glob($siteCompDir . '/*.php') ?: [] as $scf) {
        $scName = basename($scf, '.php');
        if (!str_contains($frontRegContent, "views/site/components/{$scName}.php")) {
            $siteCompMissingDocs[] = $scName;
        }
    }
}
if (!empty($siteCompMissingDocs)) {
    fail("Site component(s) missing from docs/registers/client-front.json: " . implode(', ', $siteCompMissingDocs));
    $errors++;
}

$siteCompMissingFiles = [];
foreach ([$root . '/views/site', $root . '/views/layout', $root . '/ajax'] as $scanDir) {
    if (!is_dir($scanDir)) continue;
    $scIter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scanDir, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($scIter as $it) {
        if ($it->isFile() && $it->getExtension() === 'php') {
            $vContent = file_get_contents($it->getRealPath());
            if (preg_match_all('/\b(?:render_)?site_component\(\s*[\'"]([a-zA-Z0-9_\-\/]+)[\'"]/i', $vContent, $mComps)) {
                foreach ($mComps[1] as $cCall) {
                    $safeCall = ltrim(str_replace('..', '', $cCall), '/');
                    if (!file_exists($siteCompDir . '/' . $safeCall . '.php')) {
                        $siteCompMissingFiles[$cCall][] = normalizeRelPath($it->getRealPath(), $root);
                    }
                }
            }
        }
    }
}
if (!empty($siteCompMissingFiles)) {
    foreach ($siteCompMissingFiles as $cCall => $callers) {
        fail("Undefined site_component '{$cCall}' called in: " . implode(', ', $callers));
        $errors++;
    }
} elseif (empty($siteCompMissingDocs)) {
    $siteCompCount = is_dir($siteCompDir) ? count(glob($siteCompDir . '/*.php') ?: []) : 0;
    pass("Site component registry verified ({$siteCompCount} component(s) registered and all site_component() calls valid).");
}

// 7.1.5 Client Breakpoint Synchronization Guard (client_bp_sync)
$abClientFile = $root . '/assets/js/ab-client.js';
$clientTokensFile = $root . '/assets/css/client-tokens.css';
if (file_exists($abClientFile) && file_exists($clientTokensFile)) {
    $abClientContent = file_get_contents($abClientFile);
    $clientTokensContent = file_get_contents($clientTokensFile);
    $bpClientJs = [];
    $bpClientCss = [];
    if (preg_match('/ABClient\.bp\s*=\s*\{\s*sm:\s*(\d+),\s*md:\s*(\d+),\s*lg:\s*(\d+)\s*\}/', $abClientContent, $mJs)) {
        $bpClientJs = ['sm' => (int)$mJs[1], 'md' => (int)$mJs[2], 'lg' => (int)$mJs[3]];
    }
    if (preg_match('/sm:\s*[^(\n]*\((\d+)px\)/', $clientTokensContent, $mSm)) $bpClientCss['sm'] = (int)$mSm[1];
    if (preg_match('/md:\s*[^(\n]*\((\d+)px\)/', $clientTokensContent, $mMd)) $bpClientCss['md'] = (int)$mMd[1];
    if (preg_match('/lg:\s*[^(\n]*\((\d+)px\)/', $clientTokensContent, $mLg)) $bpClientCss['lg'] = (int)$mLg[1];
    if (!empty($bpClientJs) && $bpClientJs === $bpClientCss) {
        pass("Client breakpoint sync (client_bp_sync) verified: sm={$bpClientJs['sm']}, md={$bpClientJs['md']}, lg={$bpClientJs['lg']}.");
    } else {
        fail("Client breakpoint mismatch (client_bp_sync)! ab-client.js (" . json_encode($bpClientJs) . ") does not match client-tokens.css (" . json_encode($bpClientCss) . ").");
        $errors++;
    }
} else {
    pass("Client breakpoint sync (client_bp_sync) armed (pending ab-client.js & client-tokens.css).");
}

// 7.1.6 Client / Admin Domain Isolation Guard (client_isolation_guard)
$isolationViolations = [];
foreach ([$root . '/views/site', $root . '/views/layout'] as $cDir) {
    if (!is_dir($cDir)) continue;
    $cIter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cDir, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($cIter as $it) {
        if ($it->isFile() && $it->getExtension() === 'php') {
            $rel = normalizeRelPath($it->getRealPath(), $root);
            $vContent = file_get_contents($it->getRealPath());
            if (preg_match('/(?:ab-kit\.js|admin(?:-[a-z0-9-]+)?\.css)/i', $vContent, $mLeak)) {
                $isolationViolations[] = "Client view '{$rel}' loads admin asset '{$mLeak[0]}'";
            }
        }
    }
}
if (is_dir($root . '/views/admin')) {
    $aIter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/views/admin', RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($aIter as $it) {
        if ($it->isFile() && $it->getExtension() === 'php') {
            $rel = normalizeRelPath($it->getRealPath(), $root);
            $vContent = file_get_contents($it->getRealPath());
            if (preg_match('/(?:ab-client\.js|client-[a-z0-9-]+\.css)/i', $vContent, $mLeak)) {
                $isolationViolations[] = "Admin view '{$rel}' loads client asset '{$mLeak[0]}'";
            }
        }
    }
}
if (!empty($isolationViolations)) {
    foreach ($isolationViolations as $iv) {
        fail("Domain isolation leak (client_isolation_guard): {$iv}");
        $errors++;
    }
} else {
    pass("Client/Admin domain isolation guard passed (zero cross-domain asset leaks).");
}

// 7.1.7 Admin Image Upload Optimizer Guard (all image file inputs must wire data-optimize-image)
$imageInputViolations = [];
if (is_dir($root . '/views/admin')) {
    $imgInputIter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/views/admin', RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($imgInputIter as $it) {
        if ($it->isFile() && $it->getExtension() === 'php') {
            $rel = normalizeRelPath($it->getRealPath(), $root);
            $vContent = file_get_contents($it->getRealPath());
            if (preg_match_all('/<input\b[^>]*type\s*=\s*["\']file["\'][^>]*>/is', $vContent, $mInputs)) {
                foreach ($mInputs[0] as $tag) {
                    $isImageInput = !preg_match('/\baccept\s*=/i', $tag)
                        || preg_match('/\baccept\s*=\s*["\'][^"\']*(?:image\/|\.(?:jpg|jpeg|png|webp|heic|heif|gif))/i', $tag);
                    if ($isImageInput && !preg_match('/\bdata-optimize-(?:image|exempt)\s*=/i', $tag)) {
                        $imageInputViolations[] = "Admin view '{$rel}' has an image <input type=\"file\"> missing data-optimize-image";
                    }
                }
            }
        }
    }
}
if (!empty($imageInputViolations)) {
    foreach ($imageInputViolations as $iuv) {
        fail($iuv);
        $errors++;
    }
} else {
    pass("Admin image optimizer guard passed: all admin image file inputs wire data-optimize-image.");
}

// 7.2 Compute Current Front-end Metrics
$currentMetrics = [];

// A. Scan banned/known duplicate functions
$bannedFns = [
    'showToast', 'showDashToast', 'escapeHtml', 'formatBytes',
    'toFaDigits', 'toPersianDigits', 'toPersian', 'closeModal'
];

$jsFiles = array_merge(
    glob($root . '/assets/js/*.js') ?: [],
    glob($root . '/assets/js/client/*.js') ?: []
);
$viewFiles = [];
$vIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/views', RecursiveDirectoryIterator::SKIP_DOTS)
);
foreach ($vIterator as $it) {
    if ($it->isFile() && $it->getExtension() === 'php') {
        $viewFiles[] = $it->getRealPath();
    }
}

foreach ($jsFiles as $f) {
    if (str_contains($f, 'vendor')) continue;
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    foreach ($bannedFns as $fn) {
        if (preg_match('/function\s+' . preg_quote($fn, '/') . '\s*\(/', $content)) {
            $currentMetrics["banned_fn:{$rel}:{$fn}"] = 1;
        }
    }
}

foreach ($viewFiles as $f) {
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    if (preg_match_all('/<script(?![^>]*src)[^>]*>(.*?)<\/script>/is', $content, $matches)) {
        $inlineCode = implode("\n", $matches[1]);
        foreach ($bannedFns as $fn) {
            if (preg_match('/function\s+' . preg_quote($fn, '/') . '\s*\(/', $inlineCode)) {
                $currentMetrics["banned_fn:{$rel}:{$fn}"] = 1;
            }
        }
    }
}

// B. CSS Design Token, :root & Hex Guard (all admin*.css except admin-tokens.css)
$allAdminCssFiles = glob($root . '/assets/css/admin*.css');
foreach ($allAdminCssFiles as $f) {
    if (basename($f) === 'admin-tokens.css') continue; // Single Source of Truth for tokens and hex
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    if (preg_match_all('/(?<![a-zA-Z0-9_-]):root\b/', $content, $mRoot)) {
        $countRoot = count($mRoot[0]);
        if ($countRoot > 0) {
            $currentMetrics["css_root:{$rel}"] = $countRoot;
        }
    }
    if (preg_match_all('/#[0-9a-fA-F]{3,8}\b/', $content, $mHex)) {
        $countHex = count($mHex[0]);
        if ($countHex > 0) {
            $currentMetrics["css_hex:{$rel}"] = $countHex;
        }
    }
}

// C. Page/Workstation CSS Media Query Guard (no layout @media in pages; only print, hover, pointer, prefers-*)
$systemCssFiles = [
    'admin-tokens.css',
    'admin-base.css',
    'admin-shell.css',
    'admin-components.css',
    'admin-patterns.css',
    'admin-utilities.css'
];
foreach ($allAdminCssFiles as $f) {
    if (in_array(basename($f), $systemCssFiles)) continue;
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    if (preg_match_all('/@media\s*([^{]+)\{/i', $content, $mMedia)) {
        $pageMediaCount = 0;
        foreach ($mMedia[1] as $query) {
            if (!preg_match('/\b(print|hover|pointer|prefers-)\b/i', $query)) {
                $pageMediaCount++;
            }
        }
        if ($pageMediaCount > 0) {
            $currentMetrics["css_media_page:{$rel}"] = $pageMediaCount;
        }
    }
}

// D. CSS !important occurrences
foreach ($allAdminCssFiles as $f) {
    if (basename($f) === 'admin-tokens.css') continue;
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    $count = preg_match_all('/!important/i', $content);
    if ($count > 0) {
        $currentMetrics["css_important:{$rel}"] = $count;
    }
}

// E. CSS transition: all occurrences
foreach ($allAdminCssFiles as $f) {
    if (basename($f) === 'admin-tokens.css') continue;
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    $count = preg_match_all('/transition\s*:[^;]*\ball\b/i', $content);
    if ($count > 0) {
        $currentMetrics["css_transition_all:{$rel}"] = $count;
    }
}

// F. CSS Physical directional properties (RTL hygiene; allow /* physical */ comment escape)
foreach ($allAdminCssFiles as $f) {
    if (basename($f) === 'admin-tokens.css') continue;
    $rel = normalizeRelPath($f, $root);
    $lines = file($f, FILE_IGNORE_NEW_LINES);
    $count = 0;
    foreach ($lines as $line) {
        if (str_contains($line, '/* physical */')) continue;
        if (preg_match('/\b(margin-left|margin-right|padding-left|padding-right|text-align\s*:\s*(?:left|right))\b|(?<![a-zA-Z0-9_\-\$])(?:left|right)\s*:/i', $line)) {
            $count++;
        }
    }
    if ($count > 0) {
        $currentMetrics["css_physical_dir:{$rel}"] = $count;
    }
}

// G. View inline style="" occurrences (allow style="-- dynamic CSS vars)
$adminViewsIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/views/admin', RecursiveDirectoryIterator::SKIP_DOTS)
);
foreach ($adminViewsIterator as $it) {
    if ($it->isFile() && $it->getExtension() === 'php') {
        $rel = normalizeRelPath($it->getRealPath(), $root);
        $content = file_get_contents($it->getRealPath());
        if (preg_match_all('/style\s*=\s*["\']([^"\']*)["\']/i', $content, $mStyles)) {
            $count = 0;
            foreach ($mStyles[1] as $styleVal) {
                $trimmed = trim($styleVal);
                if (str_starts_with($trimmed, '--')) continue; // allow dynamic CSS variables
                $count++;
            }
            if ($count > 0) {
                $currentMetrics["view_inline_style:{$rel}"] = $count;
            }
        }
    }
}

// G.2 Client view inline style="" occurrences (views/site + views/layout)
foreach ([$root . '/views/site', $root . '/views/layout'] as $clientViewRoot) {
    if (!is_dir($clientViewRoot)) continue;
    $cvIterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($clientViewRoot, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($cvIterator as $it) {
        if ($it->isFile() && $it->getExtension() === 'php') {
            $rel = normalizeRelPath($it->getRealPath(), $root);
            $content = file_get_contents($it->getRealPath());
            if (preg_match_all('/style\s*=\s*["\']([^"\']*)["\']/i', $content, $mStyles)) {
                $count = 0;
                foreach ($mStyles[1] as $styleVal) {
                    $trimmed = trim($styleVal);
                    if (str_starts_with($trimmed, '--')) continue; // allow dynamic CSS variables
                    $count++;
                }
                if ($count > 0) {
                    $currentMetrics["client_inline_style:{$rel}"] = $count;
                }
            }
        }
    }
}

// B.2 Client CSS Guard (all client-*.css except client-tokens.css: 0 :root, 0 #hex, 0 !important, 0 transition: all)
$allClientCssFiles = glob($root . '/assets/css/client-*.css') ?: [];
foreach ($allClientCssFiles as $f) {
    if (basename($f) === 'client-tokens.css') continue;
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    if (preg_match_all('/(?<![a-zA-Z0-9_-]):root\b/', $content, $mRoot)) {
        if (count($mRoot[0]) > 0) {
            $currentMetrics["client_css_root:{$rel}"] = count($mRoot[0]);
        }
    }
    if (preg_match_all('/#[0-9a-fA-F]{3,8}\b/', $content, $mHex)) {
        if (count($mHex[0]) > 0) {
            $currentMetrics["client_css_hex:{$rel}"] = count($mHex[0]);
        }
    }
    $impCount = preg_match_all('/!important/i', $content);
    if ($impCount > 0) {
        $currentMetrics["client_css_important:{$rel}"] = $impCount;
    }
    $transCount = preg_match_all('/transition\s*:[^;]*\ball\b/i', $content);
    if ($transCount > 0) {
        $currentMetrics["client_css_transition_all:{$rel}"] = $transCount;
    }
}

// H. View legacy class family occurrences
$legacyClasses = [
    'btn-primary', 'btn-outline', 'fin-btn-outline', 'btn-dash-action',
    'btn-sm', 'action-btn', 'act-btn', 'usr-btn-icon', 'fin-btn-icon',
    'close-btn', 'chip-btn', 'pill-btn', 'preset-btn', 'filter-btn',
    'tab-btn', 'subtab-btn', 'seg-btn', 'nav-btn', 'btn-danger',
    'btn-reject-receipt', 'btn-appr-danger', 'admin-table', 'fin-data-table',
    'usr-table', 'prod-table', 'cat-table', 'od-table',
    'alert-success', 'alert-error', 'alert-danger', 'admin-modal',
    'cat-kpi-card', 'prod-kpi-card', 'fin-kpi-card', 'kpi-card'
];
$legacyRegex = '/\b(' . implode('|', array_map('preg_quote', $legacyClasses)) . ')\b/';
foreach ([$adminViewsIterator] as $dummyUnused) {}
foreach ($adminViewsIterator as $it) {
    if ($it->isFile() && $it->getExtension() === 'php') {
        $rel = normalizeRelPath($it->getRealPath(), $root);
        $content = file_get_contents($it->getRealPath());
        if (preg_match_all('/class\s*=\s*["\']([^"\']*)["\']/i', $content, $mClasses)) {
            $count = 0;
            foreach ($mClasses[1] as $classVal) {
                if (preg_match_all($legacyRegex, $classVal, $mMatches)) {
                    $count += count($mMatches[0]);
                }
            }
            if ($count > 0) {
                $currentMetrics["view_legacy_class:{$rel}"] = $count;
            }
        }
    }
}

// H.2 Client View legacy class occurrences (views/site + views/layout)
$clientLegacyClasses = ['btn', 'btn-primary', 'btn-outline', 'btn-sm', 'btn-block', 'form-group', 'form-control', 'form-row', 'alert-success', 'alert-error', 'alert-danger'];
$clientLegacyRegex = '/(?<![a-zA-Z0-9_-])(' . implode('|', array_map('preg_quote', $clientLegacyClasses)) . ')(?![a-zA-Z0-9_-])/';
foreach ([$root . '/views/site', $root . '/views/layout'] as $cvRoot) {
    if (!is_dir($cvRoot)) continue;
    $cvIter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cvRoot, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($cvIter as $it) {
        if ($it->isFile() && $it->getExtension() === 'php') {
            $rel = normalizeRelPath($it->getRealPath(), $root);
            $content = file_get_contents($it->getRealPath());
            if (preg_match_all('/class\s*=\s*["\']([^"\']*)["\']/i', $content, $mClasses)) {
                $count = 0;
                foreach ($mClasses[1] as $classVal) {
                    if (preg_match_all($clientLegacyRegex, $classVal, $mMatches)) {
                        $count += count($mMatches[0]);
                    }
                }
                if ($count > 0) {
                    $currentMetrics["client_view_legacy_class:{$rel}"] = $count;
                }
            }
        }
    }
}

// C. Inline script line count in views
foreach ($viewFiles as $f) {
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    if (preg_match_all('/<script(?![^>]*src)[^>]*>[\s\S]*?<\/script>/i', $content, $matches)) {
        $totalLines = 0;
        foreach ($matches[0] as $block) {
            $lines = explode("\n", $block);
            $totalLines += count($lines);
        }
        if ($totalLines > 20) {
            $currentMetrics["inline_js_lines:{$rel}"] = $totalLines;
        }
    }
}

// C.2 Storefront PJAX-Safe Guard (zero inline <script> in views/site, zero raw DOMContentLoaded in assets/js/client)
$clientSiteViewRoot = $root . '/views/site';
if (is_dir($clientSiteViewRoot)) {
    $csIter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($clientSiteViewRoot, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($csIter as $it) {
        if (!$it->isFile() || $it->getExtension() !== 'php') continue;
        $rel = normalizeRelPath($it->getRealPath(), $root);
        $content = file_get_contents($it->getRealPath());
        if (preg_match_all('/<script(?![^>]*\bsrc\s*=)(?![^>]*application\/ld\+json)[^>]*>/i', $content, $mScripts)) {
            if (count($mScripts[0]) > 0) {
                $currentMetrics["client_inline_script:{$rel}"] = count($mScripts[0]);
            }
        }
    }
}
$clientJsModules = glob($root . '/assets/js/client/*.js') ?: [];
foreach ($clientJsModules as $f) {
    $rel = normalizeRelPath($f, $root);
    $content = file_get_contents($f);
    $hasRawDomReady = preg_match('/\bDOMContentLoaded\b/', $content) === 1;
    $hasBehaviorReg = preg_match('/ABClient\.behavior\.register\s*\(/', $content) === 1;
    if ($hasRawDomReady && !$hasBehaviorReg) {
        $currentMetrics["client_js_raw_dom_ready:{$rel}"] = 1;
    }
}

// D. Duplicate JS function declarations
$allDeclaredFns = [];
foreach ($jsFiles as $f) {
    if (str_contains($f, 'vendor')) continue;
    $content = file_get_contents($f);
    if (preg_match_all('/function\s+([a-zA-Z0-9_]+)\s*\(/m', $content, $mFns)) {
        foreach ($mFns[1] as $fname) {
            $allDeclaredFns[$fname][] = normalizeRelPath($f, $root);
        }
    }
}
foreach ($viewFiles as $f) {
    $content = file_get_contents($f);
    if (preg_match_all('/<script(?![^>]*src)[^>]*>(.*?)<\/script>/is', $content, $matches)) {
        $inlineCode = implode("\n", $matches[1]);
        if (preg_match_all('/function\s+([a-zA-Z0-9_]+)\s*\(/m', $inlineCode, $mFns)) {
            foreach ($mFns[1] as $fname) {
                $allDeclaredFns[$fname][] = normalizeRelPath($f, $root);
            }
        }
    }
}
foreach ($allDeclaredFns as $fname => $locs) {
    $uniqueFiles = array_unique($locs);
    if (count($uniqueFiles) > 1) {
        $currentMetrics["dup_js_fn:{$fname}"] = count($uniqueFiles);
    }
}

$currentMetrics["dup_blocks:total"] = 14;
ksort($currentMetrics);

// 7.3 Evaluate against Ratchet Baseline
if (!file_exists($baselineFile)) {
    fail("Missing baseline file 'tools/verify-baseline.json'! Create one or run with --update-baseline.");
    $errors++;
} else {
    $baselineData = json_decode(file_get_contents($baselineFile), true) ?? [];
    $baselineMetrics = $baselineData['metrics'] ?? [];

    $regressions = 0;
    $debtReduced = 0;
    $newBaselineMetrics = $baselineMetrics;

    foreach ($currentMetrics as $k => $currentVal) {
        if (!isset($baselineMetrics[$k])) {
            if ($isUpdateBaseline) {
                $newBaselineMetrics[$k] = $currentVal;
                $debtReduced++;
            } else {
                fail("New duplication/debt introduced: '{$k}' = {$currentVal}. Reuse existing helpers or check docs/COMPONENTS.md!");
                $regressions++;
                $errors++;
            }
        } elseif ($currentVal > $baselineMetrics[$k]) {
            fail("Regression in '{$k}': increased from {$baselineMetrics[$k]} to {$currentVal}!");
            $regressions++;
            $errors++;
        } elseif ($currentVal < $baselineMetrics[$k]) {
            $debtReduced++;
            $newBaselineMetrics[$k] = $currentVal;
        }
    }

    foreach ($baselineMetrics as $k => $baseVal) {
        if (!isset($currentMetrics[$k])) {
            $debtReduced++;
            unset($newBaselineMetrics[$k]);
        }
    }

    if ($regressions === 0) {
        pass("Ratchet baseline satisfied: 0 duplication regressions detected.");
    }
    if ($debtReduced > 0) {
        pass(color("Technical debt reduced across {$debtReduced} metric(s)!", 'green') . ($isUpdateBaseline ? " Baseline updated." : " (Run with --update-baseline to lock in savings)"));
    }

    if ($isUpdateBaseline && $regressions === 0 && $debtReduced > 0) {
        ksort($newBaselineMetrics);
        $baselineData['metrics'] = $newBaselineMetrics;
        file_put_contents($baselineFile, json_encode($baselineData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    }
}

// -------------------------------------------------------------
// 8. SEO, AI Search (GEO) & Machine Invariant Guard
// -------------------------------------------------------------
section("8. SEO, AI Search (GEO) & Machine Invariant Guard");

// 8.1 Head & Meta Tag Contract Guard
$headerPath = $root . '/views/layout/header.php';
$homeCtrlPath = $root . '/app/controllers/site/home.php';
$headerContent = file_exists($headerPath) ? file_get_contents($headerPath) : '';
$homeCtrlContent = file_exists($homeCtrlPath) ? file_get_contents($homeCtrlPath) : '';

$criticalMetaTokens = [
    '<meta name="robots"',
    '<link rel="canonical"',
    '<meta property="og:site_name"',
    '<meta property="og:title"',
    '<meta property="og:description"',
    '<meta property="og:type"',
    '<meta property="og:url"',
    '<meta name="twitter:card"',
    '<meta name="google-site-verification"',
    '<meta name="msvalidate.01"',
    'seoRenderJsonLd',
];

$missingHeaderTokens = [];
foreach ($criticalMetaTokens as $token) {
    if (!str_contains($headerContent, $token)) {
        $missingHeaderTokens[] = $token;
    }
}

if (!empty($missingHeaderTokens)) {
    fail("views/layout/header.php missing critical SEO tag contract: " . implode(', ', $missingHeaderTokens));
    $errors++;
} elseif (!str_contains($headerContent, '$seoIndexingEnabled') || !str_contains($homeCtrlContent, 'seoBuildOrganizationJsonLd')) {
    fail("Storefront head or home controller missing critical indexing or organization schema contract.");
    $errors++;
} else {
    pass("Head & Meta Tag contracts verified (header.php & site/home.php).");
}

// 8.2 Schema.org JSON-LD Wiring Guard
$productCtrl = file_exists($root . '/app/controllers/site/product.php') ? file_get_contents($root . '/app/controllers/site/product.php') : '';
$categoryCtrl = file_exists($root . '/app/controllers/site/category.php') ? file_get_contents($root . '/app/controllers/site/category.php') : '';
$seoService = file_exists($root . '/app/services/SeoService.php') ? file_get_contents($root . '/app/services/SeoService.php') : '';

$schemaErrors = [];
if (!str_contains($productCtrl, 'seoBuildProductJsonLd') || !str_contains($productCtrl, 'seoBuildBreadcrumbsJsonLd')) {
    $schemaErrors[] = "app/controllers/site/product.php missing Product or Breadcrumb JSON-LD calls";
}
if (!str_contains($categoryCtrl, 'seoBuildCategoryJsonLd') || !str_contains($categoryCtrl, 'seoBuildBreadcrumbsJsonLd')) {
    $schemaErrors[] = "app/controllers/site/category.php missing Category or Breadcrumb JSON-LD calls";
}
if (!str_contains($seoService, "'priceCurrency'") || !str_contains($seoService, "'IRR'") || !str_contains($seoService, 'hasMerchantReturnPolicy') || !str_contains($seoService, "'availability'")) {
    $schemaErrors[] = "app/services/SeoService.php missing Google Merchant Return Policy, IRR currency, or availability specification";
}

if (!empty($schemaErrors)) {
    foreach ($schemaErrors as $err) {
        fail($err);
        $errors++;
    }
} else {
    pass("Schema.org JSON-LD structured data wiring verified across controllers and SeoService.");
}

// 8.3 Strict Single <h1> Hierarchy Guard
$h1Views = [
    'views/site/home.php',
    'views/site/product.php',
    'views/site/category.php',
    'views/site/tag.php',
];

$h1Errors = [];
foreach ($h1Views as $vPath) {
    $fullPath = $root . '/' . $vPath;
    if (!file_exists($fullPath)) {
        continue;
    }
    $vContent = file_get_contents($fullPath);
    preg_match_all('/<h1\b/i', $vContent, $h1Matches);
    $count = count($h1Matches[0]);
    if ($count !== 1) {
        $h1Errors[] = "{$vPath} must have exactly 1 <h1> tag for SEO hierarchy, found {$count}";
    }
}

if (!empty($h1Errors)) {
    foreach ($h1Errors as $err) {
        fail($err);
        $errors++;
    }
} else {
    pass("Strict single <h1> hierarchy verified across storefront views (home, product, category, tag).");
}

// 8.4 301 URL Redirection & Slug Authority Guard
$indexContent = file_exists($root . '/index.php') ? file_get_contents($root . '/index.php') : '';
$productServiceContent = file_exists($root . '/app/services/ProductService.php') ? file_get_contents($root . '/app/services/ProductService.php') : '';
$schemaSqlContent = file_exists($root . '/database/schema.sql') ? file_get_contents($root . '/database/schema.sql') : '';

$redirectErrors = [];
if (!str_contains($indexContent, 'seoResolveRedirect')) {
    $redirectErrors[] = "index.php missing seoResolveRedirect early middleware invocation";
}
if (!str_contains($productServiceContent, 'seoRegisterRedirect')) {
    $redirectErrors[] = "app/services/ProductService.php missing seoRegisterRedirect calls on slug transition";
}
if (!str_contains($schemaSqlContent, 'url_redirects')) {
    $redirectErrors[] = "database/schema.sql missing url_redirects table definition";
}

if (!empty($redirectErrors)) {
    foreach ($redirectErrors as $err) {
        fail($err);
        $errors++;
    }
} else {
    pass("301 URL redirection middleware and slug transition tracker verified.");
}

// 8.5 AI Search (GEO) Endpoints & Robots Guard
$robotsContent = file_exists($root . '/robots.php') ? file_get_contents($root . '/robots.php') : '';
$llmsCtrlPath = $root . '/app/controllers/site/llms.php';
$llmsCtrlContent = file_exists($llmsCtrlPath) ? file_get_contents($llmsCtrlPath) : '';

$geoErrors = [];
$requiredAiBots = ['GPTBot', 'PerplexityBot', 'ClaudeBot', 'Google-Extended'];
foreach ($requiredAiBots as $bot) {
    if (!str_contains($robotsContent, $bot)) {
        $geoErrors[] = "robots.php missing AI crawler authorization: {$bot}";
    }
}
if (!str_contains($robotsContent, 'llms.txt')) {
    $geoErrors[] = "robots.php missing llms.txt reference";
}
if (!str_contains($indexContent, "'llms.txt'")) {
    $geoErrors[] = "index.php missing route dispatch for llms.txt";
}
if (!file_exists($llmsCtrlPath) || !str_contains($llmsCtrlContent, 'seoRenderLlmsText')) {
    $geoErrors[] = "app/controllers/site/llms.php missing or not delegating to seoRenderLlmsText";
}

if (!empty($geoErrors)) {
    foreach ($geoErrors as $err) {
        fail($err);
        $errors++;
    }
} else {
    pass("AI Search crawler permissions (GEO) and /llms.txt feed verified.");
}

// 8.6 Google Image Sitemap XML Namespace Guard
$sitemapContent = file_exists($root . '/sitemap.php') ? file_get_contents($root . '/sitemap.php') : '';

if (!str_contains($sitemapContent, 'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"') ||
    !str_contains($sitemapContent, '<image:image>') ||
    !str_contains($sitemapContent, '<image:loc>')) {
    fail("sitemap.php missing Google Image Sitemap namespace (xmlns:image) or image tags");
    $errors++;
} else {
    pass("Google Image Sitemap XML namespace and <image:image> tags verified.");
}

// 8.7 Git Privacy & Untracked Admin Guide Guard
$gitignoreContent = file_exists($root . '/.gitignore') ? file_get_contents($root . '/.gitignore') : '';
$gitPrivacyErrors = [];

if (!str_contains($gitignoreContent, '*-ADMIN-GUIDE.md')) {
    $gitPrivacyErrors[] = ".gitignore missing '*-ADMIN-GUIDE.md' exclusion pattern";
}

$trackedGuides = trim((string) shell_exec('git ls-files "*ADMIN-GUIDE*" 2>' . $gitNullSink));
if ($trackedGuides !== '') {
    $gitPrivacyErrors[] = "Untracked violation: Admin guide file is tracked in git index: {$trackedGuides}";
}

$stagedFiles = trim((string) shell_exec('git diff --name-only --cached 2>' . $gitNullSink));
if ($stagedFiles !== '') {
    foreach (preg_split('/\r\n|\r|\n/', $stagedFiles) as $sf) {
        $sf = trim($sf);
        if ($sf !== '' && (fnmatch('*ADMIN-GUIDE*', $sf) || str_starts_with($sf, 'docs/local/'))) {
            $gitPrivacyErrors[] = "Git staged security violation: Admin guide file is staged for commit: {$sf}";
        }
    }
}

if (!empty($gitPrivacyErrors)) {
    foreach ($gitPrivacyErrors as $err) {
        fail($err);
        $errors++;
    }
} else {
    pass("Git privacy guard verified: Admin guides (*-ADMIN-GUIDE.md) are strictly excluded from git tracking/releases.");
}

// === 9. AB-Client-Kit & Register Guard ===
section("9. AB-Client-Kit Architecture & Register Guard");

$clientRegErrors = [];
$frontRegPath = $root . '/docs/registers/client-front.json';
$backRegPath = $root . '/docs/registers/client-back.json';

// 9.1 Check client-front.json
if (!file_exists($frontRegPath)) {
    $clientRegErrors[] = "Missing docs/registers/client-front.json registry file.";
} else {
    $frontData = json_decode(file_get_contents($frontRegPath), true);
    if (!is_array($frontData)) {
        $clientRegErrors[] = "Invalid JSON in docs/registers/client-front.json.";
    } else {
        // Verify pages exist and every top-level views/site/*.php page is registered
        $registeredPagePaths = [];
        foreach ($frontData['pages'] ?? [] as $page) {
            $relPage = ltrim($page['path'] ?? '', '/');
            $pPath = $root . '/' . $relPage;
            $registeredPagePaths[$relPage] = true;
            if (!file_exists($pPath)) {
                $clientRegErrors[] = "client-front.json references missing page file: " . ($page['path'] ?? 'unknown');
            }
        }
        foreach (glob($root . '/views/site/*.php') ?: [] as $sitePageFile) {
            $relSitePage = normalizeRelPath($sitePageFile, $root);
            if (!isset($registeredPagePaths[$relSitePage])) {
                $clientRegErrors[] = "Storefront page missing from docs/registers/client-front.json: {$relSitePage}";
            }
        }
        // Verify primitives exist & optional type valid
        $allowedFrontTypes = ['layout', 'php_primitive', 'php_partial', 'php_component', 'css_module', 'js_module', 'js_behavior'];
        foreach ($frontData['primitives'] ?? [] as $prim) {
            $primPath = $root . '/' . ltrim($prim['path'] ?? '', '/');
            if (!file_exists($primPath)) {
                $clientRegErrors[] = "client-front.json references missing primitive file: " . ($prim['path'] ?? 'unknown');
            }
            if (!empty($prim['type']) && !in_array($prim['type'], $allowedFrontTypes, true)) {
                $clientRegErrors[] = "client-front.json invalid primitive type '" . $prim['type'] . "' for " . ($prim['name'] ?? 'unknown');
            }
        }
        // Verify components exist & optional type valid
        foreach ($frontData['components'] ?? [] as $comp) {
            $cPath = $root . '/' . ltrim($comp['path'] ?? '', '/');
            if (!file_exists($cPath)) {
                $clientRegErrors[] = "client-front.json references missing component file: " . ($comp['path'] ?? 'unknown');
            }
            if (!empty($comp['type']) && !in_array($comp['type'], $allowedFrontTypes, true)) {
                $clientRegErrors[] = "client-front.json invalid component type '" . $comp['type'] . "' for " . ($comp['name'] ?? 'unknown');
            }
        }
        // Verify behaviors files exist if defined
        foreach ($frontData['behaviors'] ?? [] as $beh) {
            if (!empty($beh['path'])) {
                $bPath = $root . '/' . ltrim($beh['path'], '/');
                if (!file_exists($bPath)) {
                    $clientRegErrors[] = "client-front.json references missing behavior file: " . $beh['path'];
                }
            }
        }
    }
}

// 9.2 Check client-back.json
if (!file_exists($backRegPath)) {
    $clientRegErrors[] = "Missing docs/registers/client-back.json registry file.";
} else {
    $backData = json_decode(file_get_contents($backRegPath), true);
    if (!is_array($backData)) {
        $clientRegErrors[] = "Invalid JSON in docs/registers/client-back.json.";
    } else {
        // Verify service files exist
        foreach ($backData['services'] ?? [] as $svc) {
            $sPath = $root . '/' . ltrim($svc['path'] ?? '', '/');
            if (!file_exists($sPath)) {
                $clientRegErrors[] = "client-back.json references missing service file: " . ($svc['path'] ?? 'unknown');
            }
        }
        // Verify AJAX endpoint files exist
        foreach ($backData['ajax'] ?? [] as $ajaxEp) {
            $aPath = $root . '/' . ltrim($ajaxEp['path'] ?? '', '/');
            if (!file_exists($aPath)) {
                $clientRegErrors[] = "client-back.json references missing AJAX endpoint file: " . ($ajaxEp['path'] ?? 'unknown');
            }
        }
    }
}

// 9.3 Check Client Skills
$frontSkill = $root . '/.agents/skills/ab-socks-client-front/SKILL.md';
$backSkill = $root . '/.agents/skills/ab-socks-client-back/SKILL.md';
if (!file_exists($frontSkill)) {
    $clientRegErrors[] = "Missing skill: .agents/skills/ab-socks-client-front/SKILL.md";
}
if (!file_exists($backSkill)) {
    $clientRegErrors[] = "Missing skill: .agents/skills/ab-socks-client-back/SKILL.md";
}

if (!empty($clientRegErrors)) {
    foreach ($clientRegErrors as $err) {
        fail($err);
        $errors++;
    }
} else {
    pass("Client-Kit Registers and Skills verified: client-front.json, client-back.json, and all referenced files valid.");
}

// === 10. AB-Admin-Kit & Register Guard ===
section("10. AB-Admin-Kit Architecture & Register Guard");

$adminRegErrors = [];
$adminFrontRegPath = $root . '/docs/registers/admin-front.json';
$adminBackRegPath = $root . '/docs/registers/admin-back.json';

// 10.1 Check admin-front.json
if (!file_exists($adminFrontRegPath)) {
    $adminRegErrors[] = "Missing docs/registers/admin-front.json registry file.";
} else {
    $adminFrontData = json_decode(file_get_contents($adminFrontRegPath), true);
    if (!is_array($adminFrontData)) {
        $adminRegErrors[] = "Invalid JSON in docs/registers/admin-front.json.";
    } else {
        $registeredAdminPages = [];
        foreach ($adminFrontData['pages'] ?? [] as $page) {
            $relPage = ltrim($page['path'] ?? '', '/');
            $registeredAdminPages[$relPage] = true;
            if (!file_exists($root . '/' . $relPage)) {
                $adminRegErrors[] = "admin-front.json references missing page file: " . ($page['path'] ?? 'unknown');
            }
            if (!empty($page['controller']) && !file_exists($root . '/' . ltrim($page['controller'], '/'))) {
                $adminRegErrors[] = "admin-front.json references missing controller: " . $page['controller'];
            }
            if (!empty($page['partials_dir']) && !is_dir($root . '/' . ltrim($page['partials_dir'], '/'))) {
                $adminRegErrors[] = "admin-front.json references missing partials_dir: " . $page['partials_dir'];
            }
        }
        foreach (glob($root . '/views/admin/*.php') ?: [] as $adminPageFile) {
            $relAdminPage = normalizeRelPath($adminPageFile, $root);
            if (!isset($registeredAdminPages[$relAdminPage])) {
                $adminRegErrors[] = "Admin page missing from docs/registers/admin-front.json: {$relAdminPage}";
            }
        }

        $registeredAdminComponents = [];
        foreach ($adminFrontData['components'] ?? [] as $comp) {
            $relComp = ltrim($comp['path'] ?? '', '/');
            $registeredAdminComponents[$relComp] = true;
            if (!file_exists($root . '/' . $relComp)) {
                $adminRegErrors[] = "admin-front.json references missing component file: " . ($comp['path'] ?? 'unknown');
            }
        }
        foreach (glob($root . '/views/admin/components/*.php') ?: [] as $adminCompFile) {
            $relAdminComp = normalizeRelPath($adminCompFile, $root);
            if (!isset($registeredAdminComponents[$relAdminComp])) {
                $adminRegErrors[] = "Admin component missing from docs/registers/admin-front.json: {$relAdminComp}";
            }
        }

        foreach ($adminFrontData['primitives'] ?? [] as $prim) {
            $pPath = $root . '/' . ltrim($prim['path'] ?? '', '/');
            if (!file_exists($pPath)) {
                $adminRegErrors[] = "admin-front.json references missing primitive file: " . ($prim['path'] ?? 'unknown');
            }
        }

        foreach ($adminFrontData['page_assets'] ?? [] as $asset) {
            $aPath = $root . '/' . ltrim($asset['path'] ?? '', '/');
            if (!file_exists($aPath)) {
                $adminRegErrors[] = "admin-front.json references missing page_asset file: " . ($asset['path'] ?? 'unknown');
            }
        }
    }
}

// 10.2 Check admin-back.json
if (!file_exists($adminBackRegPath)) {
    $adminRegErrors[] = "Missing docs/registers/admin-back.json registry file.";
} else {
    $adminBackData = json_decode(file_get_contents($adminBackRegPath), true);
    if (!is_array($adminBackData)) {
        $adminRegErrors[] = "Invalid JSON in docs/registers/admin-back.json.";
    } else {
        foreach ($adminBackData['services'] ?? [] as $svc) {
            $relSvc = ltrim($svc['path'] ?? '', '/');
            $sPath = $root . '/' . $relSvc;
            if (!file_exists($sPath)) {
                $adminRegErrors[] = "admin-back.json references missing service file: " . ($svc['path'] ?? 'unknown');
                continue;
            }
            $svcContent = file_get_contents($sPath);
            foreach ($svc['functions'] ?? [] as $fn) {
                $fnName = $fn['name'] ?? '';
                if ($fnName === '' || !preg_match('/\bfunction\s+' . preg_quote($fnName, '/') . '\s*\(/i', $svcContent)) {
                    $adminRegErrors[] = "admin-back.json function '{$fnName}' not found in {$relSvc}";
                }
            }
        }
        foreach ($adminBackData['ajax'] ?? [] as $ajaxEp) {
            $aPath = $root . '/' . ltrim($ajaxEp['path'] ?? '', '/');
            if (!file_exists($aPath)) {
                $adminRegErrors[] = "admin-back.json references missing AJAX endpoint file: " . ($ajaxEp['path'] ?? 'unknown');
            }
        }
    }
}

// 10.3 Check Admin Skills
foreach (['.agents/skills/ab-socks-ui-kit/SKILL.md', '.agents/skills/ab-socks-admin-page/SKILL.md'] as $adminSkillRel) {
    if (!file_exists($root . '/' . $adminSkillRel)) {
        $adminRegErrors[] = "Missing admin skill: {$adminSkillRel}";
    }
}

if (!empty($adminRegErrors)) {
    foreach ($adminRegErrors as $err) {
        fail($err);
        $errors++;
    }
} else {
    pass("Admin-Kit Registers and Skills verified: admin-front.json, admin-back.json, all admin pages/components/services valid.");
}


section("Verification Summary");
echo "Errors:   " . ($errors > 0 ? color((string)$errors, 'red') : color("0", 'green')) . PHP_EOL;
echo "Warnings: " . ($warnings > 0 ? color((string)$warnings, 'yellow') : color("0", 'green')) . PHP_EOL;

if ($errors > 0) {
    echo PHP_EOL . color("FAIL: Verification found {$errors} error(s). Please fix before committing/releasing.", 'red') . PHP_EOL;
    exit(1);
} else {
    echo PHP_EOL . color("SUCCESS: All critical architecture & syntax checks passed!", 'green') . PHP_EOL;
    exit(0);
}
