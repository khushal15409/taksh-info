<?php

namespace App\Http\Requests\Web\Support;

class VendorRegistrationRequest extends SupportFormRequest
{
    /** The bag the page reads this form's field errors from. */
    protected $errorBag = 'vendor';

    protected function formKey(): string
    {
        return 'vendor';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'phone' => $this->phoneRules(), 'email' => ['nullable', 'email', 'max:255'],
            'business_name' => ['required', 'string', 'max:255'], 'business_category' => ['nullable', 'string', 'max:150'],
            'city' => ['required', 'string', 'max:100'], 'pincode' => ['nullable', 'digits:6'], 'address' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
