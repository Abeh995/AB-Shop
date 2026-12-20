/**
 * Admin Product Background Studio — Interactive Gradient Builder,
 * Live Transparent-Sock Preview, and Dynamic Rule Target Selector.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const studioRoot = document.getElementById('bgStudioRoot');
        if (!studioRoot) return;

        const typeInput = document.getElementById('bgTypeInput');
        const colorHexInput = document.getElementById('bgColorHex');
        const cssValueInput = document.getElementById('bgCssValue');
        const fileInput = document.getElementById('bgImageInput');
        const typeButtons = studioRoot.querySelectorAll('.bg-studio-type-btn');
        const panelGradient = document.getElementById('bgPanelGradient');
        const panelImage = document.getElementById('bgPanelImage');

        const gradModeEl = document.getElementById('bgGradMode');
        const gradAngleEl = document.getElementById('bgGradAngle');
        const gradColor1El = document.getElementById('bgGradColor1');
        const gradColor2El = document.getElementById('bgGradColor2');

        const previewStage = document.getElementById('bgPreviewStage');
        const previewSockBtns = studioRoot.querySelectorAll('.bg-preview-sock-btn');
        const previewSockSvg = document.getElementById('bgPreviewSockSvg');

        let uploadedPreviewUrl = studioRoot.getAttribute('data-existing-image-url') || '';

        const SOCK_PALETTES = {
            dark: { body: '#23272f', cuff: '#c46c46', heel: '#161920' },
            light: { body: '#f7f4ef', cuff: '#b89180', heel: '#e5ddd0' },
            vivid: { body: '#2563eb', cuff: '#f59e0b', heel: '#1d4ed8' }
        };

        function setSockPalette(mode) {
            if (!previewSockSvg) return;
            const p = SOCK_PALETTES[mode] || SOCK_PALETTES.dark;
            const body = previewSockSvg.querySelector('[data-sock-part="body"]');
            const cuff = previewSockSvg.querySelector('[data-sock-part="cuff"]');
            const heel = previewSockSvg.querySelector('[data-sock-part="heel"]');
            if (body) body.setAttribute('fill', p.body);
            if (cuff) cuff.setAttribute('fill', p.cuff);
            if (heel) heel.setAttribute('fill', p.heel);
        }

        previewSockBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                previewSockBtns.forEach(function (b) { b.classList.remove('is-active'); });
                btn.classList.add('is-active');
                setSockPalette(btn.getAttribute('data-sock-mode'));
            });
        });

        function buildGradientFromControls() {
            if (!gradModeEl || !gradColor1El || !gradColor2El) return '';
            const c1 = gradColor1El.value || '#ffffff';
            const c2 = gradColor2El.value || '#ead6c7';
            const mode = gradModeEl.value || 'radial';
            const angle = gradAngleEl ? (gradAngleEl.value || '135') : '135';
            if (mode === 'linear') {
                return 'linear-gradient(' + angle + 'deg, ' + c1 + ' 0%, ' + c2 + ' 100%)';
            }
            return 'radial-gradient(circle at 50% 42%, ' + c1 + ' 0%, ' + c2 + ' 100%)';
        }

        function updateLivePreview() {
            if (!previewStage || !typeInput) return;
            const type = typeInput.value || 'solid';
            const baseColor = (colorHexInput && colorHexInput.value) ? colorHexInput.value : '#f6f2eb';

            previewStage.style.backgroundColor = baseColor;
            previewStage.style.backgroundImage = 'none';

            if (type === 'gradient' && cssValueInput && cssValueInput.value.trim() !== '') {
                previewStage.style.backgroundImage = cssValueInput.value.trim();
            } else if (type === 'image' && uploadedPreviewUrl) {
                previewStage.style.backgroundImage = 'url("' + uploadedPreviewUrl + '")';
            }
        }

        function setType(type) {
            if (typeInput) typeInput.value = type;
            typeButtons.forEach(function (b) {
                b.classList.toggle('is-active', b.getAttribute('data-bg-type') === type);
            });
            if (panelGradient) panelGradient.hidden = (type !== 'gradient');
            if (panelImage) panelImage.hidden = (type !== 'image');
            if (type === 'gradient' && cssValueInput && cssValueInput.value.trim() === '') {
                cssValueInput.value = buildGradientFromControls();
            }
            updateLivePreview();
        }

        typeButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                setType(btn.getAttribute('data-bg-type'));
            });
        });

        [gradModeEl, gradAngleEl, gradColor1El, gradColor2El].forEach(function (el) {
            if (!el) return;
            el.addEventListener('input', function () {
                if (cssValueInput) {
                    cssValueInput.value = buildGradientFromControls();
                }
                if (colorHexInput && gradColor2El) {
                    colorHexInput.value = gradColor2El.value;
                }
                setType('gradient');
            });
        });

        if (colorHexInput) {
            colorHexInput.addEventListener('input', updateLivePreview);
        }
        if (cssValueInput) {
            cssValueInput.addEventListener('input', updateLivePreview);
        }

        studioRoot.querySelectorAll('[data-bg-css]').forEach(function (el) {
            const st = el.getAttribute('data-bg-css');
            if (st) el.setAttribute('style', st);
        });

        studioRoot.querySelectorAll('.bg-studio-swatch-btn').forEach(function (swatch) {
            const swCss = swatch.getAttribute('data-swatch-css') || swatch.getAttribute('data-swatch-color') || '';
            if (swCss) swatch.style.background = swCss;
            swatch.addEventListener('click', function () {
                const swType = swatch.getAttribute('data-swatch-type') || 'gradient';
                const swColor = swatch.getAttribute('data-swatch-color') || '#f6f2eb';
                const swCssVal = swatch.getAttribute('data-swatch-css') || swColor;
                if (colorHexInput) colorHexInput.value = swColor;
                if (cssValueInput) cssValueInput.value = swCssVal;
                setType(swType);
            });
        });

        if (fileInput) {
            fileInput.addEventListener('change', function () {
                const file = fileInput.files && fileInput.files[0];
                if (!file) return;
                uploadedPreviewUrl = URL.createObjectURL(file);
                setType('image');
            });
        }

        // Dynamic Rule Scope -> Target Value Dropdown
        const scopeSelect = document.getElementById('bgRuleScopeType');
        const valueSelect = document.getElementById('bgRuleScopeValue');
        const rawOptionsAttr = studioRoot.getAttribute('data-target-options');

        if (scopeSelect && valueSelect && rawOptionsAttr) {
            let targetOptions = {};
            try {
                targetOptions = JSON.parse(rawOptionsAttr);
            } catch (e) {
                targetOptions = {};
            }

            function populateRuleTargets() {
                const scope = scopeSelect.value;
                valueSelect.innerHTML = '';
                let items = [];

                if (scope === 'category' && Array.isArray(targetOptions.categories)) {
                    items = targetOptions.categories.map(function (c) {
                        return { value: String(c.id), label: c.name };
                    });
                } else if (scope === 'brand' && Array.isArray(targetOptions.brands)) {
                    items = targetOptions.brands.map(function (b) {
                        return { value: String(b), label: String(b) };
                    });
                } else if (scope === 'tag' && Array.isArray(targetOptions.tags)) {
                    items = targetOptions.tags.map(function (t) {
                        return { value: String(t.id), label: t.name };
                    });
                } else if (scope === 'product' && Array.isArray(targetOptions.products)) {
                    items = targetOptions.products.map(function (p) {
                        return { value: String(p.id), label: p.name + (p.sku ? ' (' + p.sku + ')' : '') };
                    });
                } else if (scope === 'cuff_height' && targetOptions.cuff_heights) {
                    items = Object.keys(targetOptions.cuff_heights).map(function (k) {
                        return { value: k, label: targetOptions.cuff_heights[k] };
                    });
                } else if (scope === 'pattern' && targetOptions.patterns) {
                    items = Object.keys(targetOptions.patterns).map(function (k) {
                        return { value: k, label: targetOptions.patterns[k] };
                    });
                } else if (scope === 'gender' && targetOptions.genders) {
                    items = Object.keys(targetOptions.genders).map(function (k) {
                        return { value: k, label: targetOptions.genders[k] };
                    });
                }

                if (items.length === 0) {
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = 'موردی برای این بخش ثبت نشده است';
                    valueSelect.appendChild(opt);
                    return;
                }

                items.forEach(function (it) {
                    const opt = document.createElement('option');
                    opt.value = it.value;
                    opt.textContent = it.label;
                    valueSelect.appendChild(opt);
                });
            }

            scopeSelect.addEventListener('change', populateRuleTargets);
            populateRuleTargets();
        }

        // Sync gradient controls from existing cssValueInput when editing
        if (cssValueInput && cssValueInput.value.trim() !== '') {
            const rawCss = cssValueInput.value.trim();
            if (gradModeEl) {
                gradModeEl.value = rawCss.indexOf('linear-gradient') !== -1 ? 'linear' : 'radial';
            }
            const hexMatches = rawCss.match(/#[0-9a-fA-F]{3,8}/g);
            if (hexMatches && hexMatches.length >= 2) {
                if (gradColor1El) gradColor1El.value = hexMatches[0];
                if (gradColor2El) gradColor2El.value = hexMatches[hexMatches.length - 1];
            }
        }

        // Initialize current state
        setSockPalette('dark');
        setType(typeInput ? typeInput.value : 'gradient');
    });
})();
