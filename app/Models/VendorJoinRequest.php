<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Someone asking to open a shop on Taksh (shared `vendor_join_requests`). */
class VendorJoinRequest extends Model
{
    protected $fillable = ['user_id', 'name', 'mobile', 'email', 'business_name', 'business_category', 'city', 'address', 'pincode', 'description', 'status'];
}
