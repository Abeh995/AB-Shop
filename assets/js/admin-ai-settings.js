/**
 * Admin AI Settings Controller Script (Gemini Vision AI)
 * Handles live connection test in Settings -> SEO & Social -> Gemini Vision AI.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const testBtn = document.getElementById('geminiTestConnectionBtn');
        const statusEl = document.getElementById('geminiTestStatus');
        if (!testBtn || !statusEl) {
            return;
        }

        const renderStatus = function (ok, headline, details) {
            statusEl.setAttribute('data-state', ok ? 'success' : 'error');
            let html = '<strong>' + AB.fmt.esc(headline) + '</strong>';
            if (details) {
                html += '<div class="gemini-test-meta">' + details + '</div>';
            }
            statusEl.innerHTML = html;
            statusEl.hidden = false;
        };

        testBtn.addEventListener('click', function () {
            testBtn.setAttribute('aria-busy', 'true');
            testBtn.disabled = true;
            statusEl.hidden = true;
            statusEl.removeAttribute('data-state');
            statusEl.innerHTML = '';

            const fd = new FormData();
            fd.append('action', 'test');

            AB.api.post('/ajax/admin_ai_gemini.php', fd)
                .then(function (res) {
                    const isOk = Boolean(res && res.ok);
                    const modelPart = res && res.model
                        ? 'مدل: <span class="mono-num" dir="ltr">' + AB.fmt.esc(res.model) + '</span>'
                        : '';
                    const latencyPart = res && typeof res.latency_ms === 'number' && res.latency_ms > 0
                        ? 'زمان پاسخ: ' + AB.fmt.faDigits(res.latency_ms) + ' میلی‌ثانیه'
                        : '';
                    const metaHtml = [modelPart, latencyPart].filter(Boolean).join(' · ');

                    if (isOk) {
                        const okMsg = res.message || 'اتصال به Gemini API با موفقیت برقرار شد.';
                        renderStatus(true, okMsg, metaHtml);
                        AB.toast(okMsg, 'success');
                    } else {
                        const errMsg = (res && res.error) ? res.error : 'اتصال به سرویس Gemini ناموفق بود.';
                        renderStatus(false, errMsg, metaHtml);
                        AB.toast(errMsg, 'error');
                    }
                })
                .catch(function (err) {
                    const msg = 'خطا در برقراری ارتباط با سرور' + (err && err.message ? ' (' + err.message + ')' : '.');
                    renderStatus(false, msg, '');
                    AB.toast(msg, 'error');
                })
                .finally(function () {
                    testBtn.removeAttribute('aria-busy');
                    testBtn.disabled = false;
                });
        });
    });
})();
