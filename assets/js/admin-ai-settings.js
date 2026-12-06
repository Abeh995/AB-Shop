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

        const renderStatus = function (state, headline, details) {
            statusEl.setAttribute('data-state', state);
            let html = '<strong>' + AB.fmt.esc(headline) + '</strong>';
            if (details) {
                html += '<div class="gemini-test-meta">' + details + '</div>';
            }
            statusEl.innerHTML = html;
            statusEl.hidden = false;
        };

        const startRealtimeTicker = function (headline) {
            const startedAt = Date.now();
            const update = function () {
                const sec = Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
                renderStatus('info', headline, 'سپری‌شده: ' + AB.fmt.faDigits(sec) + ' ثانیه · برای جلوگیری از فریز شدن صفحه، حداکثر زمان انتظار ۲۵ ثانیه است.');
            };
            update();
            return setInterval(update, 1000);
        };

        testBtn.addEventListener('click', function () {
            testBtn.setAttribute('aria-busy', 'true');
            testBtn.disabled = true;
            const ticker = startRealtimeTicker('در حال استعلام DoH از dns.delusional.ir و تست اتصال به Gemini API...');

            const fd = new FormData();
            fd.append('action', 'test');

            AB.api.post('/ajax/admin_ai_gemini.php', fd, { timeoutMs: 25000 })
                .then(function (res) {
                    clearInterval(ticker);
                    const isOk = Boolean(res && res.ok);
                    const modelPart = res && res.model
                        ? 'مدل: <span class="mono-num" dir="ltr">' + AB.fmt.esc(res.model) + '</span>'
                        : '';
                    const transportPart = res && res.transport
                        ? 'مسیر: <span class="mono-num" dir="ltr">' + AB.fmt.esc(res.transport) + '</span>'
                        : '';
                    const latencyPart = res && typeof res.latency_ms === 'number' && res.latency_ms > 0
                        ? 'زمان پاسخ: ' + AB.fmt.faDigits(res.latency_ms) + ' میلی‌ثانیه'
                        : '';
                    const metaHtml = [modelPart, transportPart, latencyPart].filter(Boolean).join(' · ');

                    if (isOk) {
                        const okMsg = res.message || 'اتصال به Gemini API با موفقیت برقرار شد.';
                        renderStatus('success', okMsg, metaHtml);
                        AB.toast(okMsg, 'success');
                    } else {
                        const errMsg = (res && res.error) ? res.error : 'اتصال به سرویس Gemini ناموفق بود.';
                        renderStatus('error', errMsg, metaHtml);
                        AB.toast(errMsg, 'error');
                    }
                })
                .catch(function (err) {
                    clearInterval(ticker);
                    const msg = 'خطا در برقراری ارتباط با سرور' + (err && err.message ? ' (' + err.message + ')' : '.');
                    renderStatus('error', msg, '');
                    AB.toast(msg, 'error');
                })
                .finally(function () {
                    clearInterval(ticker);
                    testBtn.removeAttribute('aria-busy');
                    testBtn.disabled = false;
                });
        });

        const fetchModelsBtn = document.getElementById('geminiFetchModelsBtn');
        const modelsPickerEl = document.getElementById('geminiModelsPicker');
        const modelInputEl = document.getElementById('geminiModelInput');

        if (fetchModelsBtn && modelsPickerEl && modelInputEl) {
            fetchModelsBtn.addEventListener('click', function () {
                fetchModelsBtn.setAttribute('aria-busy', 'true');
                fetchModelsBtn.disabled = true;
                const ticker = startRealtimeTicker('در حال دریافت فهرست مدل‌های فعال از Gemini API...');

                const fd = new FormData();
                fd.append('action', 'list_models');

                AB.api.post('/ajax/admin_ai_gemini.php', fd, { timeoutMs: 25000 })
                    .then(function (res) {
                        clearInterval(ticker);
                        if (!res || !res.ok || !Array.isArray(res.models) || res.models.length === 0) {
                            const msg = (res && res.error) ? res.error : 'مدل فعالی از API دریافت نشد.';
                            renderStatus('error', msg, '');
                            AB.toast(msg, 'error');
                            return;
                        }

                        const currentVal = (modelInputEl.value || '').trim();
                        let html = '';
                        res.models.forEach(function (m) {
                            const id = String(m.id || '');
                            const active = id === currentVal ? ' is-active' : '';
                            html += '<button type="button" class="ab-chip' + active + '" data-model-id="' + AB.fmt.esc(id) + '" title="' + AB.fmt.esc(m.display_name || id) + '">' + AB.fmt.esc(id) + '</button>';
                        });
                        modelsPickerEl.innerHTML = html;
                        modelsPickerEl.hidden = false;
                        const okMsg = AB.fmt.faDigits(res.models.length) + ' مدل فعال دریافت شد.';
                        renderStatus('success', okMsg, '');
                        AB.toast(okMsg, 'success');
                    })
                    .catch(function (err) {
                        clearInterval(ticker);
                        const msg = 'خطا در دریافت مدل‌ها' + (err && err.message ? ' (' + err.message + ')' : '.');
                        renderStatus('error', msg, '');
                        AB.toast(msg, 'error');
                    })
                    .finally(function () {
                        clearInterval(ticker);
                        fetchModelsBtn.removeAttribute('aria-busy');
                        fetchModelsBtn.disabled = false;
                    });
            });

            modelsPickerEl.addEventListener('click', function (e) {
                const chip = e.target.closest('[data-model-id]');
                if (!chip) return;
                const selectedId = chip.getAttribute('data-model-id') || '';
                modelInputEl.value = selectedId;
                modelsPickerEl.querySelectorAll('[data-model-id]').forEach(function (c) {
                    c.classList.toggle('is-active', c === chip);
                });
                AB.toast('مدل «' + selectedId + '» انتخاب شد. برای اعمال، تنظیمات را ذخیره کنید.', 'info');
            });
        }
    });
})();
