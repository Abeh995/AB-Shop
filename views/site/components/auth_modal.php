<?php
/**
 * Global Storefront Auth Dialog:
 * - Desktop (>= 860px): Centered Modal
 * - Mobile (< 860px): Slide-up Bottom Sheet
 * Rendered in footer.php only for guest visitors.
 */
?>
<div class="c-auth-modal"
     id="abAuthModal"
     data-ab-auth-modal
     role="dialog"
     aria-modal="true"
     aria-labelledby="modal-auth-title"
     hidden>
    <div class="c-auth-modal__backdrop" data-ab-auth-close></div>
    <div class="c-auth-modal__sheet" role="document">
        <div class="c-auth-modal__handle" aria-hidden="true"></div>
        <button type="button"
                class="c-auth-modal__close"
                data-ab-auth-close
                aria-label="بستن پنجره ورود">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <line x1="18" y1="6" x2="6" y2="18"/>
                <line x1="6" y1="6" x2="18" y2="18"/>
            </svg>
        </button>

        <?php site_component('auth_workspace', [
            'mode' => 'modal',
            'activeTab' => 'login',
            'next' => '/account',
            'idPrefix' => 'modal-auth',
        ]); ?>
    </div>
</div>
