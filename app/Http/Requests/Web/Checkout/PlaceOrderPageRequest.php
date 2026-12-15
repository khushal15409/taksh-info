<?php

namespace App\Http\Requests\Web\Checkout;

use App\Helpers\DeliveryCharge;

/** "Confirm Order": the chosen address and way to pay, plus the token of the checkout page it came from (see CheckoutIdempotency). */
class PlaceOrderPageRequest extends CheckoutBillRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'payment_method' => ['required', 'in:cod,online'],
            'checkout_token' => ['required', 'uuid'],
            // the total on the page: only compared with the server's own total, never charged
            'shown_total' => [DeliveryCharge::isOn($this->type() === '30_min') ? 'required' : 'nullable', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'address_id.required' => 'Please select or add a delivery address',
            'address_id.integer' => 'Please select or add a delivery address',
            'payment_method.required' => 'Choose a payment method',
            'payment_method.in' => 'Choose a payment method',
            'shown_total.*' => 'Your order total has changed. Please check it and confirm again.',
            'checkout_token.*' => 'Your checkout page expired. Please review your order and try again.',
        ];
    }
}
