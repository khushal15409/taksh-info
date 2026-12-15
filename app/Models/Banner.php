<?php

namespace App\Models;

use App\Traits\HasMediaUrls;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Shared `banners` table (managed in taksh-admin). */
class Banner extends Model
{
    use HasMediaUrls, SoftDeletes;

    public const TYPE_STANDARD = 'standard';
    public const TYPE_QUICK = 'quick';
    public const TYPE_SERVICE = 'service';
    public const TYPE_SHOP = 'shop';   // the Shops pages' own banners (never on the homes)
    public const TYPES = [self::TYPE_STANDARD, self::TYPE_QUICK, self::TYPE_SERVICE, self::TYPE_SHOP];

    public const DEVICE_DESKTOP = 'desktop';
    public const DEVICE_MOBILE = 'mobile';
    public const DEVICES = [self::DEVICE_DESKTOP, self::DEVICE_MOBILE];

    public const MEDIA_IMAGE = 'image';
    public const MEDIA_GIF = 'gif';
    public const MEDIA_VIDEO = 'video';
    public const MEDIA_TYPES = [self::MEDIA_IMAGE, self::MEDIA_GIF, self::MEDIA_VIDEO];

    /** Image size (px) set per device in taksh-admin. */
    public const SIZES = [
        self::DEVICE_DESKTOP => ['width' => 1920, 'height' => 410],
        self::DEVICE_MOBILE => ['width' => 1080, 'height' => 540],
    ];

    /** {width, height} the image of this banner should have. */
    public function recommendedSize(): array
    {
        return self::SIZES[in_array($this->device_type, self::DEVICES, true) ? $this->device_type : self::DEVICE_MOBILE];
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
        ];
    }

    public function getImageUrlAttribute($value): ?string
    {
        return $this->getImageUrl($value, 'banner');
    }

    /** Fulfillment centers the banner is limited to; none = a global banner. */
    public function fulfillmentCenters(): BelongsToMany
    {
        return $this->belongsToMany(FulfillmentCenter::class, 'banner_fc', 'banner_id', 'fulfillment_center_id');
    }

    /** For middle banners: the dashboard section the banner is shown below. */
    public function afterSection(): BelongsTo
    {
        return $this->belongsTo(AppDashboardSection::class, 'after_section_id');
    }

    /** Banners of one device (anything else reads as mobile, as in taksh-admin). */
    public function scopeForDevice($query, $device)
    {
        return $query->where('banners.device_type', in_array($device, self::DEVICES, true) ? $device : self::DEVICE_MOBILE);
    }

    /** Picture, GIF or video (a video without a URL falls back to the picture). @return array{media_type: string, video_url: ?string} */
    public function mediaFields(): array
    {
        $type = in_array($this->media_type, self::MEDIA_TYPES, true) ? $this->media_type : self::MEDIA_IMAGE;
        $video = $type === self::MEDIA_VIDEO ? (trim((string) $this->video_url) ?: null) : null;
        if ($type === self::MEDIA_VIDEO && $video === null) {
            $type = self::MEDIA_IMAGE;
        }

        return ['media_type' => $type, 'video_url' => $video];
    }
}
