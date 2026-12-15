<?php

namespace App\Services\Account;

use App\Models\User;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Deletes a CUSTOMER account at the customer's own request - the same rules as taksh-admin's CustomerAccountDeletion
 * (POST /auth/delete-account in the app):
 *
 * What goes: profile details, saved addresses and bank details nothing still points to, device tokens, cart, wishlist, recent
 * searches/views, notification settings and every login token. What stays (invoices, disputes): orders and payment / wallet records,
 * with the account anonymised. Refused while an order is still open or while the wallet still holds points.
 */
class AccountDeletionService
{
    /** Order statuses that mean "finished"; anything else is still open. */
    private const CLOSED = ['delivered', 'cancelled', 'failed', 'return_to_seller', 'rt_completed', 'rvp_completed', 'rt_delivered', 'returned', 'refunded'];

    public function __construct(private readonly WalletService $wallet) {}

    /** @return string|null null when deletion is allowed, else why not (shown to the customer) */
    public function blocker(User $user): ?string
    {
        if ($user->user_type !== User::TYPE_CUSTOMER) {
            return 'Only customer accounts can be deleted here.';
        }
        if (DB::table('orders')->where('user_id', $user->id)->whereNotIn('order_status', self::CLOSED)->exists()) {
            return 'You have an order that is still in progress. Please wait until it is delivered or cancelled, then try again.';
        }
        if ((float) ($this->wallet->summary($user)['available_points'] ?? 0) > 0) {
            return 'Your wallet still has points. Please withdraw them (or contact support) before deleting your account.';
        }

        return null;
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $id = $user->id;
            $has = fn (string $t) => Schema::hasTable($t);

            foreach (['device_tokens', 'notification_preferences', 'carts', 'wishlists', 'recent_searches', 'recent_views', 'notifications'] as $table) {
                if ($has($table) && Schema::hasColumn($table, 'user_id')) {
                    DB::table($table)->where('user_id', $id)->delete();
                }
            }

            if ($has('addresses')) {
                $usedByOrders = DB::table('orders')->where('user_id', $id)->whereNotNull('address_id')->pluck('address_id')->all();
                DB::table('addresses')->where('user_id', $id)->whereNotIn('id', $usedByOrders ?: [0])->delete();
                DB::table('addresses')->where('user_id', $id)->update([
                    'name' => 'Deleted user', 'mobile' => '0000000000', 'address_line_2' => null, 'landmark' => null,
                    'latitude' => null, 'longitude' => null,
                ]);
            }
            if ($has('bank_details')) {
                $usedByPayouts = $has('wallet_withdrawal_requests')
                    ? DB::table('wallet_withdrawal_requests')->where('user_id', $id)->whereNotNull('bank_detail_id')->pluck('bank_detail_id')->all()
                    : [];
                DB::table('bank_details')->where('user_id', $id)->whereNotIn('id', $usedByPayouts ?: [0])->delete();
                DB::table('bank_details')->where('user_id', $id)->update([
                    'account_holder_name' => 'Deleted user', 'bank_name' => 'Deleted', 'account_number' => '0', 'ifsc_code' => 'DELETED',
                    'branch' => null, 'upi' => null,
                ]);
            }

            $update = [
                'name' => 'Deleted user',
                'f_name' => null, 'l_name' => null,
                'email' => null, 'phone' => null, 'address' => null, 'pincode' => null, 'image' => null,
                'mobile' => 'del'.$id.Str::lower(Str::random(max(1, 15 - strlen('del'.$id)))),
                'password' => Hash::make(Str::random(40)),
                'is_active' => 0,
                'is_logged_in' => 0,
            ];
            $update = array_filter($update, fn ($v, $k) => Schema::hasColumn('users', $k), ARRAY_FILTER_USE_BOTH);
            DB::table('users')->where('id', $id)->update($update);

            if ($has('personal_access_tokens')) {
                DB::table('personal_access_tokens')->where('tokenable_id', $id)->where('tokenable_type', User::class)->delete();
            }
        });
    }
}
