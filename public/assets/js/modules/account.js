/* Account hub (server-rendered): the parts that need a browser - the address form with its map. The order and return lists are rendered
   by the server. Old deep links like /profile#orders are sent to /profile?tab=orders. */
ready(() => {
    const tabs = ["profile", "addresses", "orders", "returns", "coupons", "refer", "rate", "delete"], h = location.hash.replace("#", "");
    if (!new URLSearchParams(location.search).has("tab") && tabs.includes(h)) { location.replace(url("profile", { tab: h })); return; }

    document.addEventListener("click", e => {
        const add = e.target.closest("[data-address-new]"), edit = e.target.closest("[data-address-edit]");
        if (add) Addresses.openForm(null, () => location.reload());
        if (edit) Addresses.openForm(JSON.parse(edit.dataset.addressEdit), () => location.reload());
    });
});

/* The order filters apply as soon as a select or date changes (the Filter button is the no-JS fallback). */
ready(() => {
    const f = qs("form[data-auto-submit]");
    if (f) f.addEventListener("change", () => f.submit());
});

/* My Coupons / Refer & Earn: copy a code, share the referral text (the phone's share sheet when there is one). */
ready(() => {
    document.addEventListener("click", async e => {
        const copy = e.target.closest("[data-copy]"), share = e.target.closest("[data-share-text]");
        if (copy) {
            try { await navigator.clipboard.writeText(copy.dataset.copy); toast("Copied: " + copy.dataset.copy); } catch (err) { toast("Could not copy - please copy it by hand", "error"); }
        }
        if (share) {
            const text = share.dataset.shareText;
            if (navigator.share) {
                try { await navigator.share({ title: "Taksh All In One", text }); return; } catch (err) { if (err && err.name === "AbortError") return; }
            }
            try { await navigator.clipboard.writeText(text); toast("Invite message copied - paste it in WhatsApp or SMS"); } catch (err) { toast("Could not copy - please copy it by hand", "error"); }
        }
    });
});
