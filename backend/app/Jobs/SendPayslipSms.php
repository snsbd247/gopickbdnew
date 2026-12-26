<?php

namespace App\Jobs;

use App\Models\DemoRecord;
use App\Models\Employee;
use App\Models\NotificationLog;
use App\Models\SalaryPayment;
use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsManager;
use App\Support\Brand;
use App\Support\Modules;
use App\Sync\Node;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** বেতন দেয়া হলে কর্মীকে SMS (v1.47.0, plan.md §১৪.ট-১২): মাস, কত টাকা। সেটিং থেকে চালু। */
class SendPayslipSms implements ShouldQueue
{
    use Queueable;

    public const SETTING = 'general.payslip_sms';

    public int $tries = 1;

    public function __construct(public int $paymentId) {}

    public static function on(): bool
    {
        return Modules::enabled('hrm') && ! Node::isLocal() && (bool) app(SettingsRepository::class)->get(self::SETTING);
    }

    public static function text(SalaryPayment $p): string
    {
        $m = fn ($v) => 'Tk '.rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
        $due = $p->payslip->due();

        return Brand::name().': your salary for '.$p->payslip->run->label().', '.$m($p->amount).' is paid ('
            .(SalaryPayment::METHODS[$p->method] ?? 'Cash').', '.$p->paid_on->format('j M').').'.($due > 0 ? ' Still due '.$m($due).'.' : '');
    }

    public function handle(SmsManager $sms): void
    {
        $p = SalaryPayment::withoutGlobalScopes()->with(['payslip' => fn ($q) => $q->withoutGlobalScopes(), 'payslip.run'])->find($this->paymentId);
        $e = $p ? Employee::withoutGlobalScopes()->find($p->employee_id) : null;
        if (! $p?->payslip || ! $e?->phone || DemoRecord::has($e)) {
            return;
        }
        $text = self::text($p);
        $r = $sms->deliver($e->phone, $text);
        NotificationLog::create([
            'phone' => $e->phone, 'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'payslip',
            'message' => $text, 'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);
    }
}
