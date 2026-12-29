<?php

namespace App\Services;

use App\Exceptions\SupportRequestException;
use App\Http\Resources\Support\SupportRequestResource;
use App\Models\User;
use App\Repositories\Contracts\SupportRequestRepositoryInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Saves the customer's enquiries into the admin's queues (status "open"), as the app's API does. When a customer is logged in
 * their account is attached; the callback always uses the logged-in customer's own name and number, never the request's.
 */
class SupportRequestService
{
    public function __construct(private readonly SupportRequestRepositoryInterface $requests) {}

    /** One open callback per customer: they wait for the first before asking again. */
    public function requestCallback(User $user): array
    {
        if ($this->requests->openCallbackFor($user->id)) {
            throw SupportRequestException::callbackAlreadyOpen();
        }

        $row = $this->requests->createCallback(['user_id' => $user->id, 'name' => $user->name ?: 'User', 'mobile' => $user->mobile, 'status' => 'open']);

        return SupportRequestResource::make($row)->additional(['fields' => ['name', 'mobile']])->resolve();
    }

    /** @return array{0: array, 1: string} the saved request and the message for the applicant */
    public function joinAsDeliveryPartner(?User $user, array $v): array
    {
        $fields = ['name', 'mobile', 'email', 'address', 'city', 'pincode', 'vehicle_type', 'description'];

        return $this->joined($this->requests->saveDeliveryJoin($this->joinData($user, $v, $fields)), 'api.delivery_boy_join_request_created');
    }

    /** @return array{0: array, 1: string} the saved request and the message for the applicant */
    public function joinAsVendor(?User $user, array $v): array
    {
        $fields = ['name', 'mobile', 'email', 'business_name', 'business_category', 'city', 'address', 'pincode', 'description'];

        return $this->joined($this->requests->saveVendorJoin($this->joinData($user, $v, $fields)), 'api.vendor_join_request_created');
    }

    private function joinData(?User $user, array $v, array $fields): array
    {
        $data = array_merge(array_fill_keys($fields, null), array_intersect_key($v, array_flip($fields)));

        return $user ? ['user_id' => $user->id] + $data : $data;
    }

    private function joined(Model $row, string $createdMessage): array
    {
        return [SupportRequestResource::make($row)->resolve(), $row->wasRecentlyCreated ? $createdMessage : 'api.join_request_already_received'];
    }

    public function registerVendor(?User $user, array $v): array
    {
        $row = $this->requests->createVendorRequest([
            'user_id' => $user?->id, 'name' => $user ? $user->name : ($v['name'] ?? null), 'mobile' => $v['mobile'], 'email' => $v['email'],
            'description' => $v['description'], 'business_type' => $v['business_type'], 'status' => 'open',
        ]);

        return SupportRequestResource::make($row)->additional(['fields' => ['business_type', 'mobile', 'email']])->resolve();
    }

    public function requestDevelopment(?User $user, array $v): array
    {
        $row = $this->requests->createDevelopmentRequest([
            'user_id' => $user?->id, 'name' => $user ? $user->name : ($v['name'] ?? null), 'mobile' => $v['mobile'], 'email' => $v['email'],
            'description' => $v['description'], 'request_type' => $v['request_type'], 'status' => 'open',
        ]);

        return SupportRequestResource::make($row)->additional(['fields' => ['request_type', 'mobile', 'email']])->resolve();
    }
}
