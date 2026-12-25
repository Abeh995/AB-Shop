/**
 * Admin Coupons & Promotion Campaign Workstation JavaScript (assets/js/admin-coupons.js)
 * Dual-viewport interaction handler: live search, instant edit/toggle, live ticket preview, and ROI drawer.
 */
(function () {
    'use strict';

    const COPY_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>';
    const CHECK_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
    const PAUSE_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>';
    const PLAY_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg>';

    function fmtFa(val) {
        return (window.AB && AB.fmt) ? AB.fmt.faDigits(val) : String(val);
    }

    function fmtPrice(val) {
        return (window.AB && AB.fmt) ? AB.fmt.price(val) : Number(val || 0).toLocaleString('fa-IR') + ' تومان';
    }

    function couponEsc(val) {
        return (window.AB && AB.fmt) ? AB.fmt.esc(val) : String(val || '');
    }

    function couponToast(msg, type) {
        if (window.AB && AB.toast) {
            AB.toast(msg, type || 'info');
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const couponModal = document.getElementById('couponModal');
        const couponForm = document.getElementById('couponForm');
        const modalTitle = document.getElementById('couponModalTitle');
        const submitBtn = document.getElementById('couponSubmitBtn');
        const idInput = document.getElementById('couponIdInput');
        const codeInput = document.getElementById('couponCodeInput');
        const titleInput = document.getElementById('couponTitleInput');
        const typeSelect = document.getElementById('couponTypeSelect');
        const valueGroup = document.getElementById('couponValueGroup');
        const valueLabel = document.getElementById('couponValueLabel');
        const valueInput = document.getElementById('couponValueInput');
        const maxCapGroup = document.getElementById('couponMaxCapGroup');
        const maxDiscountInput = document.getElementById('couponMaxDiscountInput');
        const minOrderInput = document.getElementById('couponMinOrderInput');
        const maxUsesInput = document.getElementById('couponMaxUsesInput');
        const maxPerCustInput = document.getElementById('couponMaxPerCustomerInput');
        const categorySelect = document.getElementById('couponCategorySelect');
        const expiresAtInput = document.getElementById('couponExpiresAtInput');
        const isActiveInput = document.getElementById('couponIsActiveInput');

        // Live preview elements
        const previewCode = document.getElementById('previewCode');
        const previewTitle = document.getElementById('previewTitle');
        const previewValueBadge = document.getElementById('previewValueBadge');
        const previewMinOrder = document.getElementById('previewMinOrder');
        const previewExpiry = document.getElementById('previewExpiry');

        // Drawer elements
        const couponDrawer = document.getElementById('couponDrawer');
        const drawerCouponCode = document.getElementById('drawerCouponCode');
        const drawerEditBtn = document.getElementById('drawerEditBtn');
        const drawerLoading = document.getElementById('drawerLoading');
        const drawerContent = document.getElementById('drawerContent');
        const drawerOrdersTbody = document.getElementById('drawerOrdersTbody');
        const drawerEmptyOrders = document.getElementById('drawerEmptyOrders');
        const drawerRoiLabel = document.getElementById('drawerRoiLabel');
        const drawerRoiFill = document.getElementById('drawerRoiFill');
        const drawerRoiNote = document.getElementById('drawerRoiNote');

        // 0. Auto-scroll active sub-nav tab into view on mobile
        const activeSubnavTab = document.querySelector('.admin-subnav-strip .is-active, .admin-subnav-strip [aria-current="page"]');
        if (activeSubnavTab && typeof activeSubnavTab.scrollIntoView === 'function') {
            activeSubnavTab.scrollIntoView({ inline: 'center', block: 'nearest' });
        }

        // 1. Auto-submit Type & Sort selects
        document.querySelectorAll('#couponsFilterForm [data-auto-submit]').forEach(function (sel) {
            sel.addEventListener('change', function () {
                if (sel.form) sel.form.submit();
            });
        });

        // 2. Dual-view live search
        const liveSearchInput = document.querySelector('[data-coupon-live-search]');
        if (liveSearchInput) {
            liveSearchInput.addEventListener('input', function () {
                const q = liveSearchInput.value.trim().toLowerCase();
                document.querySelectorAll('#couponsTable tbody tr[data-search], #couponsMobileList .ab-coupon-card[data-search]').forEach(function (el) {
                    const hay = (el.getAttribute('data-search') || '').toLowerCase();
                    el.hidden = q !== '' && !hay.includes(q);
                });
            });
        }

        // 3. Live Ticket Preview updater
        function syncCouponTicketPreview() {
            if (!previewCode || !typeSelect) return;
            const rawCode = codeInput ? codeInput.value.trim().toUpperCase() : '';
            previewCode.textContent = rawCode || 'NEW-COUPON';

            if (previewTitle) {
                const t = titleInput ? titleInput.value.trim() : '';
                previewTitle.textContent = t || 'پیش‌نمایش کارت تخفیف';
            }

            if (previewValueBadge) {
                const type = typeSelect.value;
                const rawVal = valueInput && window.AB && AB.fmt ? Number(AB.fmt.parseDigits(valueInput.value) || 0) : Number(valueInput ? valueInput.value : 0);
                if (type === 'free_shipping') {
                    previewValueBadge.setAttribute('data-tone', 'sky');
                    previewValueBadge.textContent = 'ارسال رایگان';
                } else if (type === 'fixed') {
                    previewValueBadge.setAttribute('data-tone', 'emerald');
                    previewValueBadge.textContent = fmtPrice(rawVal);
                } else {
                    previewValueBadge.setAttribute('data-tone', 'purple');
                    previewValueBadge.textContent = fmtFa(rawVal || 0) + '٪ تخفیف';
                }
            }

            if (previewMinOrder && minOrderInput) {
                const minVal = window.AB && AB.fmt ? Number(AB.fmt.parseDigits(minOrderInput.value) || 0) : Number(minOrderInput.value || 0);
                previewMinOrder.textContent = minVal > 0 ? ('حداقل سبد: ' + fmtPrice(minVal)) : 'بدون حداقل سبد';
            }

            if (previewExpiry && expiresAtInput) {
                const exp = expiresAtInput.value.trim();
                previewExpiry.textContent = exp ? ('انقضا: ' + exp) : 'اعتبار همیشگی';
            }
        }

        // 4. Coupon Type toggle (percent vs fixed vs free_shipping)
        function updateCouponTypeState(type) {
            if (!valueGroup || !valueLabel || !valueInput || !maxCapGroup) return;

            if (type === 'free_shipping') {
                valueGroup.style.display = 'none';
                maxCapGroup.style.display = 'none';
                valueInput.value = '0';
                valueInput.removeAttribute('required');
                valueInput.removeAttribute('data-ab-price-input');
                if (window.AB && AB.priceInput) AB.priceInput.renderHint(valueInput);
            } else if (type === 'fixed') {
                valueGroup.style.display = 'flex';
                maxCapGroup.style.display = 'none';
                valueLabel.textContent = 'مبلغ تخفیف (تومان) *';
                valueInput.setAttribute('required', 'required');
                valueInput.setAttribute('inputmode', 'numeric');
                valueInput.setAttribute('data-ab-price-input', '');
                valueInput.placeholder = 'مثلاً: 50,000';
                if (window.AB && AB.priceInput) AB.priceInput.refresh(valueInput);
            } else {
                valueGroup.style.display = 'flex';
                maxCapGroup.style.display = 'flex';
                valueLabel.textContent = 'درصد تخفیف (۱ تا ۱۰۰) *';
                valueInput.setAttribute('required', 'required');
                valueInput.setAttribute('inputmode', 'decimal');
                valueInput.removeAttribute('data-ab-price-input');
                if (window.AB && AB.fmt) valueInput.value = AB.fmt.parseDigits(valueInput.value);
                valueInput.placeholder = 'مثلاً: 20';
                if (window.AB && AB.priceInput) AB.priceInput.renderHint(valueInput);
            }
            syncCouponTicketPreview();
        }

        if (typeSelect) {
            typeSelect.addEventListener('change', function () {
                updateCouponTypeState(this.value);
            });
            updateCouponTypeState(typeSelect.value);
        }

        if (couponForm) {
            couponForm.addEventListener('input', syncCouponTicketPreview);
            couponForm.addEventListener('change', syncCouponTicketPreview);
        }

        function openEditModalFromData(c, triggerEl) {
            if (!couponForm) return;
            if (idInput) idInput.value = c.id || 0;
            if (codeInput) codeInput.value = c.code || '';
            if (titleInput) titleInput.value = c.title || '';
            if (typeSelect) typeSelect.value = c.type || 'percent';
            if (valueInput) valueInput.value = c.value !== undefined ? String(c.value) : '0';
            if (maxDiscountInput) {
                maxDiscountInput.value = c.max_discount_amount || '';
                if (window.AB && AB.priceInput) AB.priceInput.refresh(maxDiscountInput);
            }
            if (minOrderInput) {
                minOrderInput.value = c.min_order_amount || '';
                if (window.AB && AB.priceInput) AB.priceInput.refresh(minOrderInput);
            }
            if (maxUsesInput) maxUsesInput.value = c.max_uses !== undefined ? c.max_uses : '';
            if (maxPerCustInput) maxPerCustInput.value = c.max_uses_per_customer || 1;
            if (categorySelect) categorySelect.value = c.category_id || '';
            if (expiresAtInput) expiresAtInput.value = c.expires_at || '';
            if (isActiveInput) isActiveInput.checked = Number(c.is_active) === 1;

            if (modalTitle) modalTitle.textContent = 'ویرایش کد تخفیف';
            if (submitBtn) submitBtn.textContent = 'بروزرسانی تغییرات کد';

            updateCouponTypeState(typeSelect ? typeSelect.value : 'percent');

            if (window.AB && AB.modal) {
                AB.modal.open('couponModal', triggerEl);
            } else if (couponModal && typeof couponModal.showModal === 'function') {
                couponModal.showModal();
            }
        }

        // 5. Delegated Click Handlers
        document.addEventListener('click', function (e) {
            // A. 1-Click Code Copy with Checkmark Feedback
            const copyBtn = e.target.closest('[data-copy-code]');
            if (copyBtn) {
                e.preventDefault();
                const code = copyBtn.getAttribute('data-copy-code');
                if (!code) return;

                const onSuccess = function () {
                    copyBtn.classList.add('is-copied');
                    copyBtn.innerHTML = CHECK_SVG;
                    couponToast('کد تخفیف «' + code + '» با موفقیت کپی شد.', 'success');
                    setTimeout(function () {
                        copyBtn.classList.remove('is-copied');
                        copyBtn.innerHTML = COPY_SVG;
                    }, 1500);
                };

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(code).then(onSuccess).catch(function () {
                        prompt('کد تخفیف را کپی کنید:', code);
                    });
                } else {
                    prompt('کد تخفیف را کپی کنید:', code);
                }
                return;
            }

            // B. Random Code Generator via AJAX
            const genBtn = e.target.closest('[data-action="generate-random-code"]');
            if (genBtn) {
                e.preventDefault();
                const csrfInput = document.querySelector('input[name="csrf_token"]');
                const formData = new FormData();
                formData.append('action', 'generate_code');
                formData.append('csrf_token', csrfInput ? csrfInput.value : '');
                formData.append('prefix', 'OFF');

                fetch('/admin/coupons.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.ok && data.code && codeInput) {
                        codeInput.value = data.code;
                        syncCouponTicketPreview();
                        couponToast('کد تصادفی جدید درج شد: ' + data.code, 'info');
                    }
                })
                .catch(function () {
                    couponToast('خطا در تولید کد تصادفی.', 'error');
                });
                return;
            }

            // C. Instant Edit Modal Hydration
            const editBtn = e.target.closest('[data-edit-coupon]');
            if (editBtn) {
                e.preventDefault();
                try {
                    const data = JSON.parse(editBtn.getAttribute('data-coupon') || '{}');
                    openEditModalFromData(data, editBtn);
                } catch (err) {
                    console.error('Invalid coupon payload', err);
                }
                return;
            }

            // D. Create New Coupon Reset
            const newBtn = e.target.closest('[data-new-coupon]');
            if (newBtn && couponForm) {
                couponForm.reset();
                if (idInput) idInput.value = '0';
                if (isActiveInput) isActiveInput.checked = true;
                if (modalTitle) modalTitle.textContent = 'تعریف کد تخفیف جدید';
                if (submitBtn) submitBtn.textContent = 'ذخیره و انتشار کد تخفیف';
                updateCouponTypeState('percent');
                return;
            }

            // E. Instant AJAX Toggle Active/Inactive
            const toggleBtn = e.target.closest('[data-toggle-coupon]');
            if (toggleBtn) {
                e.preventDefault();
                const couponId = toggleBtn.getAttribute('data-id');
                const csrfInput = document.querySelector('input[name="csrf_token"]');
                const formData = new FormData();
                formData.append('ajax', '1');
                formData.append('action', 'toggle');
                formData.append('id', couponId);
                formData.append('csrf_token', csrfInput ? csrfInput.value : '');

                toggleBtn.disabled = true;
                fetch('/admin/coupons.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: formData
                })
                .then(function (res) { return res.json(); })
                .then(function (res) {
                    toggleBtn.disabled = false;
                    if (!res.ok) {
                        couponToast(res.error || 'خطا در تغییر وضعیت کد تخفیف.', 'error');
                        return;
                    }
                    const nowActive = Number(res.is_active) === 1;
                    document.querySelectorAll('[data-toggle-coupon][data-id="' + couponId + '"]').forEach(function (btn) {
                        btn.setAttribute('data-active', nowActive ? '1' : '0');
                        btn.title = nowActive ? 'تعلیق و غیرفعال‌سازی' : 'فعال‌سازی مجدد';
                        if (btn.classList.contains('ab-coupon-card__action-btn')) {
                            btn.innerHTML = (nowActive ? PAUSE_SVG : PLAY_SVG) + '<span>' + (nowActive ? 'تعلیق' : 'فعال‌سازی') + '</span>';
                        } else {
                            btn.innerHTML = nowActive ? PAUSE_SVG : PLAY_SVG;
                        }
                    });
                    document.querySelectorAll('[data-coupon-status-wrap="' + couponId + '"]').forEach(function (wrap) {
                        wrap.innerHTML = nowActive
                            ? '<span class="ab-badge" data-state="success"><span class="ab-badge-dot"></span>فعال</span>'
                            : '<span class="ab-badge" data-state="danger">غیرفعال</span>';
                    });
                    document.querySelectorAll('.ab-coupon-card[data-id="' + couponId + '"]').forEach(function (card) {
                        card.classList.toggle('is-inactive', !nowActive);
                    });
                    couponToast(nowActive ? 'کد تخفیف فعال شد.' : 'کد تخفیف تعلیق شد.', 'success');
                })
                .catch(function () {
                    toggleBtn.disabled = false;
                    couponToast('خطا در ارتباط با سرور.', 'error');
                });
                return;
            }

            // F. Analytics Drawer Open
            const statsBtn = e.target.closest('[data-coupon-stats]');
            if (statsBtn) {
                e.preventDefault();
                const couponId = statsBtn.getAttribute('data-id');
                const couponCode = statsBtn.getAttribute('data-code') || '';

                if (drawerCouponCode) drawerCouponCode.textContent = couponCode;
                if (drawerEditBtn) {
                    const matchingEdit = document.querySelector('[data-edit-coupon][data-coupon*=\'"id":' + Number(couponId) + '\']');
                    drawerEditBtn.hidden = !matchingEdit;
                    drawerEditBtn.onclick = matchingEdit ? function () {
                        if (window.AB && AB.modal) AB.modal.close('couponDrawer');
                        else if (couponDrawer && typeof couponDrawer.close === 'function') couponDrawer.close();
                        matchingEdit.click();
                    } : null;
                }
                if (drawerLoading) {
                    drawerLoading.hidden = false;
                    drawerLoading.style.display = '';
                }
                if (drawerContent) drawerContent.hidden = true;

                if (window.AB && AB.modal) {
                    AB.modal.open('couponDrawer', statsBtn);
                } else if (couponDrawer && typeof couponDrawer.showModal === 'function') {
                    couponDrawer.showModal();
                }

                fetch('/admin/coupons.php?ajax=1&action=performance&id=' + encodeURIComponent(couponId))
                .then(function (res) { return res.json(); })
                .then(function (res) {
                    if (drawerLoading) drawerLoading.hidden = true;
                    if (!res.ok || !res.data) {
                        couponToast('خطا در بارگذاری آمار کد تخفیف.', 'error');
                        return;
                    }

                    const m = res.data.metrics || {};
                    const orders = res.data.recent_orders || [];

                    const elOrdersCount = document.getElementById('statOrdersCount');
                    const elGrossRevenue = document.getElementById('statGrossRevenue');
                    const elTotalDiscount = document.getElementById('statTotalDiscount');
                    const elAvgOrder = document.getElementById('statAvgOrder');

                    if (elOrdersCount) elOrdersCount.textContent = fmtFa(m.total_orders || 0);
                    if (elGrossRevenue) elGrossRevenue.textContent = fmtPrice(m.gross_revenue || 0);
                    if (elTotalDiscount) elTotalDiscount.textContent = fmtPrice(m.total_discount_given || 0);
                    if (elAvgOrder) elAvgOrder.textContent = fmtPrice(Math.round(m.avg_order_value || 0));

                    // ROI Ratio Bar
                    const gross = Number(m.gross_revenue || 0);
                    const disc = Number(m.total_discount_given || 0);
                    const ratio = gross > 0 ? Math.min(100, Math.round((disc / gross) * 1000) / 10) : 0;
                    if (drawerRoiLabel) drawerRoiLabel.textContent = fmtFa(ratio) + '٪';
                    if (drawerRoiFill) drawerRoiFill.style.width = Math.min(100, ratio) + '%';
                    if (drawerRoiNote) {
                        drawerRoiNote.textContent = gross > 0
                            ? 'از هر ۱۰۰ تومان فروش با این کد، ' + fmtFa(ratio) + ' تومان تخفیف اعطا شده است.'
                            : 'با ثبت سفارشات موفق، نسبت بازگشت سرمایه این کمپین محاسبه می‌شود.';
                    }

                    if (drawerOrdersTbody) {
                        drawerOrdersTbody.innerHTML = '';
                        if (orders.length === 0) {
                            if (drawerEmptyOrders) drawerEmptyOrders.hidden = false;
                        } else {
                            if (drawerEmptyOrders) drawerEmptyOrders.hidden = true;
                            orders.forEach(function (o) {
                                const tr = document.createElement('tr');
                                const isPaid = o.payment_status === 'paid';
                                tr.innerHTML = [
                                    '<td>',
                                    '  <a href="/admin/order_detail.php?id=' + encodeURIComponent(o.id) + '" class="ab-font-bold">',
                                    '    ' + couponEsc(o.order_code || ''),
                                    '  </a>',
                                    '  <div class="ab-text-xs ab-text-muted ab-num">' + couponEsc(o.created_at ? o.created_at.substring(0, 10) : '') + '</div>',
                                    '</td>',
                                    '<td>',
                                    '  <div class="ab-font-bold ab-text-sm">' + couponEsc(o.customer_name || 'کاربر') + '</div>',
                                    '  <div class="ab-text-xs ab-text-muted ab-num" dir="ltr">' + couponEsc(o.phone || '') + '</div>',
                                    '</td>',
                                    '<td class="ab-text-sm ab-num">' + fmtPrice(o.total || 0) + '</td>',
                                    '<td class="ab-text-sm ab-num">' + fmtPrice(o.discount_total || 0) + '</td>',
                                    '<td><span class="ab-badge" data-state="' + (isPaid ? 'success' : 'danger') + '">' + (isPaid ? 'پرداخت‌شده' : 'پرداخت‌نشده') + '</span></td>'
                                ].join('');
                                drawerOrdersTbody.appendChild(tr);
                            });
                        }
                    }

                    if (drawerContent) drawerContent.hidden = false;
                })
                .catch(function () {
                    if (drawerLoading) {
                        drawerLoading.hidden = false;
                        drawerLoading.innerHTML = '<div class="ab-text-danger ab-text-sm">خطا در دریافت آمار عملکرد کد تخفیف.</div>';
                    }
                });
            }
        });

        // 6. Modal URL sync on close
        if (couponModal) {
            couponModal.addEventListener('close', function () {
                if (window.location.search.includes('edit=')) {
                    const url = new URL(window.location.href);
                    url.searchParams.delete('edit');
                    window.history.replaceState({}, '', url.pathname + (url.search ? url.search : ''));
                }
            });
        }
    });
})();
