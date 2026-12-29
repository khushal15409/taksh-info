<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Vendor;
use App\Repositories\Contracts\ShopRepositoryInterface;
use App\Services\Common\LocationContext;
use App\Support\Presenters\ShopCard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Browsing the shops near the customer and a shop's own page, as the app shows them. Read only - nothing here writes to the database. */
class ShopService
{
    public const PER_PAGE = 12;

    /** The ways to sort, first one is the default. */
    public const SORTS = ['nearest' => 'Nearest', 'popular' => 'Popular', 'name' => 'Name (A to Z)', 'newest' => 'Newest'];

    public function __construct(private readonly ShopRepositoryInterface $shops) {}

    /**
     * @param  ?int  $category  a parent category id from categoryOptions() (its sub-categories count too)
     * @return array{page: LengthAwarePaginator, cards: list<array>, categories: list<array{id: int, name: string, count: int}>}
     */
    public function index(LocationContext $ctx, string $q, ?int $category = null, string $sort = 'nearest'): array
    {
        $ids = $category ? array_merge([$category], Category::query()->where('parent_id', $category)->pluck('id')->all()) : [];
        $page = $this->shops->paginate($ctx, $q, $ids, $sort, self::PER_PAGE);

        return ['page' => $page, 'cards' => $this->cards($page->items(), $ctx), 'categories' => $this->categoryOptions($ctx)];
    }

    /** One compact list for the "All Categories" menu: the top-level categories the nearby shops sell in, with how many shops. */
    private function categoryOptions(LocationContext $ctx): array
    {
        $counts = $this->shops->categoryShopCounts($ctx);
        if (! $counts) {
            return [];
        }

        $cats = Category::query()->whereIn('id', array_keys($counts))->get(['id', 'name', 'parent_id'])->keyBy('id');
        $parents = Category::query()->whereIn('id', $cats->pluck('parent_id')->filter()->unique())->pluck('name', 'id');

        $by = [];   // parent id => [name, shops]
        foreach ($counts as $cid => $n) {
            $c = $cats->get($cid);
            if (! $c) {
                continue;
            }
            $pid = $c->parent_id ?: $c->id;
            $name = $c->parent_id ? ($parents[$c->parent_id] ?? null) : $c->name;
            if ($name) {
                $by[$pid] ??= ['id' => (int) $pid, 'name' => $name, 'count' => 0];
                $by[$pid]['count'] = max($by[$pid]['count'], $n);   // shops in a parent: at least the busiest child (exact count is not worth a query)
            }
        }
        usort($by, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return array_values($by);
    }

    /** @param iterable<Vendor> $vendors @return list<array> */
    private function cards(iterable $vendors, LocationContext $ctx): array
    {
        $ids = collect($vendors)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $ratings = $this->shops->ratings($ids);
        $names = $this->shops->categoryNames($ids);
        $previews = $this->shops->previewImages($ids);
        $visible = $this->shops->visibleCounts($ids, $ctx);

        return collect($vendors)->map(fn ($v) => ShopCard::from($v, [
            'rating' => $ratings[(int) $v->id] ?? null,
            'categories' => $names[(int) $v->id] ?? [],
            'previews' => $previews[(int) $v->id] ?? [],
            'products' => $visible[(int) $v->id] ?? 0,
        ]))->values()->all();
    }

    /** @param int[] $ids @return list<array> cards of the nearby shops among $ids, in that order (a home section's picked shops) */
    public function byIds(array $ids, LocationContext $ctx): array
    {
        if ($ids === [] || ! $ctx->locationValid) {
            return [];   // without a place no shop is near
        }

        try {
            $vendors = $this->shops->near($ids, $ctx);

            return $this->cards(collect($ids)->unique()->map(fn ($id) => $vendors->get((int) $id))->filter()->values(), $ctx);
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return array<string, mixed>|null null when there is no such shop for this customer */
    public function detail(int $id, LocationContext $ctx): ?array
    {
        $vendor = $this->shops->find($id, $ctx);
        if (! $vendor) {
            return null;
        }

        $counts = $this->shops->visibleCategoryCounts($id, $ctx);
        $names = $counts ? Category::query()->whereIn('id', array_keys($counts))->get(['id', 'name', 'parent_id', 'image_url'])->keyBy('id') : collect();
        $pictures = $counts ? $this->shops->categoryProductImages($id) : [];
        $categories = [];
        foreach ($counts as $cid => $n) {
            if ($names->has($cid)) {
                $categories[] = ['id' => (int) $cid, 'name' => $names[$cid]->name, 'count' => $n, 'image_url' => $names[$cid]->image_url ?: ($pictures[(int) $cid] ?? null)];
            }
        }
        usort($categories, fn ($a, $b) => strcmp($a['name'], $b['name']));
        [$card] = $this->cards([$vendor], $ctx);

        return [
            'vendor' => $vendor,
            'shop' => $card,
            'categories' => $categories,
            'total' => $card['products'],
            'rating' => $card['rating'] ?? ['average' => 0.0, 'total' => 0],
            'about' => $this->about($vendor, $this->shops->categoryNames([$id], 50)[$id] ?? []),
        ];
    }

    /**
     * What describes the business. Never the seller's mobile number, email, coordinates, PAN or bank details.
     *
     * @return array<string, string> label => value, empty ones left out
     */
    private function about(Vendor $v, array $categories): array
    {
        $title = fn ($x) => ($x = trim((string) $x)) === '' ? null : mb_convert_case(mb_strtolower($x), MB_CASE_TITLE);
        $address = ShopCard::address($v);
        $pincode = trim((string) $v->shop_pincode);
        $since = $v->approved_at ?? $v->created_at;

        return array_filter([
            'Business name' => trim((string) ($v->shop_name ?: $v->vendor_name)),
            'Owner' => $title($v->owner_name),
            'Address' => collect([$address ?? ShopCard::cityState($v), $pincode !== '' && ! str_contains((string) $address, $pincode) ? $pincode : null])->filter()->implode(' - '),
            'Categories' => implode(', ', $categories),
            'GSTIN' => mb_strtoupper(trim((string) $v->gst_number)),
            'FSSAI licence' => trim((string) $v->fssai_number),
            'On Taksh since' => $since ? \Carbon\Carbon::parse($since)->format('F Y') : null,
        ]);
    }
}
