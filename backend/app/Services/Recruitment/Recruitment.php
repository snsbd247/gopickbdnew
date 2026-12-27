<?php

namespace App\Services\Recruitment;

use App\Filament\Resources\JobApplicantResource;
use App\Jobs\SendShopSms;
use App\Models\Employee;
use App\Models\JobApplicant;
use App\Models\JobPost;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\Phone;
use App\Support\StaffBell;
use App\Sync\Node;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** চাকরির বিজ্ঞপ্তি, পাবলিক আবেদন, ইন্টারভিউ, এক চাপে স্টাফ তালিকায় (মডিউল recruitment, plan.md §১৪.ঠ ১৯) */
class Recruitment
{
    public const MODULE = 'recruitment';

    public const CV_DIR = 'recruitment';

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! Node::isLocal();
    }

    public static function slug(string $title): string
    {
        $s = Str::limit(Str::slug($title) ?: 'job', 80, '');
        for ($n = 2, $x = $s; JobPost::where('slug', $x)->exists(); $n++) {
            $x = $s.'-'.$n;
        }

        return $x;
    }

    /** @param  array<string, mixed>  $d  যাচাই করা ফর্ম */
    public function apply(JobPost $p, array $d, ?UploadedFile $cv): JobApplicant
    {
        $phone = Phone::normalize((string) $d['phone']) ?: throw new RuntimeException('Enter a valid mobile number.');
        if ($p->applicants()->where('phone', $phone)->exists()) {
            throw new RuntimeException('We already have an application from this mobile number for this job.');
        }
        $path = $cv?->store(self::CV_DIR, 'local') ?: null; // নাম এলোমেলো, আসল নাম রাখা হয় না
        try {
            $a = $p->applicants()->create(['phone' => $phone, 'cv' => $path] + collect($d)->only(['name', 'email', 'address', 'experience', 'expected_salary', 'about'])->all());
        } catch (\Throwable $e) {
            $path ? Storage::disk('local')->delete($path) : null;
            throw $e instanceof \Illuminate\Database\UniqueConstraintViolationException ? new RuntimeException('We already have an application from this mobile number for this job.') : $e;
        }
        StaffBell::ring('recruitment', 'New application: '.$p->title, $a->name.' · '.$a->phone, JobApplicantResource::getUrl('view', ['record' => $a->id], panel: 'admin'), 'heroicon-o-document-text', 'info');

        return $a;
    }

    public function move(JobApplicant $a, string $stage): void
    {
        if (! isset(JobApplicant::STAGES[$stage]) || $stage === 'hired') {
            throw new RuntimeException('Choose the stage.');
        }
        if ($a->stage === 'hired') {
            throw new RuntimeException('This person is already in the staff list.');
        }
        $a->update(['stage' => $stage]);
    }

    public function interview(JobApplicant $a, string $at, ?string $place, bool $sms): void
    {
        $when = Carbon::parse($at);
        if ($when->isPast()) {
            throw new RuntimeException('Choose a time that is still to come.');
        }
        if ($a->stage === 'hired') {
            throw new RuntimeException('This person is already in the staff list.');
        }
        $a->update(['stage' => 'interview', 'interview_at' => $when, 'interview_place' => $place ? mb_substr($place, 0, 200) : null]);
        if ($sms) {
            SendShopSms::dispatch($a->phone, Brand::name().': your interview for '.$a->post->title.' is on '.$when->format('j M Y, g:i A').($place ? ' at '.$place : '').'.', 'interview');
        }
    }

    /** @param  array{joining_date:string, basic_salary?:mixed}  $d */
    public function hire(JobApplicant $a, array $d): Employee
    {
        return DB::transaction(function () use ($a, $d) {
            $a = JobApplicant::lockForUpdate()->findOrFail($a->id);
            if ($a->employee_id) {
                throw new RuntimeException('This person is already in the staff list.');
            }
            $p = $a->post;
            $e = Employee::create(['employee_code' => Employee::nextCode(), 'name' => $a->name, 'phone' => $a->phone, 'email' => $a->email, 'address' => $a->address, 'department_id' => $p->department_id, 'designation_id' => $p->designation_id,
                'employment_type' => $p->employment_type, 'joining_date' => $d['joining_date'], 'basic_salary' => round((float) ($d['basic_salary'] ?? 0), 2)]);
            $a->update(['stage' => 'hired', 'employee_id' => $e->id]);

            return $e;
        });
    }
}
