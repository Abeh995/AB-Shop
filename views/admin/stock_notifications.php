<?php
/**
 * Admin Stock Notifications Workstation View
 * Pure presentation: 0 SQL, 0 $_POST, 0 inline <script>, 0 inline styles.
 *
 * @var string $pageTitle
 * @var string $tab
 * @var string $search
 * @var string $statusFilter
 * @var array  $settings
 * @var array  $demandList
 * @var array  $queueData
 * @var array  $coupons
 */
require APP_ROOT . '/views/admin/layout/header.php';
$stats = $queueData['stats'] ?? ['pending' => 0, 'notified' => 0, 'cancelled' => 0];
$snCssVer = APP_VERSION . '.' . (@filemtime(APP_ROOT . '/assets/css/admin-stock-notifications.css') ?: 1);
?>
<link rel="stylesheet" href="/assets/css/admin-stock-notifications.css?v=<?= $snCssVer ?>">

<div class="sn-workspace">
    <div class="sn-head">
        <div>
            <h1 class="sn-title">لیست انتظار موجودی (موجود شد خبرم کن)</h1>
            <p class="sn-sub">رصد تقاضای محصولات ناموجود، مدیریت صف ارسال پیامک و ایمیل، و تنظیم قالب پیام‌ها</p>
        </div>
        <div>
            <a href="sms_patterns.php" class="sn-btn">تنظیم الگوی پیامک</a>
        </div>
    </div>

    <div class="sn-metric-grid">
        <div class="sn-metric-card">
            <div class="sn-kpi-label">در صف انتظار (Pending)</div>
            <div class="sn-kpi-value"><?= toPersianDigits((string) $stats['pending']) ?></div>
        </div>
        <div class="sn-metric-card">
            <div class="sn-kpi-label">اطلاع‌رسانی‌شده (Notified)</div>
            <div class="sn-kpi-value"><?= toPersianDigits((string) $stats['notified']) ?></div>
        </div>
        <div class="sn-metric-card">
            <div class="sn-kpi-label">لغوشده توسط مشتری</div>
            <div class="sn-kpi-value"><?= toPersianDigits((string) $stats['cancelled']) ?></div>
        </div>
        <div class="sn-metric-card">
            <div class="sn-kpi-label">وضعیت کلی سیستم</div>
            <div class="sn-kpi-value sn-kpi-value--sm">
                <?= $settings['enabled'] ? 'فعال' : 'غیرفعال' ?>
                (<?= $settings['sms_enabled'] ? 'پیامک ✓' : 'پیامک ✕' ?> / <?= $settings['email_enabled'] ? 'ایمیل ✓' : 'ایمیل ✕' ?>)
            </div>
        </div>
    </div>

    <div class="sn-tabs">
        <a href="stock_notifications.php?tab=demand" class="sn-btn <?= $tab === 'demand' ? 'sn-btn--primary' : '' ?>">گزارش تقاضای محصولات ناموجود</a>
        <a href="stock_notifications.php?tab=queue" class="sn-btn <?= $tab === 'queue' ? 'sn-btn--primary' : '' ?>">صف و تاریخچه ارسال‌ها</a>
        <a href="stock_notifications.php?tab=settings" class="sn-btn <?= $tab === 'settings' ? 'sn-btn--primary' : '' ?>">تنظیمات و قالب ایمیل</a>
    </div>

    <?php if ($tab === 'demand'): ?>
        <div class="sn-card">
            <div class="sn-card-head">
                <h2 class="sn-card-title">پرتقاضاترین محصولات و واریانت‌های در انتظار</h2>
                <form method="get" action="stock_notifications.php" class="sn-filter-form">
                    <input type="hidden" name="tab" value="demand">
                    <input type="search" name="q" value="<?= e($search) ?>" placeholder="جستجوی محصول، کد یا واریانت..." class="sn-input sn-input--search">
                    <button type="submit" class="sn-btn">جستجو</button>
                </form>
            </div>

            <?php if (empty($demandList)): ?>
                <p class="sn-empty">در حال حاضر هیچ محصولی در صف انتظار نیست.</p>
            <?php else: ?>
                <div class="sn-table-wrap">
                    <table class="sn-table">
                        <thead>
                            <tr>
                                <th>محصول</th>
                                <th>واریانت هدف</th>
                                <th>موجودی فعلی</th>
                                <th>تعداد منتظران</th>
                                <th>آخرین درخواست</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($demandList as $row):
                                $isVariant = $row['variant_id'] !== null;
                                $variantLabel = $isVariant
                                    ? (trim(($row['variant_size'] ?? '') . ' ' . ($row['variant_color'] ?? '')) ?: 'استاندارد')
                                    : ((int) $row['variant_count'] > 0 ? 'هر سایز/رنگی' : 'محصول ساده');
                                $currentStock = $isVariant
                                    ? (int) ($row['variant_stock'] ?? 0)
                                    : ((int) $row['variant_count'] > 0 ? (int) $row['total_variant_stock'] : (int) $row['product_stock']);
                            ?>
                            <tr>
                                <td><a href="product_edit.php?id=<?= (int) $row['product_id'] ?>"><strong><?= e($row['product_name']) ?></strong></a></td>
                                <td><?= e($variantLabel) ?></td>
                                <td>
                                    <?php if ($currentStock <= 0): ?>
                                        <span class="sn-pill sn-pill--danger">ناموجود (۰)</span>
                                    <?php else: ?>
                                        <span class="sn-pill sn-pill--ok"><?= toPersianDigits((string) $currentStock) ?> عدد</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= toPersianDigits((string) $row['waitlist_count']) ?> نفر</strong></td>
                                <td><?= e(toPersianDigits((string) $row['last_requested_at'])) ?></td>
                                <td class="sn-actions-cell">
                                    <a href="product_edit.php?id=<?= (int) $row['product_id'] ?>" class="sn-btn sn-btn--sm">ویرایش / شارژ موجودی</a>
                                    <?php if ($currentStock > 0): ?>
                                        <form method="post" action="stock_notifications.php">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="dispatch_manual">
                                            <input type="hidden" name="return_tab" value="demand">
                                            <input type="hidden" name="product_id" value="<?= (int) $row['product_id'] ?>">
                                            <input type="hidden" name="variant_id" value="<?= $isVariant ? (int) $row['variant_id'] : '' ?>">
                                            <button type="submit" class="sn-btn sn-btn--sm sn-btn--primary">ارسال صف باقی‌مانده</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($tab === 'queue'): ?>
        <div class="sn-card">
            <div class="sn-card-head">
                <h2 class="sn-card-title">صف انتظار و تاریخچه اطلاع‌رسانی</h2>
                <form method="get" action="stock_notifications.php" class="sn-filter-form">
                    <input type="hidden" name="tab" value="queue">
                    <select name="status" class="sn-input">
                        <option value="">همه وضعیت‌ها</option>
                        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>در انتظار (Pending)</option>
                        <option value="notified" <?= $statusFilter === 'notified' ? 'selected' : '' ?>>اطلاع‌رسانی‌شده (Notified)</option>
                        <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>لغوشده (Cancelled)</option>
                    </select>
                    <input type="search" name="q" value="<?= e($search) ?>" placeholder="نام مشتری، موبایل، ایمیل یا محصول..." class="sn-input sn-input--search">
                    <button type="submit" class="sn-btn">فیلتر</button>
                </form>
            </div>

            <?php if (empty($queueData['items'])): ?>
                <p class="sn-empty">رکوردی یافت نشد.</p>
            <?php else: ?>
                <div class="sn-table-wrap">
                    <table class="sn-table">
                        <thead>
                            <tr>
                                <th>مشتری</th>
                                <th>محصول و واریانت</th>
                                <th>وضعیت صف</th>
                                <th>پیامک</th>
                                <th>ایمیل</th>
                                <th>تاریخ ثبت / ارسال</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($queueData['items'] as $item):
                                $vLabel = $item['variant_id'] !== null
                                    ? (trim(($item['variant_size'] ?? '') . ' ' . ($item['variant_color'] ?? '')) ?: 'استاندارد')
                                    : 'کل محصول / هر واریانت';
                            ?>
                            <tr>
                                <td>
                                    <div><strong><?= e($item['customer_name'] ?: 'مشتری') ?></strong></div>
                                    <div class="sn-meta-muted"><?= e($item['customer_phone']) ?><?= !empty($item['customer_email']) ? ' — ' . e($item['customer_email']) : '' ?></div>
                                </td>
                                <td>
                                    <a href="product_edit.php?id=<?= (int) $item['product_id'] ?>"><?= e($item['product_name']) ?></a>
                                    <div class="sn-meta-muted"><?= e($vLabel) ?></div>
                                </td>
                                <td>
                                    <?php if ($item['status'] === 'pending'): ?>
                                        <span class="sn-pill sn-pill--warn">در انتظار</span>
                                    <?php elseif ($item['status'] === 'notified'): ?>
                                        <span class="sn-pill sn-pill--ok">ارسال شد</span>
                                    <?php else: ?>
                                        <span class="sn-pill">لغوشده</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($item['sms_status']) ?></td>
                                <td><?= e($item['email_status']) ?></td>
                                <td>
                                    <div><?= e(toPersianDigits((string) $item['created_at'])) ?></div>
                                    <?php if (!empty($item['notified_at'])): ?>
                                        <div class="sn-meta-muted">ارسال: <?= e(toPersianDigits((string) $item['notified_at'])) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php else: ?>
        <div class="sn-card">
            <div class="sn-card-head">
                <h2 class="sn-card-title">تنظیمات رویداد پیامک، ایمیل و مشوق فروش</h2>
            </div>
            <form method="post" action="stock_notifications.php?tab=settings" class="sn-form">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save_settings">

                <div class="sn-grid-checks">
                    <label class="sn-check-row">
                        <input type="checkbox" name="stock_notify_enabled" value="1" <?= $settings['enabled'] ? 'checked' : '' ?>>
                        <span>فعال‌سازی کلی قابلیت «موجود شد خبرم کن»</span>
                    </label>
                    <label class="sn-check-row">
                        <input type="checkbox" name="stock_notify_sms_enabled" value="1" <?= $settings['sms_enabled'] ? 'checked' : '' ?>>
                        <span>ارسال پیامک (رویداد <code>back_in_stock</code>)</span>
                    </label>
                    <label class="sn-check-row">
                        <input type="checkbox" name="stock_notify_email_enabled" value="1" <?= $settings['email_enabled'] ? 'checked' : '' ?>>
                        <span>ارسال ایمیل (برای مشتریان دارای ایمیل)</span>
                    </label>
                    <label class="sn-check-row">
                        <input type="checkbox" name="stock_notify_on_order_restore" value="1" <?= $settings['on_order_restore'] ? 'checked' : '' ?>>
                        <span>ارسال خودکار هنگام برگشت موجودی از لغو سفارش</span>
                    </label>
                </div>

                <div class="sn-grid-fields">
                    <div>
                        <label class="sn-label" for="snBatchLimit">سقف ارسال خودکار در هر ذخیره (هاست اشتراکی)</label>
                        <input type="number" id="snBatchLimit" name="stock_notify_batch_limit" class="sn-input sn-input--full" min="1" max="100" value="<?= (int) $settings['batch_limit'] ?>">
                    </div>
                    <div>
                        <label class="sn-label" for="snSocialMin">حداقل منتظران برای نمایش شمارنده (Social Proof)</label>
                        <input type="number" id="snSocialMin" name="stock_notify_social_proof_min" class="sn-input sn-input--full" min="1" max="1000" value="<?= (int) $settings['social_proof_min'] ?>">
                    </div>
                    <div>
                        <label class="sn-label" for="snCouponCode">کد تخفیف تشویقی (متغیر <code>{coupon_code}</code>)</label>
                        <select id="snCouponCode" name="stock_notify_coupon_code" class="sn-input sn-input--full">
                            <option value="">-- بدون کد تخفیف --</option>
                            <?php foreach ($coupons as $c): ?>
                                <option value="<?= e($c['code']) ?>" <?= $settings['coupon_code'] === $c['code'] ? 'selected' : '' ?>>
                                    <?= e($c['code']) ?> (<?= e($c['title'] ?? '') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="sn-label" for="snEmailSubject">موضوع ایمیل (Subject)</label>
                    <input type="text" id="snEmailSubject" name="stock_notify_email_subject" class="sn-input sn-input--full" value="<?= e($settings['email_subject']) ?>">
                </div>

                <div>
                    <label class="sn-label" for="snEmailBody">متن HTML ایمیل</label>
                    <p class="sn-tokens-hint">
                        متغیرهای قابل استفاده:
                        <code>{customer_name}</code>، <code>{product_name}</code>، <code>{variant_label}</code>،
                        <code>{price}</code>، <code>{coupon_code}</code>، <code>{coupon_block}</code>،
                        <code>{product_url}</code>، <code>{site_title}</code>
                    </p>
                    <textarea id="snEmailBody" name="stock_notify_email_body" class="sn-input sn-input--code" rows="8"><?= e($settings['email_body']) ?></textarea>
                </div>

                <div>
                    <button type="submit" class="sn-btn sn-btn--primary">ذخیره تنظیمات</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>
