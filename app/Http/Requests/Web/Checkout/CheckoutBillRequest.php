<?php

namespace App\Http\Requests\Web\Checkout;

use App\Http\Requests\Web\WebFormRequest;

/** The bill for another address: the checkout form as it stands, before it is confirmed. */
class CheckoutBillRequest extends WebFormRequest
{
    public function rules(): array
    {
        return [
            'address_id' => ['required', 'integer', 'min:1'],
            'type' => ['nullable', 'in:normal,30_min'],
            'buy_variant' => ['nullable', 'integer', 'min:1'],
            'buy_qty' => ['nullable', 'integer', 'min:1', 'max:99'],
        ];
    }

    /** The cart being ordered: Standard (default) or Quick. */
    public function type(): string
    {
        return $this->input('type') === '30_min' ? '30_min' : 'normal';
    }

    /** "Buy Now": [variant id, quantity]; null for a normal checkout. */
    public function buyNow(): ?array
    {
        return $this->filled('buy_variant') ? ['variant_id' => (int) $this->input('buy_variant'), 'qty' => (int) ($this->input('buy_qty') ?: 1)] : null;
    }
}
