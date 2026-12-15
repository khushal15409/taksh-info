<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A home-screen section configured in taksh-admin (Settings > App dashboard). */
class AppDashboardSection extends Model
{
    public const DASHBOARD_STANDARD = 'standard';
    public const DASHBOARD_QUICK = 'quick';
    public const DASHBOARD_BOTH = 'both';

    /** Layout templates a section can be drawn with (key => admin label). No design = the normal row. */
    public const DESIGNS = [
        'premium' => 'Premium Items (gold, dark card)',
        'hot_deals' => 'Hot Deals (red-orange header)',
        'fresh_picks' => 'Fresh Picks (green)',
        'spotlight' => 'Spotlight (big first product)',
        'minimal' => 'Minimal Cards (clean, no frame)',
    ];

    /** Where a section shows: the app (mobile), the website (desktop) or both (taksh-admin's device_type). */
    public const DEVICE_BOTH = 'both';
    public const DEVICE_MOBILE = 'mobile';
    public const DEVICE_DESKTOP = 'desktop';

    /** What a section shows (taksh-admin's content_type). NULL / products = the automatic choice. */
    public const CONTENT_PRODUCTS = 'products';
    public const CONTENT_BANNERS = 'banners';
    public const CONTENT_SERVICES = 'services';
    public const CONTENT_SHOPS = 'shops';

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** Sections shown on one home tab; 'both' sections show on each. */
    public function scopeForDashboard($query, string $type)
    {
        return $query->whereIn('dashboard_type', [$type, self::DASHBOARD_BOTH]);
    }

    /** Layout fields sent with each section. */
    public function apiConfig(): array
    {
        return [
            'id' => $this->id,
            'design' => array_key_exists((string) $this->design, self::DESIGNS) ? $this->design : null,
            'rows' => $this->rows ? (int) $this->rows : null,
            'items_per_row' => $this->items_per_row ? (int) $this->items_per_row : null,
        ];
    }

    /** How many products the section needs: the normal 20, or more for a big rows x items layout (max 100). */
    public function productLimit(): int
    {
        return max(20, min((int) $this->rows * (int) $this->items_per_row, 100));
    }

    /** Sections for one device; no filter when the device is not mobile / desktop or the column does not exist yet. */
    public function scopeForDevice($query, $device)
    {
        if (! in_array($device, [self::DEVICE_MOBILE, self::DEVICE_DESKTOP], true) || ! self::hasColumn('device_type')) {
            return $query;
        }

        return $query->whereIn('app_dashboard_sections.device_type', [$device, self::DEVICE_BOTH]);
    }

    /** banners / services / shops when the admin picked one, else null (the automatic choice). */
    public function pickedContentType(): ?string
    {
        if (! self::hasColumn('content_type')) {
            return null;
        }
        $type = (string) $this->getAttribute('content_type');

        return in_array($type, [self::CONTENT_BANNERS, self::CONTENT_SERVICES, self::CONTENT_SHOPS], true) ? $type : null;
    }

    /**
     * Categories a products section takes random products from (active ones only). Empty while the table does not exist.
     *
     * @return array<int, int>
     */
    public static function categorySourceIds(int $sectionId): array
    {
        if (! self::hasTable('section_category_sources')) {
            return [];
        }

        return DB::table('section_category_sources')
            ->join('categories', 'categories.id', '=', 'section_category_sources.category_id')
            ->where('section_category_sources.section_id', $sectionId)
            ->where('categories.status', 'active')
            ->orderBy('section_category_sources.id')
            ->pluck('categories.id')->map(fn ($id) => (int) $id)->all();
    }

    /** Schema checks, remembered per process (taksh-admin owns the schema; nothing breaks before its migrations run). */
    public static function hasColumn(string $column): bool
    {
        static $known = [];

        try {
            return $known[$column] ??= Schema::hasColumn('app_dashboard_sections', $column);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function hasTable(string $table): bool
    {
        static $known = [];

        try {
            return $known[$table] ??= Schema::hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }
}
