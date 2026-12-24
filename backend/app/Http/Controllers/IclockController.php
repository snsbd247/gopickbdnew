<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDevice;
use App\Services\Hrm\Biometric;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ZKTeco-র ADMS / "Cloud Server" (push) প্রোটোকল — মেশিন নিজেই সাইটে পাঠায়, অফিসে কম্পিউটার লাগে না।
 * মেশিনে: COMM → Cloud Server Setting → Server address = এই সাইটের ডোমেইন, port 80 (বা 443 + HTTPS)।
 *   GET  /iclock/cdata?SN=..           হ্যান্ডশেক — সেটিং ফেরত
 *   POST /iclock/cdata?SN=..&table=ATTLOG   পাঞ্চ (PIN \t সময় \t state \t verify)
 *   GET  /iclock/getrequest?SN=..      কোনো কমান্ড নেই → OK
 *   POST /iclock/devicecmd?SN=..       → OK
 * শুধু তালিকায় থাকা আর চালু মেশিনের সিরিয়াল নম্বর মানা হয়; মডিউল বন্ধ থাকলে 404।
 * session/CSRF/cookie ছাড়া (routes/iclock.php) — মেশিন কয়েক সেকেন্ড পরপর আসে।
 */
class IclockController extends Controller
{
    private function device(Request $request): ?AttendanceDevice
    {
        abort_unless(Biometric::on(), 404);
        $sn = substr(trim((string) $request->query('SN', '')), 0, 40);
        if ($sn === '') {
            return null;
        }
        $d = AttendanceDevice::where('serial_no', $sn)->first();
        if (! $d) {
            Biometric::rememberUnknown($sn, $request->ip());

            return null;
        }
        if (! $d->is_active) {
            return null;
        }
        $d->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->save();

        return $d;
    }

    private static function text(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain']);
    }

    public function cdata(Request $request): Response
    {
        $d = $this->device($request);
        if ($request->isMethod('get')) {
            if (! $d) {
                return self::text('OK');
            }
            if ($info = $request->query('pushver')) {
                $d->forceFill(['info' => substr('pushver '.$info.' '.(string) $request->query('language', ''), 0, 255)])->save();
            }

            return self::text(implode("\n", [
                'GET OPTION FROM: '.$d->serial_no,
                'ATTLOGStamp='.($d->attlog_stamp ?: 'None'),
                'OPERLOGStamp=9999',
                'ATTPHOTOStamp=None',
                'ErrorDelay=60',
                'Delay=30',
                'TransTimes=00:00;14:05',
                'TransInterval=1',
                'TransFlag=TransData AttLog',
                'TimeZone=6',
                'Realtime=1',
                'Encrypt=None',
            ]));
        }

        if ($d && strtoupper((string) $request->query('table')) === 'ATTLOG') {
            $body = substr((string) $request->getContent(), 0, 2_000_000);
            $rows = Biometric::parse($body);
            $new = app(Biometric::class)->store($d, $rows);
            if ($stamp = $request->query('Stamp')) {
                $d->forceFill(['attlog_stamp' => substr((string) $stamp, 0, 40)])->save();
            }

            return self::text('OK: '.count($rows));
        }

        return self::text('OK'); // OPERLOG, ATTPHOTO, options, অচেনা মেশিন — নেয়া হয় না
    }

    public function getrequest(Request $request): Response
    {
        $this->device($request);

        return self::text('OK');
    }

    public function devicecmd(Request $request): Response
    {
        $this->device($request);

        return self::text('OK');
    }
}
