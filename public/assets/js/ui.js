/* TakshAllInOne - shared browser code: helpers, toast, modal, the header's live numbers, product search suggestions, the delivery-location
   and language/theme dialogs. (The pages, header and footer themselves are rendered by the server.) */

const ROOT = document.body.dataset.root || "";
const PAGE = document.body.dataset.page || "home";

// Page paths (what url("name") builds); they mirror routes/web.php
const PAGES = {
    home: "", listing: "shop", product: "product", cart: "cart", checkout: "checkout", tracking: "tracking", profile: "profile", notifications: "notifications",
    services: "services", wishlist: "wishlist", privacy: "privacy-policy", terms: "terms", login: "login", wallet: "wallet", help: "help", about: "about",
    refund: "refund-policy", delivery: "join/delivery-partner", vendor: "join/vendor", devrequest: "development-request", returns: "return",
    payresult: "payment/result", sales: "sales", orderplaced: "order/placed", orderpay: "order/pay"
};

// ---------- Helpers ----------
function url(page, params, hash) {
    let u = ROOT + PAGES[page];
    const q = params ? new URLSearchParams(params).toString() : "";
    if (q) u += "?" + q;
    return u + (hash || "");
}
const qs = (sel, root = document) => root.querySelector(sel);
const qsa = (sel, root = document) => Array.from(root.querySelectorAll(sel));
const money = (n) => "₹" + Math.round(n).toLocaleString("en-IN");
const money2 = (n) => "₹" + Number(n).toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const esc = (s) => String(s).replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
function ready(fn) {
    if (document.readyState !== "loading") fn();
    else document.addEventListener("DOMContentLoaded", fn);
}
function refreshIcons() { if (window.lucide) lucide.createIcons(); }
const lang = () => (document.documentElement.lang === "hi" ? "hi" : "en");
function applyTheme() { document.documentElement.classList.remove("dark"); }   // the site has one (light) theme

// ---------- Toast ----------
function toast(message, type = "success") {
    let box = qs("#toast-container");
    if (!box) {
        box = document.createElement("div");
        box.id = "toast-container";
        box.className = "fixed top-4 left-1/2 -translate-x-1/2 z-[90] flex flex-col items-center space-y-2 pointer-events-none w-[calc(100%-2rem)] max-w-sm";
        document.body.appendChild(box);
    }
    const el = document.createElement("div");
    const tone = type === "error" ? "border-red-400/40 text-red-200" : "border-yellow-500/30 text-yellow-300";
    el.className = `toast-in bg-gray-900 ${tone} text-xs font-bold px-4 py-3 rounded-2xl shadow-2xl border pointer-events-auto text-center max-w-full`;
    el.textContent = message;
    box.appendChild(el);
    setTimeout(() => { el.classList.add("opacity-0", "transition"); setTimeout(() => el.remove(), 300); }, 2800);
}

// ---------- Modal (built in the browser: the address, location and preferences dialogs; server pages use <x-modal>) ----------
const Modal = {
    open({ title, body, wide = false }) {
        this.close();
        const root = document.createElement("div");
        root.id = "modal-root";
        root.className = "fixed inset-0 z-[80] bg-black/60 backdrop-blur-sm flex items-center justify-center p-4 fade-in";
        root.innerHTML = `
            <div class="bg-white rounded-3xl ${wide ? "max-w-3xl" : "max-w-lg"} w-full max-h-[90vh] overflow-y-auto shadow-2xl" role="dialog" aria-modal="true">
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 sticky top-0 bg-white rounded-t-3xl z-10">
                    <h3 class="font-extrabold text-lg text-gray-900">${esc(title)}</h3>
                    <button data-modal-close class="w-8 h-8 rounded-full hover:bg-gray-100 text-gray-500 flex items-center justify-center" aria-label="Close">✕</button>
                </div>
                <div class="p-6">${body}</div>
            </div>`;
        root.addEventListener("click", e => { if (e.target === root || e.target.closest("[data-modal-close]")) Modal.close(); });
        document.body.appendChild(root);
        document.body.classList.add("overflow-hidden");
        refreshIcons();
        return root;
    },
    close() {
        const root = qs("#modal-root");
        if (root) root.remove();
        document.body.classList.remove("overflow-hidden");
    }
};
document.addEventListener("keydown", e => { if (e.key === "Escape") Modal.close(); });

function emptyState({ emoji, title, text, ctaLabel, ctaHref }) {
    return `<div class="text-center py-16 space-y-4">
        <div class="w-28 h-28 mx-auto bg-orange-100 rounded-full flex items-center justify-center text-5xl">${emoji}</div>
        <h2 class="text-2xl font-extrabold text-gray-900">${title}</h2>
        <p class="text-sm text-gray-500 max-w-sm mx-auto">${text}</p>
        ${ctaLabel ? `<a href="${ctaHref}" class="inline-block bg-brand-500 hover:bg-brand-600 text-white font-bold text-sm px-6 py-3 rounded-2xl shadow">${ctaLabel}</a>` : ""}
    </div>`;
}

// ---------- The header's live numbers ----------
function updateHeader() {
    const t = Cart.totals();
    const set = (id, v) => { const el = qs("#" + id); if (el) el.textContent = v; };
    set("hdr-cart-count", t.count);
    set("hdr-cart-total", money(t.total));
    set("hdr-wish-count", Wishlist.count());
    // the "Deliver to" chip is drawn by the server (the place Quick delivers to), so the header and the Quick page always agree
    const cc = qs("#hdr-cart-count"); if (cc) cc.classList.toggle("hidden", t.count === 0);
    const wc = qs("#hdr-wish-count"); if (wc) wc.classList.toggle("hidden", Wishlist.count() === 0);
    const dot = qs("#hdr-notif-dot"); if (dot) dot.classList.toggle("hidden", NotifBadge.count() === 0);
}

// ---------- App "coming soon" ----------
// Placeholder badge (not the official Google artwork) - swap for the official badge + Play Store link at launch.
function playBadge(cls = "") {
    return `<span class="relative inline-flex items-center gap-3 bg-black text-white rounded-xl pl-3 pr-5 py-2 border border-gray-600 ${cls}">
        <svg viewBox="0 0 24 24" class="w-7 h-7 shrink-0" aria-hidden="true"><path fill="#00D7FE" d="M3.6 2.3 13.3 12 3.6 21.7a1.5 1.5 0 0 1-.6-1.2V3.5c0-.5.2-.9.6-1.2z"/><path fill="#00F076" d="m16.5 8.8-3.2 3.2L3.6 2.3a1.5 1.5 0 0 1 1.6.1z"/><path fill="#FF3A44" d="m16.5 15.2-11.3 6.4a1.5 1.5 0 0 1-1.6.1l9.7-9.7z"/><path fill="#FFD500" d="m20.3 10.8-3.8-2 -3.2 3.2 3.2 3.2 3.8-2.1c1-.6 1-1.7 0-2.3z"/></svg>
        <span class="text-left leading-tight"><span class="block text-[9px] uppercase tracking-wider text-gray-300">Get it on</span><span class="block text-base font-bold">Google Play</span></span>
        <span class="absolute -top-2 -right-2 bg-brand-500 text-white text-[9px] font-extrabold uppercase tracking-wider px-2 py-0.5 rounded-full shadow">Soon</span>
    </span>`;
}

// "Notify me" forms (any <form data-notify-form>) - kept in this browser until a launch list exists
document.addEventListener("submit", e => {
    const form = e.target.closest("[data-notify-form]");
    if (!form) return;
    e.preventDefault();
    const v = form.elements.contact.value.trim();
    if (!/^\S+@\S+\.\S+$/.test(v) && !/^\+?[\d\s-]{10,14}$/.test(v)) return toast("Enter a valid email or mobile number", "error");
    if (!Prefs.state.notify.includes(v)) Prefs.state.notify.push(v);
    Prefs.save();
    form.reset();
    toast("🔔 You're on the list! We'll notify you when the app launches.");
});

// ---------- Search suggestions ----------
function initSearch() {
    const form = qs("#search-form");
    if (!form) return;
    const input = qs("#search-input");
    const popup = qs("#search-popup");
    // a long placeholder is cut off on a phone: use a short one there
    const longHint = input.placeholder, phone = matchMedia("(max-width: 639px)");
    const hint = () => { input.placeholder = phone.matches ? "Search products, services..." : longHint; };
    hint(); if (phone.addEventListener) phone.addEventListener("change", hint);
    const initial = new URLSearchParams(location.search).get("q");

    // The search is a POST form (the words never go into the address bar): remember the search, then let the form submit.
    form.addEventListener("submit", () => {
        const q = input.value.trim();
        if (q) { Prefs.state.searches = [q, ...(Prefs.state.searches || []).filter(x => x.toLowerCase() !== q.toLowerCase())].slice(0, 6); Prefs.save(); }
        input.value = q;
    });
    const searchFor = q => { input.value = q; form.requestSubmit(); };

    // Live catalogue: suggestions come from GET /products/search, recent searches from the account when logged in
    let suggestTimer = null, suggestSeq = 0;
    const suggest = (raw) => {
        clearTimeout(suggestTimer);
        suggestTimer = setTimeout(async () => {
            const seq = ++suggestSeq;
            let rows = [];
            try { rows = await Api.search(raw, 6); } catch (e) { /* keep the popup quiet */ }
            if (seq !== suggestSeq || input.value.trim() !== raw) return;     // a newer keystroke won
            popup.innerHTML = (rows.length ? `<p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider px-3 pt-2 pb-1">Products</p>` +
                rows.map(r => `<a href="${url("product", { id: r.id })}" class="flex items-center gap-3 p-2 hover:bg-orange-50 rounded-xl">
                    ${r.image ? `<img src="${esc(r.image)}" alt="" class="w-10 h-10 rounded-lg object-contain bg-orange-50/60">` : `<span class="w-10 h-10 rounded-lg bg-orange-50/60 flex items-center justify-center">🛍️</span>`}
                    <div class="min-w-0 flex-1"><div class="text-xs font-bold text-gray-800 truncate">${esc(r.name)}</div><div class="text-[11px] text-gray-400">${r.brand ? esc(r.brand) : ""}${r.in_stock ? "" : " · Out of stock"}</div></div>
                    <div class="text-xs font-extrabold text-brand-600">${money(r.price)}</div></a>`).join("")
                : `<div class="p-4 text-xs text-gray-400">No products found matching "${esc(raw)}"</div>`) +
                `<button type="button" data-search="${esc(raw)}" class="block w-full text-center text-xs font-bold text-brand-600 py-2.5 hover:underline">See all results for "${esc(raw)}"</button>`;
            popup.classList.remove("hidden");
        }, 250);
    };

    // Recent searches (shown when the empty box is focused)
    const showRecent = async () => {
        let list = Prefs.state.searches || [];
        if (Auth.loggedIn) { try { list = await Api.recentSearches(); } catch (e) { /* fall back to this browser's list */ } }
        if (input.value.trim() || !list.length) return;
        popup.innerHTML = `<div class="flex items-center justify-between px-3 pt-2 pb-1"><p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Recent searches</p><button type="button" data-clear-searches class="text-[10px] font-bold text-brand-600 hover:underline">Clear</button></div>` +
            list.map(q => `<button type="button" data-search="${esc(q)}" class="w-full text-left flex items-center gap-3 p-2.5 hover:bg-orange-50 rounded-xl text-sm font-semibold text-gray-700"><i data-lucide="history" class="w-4 h-4 text-gray-400"></i>${esc(q)}</button>`).join("");
        popup.classList.remove("hidden"); refreshIcons();
    };
    input.addEventListener("focus", showRecent);
    popup.addEventListener("click", e => { const s = e.target.closest("[data-search]"); if (s) { searchFor(s.dataset.search); return; } if (e.target.closest("[data-clear-searches]")) { Prefs.state.searches = []; Prefs.save(); popup.classList.add("hidden"); } });

    input.addEventListener("input", () => {
        const q = input.value.trim().toLowerCase();
        if (!q) { popup.classList.add("hidden"); showRecent(); return; }
        suggest(input.value.trim());
    });
    document.addEventListener("click", e => { if (!form.contains(e.target)) popup.classList.add("hidden"); });
}

// ---------- Location + address modals ----------
// Reload after the place changed. A ?pincode= / ?location=saved in the address bar wins over the new place (QuickLocation), so drop them first.
function reloadForNewPlace() {
    const u = new URL(location.href);
    const had = u.searchParams.has("pincode") || u.searchParams.has("location");
    u.searchParams.delete("pincode");
    u.searchParams.delete("location");
    if (had) location.replace(u.toString()); else location.reload();
}

function openLocationModal() {
    if (Auth.loggedIn) return openAddressPicker();
    openPincodeForm();
}

// A signed-in customer picks one of the saved addresses: it becomes the default, and the header, Quick products, the product pages' pincode
// and checkout all follow it.
async function openAddressPicker() {
    const m = Modal.open({ title: "Choose delivery address", body: `<div id="addr-pick" class="space-y-3 text-sm text-gray-400">Loading your addresses…</div>` });
    const host = qs("#addr-pick", m);
    let list = [];
    try { const d = await Api.addresses(); list = [d.default_address, ...d.addresses].filter(Boolean); } catch (e) { /* shown below */ }
    // the server says which saved address the header is using (none when a pincode was typed instead)
    const current = (qs("#hdr-location") || { dataset: {} }).dataset.addressId;
    const on = a => current && String(a.id) === current;
    host.className = "space-y-3";
    host.innerHTML = (list.length ? list.map(a => `<button type="button" data-pick="${a.id}" class="w-full text-left p-3 rounded-2xl border-2 ${on(a) ? "border-brand-500 bg-orange-50/40" : "border-gray-200 hover:border-brand-500"}">
            <span class="flex items-center justify-between gap-2"><span class="font-bold text-gray-800 text-sm">${esc(a.name || (a.type ? a.type[0].toUpperCase() + a.type.slice(1) : "Address"))}</span>${on(a) ? `<span class="text-[10px] font-extrabold uppercase text-brand-600">Delivering here</span>` : ""}</span>
            <span class="block text-xs text-gray-500 mt-1">${esc([a.address_line_1, a.area, a.city].filter(Boolean).join(", "))} - ${esc(a.pincode)}</span></button>`).join("")
        : `<p class="text-sm text-gray-500">You have no saved address yet.</p>`) +
        `<a href="${url("profile", { tab: "addresses" })}" class="block text-center w-full border-2 border-brand-500 text-brand-600 hover:bg-orange-50 font-bold py-2.5 rounded-2xl text-sm">+ Add new address</a>
        <button type="button" data-other-pin class="block w-full text-center text-xs font-bold text-gray-500 hover:text-brand-600 underline">Use another pincode</button>`;
    host.addEventListener("click", async e => {
        if (e.target.closest("[data-other-pin]")) { Modal.close(); return openPincodeForm(); }
        const b = e.target.closest("[data-pick]");
        if (!b) return;
        b.disabled = true;
        try {
            await Api.addressDefault(Number(b.dataset.pick));
            document.cookie = "taksh_loc=; max-age=0; path=/";   // a saved address replaces a pincode typed earlier
            reloadForNewPlace();
        } catch (err) { b.disabled = false; toast(err.message || "Couldn't change the address", "error"); }
    });
}

function openPincodeForm() {
    const m = Modal.open({
        title: "Choose delivery location",
        body: `<form id="loc-form" class="space-y-4">
            <p class="text-sm text-gray-500">Enter your pincode to see delivery options and availability.</p>
            <div><label class="text-xs font-bold text-gray-500">Pincode</label>
                <input name="pincode" maxlength="6" inputmode="numeric" value="${esc((qs("#hdr-location") || { dataset: {} }).dataset.pincode || Prefs.state.pincode)}" class="field mt-1" placeholder="e.g. 380061"></div>
            <div><label class="text-xs font-bold text-gray-500">City</label>
                <input name="city" value="${esc(Prefs.state.city)}" class="field mt-1"></div>
            <button type="button" id="loc-detect" class="w-full border-2 border-brand-500 text-brand-600 hover:bg-orange-50 font-bold py-2.5 rounded-2xl flex items-center justify-center gap-2"><i data-lucide="crosshair" class="w-4 h-4"></i>Use my current location</button>
            <button class="w-full bg-brand-500 hover:bg-brand-600 text-white font-bold py-3 rounded-2xl">Update Location</button></form>`
    });
    qs("#loc-detect", m).addEventListener("click", ev => detectLocation(m, ev.currentTarget));
    let warned = null;   // a pincode Taksh is not open at yet is said once; pressing again browses there anyway
    qs("#loc-form", m).addEventListener("submit", async e => {
        e.preventDefault();
        const f = new FormData(e.target);
        if (!/^\d{6}$/.test(f.get("pincode"))) return toast("Enter a valid 6-digit pincode", "error");
        if (warned !== f.get("pincode")) {
            const at = await Api.goLivePincode(f.get("pincode")).catch(() => null);
            if (at && !at.standard.available && !at.quick.available) { warned = f.get("pincode"); return toast(at.standard.message, "error"); }
        }
        Prefs.state.pincode = f.get("pincode");
        Prefs.state.city = f.get("city").trim() || Prefs.state.city;
        Prefs.save();
        // the server finds Quick products near this place: pincode, plus the coordinates when the place was detected
        const here = m.dataset.lat && m.dataset.lng && m.dataset.pincode === f.get("pincode") ? `${m.dataset.lat},${m.dataset.lng}` : ",";
        document.cookie = `taksh_loc=${f.get("pincode")},${here}; path=/; max-age=31536000; SameSite=Lax`;
        Modal.close();
        toast("📍 Delivery location updated");
        setTimeout(reloadForNewPlace, 400);   // the header and Quick products follow the new place
    });
}

// Browser geolocation + OpenStreetMap reverse lookup to prefill pincode / city (asks permission; manual entry always works)
function detectLocation(modal, btn) {
    if (!navigator.geolocation) return toast("Location is not supported on this browser", "error");
    const label = btn.innerHTML;
    btn.disabled = true; btn.textContent = "Detecting…";
    const reset = () => { btn.disabled = false; btn.innerHTML = label; refreshIcons(); };
    navigator.geolocation.getCurrentPosition(async pos => {
        try {
            const { latitude: la, longitude: lo } = pos.coords;
            // asked through our own /location endpoint (identified, cached) rather than from the browser
            const a = ((await Api.reverseGeocode(la, lo)).place || {}).address || {};
            const form = qs("#loc-form", modal);
            if (a.pincode) form.elements.pincode.value = a.pincode.slice(0, 6);
            Object.assign(modal.dataset, { lat: la, lng: lo, pincode: (a.pincode || "").slice(0, 6) });
            if (a.city) form.elements.city.value = a.city;
            toast("📍 Location detected - review and update");
        } catch (e) { toast("Couldn't look up your address. Please enter your pincode.", "error"); }
        reset();
    }, err => { toast(err.code === 1 ? "Location permission denied. Enter your pincode instead." : "Couldn't detect location", "error"); reset(); }, { timeout: 10000 });
}

// Language preference
function openPrefsModal() {
    const m = Modal.open({
        title: "Preferences",
        body: `<form id="prefs-form" class="space-y-5 text-xs">
            <div><p class="font-bold text-gray-500 mb-2">Language</p><div class="grid grid-cols-2 gap-3">${[["en", "English"], ["hi", "हिन्दी (Hindi)"]].map(([k, l]) => `<label class="flex items-center gap-2 p-3 rounded-xl border-2 border-gray-200 cursor-pointer has-[:checked]:border-brand-500 has-[:checked]:bg-orange-50/40"><input type="radio" name="lang" value="${k}" class="accent-brand-500" ${lang() === k ? "checked" : ""}><span class="font-bold text-gray-700">${l}</span></label>`).join("")}</div>
                <p class="text-[11px] text-gray-400 mt-2">The whole page is shown in the language you choose.</p></div>
            <button class="w-full bg-brand-500 hover:bg-brand-600 text-white font-bold py-3 rounded-2xl">Save preferences</button>
            <p class="text-center text-[11px] text-gray-400">TakshAllInOne Web • version ${esc(document.body.dataset.version || "1.0.0")}</p></form>`
    });
    qs("#prefs-form", m).addEventListener("submit", e => {
        e.preventDefault();
        const f = new FormData(e.target);
        const langChanged = lang() !== f.get("lang");
        Prefs.state.lang = f.get("lang");
        document.cookie = `taksh_lang=${f.get("lang")}; path=/; max-age=31536000; SameSite=Lax`;   // the server renders the page in this language
        Prefs.save(); applyTheme(); Modal.close();
        if (langChanged) { location.reload(); return; }
        toast("✅ Preferences saved");
    });
}

// A form with data-confirm="..." asks first (replaces inline onsubmit handlers, which the Content-Security-Policy does not allow)
document.addEventListener("submit", e => {
    const f = e.target.closest && e.target.closest("form[data-confirm]");
    if (f && !confirm(f.dataset.confirm)) e.preventDefault();
});

// ---------- Global event delegation ----------
document.addEventListener("click", e => {
    const t = e.target.closest("[data-open-location], [data-close-banner], [data-open-prefs]");
    if (!t) return;
    if (t.matches("[data-open-location]")) return openLocationModal();
    if (t.matches("[data-open-prefs]")) return openPrefsModal();
    if (t.matches("[data-close-banner]")) {
        qs("#coming-soon")?.classList.add("hidden");
        try { sessionStorage.setItem("taksh_banner_closed", "1"); } catch (err) { /* ignore */ }
    }
});

ready(() => {
    try { if (sessionStorage.getItem("taksh_banner_closed") === "1") qs("#coming-soon")?.classList.add("hidden"); } catch (e) { /* ignore */ }
    initSearch();
    updateHeader();
    Wishlist.paint();
    Addresses.refresh();      // the default address drives the "Deliver to" chip
    NotifBadge.refresh();
    Prefs.subscribe(updateHeader);
    if (typeof startHindiPage === "function") startHindiPage();
    qsa("[data-play-badge]").forEach(el => { el.innerHTML = playBadge(); });
    refreshIcons();
});

// On a phone the main menu and the shop's category row scroll sideways: bring the open tab / picked tile into view.
ready(() => {
    [["#main-nav-row", '[aria-current="page"]'], ["#shop-cats", '[aria-current="true"]']].forEach(([row, cur]) => {
        const r = qs(row), c = r && qs(cur, r);
        if (r && c && r.scrollWidth > r.clientWidth) r.scrollLeft = Math.max(0, c.offsetLeft - (r.clientWidth - c.offsetWidth) / 2);
    });
});

/* Filter forms that apply as soon as a select / date changes (<form data-change-submit>, e.g. My Orders). */
ready(() => {
    qsa("form[data-change-submit]").forEach(f => f.addEventListener("change", () => f.requestSubmit ? f.requestSubmit() : f.submit()));
});

/* The search pill's mic (as in the app): speak, and the words are searched. Shown only where the browser can listen. */
ready(() => {
    const btn = qs("[data-voice-search]"), input = qs("#search-input"), form = qs("#search-form");
    const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!btn || !input || !form || !Rec) return;
    btn.hidden = false;
    btn.addEventListener("click", () => {
        const rec = new Rec();
        rec.lang = document.documentElement.lang === "hi" ? "hi-IN" : "en-IN";
        rec.interimResults = false;
        rec.maxAlternatives = 1;
        btn.classList.add("animate-pulse");
        rec.onresult = e => { const q = (e.results[0] && e.results[0][0] && e.results[0][0].transcript || "").trim(); if (q) { input.value = q; form.requestSubmit(); } };
        rec.onerror = () => toast("Could not hear you - please type your search", "error");
        rec.onend = () => btn.classList.remove("animate-pulse");
        try { rec.start(); } catch (e) { btn.classList.remove("animate-pulse"); }
    });
});

/* The search pill's camera (as in the app): a photo of a product is turned into words on the server and those are searched. */
ready(() => {
    const btn = qs("[data-photo-search]"), file = qs("#photo-search-file"), input = qs("#search-input"), form = qs("#search-form");
    if (!btn || !file || !input || !form) return;

    // sent small (at most 1024px, JPEG): quicker on a phone's network, and enough to recognise a product
    async function shrink(photo) {
        const img = await createImageBitmap(photo), scale = Math.min(1, 1024 / Math.max(img.width, img.height));
        const canvas = document.createElement("canvas");
        canvas.width = Math.round(img.width * scale); canvas.height = Math.round(img.height * scale);
        canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
        return new Promise(resolve => canvas.toBlob(resolve, "image/jpeg", .85));
    }

    btn.addEventListener("click", () => file.click());
    file.addEventListener("change", async () => {
        const photo = file.files[0];
        file.value = "";
        if (!photo) return;
        btn.disabled = true; btn.classList.add("animate-pulse");
        toast("Looking at your photo…");
        try {
            const found = await Api.imageSearch(await shrink(photo));
            if (!found.keyword) return toast("We could not find a product in this photo. Try a clearer photo of the product.", "error");
            input.value = found.keyword;
            form.requestSubmit();
        } catch (err) {
            toast(err.status ? err.message : "We could not read this photo. Please try again or type to search.", "error");
        } finally { btn.disabled = false; btn.classList.remove("animate-pulse"); }
    });
});

/* The header's profile menu (<details data-profile-menu>) closes on a click outside it or on Escape. */
document.addEventListener("click", e => {
    qsa("details[data-profile-menu][open]").forEach(d => { if (!d.contains(e.target)) d.removeAttribute("open"); });
});
document.addEventListener("keydown", e => {
    if (e.key === "Escape") qsa("details[data-profile-menu][open]").forEach(d => d.removeAttribute("open"));
});
