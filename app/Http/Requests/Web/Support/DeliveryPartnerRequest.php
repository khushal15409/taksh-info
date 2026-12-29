<?php

namespace App\Http\Requests\Web\Support;

use App\Models\DeliveryBoyJoinRequest;
use Illuminate\Validation\Rule;

class DeliveryPartnerRequest extends SupportFormRequest
{
    /** The bag the page reads this form's field errors from. */
    protected $errorBag = 'delivery';

    protected function formKey(): string
    {
        return 'delivery';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'phone' => $this->phoneRules(), 'email' => ['nullable', 'email', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'], 'pincode' => ['nullable', 'digits:6'], 'address' => ['nullable', 'string', 'max:500'],
            'vehicle_type' => ['nullable', Rule::in(array_keys(DeliveryBoyJoinRequest::VEHICLE_TYPES))], 'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
