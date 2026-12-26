/**
 * AB-Socks Image Studio Editor (assets/js/admin-media-studio.js)
 *
 * Canvas 2D editor with Infinite Transparent Out-Padding (zoom-out RGBA padding),
 * degree-by-degree rotation, filters, Gemini AI background removal with live timer,
 * client-side RGBA alpha extraction & edge-feathering, and Before/After split slider.
 */
(function () {
    'use strict';

    const RATIOS = {
        '1:1':  { w: 1200, h: 1200 },
        '4:5':  { w: 1080, h: 1350 },
        '3:4':  { w: 1080, h: 1440 },
        '16:9': { w: 1600, h: 900 },
        '9:16': { w: 900,  h: 1600 },
        'free': { w: 1200, h: 1200 }
    };

    class MediaStudio {
        constructor() {
            this.modal = document.getElementById('abStudioModal');
            this.canvas = document.getElementById('abStudioCanvas');
            if (!this.modal || !this.canvas) return;

            this.ctx = this.canvas.getContext('2d', { willReadFrequently: true });
            this.frame = document.getElementById('abStudioFrame');
            this.stage = document.getElementById('abStudioStage');
            this.compareBox = document.getElementById('abStudioCompare');
            this.compareBefore = document.getElementById('abCompareBefore');
            this.compareAfter = document.getElementById('abCompareAfter');
            this.compareDivider = document.getElementById('abCompareDivider');

            this.asset = null;
            this.img = null;
            this.onSavedCallback = null;
            this.aiTimerInterval = null;
            this.aiStartTime = 0;
            this.pendingAiDataUrl = null;
            this.beforeAiDataUrl = null;

            this.resetState();
            this.bindEvents();
        }

        resetState() {
            this.ratio = '1:1';
            this.zoom = 1.0;
            this.panX = 0;
            this.panY = 0;
            this.rotateDeg = 0;
            this.flipH = 1;
            this.flipV = 1;
            this.canvasBg = 'transparent';
            this.brightness = 100;
            this.contrast = 100;
            this.saturate = 100;
            this.pendingAiDataUrl = null;
            this.beforeAiDataUrl = null;

            this.syncInputs();
            if (this.compareBox) this.compareBox.hidden = true;
            this.canvas.hidden = false;
            const reviewBox = document.getElementById('abAiReviewBox');
            if (reviewBox) reviewBox.hidden = true;
            const statusBar = document.getElementById('abAiStatusBar');
            if (statusBar) statusBar.hidden = true;
        }

        syncInputs() {
            const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v; };
            const setTxt = (id, t) => { const el = document.getElementById(id); if (el) el.textContent = t; };

            setVal('abStudioZoom', Math.round(this.zoom * 100));
            setTxt('abStudioZoomVal', AB.fmt.faDigits(Math.round(this.zoom * 100)) + '%');
            setVal('abStudioRotate', this.rotateDeg);
            setTxt('abStudioRotateVal', AB.fmt.faDigits(this.rotateDeg) + '°');
            setVal('abFilterBright', this.brightness);
            setTxt('abValBright', AB.fmt.faDigits(this.brightness) + '%');
            setVal('abFilterContrast', this.contrast);
            setTxt('abValContrast', AB.fmt.faDigits(this.contrast) + '%');
            setVal('abFilterSaturate', this.saturate);
            setTxt('abValSaturate', AB.fmt.faDigits(this.saturate) + '%');

            document.querySelectorAll('#abStudioRatios [data-ratio]').forEach(btn => {
                btn.classList.toggle('is-active', btn.dataset.ratio === this.ratio);
            });
            document.querySelectorAll('[data-canvas-bg]').forEach(btn => {
                btn.classList.toggle('is-active', btn.dataset.canvasBg === this.canvasBg);
            });
        }

        open(asset, onSaved) {
            this.asset = asset;
            this.onSavedCallback = typeof onSaved === 'function' ? onSaved : null;
            this.resetState();

            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => {
                this.img = img;
                if (typeof this.modal.showModal === 'function' && !this.modal.open) {
                    this.modal.showModal();
                }
                this.fitInsideFrame();
            };
            img.onerror = () => AB.toast('خطا در بارگذاری تصویر برای ویرایش.', 'error');
            img.src = asset.url + (asset.url.includes('?') ? '&' : '?') + 't=' + Date.now();
        }

        getOutputSize() {
            if (this.ratio === 'free' && this.img) {
                const maxSide = 1400;
                const scale = Math.min(1, maxSide / Math.max(this.img.naturalWidth, this.img.naturalHeight));
                return {
                    w: Math.max(200, Math.round(this.img.naturalWidth * scale)),
                    h: Math.max(200, Math.round(this.img.naturalHeight * scale))
                };
            }
            return RATIOS[this.ratio] || RATIOS['1:1'];
        }

        fitInsideFrame() {
            if (!this.img) return;
            const out = this.getOutputSize();
            const rad = (this.rotateDeg * Math.PI) / 180;
            const cos = Math.abs(Math.cos(rad));
            const sin = Math.abs(Math.sin(rad));
            const rotW = this.img.naturalWidth * cos + this.img.naturalHeight * sin;
            const rotH = this.img.naturalWidth * sin + this.img.naturalHeight * cos;

            const fitZoom = Math.min(out.w / rotW, out.h / rotH);
            this.zoom = Math.max(0.25, Math.min(3.0, Number(fitZoom.toFixed(3))));
            this.panX = 0;
            this.panY = 0;
            this.syncInputs();
            this.render();
        }

        render() {
            if (!this.img) return;
            const out = this.getOutputSize();
            this.canvas.width = out.w;
            this.canvas.height = out.h;

            const badge = document.getElementById('abStudioDimsBadge');
            if (badge) badge.textContent = AB.fmt.faDigits(out.w) + '×' + AB.fmt.faDigits(out.h);

            // Size visual frame to fit stage viewport cleanly
            if (this.stage && this.frame) {
                const stageRect = this.stage.getBoundingClientRect();
                const maxW = Math.max(220, stageRect.width - 36);
                const maxH = Math.max(200, stageRect.height - 36);
                const viewScale = Math.min(maxW / out.w, maxH / out.h);
                this.frame.style.width = Math.round(out.w * viewScale) + 'px';
                this.frame.style.height = Math.round(out.h * viewScale) + 'px';
            }

            const ctx = this.ctx;
            ctx.clearRect(0, 0, out.w, out.h);

            if (this.canvasBg !== 'transparent') {
                ctx.fillStyle = this.canvasBg;
                ctx.fillRect(0, 0, out.w, out.h);
            }

            ctx.save();
            ctx.translate(out.w / 2 + this.panX, out.h / 2 + this.panY);
            ctx.rotate((this.rotateDeg * Math.PI) / 180);
            ctx.scale(this.zoom * this.flipH, this.zoom * this.flipV);
            ctx.filter = `brightness(${this.brightness}%) contrast(${this.contrast}%) saturate(${this.saturate}%)`;
            ctx.drawImage(this.img, -this.img.naturalWidth / 2, -this.img.naturalHeight / 2);
            ctx.restore();
            ctx.filter = 'none';
        }

        bindEvents() {
            document.getElementById('abStudioCloseBtn')?.addEventListener('click', () => this.modal.close());
            document.getElementById('abStudioResetBtn')?.addEventListener('click', () => {
                this.resetState();
                this.fitInsideFrame();
            });
            document.getElementById('abStudioFitInsideBtn')?.addEventListener('click', () => this.fitInsideFrame());

            document.querySelectorAll('#abStudioRatios [data-ratio]').forEach(btn => {
                btn.addEventListener('click', () => {
                    this.ratio = btn.dataset.ratio;
                    this.fitInsideFrame();
                });
            });

            document.querySelectorAll('[data-canvas-bg]').forEach(btn => {
                btn.addEventListener('click', () => {
                    this.canvasBg = btn.dataset.canvasBg;
                    this.syncInputs();
                    this.render();
                });
            });

            document.getElementById('abStudioZoom')?.addEventListener('input', (e) => {
                this.zoom = Number(e.target.value) / 100;
                this.syncInputs();
                this.render();
            });
            document.getElementById('abStudioRotate')?.addEventListener('input', (e) => {
                this.rotateDeg = Number(e.target.value);
                this.syncInputs();
                this.render();
            });
            document.getElementById('abStudioRotLeft')?.addEventListener('click', () => {
                this.rotateDeg = ((this.rotateDeg - 90 + 180) % 360) - 180;
                this.syncInputs();
                this.render();
            });
            document.getElementById('abStudioRotRight')?.addEventListener('click', () => {
                this.rotateDeg = ((this.rotateDeg + 90 + 180) % 360) - 180;
                this.syncInputs();
                this.render();
            });
            document.getElementById('abStudioFlipH')?.addEventListener('click', () => {
                this.flipH *= -1;
                this.render();
            });
            document.getElementById('abStudioFlipV')?.addEventListener('click', () => {
                this.flipV *= -1;
                this.render();
            });

            ['abFilterBright', 'abFilterContrast', 'abFilterSaturate'].forEach(id => {
                document.getElementById(id)?.addEventListener('input', () => {
                    this.brightness = Number(document.getElementById('abFilterBright').value);
                    this.contrast = Number(document.getElementById('abFilterContrast').value);
                    this.saturate = Number(document.getElementById('abFilterSaturate').value);
                    this.syncInputs();
                    this.render();
                });
            });

            // Pan inside canvas (pointer events for both mouse & touch)
            let dragging = false;
            let startX = 0, startY = 0, startPanX = 0, startPanY = 0;
            this.canvas.addEventListener('pointerdown', (e) => {
                dragging = true;
                startX = e.clientX;
                startY = e.clientY;
                startPanX = this.panX;
                startPanY = this.panY;
                this.canvas.setPointerCapture(e.pointerId);
            });
            this.canvas.addEventListener('pointermove', (e) => {
                if (!dragging) return;
                const rect = this.canvas.getBoundingClientRect();
                const scaleX = this.canvas.width / Math.max(1, rect.width);
                const scaleY = this.canvas.height / Math.max(1, rect.height);
                this.panX = startPanX + (e.clientX - startX) * scaleX;
                this.panY = startPanY + (e.clientY - startY) * scaleY;
                this.render();
            });
            this.canvas.addEventListener('pointerup', () => { dragging = false; });

            // Mobile studio tabs
            document.querySelectorAll('#abStudioMobileTabs [data-studio-tab]').forEach(tab => {
                tab.addEventListener('click', () => {
                    const target = tab.dataset.studioTab;
                    document.querySelectorAll('#abStudioMobileTabs [data-studio-tab]').forEach(t => t.classList.remove('is-active'));
                    tab.classList.add('is-active');
                    document.getElementById('abStudioToolsPanel')?.classList.toggle('is-tab-active', target === 'tools');
                    document.getElementById('abStudioAiPanel')?.classList.toggle('is-tab-active', target === 'ai');
                });
            });

            // Live Product Background Preview inside Studio
            document.querySelectorAll('#abStudioBgStrip [data-studio-bg]').forEach(chip => {
                if (chip.dataset.bgColor) chip.style.background = chip.dataset.bgColor;
                chip.addEventListener('click', () => {
                    document.querySelectorAll('#abStudioBgStrip .ab-media-bg-chip').forEach(c => c.classList.remove('is-active'));
                    chip.classList.add('is-active');
                    const val = chip.dataset.studioBg;
                    if (val === 'checker') {
                        this.frame.classList.add('ab-checkerboard');
                        this.frame.style.background = '';
                    } else {
                        this.frame.classList.remove('ab-checkerboard');
                        this.frame.style.background = val;
                    }
                });
            });

            // Gemini AI Remove BG & Refine
            document.getElementById('abStudioRemoveBgBtn')?.addEventListener('click', () => this.runGeminiBgRemoval(''));
            document.getElementById('abAiRefineBtn')?.addEventListener('click', () => {
                const prompt = (document.getElementById('abAiRefinePrompt')?.value || '').trim();
                this.runGeminiBgRemoval(prompt);
            });
            document.getElementById('abAiAcceptBtn')?.addEventListener('click', () => this.acceptAiResult());
            document.getElementById('abAiDismissBtn')?.addEventListener('click', () => this.dismissAiResult());

            // Split Before/After Slider Drag
            this.bindCompareSlider();

            // Save buttons
            document.getElementById('abStudioSaveNewBtn')?.addEventListener('click', () => this.saveResult('new'));
            document.getElementById('abStudioReplaceBtn')?.addEventListener('click', () => this.saveResult('replace'));

            window.addEventListener('resize', () => {
                if (this.modal.open) this.render();
            });
        }

        bindCompareSlider() {
            if (!this.compareDivider || !this.compareBox) return;
            let active = false;
            const updatePos = (clientX) => {
                const rect = this.compareBox.getBoundingClientRect();
                const pct = Math.max(2, Math.min(98, ((clientX - rect.left) / Math.max(1, rect.width)) * 100));
                this.compareDivider.style.left = pct + '%';
                this.compareAfter.style.clipPath = `inset(0 0 0 ${pct}%)`;
            };
            this.compareDivider.addEventListener('pointerdown', (e) => {
                active = true;
                this.compareDivider.setPointerCapture(e.pointerId);
            });
            this.compareBox.addEventListener('pointermove', (e) => {
                if (active) updatePos(e.clientX);
            });
            window.addEventListener('pointerup', () => { active = false; });
        }

        setAiStatus(state, text) {
            const bar = document.getElementById('abAiStatusBar');
            const label = document.getElementById('abAiStatusText');
            const prog = document.getElementById('abAiProgress');
            const timerEl = document.getElementById('abAiTimer');
            if (!bar || !label) return;

            bar.hidden = false;
            bar.className = 'ab-ai-status ' + (state === 'loading' ? 'is-loading' : state === 'error' ? 'is-error' : 'is-success');
            label.textContent = text;
            if (prog) prog.hidden = (state !== 'loading');

            clearInterval(this.aiTimerInterval);
            if (state === 'loading') {
                this.aiStartTime = Date.now();
                this.aiTimerInterval = setInterval(() => {
                    const sec = ((Date.now() - this.aiStartTime) / 1000).toFixed(1);
                    if (timerEl) timerEl.textContent = AB.fmt.faDigits(sec) + ' ثانیه';
                }, 100);
            }
        }

        setButtonBusy(id, busy, busyLabel) {
            const btn = document.getElementById(id);
            if (!btn) return;
            if (busy) {
                if (!btn.dataset.origLabel) btn.dataset.origLabel = btn.textContent;
                btn.disabled = true;
                if (busyLabel) btn.textContent = busyLabel;
            } else {
                btn.disabled = false;
                if (btn.dataset.origLabel) {
                    btn.textContent = btn.dataset.origLabel;
                    delete btn.dataset.origLabel;
                }
            }
        }

        async runGeminiBgRemoval(refinePrompt) {
            if (this.aiBusy) return;
            this.aiBusy = true;
            this.setButtonBusy('abStudioRemoveBgBtn', true, 'در حال پردازش...');
            this.setButtonBusy('abAiRefineBtn', true, 'در حال اصلاح...');

            if (!this.beforeAiDataUrl) {
                this.beforeAiDataUrl = this.canvas.toDataURL('image/png');
            }
            const sourceUrl = this.beforeAiDataUrl;
            this.setAiStatus('loading', refinePrompt ? 'در حال اعمال اصلاحیه با Gemini...' : 'در حال ارسال تصویر و حذف پس‌زمینه...');

            try {
                const res = await AB.api.post('/ajax/admin_media.php', {
                    action: 'ai_edit',
                    image_data_url: sourceUrl,
                    mime_type: 'image/png',
                    prompt: refinePrompt,
                    mode: 'remove_bg'
                });

                const rawDataUrl = `data:${res.mime_type || 'image/png'};base64,${res.image_base64}`;
                const transparentDataUrl = await this.extractTransparentAlpha(rawDataUrl);

                this.pendingAiDataUrl = transparentDataUrl;
                this.compareBefore.src = sourceUrl;
                this.compareAfter.src = transparentDataUrl;
                if (this.compareDivider) this.compareDivider.style.left = '50%';
                if (this.compareAfter) this.compareAfter.style.clipPath = 'inset(0 0 0 50%)';
                this.canvas.hidden = true;
                this.compareBox.hidden = false;
                document.getElementById('abAiReviewBox').hidden = false;

                const sec = ((res.elapsed_ms || 0) / 1000).toFixed(1);
                this.setAiStatus('success', `پردازش با ${res.model} در ${AB.fmt.faDigits(sec)} ثانیه انجام شد.`);
            } catch (err) {
                this.setAiStatus('error', err.message || 'خطا در ارتباط با Gemini AI');
            } finally {
                this.aiBusy = false;
                this.setButtonBusy('abStudioRemoveBgBtn', false);
                this.setButtonBusy('abAiRefineBtn', false);
            }
        }

        /**
         * Edge-connected white-matte removal with soft alpha feathering so Gemini's
         * solid white studio output becomes a clean RGBA transparent PNG.
         */
        extractTransparentAlpha(dataUrl) {
            return new Promise((resolve) => {
                const im = new Image();
                im.onload = () => {
                    const c = document.createElement('canvas');
                    c.width = im.naturalWidth;
                    c.height = im.naturalHeight;
                    const cx = c.getContext('2d');
                    cx.drawImage(im, 0, 0);

                    const imgData = cx.getImageData(0, 0, c.width, c.height);
                    const d = imgData.data;
                    const w = c.width;
                    const h = c.height;

                    // Check if image already has significant transparency
                    let alphaCount = 0;
                    for (let i = 3; i < d.length; i += 16) {
                        if (d[i] < 245) alphaCount++;
                    }
                    if (alphaCount > 50) {
                        resolve(dataUrl);
                        return;
                    }

                    // BFS flood-fill from image borders for near-white background pixels
                    const visited = new Uint8Array(w * h);
                    const queue = new Int32Array(w * h);
                    let head = 0, tail = 0;

                    const isBgLike = (idx) => {
                        const p = idx * 4;
                        const r = d[p], g = d[p + 1], b = d[p + 2];
                        const max = Math.max(r, g, b);
                        const min = Math.min(r, g, b);
                        return r > 232 && g > 232 && b > 232 && (max - min) < 22;
                    };

                    const push = (x, y) => {
                        if (x < 0 || y < 0 || x >= w || y >= h) return;
                        const idx = y * w + x;
                        if (visited[idx]) return;
                        if (isBgLike(idx)) {
                            visited[idx] = 1;
                            queue[tail++] = idx;
                        }
                    };

                    for (let x = 0; x < w; x++) { push(x, 0); push(x, h - 1); }
                    for (let y = 0; y < h; y++) { push(0, y); push(w - 1, y); }

                    while (head < tail) {
                        const cur = queue[head++];
                        const p = cur * 4;
                        d[p + 3] = 0; // Make fully transparent
                        const x = cur % w;
                        const y = (cur - x) / w;
                        push(x + 1, y);
                        push(x - 1, y);
                        push(x, y + 1);
                        push(x, y - 1);
                    }

                    // Soft edge feathering for pixels adjacent to transparent background
                    for (let y = 1; y < h - 1; y++) {
                        for (let x = 1; x < w - 1; x++) {
                            const idx = y * w + x;
                            if (visited[idx]) continue;
                            const hasBgNeighbor = visited[idx - 1] || visited[idx + 1] || visited[idx - w] || visited[idx + w];
                            if (hasBgNeighbor) {
                                const p = idx * 4;
                                const lum = (d[p] + d[p + 1] + d[p + 2]) / 3;
                                if (lum > 215) {
                                    d[p + 3] = Math.max(40, Math.round(255 - (lum - 215) * 4));
                                }
                            }
                        }
                    }

                    cx.putImageData(imgData, 0, 0);
                    resolve(c.toDataURL('image/png'));
                };
                im.src = dataUrl;
            });
        }

        acceptAiResult() {
            if (!this.pendingAiDataUrl) return;
            const im = new Image();
            im.onload = () => {
                this.img = im;
                this.zoom = 1;
                this.panX = 0;
                this.panY = 0;
                this.rotateDeg = 0;
                this.flipH = 1;
                this.flipV = 1;
                this.pendingAiDataUrl = null;
                this.beforeAiDataUrl = null;
                this.compareBox.hidden = true;
                this.canvas.hidden = false;
                document.getElementById('abAiReviewBox').hidden = true;
                this.fitInsideFrame();
                AB.toast('نتیجه Gemini روی بوم اعمال شد. اکنون می‌توانید ذخیره کنید.', 'success');
            };
            im.src = this.pendingAiDataUrl;
        }

        dismissAiResult() {
            this.pendingAiDataUrl = null;
            this.beforeAiDataUrl = null;
            this.compareBox.hidden = true;
            this.canvas.hidden = false;
            document.getElementById('abAiReviewBox').hidden = true;
            document.getElementById('abAiStatusBar').hidden = true;
        }

        async saveResult(saveMode) {
            if (!this.asset || this.saveBusy) return;
            if (this.pendingAiDataUrl) {
                AB.toast('ابتدا دکمه «تایید نتیجه» را بزنید تا نتیجه هوش مصنوعی روی بوم اعمال و تنظیمات قاب/نور حفظ شود.', 'warning', 4500);
                return;
            }

            this.saveBusy = true;
            this.setButtonBusy('abStudioSaveNewBtn', true, 'در حال ذخیره...');
            this.setButtonBusy('abStudioReplaceBtn', true, 'در حال ذخیره...');

            const dataUrl = this.canvas.toDataURL('image/png');
            try {
                const res = await AB.api.post('/ajax/admin_media.php', {
                    action: 'save_studio',
                    image_data_url: dataUrl,
                    folder: this.asset.folder || 'products',
                    save_mode: saveMode,
                    source_asset_id: this.asset.id,
                    title: this.asset.title || '',
                    alt_text: this.asset.alt_text || ''
                });
                AB.toast(saveMode === 'replace' ? 'تصویر با موفقیت جایگزین شد.' : 'نسخه جدید در گالری ذخیره شد.', 'success');
                this.modal.close();
                if (this.onSavedCallback) this.onSavedCallback(res.asset);
            } catch (err) {
                AB.toast(err.message || 'خطا در ذخیره تصویر.', 'error');
            } finally {
                this.saveBusy = false;
                this.setButtonBusy('abStudioSaveNewBtn', false);
                this.setButtonBusy('abStudioReplaceBtn', false);
            }
        }
    }

    window.ABMediaStudio = new MediaStudio();
})();
