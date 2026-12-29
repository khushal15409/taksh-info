<?php

namespace App\Helpers;

use App\Models\ProductReturn;
use App\Models\ServiceMarketplaceBooking;
use App\Models\User;

/**
 * What sends an email from the website. Order emails are sent with the other
 * order notices (Services\Orders\LogOrderNotifier). Admin's own list is in taksh-admin.
 */
class MailEvents
{
    public static function register(): void
    {
        // Customers sign up with a mobile number only, so the welcome waits for their first email.
        User::saved(function (User $user) {
            if ($user->user_type === User::TYPE_CUSTOMER && $user->email && ! $user->getOriginal('email')) {
                AppMail::customer('customer_welcome', $user->id);
            }
        });

        ProductReturn::created(function (ProductReturn $return) {
            AppMail::productReturn('return_requested', $return->id);
            AppMail::productReturn('vendor_return_requested', $return->id);
        });

        ServiceMarketplaceBooking::updated(function (ServiceMarketplaceBooking $booking) {
            if ($booking->wasChanged('payment_status') && $booking->payment_status === 'paid') {
                AppMail::booking('booking_paid', $booking->id);
            }
            if ($booking->wasChanged('status') && $booking->status === ServiceMarketplaceBooking::STATUS_CANCELLED) {
                AppMail::booking('booking_cancelled', $booking->id);
            }
        });
    }
}
