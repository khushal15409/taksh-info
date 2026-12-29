<?php

namespace App\Repositories\Contracts;

use App\Models\CallbackRequest;
use App\Models\DeliveryBoyJoinRequest;
use App\Models\DevelopmentRequest;
use App\Models\VendorJoinRequest;
use App\Models\VendorRequest;

/** The enquiry queues the admin works through: callbacks, delivery-partner applications, vendor and development requests. */
interface SupportRequestRepositoryInterface
{
    public function openCallbackFor(int $userId): ?CallbackRequest;

    public function createCallback(array $attributes): CallbackRequest;

    /**
     * A "join us" request. While one from the same mobile is still open or contacted, that one is updated with what was filled in now
     * instead (wasRecentlyCreated tells which happened).
     */
    public function saveDeliveryJoin(array $attributes): DeliveryBoyJoinRequest;

    public function saveVendorJoin(array $attributes): VendorJoinRequest;

    public function createVendorRequest(array $attributes): VendorRequest;

    public function createDevelopmentRequest(array $attributes): DevelopmentRequest;
}
