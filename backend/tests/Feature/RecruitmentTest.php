<?php

namespace Tests\Feature;

use App\Filament\Resources\JobApplicantResource\Pages\ListJobApplicants;
use App\Filament\Resources\JobApplicantResource\Pages\ViewJobApplicant;
use App\Filament\Resources\JobPostResource\Pages\CreateJobPost;
use App\Jobs\SendShopSms;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobApplicant;
use App\Models\JobPost;
use App\Models\User;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** নিয়োগ (মডিউল recruitment, plan.md §১৪.ঠ ১৯) */
class RecruitmentTest extends TestCase
{
    use RefreshDatabase, Stage4Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->start(['recruitment', 'hrm']);
    }

    private function job(array $d = []): JobPost
    {
        return JobPost::create($d + ['slug' => 'sales-man', 'title' => 'Sales man', 'description' => 'Sell things', 'status' => 'open', 'department_id' => Department::firstOrCreate(['name' => 'Sales'])->id]);
    }

    public function test_public_page_shows_only_open_jobs(): void
    {
        Livewire::test(CreateJobPost::class)->fillForm(['title' => 'Shop manager', 'description' => 'Run the shop', 'status' => 'open', 'closes_on' => '2027-01-20'])->call('create')->assertHasNoFormErrors();
        $this->job(['status' => 'draft']);
        $this->job(['slug' => 'old', 'title' => 'Old job', 'closes_on' => '2027-01-09']);
        auth()->logout();
        $this->get('/jobs')->assertOk()->assertSee('Shop manager')->assertDontSee('Sales man')->assertDontSee('Old job');
        $this->get('/jobs/shop-manager')->assertOk()->assertSee('Run the shop');
        $this->get('/jobs/sales-man')->assertNotFound();
        $this->post('/jobs/old', ['name' => 'X', 'phone' => '01811000111'])->assertNotFound();
    }

    public function test_apply_with_a_private_cv(): void
    {
        $this->job();
        auth()->logout();
        $d = ['name' => 'Rafi', 'phone' => '01811000111', 'expected_salary' => 15000];
        $this->post('/jobs/sales-man', $d + ['cv' => UploadedFile::fake()->create('x.php', 10, 'application/x-php')])->assertSessionHasErrors('cv');
        $this->post('/jobs/sales-man', $d + ['cv' => UploadedFile::fake()->create('cv.pdf', 6000, 'application/pdf')])->assertSessionHasErrors('cv');
        $this->post('/jobs/sales-man', $d + ['website' => 'spam.test'])->assertRedirect();
        $this->assertSame(0, JobApplicant::count());

        $this->post('/jobs/sales-man', $d + ['stage' => 'selected', 'rating' => 10, 'cv' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])->assertRedirect('/jobs/sales-man')->assertSessionHasNoErrors();
        $a = JobApplicant::sole();
        $this->assertSame(['new', null], [$a->stage, $a->rating]); // ফর্ম দিয়ে ধাপ বদলানো যায় না
        Storage::disk('local')->assertExists($a->cv);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(1, $this->mgr->notifications()->count());
        $this->post('/jobs/sales-man', ['phone' => '+8801811000111'] + $d + ['cv' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])->assertSessionHasErrors('phone');
        $this->assertSame([1, 1], [JobApplicant::count(), count(Storage::disk('local')->allFiles('recruitment'))]);

        $url = route('admin.applicants.cv', $a->id);
        $this->get($url)->assertForbidden();
        $this->actingAs($this->staff(User::ROLE_CASHIER), 'web')->get($url)->assertForbidden();
        $r = $this->actingAs($this->mgr, 'web')->get($url)->assertOk();
        $this->assertStringContainsString('attachment', $r->headers->get('Content-Disposition'));
        $path = $a->cv;
        Livewire::test(ViewJobApplicant::class, ['record' => $a->id])->callAction('delete');
        Storage::disk('local')->assertMissing($path);
    }

    public function test_interview_select_and_hire_with_one_click(): void
    {
        Queue::fake();
        $a = $this->job()->applicants()->create(['name' => 'Rafi', 'phone' => '01811000111']);
        Livewire::test(ListJobApplicants::class)->assertCanSeeTableRecords([$a]);
        Livewire::test(ViewJobApplicant::class, ['record' => $a->id])->assertActionHidden('hire')
            ->callAction('interview', ['at' => '2027-01-09 10:00'])->assertNotified('Choose a time that is still to come.');
        Livewire::test(ViewJobApplicant::class, ['record' => $a->id])->callAction('interview', ['at' => '2027-01-15 10:00', 'place' => 'Head office', 'sms' => true])->assertHasNoActionErrors();
        Queue::assertPushed(SendShopSms::class, 1);
        $this->assertSame('interview', $a->fresh()->stage);
        Livewire::test(ViewJobApplicant::class, ['record' => $a->id])->callAction('marks', ['rating' => 8, 'staff_note' => 'Good'])->call('stage', 'selected')
            ->callAction('hire', ['joining_date' => '2027-02-01', 'basic_salary' => 15000])->assertHasNoActionErrors();
        $e = Employee::sole();
        $this->assertEquals(['Rafi', '01811000111', 'Sales', 15000], [$e->name, $e->phone, $e->department->name, $e->basic_salary]);
        $this->assertSame(['hired', $e->id, 8], [$a->fresh()->stage, $a->fresh()->employee_id, $a->fresh()->rating]);
        Livewire::test(ViewJobApplicant::class, ['record' => $a->id])->assertActionHidden('hire')->call('stage', 'rejected')->assertForbidden();
    }

    public function test_module_off(): void
    {
        $this->job();
        Modules::save(['hrm' => false]);
        $this->get('/jobs/sales-man')->assertNotFound();
        $this->get('/admin/hr/jobs')->assertForbidden();
    }
}
