<?php

namespace App\Http\Requests\Support;

use App\Http\Requests\ApiFormRequest;
use App\Models\DeliveryBoyJoinRequest;
use Illuminate\Validation\Rule;

/** Join as a delivery partner (public). */
class JoinRequestRequest extends ApiFormRequest
{
    protected int $failureStatus = 400;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'regex:/^[0-9]{6}$/'],
            'vehicle_type' => ['nullable', 'string', Rule::in(array_keys(DeliveryBoyJoinRequest::VEHICLE_TYPES))],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
