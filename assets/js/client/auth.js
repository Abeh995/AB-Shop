/**
 * Storefront Unified Auth Module (assets/js/client/auth.js)
 * Handles 2-tab switching, Modal/Bottom-Sheet triggers, Phone/Email detection,
 * Context-Aware Password/OTP toggle with 60s countdown, and In-Place SMS verification.
 */
(function (window, document) {
  'use strict';

  const ABClient = window.ABClient;
  if (!ABClient || !ABClient.behavior) return;

  const normalizeDigits = function (val) {
    return String(val || '')
      .replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 1776); })
      .replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 1632); });
  };

  const getCsrf = function () {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  };

  const postForm = function (url, formData) {
    if (!formData.has('csrf_token')) {
      formData.append('csrf_token', getCsrf());
    }
    return fetch(url, {
      method: 'POST',
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json'
      },
      body: formData
    }).then(function (res) {
      return res.json().catch(function () {
        return { ok: false, message: 'پاسخ نامعتبر از سرور دریافت شد.' };
      });
    });
  };

  ABClient.behavior.register('auth-workspace', '[data-ab-auth-workspace]', function (root) {
    const tabs = root.querySelectorAll('[data-ab-auth-tab]');
    const panels = root.querySelectorAll('[data-ab-auth-panel]');
    const feedback = root.querySelector('[data-ab-auth-feedback]');
    const titleEl = root.querySelector('.c-auth-workspace__title');
    const subtitleEl = root.querySelector('[data-ab-auth-subtitle]');

    const loginForm = root.querySelector('[data-ab-auth-login-form]');
    const signupForm = root.querySelector('[data-ab-auth-signup-form]');
    const verifyForm = root.querySelector('[data-ab-auth-verify-form]');

    const identifierInput = root.querySelector('[data-ab-identifier-input]');
    const channelBadge = root.querySelector('[data-ab-channel-badge]');
    const secretInput = root.querySelector('[data-ab-secret-input]');
    const secretLabel = root.querySelector('[data-ab-secret-label]');
    const secretHint = root.querySelector('[data-ab-secret-hint]');
    const sendOtpBtn = root.querySelector('[data-ab-send-otp]');
    const switchPasswordBtn = root.querySelector('[data-ab-switch-password]');

    const verifyTargetEl = root.querySelector('[data-ab-verify-target]');
    const resendOtpBtn = root.querySelector('[data-ab-resend-otp]');
    const verifyBackBtn = root.querySelector('[data-ab-verify-back]');

    let otpTimerId = null;
    let resendTimerId = null;
    let lastSignupTab = 'signup';

    const showFeedback = function (type, message) {
      if (!feedback) return;
      if (!message) {
        feedback.hidden = true;
        feedback.textContent = '';
        feedback.className = 'c-auth-feedback';
        return;
      }
      feedback.className = 'c-auth-feedback c-auth-feedback--' + (type === 'success' ? 'success' : 'error');
      feedback.textContent = message;
      feedback.hidden = false;
    };

    const switchTab = function (tabName) {
      showFeedback(null, '');
      if (tabName === 'login' || tabName === 'signup') {
        root.setAttribute('data-active-tab', tabName);
        if (titleEl) {
          titleEl.textContent = tabName === 'signup' ? 'ساخت حساب کاربری' : 'خوش آمدید';
        }
        if (subtitleEl) {
          subtitleEl.textContent = tabName === 'signup'
            ? 'با شماره موبایل حساب بسازید و سفارش‌هایتان را آسان پیگیری کنید.'
            : 'با شماره موبایل یا ایمیل وارد شوید؛ هم با رمز ثابت و هم با کد یک‌بارمصرف.';
        }
        if (tabName === 'signup' && identifierInput && signupForm) {
          const signupPhone = signupForm.querySelector('input[name="phone"]');
          const idVal = normalizeDigits(identifierInput.value).trim();
          if (signupPhone && !signupPhone.value.trim() && /^09[0-9]{9}$/.test(idVal)) {
            signupPhone.value = idVal;
          }
        }
      }
      tabs.forEach(function (btn) {
        const isTarget = btn.getAttribute('data-ab-auth-tab') === tabName;
        btn.classList.toggle('is-active', isTarget);
        btn.setAttribute('aria-selected', isTarget ? 'true' : 'false');
      });
      panels.forEach(function (panel) {
        const isTarget = panel.getAttribute('data-ab-auth-panel') === tabName;
        panel.classList.toggle('is-active', isTarget);
        panel.hidden = !isTarget;
      });
    };

    tabs.forEach(function (btn) {
      btn.addEventListener('click', function () {
        switchTab(btn.getAttribute('data-ab-auth-tab'));
      });
    });

    // Show/Hide password toggles
    root.querySelectorAll('[data-ab-toggle-visibility]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const wrap = btn.closest('.c-auth-secret-wrap');
        const input = wrap ? wrap.querySelector('input') : null;
        if (!input) return;
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        const openIcon = btn.querySelector('.c-auth-eye-open');
        const closedIcon = btn.querySelector('.c-auth-eye-closed');
        if (openIcon) openIcon.hidden = isHidden;
        if (closedIcon) closedIcon.hidden = !isHidden;
      });
    });

    // Normalize digits on phone inputs and OTP inputs
    root.querySelectorAll('[data-ab-phone-input]').forEach(function (input) {
      input.addEventListener('input', function () {
        const cleaned = normalizeDigits(input.value).replace(/[^\d+]/g, '');
        if (input.value !== cleaned) input.value = cleaned;
      });
    });

    if (secretInput) {
      secretInput.addEventListener('input', function () {
        if (secretInput.getAttribute('inputmode') === 'numeric') {
          const cleaned = normalizeDigits(secretInput.value).replace(/[^\d]/g, '').slice(0, 6);
          if (secretInput.value !== cleaned) secretInput.value = cleaned;
        }
      });
    }

    if (verifyForm) {
      const verifyCodeInput = verifyForm.querySelector('input[name="code"]');
      if (verifyCodeInput) {
        verifyCodeInput.addEventListener('input', function () {
          const cleaned = normalizeDigits(verifyCodeInput.value).replace(/[^\d]/g, '').slice(0, 6);
          if (verifyCodeInput.value !== cleaned) verifyCodeInput.value = cleaned;
        });
      }
    }

    // Detect Mobile vs Email dynamically on unified identifier field
    if (identifierInput && channelBadge) {
      const updateChannelHint = function () {
        const val = normalizeDigits(identifierInput.value).trim();
        if (val === '') {
          channelBadge.hidden = true;
          return;
        }
        if (/^(\+?98|0)?9\d{0,9}$/.test(val)) {
          channelBadge.textContent = 'موبایل';
          channelBadge.hidden = false;
        } else if (val.includes('@')) {
          channelBadge.textContent = 'ایمیل';
          channelBadge.hidden = false;
        } else {
          channelBadge.hidden = true;
        }
      };
      identifierInput.addEventListener('input', updateChannelHint);
      updateChannelHint();
    }

    // Context-aware Secret field: switch between Password mode and OTP mode
    const setOtpMode = function (enabled, message) {
      if (!secretInput) return;
      if (enabled) {
        secretInput.type = 'text';
        secretInput.setAttribute('inputmode', 'numeric');
        secretInput.setAttribute('autocomplete', 'one-time-code');
        secretInput.setAttribute('maxlength', '6');
        secretInput.placeholder = 'کد ۶ رقمی ارسال‌شده';
        secretInput.value = '';
        secretInput.focus();
        if (secretLabel) secretLabel.textContent = 'کد تایید یک‌بارمصرف';
        if (switchPasswordBtn) switchPasswordBtn.hidden = false;
        if (secretHint && message) {
          secretHint.textContent = message;
          secretHint.classList.add('is-otp-active');
        }
      } else {
        secretInput.type = 'password';
        secretInput.removeAttribute('inputmode');
        secretInput.setAttribute('autocomplete', 'current-password');
        secretInput.removeAttribute('maxlength');
        secretInput.placeholder = 'رمز عبور یا کد ۶ رقمی';
        if (secretLabel) secretLabel.textContent = 'رمز عبور یا کد یک‌بارمصرف';
        if (switchPasswordBtn) switchPasswordBtn.hidden = true;
        if (secretHint) {
          secretHint.textContent = 'رمزتان را فراموش کرده‌اید؟ با دکمه «دریافت کد» پیامک یا ایمیل یک‌بارمصرف بگیرید.';
          secretHint.classList.remove('is-otp-active');
        }
      }
    };

    if (switchPasswordBtn) {
      switchPasswordBtn.addEventListener('click', function () {
        setOtpMode(false);
        if (secretInput) secretInput.focus();
      });
    }

    const startCooldown = function (btn, seconds, defaultLabel, timerRefSetter) {
      let remaining = Number(seconds) || 60;
      btn.disabled = true;
      const tick = function () {
        if (remaining <= 0) {
          btn.disabled = false;
          btn.textContent = defaultLabel;
          return;
        }
        btn.textContent = remaining + ' ثانیه';
        remaining -= 1;
        timerRefSetter(window.setTimeout(tick, 1000));
      };
      tick();
    };

    // Send OTP button inside Login tab
    if (sendOtpBtn && identifierInput) {
      sendOtpBtn.addEventListener('click', function () {
        const identifier = normalizeDigits(identifierInput.value).trim();
        if (!identifier) {
          showFeedback('error', 'ابتدا شماره موبایل یا ایمیل خود را وارد کنید.');
          identifierInput.focus();
          return;
        }

        showFeedback(null, '');
        sendOtpBtn.disabled = true;
        sendOtpBtn.textContent = 'در حال ارسال...';

        const fd = new FormData();
        fd.append('identifier', identifier);

        postForm('/ajax/auth_send_otp.php', fd)
          .then(function (data) {
            if (data.ok) {
              setOtpMode(true, data.message);
              if (otpTimerId) window.clearTimeout(otpTimerId);
              startCooldown(sendOtpBtn, data.wait_seconds || 60, 'ارسال مجدد', function (id) { otpTimerId = id; });
            } else {
              showFeedback('error', data.message || 'امکان ارسال کد وجود ندارد.');
              if (data.wait_seconds) {
                if (otpTimerId) window.clearTimeout(otpTimerId);
                startCooldown(sendOtpBtn, data.wait_seconds, 'دریافت کد', function (id) { otpTimerId = id; });
              } else {
                sendOtpBtn.disabled = false;
                sendOtpBtn.textContent = 'دریافت کد';
              }
            }
          })
          .catch(function () {
            showFeedback('error', 'خطا در ارتباط با سرور. لطفاً دوباره تلاش کنید.');
            sendOtpBtn.disabled = false;
            sendOtpBtn.textContent = 'دریافت کد';
          });
      });
    }

    const openVerifyStep = function (maskedTarget, returnTab, waitSeconds, infoMsg) {
      lastSignupTab = returnTab || 'signup';
      if (verifyTargetEl) verifyTargetEl.textContent = maskedTarget || '';
      switchTab('verify');
      if (infoMsg) showFeedback('success', infoMsg);
      const codeInput = verifyForm ? verifyForm.querySelector('input[name="code"]') : null;
      if (codeInput) {
        codeInput.value = '';
        codeInput.focus();
      }
      if (resendOtpBtn) {
        if (resendTimerId) window.clearTimeout(resendTimerId);
        startCooldown(resendOtpBtn, waitSeconds || 60, 'ارسال مجدد کد', function (id) { resendTimerId = id; });
      }
    };

    // AJAX Login submit
    if (loginForm) {
      loginForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const submitBtn = loginForm.querySelector('.c-auth-submit');
        const originalText = submitBtn ? submitBtn.textContent : 'ورود به حساب';
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'در حال بررسی...';
        }
        showFeedback(null, '');

        postForm('/ajax/auth_login.php', new FormData(loginForm))
          .then(function (data) {
            if (data.ok) {
              window.location.href = data.redirect || '/account';
              return;
            }
            if (data.needs_verification) {
              openVerifyStep(data.masked_phone, 'login', data.wait_seconds || 60, data.message);
              return;
            }
            showFeedback('error', data.message || 'اطلاعات ورود نادرست است.');
          })
          .catch(function () {
            showFeedback('error', 'خطا در ارتباط با سرور.');
          })
          .finally(function () {
            if (submitBtn) {
              submitBtn.disabled = false;
              submitBtn.textContent = originalText;
            }
          });
      });
    }

    // AJAX Signup submit
    if (signupForm) {
      signupForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const submitBtn = signupForm.querySelector('.c-auth-submit');
        const originalText = submitBtn ? submitBtn.textContent : 'ثبت‌نام و دریافت کد تایید';
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'در حال ثبت‌نام...';
        }
        showFeedback(null, '');

        postForm('/ajax/auth_signup.php', new FormData(signupForm))
          .then(function (data) {
            if (data.ok && data.step === 'verify_phone') {
              openVerifyStep(data.masked_phone, 'signup', data.wait_seconds || 60, data.message);
              return;
            }
            if (data.ok && data.redirect) {
              window.location.href = data.redirect;
              return;
            }
            showFeedback('error', data.message || 'خطا در ثبت‌نام.');
          })
          .catch(function () {
            showFeedback('error', 'خطا در ارتباط با سرور.');
          })
          .finally(function () {
            if (submitBtn) {
              submitBtn.disabled = false;
              submitBtn.textContent = originalText;
            }
          });
      });
    }

    // AJAX In-Place Verify OTP submit
    if (verifyForm) {
      verifyForm.addEventListener('submit', function (e) {
        e.preventDefault();
        const submitBtn = verifyForm.querySelector('.c-auth-submit');
        const originalText = submitBtn ? submitBtn.textContent : 'تایید و ورود به حساب';
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'در حال تایید...';
        }
        showFeedback(null, '');

        postForm('/ajax/auth_verify_otp.php', new FormData(verifyForm))
          .then(function (data) {
            if (data.ok) {
              window.location.href = data.redirect || '/account';
              return;
            }
            showFeedback('error', data.message || 'کد وارد شده نادرست است.');
          })
          .catch(function () {
            showFeedback('error', 'خطا در ارتباط با سرور.');
          })
          .finally(function () {
            if (submitBtn) {
              submitBtn.disabled = false;
              submitBtn.textContent = originalText;
            }
          });
      });
    }

    if (resendOtpBtn) {
      resendOtpBtn.addEventListener('click', function () {
        const fd = new FormData();
        fd.append('action', 'resend');
        resendOtpBtn.disabled = true;
        postForm('/ajax/auth_verify_otp.php', fd)
          .then(function (data) {
            if (data.ok) {
              showFeedback('success', data.message);
              if (resendTimerId) window.clearTimeout(resendTimerId);
              startCooldown(resendOtpBtn, data.wait_seconds || 60, 'ارسال مجدد کد', function (id) { resendTimerId = id; });
            } else {
              showFeedback('error', data.message || 'امکان ارسال مجدد وجود ندارد.');
              if (data.wait_seconds) {
                startCooldown(resendOtpBtn, data.wait_seconds, 'ارسال مجدد کد', function (id) { resendTimerId = id; });
              } else {
                resendOtpBtn.disabled = false;
              }
            }
          })
          .catch(function () {
            showFeedback('error', 'خطا در ارتباط با سرور.');
            resendOtpBtn.disabled = false;
          });
      });
    }

    if (verifyBackBtn) {
      verifyBackBtn.addEventListener('click', function () {
        switchTab(lastSignupTab);
      });
    }

    root.addEventListener('ab:auth-configure', function (e) {
      const detail = (e && e.detail) || {};
      const nextPath = typeof detail.next === 'string' && detail.next.indexOf('/') === 0 && detail.next.indexOf('//') !== 0
        ? detail.next
        : '/account';
      root.querySelectorAll('input[name="next"]').forEach(function (input) {
        input.value = nextPath;
      });
      if (detail.tab === 'login' || detail.tab === 'signup') {
        switchTab(detail.tab);
      }
    });

    root.addEventListener('ab:auth-reset', function () {
      showFeedback(null, '');
      if (secretInput) {
        if (secretInput.getAttribute('inputmode') === 'numeric') {
          setOtpMode(false);
        }
        secretInput.value = '';
      }
      if (signupForm) {
        const signupPass = signupForm.querySelector('input[name="password"]');
        if (signupPass) signupPass.value = '';
      }
      if (verifyForm) {
        const verifyCode = verifyForm.querySelector('input[name="code"]');
        if (verifyCode) verifyCode.value = '';
      }
    });
  });

  // Global Modal (Desktop) / Bottom-Sheet (Mobile) Controller
  ABClient.behavior.register('auth-modal', '[data-ab-auth-modal]', function (modalEl) {
    let lastFocused = null;
    const workspace = modalEl.querySelector('[data-ab-auth-workspace]');

    const resolveTriggerNext = function (trigger) {
      const raw = trigger ? trigger.getAttribute('data-ab-auth-next') : '';
      if (raw === 'current') {
        return (window.location.pathname || '/') + (window.location.search || '');
      }
      if (raw && raw.indexOf('/') === 0 && raw.indexOf('//') !== 0) {
        return raw;
      }
      return '/account';
    };

    const openModal = function (trigger) {
      lastFocused = document.activeElement;
      if (workspace) {
        const nextPath = resolveTriggerNext(trigger);
        const tab = (trigger && trigger.getAttribute('data-ab-auth-tab')) || 'login';
        workspace.dispatchEvent(new CustomEvent('ab:auth-configure', {
          detail: { next: nextPath, tab: tab }
        }));
      }
      modalEl.hidden = false;
      document.body.style.overflow = 'hidden';
      const firstInput = modalEl.querySelector('[data-ab-identifier-input]');
      if (firstInput) {
        window.setTimeout(function () { firstInput.focus(); }, 60);
      }
    };

    const closeModal = function () {
      modalEl.hidden = true;
      document.body.style.overflow = '';
      if (workspace) {
        workspace.dispatchEvent(new CustomEvent('ab:auth-reset'));
      }
      if (lastFocused && typeof lastFocused.focus === 'function') {
        lastFocused.focus();
      }
    };

    document.addEventListener('click', function (e) {
      const trigger = e.target.closest('[data-ab-auth-trigger]');
      if (trigger) {
        e.preventDefault();
        openModal(trigger);
      }
    });

    modalEl.querySelectorAll('[data-ab-auth-close]').forEach(function (el) {
      el.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !modalEl.hidden) {
        closeModal();
      }
    });
  });
})(window, document);
