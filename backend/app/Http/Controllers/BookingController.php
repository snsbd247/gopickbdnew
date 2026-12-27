<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentService;
use App\Services\Appointments\Appointments;
use App\Services\Auth\OtpService;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** পাবলিক বুকিং: /book (সার্ভিস → দিন → সময় → নাম-ফোন → SMS কোড) আর /a/{token} */
class BookingController extends Controller
{
    private const DRAFT = 'appointment_draft';

    public function __construct(private Appointments $ap) {}

    public function form(Request $r): Response
    {
        abort_unless($this->ap->onlineOn(), 404);
        $services = AppointmentService::where('is_active', true)->where('is_online', true)->orderBy('sort')->orderBy('name')->get();
        $s = $services->firstWhere('id', (int) $r->query('s')) ?? ($services->count() === 1 ? $services->first() : null);
        $days = $s ? $this->ap->days($s) : collect();
        $day = $days->first(fn ($d) => $d->toDateString() === $r->query('d'));
        $times = $day ? array_keys($this->ap->slots($s, $day, null, true)) : [];

        return $this->page('book', compact('services', 's', 'days', 'day', 'times') + ['text' => $this->ap->get(Appointments::TEXT), 'garage' => \App\Services\Garage\Garage::on()]);
    }

    private function page(string $view, array $data): Response
    {
        return response()->view('appointments.'.$view, $data)->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $r, OtpService $otp): RedirectResponse
    {
        abort_unless($this->ap->onlineOn(), 404);
        $d = $r->validate(['service_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'], 'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'], 'plate' => ['nullable', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:500']], ['time.required' => 'Choose a time.']);
        $d['phone'] = Phone::normalize($d['phone']) ?: throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number.']);
        $s = AppointmentService::where('is_active', true)->where('is_online', true)->findOrFail($d['service_id']);
        if (! array_key_exists($d['time'], $this->ap->slots($s, CarbonImmutable::parse($d['date']), null, true))) {
            throw ValidationException::withMessages(['time' => 'That time is not free any more. Please choose another time.']);
        }
        if ($this->ap->get(Appointments::OTP) !== '1') {
            return $this->book($r, $d);
        }
        $otp->send($d['phone'], 'appointment', $r->ip()); // সীমা পার হলে বা SMS না গেলে বার্তাসহ ফেরে
        $r->session()->put(self::DRAFT, $d);

        return redirect('/book/verify');
    }

    public function code(Request $r): Response|RedirectResponse
    {
        abort_unless($this->ap->onlineOn(), 404);
        $d = $r->session()->get(self::DRAFT);

        return $d ? $this->page('verify', ['phone' => substr($d['phone'], 0, 3).'****'.substr($d['phone'], -3)]) : redirect('/book');
    }

    public function verify(Request $r, OtpService $otp): RedirectResponse
    {
        abort_unless($this->ap->onlineOn(), 404);
        $code = $r->validate(['code' => ['required', 'digits:6']])['code'];
        if (! $d = $r->session()->get(self::DRAFT)) {
            return redirect('/book');
        }
        if (! $otp->verify($d['phone'], 'appointment', $code)) {
            throw ValidationException::withMessages(['code' => 'The code is wrong or too old.']);
        }
        $r->session()->forget(self::DRAFT);

        return $this->book($r, $d);
    }

    private function book(Request $r, array $d): RedirectResponse
    {
        try {
            return redirect('/a/'.$this->ap->save(null, $d, null)->token);
        } catch (RuntimeException $e) {
            return redirect('/book?s='.(int) $d['service_id'])->withErrors(['time' => $e->getMessage()])->withInput(collect($d)->only(['name', 'phone', 'plate', 'note'])->all());
        }
    }

    public function show(string $token): Response
    {
        abort_unless(Appointments::on(), 404);

        return $this->page('show', ['a' => Appointment::with('staff:id,name')->where('token', $token)->firstOrFail(), 'canBook' => $this->ap->onlineOn()]);
    }

    public function cancel(string $token): RedirectResponse
    {
        abort_unless(Appointments::on(), 404);
        $a = Appointment::where('token', $token)->firstOrFail();
        try {
            $this->ap->cancelByCustomer($a);
        } catch (RuntimeException $e) {
            return redirect('/a/'.$token)->with('msg', $e->getMessage());
        }

        return redirect('/a/'.$token)->with('msg', 'Your booking is cancelled.');
    }
}
