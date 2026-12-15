/* Checkout (server-rendered): "Confirm Order" is a real form post, so what this adds is protection and the address form with its map.
   The button locks the moment the form is submitted (a second click does nothing - and the server would answer a repeat with the same order
   anyway, see CheckoutIdempotency), and adding or editing an address opens the map form and reloads the page. */
ready(() => {
    const form = qs("#checkout-form");
    if (!form) return;

    let sent = false;
    form.addEventListener("submit", e => {
        if (sent) { e.preventDefault(); return; }
        if (!form.querySelector("[name=address_id]:checked")) { e.preventDefault(); toast("Please select or add a delivery address", "error"); return; }
        if (!form.querySelector("[name=payment_method]:checked")) { e.preventDefault(); toast("Choose a payment method", "error"); return; }
        sent = true;
        const btn = qs("#place-order");
        btn.disabled = true;
        btn.querySelector("span").textContent = "Placing your order…";
    });

    // only the chosen address is shown; "Change address" opens the others, and picking one makes it the shown one
    const list = qs("#address-list"), toggle = qs("#address-toggle");
    const cards = () => qsa("[data-address-card]", list || form);
    const collapse = () => {
        cards().forEach(c => { c.hidden = !c.querySelector("[name=address_id]").checked; });
        if (toggle) { toggle.textContent = toggle.dataset.more; toggle.dataset.open = ""; }
    };
    if (toggle) toggle.addEventListener("click", () => {
        const open = !toggle.dataset.open;
        cards().forEach(c => { c.hidden = open ? false : !c.querySelector("[name=address_id]").checked; });
        toggle.textContent = open ? toggle.dataset.less : toggle.dataset.more;
        toggle.dataset.open = open ? "1" : "";
    });

    // delivery is charged by distance: picking another address asks the server for that address's bill. Until it answers the order cannot
    // be confirmed; when it cannot answer, the page is loaded again on that address. Only the last pick counts.
    const confirmBtn = qs("#place-order"), locked = confirmBtn.disabled;
    let pick = 0;
    const refreshBill = async () => {
        const bill = qs("#checkout-bill"), chosen = form.querySelector("[name=address_id]:checked");
        if (!chosen || !bill.dataset.billUrl) return;
        const mine = ++pick;
        confirmBtn.disabled = true;
        bill.setAttribute("aria-busy", "true");
        bill.classList.add("opacity-50");
        try {
            const res = await fetch(bill.dataset.billUrl, { method: "POST", body: new FormData(form), credentials: "same-origin", headers: { "X-Requested-With": "XMLHttpRequest", "Accept": "text/html" } });
            const next = new DOMParser().parseFromString(await res.text(), "text/html").querySelector("#checkout-bill");
            if (mine !== pick) return;
            if (!res.ok || !next) throw new Error("unexpected answer");
            bill.replaceWith(next);
            confirmBtn.disabled = locked;
        } catch (err) {
            if (mine === pick) back(chosen.value);
        }
    };

    // keep the highlighted card in step with the chosen radio
    form.addEventListener("change", e => {
        if (e.target.name !== "address_id" && e.target.name !== "payment_method") return;
        qsa(`[name=${e.target.name}]`, form).forEach(r => {
            const card = r.closest("label");
            card.classList.toggle("border-brand-500", r.checked); card.classList.toggle("bg-orange-50/40", r.checked);
            card.classList.toggle("border-gray-200", !r.checked);
        });
        if (e.target.name === "address_id" && list) {
            list.prepend(e.target.closest("label"));
            collapse();
        }
        if (e.target.name === "address_id") refreshBill();
    });

    // adding / editing an address reloads the page on the address that was just worked on
    const back = id => { const u = new URL(location.href); if (id) u.searchParams.set("address", id); location.href = u.toString(); };
    document.addEventListener("click", e => {
        const add = e.target.closest("[data-address-new]"), edit = e.target.closest("[data-address-edit]");
        if (add) {
            const before = new Set((Addresses.all() || []).map(a => a.id));
            Addresses.openForm(null, () => { const fresh = (Addresses.all() || []).find(a => !before.has(a.id)); back(fresh ? fresh.id : (form.querySelector("[name=address_id]:checked") || {}).value); });
        }
        if (edit) { e.preventDefault(); const a = JSON.parse(edit.dataset.addressEdit); Addresses.openForm(a, () => back(a.id)); }
    });
    // a browser that kept the customer's own pick over a refresh: bring the bill in step with it
    const kept = form.querySelector("[name=address_id]:checked");
    if (kept && kept.value !== qs("#checkout-bill").dataset.address) refreshBill();
    refreshIcons();
});
