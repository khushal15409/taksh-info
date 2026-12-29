/* The banner carousels (<x-banner-carousel>): auto-slides, dots, and banner videos that play only while they are on screen. */
ready(() => {
    // every banner carousel (top, middle and bottom slots) slides on its own
    qsa("[data-carousel]").forEach(slider => {
        const slides = qsa(".hero-slide", slider), dots = qsa("[data-slide]", slider);
        let at = 0, timer = null, inView = false;
        const still = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        // a banner video plays (without sound) only while its slide is the one on screen
        const playShown = () => slides.forEach((s, n) => {
            const v = qs("[data-banner-video]", s);
            if (!v) return;
            if (n === at && inView && !still) v.play().catch(() => {}); else v.pause();
        });
        const show = i => {
            at = (i + slides.length) % slides.length;
            slides.forEach((s, n) => s.classList.toggle("is-active", n === at));
            dots.forEach((d, n) => d.classList.toggle("is-active", n === at));
            playShown();
        };
        const start = () => { stop(); if (slides.length > 1 && !still) timer = setInterval(() => show(at + 1), 4500); };
        const stop = () => { if (timer) clearInterval(timer); timer = null; };
        dots.forEach(d => d.addEventListener("click", e => { e.preventDefault(); show(Number(d.dataset.slide)); start(); }));
        ["mouseenter", "touchstart", "focusin"].forEach(ev => slider.addEventListener(ev, stop, { passive: true }));
        ["mouseleave", "touchend", "focusout"].forEach(ev => slider.addEventListener(ev, start, { passive: true }));
        if (qs("[data-banner-video]", slider)) new IntersectionObserver(([entry]) => { inView = entry.isIntersecting; playShown(); }, { threshold: .4 }).observe(slider);
        start();
    });
});
