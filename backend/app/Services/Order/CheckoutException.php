<?php

namespace App\Services\Order;

use RuntimeException;

/** চেকআউটের ব্যবসায়িক ভুল (স্টক নেই, কুপন ভুল, ব্লকড) — API-তে 422 হিসেবে যায় */
class CheckoutException extends RuntimeException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
