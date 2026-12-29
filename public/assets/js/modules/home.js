/* Home page (server-rendered): the "Google Play soon" badge, and the newsletter form. */
ready(() => {
    qsa("[data-play-badge]").forEach(el => { el.innerHTML = playBadge(); });
    const form = qs("#newsletter-form");
    if (form) form.addEventListener("submit", e => {
        e.preventDefault();
        const email = e.target.email.value.trim();
        if (!/^\S+@\S+\.\S+$/.test(email)) return toast("Enter a valid email address", "error");
        e.target.reset();
        toast("🎉 Subscribed! Festive offers are on the way.");
    });
    refreshIcons();
});
