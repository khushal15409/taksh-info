<?php

namespace App\Exceptions;

use App\Helpers\Rupee;

/** The order would cost something else than the total the customer was shown, so it is not placed. */
class CheckoutTotalChangedException extends CartProblemException
{
    public function __construct(float $newTotal)
    {
        parent::__construct(
            'Your order total is now '.Rupee::format($newTotal, 2).'. Please check it and confirm again.',
            409,
            ['code' => 'total_changed', 'total' => $newTotal],
        );
    }
}
