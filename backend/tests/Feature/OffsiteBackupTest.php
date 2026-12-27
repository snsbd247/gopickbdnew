<?php

namespace Tests\Feature;

use App\Filament\Pages\BackupSettings;
use App\Models\BackupUpload;
use App\Models\User;
use App\Services\Backup\OffsiteBackup;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Google Drive-এ তালা দেয়া ব্যাকআপ (plan.md §১৪.ঠ-২) — আসল Google-এ কিছু যায় না */
class OffsiteBackupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->owner = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->owner->assignRole(User::ROLE_SUPER_ADMIN);
        $tmp = sys_get_temp_dir().'/nr-bak-'.getmypid();
        File::ensureDirectoryExists($tmp.'/app/backups');
        app()->useStoragePath($tmp);
        $this->dir = $tmp.'/app/backups';
        Cache::forget('backup.google.token');
        Cache::forget('backup.warned');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->dir, 2));
        parent::tearDown();
    }

    private function connect(): OffsiteBackup
    {
        $s = app(SettingsRepository::class);
        $s->set(OffsiteBackup::CLIENT_ID, 'cid');
        foreach ([OffsiteBackup::CLIENT_SECRET => 'sec', OffsiteBackup::REFRESH => 'ref', OffsiteBackup::PASSWORD => 'long-password-1'] as $k => $v) {
            $s->set($k, $v, true);
        }

        return app(OffsiteBackup::class);
    }

    private function fakeFile(string $name = 'db-2026-12-27_030000.sql.gz', int $bytes = 9_000_000): string
    {
        file_put_contents($p = $this->dir.'/'.$name, random_bytes($bytes));

        return $p;
    }

    public function test_file_is_encrypted_and_sent_in_pieces(): void
    {
        $b = $this->connect();
        $path = $this->fakeFile();
        $got = '';
        Http::fake(function (Request $r) use (&$got) {
            $url = $r->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'at', 'expires_in' => 3600]);
            }
            if (str_contains($url, 'uploadType=resumable')) {
                $this->assertSame(['folder1'], $r['parents']);

                return Http::response([], 200, ['Location' => 'https://upload.example/session']);
            }
            if (str_contains($url, 'drive/v3/files?fields=id')) {
                return Http::response(['id' => 'folder1']);
            }
            preg_match('#bytes (\d+)-(\d+)/(\d+)#', $r->header('Content-Range')[0], $m);
            $this->assertSame(strlen($got), (int) $m[1]);
            $got .= $r->body();

            return strlen($got) === (int) $m[3] ? Http::response(['id' => 'file1']) : Http::response('', 308, ['Range' => 'bytes=0-'.(strlen($got) - 1)]);
        });

        $row = $b->queue($path, 'db')->fresh(); // কিউ sync, তাই এখনই শেষ
        $this->assertSame(['done', 'file1'], [$row->status, $row->drive_id]);
        $this->assertNotNull($row->done_at);

        // যা গেছে সেটা তালা দেয়া, আর পাসওয়ার্ড দিয়ে হুবহু খোলে
        $zip = new \ZipArchive;
        file_put_contents($f = $this->dir.'/check.zip', $got);
        $this->assertTrue($zip->open($f));
        $this->assertFalse($zip->getFromIndex(0));
        $zip->setPassword('long-password-1');
        $this->assertSame(md5_file($path), md5($zip->getFromIndex(0)));
        $zip->close();
        $this->assertFileDoesNotExist($path.'.enc.zip'); // পাঠানোর পরে বাড়তি কপি থাকে না
    }

    public function test_nothing_is_sent_without_account_or_password(): void
    {
        Http::preventStrayRequests();
        $this->assertNull(app(OffsiteBackup::class)->queue($this->fakeFile(bytes: 10), 'db'));
        $this->connect();
        app(SettingsRepository::class)->set(OffsiteBackup::PASSWORD, null, true);
        config(['backup.zip_password' => null]);
        $this->assertNull(app(OffsiteBackup::class)->queue($this->dir.'/db-2026-12-27_030000.sql.gz', 'db'));
        $this->assertSame(0, BackupUpload::count());
    }

    public function test_failure_is_shown_and_owner_is_warned_after_two_days(): void
    {
        $this->connect();
        $this->travel(3)->days();
        $p = $this->fakeFile('db-'.now()->format('Y-m-d_His').'.sql.gz', 10);
        touch($p, now()->getTimestamp());
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->artisan('backup:check')->assertSuccessful();
        $row = BackupUpload::sole();
        $this->assertStringContainsString('connect the Google account again', $row->error);
        $this->assertSame(1, $this->owner->notifications()->count());
        $this->artisan('backup:check')->assertSuccessful();
        $this->assertSame(1, $this->owner->notifications()->count()); // দিনে একবার

        $this->actingAs($this->owner, 'web');
        $this->get(BackupSettings::getUrl())->assertOk()->assertSee('connect the Google account again');
    }

    public function test_settings_page_and_google_connection(): void
    {
        $this->actingAs($this->owner, 'web');
        Livewire::test(BackupSettings::class)->fillForm(['password' => 'short', 'client_id' => 'cid', 'client_secret' => 'sec', 'keep_days' => 30])->call('save')->assertHasFormErrors(['password'])
            ->fillForm(['password' => 'long-password-1'])->call('save')->assertHasNoFormErrors()->assertDontSee('long-password-1');
        $this->assertStringNotContainsString('long-password-1', (string) \DB::table('settings')->where('key', OffsiteBackup::PASSWORD)->value('value'));

        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600]),
            'www.googleapis.com/drive/v3/about*' => Http::response(['user' => ['emailAddress' => 'owner@example.com']])]);
        $to = $this->get(route('backup.google.start'))->assertRedirectContains('accounts.google.com')->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->get(route('backup.google.callback', ['code' => 'x', 'state' => 'forged']))->assertStatus(419);
        $this->get(route('backup.google.start'));
        $this->get(route('backup.google.callback', ['code' => 'x', 'state' => session('backup.google.state')]))->assertRedirect(BackupSettings::getUrl());
        $this->assertTrue(app(OffsiteBackup::class)->ready());
        $this->get(BackupSettings::getUrl())->assertOk()->assertSee('owner@example.com');

        $mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($mgr, 'web');
        $this->get(BackupSettings::getUrl())->assertForbidden();
        $this->get(route('backup.google.start'))->assertForbidden();
    }
}
