<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer's one rating of Taksh itself (shared `app_reviews`, one row per customer). */
class AppReview extends Model
{
    protected $fillable = ['user_id', 'rating', 'review', 'platform', 'app_version', 'is_visible'];

    protected $casts = ['rating' => 'integer', 'is_visible' => 'boolean'];
}
