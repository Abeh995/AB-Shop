<?php
/**
 * Native <dialog> Modals Partial for Bulk Pricing Confirmation & Operation Undo
 */
ob_start();
?>
<div class="pricing-modal-content">
    <p class="pricing-modal-desc">
        شما در حال اعمال تغییر قیمت بر روی محصولات انتخاب‌شده هستید. خلاصه اثر مالی را بازبینی کنید:
    </p>
    <div class="pricing-modal-stats">
        <div class="pricing-modal-stat">
            <span class="m-lbl">اقلام انتخابی</span>
            <strong class="m-val ab-num" id="modalStatCount">۰ محصول</strong>
        </div>
        <div class="pricing-modal-stat">
            <span class="m-lbl">فیلد هدف</span>
            <strong class="m-val" id="modalStatTarget">قیمت فروش</strong>
        </div>
        <div class="pricing-modal-stat pricing-modal-stat--wide">
            <span class="m-lbl">فرمول و استثناها</span>
            <strong class="m-val ab-num" id="modalStatFormula">+۱۰٪</strong>
        </div>
    </div>

    <div class="pricing-modal-danger" id="modalDangerBox" hidden>
        <div class="pricing-modal-danger__title">هشدار ایمنی: حاشیه سود منفی</div>
        <p class="pricing-modal-danger__text">
            تعداد <strong id="modalDangerCount">۰</strong> کالا پس از این تغییر با قیمتی کمتر از بهای تمام‌شده ذخیره می‌شوند.
        </p>
        <label class="pricing-checkbox-row">
            <input type="checkbox" id="modalAllowNegativeCheck">
            <span>تایید می‌کنم که از فروش زیر قیمت خرید آگاه هستم.</span>
        </label>
    </div>
</div>
<?php
$confirmBody = ob_get_clean();

component('modal', [
    'id'             => 'pricingConfirmModal',
    'title'          => 'تایید نهایی تغییر گروهی قیمت‌ها',
    'size'           => 'md',
    'content'        => $confirmBody,
    'footer_actions' => [
        ['label' => 'انصراف', 'variant' => 'ghost', 'attrs' => ['type' => 'button', 'data-ab-modal-close' => '']],
        ['label' => 'تایید و اجرای تراکنش', 'variant' => 'primary', 'attrs' => ['type' => 'button', 'id' => 'pricingModalConfirmBtn']],
    ],
]);

ob_start();
?>
<form id="pricingUndoForm" method="post" action="pricing.php" class="pricing-modal-content">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="undo">
    <input type="hidden" name="bulk_operation_id" id="undoOpIdInput" value="0">
    <p class="pricing-modal-desc">
        آیا از بازگردانی عملیات <strong id="undoOpSummary" class="ab-num">#۰</strong> مطمئن هستید؟
        قیمت تمام محصولات و تنوع‌های این عملیات به مقدار قبلی بازگردانده شده و به عنوان یک رکورد جدید در تاریخچه ثبت می‌شود.
    </p>
    <div class="pricing-field-group">
        <label for="undoReasonInput" class="pricing-field-label">دلیل بازگردانی (اختیاری)</label>
        <input type="text" name="undo_reason" id="undoReasonInput" class="ab-input" placeholder="مثلاً: اصلاح خطای فرمول قبلی">
    </div>
</form>
<?php
$undoBody = ob_get_clean();

component('modal', [
    'id'             => 'pricingUndoModal',
    'title'          => 'تایید بازگردانی عملیات قیمت',
    'size'           => 'sm',
    'content'        => $undoBody,
    'footer_actions' => [
        ['label' => 'انصراف', 'variant' => 'ghost', 'attrs' => ['type' => 'button', 'data-ab-modal-close' => '']],
        ['label' => 'بازگردانی قیمت‌ها', 'variant' => 'danger', 'attrs' => ['type' => 'submit', 'form' => 'pricingUndoForm']],
    ],
]);
