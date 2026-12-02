<?php

namespace App\Services\Accounting;

use RuntimeException;

/** হিসাবের নিয়ম ভাঙলে (ব্যালেন্স না মেলা, লক তারিখ, গ্রুপ হিসাব …) — মেসেজ অ্যাডমিনকে দেখানো যায় */
class AccountingException extends RuntimeException {}
