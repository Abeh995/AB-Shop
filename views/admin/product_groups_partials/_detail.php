<?php
/**
 * Detail partial: Active group rename/delete, members grid/list with lead toggle, and add-member search.
 *
 * @var array|null $activeGroup
 * @var string $memberSearch
 * @var array $candidateProducts
 */
?>
<section class="ab-pg-detail-card" data-pg-view-container>
    <?php if (!$activeGroup): ?>
        <div class="ab-pg-empty">
            <p>یک گروه را از ستون کناری انتخاب کنید یا گروه جدیدی بسازید.</p>
        </div>
    <?php else:
        $members = $activeGroup['members'] ?? [];
        $groupId = (int) $activeGroup['id'];
    ?>
        <div class="ab-pg-detail-head">
            <form method="POST" action="product_groups.php" class="ab-pg-inline-form ab-pg-inline-form--grow">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="rename_group">
                <input type="hidden" name="group_id" value="<?= $groupId ?>">
                <input class="form-control" type="text" name="name" value="<?= e($activeGroup['name']) ?>" required>
                <button type="submit" class="ab-btn ab-btn--outline ab-pg-nowrap">ذخیره نام</button>
            </form>

            <form method="POST" action="product_groups.php" onsubmit="return confirm('گروه حذف شود؟ محصولات حذف نمی‌شوند و فقط از گروه جدا می‌شوند.');">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_group">
                <input type="hidden" name="group_id" value="<?= $groupId ?>">
                <button type="submit" class="ab-btn ab-btn--danger">حذف گروه</button>
            </form>
        </div>

        <div class="ab-pg-toolbar">
            <div>
                <strong>اعضای گروه (<?= toPersianDigits((string) count($members)) ?>)</strong>
                <span class="ab-pg-muted-note">
                    در حالت چند طرحی می‌توانید چند سرگروه انتخاب کنید.
                </span>
            </div>
            <div class="ab-pg-view-toggle" role="group" aria-label="تغییر نمای اعضا">
                <button type="button" class="ab-pg-view-btn is-active" data-pg-view-btn="grid">گرید</button>
                <button type="button" class="ab-pg-view-btn" data-pg-view-btn="list">لیست</button>
            </div>
        </div>

        <?php if (empty($members)): ?>
            <p class="ab-pg-muted-note">این گروه هنوز عضوی ندارد. از بخش پایین محصول اضافه کنید.</p>
        <?php else: ?>
            <div class="ab-pg-members" data-pg-members-list data-view="grid">
                <?php foreach ($members as $m):
                    $mImg = !empty($m['image']) ? mediaUrl(UPLOAD_URL, (string) $m['image'], 200) : '/assets/images/placeholder-sock.svg';
                    $isLead = !empty($m['is_group_lead']);
                    $inStock = (int) ($m['effective_stock'] ?? 0) > 0;
                ?>
                <div class="ab-pg-member">
                    <img class="ab-pg-member__img" src="<?= e($mImg) ?>" alt="<?= e($m['name']) ?>" loading="lazy">
                    <div class="ab-pg-member__info">
                        <a class="ab-pg-member__title" href="product_edit.php?id=<?= (int) $m['id'] ?>"><?= e($m['name']) ?></a>
                        <div class="ab-pg-member__badges">
                            <span class="ab-badge" data-state="<?= $inStock ? 'success' : 'danger' ?>">
                                <?= $inStock ? ('موجود: ' . toPersianDigits((string) $m['effective_stock'])) : 'ناموجود' ?>
                            </span>
                            <?php if (empty($m['is_active'])): ?>
                                <span class="ab-badge" data-state="muted">غیرفعال</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="ab-pg-member__actions">
                        <form method="POST" action="product_groups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="toggle_lead">
                            <input type="hidden" name="group_id" value="<?= $groupId ?>">
                            <input type="hidden" name="product_id" value="<?= (int) $m['id'] ?>">
                            <input type="hidden" name="is_group_lead" value="<?= $isLead ? '0' : '1' ?>">
                            <button type="submit" class="ab-btn ab-btn--sm <?= $isLead ? 'ab-btn--primary' : 'ab-btn--outline' ?>">
                                <?= $isLead ? '✓ سرگروه' : 'انتخاب سرگروه' ?>
                            </button>
                        </form>
                        <form method="POST" action="product_groups.php">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="remove_member">
                            <input type="hidden" name="group_id" value="<?= $groupId ?>">
                            <input type="hidden" name="product_id" value="<?= (int) $m['id'] ?>">
                            <button type="submit" class="ab-btn ab-btn--sm ab-btn--outline" title="جدا کردن از گروه">حذف از گروه</button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <hr class="ab-pg-divider">

        <h3 class="ab-pg-section-title">افزودن محصول به این گروه</h3>
        <form method="GET" action="product_groups.php" class="ab-pg-inline-form">
            <input type="hidden" name="group_id" value="<?= $groupId ?>">
            <input class="form-control" type="search" name="member_q" value="<?= e($memberSearch) ?>" placeholder="جستجوی نام محصول، SKU یا برند...">
            <button type="submit" class="ab-btn ab-btn--outline">جستجو</button>
        </form>

        <div class="ab-pg-members" data-view="list">
            <?php foreach ($candidateProducts as $cp):
                $cpImg = !empty($cp['image']) ? mediaUrl(UPLOAD_URL, (string) $cp['image'], 120) : '/assets/images/placeholder-sock.svg';
            ?>
            <div class="ab-pg-member">
                <img class="ab-pg-member__img" src="<?= e($cpImg) ?>" alt="<?= e($cp['name']) ?>" loading="lazy">
                <div class="ab-pg-member__info">
                    <span class="ab-pg-member__title"><?= e($cp['name']) ?></span>
                    <div class="ab-pg-member__badges">
                        <?php if (!empty($cp['group_name'])): ?>
                            <span class="ab-badge" data-state="warning">گروه فعلی: <?= e($cp['group_name']) ?></span>
                        <?php else: ?>
                            <span class="ab-badge" data-state="muted">بدون گروه</span>
                        <?php endif; ?>
                    </div>
                </div>
                <form method="POST" action="product_groups.php" class="ab-pg-inline-form">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="add_member">
                    <input type="hidden" name="group_id" value="<?= $groupId ?>">
                    <input type="hidden" name="product_id" value="<?= (int) $cp['id'] ?>">
                    <label class="ab-pg-member__lead-label">
                        <input type="checkbox" name="is_group_lead" value="1">
                        <span>سرگروه</span>
                    </label>
                    <button type="submit" class="ab-btn ab-btn--sm ab-btn--primary">افزودن</button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
