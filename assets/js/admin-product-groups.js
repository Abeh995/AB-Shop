/**
 * Admin Product Groups JS (assets/js/admin-product-groups.js)
 * Handles Grid/List view toggle for group members and group search filtering.
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'ab_pg_members_view';

    function initViewSwitchers() {
        var savedView = 'grid';
        try {
            var stored = localStorage.getItem(STORAGE_KEY);
            if (stored === 'list' || stored === 'grid') {
                savedView = stored;
            }
        } catch (e) {}

        var containers = document.querySelectorAll('[data-pg-view-container]');
        containers.forEach(function (container) {
            var btns = container.querySelectorAll('[data-pg-view-btn]');
            var listEl = container.querySelector('[data-pg-members-list]');
            if (!listEl) return;

            function applyView(view) {
                listEl.setAttribute('data-view', view);
                btns.forEach(function (btn) {
                    var active = btn.getAttribute('data-pg-view-btn') === view;
                    btn.classList.toggle('is-active', active);
                    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
                try {
                    localStorage.setItem(STORAGE_KEY, view);
                } catch (e) {}
            }

            applyView(savedView);

            btns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var v = btn.getAttribute('data-pg-view-btn');
                    if (v === 'grid' || v === 'list') {
                        applyView(v);
                    }
                });
            });
        });
    }

    function initGroupQuickFilter() {
        var input = document.getElementById('pgSidebarSearch');
        var list = document.getElementById('pgSidebarList');
        if (!input || !list) return;

        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            var items = list.querySelectorAll('[data-pg-name]');
            items.forEach(function (item) {
                var name = (item.getAttribute('data-pg-name') || '').toLowerCase();
                item.style.display = (q === '' || name.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    function initNewGroupInputSync() {
        var selectEl = document.getElementById('productGroupSelect');
        var newInput = document.getElementById('productNewGroupInput');
        if (!selectEl || !newInput) return;

        newInput.addEventListener('input', function () {
            if (newInput.value.trim() !== '') {
                selectEl.value = '0';
            }
        });
        selectEl.addEventListener('change', function () {
            if (selectEl.value !== '0' && selectEl.value !== '') {
                newInput.value = '';
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initViewSwitchers();
        initGroupQuickFilter();
        initNewGroupInputSync();
    });
})();
