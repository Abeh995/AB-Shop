<?php
/**
 * Admin Gifts & Cart Add-ons Workstation (ABKit v2)
 * Full-width catalog (8-col table on desktop, touch cards on mobile) + Slide-Over Studio Drawer.
 */
require APP_ROOT . '/views/admin/layout/header.php';

$giftItemsJsonMap = [];
foreach ($items as $it) {
    $giftItemsJsonMap[(int)$it['id']] = [
        'id'                => (int)$it['id'],
        'name'              => $it['name'],
        'tagline'           => $it['tagline'] ?? '',
        'badge_text'        => $it['badge_text'] ?? '',
        'image_url'         => !empty($it['image']) ? mediaResolveStaticThumbUrl(UPLOAD_DIR, UPLOAD_URL, $it['image'], 320) : '/assets/img/placeholder-sock.svg',
        'is_active'         => (int)$it['is_active'],
        'is_giftable'       => (int)$it['is_giftable'],
        'is_post_orderable' => (int)$it['is_post_orderable'],
        'cost_price'        => (int)$it['cost_price'],
        'post_order_price'  => $it['post_order_price'] !== null ? (int)$it['post_order_price'] : '',
        'min_cart_total'    => (int)($it['min_cart_total'] ?? 0),
        'stock'             => (int)$it['stock'],
        'sort_order'        => (int)($it['sort_order'] ?? 0),
        'profit_per_unit'   => $it['profit_per_unit'],
        'margin_percent'    => $it['margin_percent'],
        'gifted_units'      => (int)$it['gifted_units'],
        'sold_units'        => (int)$it['sold_units'],
        'gross_revenue'     => (int)$it['gross_revenue'],
        'gross_profit'      => (int)($it['gross_profit'] ?? 0),
    ];
}
$activeEditItem = $editItem ?? null;
?>

<meta name="csrf-token" content="<?= e(csrfToken()) ?>">

<div class="ab-page gift-page" data-tone="brand">

    <?php
    component('page_header', [
        'title'       => 'هدایای سبد و اقلام جانبی',
        'subtitle'    => 'مدیریت اشانتیون‌های ادمین، پیشنهادهای مکمل سبد خرید، حاشیه سود و اولویت نمایش',
        'breadcrumbs' => [
            ['label' => 'محصولات', 'url' => 'products.php'],
            ['label' => 'هدایای سبد و جانبی'],
        ],
        'icon' => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>',
        'actions' => [
            [
                'label'   => 'افزودن قلم جدید',
                'variant' => 'primary',
                'id'      => 'giftAddNewBtn',
                'icon'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
                'attrs'   => ['data-ab-studio-create' => '1'],
            ],
        ],
    ]);
    ?>

    <?php require APP_ROOT . '/views/admin/gift_items_partials/_kpis.php'; ?>

    <?php require APP_ROOT . '/views/admin/gift_items_partials/_table.php'; ?>

    <?php require APP_ROOT . '/views/admin/gift_items_partials/_studio.php'; ?>

</div>

<!-- Safe Delete Confirmation Modal (ABKit Native Dialog) -->
<dialog class="ab-modal" id="giftDeleteModal" data-ab-modal>
    <header class="ab-modal__header">
        <h3 class="ab-modal__title" id="giftDeleteTitle">تایید حذف قلم</h3>
        <button type="button" class="ab-icon-btn ab-icon-btn--sm ab-modal__close" data-ab-modal-close aria-label="بستن">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </header>
    <div class="ab-modal__body">
        <p id="giftDeleteMessage" class="gift-delete-msg">آیا از حذف این قلم اطمینان دارید؟</p>
        <p class="gift-delete-note">سفارش‌های ثبت‌شده قبلی دست‌نخورده باقی می‌مانند.</p>
    </div>
    <footer class="ab-modal__footer">
        <button type="button" class="ab-btn ab-btn--ghost" data-ab-modal-close>انصراف</button>
        <button type="button" class="ab-btn ab-btn--danger" id="giftDeleteConfirmBtn">تایید و حذف</button>
    </footer>
</dialog>

<script>
window.__GIFT_ITEMS_DATA__ = <?= json_encode($giftItemsJsonMap, JSON_UNESCAPED_UNICODE) ?>;
window.__GIFT_EDIT_ID__ = <?= $activeEditItem ? (int)$activeEditItem['id'] : 0 ?>;
</script>
<?php
$adminGiftItemsJsVer = APP_VERSION . '.' . (@filemtime(APP_ROOT . '/assets/js/admin-gift-items.js') ?: 1);
?>
<script src="/assets/js/admin-gift-items.js?v=<?= $adminGiftItemsJsVer ?>"></script>

<?php require APP_ROOT . '/views/admin/layout/footer.php'; ?>
