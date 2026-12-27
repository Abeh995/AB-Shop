<?php
/**
 * Safe, Idempotent Backfill Script for Responsive WebP Image Variants
 *
 * Generates missing -w{width}.webp variants for existing products, gallery images,
 * categories, gift items, site logo, and hero promo banner without deleting or
 * overwriting original files.
 *
 * Supports:
 * 1. CLI execution:  php admin/backfill_image_variants.php [--force]
 * 2. Super-admin web UI with small-batch AJAX stepping (5 images/request) to stay
 *    well within shared-hosting PHP-FPM / Nginx timeouts and memory limits.
 */

require_once __DIR__ . '/../app/bootstrap.php';

$isCli = (PHP_SAPI === 'cli');

if (!$isCli) {
    require_once __DIR__ . '/../app/core/auth.php';
    requireAdmin();
    if (($_SESSION['admin_role'] ?? '') !== 'super_admin') {
        http_response_code(403);
        echo 'دسترسی غیرمجاز – فقط مدیر ارشد (super_admin) مجاز به اجرای این ابزار است.';
        exit;
    }
}

@ini_set('memory_limit', '256M');
@set_time_limit(120);

/**
 * Collect all image assets eligible for responsive WebP variant generation.
 *
 * @return array<int, array{label: string, dir: string, filename: string, widths: int[], quality: int}>
 */
function collectBackfillMediaItems(): array
{
    $items = [];
    $seen = [];

    $add = static function (string $label, string $dir, ?string $filename, array $widths, int $quality) use (&$items, &$seen): void {
        $filename = trim((string) $filename);
        if ($filename === '') {
            return;
        }
        $key = rtrim($dir, '/\\') . '/' . $filename;
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        $items[] = [
            'label'    => $label,
            'dir'      => $dir,
            'filename' => $filename,
            'widths'   => $widths,
            'quality'  => $quality,
        ];
    };

    $pdo = db();

    foreach ($pdo->query("SELECT id, name, image FROM products WHERE image IS NOT NULL AND image != ''")->fetchAll() as $p) {
        $add("Product #{$p['id']}", UPLOAD_DIR, $p['image'], MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
    }

    foreach ($pdo->query("SELECT id, product_id, image_path FROM product_images WHERE image_path IS NOT NULL AND image_path != ''")->fetchAll() as $g) {
        $add("Gallery #{$g['id']} (P#{$g['product_id']})", UPLOAD_DIR, $g['image_path'], MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
    }

    foreach ($pdo->query("SELECT id, name, image FROM categories WHERE image IS NOT NULL AND image != ''")->fetchAll() as $c) {
        $add("Category #{$c['id']}", UPLOAD_DIR, $c['image'], MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
    }

    if ($pdo->query("SHOW TABLES LIKE 'gift_items'")->fetch()) {
        foreach ($pdo->query("SELECT id, name, image FROM gift_items WHERE image IS NOT NULL AND image != ''")->fetchAll() as $gi) {
            $add("Gift #{$gi['id']}", UPLOAD_DIR, $gi['image'], MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
        }
    }

    if ($pdo->query("SHOW TABLES LIKE 'box_templates'")->fetch()) {
        foreach ($pdo->query("SELECT id, title, image FROM box_templates WHERE image IS NOT NULL AND image != ''")->fetchAll() as $bt) {
            $add("BoxTemplate #{$bt['id']}", UPLOAD_DIR, $bt['image'], MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
        }
    }

    $logo = getSetting('site_logo', '');
    if ($logo !== '') {
        $add('Site Logo', BRANDING_UPLOAD_DIR, $logo, MEDIA_LOGO_WIDTHS, MEDIA_LOGO_QUALITY);
    }

    $banner = getSetting('hero_banner_image', '');
    if ($banner !== '') {
        $add('Hero Banner', BRANDING_UPLOAD_DIR, $banner, MEDIA_PRODUCT_WIDTHS, MEDIA_PRODUCT_QUALITY);
    }

    return $items;
}

if ($isCli) {
    $force = in_array('--force', $argv ?? [], true);
    $items = collectBackfillMediaItems();
    $total = count($items);
    $createdCount = 0;
    $skippedCount = 0;
    $errorCount = 0;

    echo "AB-Socks Image Variant Backfill (total={$total}, force=" . ($force ? 'yes' : 'no') . ")\n";
    foreach ($items as $idx => $item) {
        $res = mediaGenerateVariants($item['dir'], $item['filename'], $item['widths'], $item['quality'], $force);
        $num = $idx + 1;
        if (!$res['ok']) {
            $errorCount++;
            echo "[ERR  {$num}/{$total}] {$item['label']} ({$item['filename']}): " . implode('; ', $res['errors']) . "\n";
        } elseif (!empty($res['created'])) {
            $createdCount += count($res['created']);
            echo "[DONE {$num}/{$total}] {$item['label']} ({$item['filename']}): created " . implode(', ', $res['created']) . "\n";
        } else {
            $skippedCount++;
            echo "[SKIP {$num}/{$total}] {$item['label']} ({$item['filename']}): all variants present or original smaller\n";
        }
    }
    echo "Summary: items={$total}, variants_created={$createdCount}, items_skipped={$skippedCount}, errors={$errorCount}\n";
    exit($errorCount > 0 ? 1 : 0);
}

// Web AJAX batch endpoint
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'run_batch') {
    verifyCsrf();
    $offset = max(0, (int) ($_POST['offset'] ?? 0));
    $limit = max(1, min(10, (int) ($_POST['limit'] ?? 5)));
    $force = ($_POST['force'] ?? '0') === '1';

    $items = collectBackfillMediaItems();
    $total = count($items);
    $slice = array_slice($items, $offset, $limit);

    $createdVariants = 0;
    $skippedItems = 0;
    $errorItems = 0;
    $logs = [];

    foreach ($slice as $item) {
        $res = mediaGenerateVariants($item['dir'], $item['filename'], $item['widths'], $item['quality'], $force);
        if (!$res['ok']) {
            $errorItems++;
            $logs[] = ['type' => 'err', 'text' => "[ERROR] {$item['label']} ({$item['filename']}): " . implode('; ', $res['errors'])];
        } elseif (!empty($res['created'])) {
            $createdVariants += count($res['created']);
            $logs[] = ['type' => 'ok', 'text' => "[OK] {$item['label']} ({$item['filename']}): +" . count($res['created']) . " variants (" . implode(', ', $res['created']) . ")"];
        } else {
            $skippedItems++;
            $logs[] = ['type' => 'skip', 'text' => "[SKIP] {$item['label']} ({$item['filename']}): already complete"];
        }
    }

    $nextOffset = $offset + count($slice);
    jsonResponse([
        'ok'              => true,
        'total'           => $total,
        'processed'       => count($slice),
        'nextOffset'      => $nextOffset,
        'done'            => $nextOffset >= $total,
        'createdVariants' => $createdVariants,
        'skippedItems'    => $skippedItems,
        'errorItems'      => $errorItems,
        'logs'            => $logs,
    ]);
}

$totalItems = count(collectBackfillMediaItems());
?>
<!DOCTYPE html>
<html dir="rtl" lang="fa">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>تولید دسته‌ای واریانت‌های واکنش‌گرا (Backfill)</title>
    <style>
        body { font-family: system-ui, -apple-system, Tahoma, sans-serif; background: #0F172A; color: #F8FAFC; margin: 0; padding: 24px; direction: rtl; }
        .wrap { max-width: 880px; margin: 0 auto; }
        h1 { font-size: 1.4rem; color: #38BDF8; margin: 0 0 8px; }
        p { color: #94A3B8; font-size: 0.9rem; margin: 0 0 20px; }
        .controls { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 16px; }
        .btn { padding: 10px 18px; border-radius: 8px; border: none; background: #2563EB; color: #FFF; font-weight: 700; cursor: pointer; font-family: inherit; }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-sec { background: #334155; text-decoration: none; display: inline-block; }
        .progress { height: 10px; background: #1E293B; border-radius: 999px; overflow: hidden; margin-bottom: 14px; border: 1px solid #334155; }
        .bar { height: 100%; width: 0%; background: #34D399; transition: width 0.2s ease; }
        .log { background: #1E293B; border: 1px solid #334155; border-radius: 10px; padding: 14px; height: 340px; overflow-y: auto; font-family: monospace; font-size: 0.82rem; direction: ltr; text-align: left; }
        .ok { color: #34D399; } .skip { color: #94A3B8; } .err { color: #F87171; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>تولید واریانت‌های واکنش‌گرای WebP (بدون تغییر فایل اصلی)</h1>
    <p>تعداد کل تصاویر شناسایی‌شده: <strong><?= (int) $totalItems ?></strong> مورد — پردازش در دسته‌های ۵تایی برای ایمنی هاست اشتراکی.</p>
    <div class="controls">
        <button id="startBtn" class="btn" type="button">شروع / ادامه Backfill</button>
        <label><input type="checkbox" id="forceChk"> بازسازی واریانت‌های موجود (Force)</label>
        <a href="/admin/products.php" class="btn btn-sec">بازگشت به پنل مدیریت</a>
    </div>
    <div class="progress"><div id="bar" class="bar"></div></div>
    <div id="statusText" style="margin-bottom:10px; font-size:0.86rem; color:#CBD5E1;">آماده اجرا</div>
    <div id="logBox" class="log"></div>
</div>
<script>
const startBtn = document.getElementById('startBtn');
const forceChk = document.getElementById('forceChk');
const bar = document.getElementById('bar');
const statusText = document.getElementById('statusText');
const logBox = document.getElementById('logBox');
const csrf = document.querySelector('meta[name="csrf-token"]').content;

startBtn.addEventListener('click', async () => {
    startBtn.disabled = true;
    logBox.innerHTML = '';
    let offset = 0, totalCreated = 0, totalSkipped = 0, totalErrors = 0;
    while (true) {
        const body = new URLSearchParams({ action: 'run_batch', offset, limit: 5, force: forceChk.checked ? '1' : '0', csrf_token: csrf });
        const res = await fetch(location.pathname, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body });
        const data = await res.json();
        totalCreated += data.createdVariants || 0;
        totalSkipped += data.skippedItems || 0;
        totalErrors += data.errorItems || 0;
        for (const row of (data.logs || [])) {
            const div = document.createElement('div');
            div.className = row.type;
            div.textContent = row.text;
            logBox.appendChild(div);
        }
        logBox.scrollTop = logBox.scrollHeight;
        const pct = data.total > 0 ? Math.min(100, Math.round((data.nextOffset / data.total) * 100)) : 100;
        bar.style.width = pct + '%';
        statusText.textContent = `پیشرفت: ${data.nextOffset} / ${data.total} (${pct}%) — واریانت ساخته‌شده: ${totalCreated} | ردشده: ${totalSkipped} | خطا: ${totalErrors}`;
        if (data.done) break;
        offset = data.nextOffset;
    }
    startBtn.disabled = false;
});
</script>
</body>
</html>
