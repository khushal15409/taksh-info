<?php

namespace App\Repositories\Eloquent;

use App\Models\CallbackRequest;
use App\Models\DeliveryBoyJoinRequest;
use App\Models\DevelopmentRequest;
use App\Models\VendorJoinRequest;
use App\Models\VendorRequest;
use App\Repositories\Contracts\SupportRequestRepositoryInterface;
use Illuminate\Database\Eloquent\Model;

class SupportRequestRepository implements SupportRequestRepositoryInterface
{
    public function openCallbackFor(int $userId): ?CallbackRequest
    {
        return CallbackRequest::where('user_id', $userId)->where('status', 'open')->first();
    }

    public function createCallback(array $attributes): CallbackRequest
    {
        return CallbackRequest::create($attributes);
    }

    public function saveDeliveryJoin(array $attributes): DeliveryBoyJoinRequest
    {
        return $this->saveJoin(DeliveryBoyJoinRequest::class, $attributes);
    }

    public function saveVendorJoin(array $attributes): VendorJoinRequest
    {
        return $this->saveJoin(VendorJoinRequest::class, $attributes);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T
     */
    private function saveJoin(string $model, array $attributes): Model
    {
        $waiting = $model::where('mobile', $attributes['mobile'])->whereIn('status', ['open', 'contacted'])->latest('id')->first();
        if (! $waiting) {
            return $model::create($attributes + ['status' => 'open']);
        }
        $waiting->update(array_filter($attributes, fn ($v) => $v !== null && $v !== ''));

        return $waiting;
    }

    public function createVendorRequest(array $attributes): VendorRequest
    {
        return VendorRequest::create($attributes);
    }

    public function createDevelopmentRequest(array $attributes): DevelopmentRequest
    {
        return DevelopmentRequest::create($attributes);
    }
}
