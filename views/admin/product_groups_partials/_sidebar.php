<?php
/**
 * Sidebar partial: Create new group & list existing groups.
 *
 * @var array $groups
 * @var int $selectedGroupId
 */
?>
<aside class="ab-pg-sidebar-card">
    <h2 class="ab-pg-section-title">ایجاد گروه جدید</h2>
    <form method="POST" action="product_groups.php" class="ab-pg-inline-form">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_group">
        <input class="form-control" type="text" name="name" placeholder="نام گروه (مثلاً: ساق‌دار کاکتوس)" required>
        <button type="submit" class="ab-btn ab-btn--primary ab-pg-nowrap">ایجاد</button>
    </form>

    <hr class="ab-pg-divider">

    <div class="ab-pg-card-head">
        <strong>گروه‌ها (<?= toPersianDigits((string) count($groups)) ?>)</strong>
    </div>
    <input type="search" id="pgSidebarSearch" class="form-control" placeholder="فیلتر نام گروه...">

    <div id="pgSidebarList" class="ab-pg-list">
        <?php if (empty($groups)): ?>
            <p class="ab-pg-muted-note">هنوز گروهی ساخته نشده است.</p>
        <?php else: ?>
            <?php foreach ($groups as $g):
                $isActive = (int) $g['id'] === (int) $selectedGroupId;
                $thumb = !empty($g['preview_image']) ? mediaUrl(UPLOAD_URL, (string) $g['preview_image'], 120) : '/assets/images/placeholder-sock.svg';
            ?>
            <a href="product_groups.php?group_id=<?= (int) $g['id'] ?>"
               class="ab-pg-item <?= $isActive ? 'is-active' : '' ?>"
               data-pg-name="<?= e($g['name']) ?>">
                <img class="ab-pg-item__thumb" src="<?= e($thumb) ?>" alt="<?= e($g['name']) ?>" loading="lazy">
                <div class="ab-pg-item__meta">
                    <div class="ab-pg-item__name"><?= e($g['name']) ?></div>
                    <div class="ab-pg-item__sub">
                        <?= toPersianDigits((string) ($g['member_count'] ?? 0)) ?> عضو
                        · <?= toPersianDigits((string) ($g['lead_count'] ?? 0)) ?> سرگروه
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</aside>
