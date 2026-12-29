/* "Try another pincode": when a product or shop is not sold at the customer's pincode, this sheet says why and offers the pincodes where it
   is. The server decides (GoLiveService); picking a pincode here makes it the delivery place, as the header's location dialog does. */

const GoLive = (() => {
    const isPincode = v => /^[1-9]\d{5}$/.test(v);

    function setPlace(pincode, coords = ",") {
        Prefs.state.pincode = pincode;
        Prefs.save();
        document.cookie = `taksh_loc=${pincode},${coords}; path=/; max-age=31536000; SameSite=Lax`;
        reloadForNewPlace();
    }

    /** problem: {code, message, delivery_type, product_id | vendor_id} */
    async function open(problem) {
        const choosable = problem.code !== "product_unavailable" && problem.code !== "vendor_unavailable";
        const asking = problem.code === "invalid_pincode";
        const m = Modal.open({
            title: choosable ? (asking ? "Enter your pincode" : "Try another pincode") : "Not available",
            body: `<div class="space-y-5">
                <p class="flex items-start gap-3 rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm font-semibold text-amber-900"><i data-lucide="map-pin-off" class="w-5 h-5 shrink-0 text-amber-600"></i><span>${esc(asking ? "Enter your pincode to see if this is available for you." : problem.message)}</span></p>
                ${choosable ? `<form id="gl-form" class="space-y-2" novalidate>
                    <label for="gl-pin" class="text-xs font-bold text-gray-600">Pincode</label>
                    <div class="flex gap-2"><input id="gl-pin" name="pincode" maxlength="6" inputmode="numeric" autocomplete="postal-code" class="field flex-1 min-w-0" placeholder="Enter 6-digit pincode">
                    <button class="min-h-[44px] px-5 rounded-xl bg-brand-500 hover:bg-brand-600 text-white text-sm font-extrabold">Use</button></div>
                    <p id="gl-error" class="text-xs font-semibold text-red-600" role="alert" hidden></p></form>
                    <div id="gl-list" aria-live="polite"></div>` : `<button type="button" data-modal-close class="w-full min-h-[44px] rounded-2xl bg-brand-500 hover:bg-brand-600 text-white font-bold">OK</button>`}
            </div>`
        });
        if (!choosable) return;

        qs("#gl-form", m).addEventListener("submit", e => {
            e.preventDefault();
            const pin = qs("#gl-pin", m).value.trim(), err = qs("#gl-error", m);
            err.hidden = isPincode(pin);
            err.textContent = "Please enter a valid 6 digit pincode.";
            if (isPincode(pin)) setPlace(pin);
        });
        qs("#gl-pin", m).focus();
        loadPincodes(problem, qs("#gl-list", m));
    }

    async function loadPincodes(problem, host) {
        host.innerHTML = `<div class="space-y-2">${'<div class="h-14 rounded-2xl bg-gray-100 animate-pulse"></div>'.repeat(3)}</div>`;
        let data;
        try {
            data = problem.product_id
                ? await Api.get(`go-live/products/${problem.product_id}/pincodes`)
                : await Api.get(`go-live/vendors/${problem.vendor_id}/pincodes`, { delivery_type: problem.delivery_type });
        } catch (e) { host.innerHTML = ""; return; }   // the pincode can still be typed

        if (!data.pincodes.length) {
            host.innerHTML = data.go_live_enforced ? `<p class="text-xs text-gray-500">No pincode is open for this yet. Please check back later.</p>` : "";
            return;
        }
        host.innerHTML = `<p class="text-xs font-bold text-gray-600 mb-2">Available at</p><div class="grid sm:grid-cols-2 gap-2 max-h-64 overflow-y-auto pr-1">${data.pincodes.map(p => `
            <button type="button" data-gl-pick="${esc(p.pincode)}" class="min-h-[52px] text-left px-4 py-2.5 rounded-2xl border border-gray-200 hover:border-brand-500 hover:bg-orange-50/50 transition">
                <span class="block text-sm font-extrabold text-gray-900">${esc(p.pincode)}</span>${p.area ? `<span class="block text-[11px] text-gray-500 truncate">${esc(p.area)}</span>` : ""}</button>`).join("")}</div>`;
        host.addEventListener("click", e => { const b = e.target.closest("[data-gl-pick]"); if (b) setPlace(b.dataset.glPick); });
    }

    /** An add / buy that failed: the sheet when the place is the reason, else a toast. */
    function failed(err) {
        if (err.data && err.data.code === "go_live") return open(err.data.go_live);
        toast(err.message, "error");
    }

    // server-rendered "Try another pincode" buttons carry the problem as JSON
    document.addEventListener("click", e => {
        const b = e.target.closest("[data-go-live]");
        if (b) open(JSON.parse(b.dataset.goLive));
    });

    return { open, failed, setPlace };
})();
