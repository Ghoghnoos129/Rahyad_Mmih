/**
 * توابع مشترک جاوااسکریپت و ارتباط امن AJAX با jQuery
 */
window.LMS = (function ($) {
    'use strict';

    function getCsrfToken() {
        return $('meta[name="csrf-token"]').attr('content') || '';
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function toPersianDigits(val) {
        const digits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return String(val ?? '').replace(/\d/g, d => digits[Number(d)]);
    }

    function toEnglishDigits(val) {
        const fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        const ar = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        let out = String(val ?? '');
        for (let i = 0; i < 10; i++) {
            out = out.split(fa[i]).join(String(i)).split(ar[i]).join(String(i));
        }
        return out;
    }

    function sanitizeUsername(val) {
        const latin = toEnglishDigits(val);
        const cleaned = latin.replace(/[^a-zA-Z0-9_.-]/g, '');
        return {
            value: cleaned,
            hadInvalid: cleaned !== latin
        };
    }

    function toast(message, type = 'info') {
        let $container = $('#toast-container');
        if ($container.length === 0) {
            $container = $('<div id="toast-container" class="toast-container"></div>').appendTo('body');
        }
        const cls = type === 'success' ? 'toast-success' : (type === 'error' ? 'toast-error' : 'toast-info');
        const $el = $('<div class="toast"></div>').addClass(cls).text(message);
        $container.append($el);
        setTimeout(() => {
            $el.fadeOut(250, function () { $(this).remove(); });
        }, 4200);
    }

    function apiGet(action, params = {}) {
        const query = $.extend({}, params, { action });
        return $.ajax({
            url: 'api.php',
            method: 'GET',
            data: query,
            dataType: 'json',
        }).fail(function (xhr) {
            const msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'خطا در ارتباط با سرور';
            toast(msg, 'error');
        });
    }

    function apiPost(action, payload = {}) {
        return $.ajax({
            url: 'api.php?action=' + encodeURIComponent(action),
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            headers: {
                'X-CSRF-Token': getCsrfToken(),
            },
            data: JSON.stringify(payload),
            dataType: 'json',
        }).fail(function (xhr) {
            const msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'خطا در انجام عملیات';
            toast(msg, 'error');
            if (xhr.status === 401) {
                setTimeout(() => { window.location.href = 'login.php'; }, 1200);
            }
        });
    }

    function apiUpload(action, formData) {
        return $.ajax({
            url: 'api.php?action=' + encodeURIComponent(action),
            method: 'POST',
            headers: {
                'X-CSRF-Token': getCsrfToken(),
            },
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
        }).fail(function (xhr) {
            const msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'خطا در بارگذاری فایل';
            toast(msg, 'error');
        });
    }

    function openModal(title, htmlContent) {
        $('#global-modal-title').text(title);
        $('#global-modal-body').html(htmlContent);
        $('#global-modal').addClass('open');
    }

    function closeModal() {
        $('#global-modal').removeClass('open');
        $('#global-modal-body').empty();
    }

    $(document).on('click', '.modal-close, #global-modal', function (e) {
        if (e.target === this) {
            closeModal();
        }
    });

    // جلوگیری از تایپ حروف فارسی در فیلد نام کاربری و تبدیل خودکار ارقام فارسی به انگلیسی
    $(document).on('input', '.js-username-input', function () {
        const res = sanitizeUsername(this.value);
        if (this.value !== res.value) {
            const pos = this.selectionStart;
            const diff = this.value.length - res.value.length;
            this.value = res.value;
            try {
                const newPos = Math.max(0, (pos || 0) - diff);
                this.setSelectionRange(newPos, newPos);
            } catch (e) {}
        }
        const $hint = $(this).closest('.form-group').find('.username-hint');
        if ($hint.length) {
            if (res.hadInvalid) {
                $hint.stop(true, true).fadeIn(120);
                clearTimeout(this._hintTimer);
                this._hintTimer = setTimeout(() => $hint.fadeOut(250), 2800);
            }
        }
    });

    $(document).on('keypress', '.js-username-input', function (e) {
        if (e.ctrlKey || e.metaKey || e.altKey || !e.key || e.key.length > 1) return;
        const ch = toEnglishDigits(e.key);
        if (!/^[a-zA-Z0-9_.-]$/.test(ch)) {
            e.preventDefault();
            const $hint = $(this).closest('.form-group').find('.username-hint');
            if ($hint.length) {
                $hint.stop(true, true).fadeIn(120);
                clearTimeout(this._hintTimer);
                this._hintTimer = setTimeout(() => $hint.fadeOut(250), 2800);
            }
        } else if (ch !== e.key) {
            // درج خودکار رقم انگلیسی به جای رقم فارسی/عربی
            e.preventDefault();
            const start = this.selectionStart || 0;
            const end = this.selectionEnd || 0;
            const val = this.value;
            this.value = val.slice(0, start) + ch + val.slice(end);
            try {
                this.setSelectionRange(start + 1, start + 1);
            } catch (err) {}
            $(this).trigger('input');
        }
    });

    return {
        getCsrfToken,
        escapeHtml,
        toPersianDigits,
        toEnglishDigits,
        sanitizeUsername,
        toast,
        apiGet,
        apiPost,
        apiUpload,
        openModal,
        closeModal,
    };
})(jQuery);


// دکمه مشاهده / مخفی کردن رمز عبور در کل سامانه
$(document).on('click', '.password-toggle', function () {
    const $btn = $(this);
    const targetSel = $btn.data('target');
    const $input = targetSel ? $(targetSel) : $btn.siblings('input');
    if ($input.length === 0) return;

    const isPassword = $input.attr('type') === 'password';
    $input.attr('type', isPassword ? 'text' : 'password');
    $btn.text(isPassword ? '🙈' : '👁');
    $btn.attr('aria-label', isPassword ? 'مخفی کردن رمز عبور' : 'مشاهده رمز عبور');
});
