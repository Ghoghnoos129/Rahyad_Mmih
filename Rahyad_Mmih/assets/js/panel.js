/**
 * منطق کامل پنل آموزشی و مدیریتی (SPA با jQuery AJAX)
 * نسخه ۰.۸.۰.۰
 */
$(function () {
    'use strict';

    const currentRole = $('body').data('user-role');
    const isAdminLike = ['admin', 'sub_admin'].includes(currentRole);
    const isStaff = ['admin', 'sub_admin', 'vice_dean', 'instructor'].includes(currentRole);
    const siteLimits = {
        title: Number($('body').data('limit-title') || 45),
        subtitle: Number($('body').data('limit-subtitle') || 70),
        desc: Number($('body').data('limit-desc') || 160)
    };
    const genderLabels = { male: 'مرد', female: 'زن' };

    let cachedCourses = [];
    let cachedTerms = [];
    let cachedGroups = [];
    let cachedUsers = [];
    let cachedPosts = [];
    let cachedSliders = [];
    let activeClassId = null;
    let questionUidCounter = 0;

    const roleLabels = {
        admin: 'مدیر کل اصلی',
        sub_admin: 'مدیر فرعی',
        vice_dean: 'معاون آموزشی',
        author: 'نویسنده / مسئول مطالب',
        instructor: 'استاد',
        student: 'دانش‌پژوه'
    };

    const termStatusLabels = {
        upcoming: { text: 'شروع نشده', cls: 'pill-warning' },
        active: { text: 'فعال', cls: 'pill-success' },
        archived: { text: 'بایگانی‌شده', cls: 'pill' }
    };

    const classStatusLabels = {
        upcoming: { text: 'در شرف برگزاری', cls: 'pill-warning' },
        active: { text: 'در حال برگزاری', cls: 'pill-success' },
        completed: { text: 'پایان یافته', cls: 'pill' },
        archived: { text: 'بایگانی‌شده', cls: 'pill' }
    };

    const attendanceLabels = {
        present: 'حاضر',
        absent: 'غایب',
        late: 'تأخیر',
        excused: 'غیبت موجه'
    };

    $('#mobile-sidebar-toggle').on('click', () => $('#panel-sidebar').toggleClass('open'));

    // باز و بسته کردن سایدبار با jQuery بدون تداخل با فوتر یا آکاردئون
    if (localStorage.getItem('lms_sidebar_collapsed') === '1') {
        $('#panel-layout').addClass('sidebar-collapsed');
    }
    $('#sidebar-collapse-btn').on('click', function () {
        const $layout = $('#panel-layout');
        $layout.toggleClass('sidebar-collapsed');
        $('.sidebar-submenu').removeAttr('style');
        localStorage.setItem('lms_sidebar_collapsed', $layout.hasClass('sidebar-collapsed') ? '1' : '0');
    });

    // آکاردئون منوهای سایدبار: در ابتدا فقط گروه اول باز است و با باز شدن هر گروه بقیه بسته می‌شوند
    $(document).on('click', '.sidebar-group-toggle', function () {
        if ($('#panel-layout').hasClass('sidebar-collapsed')) return;
        const $grp = $(this).closest('.sidebar-group');
        const isOpen = $grp.hasClass('open');
        $('.sidebar-group').not($grp).removeClass('open').children('.sidebar-submenu').slideUp(160, function () {
            $(this).removeAttr('style');
        });
        if (isOpen) {
            $grp.removeClass('open').children('.sidebar-submenu').slideUp(160, function () {
                $(this).removeAttr('style');
            });
        } else {
            $grp.addClass('open').children('.sidebar-submenu').hide().slideDown(170, function () {
                $(this).removeAttr('style');
            });
        }
    });

    $('.sidebar-link[data-tab], .footer-tab-jump[data-tab], [data-tab-jump]').on('click', function () {
        const tab = $(this).data('tab') || $(this).data('tab-jump');
        const $targetLink = $(`.sidebar-link[data-tab="${tab}"]`);
        $('.sidebar-link[data-tab]').removeClass('active');
        $targetLink.addClass('active');
        const $parentGroup = $targetLink.closest('.sidebar-group');
        if ($parentGroup.length && !$parentGroup.hasClass('open')) {
            $('.sidebar-group').removeClass('open').children('.sidebar-submenu').removeAttr('style');
            $parentGroup.addClass('open');
        }
        $('#panel-sidebar').removeClass('open');
        $('#topbar-user-menu').removeClass('open');
        loadTab(tab);
    });

    // منوی کشویی کاربر در بالای صفحه سمت چپ (حساب کاربری، تنظیمات مدیر، خروج)
    $('#topbar-user-btn').on('click', function (e) {
        e.stopPropagation();
        const isOpen = $('#topbar-user-menu').toggleClass('open').hasClass('open');
        $(this).attr('aria-expanded', isOpen ? 'true' : 'false');
    });
    $(document).on('click', function (e) {
        if (!$(e.target).closest('.user-menu-wrap').length) {
            $('#topbar-user-menu').removeClass('open');
            $('#topbar-user-btn').attr('aria-expanded', 'false');
        }
    });
    $(document).on('click', '.js-user-menu-tab', function () {
        const tab = $(this).data('tab');
        $('.sidebar-link[data-tab]').removeClass('active');
        $('#topbar-user-menu').removeClass('open');
        $('#topbar-user-btn').attr('aria-expanded', 'false');
        loadTab(tab);
    });

    $('#panel-quick-search').on('input', function () {
        const q = ($(this).val() || '').trim().toLowerCase();
        $('#panel-content .table tbody tr, #panel-content .panel-arch-course-card, #panel-content .session-card').each(function () {
            const txt = ($(this).text() || '').toLowerCase();
            $(this).toggle(q === '' || txt.indexOf(q) !== -1);
        });
    });

    function loadTab(tab) {
        const map = {
            overview: renderOverview,
            tickets: renderTicketsTab,
            schedule: renderScheduleTab,
            report_card: renderReportCardTab,
            certificates: renderCertificatesTab,
            teacher_kardex: renderTeacherKardexTab,
            teacher_finance: renderTeacherFinanceAdminTab,
            student_finance: renderStudentFinanceTab,
            courses: renderCoursesTab,
            study_groups: renderStudyGroupsTab,
            classes: renderClassesTab,
            holidays: renderHolidaysTab,
            posts: renderPostsTab,
            post_create: () => renderPostEditorView(0),
            comments: renderCommentsTab,
            sliders: renderSlidersTab,
            users: renderUsersTab,
            question_bank: renderQuestionBankTab,
            evaluations: renderEvaluationsTab,
            surveys: renderSurveysTab,
            broadcast: renderBroadcastTab,
            profile: renderProfileTab,
            settings: renderSettingsTab,
            security: renderSecurityTab
        };
        if (map[tab]) map[tab]();
    }

    function bindImageUploader(fileInputSel, hiddenInputSel, previewImgSel, prefix, actionName = 'upload_image') {
        $(document).off('change', fileInputSel).on('change', fileInputSel, function () {
            const file = this.files && this.files[0];
            if (!file) return;
            const fd = new FormData();
            fd.append('image_file', file);
            fd.append('prefix', prefix);
            LMS.toast('در حال بارگذاری تصویر...', 'info');
            LMS.apiUpload(actionName, fd).done(function (res) {
                if (res.ok && res.data.url) {
                    if (hiddenInputSel) $(hiddenInputSel).val(res.data.url);
                    if (previewImgSel) $(previewImgSel).attr('src', res.data.url).show();
                    LMS.toast(res.message, 'success');
                }
            });
        });
    }

    function formatToman(n) {
        return LMS.toPersianDigits(Number(n || 0).toLocaleString('en-US')) + ' تومان';
    }

    // ==================== اعلانات زنگوله ====================
    function refreshNotificationsBadge() {
        LMS.apiGet('notifications_list').done(function (res) {
            if (!res.ok) return;
            const cnt = Number(res.data.unread_count || 0);
            const $badge = $('#notif-unread-badge');
            if (cnt > 0) $badge.text(LMS.toPersianDigits(cnt)).show();
            else $badge.hide();
        });
    }

    $('#btn-open-notifs').on('click', function () {
        LMS.apiGet('notifications_list').done(function (res) {
            if (!res.ok) return;
            const items = res.data.items || [];
            const html = items.length ? items.map(n => `
                <div class="session-card" style="padding:12px;margin-bottom:8px;${Number(n.is_read) ? 'opacity:0.75' : 'border-right:4px solid var(--primary)'}">
                    <div style="display:flex;justify-content:space-between;gap:8px">
                        <strong>${LMS.escapeHtml(n.title)}</strong>
                        ${!Number(n.is_read) ? '<span class="pill pill-primary">جدید</span>' : ''}
                    </div>
                    ${n.message ? `<div style="font-size:0.86rem;color:var(--slate-600);margin-top:4px">${LMS.escapeHtml(n.message)}</div>` : ''}
                </div>
            `).join('') : '<div style="text-align:center;color:var(--slate-600)">اعلانی برای نمایش وجود ندارد.</div>';

            LMS.openModal('اعلانات سامانه', `
                <div style="margin-bottom:12px;text-align:left">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-mark-notifs-read">علامت‌گذاری همه به‌عنوان خوانده‌شده</button>
                </div>
                ${html}
            `);
        });
    });

    $(document).on('click', '#btn-mark-notifs-read', function () {
        LMS.apiPost('notifications_mark_read', {}).done(function (res) {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                LMS.closeModal();
                refreshNotificationsBadge();
            }
        });
    });

    // ==================== ۱. پیشخوان و کلاس‌ها (منطبق بر طرح نسخه ۰.۵.۲.۰) ====================
    function renderOverview() {
        $('#panel-page-title').text('پیشخوان آموزشی');
        LMS.apiGet('dashboard_overview').done(function (res) {
            if (!res.ok) return;
            const user = res.data.user || {};
            const stats = res.data.stats || {};
            const classes = res.data.classes || [];
            const upcoming = res.data.upcoming_sessions || [];
            const recNotifs = res.data.recent_notifications || [];
            const weekAct = res.data.weekly_activity || [0, 0, 0, 0, 0, 0, 0];

            if (isStaff) {
                $('#online-status-badge').html(
                    res.data.online_platform_configured
                        ? '<span class="pill pill-success">سرویس کلاس آنلاین متصل</span>'
                        : '<span class="pill pill-warning">سرویس کلاس آنلاین تنظیم‌نشده</span>'
                );
            }

            const firstName = (user.full_name || 'کاربر').split(' ')[0];
            const firstClass = classes[0] || null;
            const welcomeCta = currentRole === 'author'
                ? `<button type="button" class="btn btn-primary footer-tab-jump" data-tab="posts">انتشار و مدیریت مطالب &larr;</button>`
                : (firstClass
                    ? `<button type="button" class="btn btn-primary btn-open-class" data-class-id="${firstClass.id}" data-class-title="${LMS.escapeHtml(firstClass.course_title + ' — ' + firstClass.title)}">${currentRole === 'student' ? 'ادامه آخرین درس' : 'ورود به آخرین کلاس'} &larr;</button>`
                    : (isStaff ? `<button type="button" class="btn btn-primary footer-tab-jump" data-tab="classes">مدیریت ترم‌ها و درس‌ها &larr;</button>` : `<a href="index.php#courses-section" class="btn btn-primary">مشاهده دوره‌ها &larr;</a>`));

            const welcomeBannerHtml = `
                <div class="ornament-panel panel-welcome-banner">
                    <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament right" style="width:46px;height:42px;opacity:0.9" aria-hidden="true">
                    <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament left" style="width:46px;height:42px;opacity:0.9" aria-hidden="true">
                    <div style="padding-right:34px">
                        <h3 style="margin:0 0 4px;font-size:1.22rem;font-weight:900;color:var(--primary)">سلام ${LMS.escapeHtml(firstName)} عزیز، خوش آمدید</h3>
                        <div style="font-size:0.86rem;color:var(--slate-600)">${LMS.escapeHtml(res.data.role_label || '')} • وضعیت حساب: <strong style="color:var(--success)">فعال</strong></div>
                    </div>
                    <div style="padding-left:34px">${welcomeCta}</div>
                </div>
            `;

            const statCard = (icoFile, label, val) => `
                <div class="stat-card">
                    <div class="stat-card-ico"><img src="assets/img/kit/${icoFile}" alt="" style="width:28px;height:28px;object-fit:contain"></div>
                    <div class="stat-label">${label}</div>
                    <div class="stat-value">${val}</div>
                </div>
            `;

            let statsHtml = '';
            if (isAdminLike) {
                statsHtml =
                    statCard('ico-book.png', 'کل دوره‌ها:', LMS.toPersianDigits(stats.courses_count || 0) + ' دوره') +
                    statCard('ico-calendar.png', 'کل درس‌ها:', LMS.toPersianDigits(stats.classes_count || 0) + ' درس') +
                    statCard('ico-cert.png', 'دانش‌پژوهان:', LMS.toPersianDigits(stats.students_count || 0) + ' نفر') +
                    statCard('ico-exam.png', 'پست‌ها و مقالات:', LMS.toPersianDigits(stats.posts_count || 0) + ' مطلب');
            } else if (currentRole === 'author') {
                statsHtml =
                    statCard('ico-exam.png', 'کل مطالب و مقالات:', LMS.toPersianDigits(stats.posts_count || 0) + ' مطلب') +
                    statCard('ico-book.png', 'مطالب منتشرشده:', LMS.toPersianDigits(stats.published_posts || 0) + ' مطلب') +
                    statCard('ico-cert.png', 'نوشته‌های من:', LMS.toPersianDigits(stats.my_posts || 0) + ' مطلب') +
                    statCard('ico-clock.png', 'دیدگاه‌های در انتظار:', LMS.toPersianDigits(stats.pending_comments || 0) + ' دیدگاه');
            } else if (currentRole === 'student') {
                statsHtml =
                    statCard('ico-book.png', 'درس‌های فعال:', LMS.toPersianDigits(stats.classes_count || 0) + ' درس') +
                    statCard('ico-cert.png', 'پیشرفت کل ترم:', LMS.toPersianDigits(stats.progress_percent || 0) + '٪') +
                    statCard('ico-clock.png', 'ساعات مطالعه:', LMS.toPersianDigits(stats.study_hours || 0) + ' ساعت') +
                    statCard('ico-exam.png', 'آزمون‌های قبول‌شده:', LMS.toPersianDigits(stats.passed_exams || 0) + ' آزمون');
            } else {
                statsHtml =
                    statCard('ico-book.png', 'کلاس‌های من:', LMS.toPersianDigits(stats.classes_count || 0) + ' کلاس') +
                    statCard('ico-cert.png', 'دانش‌پژوهان:', LMS.toPersianDigits(stats.students_count || 0) + ' نفر') +
                    statCard('ico-clock.png', 'جلسات ثبت‌شده:', LMS.toPersianDigits(stats.sessions_count || 0) + ' جلسه');
            }

            const mihrabOverlay = `
                <svg class="mihrab-svg-frame" viewBox="0 0 600 220" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0,0 H600 V220 H0 Z M52,220 V115 C52,70 165,42 300,14 C435,42 548,70 548,115 V220 Z" fill="#ffffff" fill-rule="evenodd"/>
                    <path d="M52,220 V115 C52,70 165,42 300,14 C435,42 548,70 548,115 V220" fill="none" stroke="#c8963b" stroke-width="2.2"/>
                </svg>
            `;

            let classesHtml = '<div class="card" style="text-align:center;color:var(--slate-600)">هنوز درسی در دسترس نیست.</div>';
            if (classes.length > 0) {
                classesHtml = '<div class="panel-courses-grid">' + classes.map(cl => {
                    const totS = Math.max(1, Number(cl.sessions_count || 0));
                    const compS = Number(cl.completed_sessions || 0);
                    const pct = currentRole === 'student' ? Math.min(100, Math.round((compS / totS) * 100)) : 100;
                    const progressLine = currentRole === 'student'
                        ? `${LMS.toPersianDigits(pct)}٪ • ${LMS.toPersianDigits(compS)} از ${LMS.toPersianDigits(cl.sessions_count || 0)} جلسه`
                        : `${LMS.toPersianDigits(cl.enrolled_count || 0)} دانش‌پژوه • ${LMS.toPersianDigits(cl.sessions_count || 0)} جلسه`;
                    const thumb = cl.thumbnail_path
                        ? `<img src="${LMS.escapeHtml(cl.thumbnail_path)}" alt="${LMS.escapeHtml(cl.course_title)}">`
                        : `<div style="position:relative;z-index:1"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg></div>`;

                    return `
                        <article class="panel-arch-course-card">
                            <div class="panel-arch-thumb">${thumb}${mihrabOverlay}</div>
                            <div class="panel-arch-body">
                                <h4 style="margin:0;font-size:1rem;font-weight:800;color:var(--primary)">${LMS.escapeHtml(cl.title)}</h4>
                                <div style="display:flex;justify-content:center;gap:6px;flex-wrap:wrap">
                                    <span class="pill pill-primary">${LMS.escapeHtml(cl.course_title)}</span>
                                    <span class="pill pill-gold">${LMS.escapeHtml(cl.term_title)}</span>
                                </div>
                                ${cl.group_title ? `<div style="font-size:0.78rem;color:var(--slate-600)">گروه: <strong>${LMS.escapeHtml(cl.group_title)}</strong></div>` : ''}
                                <div class="quota-bar-wrap" style="height:7px;margin:4px 0 2px"><div class="quota-bar-fill" style="width:${pct}%"></div></div>
                                <div style="font-size:0.78rem;color:var(--slate-600)">${progressLine}</div>
                                <div style="display:flex;gap:8px;margin-top:auto">
                                    <button type="button" class="btn btn-primary btn-sm btn-open-class" style="flex:1" data-class-id="${cl.id}" data-class-title="${LMS.escapeHtml(cl.course_title + ' — ' + cl.title)}">
                                        ${currentRole === 'student' ? 'ادامه مشاهده' : 'مدیریت جلسات و آزمون'}
                                    </button>
                                    ${currentRole !== 'student' ? `<button type="button" class="btn btn-outline btn-sm btn-class-students" data-class-id="${cl.id}">دانش‌پژوهان</button>` : ''}
                                </div>
                            </div>
                        </article>
                    `;
                }).join('') + '</div>';
            }

            const pad2 = n => LMS.toPersianDigits(String(n).padStart(2, '0'));
            const upcomingRowsHtml = upcoming.length ? upcoming.map((u, idx) => `
                <div style="display:flex;align-items:center;gap:12px;padding:10px 12px;border:1px solid var(--border);border-radius:12px;margin-bottom:8px;background:#fafbfd">
                    <span class="post-number-badge" style="margin-right:0">${pad2(idx + 1)}</span>
                    <div style="flex:1;min-width:0">
                        <div style="font-weight:700;font-size:0.88rem;color:var(--primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${LMS.escapeHtml(u.title)}</div>
                        <div style="font-size:0.76rem;color:var(--slate-600)">${LMS.escapeHtml(u.course_title)} • ${LMS.escapeHtml(u.class_title)}</div>
                    </div>
                    <span class="pill ${u.session_type === 'online_alocom' ? 'pill-info' : 'pill-gold'}">${u.session_type === 'online_alocom' ? 'کلاس زنده' : 'آفلاین'}</span>
                </div>
            `).join('') : '<div style="color:var(--slate-600);font-size:0.86rem">هنوز جلسه‌ای برای نمایش وجود ندارد.</div>';

            const dayNames = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];
            const maxAct = Math.max(1, ...weekAct.map(Number));
            const barsHtml = dayNames.map((lbl, idx) => {
                const v = Number(weekAct[idx] || 0);
                const h = v > 0 ? Math.max(18, Math.round((v / maxAct) * 100)) : 12;
                return `
                    <div class="weekly-bar-col">
                        <div class="weekly-bar-track"><div class="weekly-bar-fill" style="height:${h}%"></div></div>
                        <span class="weekly-bar-label">${lbl}</span>
                    </div>
                `;
            }).join('');

            const notifsHtml = recNotifs.length ? recNotifs.map(n => `
                <div style="padding:10px 14px;border:1px solid var(--border);border-radius:10px;margin-bottom:8px;background:#fafbfd;display:flex;justify-content:space-between;gap:10px;align-items:center">
                    <span><strong style="color:var(--primary)">${LMS.escapeHtml(n.title)}:</strong> <span style="font-size:0.84rem;color:var(--slate-600)">${LMS.escapeHtml(n.message || '')}</span></span>
                    ${!Number(n.is_read) ? '<span class="pill pill-primary">جدید</span>' : ''}
                </div>
            `).join('') : '<div style="color:var(--slate-600);font-size:0.86rem">اعلان تازه‌ای ثبت نشده است.</div>';

            const statsBlockHtml = `${welcomeBannerHtml}<div class="stats-grid">${statsHtml}</div>`;
            const classesBlockHtml = currentRole === 'author' ? `
                <div class="grid-3" style="margin-bottom:22px">
                    <div class="ornament-panel" style="padding:20px;text-align:center">
                        <h4 style="margin:0 0 8px;color:var(--primary)">انتشار مطلب جدید</h4>
                        <p style="font-size:0.86rem;color:var(--slate-600);margin:0 0 14px">نگارش مقاله، درج تصویر شاخص، برچسب‌ها و سئو</p>
                        <button type="button" class="btn btn-primary btn-sm footer-tab-jump" data-tab="posts">ورود به بخش مطالب</button>
                    </div>
                    <div class="ornament-panel" style="padding:20px;text-align:center">
                        <h4 style="margin:0 0 8px;color:var(--primary)">مدیریت دیدگاه‌ها</h4>
                        <p style="font-size:0.86rem;color:var(--slate-600);margin:0 0 14px">بررسی، تایید یا پاسخ‌دهی به دیدگاه‌های کاربران</p>
                        <button type="button" class="btn btn-outline btn-sm footer-tab-jump" data-tab="comments">بررسی دیدگاه‌ها</button>
                    </div>
                    <div class="ornament-panel" style="padding:20px;text-align:center">
                        <h4 style="margin:0 0 8px;color:var(--primary)">تیکت‌ها و پشتیبانی</h4>
                        <p style="font-size:0.86rem;color:var(--slate-600);margin:0 0 14px">ارتباط مستقیم با مدیریت و پیگیری موارد محتوایی</p>
                        <button type="button" class="btn btn-outline btn-sm footer-tab-jump" data-tab="tickets">باز کردن تیکت‌ها</button>
                    </div>
                </div>
                <div class="ornament-panel" style="padding:20px">
                    <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tr" aria-hidden="true">
                    <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tl" aria-hidden="true">
                    <h4 class="card-title" style="margin-bottom:12px">اطلاعیه‌ها و آخرین فعالیت‌ها</h4>
                    ${notifsHtml}
                </div>
            ` : `
                <div style="margin-bottom:22px">
                    <div class="section-header-classic" style="margin-bottom:14px">
                        <h3 style="margin:0;color:var(--primary);font-weight:900">${currentRole === 'student' ? 'دوره‌ها و درس‌های در حال یادگیری' : 'درس‌ها و کلاس‌های آموزشی'}</h3>
                        ${currentRole === 'student' ? '<a href="index.php#courses-section" class="section-link">مشاهده همه دوره‌ها &larr;</a>' : ''}
                    </div>
                    ${classesHtml}
                </div>
                <div class="panel-two-col">
                    <div class="ornament-panel" style="padding:20px">
                        <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tr" aria-hidden="true">
                        <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tl" aria-hidden="true">
                        <h4 class="card-title" style="margin-bottom:12px">برنامه جلسات و دروس</h4>
                        ${upcomingRowsHtml}
                    </div>
                    <div class="ornament-panel" style="padding:20px">
                        <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tr" aria-hidden="true">
                        <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tl" aria-hidden="true">
                        <h4 class="card-title" style="margin-bottom:8px">روند فعالیت هفتگی</h4>
                        <div class="weekly-bars-wrap">${barsHtml}</div>
                        <div style="text-align:center;font-size:0.8rem;color:var(--slate-600);margin-top:10px">توزیع فعالیت آموزشی در روزهای هفته</div>
                    </div>
                </div>
                <div class="ornament-panel" style="padding:20px">
                    <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tr" aria-hidden="true">
                    <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tl" aria-hidden="true">
                    <h4 class="card-title" style="margin-bottom:12px">اطلاعیه‌ها و آخرین فعالیت‌ها</h4>
                    ${notifsHtml}
                </div>
            `;

            let prefs = [{ id: 'stats', visible: true }, { id: 'classes', visible: true }];
            try {
                const rawPrefs = res.data.user && res.data.user.dashboard_prefs ? JSON.parse(res.data.user.dashboard_prefs) : null;
                if (Array.isArray(rawPrefs) && rawPrefs.length > 0) prefs = rawPrefs;
            } catch (e) {}

            const blocksMap = { stats: statsBlockHtml, classes: classesBlockHtml };
            const orderedHtml = prefs.filter(p => p.visible !== false && blocksMap[p.id]).map(p => blocksMap[p.id]).join('');
            $('#panel-content').html(orderedHtml || (statsBlockHtml + classesBlockHtml));
        });
    }

    // ==================== ۲. جلسات کلاس، تعطیلی، صوت، امتحان، توجیه غیبت ====================
    $(document).on('click', '.btn-open-class', function () {
        activeClassId = Number($(this).data('class-id'));
        loadClassSessions(activeClassId, $(this).data('class-title') || 'جلسات کلاس');
    });

    function loadClassSessions(classId, classTitle = 'جلسات کلاس') {
        $('#panel-page-title').text(classTitle);
        LMS.apiGet('sessions_list', { class_id: classId }).done(function (res) {
            if (!res.ok) return;
            const sessions = res.data.sessions || [];
            const mode = res.data.mode;

            let html = `
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:18px">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-back-overview">بازگشت به کلاس‌ها</button>
                    ${mode === 'staff' ? `<button type="button" class="btn btn-primary btn-sm" id="btn-new-session" data-class-id="${classId}">+ افزودن جلسه جدید</button>` : ''}
                </div>
            `;

            if (res.data.locked_gate === 'payment') {
                const rulesHtml = res.data.rules_text ? `<div style="margin-top:12px;padding:10px 14px;border-radius:10px;background:#fff;border:1px solid var(--border);font-size:0.84rem;text-align:right"><strong>قوانین و مقررات ترم:</strong><br>${LMS.escapeHtml(res.data.rules_text).replace(/\n/g, '<br>')}</div>` : '';
                html += `<div class="card" style="text-align:center;border-right:4px solid var(--warning)">
                    <h3 style="margin-top:0;color:var(--primary)">دسترسی به درس‌های این ترم نیازمند پرداخت شهریه است</h3>
                    <p style="color:var(--slate-600)">${LMS.escapeHtml(res.data.lock_reason || '')}</p>
                    ${rulesHtml}
                    <div style="margin-top:14px">
                        <button type="button" class="btn btn-primary" onclick="$('.sidebar-link[data-tab=student_finance]').trigger('click')">رفتن به پرداخت شهریه (درگاه یا رسید)</button>
                    </div>
                </div>`;
            } else if (res.data.locked_gate === 'progression') {
                html += `<div class="card" style="text-align:center;border-right:4px solid var(--danger)">
                    <h3 style="margin-top:0;color:var(--danger)">عدم احراز شرط ورود به ترم جدید</h3>
                    <p style="color:var(--slate-600)">${LMS.escapeHtml(res.data.lock_reason || '')}</p>
                </div>`;
            } else {
                if (res.data.term_completed) {
                    html += `<div class="card" style="border-right:4px solid var(--success);background:#f0fdf4;margin-bottom:14px">
                        <strong style="color:#166534">${LMS.escapeHtml(res.data.term_completed_message || '')}</strong>
                        <div style="margin-top:8px"><button type="button" class="btn btn-success btn-sm" onclick="$('.sidebar-link[data-tab=certificates]').trigger('click')">مشاهده و دریافت گواهی پایان ترم</button></div>
                    </div>`;
                }
                if (sessions.length === 0) {
                    html += '<div class="card" style="text-align:center;color:var(--slate-600)">هنوز جلسه‌ای برای این کلاس تعریف نشده است.</div>';
                } else if (mode === 'student') {
                    html += sessions.map(s => renderStudentSessionCard(s)).join('');
                } else {
                    html += sessions.map(s => renderStaffSessionCard(s)).join('');
                }
            }
            $('#panel-content').html(html);
        });
    }

    $(document).on('click', '#btn-back-overview', () => renderOverview());

    function renderStudentSessionCard(s) {
        const isOnline = s.session_type === 'online_alocom';
        const locked = !s.is_unlocked;
        const isHeld = Number(s.is_held ?? 1) === 1;
        const typePill = isOnline ? '<span class="pill pill-info">کلاس آنلاین</span>' : '<span class="pill pill-primary">جلسه آفلاین صوتی</span>';

        let bodyHtml = '';
        if (!isHeld) {
            bodyHtml = `<div style="margin-top:12px;padding:12px;border-radius:10px;background:var(--danger-bg);color:#991b1b;font-size:0.9rem"><strong>جلسه تعطیل / لغو شده:</strong> ${LMS.escapeHtml(s.cancel_reason || 'توسط مدیریت یا استاد لغو شد.')}</div>`;
        } else if (locked) {
            bodyHtml = `<div style="margin-top:12px;padding:12px;border-radius:10px;background:#fef3c7;color:#92400e;font-size:0.9rem"><strong>قفل شده:</strong> ${LMS.escapeHtml(s.lock_reason || 'ابتدا جلسه قبلی را تکمیل کنید.')}</div>`;
        } else if (!isOnline) {
            const audioHtml = s.has_audio
                ? `<div class="audio-player-box"><div style="font-size:0.84rem;margin-bottom:6px;color:var(--slate-600)">پخش صوت (${LMS.escapeHtml(s.audio_original_name || 'فایل درس')})</div><audio controls class="lesson-audio" data-session-id="${s.id}" preload="metadata"><source src="stream.php?session_id=${s.id}"></audio></div>`
                : `<div style="margin-top:10px;color:var(--slate-600);font-size:0.88rem">فایل صوتی این جلسه هنوز بارگذاری نشده است.</div>`;
            let examAction = '';
            if (s.exam_id) {
                if (s.exam_passed) {
                    examAction = `<span class="pill pill-success">امتحان قبول شد (${LMS.toPersianDigits(s.best_score || 0)}٪)</span> <button type="button" class="btn btn-outline btn-sm btn-take-exam" data-session-id="${s.id}">شرکت مجدد</button>`;
                } else if (Number(s.pending_review_count || 0) > 0) {
                    examAction = `<span class="pill pill-warning">در انتظار تصحیح استاد</span>`;
                } else {
                    examAction = `<button type="button" class="btn btn-accent btn-sm btn-take-exam" data-session-id="${s.id}">شرکت در امتحان (نصاب: ${LMS.toPersianDigits(s.pass_score)}٪)</button>`;
                }
            } else {
                examAction = s.is_completed ? '<span class="pill pill-success">تکمیل شده</span>' : `<button type="button" class="btn btn-success btn-sm btn-mark-complete" data-session-id="${s.id}">ثبت تکمیل جلسه</button>`;
            }
            bodyHtml = `${audioHtml}<div style="margin-top:14px;display:flex;flex-wrap:wrap;gap:10px">${examAction}</div>`;
        } else {
            const attText = attendanceLabels[s.attendance_status] || 'ثبت نشده';
            const attCls = s.attendance_status === 'present' ? 'pill-success' : (s.attendance_status === 'absent' ? 'pill-danger' : 'pill');
            const justifyBtn = (s.attendance_status === 'absent' || s.attendance_status === 'late')
                ? `<button type="button" class="btn btn-outline btn-sm btn-submit-justify" data-session-id="${s.id}">ارسال توجیه غیبت</button>` : '';
            bodyHtml = `
                <div style="margin-top:12px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px">
                    <div style="font-size:0.88rem;color:var(--slate-600)">
                        مدت: ${LMS.toPersianDigits(s.duration_minutes)} دقیقه
                        | حضور: <span class="pill ${attCls}">${attText}</span>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        ${justifyBtn}
                        <button type="button" class="btn btn-primary btn-sm btn-join-online" data-session-id="${s.id}">ورود به کلاس آنلاین</button>
                    </div>
                </div>
            `;
        }

        return `
            <div class="session-card ${locked ? 'locked' : ''}">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                        <span class="pill">جلسه ${LMS.toPersianDigits(s.sort_order)}</span>
                        <strong>${LMS.escapeHtml(s.title)}</strong>
                        ${typePill}
                        ${!isHeld ? '<span class="pill pill-danger">تعطیل شده</span>' : ''}
                    </div>
                    ${s.is_completed ? '<span class="pill pill-success">تکمیل شده</span>' : ''}
                </div>
                ${s.description ? `<p style="margin:8px 0 0;font-size:0.9rem;color:var(--slate-600)">${LMS.escapeHtml(s.description)}</p>` : ''}
                ${bodyHtml}
            </div>
        `;
    }

    function renderStaffSessionCard(s) {
        const isOnline = s.session_type === 'online_alocom';
        const isHeld = Number(s.is_held ?? 1) === 1;
        const typePill = isOnline ? '<span class="pill pill-info">آنلاین</span>' : '<span class="pill pill-primary">آفلاین (صوت + امتحان)</span>';

        const specificActions = isOnline
            ? `
                ${!s.alocom_event_id
                    ? `<button type="button" class="btn btn-accent btn-sm btn-create-online" data-session-id="${s.id}">ایجاد اتاق کلاس آنلاین</button>`
                    : `<span class="pill pill-success">اتاق آماده</span> <button type="button" class="btn btn-primary btn-sm btn-join-online" data-session-id="${s.id}">ورود مدرس</button>`}
                <button type="button" class="btn btn-outline btn-sm btn-manage-attendance" data-session-id="${s.id}">حضور و غیاب (${LMS.toPersianDigits(s.present_count || 0)} حاضر)</button>
              `
            : `
                <button type="button" class="btn btn-outline btn-sm btn-upload-audio-modal" data-session-id="${s.id}">${s.has_audio ? 'تغییر صوت' : 'بارگذاری صوت'}</button>
                <button type="button" class="btn btn-primary btn-sm btn-exam-builder" data-session-id="${s.id}">${s.exam_id ? 'ویرایش امتحان (' + LMS.toPersianDigits(s.questions_count || 0) + ' سوال)' : '+ طراحی امتحان'}</button>
                ${s.exam_id ? `<button type="button" class="btn btn-outline btn-sm btn-exam-results" data-session-id="${s.id}">نتایج و تصحیح</button>` : ''}
              `;

        const audioPreview = (!isOnline && s.has_audio)
            ? `<div class="audio-player-box" style="margin-top:10px"><div style="font-size:0.8rem;color:var(--slate-600);margin-bottom:4px">فایل: ${LMS.escapeHtml(s.audio_original_name)}</div><audio controls preload="none" src="stream.php?session_id=${s.id}"></audio></div>` : '';

        return `
            <div class="session-card">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                        <span class="pill">ترتیب ${LMS.toPersianDigits(s.sort_order)}</span>
                        <strong>${LMS.escapeHtml(s.title)}</strong>
                        ${typePill}
                        ${isHeld ? '<span class="pill pill-success">برگزار شده</span>' : '<span class="pill pill-danger">تعطیل/لغو</span>'}
                    </div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                        <button type="button" class="btn btn-outline btn-sm btn-toggle-held" data-session-id="${s.id}" data-held="${isHeld ? 1 : 0}">${isHeld ? 'اعلام تعطیلی' : 'بازگردانی برگزاری'}</button>
                        <button type="button" class="btn btn-outline btn-sm btn-edit-session" data-session='${LMS.escapeHtml(JSON.stringify(s))}'>ویرایش</button>
                        <button type="button" class="btn btn-danger btn-sm btn-delete-session" data-session-id="${s.id}">حذف</button>
                    </div>
                </div>
                ${s.description ? `<p style="margin:8px 0 0;font-size:0.88rem;color:var(--slate-600)">${LMS.escapeHtml(s.description)}</p>` : ''}
                ${audioPreview}
                <div style="margin-top:12px;display:flex;flex-wrap:wrap;gap:8px;align-items:center">${specificActions}</div>
            </div>
        `;
    }

    $(document).on('click', '.btn-toggle-held', function () {
        const sid = $(this).data('session-id');
        const wasHeld = Number($(this).data('held')) === 1;
        if (wasHeld) {
            const reason = prompt('دلیل تعطیلی / لغو این جلسه را وارد کنید:');
            if (reason === null) return;
            LMS.apiPost('session_toggle_held', { session_id: sid, is_held: 0, reason }).done(res => {
                if (res.ok) { LMS.toast(res.message, 'success'); loadClassSessions(activeClassId); }
            });
        } else {
            LMS.apiPost('session_toggle_held', { session_id: sid, is_held: 1 }).done(res => {
                if (res.ok) { LMS.toast(res.message, 'success'); loadClassSessions(activeClassId); }
            });
        }
    });

    $(document).on('click', '.btn-submit-justify', function () {
        const sid = $(this).data('session-id');
        const text = prompt('توضیح / دلیل توجیه غیبت خود را بنویسید:');
        if (!text) return;
        LMS.apiPost('justification_submit', { session_id: sid, text }).done(res => {
            if (res.ok) LMS.toast(res.message, 'success');
        });
    });

    let lastProgressSent = 0;
    $(document).on('timeupdate', '.lesson-audio', function () {
        const el = this;
        if (!el.duration || isNaN(el.duration)) return;
        const pct = Math.round((el.currentTime / el.duration) * 100);
        const now = Date.now();
        if (now - lastProgressSent > 8000 || pct >= 95) {
            lastProgressSent = now;
            LMS.apiPost('session_progress', { session_id: $(el).data('session-id'), percent: pct });
        }
    });

    $(document).on('click', '.btn-mark-complete', function () {
        LMS.apiPost('session_progress', { session_id: $(this).data('session-id'), percent: 100, mark_complete: true }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); loadClassSessions(activeClassId); }
        });
    });

    $(document).on('click', '#btn-new-session, .btn-edit-session', function () {
        const isEdit = $(this).hasClass('btn-edit-session');
        const s = isEdit ? JSON.parse($(this).attr('data-session')) : {
            id: 0, class_id: activeClassId, sort_order: 1, title: '', description: '',
            session_type: 'offline_audio', require_exam_pass: 1, duration_minutes: 60, scheduled_at: ''
        };
        const schedVal = s.scheduled_at ? s.scheduled_at.replace(' ', 'T').slice(0, 16) : '';
        LMS.openModal(isEdit ? 'ویرایش جلسه' : 'افزودن جلسه جدید', `
            <form id="session-form">
                <input type="hidden" name="id" value="${s.id}">
                <input type="hidden" name="class_id" value="${s.class_id || activeClassId}">
                <div class="grid-2">
                    <div class="form-group"><label>نوع جلسه</label>
                        <select name="session_type" class="select">
                            <option value="offline_audio" ${s.session_type === 'offline_audio' ? 'selected' : ''}>آفلاین صوتی + امتحان</option>
                            <option value="online_alocom" ${s.session_type === 'online_alocom' ? 'selected' : ''}>کلاس آنلاین زنده</option>
                        </select>
                    </div>
                    <div class="form-group"><label>ترتیب جلسه</label><input type="number" name="sort_order" class="input" min="1" value="${s.sort_order || 1}" required></div>
                </div>
                <div class="form-group"><label>عنوان جلسه</label><input type="text" name="title" class="input" value="${LMS.escapeHtml(s.title)}" required></div>
                <div class="form-group"><label>توضیحات</label><textarea name="description" class="textarea" rows="3">${LMS.escapeHtml(s.description || '')}</textarea></div>
                <div class="grid-2">
                    <div class="form-group"><label>تاریخ و ساعت برگزاری</label><input type="datetime-local" name="scheduled_at" class="input" value="${schedVal}"></div>
                    <div class="form-group"><label>مدت (دقیقه)</label><input type="number" name="duration_minutes" class="input" min="5" value="${s.duration_minutes || 60}"></div>
                </div>
                <div class="form-group"><label><input type="checkbox" name="require_exam_pass" value="1" ${Number(s.require_exam_pass) ? 'checked' : ''}> برای جلسات آفلاین: تا قبولی امتحان، جلسه بعد قفل بماند</label></div>
                <button type="submit" class="btn btn-primary">ذخیره جلسه</button>
            </form>
        `);
    });

    $(document).on('submit', '#session-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.require_exam_pass = $(this).find('[name="require_exam_pass"]').is(':checked') ? 1 : 0;
        LMS.apiPost('session_save', data).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); loadClassSessions(activeClassId); }
        });
    });

    $(document).on('click', '.btn-delete-session', function () {
        if (!confirm('حذف شود؟')) return;
        LMS.apiPost('session_delete', { id: $(this).data('session-id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); loadClassSessions(activeClassId); }
        });
    });

    $(document).on('click', '.btn-upload-audio-modal', function () {
        const sid = $(this).data('session-id');
        LMS.openModal('بارگذاری صوت درس', `
            <form id="audio-upload-form" enctype="multipart/form-data">
                <input type="hidden" name="session_id" value="${sid}">
                <div class="form-group"><label>فایل صوتی (MP3, OGG, WAV, M4A)</label><input type="file" name="audio_file" accept="audio/*" class="input" required></div>
                <button type="submit" class="btn btn-primary">بارگذاری امن</button>
            </form>
        `);
    });

    $(document).on('submit', '#audio-upload-form', function (e) {
        e.preventDefault();
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true);
        LMS.apiUpload('session_upload_audio', new FormData(this)).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); loadClassSessions(activeClassId); }
        }).always(() => $btn.prop('disabled', false));
    });

    $(document).on('click', '.btn-create-online', function () {
        LMS.apiPost('alocom_create_event', { session_id: $(this).data('session-id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); loadClassSessions(activeClassId); }
        });
    });

    $(document).on('click', '.btn-join-online', function () {
        LMS.apiPost('alocom_join', { session_id: $(this).data('session-id') }).done(res => {
            if (res.ok && res.data.join_url) {
                window.open(res.data.join_url, '_blank', 'noopener,noreferrer');
                if (currentRole === 'student') loadClassSessions(activeClassId);
            }
        });
    });

    $(document).on('click', '.btn-manage-attendance', function () {
        const sid = $(this).data('session-id');
        LMS.apiGet('attendance_list', { session_id: sid }).done(function (res) {
            if (!res.ok) return;
            const records = res.data.records || [];
            const sess = res.data.session || {};
            const rowsHtml = records.map(r => `
                <tr data-student-id="${r.student_id}">
                    <td><strong>${LMS.escapeHtml(r.full_name)}</strong><div style="font-size:0.78rem;color:var(--slate-600)">@${LMS.escapeHtml(r.username)}</div>
                        ${r.justification_status === 'pending' && r.attendance_id ? `<div style="margin-top:4px;font-size:0.8rem;color:var(--warning)">توجیه: ${LMS.escapeHtml(r.justification_text)} <button type="button" class="btn btn-success btn-sm btn-rev-just" data-att-id="${r.attendance_id}" data-dec="approved">تایید</button> <button type="button" class="btn btn-danger btn-sm btn-rev-just" data-att-id="${r.attendance_id}" data-dec="rejected">رد</button></div>` : ''}
                    </td>
                    <td><select class="select att-status">
                        <option value="present" ${r.status === 'present' ? 'selected' : ''}>حاضر</option>
                        <option value="absent" ${r.status === 'absent' ? 'selected' : ''}>غایب</option>
                        <option value="late" ${r.status === 'late' ? 'selected' : ''}>تأخیر</option>
                        <option value="excused" ${r.status === 'excused' ? 'selected' : ''}>موجه</option>
                    </select></td>
                    <td><input type="number" class="input att-duration" min="0" style="width:80px" value="${r.duration_minutes || 0}"></td>
                    <td><input type="text" class="input att-note" value="${LMS.escapeHtml(r.note || '')}"></td>
                </tr>
            `).join('') || '<tr><td colspan="4" style="text-align:center">دانش‌پژوهی یافت نشد.</td></tr>';

            LMS.openModal('حضور و غیاب جلسه آنلاین', `
                <div style="display:flex;justify-content:space-between;gap:10px;margin-bottom:14px">
                    <strong>${LMS.escapeHtml(sess.title || '')}</strong>
                    ${sess.alocom_event_id ? `<button type="button" class="btn btn-accent btn-sm" id="btn-sync-online-att" data-session-id="${sid}">همگام‌سازی خودکار</button>` : ''}
                </div>
                <div class="table-wrap"><table class="table" id="attendance-table"><thead><tr><th>دانش‌پژوه</th><th>وضعیت</th><th>مدت</th><th>یادداشت</th></tr></thead><tbody>${rowsHtml}</tbody></table></div>
                <button type="button" class="btn btn-primary" style="margin-top:14px" id="btn-save-attendance" data-session-id="${sid}">ذخیره</button>
            `);
        });
    });

    $(document).on('click', '.btn-rev-just', function () {
        LMS.apiPost('justification_review', { attendance_id: $(this).data('att-id'), decision: $(this).data('dec') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); }
        });
    });

    $(document).on('click', '#btn-save-attendance', function () {
        const sid = $(this).data('session-id');
        const records = [];
        $('#attendance-table tbody tr[data-student-id]').each(function () {
            records.push({
                student_id: $(this).data('student-id'),
                status: $(this).find('.att-status').val(),
                duration_minutes: $(this).find('.att-duration').val(),
                note: $(this).find('.att-note').val()
            });
        });
        LMS.apiPost('attendance_save', { session_id: sid, records }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); loadClassSessions(activeClassId); }
        });
    });

    $(document).on('click', '#btn-sync-online-att', function () {
        LMS.apiPost('attendance_sync_alocom', { session_id: $(this).data('session-id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); loadClassSessions(activeClassId); }
        });
    });

    // ==================== ۳. امتحان چندنوعی + سوال تشویقی + نمره کلاسی ====================
    $(document).on('click', '.btn-exam-builder', function () {
        const sid = $(this).data('session-id');
        LMS.apiGet('exam_get', { session_id: sid }).done(function (res) {
            const exam = (res.ok && res.data.exam) ? res.data.exam : {
                title: 'آزمون ارزیابی جلسه', description: '', pass_score: 60, class_score_max: 0,
                time_limit_minutes: 15, max_attempts: 0, shuffle_questions: 0, add_to_bank: 1, is_active: 1, questions: []
            };
            LMS.openModal('طراحی امتحان (چندنوعی + سوال تشویقی + نمره کلاسی)', `
                <form id="exam-builder-form" data-session-id="${sid}">
                    <div class="grid-2">
                        <div class="form-group"><label>عنوان امتحان</label><input type="text" id="eb-title" class="input" value="${LMS.escapeHtml(exam.title)}" required></div>
                        <div class="form-group"><label>نصاب قبولی (درصد)</label><input type="number" id="eb-pass" class="input" min="1" max="100" value="${exam.pass_score || 60}" required></div>
                    </div>
                    <div class="grid-2">
                        <div class="form-group"><label>سقف نمره کلاسی (۰=ندارد)</label><input type="number" step="0.5" min="0" id="eb-class-max" class="input" value="${exam.class_score_max || 0}"></div>
                        <div class="form-group"><label>محدودیت زمان (دقیقه)</label><input type="number" id="eb-time" class="input" min="0" value="${exam.time_limit_minutes || 0}"></div>
                    </div>
                    <div class="form-group" style="display:flex;gap:16px;flex-wrap:wrap">
                        <label><input type="checkbox" id="eb-shuffle" ${Number(exam.shuffle_questions) ? 'checked' : ''}> تصادفی‌سازی سوالات</label>
                        <label><input type="checkbox" id="eb-bank" ${Number(exam.add_to_bank ?? 1) ? 'checked' : ''}> ذخیره در بانک سوالات</label>
                        <label><input type="checkbox" id="eb-active" ${Number(exam.is_active ?? 1) ? 'checked' : ''}> فعال</label>
                    </div>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin:12px 0">
                        <strong>سوالات</strong>
                        <button type="button" class="btn btn-outline btn-sm" id="btn-add-question">+ افزودن سوال</button>
                    </div>
                    <div id="eb-questions-list"></div>
                    <button type="submit" class="btn btn-primary" style="margin-top:12px">ذخیره امتحان</button>
                </form>
            `);
            const qs = exam.questions && exam.questions.length ? exam.questions : [{ question_type: 'mcq_single', question_text: '', points: 1, is_bonus: 0 }];
            qs.forEach(q => appendQuestionEditor(q));
        });
    });

    function appendQuestionEditor(q) {
        const idx = ++questionUidCounter;
        const type = q.question_type || 'mcq_single';
        const options = Array.isArray(q.options) && q.options.length ? q.options : [
            { id: 'a', text: '' }, { id: 'b', text: '' }, { id: 'c', text: '' }, { id: 'd', text: '' }
        ];
        const correct = q.correct_answer || {};
        let bodyHtml = '';
        if (type === 'mcq_single' || type === 'mcq_multi') {
            const isMulti = type === 'mcq_multi';
            const correctArr = Array.isArray(correct.correct) ? correct.correct : [String(correct.correct || 'a')];
            bodyHtml = options.map((opt, oi) => {
                const oid = opt.id || String.fromCharCode(97 + oi);
                return `<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">
                    <input type="${isMulti ? 'checkbox' : 'radio'}" name="q_corr_${idx}" value="${LMS.escapeHtml(oid)}" class="q-opt-correct" ${correctArr.includes(oid) ? 'checked' : ''}>
                    <input type="text" class="input q-opt-text" data-opt-id="${LMS.escapeHtml(oid)}" value="${LMS.escapeHtml(opt.text)}" placeholder="گزینه ${oi + 1}">
                </div>`;
            }).join('');
        } else if (type === 'true_false') {
            const cVal = String(correct.correct || 'true');
            bodyHtml = `<div style="display:flex;gap:16px">
                <label><input type="radio" name="q_tf_${idx}" value="true" class="q-tf-correct" ${cVal === 'true' ? 'checked' : ''}> صحیح</label>
                <label><input type="radio" name="q_tf_${idx}" value="false" class="q-tf-correct" ${cVal === 'false' ? 'checked' : ''}> غلط</label>
            </div>`;
        } else if (type === 'short_text') {
            bodyHtml = `<input type="text" class="input q-keywords" value="${LMS.escapeHtml(Array.isArray(correct.keywords) ? correct.keywords.join('، ') : '')}" placeholder="کلیدواژه‌های پاسخ صحیح (با ویرگول)">`;
        } else {
            bodyHtml = `<div style="font-size:0.82rem;color:var(--slate-600)">پاسخ متنی توسط استاد تصحیح می‌شود.</div>`;
        }

        $('#eb-questions-list').append(`
            <div class="card q-editor-item" style="padding:14px;background:#f8fafc">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px">
                    <select class="select q-type-select" style="width:210px">
                        <option value="mcq_single" ${type === 'mcq_single' ? 'selected' : ''}>تستی تک‌گزینه‌ای</option>
                        <option value="mcq_multi" ${type === 'mcq_multi' ? 'selected' : ''}>تستی چندگزینه‌ای</option>
                        <option value="true_false" ${type === 'true_false' ? 'selected' : ''}>صحیح / غلط</option>
                        <option value="short_text" ${type === 'short_text' ? 'selected' : ''}>پاسخ کوتاه</option>
                        <option value="descriptive" ${type === 'descriptive' ? 'selected' : ''}>تشریحی</option>
                    </select>
                    <div style="display:flex;align-items:center;gap:8px">
                        <label style="font-size:0.82rem"><input type="checkbox" class="q-is-bonus" ${Number(q.is_bonus) ? 'checked' : ''}> تشویقی</label>
                        <input type="number" step="0.5" min="0.5" class="input q-points" style="width:70px" value="${q.points || 1}">
                        <button type="button" class="btn btn-danger btn-sm btn-remove-q">حذف</button>
                    </div>
                </div>
                <div class="form-group"><input type="text" class="input q-text" value="${LMS.escapeHtml(q.question_text || '')}" placeholder="صورت سوال..." required></div>
                <div>${bodyHtml}</div>
            </div>
        `);
    }

    $(document).on('click', '#btn-add-question', () => appendQuestionEditor({ question_type: 'mcq_single', question_text: '', points: 1, is_bonus: 0 }));
    $(document).on('click', '.btn-remove-q', function () { $(this).closest('.q-editor-item').remove(); });
    $(document).on('change', '.q-type-select', function () {
        const $item = $(this).closest('.q-editor-item');
        const $m = $('<div></div>');
        const type = $(this).val(), text = $item.find('.q-text').val(), pts = $item.find('.q-points').val(), bonus = $item.find('.q-is-bonus').is(':checked') ? 1 : 0;
        $item.replaceWith($m);
        const before = $m.prevAll().length;
        $m.remove();
        appendQuestionEditor({ question_type: type, question_text: text, points: pts, is_bonus: bonus });
        const $created = $('#eb-questions-list').children().last();
        if (before === 0) $('#eb-questions-list').prepend($created);
        else $('#eb-questions-list').children().eq(before - 1).after($created);
    });

    $(document).on('submit', '#exam-builder-form', function (e) {
        e.preventDefault();
        const sid = $(this).data('session-id');
        const questions = [];
        $('#eb-questions-list .q-editor-item').each(function () {
            const $q = $(this), type = $q.find('.q-type-select').val();
            let options = null, correct_answer = {};
            if (type === 'mcq_single' || type === 'mcq_multi') {
                options = [];
                const chk = [];
                $q.find('.q-opt-text').each(function (i) {
                    const oid = $(this).data('opt-id') || String.fromCharCode(97 + i);
                    const txt = $(this).val().trim();
                    if (txt) {
                        options.push({ id: oid, text: txt });
                        if ($q.find(`.q-opt-correct[value="${oid}"]`).is(':checked')) chk.push(oid);
                    }
                });
                correct_answer = { correct: type === 'mcq_multi' ? chk : (chk[0] || 'a') };
            } else if (type === 'true_false') {
                correct_answer = { correct: $q.find('.q-tf-correct:checked').val() || 'true' };
            } else if (type === 'short_text') {
                correct_answer = { keywords: ($q.find('.q-keywords').val() || '').split(/[,،]/).map(s => s.trim()).filter(Boolean) };
            }
            questions.push({
                question_type: type, question_text: $q.find('.q-text').val(),
                points: Number($q.find('.q-points').val() || 1),
                is_bonus: $q.find('.q-is-bonus').is(':checked') ? 1 : 0,
                options, correct_answer
            });
        });

        LMS.apiPost('exam_save', {
            session_id: sid, title: $('#eb-title').val(), pass_score: $('#eb-pass').val(),
            class_score_max: $('#eb-class-max').val(), time_limit_minutes: $('#eb-time').val(),
            shuffle_questions: $('#eb-shuffle').is(':checked') ? 1 : 0,
            add_to_bank: $('#eb-bank').is(':checked') ? 1 : 0,
            is_active: $('#eb-active').is(':checked') ? 1 : 0, questions
        }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); loadClassSessions(activeClassId); }
        });
    });

    $(document).on('click', '.btn-take-exam', function () {
        LMS.apiGet('exam_get', { session_id: $(this).data('session-id') }).done(function (res) {
            if (!res.ok) return;
            const exam = res.data.exam;
            const qHtml = (exam.questions || []).map((q, i) => {
                let inp = '';
                if (q.question_type === 'mcq_single' || q.question_type === 'true_false') {
                    inp = (q.options || []).map(o => `<label style="display:flex;gap:8px;padding:4px 0"><input type="radio" name="ans_${q.id}" value="${LMS.escapeHtml(o.id)}">${LMS.escapeHtml(o.text)}</label>`).join('');
                } else if (q.question_type === 'mcq_multi') {
                    inp = (q.options || []).map(o => `<label style="display:flex;gap:8px;padding:4px 0"><input type="checkbox" name="ans_${q.id}[]" value="${LMS.escapeHtml(o.id)}">${LMS.escapeHtml(o.text)}</label>`).join('');
                } else if (q.question_type === 'short_text') {
                    inp = `<input type="text" class="input" name="ans_${q.id}">`;
                } else {
                    inp = `<textarea class="textarea" rows="3" name="ans_${q.id}"></textarea>`;
                }
                return `<div class="card q-take-item" data-qid="${q.id}" data-qtype="${q.question_type}" style="background:#f8fafc">
                    <div style="font-weight:700;margin-bottom:8px">${LMS.toPersianDigits(i + 1)}. ${LMS.escapeHtml(q.question_text)} <span class="pill">${LMS.toPersianDigits(q.points)} نمره</span> ${Number(q.is_bonus) ? '<span class="pill pill-warning">تشویقی</span>' : ''}</div>
                    ${inp}
                </div>`;
            }).join('');
            LMS.openModal(exam.title, `<form id="take-exam-form" data-exam-id="${exam.id}">${qHtml}<button type="submit" class="btn btn-primary">ثبت نهایی</button></form>`);
        });
    });

    $(document).on('submit', '#take-exam-form', function (e) {
        e.preventDefault();
        const answers = {};
        $(this).find('.q-take-item').each(function () {
            const qid = String($(this).data('qid')), qtype = $(this).data('qtype');
            if (qtype === 'mcq_multi') answers[qid] = $(this).find(`input[name="ans_${qid}[]"]:checked`).map((_, el) => el.value).get();
            else if (qtype === 'mcq_single' || qtype === 'true_false') answers[qid] = $(this).find(`input[name="ans_${qid}"]:checked`).val() || '';
            else answers[qid] = $(this).find(`[name="ans_${qid}"]`).val() || '';
        });
        LMS.apiPost('exam_submit', { exam_id: $(this).data('exam-id'), answers }).done(res => {
            if (!res.ok) return;
            const r = res.data.result;
            LMS.toast(r.passed ? `قبول شدید! (${LMS.toPersianDigits(r.percentage)}٪)` : `ثبت شد (${LMS.toPersianDigits(r.percentage)}٪)`, r.passed ? 'success' : 'info');
            LMS.closeModal();
            loadClassSessions(activeClassId);
        });
    });

    $(document).on('click', '.btn-exam-results', function () {
        LMS.apiGet('exam_attempts', { session_id: $(this).data('session-id') }).done(res => {
            if (!res.ok) return;
            const rows = (res.data.attempts || []).map(a => `
                <tr><td>${LMS.escapeHtml(a.student_name)}</td><td>${LMS.toPersianDigits(a.percentage)}٪</td><td>${a.status === 'pending_review' ? 'نیازمند تصحیح' : (Number(a.passed) ? 'قبول' : 'مردود')}</td>
                <td><button type="button" class="btn btn-outline btn-sm btn-grade-attempt" data-attempt-id="${a.id}">تصحیح</button></td></tr>
            `).join('') || '<tr><td colspan="4">موردی نیست.</td></tr>';
            LMS.openModal('نتایج آزمون', `<div class="table-wrap"><table class="table"><thead><tr><th>دانش‌پژوه</th><th>درصد</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div>`);
        });
    });

    $(document).on('click', '.btn-grade-attempt', function () {
        LMS.apiGet('exam_attempt_detail', { attempt_id: $(this).data('attempt-id') }).done(res => {
            if (!res.ok) return;
            const att = res.data.attempt;
            const items = (att.answers || []).map(ans => `
                <div class="card grade-item" data-ans-id="${ans.id}" style="background:#f8fafc">
                    <div><strong>${LMS.escapeHtml(ans.question_text)}</strong> (${LMS.toPersianDigits(ans.max_points)} نمره)</div>
                    <div style="margin:6px 0">پاسخ: ${LMS.escapeHtml(JSON.stringify(ans.student_answer))}</div>
                    <input type="number" step="0.5" min="0" max="${ans.max_points}" class="input grade-pts" value="${ans.points_awarded}">
                </div>
            `).join('');
            const clsMax = Number(att.class_score_max || 0);
            LMS.openModal('تصحیح: ' + att.student_name, `
                <form id="grade-attempt-form" data-attempt-id="${att.id}">
                    ${items}
                    ${clsMax > 0 ? `<div class="form-group"><label>نمره کلاسی (سقف ${LMS.toPersianDigits(clsMax)})</label><input type="number" step="0.5" min="0" max="${clsMax}" id="grade-class-score" class="input" value="${att.class_score || 0}"></div>` : ''}
                    <button type="submit" class="btn btn-primary">ثبت نمره نهایی</button>
                </form>
            `);
        });
    });

    $(document).on('submit', '#grade-attempt-form', function (e) {
        e.preventDefault();
        const grades = {};
        $(this).find('.grade-item').each(function () { grades[$(this).data('ans-id')] = { points: $(this).find('.grade-pts').val() }; });
        LMS.apiPost('exam_grade', { attempt_id: $(this).data('attempt-id'), grades, class_score: $('#grade-class-score').val() || 0 }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); }
        });
    });

    // ==================== ۴. برنامه هفتگی، کارنامه، کاردکس و امور مالی ====================
    function renderScheduleTab() {
        $('#panel-page-title').text('برنامه هفتگی کلاس‌ها');
        LMS.apiGet('weekly_schedule').done(res => {
            if (!res.ok) return;
            const cls = res.data.classes || [];
            const html = cls.length ? `<div class="schedule-grid">` + cls.map(c => `
                <div class="card">
                    <span class="pill pill-primary">${LMS.escapeHtml(c.term_title)}</span>
                    <h3 style="margin:10px 0 6px">${LMS.escapeHtml(c.course_title)}</h3>
                    <div style="font-size:0.88rem;color:var(--slate-600)">
                        <div>گروه: ${LMS.escapeHtml(c.title)}</div>
                        ${c.instructor_name ? `<div>استاد: ${LMS.escapeHtml(c.instructor_name)}</div>` : ''}
                        <div>زمان: <strong>${LMS.escapeHtml(c.schedule_text)}</strong></div>
                    </div>
                </div>
            `).join('') + `</div>` : '<div class="card">برنامه هفتگی فعالی ثبت نشده است.</div>';
            $('#panel-content').html(html);
        });
    }

    function renderReportCardTab(targetStudentId = 0) {
        $('#panel-page-title').text(currentRole === 'student' ? 'کارنامه تحصیلی من' : 'مشاهده کارنامه تحصیلی دانش‌پژوهان');

        const renderCardBody = (d, studentSelectHtml = '') => {
            const stu = d.student || {};
            const groups = d.groups || [];
            const rows = (d.rows || []).map(r => `
                <tr>
                    <td>
                        <strong>${LMS.escapeHtml(r.class_title || r.course_title)}</strong>
                        <div style="font-size:0.78rem;color:var(--slate-600)">دوره: ${LMS.escapeHtml(r.course_title)} • ${LMS.escapeHtml(r.term_title)}</div>
                    </td>
                    <td>${LMS.escapeHtml(r.instructor_name || '—')}</td>
                    <td>${r.best_exam_percentage !== null ? LMS.toPersianDigits(Number(r.best_exam_percentage).toFixed(1)) + '٪' : '—'}</td>
                    <td>${LMS.toPersianDigits(r.completed_sessions_count || 0)} از ${LMS.toPersianDigits(r.total_sessions_count || 0)} جلسه</td>
                    <td>${LMS.toPersianDigits(r.present_count || 0)} حاضر / ${LMS.toPersianDigits(r.absent_count || 0)} غایب</td>
                </tr>
            `).join('') || '<tr><td colspan="5" style="text-align:center">موردی ثبت نشده است.</td></tr>';

            const groupPills = groups.map(g =>
                `<span class="pill pill-gold">${LMS.escapeHtml(g.title)} (ترم ${LMS.toPersianDigits(g.current_term_number)} — ${LMS.escapeHtml(g.course_title)})</span>`
            ).join(' ');

            $('#panel-content').html(`
                ${studentSelectHtml}
                <div class="card">
                    <div class="card-title">
                        <div>
                            <span>کارنامه: ${LMS.escapeHtml(stu.full_name || 'دانش‌پژوه')}</span>
                            ${stu.username ? `<span style="font-size:0.82rem;color:var(--slate-600);font-weight:500">(@${LMS.escapeHtml(stu.username)})</span>` : ''}
                        </div>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                            ${d.overall_avg !== null ? `<span class="pill pill-success">معدل کل آزمون‌ها: ${LMS.toPersianDigits(d.overall_avg)}٪</span>` : ''}
                            <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">چاپ کارنامه</button>
                        </div>
                    </div>
                    ${groupPills ? `<div style="margin-bottom:14px;display:flex;gap:8px;flex-wrap:wrap">${groupPills}</div>` : ''}
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>درس / دوره / ترم</th><th>استاد</th><th>بهترین نمره آزمون</th><th>پیشرفت جلسات</th><th>حضور و غیاب</th></tr></thead>
                            <tbody>${rows}</tbody>
                        </table>
                    </div>
                </div>
            `);
        };

        if (currentRole === 'student') {
            LMS.apiGet('report_card').done(res => { if (res.ok) renderCardBody(res.data); });
            return;
        }

        LMS.apiGet('users_list', { role: 'student' }).done(uRes => {
            if (!uRes.ok) return;
            const students = uRes.data.users || [];
            if (students.length === 0) {
                $('#panel-content').html('<div class="card">هنوز دانش‌پژوهی در سامانه ثبت نشده است.</div>');
                return;
            }
            const chosenId = targetStudentId > 0 ? targetStudentId : Number(students[0].id);
            const selectorHtml = `
                <div class="card">
                    <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                        <strong>انتخاب دانش‌پژوه جهت مشاهده کارنامه:</strong>
                        <select id="rc-student-select" class="select" style="max-width:320px">
                            ${students.map(s => `<option value="${s.id}" ${Number(s.id) === chosenId ? 'selected' : ''}>${LMS.escapeHtml(s.full_name)} (@${LMS.escapeHtml(s.username)})</option>`).join('')}
                        </select>
                    </div>
                </div>
            `;
            LMS.apiGet('report_card', { student_id: chosenId }).done(rcRes => {
                if (rcRes.ok) renderCardBody(rcRes.data, selectorHtml);
            });
        });
    }

    $(document).on('change', '#rc-student-select', function () {
        renderReportCardTab(Number($(this).val() || 0));
    });

    $(document).on('click', '.btn-view-student-rc', function () {
        const sid = Number($(this).data('student-id') || 0);
        $('.sidebar-link[data-tab]').removeClass('active').filter('[data-tab="report_card"]').addClass('active');
        renderReportCardTab(sid);
    });

    function renderTeacherKardexTab() {
        $('#panel-page-title').text('کاردکس مالی من');
        LMS.apiGet('teacher_finances_list').done(res => {
            if (!res.ok) return;
            const items = res.data.kardex || [];
            if (!items.length) {
                $('#panel-content').html('<div class="card" style="color:var(--slate-600)">هنوز صورت‌حساب تاییدشده‌ای در کاردکس مالی شما ثبت نشده است.</div>');
                return;
            }
            const html = items.map(k => `
                <div class="kardex-box">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
                        <h3 style="margin:0">${LMS.escapeHtml(k.term_title)}</h3>
                        <span class="pill pill-success">تاییدشده توسط مدیریت</span>
                    </div>
                    <div class="stats-grid" style="margin-bottom:14px">
                        <div class="stat-card"><div class="stat-value">${LMS.toPersianDigits(k.held_sessions_count)}</div><div class="stat-label">جلسات برگزارشده</div></div>
                        <div class="stat-card"><div class="stat-value" style="font-size:1.3rem">${formatToman(k.rate_per_session)}</div><div class="stat-label">دستمزد هر جلسه</div></div>
                        <div class="stat-card"><div class="stat-value" style="font-size:1.3rem">${formatToman(k.total_amount)}</div><div class="stat-label">جمع کل قابل پرداخت</div></div>
                    </div>
                    <div style="font-size:0.88rem;color:var(--slate-600)">
                        پاداش: ${formatToman(k.bonus_amount)} | کسورات: ${formatToman(k.deduction_amount)}
                        ${k.notes ? ` | یادداشت: ${LMS.escapeHtml(k.notes)}` : ''}
                    </div>
                </div>
            `).join('');
            $('#panel-content').html(html);
        });
    }

    function renderTeacherFinanceAdminTab() {
        $('#panel-page-title').text('امور مالی اساتید (محاسبه بر اساس جلسات و کاردکس)');
        $.when(LMS.apiGet('terms_list'), LMS.apiGet('teacher_finances_list')).done((tRes, fRes) => {
            const terms = tRes[0].data.terms || [];
            const finances = fRes[0].data.finances || [];
            const rate = fRes[0].data.rate_per_session || '0';
            const bonus = fRes[0].data.bonus_per_session || '0';

            const rows = finances.map(f => `
                <tr>
                    <td><strong>${LMS.escapeHtml(f.instructor_name)}</strong><div style="font-size:0.78rem;color:var(--slate-600)">${LMS.escapeHtml(f.term_title)}</div></td>
                    <td>${LMS.toPersianDigits(f.held_sessions_count)} جلسه</td>
                    <td>${formatToman(f.rate_per_session)}</td>
                    <td>${formatToman(f.bonus_amount)}</td>
                    <td><strong>${formatToman(f.total_amount)}</strong></td>
                    <td>${Number(f.is_approved) ? '<span class="pill pill-success">تایید و منتشر در کاردکس</span>' : '<span class="pill pill-warning">در انتظار تایید</span>'}</td>
                    <td><button type="button" class="btn btn-outline btn-sm btn-edit-tfin" data-fin='${LMS.escapeHtml(JSON.stringify(f))}'>بررسی و تایید</button></td>
                </tr>
            `).join('') || '<tr><td colspan="7" style="text-align:center">ابتدا ترم و نرخ جلسه را انتخاب و محاسبه کنید.</td></tr>';

            $('#panel-content').html(`
                <div class="card">
                    <h3 class="card-title">محاسبه دستمزد اساتید بر اساس جلسات برگزارشده</h3>
                    <form id="calc-tfin-form" class="grid-2">
                        <div class="form-group"><label>انتخاب ترم</label>
                            <select name="term_id" class="select" required>${terms.map(t => `<option value="${t.id}">${LMS.escapeHtml(t.title)}</option>`).join('')}</select>
                        </div>
                        <div class="form-group"><label>دستمزد هر جلسه برگزارشده (تومان)</label><input type="number" name="rate_per_session" class="input" min="0" step="10000" value="${rate}" required></div>
                        <div class="form-group"><label>پاداش هر جلسه دارای حضورغیاب (تومان)</label><input type="number" name="bonus_per_session" class="input" min="0" step="5000" value="${bonus}"></div>
                        <div class="form-group" style="display:flex;align-items:flex-end"><button type="submit" class="btn btn-primary">محاسبه دستمزد ترم</button></div>
                    </form>
                </div>
                <div class="card">
                    <h3 class="card-title">فهرست دستمزدها و انتشار در کاردکس استاد</h3>
                    <div class="table-wrap"><table class="table"><thead><tr><th>استاد / ترم</th><th>جلسات برگزارشده</th><th>نرخ جلسه</th><th>پاداش</th><th>جمع کل</th><th>وضعیت کاردکس</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div>
                </div>
            `);
        });
    }

    $(document).on('submit', '#calc-tfin-form', function (e) {
        e.preventDefault();
        LMS.apiPost('teacher_finances_calculate', Object.fromEntries(new FormData(this).entries())).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderTeacherFinanceAdminTab(); }
        });
    });

    $(document).on('click', '.btn-edit-tfin', function () {
        const f = JSON.parse($(this).attr('data-fin'));
        LMS.openModal('تایید و انتشار در کاردکس: ' + f.instructor_name, `
            <form id="approve-tfin-form">
                <input type="hidden" name="id" value="${f.id}">
                <div class="grid-2">
                    <div class="form-group"><label>تعداد جلسات برگزارشده</label><input type="number" name="held_sessions_count" class="input" value="${f.held_sessions_count}" required></div>
                    <div class="form-group"><label>نرخ هر جلسه (تومان)</label><input type="number" name="rate_per_session" class="input" value="${f.rate_per_session}" required></div>
                </div>
                <div class="grid-2">
                    <div class="form-group"><label>پاداش (تومان)</label><input type="number" name="bonus_amount" class="input" value="${f.bonus_amount}"></div>
                    <div class="form-group"><label>کسورات (تومان)</label><input type="number" name="deduction_amount" class="input" value="${f.deduction_amount}"></div>
                </div>
                <div class="form-group"><label>توضیحات</label><input type="text" name="notes" class="input" value="${LMS.escapeHtml(f.notes || '')}"></div>
                <div style="display:flex;gap:10px">
                    <button type="submit" data-approve="1" class="btn btn-success">تایید و نمایش در کاردکس استاد</button>
                    <button type="submit" data-approve="0" class="btn btn-outline">ذخیره بدون نمایش در کاردکس</button>
                </div>
            </form>
        `);
    });

    $(document).on('submit', '#approve-tfin-form', function (e) {
        e.preventDefault();
        const approve = $(document.activeElement).data('approve') ?? 1;
        const data = Object.fromEntries(new FormData(this).entries());
        data.approve = approve;
        LMS.apiPost('teacher_finance_approve', data).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderTeacherFinanceAdminTab(); }
        });
    });

    // امور مالی دانش‌پژوهان (شهریه، کد تخفیف، پرداخت)
    function renderStudentFinanceTab() {
        $('#panel-page-title').text('شهریه ترم، کدهای تخفیف و پرداخت‌ها');
        LMS.apiGet('student_finance_overview').done(res => {
            if (!res.ok) return;
            const d = res.data;
            const fees = d.term_fees || [];
            const pays = d.payments || [];

            if (d.mode === 'student') {
                const payRows = pays.map(p => `<tr><td>${LMS.escapeHtml(p.term_title)}</td><td>${formatToman(p.final_amount)}</td><td>${p.payment_method === 'gateway' ? 'درگاه آنلاین' : 'رسید بانکی'}</td><td>${p.status === 'approved' ? '<span class="pill pill-success">تایید شده</span>' : (p.status === 'pending' ? '<span class="pill pill-warning">در انتظار تایید</span>' : '<span class="pill pill-danger">رد شده</span>')}</td></tr>`).join('') || '<tr><td colspan="4">پرداختی ثبت نشده است.</td></tr>';
                const paidTerms = fees.filter(f => Number(f.amount) > 0);
                $('#panel-content').html(`
                    <div class="card">
                        <h3 class="card-title">پرداخت شهریه ترم (درگاه آنلاین یا ارسال رسید)</h3>
                        <form id="student-pay-form" enctype="multipart/form-data">
                            <div class="grid-2">
                                <div class="form-group"><label>انتخاب ترم</label><select name="term_id" id="stu-pay-term" class="select">${paidTerms.map(f => `<option value="${f.term_id}">${LMS.escapeHtml(f.term_title)} (${formatToman(f.amount)})</option>`).join('')}</select></div>
                                <div class="form-group"><label>کد تخفیف (اختیاری)</label><input type="text" name="discount_code" id="stu-pay-discount" class="input"></div>
                            </div>
                            <div style="padding:12px;border:1px solid var(--border);border-radius:12px;background:#f8fafc;margin-bottom:14px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
                                <div>
                                    <strong>پرداخت سریع از طریق درگاه بانکی</strong>
                                    <div style="font-size:0.8rem;color:var(--slate-600)">دسترسی به درس‌های ترم بلافاصله پس از پرداخت فعال می‌شود.</div>
                                </div>
                                <button type="button" class="btn btn-success" id="btn-pay-gateway">پرداخت آنلاین (درگاه)</button>
                            </div>
                            <div class="grid-2">
                                <div class="form-group"><label>یا آپلود تصویر فیش واریزی</label><input type="file" name="receipt_image" accept="image/*" class="input"></div>
                                <div class="form-group"><label>شماره پیگیری / توضیح</label><input type="text" name="receipt_note" class="input"></div>
                            </div>
                            <button type="submit" class="btn btn-primary">ارسال فیش برای تایید مدیر</button>
                        </form>
                    </div>
                    <div class="card"><h3 class="card-title">سوابق پرداخت من</h3><table class="table"><thead><tr><th>ترم</th><th>مبلغ نهایی</th><th>روش</th><th>وضعیت</th></tr></thead><tbody>${payRows}</tbody></table></div>
                `);
            } else {
                const feeRows = fees.map(f => `<tr><td>${LMS.escapeHtml(f.term_title)}</td><td>${formatToman(f.amount)}</td><td><button type="button" class="btn btn-outline btn-sm btn-set-fee" data-tid="${f.term_id}" data-amt="${f.amount}">تعیین شهریه</button></td></tr>`).join('');
                const payRows = pays.map(p => `<tr><td>${LMS.escapeHtml(p.student_name)}</td><td>${LMS.escapeHtml(p.term_title)}</td><td>${formatToman(p.final_amount)}</td><td>${p.payment_method === 'gateway' ? '<span class="pill pill-info">درگاه</span>' : (p.receipt_image ? `<a href="${LMS.escapeHtml(p.receipt_image)}" target="_blank" class="pill pill-info">مشاهده فیش</a>` : 'رسید')}</td><td>${LMS.escapeHtml(p.status)}</td><td>${p.status === 'pending' ? `<button type="button" class="btn btn-success btn-sm btn-rev-pay" data-pid="${p.id}" data-st="approved">تایید</button> <button type="button" class="btn btn-danger btn-sm btn-rev-pay" data-pid="${p.id}" data-st="rejected">رد</button>` : '—'}</td></tr>`).join('');
                $('#panel-content').html(`
                    <div class="card"><h3 class="card-title">شهریه ترم‌ها</h3><table class="table"><thead><tr><th>ترم</th><th>مبلغ شهریه</th><th>عملیات</th></tr></thead><tbody>${feeRows}</tbody></table></div>
                    <div class="card"><h3 class="card-title">پرداخت‌ها و فیش‌های دانش‌پژوهان</h3><div class="table-wrap"><table class="table"><thead><tr><th>دانش‌پژوه</th><th>ترم</th><th>مبلغ</th><th>روش / فیش</th><th>وضعیت</th><th>بررسی</th></tr></thead><tbody>${payRows}</tbody></table></div></div>
                `);
            }
        });
    }

    $(document).on('click', '#btn-pay-gateway', function () {
        const termId = Number($('#stu-pay-term').val() || 0);
        if (!termId) { LMS.toast('ترمی با شهریه فعال انتخاب نشده است.', 'error'); return; }
        const $btn = $(this).prop('disabled', true);
        LMS.apiPost('student_payment_gateway', {
            term_id: termId,
            discount_code: $('#stu-pay-discount').val() || ''
        }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderStudentFinanceTab(); }
        }).always(() => $btn.prop('disabled', false));
    });

    $(document).on('submit', '#student-pay-form', function (e) {
        e.preventDefault();
        LMS.apiUpload('student_payment_submit', new FormData(this)).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderStudentFinanceTab(); }
        });
    });

    $(document).on('click', '.btn-set-fee', function () {
        const amt = prompt('مبلغ شهریه ترم (تومان):', $(this).data('amt'));
        if (amt === null) return;
        LMS.apiPost('term_fee_save', { term_id: $(this).data('tid'), amount: amt }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderStudentFinanceTab(); }
        });
    });

    $(document).on('click', '.btn-rev-pay', function () {
        LMS.apiPost('student_payment_review', { payment_id: $(this).data('pid'), status: $(this).data('st') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderStudentFinanceTab(); }
        });
    });

    // ==================== ۵. مدیریت ترم‌ها (شروع‌نشده / آرشیو) و کلاس‌ها ====================
    function renderClassesTab() {
        $('#panel-page-title').text('ترم‌ها، بایگانی و درس‌ها (دوره > گروه > ترم > درس)');
        $.when(
            LMS.apiGet('terms_list'),
            LMS.apiGet('classes_list'),
            LMS.apiGet('courses_list'),
            LMS.apiGet('study_groups_list'),
            LMS.apiGet('users_list')
        ).done(function (tRes, clRes, cRes, gRes, uRes) {
            cachedTerms = tRes[0].data.terms || [];
            const classes = clRes[0].data.classes || [];
            cachedCourses = cRes[0].data.courses || [];
            cachedGroups = gRes[0].data.groups || [];
            const allUsers = uRes[0].data.users || [];
            window._instructorsList = allUsers.filter(u => u.role === 'instructor' || Number(u.also_teacher) === 1);

            const activeTerms = cachedTerms.filter(t => t.status !== 'archived');
            const archivedTerms = cachedTerms.filter(t => t.status === 'archived');

            const termRow = t => {
                const st = termStatusLabels[t.status] || { text: t.status, cls: 'pill' };
                const btns = [];
                if (t.status !== 'archived' && isAdminLike) {
                    btns.push(`<button type="button" class="btn btn-outline btn-sm btn-archive-term" data-term-id="${t.id}">بایگانی ترم</button>`);
                }
                if (t.status === 'archived') {
                    btns.push(`<button type="button" class="btn btn-outline btn-sm btn-term-archive-detail" data-term-id="${t.id}">جزئیات بایگانی</button>`);
                    if (isAdminLike) {
                        btns.push(`<button type="button" class="btn btn-primary btn-sm btn-restore-term" data-term-id="${t.id}">بازگردانی از بایگانی</button>`);
                    }
                }
                return `<tr>
                    <td><strong>${LMS.escapeHtml(t.title)}</strong></td>
                    <td>${LMS.escapeHtml(t.code)}</td>
                    <td>${LMS.escapeHtml(t.start_date)} تا ${LMS.escapeHtml(t.end_date)}</td>
                    <td>${Number(t.tuition_fee || 0) > 0 ? formatToman(t.tuition_fee) : '<span class="pill pill-success">رایگان</span>'}</td>
                    <td><span class="pill ${st.cls}">${st.text}</span></td>
                    <td style="white-space:nowrap">${btns.join(' ') || '—'}</td>
                </tr>`;
            };

            const clsRows = classes.map(cl => {
                const isDraft = cl.plan_status === 'draft';
                return `
                <tr>
                    <td><strong>${LMS.escapeHtml(cl.title)}</strong><div style="font-size:0.78rem;color:var(--slate-600)">دوره: ${LMS.escapeHtml(cl.course_title)}</div></td>
                    <td>${cl.group_title ? `<span class="pill pill-gold">${LMS.escapeHtml(cl.group_title)}</span>` : '—'}</td>
                    <td>${LMS.escapeHtml(cl.term_title)}</td>
                    <td>${LMS.escapeHtml(cl.instructor_name || '—')}</td>
                    <td>${LMS.escapeHtml(cl.schedule_text)}${cl.start_date ? `<div style="font-size:0.74rem;color:var(--slate-600)">${LMS.escapeHtml(cl.start_date)} تا ${LMS.escapeHtml(cl.end_date || '—')}</div>` : ''}</td>
                    <td>${isDraft ? '<span class="pill pill-warning">پیش‌نویس</span>' : '<span class="pill pill-success">تایید نهایی</span>'}</td>
                    <td style="white-space:nowrap">
                        ${isDraft ? `<button type="button" class="btn btn-success btn-sm btn-publish-class" data-class-id="${cl.id}">تایید نهایی</button> ` : ''}
                        <button type="button" class="btn btn-outline btn-sm btn-edit-class" data-class='${LMS.escapeHtml(JSON.stringify(cl))}'>ویرایش</button>
                    </td>
                </tr>`;
            }).join('') || '<tr><td colspan="7" style="text-align:center">درسی تعریف نشده است.</td></tr>';

            $('#panel-content').html(`
                <div class="card">
                    <div class="card-title"><span>ترم‌های جاری و آتی</span>${isAdminLike ? '<button type="button" class="btn btn-outline btn-sm" id="btn-new-term">+ تعریف ترم جدید</button>' : ''}</div>
                    <div class="table-wrap"><table class="table"><thead><tr><th>عنوان</th><th>کد</th><th>بازه</th><th>هزینه ترم</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>${activeTerms.map(termRow).join('') || '<tr><td colspan="6">موردی نیست.</td></tr>'}</tbody></table></div>
                </div>
                <div class="card">
                    <div class="card-title"><span>درس‌های گروه‌ها در هر ترم (بدون تداخل زمانی درون هر گروه)</span><button type="button" class="btn btn-primary btn-sm" id="btn-new-class">+ تعریف درس در ترم</button></div>
                    <div class="table-wrap"><table class="table"><thead><tr><th>درس / دوره</th><th>گروه</th><th>ترم</th><th>استاد</th><th>زمان‌بندی</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>${clsRows}</tbody></table></div>
                </div>
                <div class="card">
                    <h3 class="card-title">آرشیو ترم‌های پایان‌یافته</h3>
                    <div class="table-wrap"><table class="table"><thead><tr><th>عنوان</th><th>کد</th><th>بازه</th><th>هزینه ترم</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>${archivedTerms.map(termRow).join('') || '<tr><td colspan="6">ترم بایگانی‌شده‌ای وجود ندارد.</td></tr>'}</tbody></table></div>
                </div>
            `);
        });
    }

    $(document).on('click', '.btn-archive-term', function () {
        if (!confirm('این ترم و کلاس‌های آن بایگانی شوند؟')) return;
        LMS.apiPost('term_archive', { term_id: $(this).data('term-id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderClassesTab(); }
        });
    });

    $(document).on('click', '.btn-restore-term', function () {
        if (!confirm('این ترم و تمام کلاس‌های آن از بایگانی به وضعیت فعال بازگردانده شوند؟')) return;
        LMS.apiPost('term_restore', { term_id: $(this).data('term-id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderClassesTab(); }
        });
    });

    $(document).on('click', '.btn-term-archive-detail', function () {
        LMS.apiGet('term_archive_detail', { term_id: $(this).data('term-id') }).done(res => {
            if (!res.ok) return;
            const d = res.data || {};
            const term = d.term || {};
            const s = d.summary || {};
            const classesRows = (d.classes || []).map(cl => `
                <tr>
                    <td><strong>${LMS.escapeHtml(cl.class_title || cl.title || '')}</strong><div style="font-size:0.78rem;color:var(--slate-600)">${LMS.escapeHtml(cl.course_title || '')}</div></td>
                    <td>${LMS.escapeHtml(cl.instructor_name || '—')}</td>
                    <td>${LMS.toPersianDigits(cl.students_count || cl.enrolled_count || 0)} نفر</td>
                    <td>${LMS.toPersianDigits(cl.sessions_count || 0)} جلسه</td>
                    <td>${LMS.toPersianDigits(cl.exams_count || 0)} آزمون</td>
                </tr>
            `).join('') || '<tr><td colspan="5">کلاسی ثبت نشده است.</td></tr>';

            LMS.openModal('جزئیات کامل بایگانی: ' + (term.title || ''), `
                <div class="stats-grid" style="margin-bottom:14px">
                    <div class="stat-card"><div class="stat-value">${LMS.toPersianDigits(s.classes_count || 0)}</div><div class="stat-label">تعداد درس‌ها</div></div>
                    <div class="stat-card"><div class="stat-value">${LMS.toPersianDigits(s.enrollments_count || 0)}</div><div class="stat-label">ثبت‌نام‌ها</div></div>
                    <div class="stat-card"><div class="stat-value">${LMS.toPersianDigits(s.sessions_count || 0)}</div><div class="stat-label">جلسات ثبت‌شده</div></div>
                    <div class="stat-card"><div class="stat-value" style="font-size:1.15rem">${formatToman(s.approved_tuition || 0)}</div><div class="stat-label">شهریه تاییدشده</div></div>
                </div>
                <div style="font-size:0.86rem;color:var(--slate-600);margin-bottom:12px">
                    کد ترم: <strong>${LMS.escapeHtml(term.code || '')}</strong> • بازه: <strong>${LMS.escapeHtml(term.start_date || '')}</strong> تا <strong>${LMS.escapeHtml(term.end_date || '')}</strong>
                    ${term.archived_at ? `• تاریخ بایگانی: <strong>${LMS.escapeHtml(term.archived_at)}</strong>` : ''}
                </div>
                <div class="table-wrap"><table class="table"><thead><tr><th>درس / دوره</th><th>استاد</th><th>دانش‌پژوه</th><th>جلسات</th><th>آزمون</th></tr></thead><tbody>${classesRows}</tbody></table></div>
            `);
        });
    });

    $(document).on('click', '#btn-new-term', function () {
        LMS.openModal('تعریف ترم جدید', `
            <form id="term-form">
                <div class="form-group"><label>عنوان ترم</label><input type="text" name="title" class="input" placeholder="مثلاً: ترم پاییز ۱۴۰۵" required></div>
                <div class="form-group"><label>کد ترم</label><input type="text" name="code" class="input" placeholder="TERM-1405-1" required></div>
                <div class="grid-2">
                    <div class="form-group"><label>تاریخ شروع (شمسی)</label><input type="text" name="start_date" class="input" placeholder="1405/07/01" required></div>
                    <div class="form-group"><label>تاریخ پایان (شمسی)</label><input type="text" name="end_date" class="input" placeholder="1405/09/30" required></div>
                </div>
                <div class="grid-2">
                    <div class="form-group"><label>هزینه / شهریه ترم (تومان)</label><input type="number" name="tuition_fee" class="input" min="0" value="0" placeholder="۰ = رایگان"></div>
                    <div class="form-group"><label>وضعیت ترم</label>
                        <select name="status" class="select">
                            <option value="active">آغاز شده (فعال)</option>
                            <option value="upcoming">شروع نشده (آتی — امکان برنامه‌ریزی پیش‌نویس)</option>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>قوانین و مقررات ترم</label><textarea name="rules_text" class="textarea" rows="3" placeholder="شرایط حضور، غیاب، آزمون‌ها و قوانین این ترم را بنویسید..."></textarea></div>
                <button type="submit" class="btn btn-primary">ذخیره ترم</button>
            </form>
        `);
    });

    $(document).on('submit', '#term-form', function (e) {
        e.preventDefault();
        LMS.apiPost('term_save', Object.fromEntries(new FormData(this).entries())).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderClassesTab(); }
        });
    });

    $(document).on('click', '#btn-new-class, .btn-edit-class', function () {
        const isEdit = $(this).hasClass('btn-edit-class');
        const cl = isEdit ? JSON.parse($(this).attr('data-class')) : { id: 0, course_id: '', term_id: '', instructor_id: '', title: '', schedule_text: '', start_date: '', end_date: '', days_of_week: '', start_time: '', end_time: '', capacity: 40, status: 'active', plan_status: 'draft' };
        const instructors = window._instructorsList || [];
        const assignableTerms = cachedTerms.filter(t => t.status !== 'archived');

        if (!isEdit && assignableTerms.length === 0) {
            LMS.toast('هیچ ترم فعالی یا آتی برای تعریف درس وجود ندارد.', 'error');
            return;
        }

        LMS.openModal(isEdit ? 'ویرایش درس' : 'تعریف درس جدید برای گروه و ترم', `
            <form id="class-form">
                <input type="hidden" name="id" value="${cl.id || 0}">
                <div class="grid-2">
                    <div class="form-group"><label>۱. دوره آموزشی</label><select name="course_id" class="select" required>${cachedCourses.map(c => `<option value="${c.id}" ${Number(cl.course_id) === Number(c.id) ? 'selected' : ''}>${LMS.escapeHtml(c.title)}</option>`).join('')}</select></div>
                    <div class="form-group"><label>۲. گروه دانش‌پژوهان (بدون تداخل زمانی)</label><select name="study_group_id" class="select"><option value="">عمومی / بدون گروه خاص</option>${cachedGroups.map(g => `<option value="${g.id}" ${Number(cl.study_group_id) === Number(g.id) ? 'selected' : ''}>${LMS.escapeHtml(g.title + (g.gender === 'male' ? ' [برادران]' : (g.gender === 'female' ? ' [خواهران]' : '')) + ' (' + g.course_title + ')')}</option>`).join('')}</select></div>
                </div>
                <div class="grid-2">
                    <div class="form-group"><label>۳. ترم آموزشی</label><select name="term_id" class="select" required>${(isEdit ? cachedTerms : assignableTerms).map(t => `<option value="${t.id}" ${Number(cl.term_id) === Number(t.id) ? 'selected' : ''}>${LMS.escapeHtml(t.title + (t.status === 'upcoming' ? ' (آتی)' : ''))}</option>`).join('')}</select></div>
                    <div class="form-group"><label>۴. عنوان درس / کلاس</label><input type="text" name="title" class="input" value="${LMS.escapeHtml(cl.title)}" required></div>
                </div>
                <div class="grid-2">
                    <div class="form-group"><label>استاد درس</label><select name="instructor_id" class="select"><option value="">انتخاب استاد...</option>${instructors.map(ins => `<option value="${ins.id}" ${Number(cl.instructor_id) === Number(ins.id) ? 'selected' : ''}>${LMS.escapeHtml(ins.full_name)}</option>`).join('')}</select></div>
                    <div class="form-group"><label>ظرفیت</label><input type="number" name="capacity" class="input" min="1" value="${cl.capacity || 40}"></div>
                </div>
                <div class="grid-2">
                    <div class="form-group"><label>تاریخ شروع درس (شمسی)</label><input type="text" name="start_date" class="input" value="${LMS.escapeHtml(cl.start_date || '')}" placeholder="1405/07/01"></div>
                    <div class="form-group"><label>تاریخ پایان درس (شمسی)</label><input type="text" name="end_date" class="input" value="${LMS.escapeHtml(cl.end_date || '')}" placeholder="1405/09/30"></div>
                </div>
                <div class="form-group"><label>شرح زمان‌بندی</label><input type="text" name="schedule_text" class="input" value="${LMS.escapeHtml(cl.schedule_text)}" placeholder="مثلاً: شنبه‌ها و دوشنبه‌ها ۱۸ تا ۱۹:۳۰" required></div>
                <div class="grid-2">
                    <div class="form-group"><label>روزهای هفته (جلوگیری از تداخل گروه و استاد)</label><input type="text" name="days_of_week" class="input" value="${LMS.escapeHtml(cl.days_of_week || '')}" placeholder="شنبه، دوشنبه"></div>
                    <div class="form-group"><label>ساعت شروع و پایان</label><div style="display:flex;gap:6px"><input type="time" name="start_time" class="input" value="${(cl.start_time || '').slice(0, 5)}"><input type="time" name="end_time" class="input" value="${(cl.end_time || '').slice(0, 5)}"></div></div>
                </div>
                <div class="form-group"><label>وضعیت انتشار برنامه</label>
                    <select name="plan_status" class="select">
                        <option value="draft" ${cl.plan_status === 'draft' ? 'selected' : ''}>پیش‌نویس (بدون ارسال اعلان تا تایید نهایی)</option>
                        <option value="published" ${(cl.plan_status || 'published') === 'published' ? 'selected' : ''}>تایید نهایی (انتشار و ارسال اعلان برای گروه و استاد)</option>
                    </select>
                </div>
                <div class="form-group"><label><input type="checkbox" name="sync_group_students" value="1" checked> ثبت‌نام خودکار دانش‌پژوهان گروه انتخاب‌شده در این درس</label></div>
                <button type="submit" class="btn btn-primary">ذخیره درس</button>
            </form>
        `);
    });

    $(document).on('submit', '#class-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.sync_group_students = $(this).find('[name="sync_group_students"]').is(':checked') ? 1 : 0;
        LMS.apiPost('class_save', data).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderClassesTab(); }
        });
    });

    $(document).on('click', '.btn-publish-class', function () {
        const cid = Number($(this).data('class-id') || 0);
        if (!cid) return;
        LMS.apiPost('class_publish', { class_id: cid }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderClassesTab(); }
        });
    });

    // ==================== ۶. مدیریت کاربران و ورود/خروج گروهی اکسل ====================
    function renderUsersTab() {
        $('#panel-page-title').text('مدیریت کاربران و ورود گروهی از اکسل');
        $.when(LMS.apiGet('users_list'), LMS.apiGet('courses_list'), LMS.apiGet('classes_list')).done(function (uRes, cRes, clRes) {
            cachedUsers = uRes[0].data.users || [];
            cachedCourses = cRes[0].data.courses || [];
            window._allClassesForImport = clRes[0].data.classes || [];

            const rows = cachedUsers.map(u => `
                <tr>
                    <td><strong>${LMS.escapeHtml(u.full_name)}</strong><div style="font-size:0.78rem;color:var(--slate-600)">@${LMS.escapeHtml(u.username)}</div></td>
                    <td><span class="pill pill-primary">${roleLabels[u.role] || u.role}</span></td>
                    <td>${LMS.escapeHtml(u.phone || '—')}</td>
                    <td>${Number(u.is_active) ? '<span class="pill pill-success">فعال</span>' : '<span class="pill pill-danger">غیرفعال</span>'}</td>
                    <td style="white-space:nowrap">
                        ${u.role === 'student' ? `<button type="button" class="btn btn-primary btn-sm btn-view-student-rc" data-student-id="${u.id}">کارنامه</button> ` : ''}
                        <button type="button" class="btn btn-outline btn-sm btn-edit-user" data-user-id="${u.id}">ویرایش</button>
                    </td>
                </tr>
            `).join('');

            $('#panel-content').html(`
                <div class="card">
                    <div class="card-title">
                        <span>فهرست کاربران</span>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <button type="button" class="btn btn-accent btn-sm" id="btn-excel-import-modal">ورود گروهی با اکسل</button>
                            <a href="excel.php?action=export&role=student" class="btn btn-outline btn-sm">خروجی اکسل دانش‌پژوهان</a>
                            <a href="excel.php?action=export&role=instructor" class="btn btn-outline btn-sm">خروجی اکسل اساتید</a>
                            <button type="button" class="btn btn-primary btn-sm" id="btn-new-user">+ افزودن تکی</button>
                        </div>
                    </div>
                    <div class="table-wrap"><table class="table"><thead><tr><th>نام</th><th>نقش</th><th>تلفن</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div>
                </div>
            `);
        });
    }

    $(document).on('click', '#btn-excel-import-modal', function () {
        const classes = window._allClassesForImport || [];
        LMS.openModal('ورود گروهی اساتید یا دانش‌پژوهان از فایل اکسل', `
            <div style="padding:14px;border-radius:12px;background:var(--primary-light);color:var(--primary-dark);margin-bottom:16px;font-size:0.9rem">
                <strong>گام اول:</strong> فایل نمونه اکسل را دانلود کرده و طبق ستون‌های آن تکمیل نمایید:
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px">
                    <a href="excel.php?action=template&role=student" class="btn btn-primary btn-sm">دانلود نمونه اکسل دانش‌پژوهان (.xlsx)</a>
                    <a href="excel.php?action=template&role=instructor" class="btn btn-outline btn-sm">دانلود نمونه اکسل اساتید (.xlsx)</a>
                </div>
            </div>
            <form id="excel-import-form" enctype="multipart/form-data">
                <div class="grid-2">
                    <div class="form-group"><label>نوع کاربران فایل</label>
                        <select name="target_role" id="excel-target-role" class="select">
                            <option value="student">دانش‌پژوهان</option>
                            <option value="instructor">اساتید</option>
                        </select>
                    </div>
                    <div class="form-group" id="excel-enroll-wrap"><label>ثبت‌نام خودکار در کلاس (اختیاری)</label>
                        <select name="enroll_class_id" class="select">
                            <option value="">بدون ثبت‌نام خودکار</option>
                            ${classes.map(c => `<option value="${c.id}">${LMS.escapeHtml(c.course_title + ' — ' + c.title)}</option>`).join('')}
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>انتخاب فایل اکسل تکمیل‌شده (.xlsx یا .csv)</label><input type="file" name="excel_file" accept=".xlsx,.csv" class="input" required></div>
                <button type="submit" class="btn btn-primary">بارگذاری و ثبت گروهی</button>
            </form>
            <div id="excel-import-result" style="margin-top:14px"></div>
        `);
    });

    $(document).on('change', '#excel-target-role', function () {
        $('#excel-enroll-wrap').toggle($(this).val() === 'student');
    });

    $(document).on('submit', '#excel-import-form', function (e) {
        e.preventDefault();
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true).text('در حال پردازش اکسل...');
        LMS.apiUpload('users_import_excel', new FormData(this)).done(function (res) {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                const errs = (res.data.errors || []).map(x => `<li>${LMS.escapeHtml(x)}</li>`).join('');
                $('#excel-import-result').html(`
                    <div class="card" style="background:#f8fafc">
                        <strong>نتیجه:</strong> ${LMS.toPersianDigits(res.data.imported)} ثبت موفق | ${LMS.toPersianDigits(res.data.skipped)} ردیف ردشده
                        ${errs ? `<ul style="margin:8px 0 0;color:var(--danger);font-size:0.84rem">${errs}</ul>` : ''}
                    </div>
                `);
                renderUsersTab();
            }
        }).always(() => $btn.prop('disabled', false).text('بارگذاری و ثبت گروهی'));
    });

    $(document).on('click', '#btn-new-user, .btn-edit-user', function () {
        const uid = Number($(this).data('user-id') || 0);
        const u = uid > 0 ? (cachedUsers.find(x => Number(x.id) === uid) || {}) : { id: 0, full_name: '', username: '', gender: '', email: '', phone: '', role: 'student', is_active: 1, is_primary_admin: 0, assigned_course_ids: [] };
        const isPrimaryTarget = Number(u.is_primary_admin || 0) === 1;
        const roleOpts = isAdminLike
            ? `<option value="student" ${u.role === 'student' ? 'selected' : ''}>دانش‌پژوه</option><option value="instructor" ${u.role === 'instructor' ? 'selected' : ''}>استاد</option><option value="author" ${u.role === 'author' ? 'selected' : ''}>نویسنده / مسئول مطالب</option><option value="vice_dean" ${u.role === 'vice_dean' ? 'selected' : ''}>معاون آموزشی</option><option value="sub_admin" ${u.role === 'sub_admin' ? 'selected' : ''}>مدیر فرعی</option>${isPrimaryTarget ? '<option value="admin" selected>مدیر کل اصلی</option>' : ''}`
            : `<option value="student" ${u.role === 'student' ? 'selected' : ''}>دانش‌پژوه</option><option value="instructor" ${u.role === 'instructor' ? 'selected' : ''}>استاد</option>`;
        const genderFieldHtml = u.gender
            ? `<div class="form-group"><label>جنسیت <small style="color:var(--slate-400)">(غیرقابل تغییر)</small></label><div class="gender-locked-box"><span>${genderLabels[u.gender] || u.gender}</span><span class="pill" style="font-size:0.72rem">قفل‌شده</span></div></div>`
            : `<div class="form-group"><label>جنسیت (پس از ثبت قابل تغییر نیست)</label><select name="gender" class="select"><option value="">انتخاب کنید...</option><option value="male">مرد</option><option value="female">زن</option></select></div>`;
        const vdBox = isAdminLike ? `
            <div class="form-group" id="vd-courses-box" style="display:${u.role === 'vice_dean' ? 'block' : 'none'}">
                <label>دوره‌های تحت مدیریت معاون آموزشی:</label>
                <div style="display:grid;gap:6px;padding:10px;border:1px solid var(--border);border-radius:10px">
                    ${cachedCourses.map(c => `<label><input type="checkbox" class="vd-course-chk" value="${c.id}" ${(u.assigned_course_ids || []).includes(Number(c.id)) ? 'checked' : ''}> ${LMS.escapeHtml(c.title)}</label>`).join('')}
                </div>
            </div>` : '';

        LMS.openModal(uid > 0 ? 'ویرایش کاربر' : 'ثبت کاربر جدید', `
            <form id="user-form">
                <input type="hidden" name="id" value="${u.id || 0}">
                <div class="grid-2">
                    <div class="form-group"><label>نام و نام خانوادگی</label><input type="text" name="full_name" class="input" value="${LMS.escapeHtml(u.full_name)}" required></div>
                    <div class="form-group"><label>نام کاربری (انگلیسی / عدد و یکتا)</label><input type="text" name="username" class="input js-username-input" dir="ltr" lang="en" pattern="[a-zA-Z0-9_.\-]{4,32}" value="${LMS.escapeHtml(u.username)}" required></div>
                </div>
                <div class="grid-3">
                    <div class="form-group"><label>نقش</label><select name="role" id="user-role-select" class="select" ${isPrimaryTarget ? 'disabled' : ''}>${roleOpts}</select></div>
                    ${genderFieldHtml}
                    <div class="form-group"><label>رمز عبور</label><div class="password-wrap"><input type="password" id="usr-pwd" name="password" class="input" ${uid === 0 ? 'required minlength="6"' : ''}><button type="button" class="password-toggle" data-target="#usr-pwd">👁</button></div></div>
                </div>
                ${vdBox}
                <div class="grid-2">
                    <div class="form-group"><label>همراه</label><input type="text" name="phone" class="input" dir="ltr" value="${LMS.escapeHtml(u.phone || '')}"></div>
                    <div class="form-group"><label>ایمیل</label><input type="email" name="email" class="input" dir="ltr" value="${LMS.escapeHtml(u.email || '')}"></div>
                </div>
                <div class="form-group" style="display:flex;gap:18px;flex-wrap:wrap">
                    <label><input type="checkbox" name="is_active" value="1" ${Number(u.is_active ?? 1) ? 'checked' : ''} ${isPrimaryTarget ? 'disabled' : ''}> فعال</label>
                    ${isAdminLike ? `<label><input type="checkbox" name="also_teacher" value="1" ${Number(u.also_teacher || 0) ? 'checked' : ''}> این کاربر به عنوان استاد نیز در سامانه و صفحه اساتید حضور داشته باشد</label>` : ''}
                </div>
                <button type="submit" class="btn btn-primary">ذخیره</button>
            </form>
        `);
    });

    $(document).on('change', '#user-role-select', function () { $('#vd-courses-box').toggle($(this).val() === 'vice_dean'); });
    $(document).on('submit', '#user-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.is_active = $(this).find('[name="is_active"]').is(':checked') ? 1 : 0;
        data.also_teacher = $(this).find('[name="also_teacher"]').is(':checked') ? 1 : 0;
        if (isAdminLike && data.role === 'vice_dean') data.assigned_course_ids = $('.vd-course-chk:checked').map((_, el) => Number(el.value)).get();
        LMS.apiPost('user_save', data).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderUsersTab(); }
        });
    });

    // ==================== ۷. دوره‌ها، پست‌ها، اسلایدرها ====================
    function renderCoursesTab() {
        $('#panel-page-title').text('مدیریت دوره‌ها، سرفصل‌ها و سئو');
        LMS.apiGet('courses_list').done(cRes => {
            cachedCourses = cRes.data.courses || [];
            const rows = cachedCourses.map(c => `
                <tr>
                    <td style="display:flex;align-items:center;gap:10px">${c.thumbnail_path ? `<img src="${LMS.escapeHtml(c.thumbnail_path)}" style="width:54px;height:36px;object-fit:cover;border-radius:6px">` : ''}<div><strong>${LMS.escapeHtml(c.title)}</strong><div style="font-size:0.78rem;color:var(--slate-600)">${LMS.escapeHtml(c.code)}</div></div></td>
                    <td>${LMS.toPersianDigits((c.syllabus || []).length)} فصل</td>
                    <td>${(c.tags || []).map(t => `<span class="tag-pill">#${LMS.escapeHtml(t.name)}</span>`).join(' ') || '—'}</td>
                    <td><button type="button" class="btn btn-outline btn-sm btn-edit-course" data-course-id="${c.id}">ویرایش</button></td>
                </tr>
            `).join('') || '<tr><td colspan="4">دوره‌ای یافت نشد.</td></tr>';
            $('#panel-content').html(`<div class="card"><div class="card-title"><span>دوره‌ها</span>${isAdminLike ? '<button type="button" class="btn btn-primary btn-sm" id="btn-new-course">+ تعریف دوره</button>' : ''}</div><div class="table-wrap"><table class="table"><thead><tr><th>دوره</th><th>سرفصل</th><th>برچسب‌ها</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div></div>`);
        });
    }

    $(document).on('click', '#btn-new-course, .btn-edit-course', function () {
        const cid = Number($(this).data('course-id') || 0);
        const c = cid > 0 ? (cachedCourses.find(x => Number(x.id) === cid) || {}) : { id: 0, title: '', slug: '', code: '', category: 'عمومی', level: 'introductory', short_description: '', description: '', thumbnail_path: '', meta_title: '', meta_description: '', meta_keywords: '', duration_hours: 36, total_terms: 6, hours_per_term: 6, min_group_size: 5, cover_color: '#163b65', is_published: 1, syllabus: [], tags: [] };
        const syllabusText = (c.syllabus || []).map(ch => ch.title + '\n' + (ch.topics || []).map(t => '- ' + t).join('\n')).join('\n\n');
        LMS.openModal(cid > 0 ? 'ویرایش دوره' : 'تعریف دوره جدید', `
            <form id="course-form">
                <input type="hidden" name="id" value="${c.id || 0}">
                <input type="hidden" name="thumbnail_path" id="course-thumb-path" value="${LMS.escapeHtml(c.thumbnail_path || '')}">
                <div class="form-group"><label>تصویر تامبنیل</label><div style="display:flex;gap:10px;align-items:center"><input type="file" id="course-thumb-file" accept="image/*" class="input" style="max-width:260px"><img id="course-thumb-preview" src="${LMS.escapeHtml(c.thumbnail_path || '')}" style="height:50px;border-radius:8px;${c.thumbnail_path ? '' : 'display:none'}"></div></div>
                <div class="grid-2"><div class="form-group"><label>عنوان</label><input type="text" name="title" class="input" value="${LMS.escapeHtml(c.title)}" required></div><div class="form-group"><label>کد</label><input type="text" name="code" class="input" value="${LMS.escapeHtml(c.code)}" required></div></div>
                <div class="grid-2">
                    <div class="form-group"><label>دسته‌بندی</label><input type="text" name="category" class="input" value="${LMS.escapeHtml(c.category)}"></div>
                    <div class="form-group"><label>حداقل نفرات تشکیل گروه (به تفکیک جنسیت)</label><input type="number" name="min_group_size" class="input" min="1" value="${c.min_group_size || 5}" required></div>
                </div>
                <div class="grid-2">
                    <div class="form-group"><label>تعداد ترم‌های دوره</label><input type="number" name="total_terms" class="input" min="1" value="${c.total_terms || 6}"></div>
                    <div class="form-group"><label>ساعت کلاس در هر ترم</label><input type="number" name="hours_per_term" class="input" min="1" value="${c.hours_per_term || 6}"></div>
                </div>
                <div class="grid-2">
                    <div class="form-group"><label>سطح دوره</label><select name="level" class="select"><option value="introductory" ${c.level === 'introductory' ? 'selected' : ''}>مقدماتی</option><option value="intermediate" ${c.level === 'intermediate' ? 'selected' : ''}>متوسط</option><option value="advanced" ${c.level === 'advanced' ? 'selected' : ''}>پیشرفته</option></select></div>
                    <div class="form-group"><label>برچسب‌ها (با ویرگول)</label><input type="text" name="tags" class="input" value="${LMS.escapeHtml((c.tags || []).map(t => t.name).join('، '))}"></div>
                </div>
                <div class="form-group"><label>خلاصه کوتاه</label><input type="text" name="short_description" class="input" value="${LMS.escapeHtml(c.short_description || '')}"></div>
                <div class="form-group"><label>توضیحات</label><textarea name="description" class="textarea" rows="3">${LMS.escapeHtml(c.description || '')}</textarea></div>
                <div class="form-group"><label>سرفصل‌ها</label><textarea id="course-syllabus-raw" class="textarea" rows="4">${LMS.escapeHtml(syllabusText)}</textarea></div>
                <details style="margin-bottom:12px"><summary>سئو (SEO)</summary><div class="grid-2" style="margin-top:8px"><input type="text" name="slug" class="input" placeholder="Slug" value="${LMS.escapeHtml(c.slug || '')}"><input type="text" name="meta_title" class="input" placeholder="Meta Title" value="${LMS.escapeHtml(c.meta_title || '')}"></div><input type="text" name="meta_description" class="input" style="margin-top:8px" placeholder="Meta Description" value="${LMS.escapeHtml(c.meta_description || '')}"></details>
                <div class="form-group"><label><input type="checkbox" name="is_published" value="1" ${Number(c.is_published ?? 1) ? 'checked' : ''}> منتشر شود</label></div>
                <button type="submit" class="btn btn-primary">ذخیره</button>
            </form>
        `);
        bindImageUploader('#course-thumb-file', '#course-thumb-path', '#course-thumb-preview', 'course');
    });

    $(document).on('submit', '#course-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.is_published = $(this).find('[name="is_published"]').is(':checked') ? 1 : 0;
        const syllabus = [];
        let cur = null;
        ($('#course-syllabus-raw').val() || '').split('\n').forEach(l => {
            const t = l.trim();
            if (!t) return;
            if (t.startsWith('-')) { if (!cur) cur = { title: 'سرفصل', topics: [] }; cur.topics.push(t.replace(/^-+\s*/, '')); }
            else { if (cur) syllabus.push(cur); cur = { title: t, topics: [] }; }
        });
        if (cur) syllabus.push(cur);
        data.syllabus = syllabus;
        LMS.apiPost('course_save', data).done(res => { if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderCoursesTab(); } });
    });

    function renderPostsTab() {
        $('#panel-page-title').text('مدیریت مطالب و مقالات');
        LMS.apiGet('posts_list').done(res => {
            cachedPosts = res.data.posts || [];
            const rows = cachedPosts.map(p => `
                <tr>
                    <td style="display:flex;align-items:center;gap:10px">
                        ${p.thumbnail_path ? `<img src="${LMS.escapeHtml(p.thumbnail_path)}" style="width:52px;height:36px;object-fit:cover;border-radius:6px;border:1px solid var(--border)">` : ''}
                        <div>
                            <strong>${LMS.escapeHtml(p.title)}</strong>
                            ${Number(p.is_featured) ? ' <span class="pill pill-gold">برگزیده</span>' : ''}
                            ${!Number(p.is_published) ? ' <span class="pill pill-warning">پیش‌نویس</span>' : ''}
                            <div style="font-size:0.78rem;color:var(--slate-600)">${LMS.escapeHtml(p.category || 'آموزشی')} • ${LMS.toPersianDigits(p.view_count || 0)} بازدید</div>
                        </div>
                    </td>
                    <td>${(p.tags || []).map(t => `<span class="tag-pill">#${LMS.escapeHtml(t.name)}</span>`).join(' ') || '—'}</td>
                    <td style="white-space:nowrap">
                        <a href="post.php?slug=${encodeURIComponent(p.slug)}" target="_blank" class="btn btn-outline btn-sm">نمایش</a>
                        <button type="button" class="btn btn-outline btn-sm btn-edit-post" data-post-id="${p.id}">ویرایش</button>
                        <button type="button" class="btn btn-danger btn-sm btn-delete-post" data-post-id="${p.id}">حذف</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="3" style="text-align:center">مطلبی ثبت نشده است.</td></tr>';
            $('#panel-content').html(`
                <div class="card">
                    <div class="card-title">
                        <span>فهرست مطالب و مقالات (${LMS.toPersianDigits(cachedPosts.length)})</span>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <a href="posts.php" target="_blank" class="btn btn-outline btn-sm">مشاهده صفحه همه مطالب</a>
                            <button type="button" class="btn btn-primary btn-sm" id="btn-new-post">+ ایجاد مطلب جدید</button>
                        </div>
                    </div>
                    <div class="table-wrap"><table class="table"><thead><tr><th>عنوان و دسته‌بندی</th><th>برچسب‌ها</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div>
                </div>
            `);
        });
    }

    let postEditorTags = [];
    let postEditorSourceMode = false;

    function formatInitialEditorHtml(raw) {
        const s = String(raw || '').trim();
        if (!s) return '<p><br></p>';
        if (/<\s*(?:p|h[1-6]|ul|ol|blockquote|div|br|strong|em)\b/i.test(s)) return s;
        return s.split(/\n{2,}/).map(block => `<p>${LMS.escapeHtml(block).replace(/\n/g, '<br>')}</p>`).join('');
    }

    function renderPostTagsChips() {
        const chips = postEditorTags.map((t, i) => `
            <span class="editor-tag-chip">
                <span>${LMS.escapeHtml(t)}</span>
                <button type="button" class="js-rm-editor-tag" data-idx="${i}" aria-label="حذف">&times;</button>
            </span>
        `).join('');
        $('#post-tags-chips-wrap').html(chips);
        $('#post-tags-hidden').val(postEditorTags.join('، '));
    }

    function renderPostEditorView(pid = 0) {
        const loadPromise = cachedPosts.length || pid === 0 ? $.Deferred().resolve().promise() : LMS.apiGet('posts_list').done(r => { cachedPosts = (r.data && r.data.posts) ? r.data.posts : []; });
        $.when(loadPromise, LMS.apiGet('public_courses')).done((_, cRes) => {
            const courses = (cRes[0] && cRes[0].ok && cRes[0].data.courses) ? cRes[0].data.courses : [];
            const p = pid > 0
                ? (cachedPosts.find(x => Number(x.id) === pid) || { id: 0 })
                : { id: 0, title: '', slug: '', excerpt: '', content: '', thumbnail_path: '', attachment_path: '', attachment_name: '', references_text: '', reading_minutes: 5, is_featured: 0, related_course_id: '', category: 'یادداشت آموزشی', meta_title: '', meta_description: '', meta_keywords: '', is_published: 1, tags: [] };

            postEditorTags = (p.tags || []).map(t => t.name).filter(Boolean);
            postEditorSourceMode = false;
            const initialHtml = formatInitialEditorHtml(p.content || '');
            const defaultCategories = ['یادداشت آموزشی', 'مقاله علمی و پژوهشی', 'فقه و اصول', 'تفسیر و علوم قرآنی', 'کلام و فلسفه', 'اطلاعیه و اخبار', 'تقریرات درس'];
            if (p.category && !defaultCategories.includes(p.category)) defaultCategories.unshift(p.category);

            $('#panel-page-title').text(pid > 0 ? 'ویرایش مطلب' : 'ایجاد مطلب جدید (یادداشت، مقاله یا اطلاعیه)');
            $('#panel-content').html(`
                <div class="post-studio-breadcrumb">
                    <span>پیشخوان</span> <span>/</span>
                    <button type="button" class="js-back-posts-list" style="background:none;border:none;color:var(--primary);cursor:pointer;padding:0;font:inherit">مطالب و مقالات</button>
                    <span>/</span>
                    <strong>${pid > 0 ? 'ویرایش مطلب' : 'ایجاد مطلب جدید'}</strong>
                </div>

                <div class="post-studio-notice">
                    <span>ⓘ توجه: با استفاده از ابزار کامل متن‌نویسی می‌توانید مطلب را با سرفصل‌ها، نقل‌قول، لیست، تصویر و فایل ضمیمه PDF به‌صورت حرفه‌ای آماده و منتشر کنید یا به‌عنوان پیش‌نویس ذخیره نمایید.</span>
                </div>

                <form id="post-form" class="ornament-panel post-studio-card">
                    <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament right" aria-hidden="true">
                    <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament left" aria-hidden="true">
                    <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament br" aria-hidden="true">
                    <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament bl" aria-hidden="true">

                    <!-- نوار مراحل ۳گانه مطابق طرح -->
                    <div class="studio-stepper">
                        <a href="#studio-step-1" class="studio-step active"><span class="step-num">۱</span><span>اطلاعات پایه</span></a>
                        <span class="step-line"></span>
                        <a href="#studio-step-2" class="studio-step active"><span class="step-num">۲</span><span>متن و محتوا</span></a>
                        <span class="step-line"></span>
                        <a href="#studio-step-3" class="studio-step active"><span class="step-num">۳</span><span>تصویر و ضمائم</span></a>
                    </div>

                    <input type="hidden" name="id" value="${p.id || 0}">
                    <input type="hidden" name="thumbnail_path" id="post-thumb-path" value="${LMS.escapeHtml(p.thumbnail_path || '')}">
                    <input type="hidden" name="attachment_path" id="post-att-path" value="${LMS.escapeHtml(p.attachment_path || '')}">
                    <input type="hidden" name="attachment_name" id="post-att-name" value="${LMS.escapeHtml(p.attachment_name || '')}">
                    <input type="hidden" name="tags" id="post-tags-hidden" value="">
                    <input type="hidden" name="is_published" id="post-is-published" value="${Number(p.is_published ?? 1)}">

                    <div id="studio-step-1">
                        <div class="form-group">
                            <label>عنوان مطلب <span style="color:var(--danger)">*</span></label>
                            <input type="text" name="title" class="input" value="${LMS.escapeHtml(p.title || '')}" placeholder="عنوانی جذاب، رسا و مرتبط با موضوع..." required>
                            <small style="color:var(--slate-400);font-size:0.76rem">عنوانی شفاف و خوانا برای نمایش در فهرست مطالب و نتایج جستجو بنویسید</small>
                        </div>

                        <div class="grid-2">
                            <div class="form-group">
                                <label>دسته‌بندی مطلب <span style="color:var(--danger)">*</span></label>
                                <select name="category" class="select">
                                    ${defaultCategories.map(cat => `<option value="${LMS.escapeHtml(cat)}" ${p.category === cat ? 'selected' : ''}>${LMS.escapeHtml(cat)}</option>`).join('')}
                                </select>
                            </div>
                            <div class="form-group">
                                <label>برچسب‌ها (تگ‌ها)</label>
                                <div class="tags-builder-box">
                                    <div id="post-tags-chips-wrap" class="tags-chips-wrap"></div>
                                    <input type="text" id="post-tag-adder" class="tag-adder-input" placeholder="تایپ کنید و Enter بزنید...">
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>چکیده / خلاصه کوتاه (جهت نمایش در صفحه آرشیو)</label>
                            <textarea name="excerpt" class="textarea" rows="3" placeholder="خلاصه‌ای کوتاه از محتوای یادداشت یا مقاله...">${LMS.escapeHtml(p.excerpt || '')}</textarea>
                        </div>
                    </div>

                    <div id="studio-step-3" class="form-group">
                        <label>تصویر شاخص مطلب</label>
                        <div class="studio-upload-dropzone" id="post-thumb-dropzone">
                            <input type="file" id="post-thumb-file" accept="image/*" style="display:none">
                            <img id="post-thumb-preview" src="${LMS.escapeHtml(p.thumbnail_path || '')}" style="max-height:160px;border-radius:12px;margin-bottom:10px;${p.thumbnail_path ? '' : 'display:none'}">
                            <div style="color:var(--slate-600);font-size:0.84rem;margin-bottom:10px">بارگذاری تصویر شاخص (فرمت JPG یا PNG یا WebP)</div>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-pick-post-thumb">انتخاب فایل تصویر</button>
                        </div>
                    </div>

                    <div id="studio-step-2" class="form-group">
                        <label>متن اصلی مطلب <span style="color:var(--danger)">*</span></label>
                        <div class="rte-wrapper">
                            <div class="rte-toolbar" role="toolbar" aria-label="جعبه ابزار متن‌نویسی">
                                <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="H1" title="تیتر بزرگ">H1</button>
                                <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="H2" title="تیتر بخش">H2</button>
                                <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="H3" title="زیرتیتر">H3</button>
                                <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="P" title="پاراگراف عادی">P</button>
                                <span class="rte-sep"></span>
                                <button type="button" class="rte-btn" data-cmd="bold" title="ضخیم"><strong>B</strong></button>
                                <button type="button" class="rte-btn" data-cmd="italic" title="مورب"><em>I</em></button>
                                <button type="button" class="rte-btn" data-cmd="underline" title="زیرخط"><u>U</u></button>
                                <button type="button" class="rte-btn" data-cmd="strikeThrough" title="خط‌خورده"><s>S</s></button>
                                <label class="rte-btn rte-color-btn" title="رنگ متن"><span>A</span><input type="color" id="rte-forecolor" value="#133b78"></label>
                                <label class="rte-btn rte-color-btn" title="رنگ پس‌زمینه متن"><span>🖍</span><input type="color" id="rte-backcolor" value="#fef3c7"></label>
                                <span class="rte-sep"></span>
                                <button type="button" class="rte-btn" data-cmd="justifyRight" title="راست‌چین">≡ راست</button>
                                <button type="button" class="rte-btn" data-cmd="justifyCenter" title="وسط‌چین">≡ وسط</button>
                                <button type="button" class="rte-btn" data-cmd="justifyLeft" title="چپ‌چین">≡ چپ</button>
                                <button type="button" class="rte-btn" data-cmd="justifyFull" title="تراز کامل">≣</button>
                                <span class="rte-sep"></span>
                                <button type="button" class="rte-btn" data-cmd="insertUnorderedList" title="فهرست نقطه‌ای">• لیست</button>
                                <button type="button" class="rte-btn" data-cmd="insertOrderedList" title="فهرست شماره‌دار">۱. لیست</button>
                                <button type="button" class="rte-btn" data-cmd="formatBlock" data-val="BLOCKQUOTE" title="نقل‌قول">❞</button>
                                <button type="button" class="rte-btn" data-cmd="insertHorizontalRule" title="خط جداکننده">—</button>
                                <span class="rte-sep"></span>
                                <button type="button" class="rte-btn" id="rte-btn-link" title="درج پیوند">🔗</button>
                                <button type="button" class="rte-btn" id="rte-btn-image" title="درج تصویر داخل متن">🖼️</button>
                                <input type="file" id="rte-inline-img-input" accept="image/*" style="display:none">
                                <button type="button" class="rte-btn" id="rte-btn-table" title="درج جدول">⊞</button>
                                <span class="rte-sep"></span>
                                <button type="button" class="rte-btn" data-cmd="undo" title="بازگشت">↶</button>
                                <button type="button" class="rte-btn" data-cmd="redo" title="تکرار">↷</button>
                                <button type="button" class="rte-btn" data-cmd="removeFormat" title="پاک‌سازی فرمت">✕ فرمت</button>
                                <button type="button" class="rte-btn" id="rte-btn-source" title="نمای کد HTML">&lt;/&gt;</button>
                            </div>
                            <div id="rte-editor" class="rte-editor" contenteditable="true" dir="rtl">${initialHtml}</div>
                            <textarea id="rte-source-box" class="rte-source-box" style="display:none" dir="ltr"></textarea>
                        </div>
                    </div>

                    <div class="studio-att-bar">
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;flex:1">
                            <span>📄</span>
                            <div>
                                <strong style="font-size:0.86rem;color:var(--primary)">بارگذاری فایل ضمیمه / PDF (اختیاری)</strong>
                                <div id="post-att-label" style="font-size:0.78rem;color:var(--slate-600)">${p.attachment_path ? LMS.escapeHtml(p.attachment_name || p.attachment_path) : 'فایلی انتخاب نشده است (PDF, DOCX, ZIP)'}</div>
                            </div>
                        </div>
                        <div style="display:flex;gap:8px;align-items:center">
                            <input type="file" id="post-att-file" accept=".pdf,.doc,.docx,.txt,.zip" style="display:none">
                            <button type="button" class="btn btn-outline btn-sm" id="btn-pick-post-att">انتخاب فایل PDF/ضمیمه</button>
                            ${p.attachment_path ? '<button type="button" class="btn btn-danger btn-sm" id="btn-clear-post-att">حذف ضمیمه</button>' : ''}
                        </div>
                    </div>

                    <div class="form-group" style="margin-top:14px">
                        <label>منابع و مراجع (اختیاری)</label>
                        <textarea name="references_text" class="textarea" rows="2" placeholder="نام کتاب‌ها، مقالات یا منابع استنادشده...">${LMS.escapeHtml(p.references_text || '')}</textarea>
                    </div>

                    <div class="grid-3">
                        <div class="form-group"><label>زمان مطالعه (دقیقه)</label><input type="number" name="reading_minutes" class="input" min="1" max="180" value="${Number(p.reading_minutes || 5)}"></div>
                        <div class="form-group"><label>ارتباط با دوره (اختیاری)</label>
                            <select name="related_course_id" class="select">
                                <option value="">بدون دوره مرتبط</option>
                                ${courses.map(c => `<option value="${c.id}" ${Number(p.related_course_id || 0) === Number(c.id) ? 'selected' : ''}>${LMS.escapeHtml(c.title)}</option>`).join('')}
                            </select>
                        </div>
                        <div class="form-group" style="padding-top:28px">
                            <label><input type="checkbox" name="is_featured" value="1" ${Number(p.is_featured || 0) ? 'checked' : ''}> نمایش به‌عنوان «مقاله برگزیده»</label>
                        </div>
                    </div>

                    <details style="margin:6px 0 18px;border:1px solid var(--border);border-radius:12px;padding:10px 14px;background:#fafbfd">
                        <summary style="cursor:pointer;font-weight:700;color:var(--primary)">تنظیمات پیشرفته سئو و نشانی یکتا (SEO)</summary>
                        <div class="grid-2" style="margin-top:12px">
                            <div class="form-group"><label>نامک (Slug)</label><input type="text" name="slug" class="input" value="${LMS.escapeHtml(p.slug || '')}"></div>
                            <div class="form-group"><label>عنوان سئو (Meta Title)</label><input type="text" name="meta_title" class="input" value="${LMS.escapeHtml(p.meta_title || '')}"></div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group"><label>توضیحات سئو</label><input type="text" name="meta_description" class="input" value="${LMS.escapeHtml(p.meta_description || '')}"></div>
                            <div class="form-group"><label>کلمات کلیدی سئو</label><input type="text" name="meta_keywords" class="input" value="${LMS.escapeHtml(p.meta_keywords || '')}"></div>
                        </div>
                    </details>

                    <div class="studio-actions-bar">
                        <button type="submit" data-pub="1" class="btn btn-primary">ثبت و انتشار مطلب</button>
                        <button type="submit" data-pub="0" class="btn btn-outline">ذخیره به عنوان پیش‌نویس</button>
                        <button type="button" class="btn btn-outline js-back-posts-list" style="margin-right:auto">انصراف و بازگشت</button>
                    </div>
                </form>
            `);

            renderPostTagsChips();
            bindImageUploader('#post-thumb-file', '#post-thumb-path', '#post-thumb-preview', 'post');
        });
    }

    $(document).on('click', '#btn-new-post', () => renderPostEditorView(0));
    $(document).on('click', '.btn-edit-post', function () { renderPostEditorView(Number($(this).data('post-id') || 0)); });
    $(document).on('click', '.js-back-posts-list', () => renderPostsTab());
    $(document).on('click', '#btn-pick-post-thumb', () => $('#post-thumb-file').trigger('click'));
    $(document).on('click', '#btn-pick-post-att', () => $('#post-att-file').trigger('click'));
    $(document).on('click', '#btn-clear-post-att', function () {
        $('#post-att-path, #post-att-name').val('');
        $('#post-att-label').text('ضمیمه حذف شد (پس از ذخیره اعمال می‌شود)');
    });

    $(document).on('change', '#post-att-file', function () {
        const file = this.files && this.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('attachment_file', file);
        LMS.toast('در حال بارگذاری فایل ضمیمه...', 'info');
        LMS.apiUpload('upload_post_attachment', fd).done(res => {
            if (res.ok && res.data && res.data.url) {
                $('#post-att-path').val(res.data.url);
                $('#post-att-name').val(res.data.name || file.name);
                $('#post-att-label').text(res.data.name || file.name);
                LMS.toast(res.message, 'success');
            }
        });
    });

    $(document).on('keydown', '#post-tag-adder', function (e) {
        if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            const val = ($(this).val() || '').replace(/[,،]/g, '').trim();
            if (val && !postEditorTags.includes(val)) {
                postEditorTags.push(val);
                renderPostTagsChips();
            }
            $(this).val('');
        }
    });

    $(document).on('click', '.js-rm-editor-tag', function () {
        const idx = Number($(this).data('idx'));
        postEditorTags.splice(idx, 1);
        renderPostTagsChips();
    });

    $(document).on('click', '.rte-btn[data-cmd]', function () {
        if (postEditorSourceMode) return;
        $('#rte-editor').focus();
        document.execCommand($(this).data('cmd'), false, $(this).data('val') || null);
    });

    $(document).on('change', '#rte-forecolor', function () {
        if (postEditorSourceMode) return;
        $('#rte-editor').focus();
        document.execCommand('foreColor', false, $(this).val());
    });

    $(document).on('change', '#rte-backcolor', function () {
        if (postEditorSourceMode) return;
        $('#rte-editor').focus();
        document.execCommand('hiliteColor', false, $(this).val());
    });

    $(document).on('click', '#rte-btn-link', function () {
        if (postEditorSourceMode) return;
        const url = prompt('آدرس پیوند (URL) را وارد کنید:', 'https://');
        if (url && /^https?:\/\/|^\//i.test(url.trim())) {
            $('#rte-editor').focus();
            document.execCommand('createLink', false, url.trim());
        }
    });

    $(document).on('click', '#rte-btn-image', function () {
        if (postEditorSourceMode) return;
        $('#rte-inline-img-input').trigger('click');
    });

    $(document).on('change', '#rte-inline-img-input', function () {
        const file = this.files && this.files[0];
        if (!file) return;
        const fd = new FormData();
        fd.append('image_file', file);
        fd.append('prefix', 'post_body');
        LMS.toast('در حال بارگذاری تصویر درون متن...', 'info');
        LMS.apiUpload('upload_image', fd).done(res => {
            if (res.ok && res.data && res.data.url) {
                $('#rte-editor').focus();
                document.execCommand('insertHTML', false, `<p><img src="${LMS.escapeHtml(res.data.url)}" alt="" style="max-width:100%;border-radius:10px;margin:10px 0"></p>`);
            }
        });
    });

    $(document).on('click', '#rte-btn-table', function () {
        if (postEditorSourceMode) return;
        $('#rte-editor').focus();
        document.execCommand('insertHTML', false, '<table><thead><tr><th>ستون اول</th><th>ستون دوم</th></tr></thead><tbody><tr><td>مورد ۱</td><td>مورد ۲</td></tr></tbody></table><p><br></p>');
    });

    $(document).on('click', '#rte-btn-source', function () {
        postEditorSourceMode = !postEditorSourceMode;
        if (postEditorSourceMode) {
            $('#rte-source-box').val($('#rte-editor').html()).show();
            $('#rte-editor').hide();
            $(this).addClass('active');
        } else {
            $('#rte-editor').html($('#rte-source-box').val()).show();
            $('#rte-source-box').hide();
            $(this).removeClass('active');
        }
    });

    $(document).on('click', '#post-form button[type="submit"][data-pub]', function () {
        $('#post-is-published').val($(this).attr('data-pub'));
    });

    $(document).on('submit', '#post-form', function (e) {
        e.preventDefault();
        const extraTag = ($('#post-tag-adder').val() || '').trim();
        if (extraTag && !postEditorTags.includes(extraTag)) {
            postEditorTags.push(extraTag);
        }
        renderPostTagsChips();

        const htmlContent = postEditorSourceMode ? ($('#rte-source-box').val() || '') : ($('#rte-editor').html() || '');
        const plainCheck = $('<div>').html(htmlContent).text().trim();
        if (!plainCheck && !/<img\b/i.test(htmlContent)) {
            LMS.toast('متن اصلی مطلب نمی‌تواند خالی باشد.', 'error');
            return;
        }

        const data = Object.fromEntries(new FormData(this).entries());
        data.content = htmlContent;
        data.is_published = Number($('#post-is-published').val() ?? 1);
        data.is_featured = $(this).find('[name="is_featured"]').is(':checked') ? 1 : 0;

        LMS.apiPost('post_save', data).done(res => {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                renderPostsTab();
            }
        });
    });

    $(document).on('click', '.btn-delete-post', function () {
        if (!confirm('حذف شود؟')) return;
        LMS.apiPost('post_delete', { id: $(this).data('post-id') }).done(res => { if (res.ok) { LMS.toast(res.message, 'success'); renderPostsTab(); } });
    });

    function renderSlidersTab() {
        $('#panel-page-title').text('اسلایدر صفحه اصلی');
        LMS.apiGet('sliders_list').done(res => {
            cachedSliders = res.data.sliders || [];
            const rows = cachedSliders.map(sl => `<tr><td><strong>${LMS.escapeHtml(sl.title)}</strong></td><td>${LMS.toPersianDigits(sl.sort_order)}</td><td><button type="button" class="btn btn-outline btn-sm btn-edit-slider" data-slider-id="${sl.id}">ویرایش</button> <button type="button" class="btn btn-danger btn-sm btn-delete-slider" data-slider-id="${sl.id}">حذف</button></td></tr>`).join('') || '<tr><td colspan="3">اسلایدی ثبت نشده است.</td></tr>';
            $('#panel-content').html(`<div class="card"><div class="card-title"><span>اسلایدها</span><button type="button" class="btn btn-primary btn-sm" id="btn-new-slider">+ اسلاید جدید</button></div><table class="table"><thead><tr><th>تیتر</th><th>ترتیب</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div>`);
        });
    }

    $(document).on('click', '#btn-new-slider, .btn-edit-slider', function () {
        const sid = Number($(this).data('slider-id') || 0);
        const sl = sid > 0 ? (cachedSliders.find(x => Number(x.id) === sid) || {}) : { id: 0, title: '', subtitle: '', image_path: '', link_url: '', button_text: '', sort_order: 1, is_active: 1 };
        LMS.openModal('اسلاید صفحه اصلی', `
            <form id="slider-form">
                <input type="hidden" name="id" value="${sl.id || 0}">
                <input type="hidden" name="image_path" id="slider-img-path" value="${LMS.escapeHtml(sl.image_path || '')}">
                <div class="form-group"><label>تصویر اسلاید</label><div style="display:flex;gap:10px;align-items:center"><input type="file" id="slider-img-file" accept="image/*" class="input" style="max-width:260px"><img id="slider-img-preview" src="${LMS.escapeHtml(sl.image_path || '')}" style="height:50px;border-radius:8px;${sl.image_path ? '' : 'display:none'}"></div></div>
                <div class="form-group"><label>تیتر</label><input type="text" name="title" class="input" value="${LMS.escapeHtml(sl.title)}" required></div>
                <div class="form-group"><label>توضیح</label><input type="text" name="subtitle" class="input" value="${LMS.escapeHtml(sl.subtitle || '')}"></div>
                <div class="grid-2"><div class="form-group"><label>لینک</label><input type="text" name="link_url" class="input" value="${LMS.escapeHtml(sl.link_url || '')}"></div><div class="form-group"><label>متن دکمه</label><input type="text" name="button_text" class="input" value="${LMS.escapeHtml(sl.button_text || '')}"></div></div>
                <div class="grid-2"><div class="form-group"><label>ترتیب</label><input type="number" name="sort_order" class="input" value="${sl.sort_order || 1}"></div><div class="form-group" style="padding-top:26px"><label><input type="checkbox" name="is_active" value="1" ${Number(sl.is_active ?? 1) ? 'checked' : ''}> فعال</label></div></div>
                <button type="submit" class="btn btn-primary">ذخیره</button>
            </form>
        `);
        bindImageUploader('#slider-img-file', '#slider-img-path', '#slider-img-preview', 'slider');
    });

    $(document).on('submit', '#slider-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.is_active = $(this).find('[name="is_active"]').is(':checked') ? 1 : 0;
        LMS.apiPost('slider_save', data).done(res => { if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderSlidersTab(); } });
    });

    $(document).on('click', '.btn-delete-slider', function () {
        if (!confirm('حذف شود؟')) return;
        LMS.apiPost('slider_delete', { id: $(this).data('slider-id') }).done(res => { if (res.ok) { LMS.toast(res.message, 'success'); renderSlidersTab(); } });
    });

    // ==================== ۸. بانک سوالات، نظرسنجی، اطلاعیه گروهی ====================
    function renderQuestionBankTab() {
        $('#panel-page-title').text('بانک سوالات امتحانی');
        LMS.apiGet('question_bank_list').done(res => {
            if (!res.ok) return;
            const items = res.data.items || [];
            const cards = items.map((it, i) => `
                <div class="session-card">
                    <div style="display:flex;justify-content:space-between;gap:10px">
                        <div><span class="pill pill-primary">${LMS.escapeHtml(it.course_title)}</span> <span class="pill">${LMS.toPersianDigits(it.points)} نمره</span> ${Number(it.is_bonus) ? '<span class="pill pill-warning">تشویقی</span>' : ''}</div>
                        ${isAdminLike ? `<button type="button" class="btn btn-danger btn-sm btn-del-qb" data-id="${it.id}">حذف</button>` : ''}
                    </div>
                    <div style="font-weight:700;margin-top:8px">${LMS.toPersianDigits(i + 1)}. ${LMS.escapeHtml(it.question_text)}</div>
                </div>
            `).join('') || '<div style="color:var(--slate-600)">بانک سوالات خالی است.</div>';
            $('#panel-content').html(`<div class="card"><div class="card-title"><span>مجموعه سوالات</span><a href="print_view.php" target="_blank" class="btn btn-outline btn-sm">خروجی چاپی / PDF</a></div>${cards}</div>`);
        });
    }

    $(document).on('click', '.btn-del-qb', function () {
        LMS.apiPost('question_bank_delete', { id: $(this).data('id') }).done(res => { if (res.ok) { LMS.toast(res.message, 'success'); renderQuestionBankTab(); } });
    });

    function renderSurveysTab() {
        $('#panel-page-title').text('نظرسنجی‌های آموزشی');
        LMS.apiGet('surveys_list').done(res => {
            if (!res.ok) return;
            const surveys = res.data.surveys || [];
            if (res.data.mode === 'staff') {
                const rows = surveys.map(s => `<tr><td><strong>${LMS.escapeHtml(s.title)}</strong></td><td>${LMS.toPersianDigits(s.respondents_count || 0)} شرکت‌کننده</td><td><button type="button" class="btn btn-outline btn-sm btn-survey-res" data-id="${s.id}">مشاهده نتایج</button></td></tr>`).join('') || '<tr><td colspan="3">نظرسنجی ثبت نشده است.</td></tr>';
                $('#panel-content').html(`
                    <div class="card"><h3 class="card-title">ایجاد نظرسنجی جدید</h3>
                        <form id="survey-create-form">
                            <div class="grid-2"><div class="form-group"><label>عنوان</label><input type="text" name="title" class="input" required></div><div class="form-group"><label>مخاطب</label><select name="audience" class="select"><option value="students">دانش‌پژوهان</option><option value="instructors">اساتید</option><option value="both">هر دو</option></select></div></div>
                            <div class="form-group"><label>متن سوال اول</label><input type="text" name="q1" class="input" required placeholder="نظر خود را بنویسید..."></div>
                            <button type="submit" class="btn btn-primary">ثبت نظرسنجی</button>
                        </form>
                    </div>
                    <div class="card"><h3 class="card-title">لیست نظرسنجی‌ها</h3><table class="table"><thead><tr><th>عنوان</th><th>پاسخ‌ها</th><th>نتایج</th></tr></thead><tbody>${rows}</tbody></table></div>
                `);
            } else {
                const html = surveys.map(s => `
                    <div class="card">
                        <h3 class="card-title"><span>${LMS.escapeHtml(s.title)}</span>${Number(s.user_answered) ? '<span class="pill pill-success">ثبت شده</span>' : ''}</h3>
                        <form class="survey-answer-form" data-survey-id="${s.id}">
                            ${(s.questions || []).map(q => `<div class="form-group"><label>${LMS.escapeHtml(q.question_text)}</label><input type="text" class="input survey-ans-input" data-qid="${q.id}" required></div>`).join('')}
                            <button type="submit" class="btn btn-primary btn-sm">ثبت نظر</button>
                        </form>
                    </div>
                `).join('') || '<div class="card">نظرسنجی فعالی وجود ندارد.</div>';
                $('#panel-content').html(html);
            }
        });
    }

    $(document).on('submit', '#survey-create-form', function (e) {
        e.preventDefault();
        const fd = Object.fromEntries(new FormData(this).entries());
        LMS.apiPost('survey_save', { title: fd.title, audience: fd.audience, questions: [{ question_text: fd.q1, question_type: 'text' }] }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderSurveysTab(); }
        });
    });

    $(document).on('submit', '.survey-answer-form', function (e) {
        e.preventDefault();
        const answers = {};
        $(this).find('.survey-ans-input').each(function () { answers[$(this).data('qid')] = $(this).val(); });
        LMS.apiPost('survey_submit', { survey_id: $(this).data('survey-id'), answers }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderSurveysTab(); }
        });
    });

    $(document).on('click', '.btn-survey-res', function () {
        LMS.apiGet('survey_results', { survey_id: $(this).data('id') }).done(res => {
            if (!res.ok) return;
            const html = (res.data.questions || []).map(q => `<div class="card"><strong>${LMS.escapeHtml(q.question_text)}</strong><ul>${(q.responses || []).map(r => `<li><strong>${LMS.escapeHtml(r.full_name)}:</strong> ${LMS.escapeHtml(r.answer_text)}</li>`).join('') || '<li>پاسخی نیست.</li>'}</ul></div>`).join('');
            LMS.openModal('نتایج نظرسنجی', html);
        });
    });

    function renderBroadcastTab() {
        $('#panel-page-title').text('ارسال اطلاعیه گروهی');
        LMS.apiGet('courses_list').done(cRes => {
            const courses = cRes.data.courses || [];
            $('#panel-content').html(`
                <div class="card" style="max-width:640px">
                    <h3 class="card-title">ارسال پیام به کاربران</h3>
                    <form id="broadcast-form">
                        <div class="grid-2">
                            <div class="form-group"><label>مخاطبان</label><select name="audience" class="select"><option value="students">دانش‌پژوهان</option><option value="instructors">اساتید</option><option value="both">هر دو</option></select></div>
                            <div class="form-group"><label>محدود به دوره (اختیاری)</label><select name="course_id" class="select"><option value="">همه</option>${courses.map(c => `<option value="${c.id}">${LMS.escapeHtml(c.title)}</option>`).join('')}</select></div>
                        </div>
                        <div class="form-group"><label>عنوان اطلاعیه</label><input type="text" name="title" class="input" required></div>
                        <div class="form-group"><label>متن پیام</label><textarea name="message" class="textarea" rows="4" required></textarea></div>
                        <button type="submit" class="btn btn-primary">ارسال اطلاعیه</button>
                    </form>
                </div>
            `);
        });
    }

    $(document).on('submit', '#broadcast-form', function (e) {
        e.preventDefault();
        LMS.apiPost('broadcast_send', Object.fromEntries(new FormData(this).entries())).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); this.reset(); }
        });
    });

    // ==================== ۹. حساب کاربری، سبک نمایش و چیدمان پیشخوان ====================
    function renderProfileTab() {
        $('#panel-page-title').text('حساب کاربری، ظاهر و چیدمان پیشخوان');
        LMS.apiGet('profile_get').done(res => {
            if (!res.ok) return;
            const u = res.data.user || {};

            let dashPrefs = [{ id: 'stats', visible: true }, { id: 'classes', visible: true }];
            try {
                const parsed = u.dashboard_prefs ? JSON.parse(u.dashboard_prefs) : null;
                if (Array.isArray(parsed) && parsed.length > 0) dashPrefs = parsed;
            } catch (e) {}
            const widgetLabels = { stats: 'کارت‌های آمار و خلاصه وضعیت', classes: 'فهرست دوره‌ها و درس‌های من' };

            const dashRows = dashPrefs.map((w, idx) => `
                <div class="dash-pref-row" data-wid="${LMS.escapeHtml(w.id)}" style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;border:1px solid var(--border);border-radius:10px;margin-bottom:8px;background:#fff">
                    <label style="display:flex;align-items:center;gap:8px;margin:0;cursor:pointer">
                        <input type="checkbox" class="dash-wid-vis" ${w.visible !== false ? 'checked' : ''}>
                        <strong>${LMS.escapeHtml(widgetLabels[w.id] || w.id)}</strong>
                    </label>
                    <div style="display:flex;gap:6px">
                        <button type="button" class="btn btn-outline btn-sm js-wid-move" data-dir="-1" title="بالا">▲</button>
                        <button type="button" class="btn btn-outline btn-sm js-wid-move" data-dir="1" title="پایین">▼</button>
                    </div>
                </div>
            `).join('');

            $('#panel-content').html(`
                <form id="profile-form">
                    <div class="card">
                        <h3 class="card-title">سبک نمایش رابط کاربری</h3>
                        <div style="display:flex;gap:18px;flex-wrap:wrap;padding:12px 14px;border-radius:12px;background:var(--primary-soft);border:1px solid var(--border)">
                            <strong>حالت نمایش کارت‌ها:</strong>
                            <label style="cursor:pointer"><input type="radio" name="ui_mode" value="simple" ${(u.ui_mode || 'simple') === 'simple' ? 'checked' : ''}> حالت ساده و کلاسیک</label>
                            <label style="cursor:pointer"><input type="radio" name="ui_mode" value="modern" ${(u.ui_mode || '') === 'modern' ? 'checked' : ''}> حالت مدرن (شیشه‌ای روی تصویر پس‌زمینه)</label>
                        </div>
                    </div>

                    <div class="card">
                        <h3 class="card-title">چیدمان و ترتیب بخش‌های پیشخوان</h3>
                        <div id="dash-prefs-container">${dashRows}</div>
                    </div>

                    <div class="card">
                        <h3 class="card-title">اطلاعات حساب کاربری و تصویر</h3>
                        <div class="form-group">
                            <label>عکس پروفایل</label>
                            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                                <input type="file" id="profile-avatar-file" accept="image/*" class="input" style="max-width:280px">
                                <img id="profile-avatar-preview" src="${LMS.escapeHtml(u.avatar_path || '')}" style="width:58px;height:58px;border-radius:14px;object-fit:cover;${u.avatar_path ? '' : 'display:none'}">
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group"><label>نام و نام خانوادگی</label><input type="text" name="full_name" class="input" value="${LMS.escapeHtml(u.full_name)}" required></div>
                            <div class="form-group"><label>نام کاربری (یکتا، فقط انگلیسی و عدد)</label><input type="text" name="username" class="input js-username-input" dir="ltr" lang="en" pattern="[a-zA-Z0-9_.\-]{4,32}" value="${LMS.escapeHtml(u.username || '')}" required><small class="username-hint" style="display:none;color:var(--danger);font-size:0.78rem;margin-top:4px">فقط حروف انگلیسی و اعداد مجاز است.</small></div>
                        </div>
                        <div class="grid-3">
                            <div class="form-group"><label>جنسیت <small style="color:var(--slate-400)">(غیرقابل تغییر پس از ثبت)</small></label>${u.gender
                                ? `<div class="gender-locked-box"><span>${genderLabels[u.gender] || u.gender}</span><span class="pill" style="font-size:0.72rem">قفل‌شده</span></div>`
                                : `<select name="gender" class="select"><option value="">انتخاب کنید...</option><option value="male">مرد</option><option value="female">زن</option></select>`
                            }</div>
                            <div class="form-group"><label>شماره همراه</label><input type="text" name="phone" class="input" dir="ltr" value="${LMS.escapeHtml(u.phone || '')}"></div>
                            <div class="form-group"><label>ایمیل</label><input type="email" name="email" class="input" dir="ltr" value="${LMS.escapeHtml(u.email || '')}"></div>
                        </div>
                        <div class="form-group"><label>رمز عبور جدید (در صورت تغییر)</label><div class="password-wrap"><input type="password" id="prof-pwd" name="new_password" class="input" minlength="6"><button type="button" class="password-toggle" data-target="#prof-pwd">👁</button></div></div>
                        ${isAdminLike ? `<div class="form-group"><label><input type="checkbox" name="also_teacher" value="1" ${Number(u.also_teacher || 0) ? 'checked' : ''}> نمایش حساب من در بخش «اساتید» به عنوان مدرس</label></div>` : ''}
                        <div class="form-group"><label>درباره من / سوابق علمی (در پروفایل اساتید نیز نمایش داده می‌شود)</label><textarea name="bio" class="textarea" rows="3">${LMS.escapeHtml(u.bio || '')}</textarea></div>
                        <button type="submit" class="btn btn-primary">ذخیره پروفایل و تنظیمات ظاهر</button>
                    </div>
                </form>
            `);
            bindImageUploader('#profile-avatar-file', null, '#profile-avatar-preview', 'avatar', 'profile_upload_avatar');
        });
    }

    $(document).on('click', '.js-wid-move', function () {
        const dir = Number($(this).data('dir'));
        const $row = $(this).closest('.dash-pref-row');
        if (dir < 0 && $row.prev('.dash-pref-row').length) {
            $row.insertBefore($row.prev('.dash-pref-row'));
        } else if (dir > 0 && $row.next('.dash-pref-row').length) {
            $row.insertAfter($row.next('.dash-pref-row'));
        }
    });

    $(document).on('submit', '#profile-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.also_teacher = $(this).find('[name="also_teacher"]').is(':checked') ? 1 : 0;
        const prefs = [];
        $('#dash-prefs-container .dash-pref-row').each(function () {
            prefs.push({
                id: $(this).data('wid'),
                visible: $(this).find('.dash-wid-vis').is(':checked')
            });
        });
        data.dashboard_prefs = prefs;
        LMS.apiPost('profile_save', data).done(res => {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                if (res.data.ui_mode === 'modern') $('body').addClass('ui-modern');
                else $('body').removeClass('ui-modern');
            }
        });
    });

    // ==================== ۱۰. تنظیمات جامع سامانه (تب‌بندی‌شده)، سهمیه فضا، بستن نقش‌ها، پیامک و پشتیبان ====================
    function bindSystemAssetUpload(inputSel, assetKey, previewSel, hiddenSel) {
        $(document).off('change', inputSel).on('change', inputSel, function () {
            const file = this.files && this.files[0];
            if (!file) return;
            const fd = new FormData();
            fd.append('image_file', file);
            fd.append('asset_key', assetKey);
            LMS.toast('در حال بارگذاری تصویر سیستم...', 'info');
            LMS.apiUpload('upload_system_asset', fd).done(res => {
                if (res.ok && res.data.url) {
                    if (hiddenSel) $(hiddenSel).val(res.data.url);
                    if (previewSel) $(previewSel).attr('src', res.data.url).show();
                    LMS.toast(res.message, 'success');
                }
            });
        });
    }

    function renderSettingsTab(activeSubTab = 'sys') {
        $('#panel-page-title').text('تنظیمات جامع سامانه، لوگو، سهمیه، دسترسی و پشتیبان');
        $.when(LMS.apiGet('settings_get'), LMS.apiGet('storage_stats'), LMS.apiGet('backup_live_stats')).done((sRes, stRes, bRes) => {
            if (!sRes[0].ok) return;
            const s = sRes[0].data.settings || {};
            const st = (stRes[0] && stRes[0].ok) ? stRes[0].data.storage : { used_mb: 0, quota_mb: 2048, percent: 0, file_count: 0 };
            const liveB = (bRes[0] && bRes[0].ok) ? (bRes[0].data.live || {}) : {};
            const liveSections = Array.isArray(liveB.sections) ? liveB.sections : [];

            const liveScopeHtml = liveSections.map(sc => `
                <label style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 10px;border:1px solid var(--border);border-radius:10px;background:#fff;margin-bottom:6px;font-size:0.84rem">
                    <span style="min-width:0;flex:1"><input type="checkbox" class="bk-export-scope" value="${LMS.escapeHtml(sc.scope)}" checked> ${LMS.escapeHtml(sc.label)}</span>
                    <span class="pill pill-primary" style="white-space:nowrap;flex-shrink:0">${LMS.toPersianDigits(sc.rows_count || 0)} ردیف</span>
                </label>
            `).join('');

            const defaultFooterLinks = [
                { col: 1, label: 'صفحه اصلی', url: 'index.php', new_tab: false },
                { col: 1, label: 'دوره‌ها و دروس', url: 'index.php#courses-section', new_tab: false },
                { col: 1, label: 'اساتید', url: 'index.php#teachers-section', new_tab: false },
                { col: 1, label: 'پژوهش و مقالات', url: 'posts.php', new_tab: false },
                { col: 2, label: 'دوره‌های چندترمی و سرفصل‌ها', url: '', new_tab: false },
                { col: 2, label: 'دروس آنلاین زنده و آفلاین صوتی', url: '', new_tab: false },
                { col: 2, label: 'آزمون‌های ارزیابی مرحله‌ای', url: '', new_tab: false },
                { col: 2, label: 'کارنامه و گواهینامه‌های پایان دوره', url: '', new_tab: false },
                { col: 3, label: 'ورود اعضا و بازیابی رمز', url: 'login.php', new_tab: false },
                { col: 3, label: 'پنل آموزشی و پشتیبانی', url: 'panel.php', new_tab: false },
                { col: 3, label: 'نقشه سایت (Sitemap)', url: 'sitemap.php', new_tab: false }
            ];
            let parsedFooterLinks = defaultFooterLinks;
            try {
                const fl = s.footer_links_json ? JSON.parse(s.footer_links_json) : null;
                if (Array.isArray(fl)) parsedFooterLinks = fl;
            } catch (e) {}
            let parsedSocialLinks = [];
            try {
                const sl = s.footer_social_links_json ? JSON.parse(s.footer_social_links_json) : null;
                if (Array.isArray(sl)) parsedSocialLinks = sl;
            } catch (e) {}

            function renderFooterLinkRowHtml(item) {
                const col = Number(item.col || 1);
                return `
                    <div class="footer-editor-row js-ft-link-row">
                        <select class="select js-ft-col">
                            <option value="1" ${col === 1 ? 'selected' : ''}>ستون ۱</option>
                            <option value="2" ${col === 2 ? 'selected' : ''}>ستون ۲</option>
                            <option value="3" ${col === 3 ? 'selected' : ''}>ستون ۳</option>
                        </select>
                        <input type="text" class="input js-ft-label" placeholder="عنوان لینک یا متن" value="${LMS.escapeHtml(item.label || '')}">
                        <input type="text" class="input js-ft-url" dir="ltr" placeholder="مسیر نسبی (مثلاً posts.php) یا خالی" value="${LMS.escapeHtml(item.url || '')}">
                        <label style="white-space:nowrap;font-size:0.78rem;display:flex;gap:4px;align-items:center"><input type="checkbox" class="js-ft-newtab" ${item.new_tab ? 'checked' : ''}> تب جدید</label>
                        <button type="button" class="btn btn-danger btn-sm js-ft-remove-row">&times;</button>
                    </div>
                `;
            }
            function renderFooterSocialRowHtml(item) {
                return `
                    <div class="footer-social-row js-ft-social-row">
                        <input type="text" class="input js-sc-label" placeholder="عنوان (مثلاً ایتا، تلگرام)" value="${LMS.escapeHtml(item.label || '')}">
                        <input type="text" class="input js-sc-url" dir="ltr" placeholder="مسیر نسبی (مثلاً course.php?slug=...) یا https://..." value="${LMS.escapeHtml(item.url || '')}">
                        <button type="button" class="btn btn-danger btn-sm js-ft-remove-row">&times;</button>
                    </div>
                `;
            }
            window._renderFooterLinkRowHtml = renderFooterLinkRowHtml;
            window._renderFooterSocialRowHtml = renderFooterSocialRowHtml;

            const footerLinkRowsHtml = parsedFooterLinks.map(renderFooterLinkRowHtml).join('');
            const footerSocialRowsHtml = parsedSocialLinks.map(renderFooterSocialRowHtml).join('');

            const tabs = [
                { id: 'sys', label: '🌐 سامانه و لوگو/پس‌زمینه' },
                { id: 'footer', label: '🦶 تنظیمات فوتر و اینماد' },
                { id: 'files', label: '💾 فایل‌ها و سهمیه فضا' },
                { id: 'lock', label: '🔒 بستن دسترسی و امنیت' },
                { id: 'comms', label: '📡 کلاس آنلاین و پیامک' },
                { id: 'academic', label: '🎓 سئو و بانک سوالات' },
                { id: 'backup', label: '📦 بایگانی و بازگردانی <span dir="ltr">.rahyad</span>' }
            ];

            const tabsNav = tabs.map(t =>
                `<button type="button" class="settings-subtab ${activeSubTab === t.id ? 'active' : ''}" data-st="${t.id}">${t.label}</button>`
            ).join('');

            $('#panel-content').html(`
                <div class="card">
                    <div class="settings-subtabs">${tabsNav}</div>
                    <form id="settings-form">
                        <div class="settings-pane" data-pane="sys" style="display:${activeSubTab === 'sys' ? 'block' : 'none'}">
                            <div class="grid-2">
                                <div class="form-group">
                                    <label style="display:flex;justify-content:space-between"><span>نام سایت / آموزشگاه (یک خط در صفحه اول)</span><span class="char-counter js-set-counter" data-for="set-site-title" data-max="${siteLimits.title}"></span></label>
                                    <input type="text" id="set-site-title" name="site_title" maxlength="${siteLimits.title}" class="input" value="${LMS.escapeHtml(s.site_title || '')}" required>
                                </div>
                                <div class="form-group">
                                    <label style="display:flex;justify-content:space-between"><span>شعار سامانه (نمایش در هدر و صفحه اصلی)</span><span class="char-counter js-set-counter" data-for="set-site-subtitle" data-max="${siteLimits.subtitle}"></span></label>
                                    <input type="text" id="set-site-subtitle" name="site_subtitle" maxlength="${siteLimits.subtitle}" class="input" value="${LMS.escapeHtml(s.site_subtitle || '')}">
                                </div>
                            </div>
                            <div class="form-group">
                                <label>آدرس دامنه وب‌سایت (Domain)</label>
                                <input type="text" name="site_domain" class="input" dir="ltr" value="${LMS.escapeHtml(s.site_domain || '')}" placeholder="example.ir">
                                <small style="color:var(--slate-400);font-size:0.78rem">لینک‌های داخلی به صورت نسبی (لوکال) کار می‌کنند؛ این دامنه برای نقشه سایت، سئو و نام‌گذاری فایل پشتیبان (.rahyad) استفاده می‌شود.</small>
                            </div>
                            <div class="grid-3">
                                <div class="form-group" style="padding:12px;border:1px solid var(--border);border-radius:12px">
                                    <label>لوگوی سامانه</label>
                                    <input type="hidden" name="site_logo" id="set-site-logo" value="${LMS.escapeHtml(s.site_logo || '')}">
                                    <input type="file" id="up-site-logo" accept="image/*" class="input">
                                    <img id="prev-site-logo" src="${LMS.escapeHtml(s.site_logo || '')}" style="margin-top:8px;max-height:54px;border-radius:8px;${s.site_logo ? '' : 'display:none'}">
                                </div>
                                <div class="form-group" style="padding:12px;border:1px solid var(--border);border-radius:12px">
                                    <label>پس‌زمینه صفحه ورود (تمام‌صفحه)</label>
                                    <input type="hidden" name="login_bg" id="set-login-bg" value="${LMS.escapeHtml(s.login_bg || '')}">
                                    <input type="file" id="up-login-bg" accept="image/*" class="input">
                                    <img id="prev-login-bg" src="${LMS.escapeHtml(s.login_bg || '')}" style="margin-top:8px;max-height:54px;border-radius:8px;${s.login_bg ? '' : 'display:none'}">
                                </div>
                                <div class="form-group" style="padding:12px;border:1px solid var(--border);border-radius:12px">
                                    <label>تصویر پس‌زمینه سایت و پنل</label>
                                    <input type="hidden" name="site_bg" id="set-site-bg" value="${LMS.escapeHtml(s.site_bg || '')}">
                                    <input type="file" id="up-site-bg" accept="image/*" class="input">
                                    <img id="prev-site-bg" src="${LMS.escapeHtml(s.site_bg || '')}" style="margin-top:8px;max-height:54px;border-radius:8px;${s.site_bg ? '' : 'display:none'}">
                                </div>
                            </div>
                        </div>

                        <div class="settings-pane" data-pane="footer" style="display:${activeSubTab === 'footer' ? 'block' : 'none'}">
                            <div class="form-group">
                                <label><input type="checkbox" id="set-footer-newsletter" ${(s.footer_show_newsletter ?? '1') !== '0' ? 'checked' : ''}> نمایش نوار خبرنامه علمی در بالای فوتر</label>
                            </div>
                            <div class="grid-2">
                                <div class="form-group"><label>توضیحات معرفی در ستون اول فوتر (اختیاری)</label><textarea name="footer_about_text" class="textarea" rows="2" placeholder="اگر خالی باشد توضیحات سایت نمایش داده می‌شود">${LMS.escapeHtml(s.footer_about_text || '')}</textarea></div>
                                <div class="form-group"><label>متن کپی‌رایت سفارشی نوار پایین (اختیاری)</label><input type="text" name="footer_copyright_text" class="input" value="${LMS.escapeHtml(s.footer_copyright_text || '')}" placeholder="حق استفاده و نشر محفوظ است."></div>
                            </div>
                            <div class="grid-3">
                                <div class="form-group"><label>تلفن تماس فوتر</label><input type="text" name="footer_phone" class="input" dir="ltr" value="${LMS.escapeHtml(s.footer_phone || '')}" placeholder="021-..."></div>
                                <div class="form-group"><label>ایمیل فوتر</label><input type="text" name="footer_email" class="input" dir="ltr" value="${LMS.escapeHtml(s.footer_email || '')}" placeholder="info@example.ir"></div>
                                <div class="form-group"><label>نشانی پستی فوتر</label><input type="text" name="footer_address" class="input" value="${LMS.escapeHtml(s.footer_address || '')}" placeholder="شهر، خیابان..."></div>
                            </div>
                            <hr style="border:none;border-top:1px solid var(--border);margin:14px 0">
                            <h4 style="margin:0 0 10px;color:var(--primary)">عنوان ستون‌های لینک فوتر</h4>
                            <div class="grid-3">
                                <div class="form-group"><label>عنوان ستون ۱</label><input type="text" name="footer_col1_title" class="input" value="${LMS.escapeHtml(s.footer_col1_title || 'دسترسی سریع')}"></div>
                                <div class="form-group"><label>عنوان ستون ۲</label><input type="text" name="footer_col2_title" class="input" value="${LMS.escapeHtml(s.footer_col2_title || 'نظام آموزشی')}"></div>
                                <div class="form-group"><label>عنوان ستون ۳</label><input type="text" name="footer_col3_title" class="input" value="${LMS.escapeHtml(s.footer_col3_title || 'ورود و پشتیبانی')}"></div>
                            </div>
                            <div style="display:flex;justify-content:space-between;align-items:center;margin:8px 0">
                                <strong style="color:var(--primary)">مدیریت لینک‌های فوتر (حذف و اضافه)</strong>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-add-footer-link">+ افزودن لینک</button>
                            </div>
                            <div id="footer-links-editor">${footerLinkRowsHtml}</div>
                            <hr style="border:none;border-top:1px solid var(--border);margin:14px 0">
                            <div style="display:flex;justify-content:space-between;align-items:center;margin:8px 0">
                                <strong style="color:var(--primary)">لینک شبکه‌های اجتماعی / پیام‌رسان‌ها</strong>
                                <button type="button" class="btn btn-outline btn-sm" id="btn-add-footer-social">+ افزودن شبکه</button>
                            </div>
                            <div id="footer-socials-editor">${footerSocialRowsHtml}</div>
                            <hr style="border:none;border-top:1px solid var(--border);margin:14px 0">
                            <div class="form-group">
                                <label>کد نماد اعتماد الکترونیکی (اینماد / ساماندهی)</label>
                                <textarea name="footer_enamad_html" class="textarea" dir="ltr" rows="4" placeholder="<a target='_blank' href='https://trustseal.enamad.ir/?id=...'><img src='https://trustseal.enamad.ir/logo.aspx?id=...' alt='اینماد'></a>">${LMS.escapeHtml(s.footer_enamad_html || '')}</textarea>
                                <small style="color:var(--slate-400);font-size:0.78rem">تگ‌های مجاز: &lt;a&gt; و &lt;img&gt; و &lt;span&gt; و &lt;div&gt;. اسکریپت‌ها و رویدادهای مخرب به صورت خودکار برای امنیت حذف می‌شوند.</small>
                            </div>
                        </div>

                        <div class="settings-pane" data-pane="files" style="display:${activeSubTab === 'files' ? 'block' : 'none'}">
                            <div style="padding:16px;border-radius:14px;background:var(--primary-soft);border:1px solid var(--border);margin-bottom:16px">
                                <div style="display:flex;justify-content:space-between;align-items:center;font-weight:700">
                                    <span>فضای مصرفی فعلی روی سرور (${LMS.toPersianDigits(st.file_count)} فایل)</span>
                                    <span>${LMS.toPersianDigits(st.used_mb)} مگابایت از ${LMS.toPersianDigits(st.quota_mb)} مگابایت (${LMS.toPersianDigits(st.percent)}٪)</span>
                                </div>
                                <div class="quota-bar-wrap"><div class="quota-bar-fill" style="width:${st.percent}%"></div></div>
                            </div>
                            <div class="grid-3">
                                <div class="form-group"><label>حداکثر حجم تصویر/فایل (کیلوبایت)</label><input type="number" name="max_file_kb" class="input" value="${LMS.escapeHtml(s.max_file_kb || '5120')}" min="128"></div>
                                <div class="form-group"><label>حداکثر حجم صوت درس (مگابایت)</label><input type="number" name="max_audio_mb" class="input" value="${LMS.escapeHtml(s.max_audio_mb || '100')}" min="5"></div>
                                <div class="form-group"><label>سهمیه کل فضای سامانه (مگابایت)</label><input type="number" name="quota_mb" class="input" value="${LMS.escapeHtml(s.quota_mb || '2048')}" min="100"></div>
                            </div>
                        </div>

                        <div class="settings-pane" data-pane="lock" style="display:${activeSubTab === 'lock' ? 'block' : 'none'}">
                            <div style="padding:14px;border-radius:12px;background:var(--warning-bg);color:var(--warning);margin-bottom:14px;font-size:0.86rem">
                                با فعال کردن گزینه‌های زیر، ورود نقش انتخاب‌شده موقتاً متوقف می‌شود. حساب <strong>مدیریت کل</strong> هرگز قفل نمی‌شود.
                            </div>
                            <div style="display:flex;gap:22px;flex-wrap:wrap;margin-bottom:14px">
                                <label><input type="checkbox" id="set-lock-stud" ${(s.lock_students ?? '0') === '1' ? 'checked' : ''}> بستن موقت ورود برای دانش‌پژوهان</label>
                                <label><input type="checkbox" id="set-lock-inst" ${(s.lock_instructors ?? '0') === '1' ? 'checked' : ''}> بستن موقت ورود برای اساتید</label>
                            </div>
                            <div class="form-group"><label>پیام نمایشی هنگام بسته‌بودن دسترسی</label><input type="text" name="lock_msg" class="input" value="${LMS.escapeHtml(s.lock_msg || 'دسترسی ورود برای این نقش موقتاً توسط مدیریت محدود شده است.')}"></div>
                        </div>

                        <div class="settings-pane" data-pane="comms" style="display:${activeSubTab === 'comms' ? 'block' : 'none'}">
                            <h4 style="margin-top:0;color:var(--primary)">تنظیمات سرویس کلاس آنلاین</h4>
                            <div class="form-group"><label>آدرس پایه API کلاس آنلاین</label><input type="url" name="alocom_base_url" class="input" value="${LMS.escapeHtml(s.alocom_base_url || 'https://panel.alocom.co/api/v2/')}"></div>
                            <div class="grid-2">
                                <div class="form-group"><label>کلید API (X-API-KEY)</label><input type="text" name="alocom_api_key" class="input" value="${LMS.escapeHtml(s.alocom_api_key || '')}"></div>
                                <div class="form-group"><label>توکن دسترسی (Bearer)</label><input type="text" name="alocom_access_token" class="input" value="${LMS.escapeHtml(s.alocom_access_token || '')}"></div>
                            </div>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-test-online" style="margin-bottom:16px">تست اتصال سرویس کلاس آنلاین</button>
                            <hr style="border:none;border-top:1px solid var(--border);margin:14px 0">
                            <h4 style="color:var(--primary)">پیکربندی درگاه پیامک (SMS)</h4>
                            <div class="grid-2">
                                <div class="form-group"><label>آدرس وب‌سرویس پیامک</label><input type="text" name="sms_gateway_url" class="input" value="${LMS.escapeHtml(s.sms_gateway_url || '')}" placeholder="https://api.sms.example.com/send"></div>
                                <div class="form-group"><label>شماره خط ارسال‌کننده</label><input type="text" name="sms_sender" class="input" value="${LMS.escapeHtml(s.sms_sender || '')}" placeholder="3000..."></div>
                            </div>
                            <div class="grid-2">
                                <div class="form-group"><label>نام کاربری پنل پیامک</label><input type="text" name="sms_username" class="input" value="${LMS.escapeHtml(s.sms_username || '')}"></div>
                                <div class="form-group"><label>رمز عبور / کلید پنل پیامک</label><input type="password" name="sms_password" class="input" value="${LMS.escapeHtml(s.sms_password || '')}"></div>
                            </div>
                        </div>

                        <div class="settings-pane" data-pane="academic" style="display:${activeSubTab === 'academic' ? 'block' : 'none'}">
                            <div class="grid-2">
                                <div class="form-group"><label style="display:flex;justify-content:space-between"><span>توضیحات سایت / سئو</span><span class="char-counter js-set-counter" data-for="set-site-desc" data-max="${siteLimits.desc}"></span></label><input type="text" id="set-site-desc" name="site_description" maxlength="${siteLimits.desc}" class="input" value="${LMS.escapeHtml(s.site_description || '')}"></div>
                                <div class="form-group"><label>کلمات کلیدی سئو</label><input type="text" name="site_keywords" class="input" value="${LMS.escapeHtml(s.site_keywords || '')}"></div>
                            </div>
                            <div class="grid-3">
                                <div class="form-group"><label>نمره قبولی پیش‌فرض آزمون (٪)</label><input type="number" name="default_pass_score" class="input" value="${LMS.escapeHtml(s.default_pass_score || '60')}" min="1" max="100"></div>
                                <div class="form-group"><label>نرخ پایه هر جلسه استاد (تومان)</label><input type="number" name="teacher_rate_per_session" class="input" value="${LMS.escapeHtml(s.teacher_rate_per_session || '0')}" min="0"></div>
                                <div class="form-group"><label>پاداش پایه هر جلسه (تومان)</label><input type="number" name="teacher_bonus_per_session" class="input" value="${LMS.escapeHtml(s.teacher_bonus_per_session || '0')}" min="0"></div>
                            </div>
                            <div class="form-group" style="display:flex;gap:20px;flex-wrap:wrap">
                                <label><input type="checkbox" id="set-qb-inst" ${(s.question_bank_visible_instructors ?? '1') === '1' ? 'checked' : ''}> نمایش بانک سوالات برای اساتید</label>
                                <label><input type="checkbox" id="set-qb-stud" ${(s.question_bank_visible_students ?? '1') === '1' ? 'checked' : ''}> نمایش بانک سوالات برای دانش‌پژوهان</label>
                            </div>
                        </div>

                        <div class="settings-pane" data-pane="backup" style="display:${activeSubTab === 'backup' ? 'block' : 'none'}"></div>

                        <div id="settings-save-bar" style="margin-top:18px;padding-top:14px;border-top:1px solid var(--border);display:${activeSubTab === 'backup' ? 'none' : 'flex'};gap:10px">
                            <button type="submit" class="btn btn-primary">ذخیره تمام تنظیمات</button>
                        </div>
                    </form>

                    <div id="settings-backup-box" style="display:${activeSubTab === 'backup' ? 'block' : 'none'}">
                        <div style="padding:12px 14px;border-radius:12px;background:#f0f9ff;border:1px solid #bae6fd;color:#0c4a6e;font-size:0.83rem;margin-bottom:14px">
                            <strong>قواعد پشتیبان‌گیری نسخه ۰.۸.۰.۰ (<span dir="ltr">.rahyad</span>):</strong>
                            در فایل پشتیبان تنها داده‌های پایگاه داده (دوره‌ها، کاربران، مطالب و ...) ذخیره می‌شود؛ <strong>نام سایت و توضیحات در فایل ذخیره یا بازنویسی نمی‌شوند.</strong>
                            هنگام بارگذاری، <strong>هیچ مطلبی حذف نمی‌شود</strong> و فقط موارد غیرتکراری افزوده می‌شوند. اطلاعات مدیر اصلی تغییر نمی‌کند و هر حساب مدیریتی موجود در فایل صرفاً به عنوان <strong>مدیر فرعی</strong> اضافه می‌گردد.
                            <div style="margin-top:4px;font-size:0.78rem;direction:ltr;text-align:right">Backup(domain) – date – time – version - PassOff/On.rahyad</div>
                        </div>
                        <div class="grid-2" style="margin-bottom:18px;align-items:start">
                            <div style="padding:16px;border:1px solid var(--border);border-radius:14px;background:var(--primary-soft)">
                                <strong>دریافت نسخه پشتیبان جزئی یا کامل (<span dir="ltr">.rahyad</span>)</strong>
                                <p style="color:var(--slate-600);font-size:0.84rem;margin:6px 0 10px">آمار فعلی پایگاه داده (بدون تنظیمات سایت): <strong>${LMS.toPersianDigits(liveB.total_rows || 0)}</strong> رکورد در <strong>${LMS.toPersianDigits(liveB.tables_count || 0)}</strong> جدول</p>
                                <div id="bk-export-scopes-list" style="margin-bottom:10px">${liveScopeHtml}</div>
                                <div class="form-group">
                                    <label style="font-size:0.82rem">رمزگذاری فایل پشتیبان (اختیاری — PassOn / PassOff)</label>
                                    <input type="password" id="bk-export-password" class="input" placeholder="خالی بگذارید = بدون رمز (PassOff)">
                                </div>
                                <div style="display:flex;gap:8px;flex-wrap:wrap">
                                    <button type="button" id="btn-download-selective-rahyad" class="btn btn-primary btn-sm">دانلود پشتیبان انتخابی (<span dir="ltr">.rahyad</span>)</button>
                                    <button type="button" id="btn-download-full-rahyad" class="btn btn-outline btn-sm">دانلود کامل (<span dir="ltr">.rahyad</span>)</button>
                                </div>
                            </div>
                            <form id="backup-restore-form" enctype="multipart/form-data" style="padding:16px;border:1px solid var(--border);border-radius:14px;background:#fff">
                                <strong>بررسی جزئیات و بارگذاری افزایشی فایل <span dir="ltr">.rahyad</span></strong>
                                <p style="color:var(--slate-600);font-size:0.84rem;margin:6px 0 10px">هیچ داده‌ای از سایت حذف نمی‌شود؛ فقط رکوردهای جدید و غیرتکراری اضافه می‌گردند.</p>
                                <div class="form-group" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                                    <input type="file" name="backup_file" id="bk-restore-file" accept=".rahyad" class="input" style="flex:1" required>
                                    <button type="button" id="btn-inspect-rahyad" class="btn btn-outline btn-sm">مشاهده جزئیات فایل</button>
                                </div>
                                <div class="form-group">
                                    <input type="password" name="backup_password" id="bk-restore-password" class="input" placeholder="رمز فایل پشتیبان (فقط اگر فایل PassOn است)">
                                </div>
                                <div id="bk-inspect-preview" style="margin-bottom:10px"></div>
                                <div class="form-group"><input type="password" name="admin_password" class="input" placeholder="رمز عبور مدیر کل اصلی جهت تایید نهایی" required></div>
                                <button type="submit" class="btn btn-accent btn-sm">افزودن داده‌های غیرتکراری به سامانه</button>
                            </form>
                        </div>

                        <div style="padding:18px;border:1.5px solid var(--danger);border-radius:14px;background:var(--danger-bg)">
                            <strong style="color:var(--danger)">بازنشانی کامل و امن سامانه (System Reset)</strong>
                            <p style="font-size:0.85rem;color:#7f1d1d;margin:6px 0 12px">این عملیات تمام دوره‌ها، گروه‌ها، ترم‌ها، درس‌ها، کاربران غیرمدیر و محتوا را پاک می‌کند و پیش از پاک‌سازی یک فایل پشتیبان خودکار در سرور می‌سازد.</p>
                            <form id="system-reset-form" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                                <input type="password" name="admin_password" class="input" style="max-width:220px" placeholder="رمز عبور مدیر کل" required>
                                <input type="text" name="confirm_phrase" class="input" style="max-width:220px" placeholder="عبارت: بازنشانی کامل" required>
                                <button type="submit" class="btn btn-danger btn-sm">اجرای بازنشانی کامل</button>
                            </form>
                        </div>
                    </div>
                </div>
            `);

            bindSystemAssetUpload('#up-site-logo', 'site_logo', '#prev-site-logo', '#set-site-logo');
            bindSystemAssetUpload('#up-login-bg', 'login_bg', '#prev-login-bg', '#set-login-bg');
            bindSystemAssetUpload('#up-site-bg', 'site_bg', '#prev-site-bg', '#set-site-bg');
            updateSettingsCharCounters();
        });
    }

    function updateSettingsCharCounters() {
        $('.js-set-counter').each(function () {
            const id = $(this).data('for');
            const max = Number($(this).data('max') || 0);
            const len = ($('#' + id).val() || '').length;
            $(this)
                .text(LMS.toPersianDigits(len) + ' / ' + LMS.toPersianDigits(max))
                .toggleClass('limit-near', max > 0 && len >= max * 0.85 && len < max)
                .toggleClass('limit-hit', max > 0 && len >= max);
        });
    }
    $(document).on('input', '#set-site-title, #set-site-subtitle, #set-site-desc', updateSettingsCharCounters);
    $(document).on('click', '#btn-add-footer-link', function () {
        if (window._renderFooterLinkRowHtml) $('#footer-links-editor').append(window._renderFooterLinkRowHtml({ col: 1, label: '', url: '', new_tab: false }));
    });
    $(document).on('click', '#btn-add-footer-social', function () {
        if (window._renderFooterSocialRowHtml) $('#footer-socials-editor').append(window._renderFooterSocialRowHtml({ label: '', url: '' }));
    });
    $(document).on('click', '.js-ft-remove-row', function () {
        $(this).closest('.footer-editor-row, .footer-social-row').remove();
    });

    $(document).on('click', '.settings-subtab', function () {
        const st = $(this).data('st');
        $('.settings-subtab').removeClass('active');
        $(this).addClass('active');
        $('.settings-pane').hide().filter(`[data-pane="${st}"]`).show();
        $('#settings-save-bar').toggle(st !== 'backup');
        $('#settings-backup-box').toggle(st === 'backup');
    });

    $(document).on('submit', '#system-reset-form', function (e) {
        e.preventDefault();
        if (!confirm('آیا از بازنشانی کامل سامانه و پاک‌سازی اطلاعات مطمئن هستید؟')) return;
        const data = Object.fromEntries(new FormData(this).entries());
        LMS.apiPost('system_reset', data).done(res => {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                setTimeout(() => window.location.reload(), 1400);
            }
        });
    });

    function triggerRahyadExport(scopes) {
        const pwd = $('#bk-export-password').val() || '';
        const $form = $('<form method="POST" action="backup.php" style="display:none"></form>');
        if (scopes && scopes.length) {
            $form.append($('<input type="hidden" name="scopes">').val(scopes.join(',')));
        }
        if (pwd !== '') {
            $form.append($('<input type="hidden" name="backup_password">').val(pwd));
        }
        $form.appendTo('body').trigger('submit').remove();
    }

    $(document).on('click', '#btn-download-selective-rahyad', function () {
        const scopes = $('.bk-export-scope:checked').map((_, el) => el.value).get();
        if (!scopes.length) { LMS.toast('حداقل یک بخش برای پشتیبان‌گیری انتخاب کنید.', 'error'); return; }
        triggerRahyadExport(scopes);
    });

    $(document).on('click', '#btn-download-full-rahyad', function () {
        triggerRahyadExport(null);
    });

    $(document).on('click', '#btn-inspect-rahyad', function () {
        const fileEl = $('#bk-restore-file')[0];
        const file = fileEl && fileEl.files ? fileEl.files[0] : null;
        if (!file) { LMS.toast('ابتدا فایل .rahyad را انتخاب کنید.', 'error'); return; }
        const fd = new FormData();
        fd.append('backup_file', file);
        const bkPwd = $('#bk-restore-password').val() || '';
        if (bkPwd) fd.append('backup_password', bkPwd);
        const $btn = $(this).prop('disabled', true).text('در حال بررسی...');
        LMS.apiUpload('backup_inspect', fd).done(res => {
            if (!res.ok) return;
            const info = (res.data && (res.data.inspect || res.data.info)) ? (res.data.inspect || res.data.info) : {};
            const sections = Array.isArray(info.sections) ? info.sections : [];
            if (info.encrypted && !sections.length) {
                $('#bk-inspect-preview').html(`<div style="padding:12px;border:1px solid var(--warning);border-radius:12px;background:var(--warning-bg);color:var(--warning);font-size:0.84rem">این فایل پشتیبان رمزگذاری شده است (PassOn). لطفاً رمز فایل را در کادر بالا وارد کرده و دوباره دکمه مشاهده جزئیات را بزنید.</div>`);
                return;
            }
            const scBoxes = sections.filter(sc => sc.available).map(sc => `
                <label style="display:flex;align-items:center;justify-content:space-between;padding:6px 10px;border:1px solid var(--border);border-radius:8px;margin-bottom:5px;font-size:0.82rem;background:#fff">
                    <span><input type="checkbox" class="bk-restore-scope" value="${LMS.escapeHtml(sc.scope)}" checked> ${LMS.escapeHtml(sc.label)}</span>
                    <span class="pill pill-primary" style="white-space:nowrap;flex-shrink:0">${LMS.toPersianDigits(sc.rows_count || 0)} رکورد</span>
                </label>
            `).join('');
            const rc = info.roles_breakdown || {};
            const sampleCourses = (info.sample_courses || []).map(c => `<li>${LMS.escapeHtml(typeof c === 'string' ? c : (c.title || ''))}</li>`).join('');
            const sampleTerms = (info.sample_terms || []).map(t => `<li>${LMS.escapeHtml(typeof t === 'string' ? t : (t.title || ''))}</li>`).join('');
            $('#bk-inspect-preview').html(`
                <div style="padding:12px;border:1px solid var(--accent);border-radius:12px;background:#fafbfd;font-size:0.84rem">
                    <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;margin-bottom:8px">
                        <strong>نسخه فایل: ${LMS.escapeHtml(info.version || 'نامشخص')}</strong>
                        <span>مجموع: <strong>${LMS.toPersianDigits(info.total_rows || 0)}</strong> رکورد در <strong>${LMS.toPersianDigits(info.tables_count || 0)}</strong> جدول</span>
                    </div>
                    <div style="color:var(--slate-600);margin-bottom:8px">
                        کاربران فایل: مدیر/مدیر فرعی (${LMS.toPersianDigits((rc.admin || 0) + (rc.sub_admin || 0))}) • معاون (${LMS.toPersianDigits(rc.vice_dean || 0)}) • نویسنده (${LMS.toPersianDigits(rc.author || 0)}) • استاد (${LMS.toPersianDigits(rc.instructor || 0)}) • دانش‌پژوه (${LMS.toPersianDigits(rc.student || 0)})
                    </div>
                    <div style="margin-bottom:8px"><strong>بخش‌های قابل بازآوری (دلخواه):</strong><div style="margin-top:5px">${scBoxes}</div></div>
                    ${sampleCourses ? `<details style="margin-top:6px"><summary style="cursor:pointer;font-weight:700;color:var(--primary)">نمونه دوره‌های داخل فایل</summary><ul style="margin:6px 0">${sampleCourses}</ul></details>` : ''}
                    ${sampleTerms ? `<details style="margin-top:4px"><summary style="cursor:pointer;font-weight:700;color:var(--primary)">نمونه ترم‌های داخل فایل</summary><ul style="margin:6px 0">${sampleTerms}</ul></details>` : ''}
                </div>
            `);
        }).always(() => $btn.prop('disabled', false).text('مشاهده جزئیات فایل'));
    });

    $(document).on('submit', '#backup-restore-form', function (e) {
        e.preventDefault();
        if (!confirm('اطلاعات جدید و غیرتکراری فایل .rahyad به پایگاه داده اضافه می‌شوند (هیچ مطلبی حذف نمی‌شود، نام سایت تغییر نمی‌کند و اطلاعات مدیر اصلی محفوظ می‌ماند). ادامه می‌دهید؟')) return;
        const fd = new FormData(this);
        const selScopes = $('.bk-restore-scope:checked').map((_, el) => el.value).get();
        if (selScopes.length > 0) {
            fd.append('selected_scopes', JSON.stringify(selScopes));
        }
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true).text('در حال بازآوری...');
        LMS.apiUpload('backup_restore', fd).done(res => {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                setTimeout(() => window.location.reload(), 1200);
            }
        }).always(() => $btn.prop('disabled', false).text('اجرای بازآوری و ورود داده‌ها'));
    });

    // ==================== ۱۱. ارزیابی جامع اساتید و دانش‌پژوهان در هر ترم (نمودار و جدول) ====================
    let evalCharts = [];
    function destroyEvalCharts() {
        evalCharts.forEach(ch => { try { ch.destroy(); } catch (e) {} });
        evalCharts = [];
    }

    function renderScoreBar(val) {
        const pct = Math.max(0, Math.min(100, Number(val || 0)));
        return `<span class="score-bar-wrap"><span class="score-bar-fill" style="width:${pct}%"></span></span> <strong>${LMS.toPersianDigits(pct)}٪</strong>`;
    }

    function renderEvaluationsTab(selectedTermId = 0) {
        $('#panel-page-title').text('ارزیابی جامع اساتید و دانش‌پژوهان (نمودار و جدول)');
        $.when(
            LMS.apiGet('terms_list'),
            LMS.apiGet('term_evaluations', selectedTermId > 0 ? { term_id: selectedTermId } : {})
        ).done((tRes, eRes) => {
            const terms = tRes[0].data.terms || [];
            const ev = eRes[0].data || {};
            const activeTermId = Number(ev.term_id || (terms[0] ? terms[0].id : 0));
            const instructors = ev.instructors || [];
            const students = ev.students || [];
            const sum = ev.summary || {};

            const instRows = instructors.map(i => `
                <tr>
                    <td><strong>${LMS.escapeHtml(i.full_name)}</strong><div style="font-size:0.76rem;color:var(--slate-600)">${LMS.toPersianDigits(i.classes_count)} کلاس | ${LMS.toPersianDigits(i.students_count)} دانش‌پژوه</div></td>
                    <td>${renderScoreBar(i.held_rate)}</td>
                    <td>${renderScoreBar(i.attendance_rate)}</td>
                    <td>${renderScoreBar(i.grading_rate)}</td>
                    <td>${renderScoreBar(i.student_avg_score)}</td>
                    <td><span class="pill pill-primary">${LMS.toPersianDigits(i.overall_score)} از ۱۰۰</span></td>
                </tr>
            `).join('') || '<tr><td colspan="6" style="text-align:center">داده‌ای برای اساتید این ترم ثبت نشده است.</td></tr>';

            const studRows = students.map(s => `
                <tr>
                    <td><strong>${LMS.escapeHtml(s.full_name)}</strong><div style="font-size:0.76rem;color:var(--slate-600)">${LMS.toPersianDigits(s.classes_count)} کلاس</div></td>
                    <td>${renderScoreBar(s.attendance_rate)}</td>
                    <td>${renderScoreBar(s.progress_rate)}</td>
                    <td>${renderScoreBar(s.academic_avg)}</td>
                    <td>${renderScoreBar(s.exam_pass_rate)}</td>
                    <td><span class="pill pill-success">${LMS.toPersianDigits(s.overall_score)} از ۱۰۰</span></td>
                </tr>
            `).join('') || '<tr><td colspan="6" style="text-align:center">داده‌ای برای دانش‌پژوهان این ترم ثبت نشده است.</td></tr>';

            $('#panel-content').html(`
                <div class="card">
                    <div class="card-title">
                        <span>انتخاب ترم جهت ارزیابی جامع</span>
                        <select id="eval-term-select" class="select" style="width:260px">
                            ${terms.map(t => `<option value="${t.id}" ${Number(t.id) === activeTermId ? 'selected' : ''}>${LMS.escapeHtml(t.title)}</option>`).join('')}
                        </select>
                    </div>
                    <div class="stats-grid" style="margin-bottom:0">
                        <div class="stat-card"><div class="stat-value">${LMS.toPersianDigits(sum.avg_instructor_score || 0)}٪</div><div class="stat-label">میانگین عملکرد اساتید</div></div>
                        <div class="stat-card"><div class="stat-value">${LMS.toPersianDigits(sum.avg_held_rate || 0)}٪</div><div class="stat-label">نرخ برگزاری جلسات</div></div>
                        <div class="stat-card"><div class="stat-value">${LMS.toPersianDigits(sum.avg_student_score || 0)}٪</div><div class="stat-label">میانگین عملکرد دانش‌پژوهان</div></div>
                        <div class="stat-card"><div class="stat-value">${LMS.toPersianDigits(sum.avg_student_attendance || 0)}٪</div><div class="stat-label">نرخ حضور دانش‌پژوهان</div></div>
                    </div>
                </div>

                <div class="charts-grid">
                    <div class="chart-card">
                        <h4 style="margin:0 0 12px">نمودار ارزیابی عملکرد اساتید</h4>
                        <canvas id="eval-instructors-chart" height="210"></canvas>
                    </div>
                    <div class="chart-card">
                        <h4 style="margin:0 0 12px">نمودار مقایسه‌ای حیطه‌های ترم</h4>
                        <canvas id="eval-domains-chart" height="210"></canvas>
                    </div>
                    <div class="chart-card">
                        <h4 style="margin:0 0 12px">نمودار ارزیابی دانش‌پژوهان (برترین‌ها)</h4>
                        <canvas id="eval-students-chart" height="210"></canvas>
                    </div>
                </div>

                <div class="card">
                    <h3 class="card-title">جدول ارزیابی جامع اساتید در حیطه‌های مختلف</h3>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>استاد</th><th>برگزاری جلسات</th><th>ثبت حضورغیاب</th><th>تصحیح آزمون</th><th>میانگین علمی کلاس</th><th>امتیاز کل</th></tr></thead>
                            <tbody>${instRows}</tbody>
                        </table>
                    </div>
                </div>

                <div class="card">
                    <h3 class="card-title">جدول ارزیابی جامع دانش‌پژوهان در حیطه‌های مختلف</h3>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>دانش‌پژوه</th><th>حضور در جلسات</th><th>پیشرفت جلسات</th><th>میانگین علمی آزمون</th><th>نرخ قبولی</th><th>امتیاز کل</th></tr></thead>
                            <tbody>${studRows}</tbody>
                        </table>
                    </div>
                </div>
            `);

            destroyEvalCharts();
            if (typeof Chart !== 'undefined') {
                const primaryColor = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim() || '#0d9488';
                const accentColor = getComputedStyle(document.documentElement).getPropertyValue('--accent').trim() || '#ea580c';

                if (instructors.length) {
                    evalCharts.push(new Chart(document.getElementById('eval-instructors-chart'), {
                        type: 'bar',
                        data: {
                            labels: instructors.map(i => i.full_name),
                            datasets: [
                                { label: 'امتیاز کل', data: instructors.map(i => i.overall_score), backgroundColor: primaryColor, borderRadius: 8 },
                                { label: 'میانگین کلاس', data: instructors.map(i => i.student_avg_score), backgroundColor: accentColor, borderRadius: 8 }
                            ]
                        },
                        options: { responsive: true, scales: { y: { beginAtZero: true, max: 100 } } }
                    }));
                }

                evalCharts.push(new Chart(document.getElementById('eval-domains-chart'), {
                    type: 'radar',
                    data: {
                        labels: ['برگزاری جلسات', 'عملکرد اساتید', 'حضور دانش‌پژوهان', 'پیشرفت آفلاین', 'میانگین علمی'],
                        datasets: [{
                            label: 'میانگین شاخص‌های ترم (٪)',
                            data: [sum.avg_held_rate || 0, sum.avg_instructor_score || 0, sum.avg_student_attendance || 0, sum.avg_student_progress || 0, sum.avg_student_academic || 0],
                            backgroundColor: 'rgba(13, 148, 136, 0.2)',
                            borderColor: primaryColor,
                            pointBackgroundColor: primaryColor
                        }]
                    },
                    options: { responsive: true, scales: { r: { beginAtZero: true, max: 100 } } }
                }));

                const topStudents = [...students].sort((a, b) => b.overall_score - a.overall_score).slice(0, 10);
                if (topStudents.length) {
                    evalCharts.push(new Chart(document.getElementById('eval-students-chart'), {
                        type: 'bar',
                        data: {
                            labels: topStudents.map(s => s.full_name),
                            datasets: [
                                { label: 'امتیاز کل', data: topStudents.map(s => s.overall_score), backgroundColor: primaryColor, borderRadius: 8 },
                                { label: 'حضور', data: topStudents.map(s => s.attendance_rate), backgroundColor: '#0284c7', borderRadius: 8 }
                            ]
                        },
                        options: { responsive: true, scales: { y: { beginAtZero: true, max: 100 } } }
                    }));
                }
            }
        });
    }

    $(document).on('change', '#eval-term-select', function () {
        renderEvaluationsTab(Number($(this).val() || 0));
    });

    $(document).on('submit', '#settings-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.question_bank_visible_instructors = $('#set-qb-inst').is(':checked') ? '1' : '0';
        data.question_bank_visible_students = $('#set-qb-stud').is(':checked') ? '1' : '0';
        data.lock_students = $('#set-lock-stud').is(':checked') ? '1' : '0';
        data.lock_instructors = $('#set-lock-inst').is(':checked') ? '1' : '0';
        data.footer_show_newsletter = $('#set-footer-newsletter').is(':checked') ? '1' : '0';
        const fLinks = [];
        $('#footer-links-editor .js-ft-link-row').each(function () {
            const label = ($(this).find('.js-ft-label').val() || '').trim();
            if (!label) return;
            fLinks.push({
                col: Number($(this).find('.js-ft-col').val() || 1),
                label,
                url: ($(this).find('.js-ft-url').val() || '').trim(),
                new_tab: $(this).find('.js-ft-newtab').is(':checked')
            });
        });
        const fSocials = [];
        $('#footer-socials-editor .js-ft-social-row').each(function () {
            const label = ($(this).find('.js-sc-label').val() || '').trim();
            const url = ($(this).find('.js-sc-url').val() || '').trim();
            if (!label || !url) return;
            fSocials.push({ label, url });
        });
        data.footer_links_json = JSON.stringify(fLinks);
        data.footer_social_links_json = JSON.stringify(fSocials);
        LMS.apiPost('settings_save', data).done(res => { if (res.ok) LMS.toast(res.message, 'success'); });
    });

    $(document).on('click', '#btn-test-online', function () {
        LMS.apiPost('alocom_test', {}).done(res => { if (res.ok) LMS.toast(res.message, 'success'); });
    });

    // ==================== ۱۲. گروه‌های دانش‌پژوهان (تشکیل در ترم اول، ارتقای ترم‌به‌ترم و انتقال مردودین) ====================
    function renderStudyGroupsTab() {
        $('#panel-page-title').text('گروه‌های دانش‌پژوهان و درخواست‌های ثبت‌نام');
        $.when(
            LMS.apiGet('study_groups_list'),
            LMS.apiGet('courses_list'),
            LMS.apiGet('terms_list'),
            LMS.apiGet('users_list'),
            LMS.apiGet('course_requests_list', { status: 'pending' })
        ).done((gRes, cRes, tRes, uRes, rRes) => {
            cachedGroups = gRes[0].data.groups || [];
            cachedCourses = cRes[0].data.courses || [];
            cachedTerms = tRes[0].data.terms || [];
            const allUsers = uRes[0].data.users || [];
            const pendingReqs = (rRes[0].data && rRes[0].data.requests) || [];
            const reqSummary = (rRes[0].data && rRes[0].data.summary) || [];
            window._studentsForGroups = allUsers.filter(u => u.role === 'student');
            window._staffForGroups = allUsers.filter(u => ['admin', 'sub_admin', 'vice_dean', 'instructor'].includes(u.role));

            const genderPill = g => g === 'male'
                ? '<span class="pill pill-primary">برادران</span>'
                : (g === 'female' ? '<span class="pill pill-gold">خواهران</span>' : '<span class="pill">تعیین‌نشده</span>');

            const rows = cachedGroups.map(g => `
                <tr>
                    <td><strong>${LMS.escapeHtml(g.title)}</strong><div style="font-size:0.78rem;color:var(--slate-600)">کد: ${LMS.escapeHtml(g.code)}</div></td>
                    <td>${genderPill(g.gender)}</td>
                    <td>${LMS.escapeHtml(g.course_title)}<div style="font-size:0.76rem;color:var(--slate-600)">${LMS.toPersianDigits(g.course_hours_per_term || 6)} ساعت/ترم</div></td>
                    <td><span class="pill pill-primary">ترم ${LMS.toPersianDigits(g.current_term_number || 1)} از ${LMS.toPersianDigits(g.course_total_terms || 1)}</span>${g.current_term_title ? `<div style="font-size:0.75rem;color:var(--slate-600)">${LMS.escapeHtml(g.current_term_title)}</div>` : ''}</td>
                    <td>${g.alocom_room_url ? `<a href="${LMS.escapeHtml(g.alocom_room_url)}" target="_blank" class="pill pill-success">اتاق فعال</a>` : '<span class="pill">تعریف‌نشده</span>'}</td>
                    <td><span class="pill pill-gold">${LMS.toPersianDigits(g.students_count)} دانش‌پژوه</span></td>
                    <td style="white-space:nowrap">
                        <button type="button" class="btn btn-primary btn-sm btn-group-progression" data-id="${g.id}">ارتقا / انتشار ترم</button>
                        <button type="button" class="btn btn-outline btn-sm btn-edit-group" data-id="${g.id}">اعضا و ویرایش</button>
                        <button type="button" class="btn btn-danger btn-sm btn-del-group" data-id="${g.id}">حذف</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="7" style="text-align:center">هنوز گروهی تعریف نشده است.</td></tr>';

            const summaryHtml = reqSummary.length > 0 ? reqSummary.map(s => {
                const minSz = Number(s.min_group_size || 5);
                const mReady = Number(s.pending_male || 0) >= minSz;
                const fReady = Number(s.pending_female || 0) >= minSz;
                return `<span class="pill ${mReady || fReady ? 'pill-success' : 'pill-info'}" style="margin:2px">
                    ${LMS.escapeHtml(s.course_title)}: برادران ${LMS.toPersianDigits(s.pending_male || 0)} / خواهران ${LMS.toPersianDigits(s.pending_female || 0)} (حد نصاب: ${LMS.toPersianDigits(minSz)})
                </span>`;
            }).join('') : '';

            const reqRows = pendingReqs.map(r => `
                <tr>
                    <td><strong>${LMS.escapeHtml(r.student_name)}</strong><div style="font-size:0.75rem;color:var(--slate-600)" dir="ltr">@${LMS.escapeHtml(r.student_username)} • ${LMS.escapeHtml(r.student_phone || '—')}</div></td>
                    <td>${genderPill(r.gender)}</td>
                    <td>${LMS.escapeHtml(r.course_title)}</td>
                    <td>${LMS.escapeHtml(r.note || '—')}</td>
                    <td><button type="button" class="btn btn-danger btn-sm btn-reject-req" data-id="${r.id}">رد درخواست</button></td>
                </tr>
            `).join('') || '<tr><td colspan="5" style="text-align:center;color:var(--slate-600)">درخواست در انتظار گروه‌بندی وجود ندارد.</td></tr>';

            $('#panel-content').html(`
                <div class="card">
                    <div class="card-title">
                        <span>درخواست‌های شرکت در دوره (در انتظار تشکیل گروه)</span>
                    </div>
                    ${summaryHtml ? `<div style="margin-bottom:10px;display:flex;flex-wrap:wrap;gap:6px">${summaryHtml}</div>` : ''}
                    <div class="table-wrap"><table class="table"><thead><tr><th>متقاضی / تلفن</th><th>جنسیت</th><th>دوره</th><th>توضیح</th><th>عملیات</th></tr></thead><tbody>${reqRows}</tbody></table></div>
                </div>
                <div class="card">
                    <div class="card-title">
                        <span>گروه‌بندی داخلی دوره‌ها به تفکیک جنسیت</span>
                        <button type="button" class="btn btn-primary btn-sm" id="btn-new-group">+ تشکیل گروه جدید</button>
                    </div>
                    <p style="margin-top:0;font-size:0.86rem;color:var(--slate-600)">گروه برادران و خواهران کاملاً جداست و همه درس‌های یک گروه در یک اتاق واحد الوکام برگزار می‌شوند.</p>
                    <div class="table-wrap"><table class="table"><thead><tr><th>عنوان و کد گروه</th><th>بخش</th><th>دوره</th><th>پیشرفت ترم</th><th>اتاق الوکام</th><th>اعضا</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div>
                </div>
            `);
        });
    }

    $(document).on('click', '.btn-reject-req', function () {
        const reason = prompt('دلیل رد درخواست (اختیاری):', '');
        if (reason === null) return;
        LMS.apiPost('course_request_reject', { id: $(this).data('id'), reason }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderStudyGroupsTab(); }
        });
    });

    $(document).on('click', '#btn-new-group, .btn-edit-group', function () {
        const gid = Number($(this).data('id') || 0);
        const g = gid > 0 ? (cachedGroups.find(x => Number(x.id) === gid) || {}) : { id: 0, course_id: '', title: '', code: '', gender: 'male', current_term_number: 1, current_term_id: '', supervisor_id: '', alocom_room_url: '', description: '', student_ids: [] };
        const students = window._studentsForGroups || [];
        const staff = window._staffForGroups || [];
        const selectedSet = new Set((g.student_ids || []).map(Number));
        const activeGender = g.gender || 'male';

        const renderStudentCheckboxes = (genderFilter) => students
            .filter(s => !genderFilter || s.gender === genderFilter)
            .map(s => `<label><input type="checkbox" class="sg-student-chk" value="${s.id}" ${selectedSet.has(Number(s.id)) ? 'checked' : ''}> ${LMS.escapeHtml(s.full_name)} (<span dir="ltr">@${LMS.escapeHtml(s.username)}</span>)</label>`)
            .join('') || '<span style="color:var(--slate-600)">دانش‌پژوهی با این جنسیت یافت نشد.</span>';

        LMS.openModal(gid > 0 ? 'ویرایش گروه دانش‌پژوهان' : 'تشکیل گروه جدید', `
            <form id="study-group-form">
                <input type="hidden" name="id" value="${g.id || 0}">
                <div class="grid-3">
                    <div class="form-group"><label>دوره مربوطه</label><select name="course_id" class="select" required>${cachedCourses.map(c => `<option value="${c.id}" ${Number(g.course_id) === Number(c.id) ? 'selected' : ''}>${LMS.escapeHtml(c.title)} (${LMS.toPersianDigits(c.total_terms || 1)} ترم)</option>`).join('')}</select></div>
                    <div class="form-group"><label>بخش / جنسیت گروه *</label><select name="gender" id="sg-gender-select" class="select" required><option value="male" ${activeGender === 'male' ? 'selected' : ''}>برادران (مرد)</option><option value="female" ${activeGender === 'female' ? 'selected' : ''}>خواهران (زن)</option></select></div>
                    <div class="form-group"><label>کد گروه</label><input type="text" name="code" class="input" value="${LMS.escapeHtml(g.code || '')}" placeholder="GRP-1405-A" required></div>
                </div>
                <div class="grid-3">
                    <div class="form-group"><label>عنوان گروه</label><input type="text" name="title" class="input" value="${LMS.escapeHtml(g.title || '')}" placeholder="گروه الف برادران - ۱۴۰۵" required></div>
                    <div class="form-group"><label>شماره ترم فعلی گروه</label><input type="number" name="current_term_number" class="input" min="1" value="${g.current_term_number || 1}"></div>
                    <div class="form-group"><label>ترم تقویمی فعلی</label><select name="current_term_id" class="select"><option value="">انتخاب ترم...</option>${cachedTerms.map(t => `<option value="${t.id}" ${Number(g.current_term_id) === Number(t.id) ? 'selected' : ''}>${LMS.escapeHtml(t.title)}</option>`).join('')}</select></div>
                </div>
                <div class="grid-2">
                    <div class="form-group"><label>استاد / سرپرست گروه</label><select name="supervisor_id" class="select"><option value="">انتخاب کنید...</option>${staff.map(u => `<option value="${u.id}" ${Number(g.supervisor_id) === Number(u.id) ? 'selected' : ''}>${LMS.escapeHtml(u.full_name)}</option>`).join('')}</select></div>
                    <div class="form-group"><label>توضیحات</label><input type="text" name="description" class="input" value="${LMS.escapeHtml(g.description || '')}"></div>
                </div>
                <div class="form-group">
                    <label>آدرس اتاق واحد گروه در الوکام (تمام دروس گروه در این اتاق برگزار می‌شوند)</label>
                    <div style="display:flex;gap:8px;align-items:center">
                        <input type="url" name="alocom_room_url" class="input" dir="ltr" placeholder="https://alocom.co/..." value="${LMS.escapeHtml(g.alocom_room_url || '')}">
                        ${gid > 0 ? `<button type="button" class="btn btn-outline btn-sm" id="btn-create-group-alocom" data-gid="${gid}" style="white-space:nowrap">ساخت اتاق الوکام</button>` : ''}
                    </div>
                </div>
                <div class="form-group">
                    <label>اعضای گروه (فقط دانش‌پژوهان هم‌جنسیت):</label>
                    <div id="sg-students-box" style="max-height:190px;overflow-y:auto;padding:10px;border:1px solid var(--border);border-radius:10px;display:grid;gap:6px">
                        ${renderStudentCheckboxes(activeGender)}
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">ذخیره گروه و اطلاع‌رسانی به اعضا</button>
            </form>
        `);

        $('#sg-gender-select').on('change', function () {
            $('#sg-students-box').html(renderStudentCheckboxes($(this).val()));
        });
    });

    $(document).on('click', '#btn-create-group-alocom', function () {
        const gid = Number($(this).data('gid') || 0);
        if (!gid) return;
        const $btn = $(this).prop('disabled', true);
        LMS.apiPost('study_group_create_alocom_room', { study_group_id: gid }).done(res => {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                $('#study-group-form [name="alocom_room_url"]').val(res.data.alocom_room_url || '');
            }
        }).always(() => $btn.prop('disabled', false));
    });

    $(document).on('click', '.btn-group-progression', function () {
        const gid = Number($(this).data('id'));
        const g = cachedGroups.find(x => Number(x.id) === gid);
        if (!g) return;
        const otherGroups = cachedGroups.filter(x => Number(x.id) !== gid && (!g.gender || !x.gender || x.gender === g.gender));

        LMS.apiGet('study_group_readiness', { group_id: gid }).done(res => {
            if (!res.ok) return;
            const list = res.data.students || [];
            const stRows = list.map(s => `
                <tr>
                    <td><strong>${LMS.escapeHtml(s.full_name)}</strong> (@${LMS.escapeHtml(s.username)})</td>
                    <td>${LMS.toPersianDigits(s.passed_exams || 0)} از ${LMS.toPersianDigits(s.total_exams || 0)}</td>
                    <td>${s.avg_score !== null ? LMS.toPersianDigits(Number(s.avg_score).toFixed(1)) + '٪' : '—'}</td>
                    <td><button type="button" class="btn btn-outline btn-sm btn-view-student-rc" data-student-id="${s.student_id}" onclick="$('#global-modal').removeClass('open')">کارنامه</button></td>
                </tr>
            `).join('') || '<tr><td colspan="4">عضوی ثبت نشده است.</td></tr>';

            LMS.openModal(`ارتقا، تایید نهایی ترم و انتقال: ${g.title}`, `
                <div style="padding:14px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;margin-bottom:14px">
                    <strong>تایید نهایی دروس پیش‌نویس این گروه در یک ترم و ارسال اعلان پرداخت</strong>
                    <form id="publish-group-term-form" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:10px">
                        <input type="hidden" name="study_group_id" value="${gid}">
                        <select name="term_id" class="select" style="max-width:260px" required>
                            ${cachedTerms.map(t => `<option value="${t.id}" ${Number(g.current_term_id) === Number(t.id) ? 'selected' : ''}>${LMS.escapeHtml(t.title)}</option>`).join('')}
                        </select>
                        <button type="submit" class="btn btn-success btn-sm">تایید نهایی و اطلاع‌رسانی</button>
                    </form>
                </div>

                <div style="padding:14px;background:var(--primary-soft);border-radius:12px;margin-bottom:16px">
                    <strong>ارتقای گروه به ترم بعدی (${LMS.toPersianDigits((Number(g.current_term_number) || 1) + 1)} از ${LMS.toPersianDigits(g.course_total_terms || 1)})</strong>
                    <form id="promote-group-form" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:10px">
                        <input type="hidden" name="group_id" value="${gid}">
                        <select name="next_term_id" class="select" style="max-width:260px">
                            <option value="">ترم تقویمی جدید (اختیاری)...</option>
                            ${cachedTerms.map(t => `<option value="${t.id}">${LMS.escapeHtml(t.title)}</option>`).join('')}
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">ارتقای گروه به ترم بالاتر</button>
                    </form>
                </div>

                <h4 style="margin:0 0 8px;color:var(--primary)">وضعیت اعضای فعلی گروه</h4>
                <div class="table-wrap" style="margin-bottom:18px"><table class="table"><thead><tr><th>دانش‌پژوه</th><th>آزمون‌های قبول</th><th>میانگین</th><th>کارنامه</th></tr></thead><tbody>${stRows}</tbody></table></div>

                ${otherGroups.length > 0 ? `
                <div style="padding:14px;border:1px solid var(--border);border-radius:12px">
                    <strong>انتقال دانش‌پژوه به گروه هم‌جنسیت دیگر / پایین‌تر</strong>
                    <form id="transfer-group-form" style="display:grid;gap:10px;margin-top:10px">
                        <input type="hidden" name="from_group_id" value="${gid}">
                        <div class="grid-2">
                            <select name="student_id" class="select" required>${list.map(s => `<option value="${s.student_id}">${LMS.escapeHtml(s.full_name)}</option>`).join('')}</select>
                            <select name="to_group_id" class="select" required>${otherGroups.map(og => `<option value="${og.id}">${LMS.escapeHtml(og.title)} (ترم ${LMS.toPersianDigits(og.current_term_number || 1)})</option>`).join('')}</select>
                        </div>
                        <input type="text" name="reason" class="input" value="عدم احراز قبولی ترم جاری و انتقال به گروه پایین‌تر با تایید آموزش" required>
                        <button type="submit" class="btn btn-accent btn-sm">تایید آموزش و انتقال به گروه مقصد</button>
                    </form>
                </div>` : ''}
            `);
        });
    });

    $(document).on('submit', '#publish-group-term-form', function (e) {
        e.preventDefault();
        LMS.apiPost('group_term_publish', Object.fromEntries(new FormData(this).entries())).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderStudyGroupsTab(); }
        });
    });

    $(document).on('submit', '#promote-group-form', function (e) {
        e.preventDefault();
        LMS.apiPost('study_group_promote', Object.fromEntries(new FormData(this).entries())).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderStudyGroupsTab(); }
        });
    });

    $(document).on('submit', '#transfer-group-form', function (e) {
        e.preventDefault();
        LMS.apiPost('study_group_transfer', Object.fromEntries(new FormData(this).entries())).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderStudyGroupsTab(); }
        });
    });

    $(document).on('submit', '#study-group-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.student_ids = $('.sg-student-chk:checked').map((_, el) => Number(el.value)).get();
        LMS.apiPost('study_group_save', data).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderStudyGroupsTab(); }
        });
    });

    $(document).on('click', '.btn-del-group', function () {
        if (!confirm('این گروه حذف شود؟ (درس‌های ثبت‌شده حذف نمی‌شوند)')) return;
        LMS.apiPost('study_group_delete', { id: $(this).data('id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderStudyGroupsTab(); }
        });
    });

    // ==================== ۱۳. مدیریت و تایید دیدگاه‌ها (کامنت‌ها و پاسخ‌ها) ====================
    function renderCommentsTab(filterStatus = '') {
        $('#panel-page-title').text('مدیریت و تایید دیدگاه‌ها (کامنت‌های مطالب)');
        LMS.apiGet('comments_list', filterStatus ? { status: filterStatus } : {}).done(res => {
            if (!res.ok) return;
            const list = res.data.comments || [];
            const stMap = {
                pending: '<span class="pill pill-warning">در انتظار تایید</span>',
                approved: '<span class="pill pill-success">تایید و منتشرشده</span>',
                rejected: '<span class="pill pill-danger">رد شده</span>'
            };
            const rows = list.map(cm => `
                <tr>
                    <td>
                        <strong>${LMS.escapeHtml(cm.author_name)}</strong>
                        <div style="font-size:0.75rem;color:var(--slate-600)">@${LMS.escapeHtml(cm.author_username)}</div>
                    </td>
                    <td>
                        <a href="post.php?slug=${encodeURIComponent(cm.post_slug)}" target="_blank" style="color:var(--primary);font-weight:700">${LMS.escapeHtml(cm.post_title)}</a>
                        ${cm.parent_excerpt ? `<div style="font-size:0.76rem;color:var(--slate-600);margin-top:3px">پاسخ به: «${LMS.escapeHtml(cm.parent_excerpt.slice(0, 60))}»</div>` : ''}
                    </td>
                    <td style="max-width:340px;white-space:normal">${LMS.escapeHtml(cm.content)}</td>
                    <td>${stMap[cm.status] || cm.status}</td>
                    <td style="white-space:nowrap">
                        ${cm.status !== 'approved' ? `<button type="button" class="btn btn-success btn-sm js-mod-comment" data-id="${cm.id}" data-dec="approved">تایید</button>` : ''}
                        ${cm.status !== 'rejected' ? `<button type="button" class="btn btn-outline btn-sm js-mod-comment" data-id="${cm.id}" data-dec="rejected">رد</button>` : ''}
                        <button type="button" class="btn btn-danger btn-sm js-mod-comment" data-id="${cm.id}" data-dec="delete">حذف</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="5" style="text-align:center">دیدگاهی یافت نشد.</td></tr>';

            $('#panel-content').html(`
                <div class="card">
                    <div class="card-title">
                        <span>صف بررسی دیدگاه‌ها و پاسخ‌ها</span>
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <button type="button" class="btn btn-outline btn-sm js-filter-comments" data-st="">همه</button>
                            <button type="button" class="btn btn-outline btn-sm js-filter-comments" data-st="pending">در انتظار تایید</button>
                            <button type="button" class="btn btn-outline btn-sm js-filter-comments" data-st="approved">تاییدشده</button>
                        </div>
                    </div>
                    <div class="table-wrap"><table class="table"><thead><tr><th>نویسنده</th><th>مطلب / پاسخ به</th><th>متن دیدگاه</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div>
                </div>
            `);
        });
    }

    $(document).on('click', '.js-filter-comments', function () { renderCommentsTab($(this).data('st')); });
    $(document).on('click', '.js-mod-comment', function () {
        const id = $(this).data('id');
        const dec = $(this).data('dec');
        if (dec === 'delete' && !confirm('این دیدگاه حذف شود؟')) return;
        LMS.apiPost('comment_moderate', { id, decision: dec }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderCommentsTab(); }
        });
    });

    // ==================== ۱۴. تقویم تعطیلات رسمی ====================
    function renderHolidaysTab() {
        $('#panel-page-title').text('تقویم تعطیلات رسمی و لغو خودکار جلسات');
        LMS.apiGet('holidays_list').done(res => {
            if (!res.ok) return;
            const items = res.data.holidays || [];
            const rows = items.map(h => `
                <tr>
                    <td><strong>${LMS.escapeHtml(h.holiday_date)}</strong></td>
                    <td>${LMS.escapeHtml(h.title)}</td>
                    <td>${Number(h.cancel_sessions) ? '<span class="pill pill-warning">لغو جلسات آن روز</span>' : '<span class="pill">فقط اطلاع‌رسانی</span>'}</td>
                    <td>${isAdminLike ? `<button type="button" class="btn btn-danger btn-sm js-del-holiday" data-id="${h.id}">حذف</button>` : '—'}</td>
                </tr>
            `).join('') || '<tr><td colspan="4" style="text-align:center">تعطیلی ثبت نشده است.</td></tr>';

            $('#panel-content').html(`
                ${isAdminLike ? `
                <div class="card">
                    <h3 class="card-title">ثبت تاریخ تعطیلی جدید</h3>
                    <form id="holiday-form" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end">
                        <div class="form-group" style="margin:0"><label>تاریخ شمسی</label><input type="text" name="holiday_date" class="input" placeholder="1405/07/15" required></div>
                        <div class="form-group" style="margin:0;flex:1;min-width:200px"><label>عنوان مناسبت</label><input type="text" name="title" class="input" placeholder="مثلاً: شهادت یا تعطیل رسمی" required></div>
                        <label style="padding-bottom:10px"><input type="checkbox" name="cancel_sessions" value="1" checked> لغو خودکار جلسات این روز</label>
                        <button type="submit" class="btn btn-primary">ثبت تعطیلی</button>
                    </form>
                </div>` : ''}
                <div class="card">
                    <h3 class="card-title">فهرست روزهای تعطیل ثبت‌شده</h3>
                    <div class="table-wrap"><table class="table"><thead><tr><th>تاریخ</th><th>عنوان مناسبت</th><th>تأثیر بر جلسات</th><th>عملیات</th></tr></thead><tbody>${rows}</tbody></table></div>
                </div>
            `);
        });
    }

    $(document).on('submit', '#holiday-form', function (e) {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(this).entries());
        data.cancel_sessions = $(this).find('[name="cancel_sessions"]').is(':checked') ? 1 : 0;
        LMS.apiPost('holiday_save', data).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderHolidaysTab(); }
        });
    });

    $(document).on('click', '.js-del-holiday', function () {
        LMS.apiPost('holiday_delete', { id: $(this).data('id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderHolidaysTab(); }
        });
    });

    // ==================== ۱۵. امنیت، درخواست‌های بازیابی رمز و گزارش رویدادها ====================
    function renderSecurityTab() {
        $('#panel-page-title').text('امنیت، درخواست‌های بازیابی رمز و لاگ سیستم');
        $.when(LMS.apiGet('pw_reset_requests_list'), LMS.apiGet('audit_logs_list')).done((pwRes, logRes) => {
            const reqs = (pwRes[0] && pwRes[0].ok) ? (pwRes[0].data.requests || []) : [];
            const logs = (logRes[0] && logRes[0].ok) ? (logRes[0].data.logs || []) : [];

            const reqRows = reqs.map(r => `
                <tr>
                    <td><strong>${LMS.escapeHtml(r.identifier)}</strong><div style="font-size:0.78rem;color:var(--slate-600)">${LMS.escapeHtml(r.full_name || 'نامشخص')}</div></td>
                    <td>${LMS.escapeHtml(r.phone || r.user_phone || '—')}</td>
                    <td>${r.status === 'pending' ? '<span class="pill pill-warning">در انتظار رسیدگی</span>' : '<span class="pill pill-success">رسیدگی شد</span>'}</td>
                    <td>${LMS.escapeHtml(r.created_at || '')}</td>
                    <td>${r.status === 'pending' ? `<button type="button" class="btn btn-primary btn-sm js-resolve-pwr" data-id="${r.id}" data-ident="${LMS.escapeHtml(r.identifier)}">تعیین رمز جدید</button>` : LMS.escapeHtml(r.admin_note || '—')}</td>
                </tr>
            `).join('') || '<tr><td colspan="5" style="text-align:center">درخواستی ثبت نشده است.</td></tr>';

            const logRows = logs.slice(0, 60).map(l => `
                <tr>
                    <td>${LMS.escapeHtml(l.full_name || l.username || 'مهمان/سیستم')}</td>
                    <td><span class="pill pill-primary">${LMS.escapeHtml(l.action)}</span></td>
                    <td>${LMS.escapeHtml((l.entity_type || '') + (l.entity_id ? ' #' + l.entity_id : ''))}</td>
                    <td>${LMS.escapeHtml(l.ip_address || '—')}</td>
                    <td style="font-size:0.8rem;color:var(--slate-600)">${LMS.escapeHtml(l.created_at || '')}</td>
                </tr>
            `).join('') || '<tr><td colspan="5" style="text-align:center">رویدادی ثبت نشده است.</td></tr>';

            $('#panel-content').html(`
                <div class="card">
                    <h3 class="card-title">درخواست‌های بازیابی رمز عبور</h3>
                    <div class="table-wrap"><table class="table"><thead><tr><th>کاربر / شناسه</th><th>تلفن</th><th>وضعیت</th><th>تاریخ</th><th>عملیات</th></tr></thead><tbody>${reqRows}</tbody></table></div>
                </div>
                <div class="card">
                    <h3 class="card-title">گزارش رویدادهای امنیتی (Audit Log)</h3>
                    <div class="table-wrap"><table class="table"><thead><tr><th>کاربر</th><th>رویداد</th><th>موجودیت</th><th>IP</th><th>زمان</th></tr></thead><tbody>${logRows}</tbody></table></div>
                </div>
            `);
        });
    }

    $(document).on('click', '.js-resolve-pwr', function () {
        const id = $(this).data('id');
        const ident = $(this).data('ident');
        LMS.openModal('رسیدگی به بازیابی رمز: ' + ident, `
            <form id="resolve-pwr-form">
                <input type="hidden" name="id" value="${id}">
                <div class="form-group"><label>رمز عبور جدید (حداقل ۶ کاراکتر)</label><input type="text" name="new_password" class="input" minlength="6" placeholder="در صورت خالی گذاشتن فقط تیکت بسته می‌شود"></div>
                <div class="form-group"><label>یادداشت مدیر</label><input type="text" name="admin_note" class="input" value="رمز عبور بازنشانی و به کاربر اعلام شد"></div>
                <button type="submit" class="btn btn-primary">تایید و ذخیره</button>
            </form>
        `);
    });

    $(document).on('submit', '#resolve-pwr-form', function (e) {
        e.preventDefault();
        LMS.apiPost('pw_reset_resolve', Object.fromEntries(new FormData(this).entries())).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); LMS.closeModal(); renderSecurityTab(); }
        });
    });

    // ==================== ۱۶. سامانه تیکتینگ پیام‌رسانی ====================
    let activeTicketId = null;
    let ticketFilterState = 'all';

    const ticketStatusBadge = st => ({
        open: '<span class="pill pill-info">باز</span>',
        waiting_staff: '<span class="pill pill-warning">در انتظار پاسخ</span>',
        answered: '<span class="pill pill-success">پاسخ‌داده‌شده</span>',
        closed: '<span class="pill">بسته‌شده</span>'
    }[st] || '<span class="pill">' + LMS.escapeHtml(st) + '</span>');

    const ticketPriorityBadge = p => ({
        low: '<span class="pill">کم</span>',
        normal: '',
        high: '<span class="pill pill-warning">فوری</span>',
        urgent: '<span class="pill pill-danger">بسیار فوری</span>'
    }[p] || '');

    function renderTicketsTab(selectId = null) {
        $('#panel-page-title').text('تیکت‌ها و پشتیبانی آنلاین');
        if (selectId) activeTicketId = Number(selectId);

        LMS.apiGet('tickets_list', { status: ticketFilterState }).done(res => {
            if (!res.ok) return;
            const list = res.data.tickets || [];
            if (!activeTicketId || !list.some(t => Number(t.id) === Number(activeTicketId))) {
                activeTicketId = list.length ? Number(list[0].id) : null;
            }

            const threadsHtml = list.length ? list.map(t => {
                const isAct = Number(t.id) === Number(activeTicketId);
                const unread = Number(t.unread_count || 0);
                return `
                    <button type="button" class="ticket-thread-item ${isAct ? 'active' : ''}" data-ticket-id="${t.id}">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:4px">
                            <strong style="font-size:0.88rem;color:var(--primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${LMS.escapeHtml(t.subject)}</strong>
                            ${unread > 0 ? `<span class="ticket-unread-dot">${LMS.toPersianDigits(unread)}</span>` : ''}
                        </div>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;font-size:0.76rem;color:var(--slate-600)">
                            <span>${LMS.escapeHtml(t.creator_name || '')} • ${LMS.escapeHtml(t.ticket_code)}</span>
                            ${ticketStatusBadge(t.status)}
                        </div>
                    </button>
                `;
            }).join('') : '<div style="padding:20px;text-align:center;color:var(--slate-600);font-size:0.86rem">هنوز تیکتی ثبت نشده است.</div>';

            $('#panel-content').html(`
                <div class="ticket-messenger-wrap">
                    <div class="ticket-list-pane">
                        <div class="ticket-list-head">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
                                <strong style="color:var(--primary)">گفتگوها (${LMS.toPersianDigits(list.length)})</strong>
                                <button type="button" class="btn btn-primary btn-sm" id="btn-new-ticket-modal">+ تیکت جدید</button>
                            </div>
                            <div style="display:flex;gap:5px;flex-wrap:wrap">
                                <button type="button" class="btn btn-sm js-ticket-filter ${ticketFilterState === 'all' ? 'btn-primary' : 'btn-outline'}" data-st="all">همه</button>
                                <button type="button" class="btn btn-sm js-ticket-filter ${ticketFilterState === 'active' ? 'btn-primary' : 'btn-outline'}" data-st="active">باز و جاری</button>
                                <button type="button" class="btn btn-sm js-ticket-filter ${ticketFilterState === 'closed' ? 'btn-primary' : 'btn-outline'}" data-st="closed">بسته‌شده</button>
                            </div>
                        </div>
                        <div class="ticket-list-scroll">${threadsHtml}</div>
                    </div>
                    <div class="ticket-chat-pane" id="ticket-chat-pane">
                        <div style="margin:auto;padding:30px;text-align:center;color:var(--slate-600)">یک تیکت را از فهرست انتخاب کنید یا تیکت جدیدی بسازید.</div>
                    </div>
                </div>
            `);

            if (activeTicketId) {
                loadTicketThread(activeTicketId);
            }
        });
    }

    function loadTicketThread(ticketId) {
        activeTicketId = Number(ticketId);
        $('.ticket-thread-item').removeClass('active').filter(`[data-ticket-id="${ticketId}"]`).addClass('active');
        $('#ticket-chat-pane').html('<div style="margin:auto;padding:30px;color:var(--slate-600)">در حال بارگذاری پیام‌ها...</div>');
        LMS.apiGet('ticket_detail', { ticket_id: ticketId }).done(res => {
            if (!res.ok) return;
            const d = res.data || {};
            const t = d.ticket || {};
            const msgs = d.messages || [];
            const myId = Number($('body').data('user-id') || 0);

            const bubblesHtml = msgs.map(m => {
                const isMe = Number(m.sender_id) === myId;
                const attHtml = m.attachment_path
                    ? `<div style="margin-top:8px"><a href="${LMS.escapeHtml(m.attachment_path)}" target="_blank"><img src="${LMS.escapeHtml(m.attachment_path)}" alt="پیوست" style="max-width:220px;max-height:160px;border-radius:10px;border:1px solid rgba(255,255,255,0.3)"></a></div>`
                    : '';
                return `
                    <div class="chat-bubble-row ${isMe ? 'me' : 'other'}">
                        <div class="chat-bubble">
                            <div style="font-size:0.75rem;font-weight:800;opacity:0.85;margin-bottom:3px">${LMS.escapeHtml(m.sender_name || '')} (${LMS.escapeHtml(roleLabels[m.sender_role] || m.sender_role || '')})</div>
                            <div>${LMS.escapeHtml(m.message)}</div>
                            ${attHtml}
                        </div>
                        <div class="chat-meta">
                            <span>${LMS.escapeHtml(m.created_at || '')}</span>
                            ${isMe ? `<span>${Number(m.is_read) ? '✓✓ خوانده‌شد' : '✓ ارسال‌شده'}</span>` : ''}
                        </div>
                    </div>
                `;
            }).join('');

            const actionBtns = [];
            if (t.status !== 'closed' && d.can_close) {
                actionBtns.push(`<button type="button" class="btn btn-danger btn-sm js-ticket-status-btn" data-id="${t.id}" data-act="close">بستن تیکت</button>`);
            } else if (t.status === 'closed' && d.can_reopen) {
                actionBtns.push(`<button type="button" class="btn btn-outline btn-sm js-ticket-status-btn" data-id="${t.id}" data-act="reopen">بازگشایی تیکت</button>`);
            }

            const composerHtml = t.status === 'closed'
                ? `<div class="ticket-chat-composer" style="text-align:center;color:var(--slate-600);background:#f8fafc">این تیکت در تاریخ ${LMS.escapeHtml(t.closed_at || '')} بسته شده و امکان ارسال پیام جدید وجود ندارد.</div>`
                : `
                    <form id="ticket-reply-form" class="ticket-chat-composer" enctype="multipart/form-data">
                        <input type="hidden" name="ticket_id" value="${t.id}">
                        <textarea name="message" id="ticket-reply-text" class="textarea" rows="2" placeholder="پاسخ یا پیام خود را بنویسید... (Enter برای ارسال)" required></textarea>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
                            <input type="file" name="attachment" accept="image/*" class="input" style="max-width:250px;padding:6px">
                            <button type="submit" class="btn btn-primary btn-sm">ارسال پیام</button>
                        </div>
                    </form>
                `;

            $('#ticket-chat-pane').html(`
                <div class="ticket-chat-header">
                    <div>
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                            <strong style="color:var(--primary);font-size:1.02rem">${LMS.escapeHtml(t.subject)}</strong>
                            ${ticketStatusBadge(t.status)}
                            ${ticketPriorityBadge(t.priority)}
                        </div>
                        <div style="font-size:0.78rem;color:var(--slate-600);margin-top:3px">
                            کد: ${LMS.escapeHtml(t.ticket_code)} • بخش: ${LMS.escapeHtml(d.department_label || t.target_department)}
                            ${t.course_title ? ` • دوره: ${LMS.escapeHtml(t.course_title)}` : ''}
                        </div>
                    </div>
                    <div style="display:flex;gap:8px">${actionBtns.join('')}</div>
                </div>
                <div class="ticket-chat-messages" id="ticket-chat-scroll">${bubblesHtml}</div>
                ${composerHtml}
            `);
            const $sc = $('#ticket-chat-scroll');
            if ($sc.length) $sc.scrollTop($sc[0].scrollHeight);
        });
    }

    $(document).on('click', '.js-ticket-filter', function () {
        ticketFilterState = $(this).data('st');
        renderTicketsTab();
    });

    $(document).on('click', '.ticket-thread-item', function () {
        loadTicketThread(Number($(this).data('ticket-id')));
    });

    $(document).on('keydown', '#ticket-reply-text', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            $('#ticket-reply-form').trigger('submit');
        }
    });

    $(document).on('submit', '#ticket-reply-form', function (e) {
        e.preventDefault();
        const tid = activeTicketId;
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true);
        LMS.apiUpload('ticket_reply', new FormData(this)).done(res => {
            if (res.ok) {
                renderTicketsTab(tid);
            }
        }).always(() => $btn.prop('disabled', false));
    });

    $(document).on('click', '.js-ticket-status-btn', function () {
        const tid = Number($(this).data('id'));
        const act = $(this).data('act');
        const msg = act === 'close' ? 'آیا از بستن این تیکت مطمئن هستید؟' : 'این تیکت مجدداً بازگشایی شود؟';
        if (!confirm(msg)) return;
        LMS.apiPost('ticket_status', { ticket_id: tid, status_action: act }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderTicketsTab(tid); }
        });
    });

    $(document).on('click', '#btn-new-ticket-modal', function () {
        LMS.apiGet('public_courses').done(cRes => {
            const courses = (cRes.data && cRes.data.courses) ? cRes.data.courses : [];
            LMS.openModal('ارسال تیکت جدید به پشتیبانی', `
                <form id="ticket-create-form" enctype="multipart/form-data">
                    <div class="grid-2">
                        <div class="form-group"><label>بخش مربوطه</label>
                            <select name="target_department" class="select">
                                <option value="support">پشتیبانی فنی و عمومی</option>
                                <option value="vice_dean">معاونت آموزشی / دوره</option>
                                <option value="finance">امور مالی و شهریه</option>
                                <option value="admin">مدیریت کل سامانه</option>
                            </select>
                        </div>
                        <div class="form-group"><label>اولویت</label>
                            <select name="priority" class="select">
                                <option value="normal">عادی</option>
                                <option value="high">فوری</option>
                                <option value="urgent">بسیار فوری</option>
                                <option value="low">کم</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid-2">
                        <div class="form-group"><label>عنوان / موضوع تیکت</label><input type="text" name="subject" class="input" required placeholder="خلاصه موضوع..."></div>
                        <div class="form-group"><label>مرتبط با دوره (اختیاری)</label>
                            <select name="course_id" class="select">
                                <option value="">عمومی / بدون دوره خاص</option>
                                ${courses.map(c => `<option value="${c.id}">${LMS.escapeHtml(c.title)}</option>`).join('')}
                            </select>
                        </div>
                    </div>
                    <div class="form-group"><label>شرح پیام</label><textarea name="message" class="textarea" rows="4" required></textarea></div>
                    <div class="form-group"><label>تصویر پیوست (اختیاری)</label><input type="file" name="attachment" accept="image/*" class="input"></div>
                    <button type="submit" class="btn btn-primary">ثبت و ارسال تیکت</button>
                </form>
            `);
        });
    });

    $(document).on('submit', '#ticket-create-form', function (e) {
        e.preventDefault();
        const $btn = $(this).find('button[type="submit"]').prop('disabled', true).text('در حال ارسال...');
        LMS.apiUpload('ticket_create', new FormData(this)).done(res => {
            if (res.ok) {
                LMS.toast(res.message, 'success');
                LMS.closeModal();
                renderTicketsTab(res.data && res.data.id ? res.data.id : null);
            }
        }).always(() => $btn.prop('disabled', false).text('ثبت و ارسال تیکت'));
    });

    // ==================== ۱۷. طراحی قالب و اعطای مدرک با تولید تصویر ====================
    const certFieldLabels = {
        student_name: 'نام دانش‌پژوه',
        course_title: 'عنوان دوره',
        term_title: 'عنوان ترم',
        score_text: 'نمره / درجه قبولی',
        issue_date: 'تاریخ صدور',
        certificate_code: 'کد رهگیری گواهینامه',
        custom_note: 'توضیح تکمیلی'
    };

    function renderCertificateOnCanvas(canvasEl, bgUrl, layout, certValues, callback) {
        if (!canvasEl || !bgUrl) return;
        const ctx = canvasEl.getContext('2d');
        const img = new Image();
        img.onload = async function () {
            if (document.fonts && document.fonts.ready) {
                try { await document.fonts.ready; } catch (e) {}
            }
            const W = img.naturalWidth || 1600;
            const H = img.naturalHeight || 1131;
            canvasEl.width = W;
            canvasEl.height = H;
            ctx.clearRect(0, 0, W, H);
            ctx.drawImage(img, 0, 0, W, H);

            const scale = W / 1200;
            Object.keys(certFieldLabels).forEach(fk => {
                const cfg = (layout && layout[fk]) ? layout[fk] : null;
                if (!cfg || !cfg.enabled) return;
                const val = String((certValues && certValues[fk]) || '').trim();
                if (!val) return;
                const px = (Number(cfg.x || 50) / 100) * W;
                const py = (Number(cfg.y || 50) / 100) * H;
                const fSize = Math.max(12, Math.round(Number(cfg.size || 24) * scale));
                ctx.save();
                ctx.font = (cfg.bold ? '800 ' : '600 ') + fSize + 'px Vazirmatn, Tahoma, sans-serif';
                ctx.fillStyle = cfg.color || '#133b78';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.direction = 'rtl';
                ctx.fillText(LMS.toPersianDigits(val), px, py);
                ctx.restore();
            });

            if (typeof callback === 'function') {
                try { callback(canvasEl.toDataURL('image/png')); } catch (e) {}
            }
        };
        img.src = bgUrl;
    }

    function openCertificateViewerModal(certObj) {
        const values = {
            student_name: certObj.student_name || '',
            course_title: certObj.course_title || '',
            term_title: certObj.term_title || '',
            score_text: certObj.score_text || '',
            issue_date: certObj.issue_date || '',
            certificate_code: certObj.certificate_code || '',
            custom_note: certObj.custom_note || ''
        };
        LMS.openModal('گواهینامه: ' + (certObj.student_name || '') + ' (' + (certObj.certificate_code || '') + ')', `
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
                <div><strong>${LMS.escapeHtml(certObj.course_title || '')}</strong> • کد: <code>${LMS.escapeHtml(certObj.certificate_code || '')}</code></div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <a id="btn-download-cert-png" href="${LMS.escapeHtml(certObj.rendered_image_path || '#')}" download="certificate-${LMS.escapeHtml(certObj.certificate_code || 'lms')}.png" class="btn btn-primary btn-sm">دانلود تصویر مدرک (PNG)</a>
                    <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">چاپ</button>
                </div>
            </div>
            <div class="cert-canvas-box">
                <canvas id="cert-viewer-canvas"></canvas>
            </div>
        `);
        const cvs = document.getElementById('cert-viewer-canvas');
        renderCertificateOnCanvas(cvs, certObj.background_image, certObj.layout, values, dataUrl => {
            $('#btn-download-cert-png').attr('href', dataUrl);
            if (!certObj.rendered_image_path) {
                LMS.apiPost('certificate_save_rendered', { certificate_id: certObj.id, image_data: dataUrl }).done(sRes => {
                    if (sRes.ok && sRes.data && sRes.data.rendered_image_path) {
                        certObj.rendered_image_path = sRes.data.rendered_image_path;
                    }
                });
            }
        });
    }

    function renderCertificatesTab() {
        $('#panel-page-title').text(currentRole === 'student' ? 'مدارک و گواهینامه‌های من' : 'طراحی قالب و اعطای مدرک دانش‌پژوهان');

        if (currentRole === 'student') {
            LMS.apiGet('certificates_list').done(res => {
                if (!res.ok) return;
                const certs = res.data.certificates || [];
                window._cachedIssuedCerts = certs;
                const cards = certs.length ? `<div class="panel-courses-grid">${certs.map(c => `
                    <div class="card" style="margin-bottom:0">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px">
                            <span class="pill pill-gold">کد: ${LMS.escapeHtml(c.certificate_code)}</span>
                            <span style="font-size:0.8rem;color:var(--slate-600)">تاریخ صدور: ${LMS.escapeHtml(c.issue_date)}</span>
                        </div>
                        <h4 style="margin:0 0 6px;color:var(--primary)">${LMS.escapeHtml(c.course_title)}</h4>
                        ${c.term_title ? `<div style="font-size:0.84rem;color:var(--slate-600);margin-bottom:6px">${LMS.escapeHtml(c.term_title)}</div>` : ''}
                        ${c.score_text ? `<div style="margin-bottom:10px"><span class="pill pill-success">${LMS.escapeHtml(c.score_text)}</span></div>` : ''}
                        ${c.rendered_image_path ? `<img src="${LMS.escapeHtml(c.rendered_image_path)}" alt="تصویر مدرک" style="width:100%;max-height:170px;object-fit:cover;border-radius:10px;border:1px solid var(--border);margin-bottom:10px">` : ''}
                        <button type="button" class="btn btn-primary btn-sm js-view-cert" data-id="${c.id}" style="width:100%">مشاهده و دانلود تصویر مدرک</button>
                    </div>
                `).join('')}</div>` : '<div class="card" style="text-align:center;color:var(--slate-600)">هنوز مدرکی برای شما صادر نشده است.</div>';
                $('#panel-content').html(cards);
            });
            return;
        }

        $.when(
            LMS.apiGet('cert_templates_list'),
            LMS.apiGet('certificates_list'),
            LMS.apiGet('courses_list'),
            LMS.apiGet('terms_list'),
            LMS.apiGet('users_list', { role: 'student' })
        ).done((tplRes, certRes, cRes, tRes, uRes) => {
            const templates = (tplRes[0] && tplRes[0].ok) ? (tplRes[0].data.templates || []) : [];
            const defLayout = (tplRes[0] && tplRes[0].ok) ? (tplRes[0].data.default_layout || {}) : {};
            const certs = (certRes[0] && certRes[0].ok) ? (certRes[0].data.certificates || []) : [];
            const courses = (cRes[0] && cRes[0].ok) ? (cRes[0].data.courses || []) : [];
            const terms = (tRes[0] && tRes[0].ok) ? (tRes[0].data.terms || []) : [];
            const students = (uRes[0] && uRes[0].ok) ? (uRes[0].data.users || []) : [];
            window._cachedCertTemplates = templates;
            window._cachedIssuedCerts = certs;

            const tplRows = templates.map(tpl => `
                <tr>
                    <td style="display:flex;align-items:center;gap:10px">
                        <img src="${LMS.escapeHtml(tpl.background_image)}" alt="" style="width:68px;height:44px;object-fit:cover;border-radius:6px;border:1px solid var(--border)">
                        <div><strong>${LMS.escapeHtml(tpl.title)}</strong><div style="font-size:0.78rem;color:var(--slate-600)">${LMS.escapeHtml(tpl.course_title || 'عمومی برای همه دوره‌ها')}</div></div>
                    </td>
                    <td style="white-space:nowrap">
                        <button type="button" class="btn btn-outline btn-sm js-edit-cert-tpl" data-id="${tpl.id}">ویرایش و چیدمان</button>
                        <button type="button" class="btn btn-danger btn-sm js-del-cert-tpl" data-id="${tpl.id}">حذف</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="2" style="text-align:center">هنوز قالبی بارگذاری نشده است.</td></tr>';

            const certRows = certs.map(c => `
                <tr>
                    <td><strong>${LMS.escapeHtml(c.student_name)}</strong><div style="font-size:0.76rem;color:var(--slate-600)">@${LMS.escapeHtml(c.student_username || '')}</div></td>
                    <td><strong>${LMS.escapeHtml(c.course_title)}</strong><div style="font-size:0.76rem;color:var(--slate-600)">${LMS.escapeHtml(c.term_title || '—')}</div></td>
                    <td><code>${LMS.escapeHtml(c.certificate_code)}</code></td>
                    <td>${LMS.escapeHtml(c.score_text || '—')}<div style="font-size:0.76rem;color:var(--slate-600)">${LMS.escapeHtml(c.issue_date)}</div></td>
                    <td style="white-space:nowrap">
                        <button type="button" class="btn btn-primary btn-sm js-view-cert" data-id="${c.id}">مشاهده / تولید تصویر</button>
                        <button type="button" class="btn btn-danger btn-sm js-del-cert" data-id="${c.id}">لغو</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="5" style="text-align:center">مدرکی صادر نشده است.</td></tr>';

            const fieldControls = Object.keys(certFieldLabels).map(fk => {
                const cfg = defLayout[fk] || { enabled: true, x: 50, y: 50, size: 22, color: '#133b78', bold: true };
                return `
                    <div class="cert-field-row" data-fk="${fk}">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px">
                            <label style="margin:0;cursor:pointer"><input type="checkbox" class="cf-en" ${cfg.enabled ? 'checked' : ''}> <strong>${certFieldLabels[fk]}</strong></label>
                            <label style="margin:0;cursor:pointer;font-size:0.76rem"><input type="checkbox" class="cf-bold" ${cfg.bold ? 'checked' : ''}> ضخیم</label>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr 1fr 50px;gap:6px;align-items:center">
                            <label style="margin:0;font-size:0.72rem">افقی٪<input type="number" class="input cf-x" min="2" max="98" value="${cfg.x}" style="padding:4px 6px"></label>
                            <label style="margin:0;font-size:0.72rem">عمودی٪<input type="number" class="input cf-y" min="2" max="98" value="${cfg.y}" style="padding:4px 6px"></label>
                            <label style="margin:0;font-size:0.72rem">اندازه<input type="number" class="input cf-size" min="10" max="96" value="${cfg.size}" style="padding:4px 6px"></label>
                            <label style="margin:0;font-size:0.72rem">رنگ<input type="color" class="cf-color" value="${cfg.color}" style="width:100%;height:30px;border:none;padding:0"></label>
                        </div>
                    </div>
                `;
            }).join('');

            $('#panel-content').html(`
                <div class="card">
                    <h3 class="card-title">۱. بارگذاری نمونه تصویر مدرک و تنظیم جایگاه مشخصات</h3>
                    <form id="cert-template-form">
                        <input type="hidden" name="id" id="ctpl-id" value="0">
                        <div class="grid-3">
                            <div class="form-group"><label>عنوان قالب مدرک</label><input type="text" name="title" id="ctpl-title" class="input" placeholder="مثلاً: گواهینامه پایان دوره فقه" required></div>
                            <div class="form-group"><label>دوره مرتبط</label>
                                <select name="course_id" id="ctpl-course" class="select">
                                    ${isAdminLike ? '<option value="">عمومی (همه دوره‌ها)</option>' : ''}
                                    ${courses.map(c => `<option value="${c.id}">${LMS.escapeHtml(c.title)}</option>`).join('')}
                                </select>
                            </div>
                            <div class="form-group"><label>آپلود تصویر خام / نمونه مدرک</label>
                                <input type="hidden" name="background_image" id="ctpl-bg-url" required>
                                <input type="file" id="ctpl-bg-file" accept="image/*" class="input">
                            </div>
                        </div>
                        <div class="cert-designer-grid">
                            <div>${fieldControls}
                                <div style="display:flex;gap:8px;margin-top:10px">
                                    <button type="submit" class="btn btn-primary btn-sm">ذخیره قالب مدرک</button>
                                    <button type="button" class="btn btn-outline btn-sm" id="btn-reset-ctpl">قالب جدید</button>
                                </div>
                            </div>
                            <div class="cert-canvas-box">
                                <div style="font-size:0.82rem;color:var(--slate-600);margin-bottom:8px">پیش‌نمایش زنده (نمونه روی تصویر بارگذاری‌شده)</div>
                                <canvas id="cert-designer-canvas"></canvas>
                            </div>
                        </div>
                    </form>
                    <hr style="border:none;border-top:1px solid var(--border);margin:18px 0">
                    <div class="table-wrap"><table class="table"><thead><tr><th>قالب / دوره</th><th>عملیات</th></tr></thead><tbody>${tplRows}</tbody></table></div>
                </div>

                <div class="card">
                    <h3 class="card-title">۲. اعطای مدرک به دانش‌پژوهان و تولید تصویر گواهینامه</h3>
                    <form id="cert-issue-form">
                        <div class="grid-3">
                            <div class="form-group"><label>انتخاب قالب مدرک</label>
                                <select name="template_id" class="select" required>
                                    <option value="">انتخاب کنید...</option>
                                    ${templates.map(tpl => `<option value="${tpl.id}">${LMS.escapeHtml(tpl.title)}</option>`).join('')}
                                </select>
                            </div>
                            <div class="form-group"><label>دوره</label>
                                <select name="course_id" class="select" required>
                                    ${courses.map(c => `<option value="${c.id}">${LMS.escapeHtml(c.title)}</option>`).join('')}
                                </select>
                            </div>
                            <div class="form-group"><label>ترم (اختیاری)</label>
                                <select name="term_id" class="select">
                                    <option value="">بدون ذکر ترم</option>
                                    ${terms.map(t => `<option value="${t.id}">${LMS.escapeHtml(t.title)}</option>`).join('')}
                                </select>
                            </div>
                        </div>
                        <div class="grid-3">
                            <div class="form-group"><label>انتخاب دانش‌پژوه (یا چند دانش‌پژوه با Ctrl)</label>
                                <select name="student_ids[]" class="select" multiple size="4" required style="height:auto">
                                    ${students.map(st => `<option value="${st.id}">${LMS.escapeHtml(st.full_name)} (@${LMS.escapeHtml(st.username)})</option>`).join('')}
                                </select>
                            </div>
                            <div>
                                <div class="form-group"><label>نمره یا رتبه قبولی</label><input type="text" name="score_text" class="input" placeholder="مثلاً: عالی (۱۹.۵ از ۲۰)"></div>
                                <div class="form-group"><label>تاریخ صدور (شمسی)</label><input type="text" name="issue_date" class="input" value="۱۴۰۵/۱۰/۰۱" required></div>
                            </div>
                            <div class="form-group"><label>توضیح تکمیلی (اختیاری)</label><textarea name="custom_note" class="textarea" rows="3" placeholder="متن تکمیلی روی گواهینامه"></textarea></div>
                        </div>
                        <button type="submit" class="btn btn-success">صدور مدرک و تولید تصویر</button>
                    </form>
                </div>

                <div class="card">
                    <h3 class="card-title">۳. فهرست مدارک صادرشده (${LMS.toPersianDigits(certs.length)})</h3>
                    <div class="table-wrap"><table class="table"><thead><tr><th>دانش‌پژوه</th><th>دوره / ترم</th><th>کد گواهینامه</th><th>نمره / تاریخ</th><th>عملیات</th></tr></thead><tbody>${certRows}</tbody></table></div>
                </div>
            `);

            const collectDesignerLayout = () => {
                const layout = {};
                $('.cert-field-row').each(function () {
                    const fk = $(this).data('fk');
                    layout[fk] = {
                        enabled: $(this).find('.cf-en').is(':checked'),
                        bold: $(this).find('.cf-bold').is(':checked'),
                        x: Number($(this).find('.cf-x').val() || 50),
                        y: Number($(this).find('.cf-y').val() || 50),
                        size: Number($(this).find('.cf-size').val() || 22),
                        color: $(this).find('.cf-color').val() || '#133b78'
                    };
                });
                return layout;
            };
            window._refreshCertDesignerPreview = () => {
                const bg = $('#ctpl-bg-url').val();
                if (!bg) return;
                renderCertificateOnCanvas(document.getElementById('cert-designer-canvas'), bg, collectDesignerLayout(), {
                    student_name: 'محمدحسین حسینی',
                    course_title: $('#ctpl-course option:selected').text() || 'دوره جامع علوم اسلامی',
                    term_title: 'نیم‌سال پاییز ۱۴۰۵',
                    score_text: 'عالی (۱۹.۵ از ۲۰)',
                    issue_date: '۱۴۰۵/۱۰/۰۱',
                    certificate_code: 'CERT-1405-SAMPLE',
                    custom_note: 'با آرزوی توفیق روزافزون'
                });
            };

            $(document).off('change', '#ctpl-bg-file').on('change', '#ctpl-bg-file', function () {
                const file = this.files && this.files[0];
                if (!file) return;
                const fd = new FormData();
                fd.append('image_file', file);
                fd.append('prefix', 'cert_tpl');
                LMS.toast('در حال بارگذاری تصویر نمونه مدرک...', 'info');
                LMS.apiUpload('upload_image', fd).done(res => {
                    if (res.ok && res.data.url) {
                        $('#ctpl-bg-url').val(res.data.url);
                        window._refreshCertDesignerPreview();
                        LMS.toast('تصویر نمونه بارگذاری شد. جایگاه متن‌ها را در پیش‌نمایش ببینید.', 'success');
                    }
                });
            });

            if (templates.length > 0 && templates[0].background_image) {
                $('#ctpl-bg-url').val(templates[0].background_image);
                setTimeout(window._refreshCertDesignerPreview, 80);
            }
        });
    }

    $(document).on('input change', '.cert-field-row input, #ctpl-course', function () {
        if (typeof window._refreshCertDesignerPreview === 'function') window._refreshCertDesignerPreview();
    });

    $(document).on('click', '#btn-reset-ctpl', function () {
        $('#ctpl-id').val('0');
        $('#ctpl-title').val('');
    });

    $(document).on('click', '.js-edit-cert-tpl', function () {
        const id = Number($(this).data('id'));
        const tpl = (window._cachedCertTemplates || []).find(x => Number(x.id) === id);
        if (!tpl) return;
        $('#ctpl-id').val(tpl.id);
        $('#ctpl-title').val(tpl.title);
        $('#ctpl-course').val(tpl.course_id || '');
        $('#ctpl-bg-url').val(tpl.background_image);
        Object.keys(certFieldLabels).forEach(fk => {
            const cfg = (tpl.layout && tpl.layout[fk]) ? tpl.layout[fk] : null;
            if (!cfg) return;
            const $r = $(`.cert-field-row[data-fk="${fk}"]`);
            $r.find('.cf-en').prop('checked', !!cfg.enabled);
            $r.find('.cf-bold').prop('checked', !!cfg.bold);
            $r.find('.cf-x').val(cfg.x);
            $r.find('.cf-y').val(cfg.y);
            $r.find('.cf-size').val(cfg.size);
            $r.find('.cf-color').val(cfg.color);
        });
        if (typeof window._refreshCertDesignerPreview === 'function') window._refreshCertDesignerPreview();
    });

    $(document).on('submit', '#cert-template-form', function (e) {
        e.preventDefault();
        const layout = {};
        $('.cert-field-row').each(function () {
            const fk = $(this).data('fk');
            layout[fk] = {
                enabled: $(this).find('.cf-en').is(':checked'),
                bold: $(this).find('.cf-bold').is(':checked'),
                x: Number($(this).find('.cf-x').val() || 50),
                y: Number($(this).find('.cf-y').val() || 50),
                size: Number($(this).find('.cf-size').val() || 22),
                color: $(this).find('.cf-color').val() || '#133b78'
            };
        });
        LMS.apiPost('cert_template_save', {
            id: Number($('#ctpl-id').val() || 0),
            title: $('#ctpl-title').val(),
            course_id: $('#ctpl-course').val() || null,
            background_image: $('#ctpl-bg-url').val(),
            layout
        }).done(res => { if (res.ok) { LMS.toast(res.message, 'success'); renderCertificatesTab(); } });
    });

    $(document).on('click', '.js-del-cert-tpl', function () {
        if (!confirm('قالب مدرک حذف شود؟')) return;
        LMS.apiPost('cert_template_delete', { id: $(this).data('id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderCertificatesTab(); }
        });
    });

    $(document).on('submit', '#cert-issue-form', function (e) {
        e.preventDefault();
        const fd = new FormData(this);
        const payload = {
            template_id: Number(fd.get('template_id') || 0),
            course_id: Number(fd.get('course_id') || 0),
            term_id: fd.get('term_id') ? Number(fd.get('term_id')) : null,
            student_ids: fd.getAll('student_ids[]').map(Number),
            score_text: fd.get('score_text') || '',
            issue_date: fd.get('issue_date') || '',
            custom_note: fd.get('custom_note') || ''
        };
        LMS.apiPost('certificate_issue', payload).done(res => {
            if (!res.ok) return;
            LMS.toast(res.message, 'success');
            const issued = (res.data && res.data.issued) ? res.data.issued : [];
            if (issued.length === 1) {
                openCertificateViewerModal(issued[0]);
            }
            renderCertificatesTab();
        });
    });

    $(document).on('click', '.js-view-cert', function () {
        const id = Number($(this).data('id'));
        const c = (window._cachedIssuedCerts || []).find(x => Number(x.id) === id);
        if (c) openCertificateViewerModal(c);
    });

    $(document).on('click', '.js-del-cert', function () {
        if (!confirm('این مدرک صادرشده لغو و حذف شود؟')) return;
        LMS.apiPost('certificate_delete', { id: $(this).data('id') }).done(res => {
            if (res.ok) { LMS.toast(res.message, 'success'); renderCertificatesTab(); }
        });
    });

    renderOverview();
    refreshNotificationsBadge();
});
