/* The offer popup of the app's home screen: the offers the admin shows as a popup (printed in the page by catalog/home), one per visit.
   "once" and "daily" are remembered in this browser; an offer the admin edits has a new version, so it is shown again. */
const OfferPopup = (() => {
    const KEY = "taksh_offer_popups";
    const LINKS = { shop: () => null, none: () => null, cart: () => url("cart"), refer: () => url("profile", { tab: "refer" }), coupons: () => url("profile", { tab: "coupons" }), wallet: () => url("wallet") };
    const today = () => new Date().toDateString();

    function seen() { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch (err) { return {}; } }
    function remember(offers, offer) {
        const kept = Object.fromEntries(Object.entries(seen()).filter(([v]) => offers.some(o => o.version === v)));   // forget offers that are over
        kept[offer.version] = today();
        try { localStorage.setItem(KEY, JSON.stringify(kept)); } catch (err) { /* private window: it may show again */ }
    }
    const due = (o, shown) => o.frequency === "always" || !shown[o.version] || (o.frequency === "daily" && shown[o.version] !== today());

    function show(o) {
        const back = document.activeElement, link = (LINKS[o.cta_action] || LINKS.none)();
        const line = (text, cls) => text ? `<p class="${cls}">${esc(text)}</p>` : "";
        const root = document.createElement("div");
        root.className = "offer-popup fade-in";
        root.innerHTML = `
            <div class="offer-card" role="dialog" aria-modal="true" aria-label="${esc(o.title || o.headline || "Offer")}" style="--o1:${esc(o.colors[0])};--o2:${esc(o.colors[1])}">
                <button type="button" data-close class="offer-close" aria-label="Close"><i data-lucide="x" class="w-5 h-5"></i></button>
                <span class="offer-icon"><i data-lucide="${esc(o.icon)}" class="w-10 h-10"></i></span>
                ${line(o.badge_text, "offer-badge")}
                ${line(o.headline, "text-xl font-extrabold mt-4")}
                ${line(o.highlight, "text-4xl font-black leading-tight break-words")}
                ${line(o.subtitle, "text-sm font-semibold text-white/90 mt-2")}
                ${o.coupon_code ? `<button type="button" data-code class="offer-code"><b>${esc(o.coupon_code)}</b><span>Copy</span></button>` : ""}
                ${link ? `<a href="${esc(link)}" class="offer-cta">${esc(o.cta_label || "View")}</a>` : `<button type="button" data-close class="offer-cta">${esc(o.cta_label || "OK")}</button>`}
                ${line(o.note, "text-[11px] text-white/80 mt-3")}
            </div>`;

        const close = () => { root.remove(); document.removeEventListener("keydown", onKey); if (back && back.focus) back.focus(); };
        const onKey = e => {
            if (e.key === "Escape") return close();
            if (e.key !== "Tab") return;
            const stops = qsa("button, a", root), first = stops[0], end = stops[stops.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); end.focus(); }
            else if (!e.shiftKey && document.activeElement === end) { e.preventDefault(); first.focus(); }
        };
        root.addEventListener("click", async e => {
            if (e.target === root || e.target.closest("[data-close]")) return close();
            if (e.target.closest("[data-code]")) {
                try { await navigator.clipboard.writeText(o.coupon_code); toast("Copied: " + o.coupon_code); } catch (err) { toast("Could not copy - please copy it by hand", "error"); }
            }
        });
        document.addEventListener("keydown", onKey);
        document.body.appendChild(root);
        refreshIcons();
        qs(".offer-cta", root).focus();
    }

    ready(() => {
        const data = qs("#offer-popups");
        if (!data) return;
        const offers = JSON.parse(data.textContent), shown = seen(), offer = offers.find(o => due(o, shown));
        if (offer) setTimeout(() => { remember(offers, offer); show(offer); }, 800);
    });
    return { show };
})();
