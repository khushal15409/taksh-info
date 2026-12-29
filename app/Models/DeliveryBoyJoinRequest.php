<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone applying to join as a delivery partner (shared `delivery_boy_join_requests`). */
class DeliveryBoyJoinRequest extends Model
{
    public const VEHICLE_TYPES = ['motorcycle' => 'Motorcycle', 'scooter' => 'Scooter', 'bicycle' => 'Bicycle', 'none' => 'No vehicle'];

    protected $fillable = ['user_id', 'name', 'mobile', 'email', 'address', 'city', 'pincode', 'vehicle_type', 'description', 'status', 'admin_remark'];
}
