/**
 * اسکریپت صفحات عمومی وب‌سایت: اسلایدر طاق محرابی، نمادهای وکتور، دوره‌ها (با تعداد دانش‌پژوه بدون نمایش گروه)، اساتید، مقالات و دیدگاه‌ها
 */
$(function () {
    'use strict';

    const levelMap = {
        introductory: 'سطح ۱ • مقدماتی',
        intermediate: 'سطح ۲ • متوسط',
        advanced: 'سطح ۳ • پیشرفته'
    };

    const classStatusMap = {
        upcoming: { text: 'در شرف برگزاری', cls: 'pill-warning' },
        active: { text: 'در حال برگزاری', cls: 'pill-success' },
        completed: { text: 'پایان یافته', cls: 'pill' },
        archived: { text: 'بایگانی', cls: 'pill' }
    };

    const roleLabelMap = {
        admin: 'مدیریت کل',
        vice_dean: 'معاون آموزشی',
        instructor: 'استاد / مدرس',
        student: 'دانش‌پژوه'
    };

    const svgImagePlaceholder = `
        <svg class="svg-placeholder-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>
        </svg>
    `;

    const svgTeacherBust = `
        <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/>
        </svg>
    `;

    const categorySvgs = {
        all: '<img src="assets/img/kit/cat-scale.png" alt="" style="width:20px;height:20px;object-fit:contain">',
        feqh: '<img src="assets/img/kit/cat-scale.png" alt="" style="width:20px;height:20px;object-fit:contain">',
        quran: '<img src="assets/img/kit/cat-quran.png" alt="" style="width:20px;height:20px;object-fit:contain">',
        kalam: '<img src="assets/img/kit/cat-lamp.png" alt="" style="width:20px;height:20px;object-fit:contain">',
        arabic: '<img src="assets/img/kit/cat-quill.png" alt="" style="width:20px;height:20px;object-fit:contain">',
        akhlaq: '<img src="assets/img/kit/cat-lantern.png" alt="" style="width:20px;height:20px;object-fit:contain">',
        tarikh: '<img src="assets/img/kit/cat-mosque.png" alt="" style="width:20px;height:20px;object-fit:contain">'
    };

    function pickCategorySvg(name) {
        const s = String(name || '');
        if (s.includes('فقه') || s.includes('اصول')) return categorySvgs.feqh;
        if (s.includes('قرآن') || s.includes('تفسیر')) return categorySvgs.quran;
        if (s.includes('کلام') || s.includes('فلسفه') || s.includes('منطق')) return categorySvgs.kalam;
        if (s.includes('ادبیات') || s.includes('عرب') || s.includes('صرف')) return categorySvgs.arabic;
        if (s.includes('اخلاق') || s.includes('عرفان')) return categorySvgs.akhlaq;
        if (s.includes('تاریخ') || s.includes('سیره')) return categorySvgs.tarikh;
        return categorySvgs.quran;
    }

    const urlParams = new URLSearchParams(window.location.search);
    let activeTag = urlParams.get('tag') || '';
    let activeCategory = 'all';
    let categoriesLoaded = false;
    let sliderRendered = false;
    let currentSlide = 0;
    let totalSlides = 1;
    let slideTimer = null;
    let cachedInstructors = [];

    function pad2Fa(num) {
        return LMS.toPersianDigits(String(num).padStart(2, '0'));
    }

    function renderSliders(sliders) {
        if (sliderRendered) return;
        sliderRendered = true;
        if (!Array.isArray(sliders) || sliders.length === 0) return;

        totalSlides = sliders.length;
        const $track = $('#home-slider-track');
        const $dots = $('#slider-dots');
        let slidesHtml = '';
        let dotsHtml = '';

        sliders.forEach((sl, idx) => {
            const mediaHtml = sl.image_path
                ? `<img src="${LMS.escapeHtml(sl.image_path)}" alt="${LMS.escapeHtml(sl.title)}">`
                : `<div style="text-align:center;padding:30px;position:relative;z-index:1">
                        ${svgImagePlaceholder}
                        <div style="font-weight:900;color:var(--primary);margin-top:8px;font-size:1.05rem">${LMS.escapeHtml(sl.title)}</div>
                   </div>`;

            slidesHtml += `
                <div class="arch-slide ${idx === 0 ? 'active' : ''}">
                    <div class="arch-media">
                        ${mediaHtml}
                    </div>
                    <div class="arch-caption-bar">
                        <div>
                            <div class="arch-caption-title">${LMS.escapeHtml(sl.title)}</div>
                            ${sl.subtitle ? `<div class="arch-caption-sub">${LMS.escapeHtml(sl.subtitle)}</div>` : ''}
                        </div>
                        ${sl.link_url ? `<a href="${LMS.escapeHtml(sl.link_url)}" class="btn btn-primary btn-sm">${LMS.escapeHtml(sl.button_text || 'مشاهده')}</a>` : ''}
                    </div>
                </div>
            `;
            dotsHtml += `<button type="button" class="slider-dot-diamond ${idx === 0 ? 'active' : ''}" data-slide="${idx}" aria-label="اسلاید ${idx + 1}"></button>`;
        });

        $track.html(slidesHtml);
        $dots.html(dotsHtml);
        updateSliderCounter();

        if (sliders.length > 1) {
            clearInterval(slideTimer);
            slideTimer = setInterval(() => goToSlide(currentSlide + 1), 6000);
        }
    }

    function updateSliderCounter() {
        $('#slider-counter').text(`${pad2Fa(currentSlide + 1)} / ${pad2Fa(totalSlides)}`);
    }

    function goToSlide(index) {
        const $slides = $('#home-slider-track .arch-slide');
        if ($slides.length === 0) return;
        currentSlide = (index + $slides.length) % $slides.length;
        $slides.removeClass('active').eq(currentSlide).addClass('active');
        $('#slider-dots .slider-dot-diamond').removeClass('active').eq(currentSlide).addClass('active');
        updateSliderCounter();
    }

    $(document).on('click', '#slider-prev', () => goToSlide(currentSlide - 1));
    $(document).on('click', '#slider-next', () => goToSlide(currentSlide + 1));
    $(document).on('click', '.slider-dot-diamond', function () {
        goToSlide(Number($(this).data('slide')));
    });

    function renderCategoryStrip(categories) {
        const $strip = $('#public-cat-strip');
        if ($strip.length === 0) return;
        let html = `<button type="button" class="cat-tab ${activeCategory === 'all' ? 'active' : ''}" data-category="all"><span class="cat-ico">${categorySvgs.all}</span><span>همه دوره‌ها</span></button>`;
        (categories || []).forEach(c => {
            html += `<button type="button" class="cat-tab ${activeCategory === c ? 'active' : ''}" data-category="${LMS.escapeHtml(c)}"><span class="cat-ico">${pickCategorySvg(c)}</span><span>${LMS.escapeHtml(c)}</span></button>`;
        });
        $strip.html(html);
    }

    $(document).on('click', '#public-cat-strip .cat-tab', function () {
        activeCategory = $(this).data('category') || 'all';
        $('#public-category').val(activeCategory);
        $('#public-cat-strip .cat-tab').removeClass('active');
        $(this).addClass('active');
        loadHomeData();
    });

    function renderTagsBar(tags) {
        const $bar = $('#public-tags-bar');
        if ($bar.length === 0) return;
        if (!Array.isArray(tags) || tags.length === 0) {
            $bar.empty();
            return;
        }
        let html = `<button type="button" class="filter-pill ${activeTag === '' ? 'active' : ''}" data-tag="">همه سطوح و برچسب‌ها</button>`;
        tags.forEach(t => {
            html += `<button type="button" class="filter-pill ${activeTag === t.slug ? 'active' : ''}" data-tag="${LMS.escapeHtml(t.slug)}">#${LMS.escapeHtml(t.name)}</button>`;
        });
        $bar.html(html);
    }

    $(document).on('click', '#public-tags-bar .filter-pill, .js-filter-tag', function () {
        activeTag = $(this).data('tag') || '';
        loadHomeData();
    });

    function renderCoursesClassic(courses) {
        const $cGrid = $('#public-courses-grid');
        if (courses.length === 0) {
            $cGrid.html('<div class="card" style="grid-column:1/-1;text-align:center;color:var(--slate-600)">هنوز دوره‌ای با این مشخصات منتشر نشده است.</div>');
            return;
        }

        $cGrid.html(courses.map(c => {
            const thumbHtml = c.thumbnail_path
                ? `<img src="${LMS.escapeHtml(c.thumbnail_path)}" alt="${LMS.escapeHtml(c.title)}">`
                : svgImagePlaceholder;

            const tagsHtml = (c.tags || []).slice(0, 3).map(t =>
                `<button type="button" class="tag-pill js-filter-tag" data-tag="${LMS.escapeHtml(t.slug)}">#${LMS.escapeHtml(t.name)}</button>`
            ).join('');

            const termsCount = Number(c.total_terms || 1);
            const hoursPerTerm = Number(c.hours_per_term || 6);
            const studentsCount = Number(c.students_count || 0);

            return `
                <article class="course-card-h">
                    <div class="course-h-info">
                        <div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                                <span class="pill pill-success">ثبت‌نام باز</span>
                                <span class="pill pill-gold">${LMS.escapeHtml(c.category)}</span>
                                <span class="pill pill-primary">${levelMap[c.level] || 'عمومی'}</span>
                            </div>
                            <h3 class="course-h-title">${LMS.escapeHtml(c.title)}</h3>
                            <p class="course-h-desc">${LMS.escapeHtml(c.short_description || '')}</p>
                            ${tagsHtml ? `<div class="tags-bar" style="margin-top:8px">${tagsHtml}</div>` : ''}
                        </div>
                        <div class="course-h-bottom">
                            <span>${LMS.toPersianDigits(termsCount)} ترم • ${LMS.toPersianDigits(hoursPerTerm)} ساعت/ترم • <strong>${LMS.toPersianDigits(studentsCount)} دانش‌پژوه</strong></span>
                            <div style="display:flex;gap:6px;align-items:center">
                                <button type="button" class="btn btn-outline btn-sm btn-quick-syllabus" data-course-id="${c.id}" title="مشاهده سرفصل‌ها">سرفصل</button>
                                <a href="course.php?slug=${encodeURIComponent(c.slug)}" class="arrow-circle-link" title="مشاهده و ثبت‌نام">&larr;</a>
                            </div>
                        </div>
                    </div>
                    <a href="course.php?slug=${encodeURIComponent(c.slug)}" class="course-h-thumb">
                        ${thumbHtml}
                    </a>
                </article>
            `;
        }).join(''));
    }

    function renderTeachers(instructors) {
        cachedInstructors = instructors || [];
        const $tGrid = $('#public-teachers-grid');
        if ($tGrid.length === 0) return;

        if (cachedInstructors.length === 0) {
            $tGrid.html('<div style="grid-column:1/-1;text-align:center;color:var(--slate-600);padding:16px">هنوز استادی برای نمایش عمومی ثبت نشده است.</div>');
            return;
        }

        // عدم نمایش حوزه تدریس خاص روی کارت عمومی استاد (چون ممکن است چندین درس تدریس کند)
        $tGrid.html(cachedInstructors.map(inst => {
            const avatar = inst.avatar_path
                ? `<img src="${LMS.escapeHtml(inst.avatar_path)}" alt="${LMS.escapeHtml(inst.full_name)}" class="teacher-avatar">`
                : `<div class="teacher-avatar">${svgTeacherBust}</div>`;

            return `
                <article class="teacher-card-minimal btn-teacher-profile" data-id="${inst.id}" role="button" tabindex="0" title="مشاهده پروفایل ${LMS.escapeHtml(inst.full_name)}">
                    <div class="teacher-avatar-ring">${avatar}</div>
                    <div>
                        <h3 class="teacher-name">${LMS.escapeHtml(inst.full_name)}</h3>
                    </div>
                </article>
            `;
        }).join(''));
    }

    $(document).on('click', '.btn-teacher-profile', function () {
        const id = Number($(this).data('id'));
        const inst = cachedInstructors.find(x => Number(x.id) === id);
        if (!inst) return;
        const classesHtml = (inst.classes && inst.classes.length > 0)
            ? inst.classes.map(cl => `
                <div style="padding:10px 14px;border:1px solid var(--border);border-radius:10px;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center;gap:10px">
                    <div>
                        <strong>${LMS.escapeHtml(cl.class_title)}</strong>
                        <div style="font-size:0.8rem;color:var(--slate-600)">دوره: ${LMS.escapeHtml(cl.course_title)} • ${LMS.escapeHtml(cl.term_title)}</div>
                    </div>
                    <a href="course.php?slug=${encodeURIComponent(cl.course_slug)}" class="btn btn-outline btn-sm">مشاهده دوره</a>
                </div>
            `).join('')
            : '<div style="color:var(--slate-600)">در حال حاضر درس فعالی برای این استاد ثبت نشده است.</div>';

        const avatar = inst.avatar_path
            ? `<img src="${LMS.escapeHtml(inst.avatar_path)}" class="teacher-avatar" style="width:72px;height:72px">`
            : `<div class="teacher-avatar" style="width:72px;height:72px">${svgTeacherBust}</div>`;

        LMS.openModal('پروفایل استاد', `
            <div style="display:flex;gap:16px;align-items:center;margin-bottom:18px">
                <div class="teacher-avatar-ring" style="width:78px;height:78px">${avatar}</div>
                <div>
                    <h3 style="margin:0 0 4px;color:var(--primary)">${LMS.escapeHtml(inst.full_name)}</h3>
                    <div style="font-size:0.85rem;color:var(--slate-600)">${LMS.toPersianDigits(inst.active_classes_count)} درس فعال</div>
                </div>
            </div>
            <div style="padding:12px 14px;background:var(--primary-soft);border-radius:12px;margin-bottom:18px;font-size:0.9rem">
                ${LMS.escapeHtml(inst.bio || 'سوابق علمی و پژوهشی این استاد به زودی تکمیل خواهد شد.')}
            </div>
            <h4 style="margin:0 0 10px;color:var(--primary)">درس‌های در حال برگزاری</h4>
            ${classesHtml}
        `);
    });

    function renderPostsClassic(posts) {
        const $wrap = $('#public-posts-wrap');
        if ($wrap.length === 0) return;

        if (!Array.isArray(posts) || posts.length === 0) {
            $wrap.html('<div style="text-align:center;color:var(--slate-600);padding:20px">هنوز مطلب یا مقاله‌ای منتشر نشده است.</div>');
            return;
        }

        const first = posts[0];
        const rest = posts.slice(1, 5);

        const featArchMask = `
            <svg class="mihrab-svg-frame" viewBox="0 0 600 260" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0,0 H600 V260 H0 Z M55,260 V135 C55,85 165,55 300,18 C435,55 545,85 545,135 V260 Z" fill="#fafbfd" fill-rule="evenodd"/>
                <path d="M55,260 V135 C55,85 165,55 300,18 C435,55 545,85 545,135 V260" fill="none" stroke="#d4b46c" stroke-width="2"/>
            </svg>
        `;

        const featThumb = first.thumbnail_path
            ? `<img src="${LMS.escapeHtml(first.thumbnail_path)}" alt="${LMS.escapeHtml(first.title)}">`
            : `<div style="position:relative;z-index:1">${svgImagePlaceholder}</div>`;

        const featuredHtml = `
            <article class="post-featured-card">
                <a href="post.php?slug=${encodeURIComponent(first.slug)}" class="post-featured-thumb">
                    ${featThumb}
                    ${featArchMask}
                </a>
                <div style="padding:18px;display:flex;flex-direction:column;gap:8px;flex:1">
                    <div><span class="pill pill-gold">مقاله برگزیده • ${LMS.escapeHtml(first.category)}</span></div>
                    <h3 style="margin:0;font-size:1.12rem;color:var(--primary)">
                        <a href="post.php?slug=${encodeURIComponent(first.slug)}">${LMS.escapeHtml(first.title)}</a>
                    </h3>
                    <p style="margin:0;color:var(--slate-600);font-size:0.86rem">${LMS.escapeHtml(first.excerpt || '')}</p>
                    <div style="margin-top:auto;padding-top:10px;display:flex;align-items:center;justify-content:space-between;font-size:0.8rem;color:var(--slate-600)">
                        <span>نویسنده: ${LMS.escapeHtml(first.author_name || 'تحریریه')}</span>
                        <a href="post.php?slug=${encodeURIComponent(first.slug)}" class="arrow-circle-link">&larr;</a>
                    </div>
                </div>
            </article>
        `;

        const listHtml = rest.length > 0 ? rest.map((p, idx) => {
            const pThumb = p.thumbnail_path
                ? `<img src="${LMS.escapeHtml(p.thumbnail_path)}" alt="${LMS.escapeHtml(p.title)}" class="post-row-thumb">`
                : `<div class="post-row-thumb"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg></div>`;
            return `
                <a href="post.php?slug=${encodeURIComponent(p.slug)}" class="post-row-card">
                    ${pThumb}
                    <div style="min-width:0;flex:1">
                        <div style="font-weight:800;font-size:0.94rem;color:var(--primary);margin-bottom:2px">${LMS.escapeHtml(p.title)}</div>
                        <div style="font-size:0.78rem;color:var(--slate-600)">${LMS.escapeHtml(p.category)} • ${LMS.escapeHtml(p.author_name || 'تحریریه')}</div>
                    </div>
                    <span class="arrow-circle-link" style="flex-shrink:0" aria-hidden="true">&larr;</span>
                </a>
            `;
        }).join('') : '<div class="card" style="text-align:center;color:var(--slate-600)">مقالات بیشتری به زودی منتشر می‌شود.</div>';

        $wrap.html(`
            <div class="posts-classic-grid">
                ${featuredHtml}
                <div class="posts-numbered-list">${listHtml}</div>
            </div>
        `);
    }

    function loadHomeData() {
        const $cGrid = $('#public-courses-grid');
        if ($cGrid.length === 0) return;

        const search = $('#public-search').val() || '';
        const category = $('#public-category').val() || activeCategory || 'all';

        LMS.apiGet('public_home', { search, category, tag: activeTag }).done(function (res) {
            if (!res.ok) return;
            const d = res.data;

            renderSliders(d.sliders || []);
            renderTagsBar(d.tags || []);

            if (!categoriesLoaded) {
                const $cat = $('#public-category');
                (d.categories || []).forEach(c => {
                    $cat.append(`<option value="${LMS.escapeHtml(c)}">${LMS.escapeHtml(c)}</option>`);
                });
                renderCategoryStrip(d.categories || []);
                categoriesLoaded = true;
            }

            renderCoursesClassic(d.courses || []);
            renderTeachers(d.instructors || []);
            renderPostsClassic(d.posts || []);
        });
    }

    function renderSyllabusHtml(syllabus) {
        if (!Array.isArray(syllabus) || syllabus.length === 0) {
            return '<div style="color:var(--slate-600)">سرفصل‌های تفصیلی به زودی منتشر می‌شود.</div>';
        }
        return syllabus.map((ch, idx) => {
            const topics = Array.isArray(ch.topics) ? ch.topics : [];
            return `
                <div class="syllabus-box">
                    <div class="syllabus-head">
                        <span>${LMS.escapeHtml(ch.title || ('فصل ' + LMS.toPersianDigits(idx + 1)))}</span>
                        <span class="pill">${LMS.toPersianDigits(topics.length)} مبحث</span>
                    </div>
                    <ul class="syllabus-topics">
                        ${topics.map(t => `<li>${LMS.escapeHtml(t)}</li>`).join('')}
                    </ul>
                </div>
            `;
        }).join('');
    }

    $(document).on('click', '.btn-quick-syllabus', function () {
        const id = $(this).data('course-id');
        LMS.apiGet('public_course_detail', { id }).done(function (res) {
            if (!res.ok) return;
            const c = res.data.course;
            const html = `
                <p style="margin-top:0;color:var(--slate-600)">${LMS.escapeHtml(c.description || c.short_description || '')}</p>
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
                    <span class="pill pill-primary">${LMS.toPersianDigits(c.total_terms || 1)} ترم</span>
                    <span class="pill pill-gold">${LMS.toPersianDigits(c.hours_per_term || 6)} ساعت کلاس در هر ترم</span>
                    <span class="pill pill-success">${LMS.toPersianDigits(c.students_count || 0)} دانش‌پژوه شرکت‌کننده</span>
                </div>
                <h4 style="margin:16px 0 10px;color:var(--primary)">سرفصل‌های دوره</h4>
                ${renderSyllabusHtml(c.syllabus)}
                <div style="margin-top:18px;text-align:left">
                    <a href="course.php?slug=${encodeURIComponent(c.slug)}" class="btn btn-primary">مشاهده دروس و ثبت‌نام</a>
                </div>
            `;
            LMS.openModal(c.title, html);
        });
    });

    let searchTimer = null;
    $('#public-search').on('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(loadHomeData, 280);
    });
    $('#public-category').on('change', function () {
        activeCategory = $(this).val() || 'all';
        $('#public-cat-strip .cat-tab').removeClass('active')
            .filter(`[data-category="${activeCategory}"]`).addClass('active');
        loadHomeData();
    });

    if ($('#public-courses-grid').length) {
        loadHomeData();
    }

    $('#public-newsletter-form').on('submit', function (e) {
        e.preventDefault();
        const email = ($('#newsletter-email').val() || '').trim();
        if (!email) return;
        LMS.toast('ایمیل شما در خبرنامه علمی سامانه ثبت شد.', 'success');
        $('#newsletter-email').val('');
    });

    // صفحه جزئیات دوره (course.php) — منطبق بر الگوی تصویر نسخه ۰.۵.۲.۰ (با تعداد دانش‌پژوهان و بدون نمایش گروه‌ها)
    const courseKey = $('body').attr('data-course-key') || '';
    const userRole = $('body').data('user-role') || '';
    if (courseKey !== '' && $('#course-detail-container').length) {
        LMS.apiGet('public_course_detail', { slug: courseKey }).done(function (res) {
            if (!res.ok) return;
            const c = res.data.course;
            const classes = c.classes || [];
            const syllabus = Array.isArray(c.syllabus) ? c.syllabus : [];
            const courseInstructors = Array.isArray(c.instructors) ? c.instructors : [];
            const tagsHtml = (c.tags || []).map(t => `<a href="index.php?tag=${encodeURIComponent(t.slug)}#courses-section" class="tag-pill">#${LMS.escapeHtml(t.name)}</a>`).join('');

            const cornerMarksHtml = `
                <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tr" aria-hidden="true">
                <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark tl" aria-hidden="true">
                <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark br" aria-hidden="true">
                <img src="assets/img/kit/lachak-geo.png" alt="" class="ornament-corner-mark bl" aria-hidden="true">
            `;

            const heroArchMedia = c.thumbnail_path
                ? `<img src="${LMS.escapeHtml(c.thumbnail_path)}" alt="${LMS.escapeHtml(c.title)}">`
                : `<div style="position:relative;z-index:1;text-align:center">
                        <div style="width:58px;height:58px;border-radius:14px;border:1.5px solid #94a3b8;display:grid;place-items:center;margin:0 auto;color:#64748b">
                            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                        </div>
                   </div>`;

            const chaptersAccordionHtml = syllabus.length > 0 ? syllabus.map((ch, idx) => {
                const topics = Array.isArray(ch.topics) ? ch.topics : [];
                return `
                    <div class="chapter-accordion ${idx === 0 ? 'open' : ''}">
                        <button type="button" class="chapter-head">
                            <span class="post-number-badge" style="margin-right:0">${pad2Fa(idx + 1)}</span>
                            <span class="chapter-head-title">${LMS.escapeHtml(ch.title || ('فصل ' + LMS.toPersianDigits(idx + 1)))}</span>
                            <span class="pill">(${LMS.toPersianDigits(topics.length)} مبحث)</span>
                            <span class="chapter-caret">&#9662;</span>
                        </button>
                        <div class="chapter-body">
                            ${topics.map((tp, tIdx) => `
                                <div class="chapter-topic-row">
                                    <span>${LMS.toPersianDigits(tIdx + 1)}. ${LMS.escapeHtml(tp)}</span>
                                    <span class="pill pill-primary">جلسه آموزشی</span>
                                </div>
                            `).join('') || '<div style="color:var(--slate-600);font-size:0.86rem">جزئیات مباحث این فصل به زودی منتشر می‌شود.</div>'}
                        </div>
                    </div>
                `;
            }).join('') : '<div style="color:var(--slate-600)">سرفصل‌های تفصیلی به زودی منتشر می‌شود.</div>';

            const courseTeachersHtml = courseInstructors.length > 0 ? `
                <div class="teachers-grid" style="grid-template-columns:repeat(auto-fit, minmax(150px, 1fr))">
                    ${courseInstructors.map(inst => {
                        const av = inst.avatar_path
                            ? `<img src="${LMS.escapeHtml(inst.avatar_path)}" alt="${LMS.escapeHtml(inst.full_name)}" class="teacher-avatar">`
                            : `<div class="teacher-avatar">${svgTeacherBust}</div>`;
                        return `
                            <article class="teacher-card-minimal btn-course-teacher" data-name="${LMS.escapeHtml(inst.full_name)}" data-bio="${LMS.escapeHtml(inst.bio || '')}">
                                <div class="teacher-avatar-ring" style="width:82px;height:82px">${av}</div>
                                <h3 class="teacher-name" style="font-size:0.94rem">${LMS.escapeHtml(inst.full_name)}</h3>
                            </article>
                        `;
                    }).join('')}
                </div>
            ` : '<div style="color:var(--slate-600)">اساتید این دوره پس از شروع ترم معرفی می‌شوند.</div>';

            let classesHtml = '<div style="color:var(--slate-600)">در حال حاضر درسی برای این دوره تعریف نشده است.</div>';
            if (classes.length > 0) {
                classesHtml = classes.map(cl => {
                    const st = classStatusMap[cl.status] || { text: cl.status, cls: 'pill' };
                    return `
                        <div class="session-card" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:14px">
                            <div>
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:6px">
                                    <strong style="color:var(--primary)">${LMS.escapeHtml(cl.title)}</strong>
                                    <span class="pill ${st.cls}">${st.text}</span>
                                    <span class="pill pill-primary">ترم: ${LMS.escapeHtml(cl.term_title)}</span>
                                </div>
                                <div style="font-size:0.86rem;color:var(--slate-600)">
                                    استاد: <strong>${LMS.escapeHtml(cl.instructor_name || 'تعیین نشده')}</strong> |
                                    زمان‌بندی: <strong>${LMS.escapeHtml(cl.schedule_text)}</strong> |
                                    جلسات: ${LMS.toPersianDigits(cl.sessions_count)} |
                                    ظرفیت: ${LMS.toPersianDigits(cl.enrolled_count)} / ${LMS.toPersianDigits(cl.capacity)}
                                </div>
                            </div>
                            <div>
                                ${userRole === 'student'
                                    ? `<button type="button" class="btn btn-primary btn-sm btn-enroll-class" data-class-id="${cl.id}">ثبت‌نام در این درس</button>`
                                    : (userRole
                                        ? `<a href="panel.php" class="btn btn-outline btn-sm">مدیریت در پنل</a>`
                                        : `<a href="login.php" class="btn btn-primary btn-sm">ورود و ثبت‌نام</a>`)}
                            </div>
                        </div>
                    `;
                }).join('');
            }

            const html = `
                <section class="course-hero-box">
                    ${cornerMarksHtml}
                    <div class="hero-split" style="gap:30px">
                        <div>
                            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
                                <span class="pill pill-gold">${levelMap[c.level] || 'عمومی'}</span>
                                <span class="pill pill-success">در حال برگزاری</span>
                                <span class="pill pill-primary">${LMS.escapeHtml(c.code)}</span>
                            </div>
                            <h1 class="hero-title" style="font-size:clamp(1.55rem, 2.7vw, 2.2rem)">${LMS.escapeHtml(c.title)}</h1>
                            <p class="hero-subtitle" style="margin-bottom:18px">${LMS.escapeHtml(c.short_description || c.description || '')}</p>
                            <div style="display:flex;gap:10px;flex-wrap:wrap">
                                <span class="pill">${LMS.toPersianDigits(c.total_terms || 1)} ترم • ${LMS.toPersianDigits(c.hours_per_term || 6)} ساعت در ترم</span>
                                <span class="pill">${LMS.toPersianDigits(c.total_sessions_count || classes.length)} جلسه / درس فعال</span>
                                <span class="pill pill-primary"><strong>${LMS.toPersianDigits(c.students_count || 0)} دانش‌پژوه</strong></span>
                            </div>
                        </div>

                        <div class="hero-arch-wrap">
                            <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament right" aria-hidden="true">
                            <img src="assets/img/kit/lachak-eslimi.png" alt="" class="arch-corner-ornament left" aria-hidden="true">
                            <div class="arch-slider-box">
                                <div class="arch-media" style="height:240px">
                                    ${heroArchMedia}
                                    ${mihrabSvgOverlay}
                                </div>
                                <div class="arch-caption-bar" style="justify-content:center">
                                    <span class="arch-caption-sub">پیش‌نمایش و معرفی دوره • ${LMS.escapeHtml(c.category)}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <div class="course-detail-layout">
                    <div>
                        <div class="course-tabs-bar">
                            <button type="button" class="course-tab-btn active" data-jump="#sec-intro">معرفی دوره</button>
                            <button type="button" class="course-tab-btn" data-jump="#sec-syllabus">سرفصل‌ها و جلسات</button>
                            <button type="button" class="course-tab-btn" data-jump="#sec-teachers">اساتید دوره</button>
                            <button type="button" class="course-tab-btn" data-jump="#sec-classes">درس‌ها و ثبت‌نام</button>
                        </div>

                        <div class="ornament-panel" id="sec-intro" style="margin-bottom:20px">
                            ${cornerMarksHtml}
                            <h3 class="card-title">معرفی کامل دوره</h3>
                            <div style="color:var(--slate-600);line-height:1.95;white-space:pre-line">${LMS.escapeHtml(c.description || c.short_description || '')}</div>
                        </div>

                        <div class="ornament-panel" id="sec-syllabus" style="margin-bottom:20px">
                            ${cornerMarksHtml}
                            <h3 class="card-title">سرفصل‌ها و جلسات دوره</h3>
                            ${chaptersAccordionHtml}
                        </div>

                        <div class="ornament-panel" id="sec-teachers" style="margin-bottom:20px">
                            ${cornerMarksHtml}
                            <h3 class="card-title">اساتید دوره</h3>
                            ${courseTeachersHtml}
                        </div>

                        <div class="ornament-panel" id="sec-classes">
                            ${cornerMarksHtml}
                            <h3 class="card-title">درس‌ها و ترم‌های ارائه‌شده</h3>
                            ${classesHtml}
                        </div>
                    </div>

                    <aside>
                        <div class="side-crest-card">
                            <div class="side-crest-top">
                                <span style="font-size:0.84rem;font-weight:800;color:#f5d892">ثبت‌نام و شرکت در دوره</span>
                            </div>
                            <div class="side-crest-body">
                                <div style="padding:10px 14px;border:1px solid var(--border);border-radius:12px;text-align:center;margin-bottom:14px;background:#fafbfd">
                                    <span style="font-size:0.86rem;color:var(--slate-600)">وضعیت دوره:</span>
                                    <strong style="color:var(--accent)"> ثبت‌نام باز ویژه دانش‌پژوهان</strong>
                                    <div style="font-size:0.78rem;color:var(--slate-600);margin-top:6px">
                                        تشکیل گروه‌ها به تفکیک جنسیت (برادران و خواهران) • حداقل نفرات گروه: <strong>${LMS.toPersianDigits(c.min_group_size || 5)} نفر</strong>
                                    </div>
                                </div>
                                ${(() => {
                                    if (!userRole) {
                                        return `<a href="login.php" class="btn btn-primary" style="width:100%;margin-bottom:10px">ثبت‌نام و درخواست شرکت در دوره</a>`;
                                    }
                                    if (userRole === 'student') {
                                        const mr = c.my_request;
                                        if (mr && mr.status === 'pending') {
                                            return `<div class="alert alert-info" style="margin-bottom:10px;text-align:center">درخواست شما ثبت شده و در انتظار تکمیل ظرفیت گروه است.</div>`;
                                        }
                                        if (mr && mr.status === 'grouped') {
                                            return `<div class="alert alert-success" style="margin-bottom:10px;text-align:center">شما در گروه «${LMS.esc(mr.group_title || 'تخصیص‌یافته')}» عضو شده‌اید. <a href="panel.php#classes" style="font-weight:800;text-decoration:underline">مشاهده در پنل</a></div>`;
                                        }
                                        return `<button type="button" class="btn btn-primary js-request-course" data-course-id="${c.id}" style="width:100%;margin-bottom:10px">درخواست شرکت در دوره</button>`;
                                    }
                                    return `<a href="panel.php#study_groups" class="btn btn-primary" style="width:100%;margin-bottom:10px">مدیریت گروه‌ها و درخواست‌ها</a>`;
                                })()}
                                <a href="#sec-syllabus" class="btn btn-outline" style="width:100%">مشاهده سرفصل‌های دوره</a>

                                <ul class="feature-check-list">
                                    <li><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> گروه‌بندی جداگانه برادران و خواهران</li>
                                    <li><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> دسترسی به صوت جلسات آفلاین و اتاق آنلاین الوکام</li>
                                    <li><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> نظام آموزشی ${LMS.toPersianDigits(c.total_terms || 1)} ترمی (${LMS.toPersianDigits(c.hours_per_term || 6)} ساعت/ترم)</li>
                                    <li><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> صدور خودکار گواهی پایان ترم پس از قبولی</li>
                                </ul>
                            </div>
                        </div>

                        <div class="ornament-panel">
                            ${cornerMarksHtml}
                            <h4 class="card-title" style="font-size:0.96rem">مشخصات و برچسب‌های دوره</h4>
                            <div style="display:flex;flex-direction:column;gap:10px;font-size:0.84rem;color:var(--slate-600);margin-bottom:12px">
                                <div style="display:flex;justify-content:space-between;padding:8px 10px;background:#f8fafc;border-radius:10px">
                                    <span>دانش‌پژوهان شرکت‌کننده:</span>
                                    <strong style="color:var(--primary)">${LMS.toPersianDigits(c.students_count || 0)} نفر</strong>
                                </div>
                                <div style="display:flex;justify-content:space-between;padding:8px 10px;background:#f8fafc;border-radius:10px">
                                    <span>تعداد ترم و ساعات:</span>
                                    <strong style="color:var(--primary)">${LMS.toPersianDigits(c.total_terms || 1)} ترم / ${LMS.toPersianDigits(c.hours_per_term || 6)} ساعت</strong>
                                </div>
                                <div style="display:flex;justify-content:space-between;padding:8px 10px;background:#f8fafc;border-radius:10px">
                                    <span>حداقل نفرات هر گروه:</span>
                                    <strong style="color:var(--primary)">${LMS.toPersianDigits(c.min_group_size || 5)} نفر</strong>
                                </div>
                            </div>
                            ${tagsHtml ? `<div class="tags-bar">${tagsHtml}</div>` : ''}
                        </div>
                    </aside>
                </div>
            `;
            $('#course-detail-container').html(html);
        });

        $(document).on('click', '.js-request-course', function () {
            const $btn = $(this);
            const courseId = $btn.data('course-id');
            $btn.prop('disabled', true);
            LMS.apiPost('course_request_submit', { course_id: courseId }).done(function (res) {
                if (res.ok) {
                    LMS.toast(res.message, 'success');
                    $btn.replaceWith(`<div class="alert alert-info" style="margin-bottom:10px;text-align:center">درخواست شما ثبت شده و در انتظار تکمیل ظرفیت گروه است.</div>`);
                } else {
                    $btn.prop('disabled', false);
                }
            }).fail(() => $btn.prop('disabled', false));
        });

        $(document).on('click', '.chapter-head', function () {
            $(this).closest('.chapter-accordion').toggleClass('open');
        });

        $(document).on('click', '.course-tab-btn', function () {
            $('.course-tab-btn').removeClass('active');
            $(this).addClass('active');
            const target = $($(this).data('jump'));
            if (target.length) {
                $('html, body').animate({ scrollTop: target.offset().top - 90 }, 260);
            }
        });

        $(document).on('click', '.btn-course-teacher', function () {
            const name = $(this).data('name');
            const bio = $(this).data('bio');
            LMS.openModal('پروفایل استاد', `
                <h3 style="margin-top:0;color:var(--primary)">${LMS.escapeHtml(name)}</h3>
                <div style="padding:12px 14px;background:var(--primary-soft);border-radius:12px;font-size:0.9rem">
                    ${LMS.escapeHtml(bio || 'استاد دروس تخصصی در این دوره آموزشی')}
                </div>
            `);
        });

        $(document).on('click', '.btn-enroll-class', function () {
            const classId = $(this).data('class-id');
            const $btn = $(this).prop('disabled', true);
            LMS.apiPost('enroll_student', { class_id: classId }).done(function (res) {
                if (res.ok) {
                    LMS.toast(res.message, 'success');
                    $btn.text('ثبت‌نام شد • ورود به پنل').removeClass('btn-primary').addClass('btn-success')
                        .off('click').on('click', () => { window.location.href = 'panel.php'; });
                }
            }).always(() => $btn.prop('disabled', false));
        });
    }

    // صفحه پست: رندر درخت دیدگاه‌ها و پاسخ‌ها + ثبت دیدگاه جدید
    const $commentsList = $('#post-comments-list');
    if ($commentsList.length) {
        const isLoggedIn = $('body').attr('data-logged-in') === '1';

        function renderCommentTree(nodes) {
            if (!Array.isArray(nodes) || nodes.length === 0) {
                return '';
            }
            return nodes.map(cm => `
                <div class="comment-item" id="comment-${cm.id}">
                    <div class="comment-header">
                        <div class="comment-author">
                            <span>${LMS.escapeHtml(cm.author_name)}</span>
                            <span class="pill pill-gold" style="font-size:0.72rem">${roleLabelMap[cm.author_role] || 'عضو'}</span>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px">
                            <span style="font-size:0.76rem;color:var(--slate-400)">${LMS.escapeHtml(cm.created_at || '')}</span>
                            ${isLoggedIn ? `<button type="button" class="btn btn-outline btn-sm js-reply-comment" data-id="${cm.id}" data-author="${LMS.escapeHtml(cm.author_name)}">پاسخ</button>` : ''}
                        </div>
                    </div>
                    <div style="color:var(--slate-800);font-size:0.92rem;white-space:pre-line">${LMS.escapeHtml(cm.content)}</div>
                    ${cm.replies && cm.replies.length > 0 ? `<div class="comment-replies">${renderCommentTree(cm.replies)}</div>` : ''}
                </div>
            `).join('');
        }

        let initialComments = [];
        try {
            initialComments = JSON.parse($commentsList.attr('data-initial-comments') || '[]');
        } catch (e) { initialComments = []; }

        if (initialComments.length === 0) {
            $commentsList.html('<div style="text-align:center;color:var(--slate-600);padding:14px">هنوز دیدگاهی تایید و منتشر نشده است. اولین نفر باشید!</div>');
        } else {
            $commentsList.html(renderCommentTree(initialComments));
        }

        $(document).on('click', '.js-reply-comment', function () {
            const pid = $(this).data('id');
            const author = $(this).data('author');
            $('#comment-parent-id').val(pid);
            $('#reply-target-name').text(author);
            $('#reply-banner').css('display', 'flex');
            $('#comment-content').focus();
        });

        $('#cancel-reply-btn').on('click', function () {
            $('#comment-parent-id').val('');
            $('#reply-banner').hide();
        });

        $('#comment-submit-form').on('submit', function (e) {
            e.preventDefault();
            const $btn = $(this).find('button[type="submit"]').prop('disabled', true);
            LMS.apiPost('comment_submit', {
                post_id: $(this).find('[name="post_id"]').val(),
                parent_id: $('#comment-parent-id').val() || null,
                content: $('#comment-content').val()
            }).done(function (res) {
                if (res.ok) {
                    LMS.toast(res.message, 'success');
                    $('#comment-content').val('');
                    $('#comment-parent-id').val('');
                    $('#reply-banner').hide();
                }
            }).always(() => $btn.prop('disabled', false));
        });
    }

    // ناوبری موبایل/تبلت، آکاردئون فوتر موبایل و کپی لینک اشتراک‌گذاری
    $('#mobile-public-menu-btn').on('click', function () {
        const $drawer = $('#mobile-public-drawer');
        const open = $drawer.toggleClass('open').hasClass('open');
        $(this).attr('aria-expanded', open ? 'true' : 'false');
        $drawer.attr('aria-hidden', open ? 'false' : 'true');
    });

    $(document).on('click', '.footer-acc-btn', function () {
        if (window.innerWidth > 640) return;
        $(this).closest('.footer-col-accordion').toggleClass('open');
    });

    $(document).on('click', '.js-copy-post-link', function () {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(window.location.href).then(() => {
                LMS.toast('نشانی مطلب در حافظه کپی شد.', 'success');
            });
        } else {
            LMS.toast(window.location.href, 'info');
        }
    });

    // فیلتر، جستجو و صفحه‌بندی AJAX صفحه همه مطالب (posts.php)
    if ($('body').attr('data-archive-page') === '1') {
        const archParams = new URLSearchParams(window.location.search);
        let archCat = archParams.get('category') || 'all';
        let archTag = archParams.get('tag') || '';
        let archSort = $('#archive-sort').val() || 'newest';
        let archPage = Number(archParams.get('page') || 1);
        let archTimer = null;

        function fetchArchivePosts() {
            const search = ($('#archive-search').val() || '').trim();
            LMS.apiGet('public_posts', {
                search,
                category: archCat,
                tag: archTag,
                sort: archSort,
                page: archPage,
                per_page: 6
            }).done(res => {
                if (!res.ok) return;
                const d = res.data || {};
                const items = d.items || [];
                const $grid = $('#archive-posts-grid');

                if (!items.length) {
                    $grid.html('<div class="card" style="grid-column:1/-1;text-align:center;color:var(--slate-600)">مطلبی با این مشخصات یافت نشد.</div>');
                } else {
                    $grid.html(items.map(p => {
                        const thumb = p.thumbnail_path
                            ? `<img src="${LMS.escapeHtml(p.thumbnail_path)}" alt="${LMS.escapeHtml(p.title)}">`
                            : `<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>`;
                        const actionLink = p.attachment_path
                            ? `<a href="${LMS.escapeHtml(p.attachment_path)}" download class="archive-pdf-link">دریافت PDF</a>`
                            : `<a href="post.php?slug=${encodeURIComponent(p.slug)}" class="archive-pdf-link">مطالعه &larr;</a>`;
                        return `
                            <article class="archive-post-card">
                                <a href="post.php?slug=${encodeURIComponent(p.slug)}" class="archive-post-thumb">${thumb}</a>
                                <div class="archive-post-body">
                                    <h3 class="archive-post-title"><a href="post.php?slug=${encodeURIComponent(p.slug)}">${LMS.escapeHtml(p.title)}</a></h3>
                                    <div style="font-size:0.78rem;color:var(--slate-600)">${LMS.escapeHtml(p.category || '')} • ${LMS.toPersianDigits(p.reading_minutes || 5)} دقیقه مطالعه</div>
                                    <div class="archive-post-footer">
                                        <span>${LMS.escapeHtml(p.author_name || 'تحریریه')}</span>
                                        ${actionLink}
                                    </div>
                                </div>
                            </article>
                        `;
                    }).join(''));
                }

                const totalPages = Math.max(1, Number(d.total_pages || 1));
                let pgHtml = '';
                for (let i = 1; i <= totalPages; i++) {
                    pgHtml += `<button type="button" class="page-num-btn js-arch-page ${i === Number(d.page || 1) ? 'active' : ''}" data-page="${i}">${LMS.toPersianDigits(i)}</button>`;
                }
                $('#archive-pagination').html(pgHtml);
            });
        }

        $('#archive-search').on('input', function () {
            clearTimeout(archTimer);
            archPage = 1;
            archTimer = setTimeout(fetchArchivePosts, 260);
        });

        $('#archive-sort').on('change', function () {
            archSort = $(this).val();
            archPage = 1;
            fetchArchivePosts();
        });

        $(document).on('click', '.js-arch-cat', function () {
            $('.js-arch-cat').removeClass('active');
            $(this).addClass('active');
            archCat = $(this).data('cat') || 'all';
            archPage = 1;
            fetchArchivePosts();
        });

        $(document).on('click', '.js-arch-tag', function () {
            const tg = $(this).data('tag') || '';
            if (archTag === tg) {
                archTag = '';
                $(this).removeClass('active');
            } else {
                $('.js-arch-tag').removeClass('active');
                archTag = tg;
                $(this).addClass('active');
            }
            archPage = 1;
            fetchArchivePosts();
        });

        $(document).on('click', '.js-arch-page', function () {
            archPage = Number($(this).data('page') || 1);
            fetchArchivePosts();
            const topEl = document.getElementById('archive-posts-list');
            if (topEl) topEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }
});
