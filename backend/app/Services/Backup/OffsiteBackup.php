<?php

namespace App\Services\Backup;

use App\Jobs\UploadBackup;
use App\Models\BackupUpload;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/**
 * সার্ভারের বাইরে ব্যাকআপ: Google Drive (plan.md §১৪.ঠ-২)।
 * - ফাইল আগে AES-256 পাসওয়ার্ড-জিপ হয়, তারপর যায়; Google বা অন্য কেউ খুলতে পারে না।
 * - `drive.file` অনুমতি: এই সফটওয়্যার শুধু নিজের তোলা ফাইল দেখে, মালিকের Drive-এর আর কিছু নয়।
 * - বড় ফাইল টুকরো টুকরো (resumable) যায়; প্রতিটা job ৪০ সেকেন্ডের বেশি নেয় না, তাই SMS-এর কিউ আটকায় না।
 */
class OffsiteBackup
{
    public const CLIENT_ID = 'backup.google.client_id';
    public const CLIENT_SECRET = 'backup.google.client_secret';
    public const REFRESH = 'backup.google.refresh_token';
    public const FOLDER = 'backup.google.folder_id';
    public const ACCOUNT = 'backup.google.account';
    public const PASSWORD = 'backup.password';
    public const KEEP = 'backup.google.keep_days';

    /** Google-এর নিয়ম: টুকরো ২৫৬KB-এর গুণিতক */
    public const CHUNK = 8 * 1024 * 1024;

    public const SLICE_SECONDS = 40;

    public const MAX_TRIES = 6;

    public function __construct(private SettingsRepository $s) {}

    public function hasClient(): bool
    {
        return (bool) $this->s->get(self::CLIENT_ID) && (bool) $this->s->get(self::CLIENT_SECRET);
    }

    public function connected(): bool
    {
        return $this->hasClient() && (bool) $this->s->get(self::REFRESH);
    }

    public function password(): string
    {
        return (string) ($this->s->get(self::PASSWORD) ?: config('backup.zip_password'));
    }

    /** সব ঠিকঠাক: অ্যাকাউন্ট যুক্ত আর পাসওয়ার্ড আছে */
    public function ready(): bool
    {
        return $this->connected() && $this->password() !== '';
    }

    // ---------- Google অ্যাকাউন্ট যুক্ত করা ----------

    public function redirectUri(): string
    {
        return route('backup.google.callback');
    }

    public function authUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->s->get(self::CLIENT_ID), 'redirect_uri' => $this->redirectUri(), 'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/drive.file', 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
        ]);
    }

    public function connect(string $code): void
    {
        $r = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'code' => $code, 'client_id' => $this->s->get(self::CLIENT_ID), 'client_secret' => $this->s->get(self::CLIENT_SECRET),
            'redirect_uri' => $this->redirectUri(), 'grant_type' => 'authorization_code',
        ]);
        if (! $r->successful() || ! $r->json('refresh_token')) {
            throw new RuntimeException('Google did not accept the connection: '.$this->message($r));
        }
        $this->s->set(self::REFRESH, $r->json('refresh_token'), true);
        $this->s->set(self::FOLDER, null);
        Cache::put('backup.google.token', $r->json('access_token'), max(60, (int) $r->json('expires_in', 3600) - 120));
        $about = $this->http()->get('https://www.googleapis.com/drive/v3/about', ['fields' => 'user(emailAddress)']);
        $this->s->set(self::ACCOUNT, $about->json('user.emailAddress'));
    }

    public function disconnect(): void
    {
        $t = $this->s->get(self::REFRESH);
        foreach ([self::REFRESH, self::FOLDER, self::ACCOUNT] as $k) {
            $this->s->set($k, null, $k === self::REFRESH);
        }
        Cache::forget('backup.google.token');
        $t && rescue(fn () => Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', ['token' => $t]), report: false);
    }

    private function token(): string
    {
        if ($t = Cache::get('backup.google.token')) {
            return $t;
        }
        $r = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $this->s->get(self::CLIENT_ID), 'client_secret' => $this->s->get(self::CLIENT_SECRET),
            'refresh_token' => $this->s->get(self::REFRESH), 'grant_type' => 'refresh_token',
        ]);
        if (! $r->successful() || ! $r->json('access_token')) {
            throw new RuntimeException(in_array($r->json('error'), ['invalid_grant', 'unauthorized_client'], true)
                ? 'Google access was removed or expired. Open Settings → Backup and connect the Google account again.' : 'Google login failed: '.$this->message($r));
        }
        Cache::put('backup.google.token', $r->json('access_token'), max(60, (int) $r->json('expires_in', 3600) - 120));

        return $r->json('access_token');
    }

    private function http(int $timeout = 30): PendingRequest
    {
        return Http::withToken($this->token())->timeout($timeout);
    }

    private function message(Response $r): string
    {
        $e = $r->json('error_description') ?? $r->json('error.message') ?? $r->json('error') ?? 'HTTP '.$r->status();

        return mb_substr(is_string($e) ? $e : 'HTTP '.$r->status(), 0, 200);
    }

    /** Drive-এ দোকানের নামে একটা ফোল্ডার */
    private function folder(): string
    {
        if ($id = $this->s->get(self::FOLDER)) {
            return $id;
        }
        $r = $this->http()->post('https://www.googleapis.com/drive/v3/files?fields=id', ['name' => Brand::name().' backup', 'mimeType' => 'application/vnd.google-apps.folder']);
        if (! $r->successful()) {
            throw new RuntimeException('Could not make the Drive folder: '.$this->message($r));
        }
        $this->s->set(self::FOLDER, $r->json('id'));

        return $r->json('id');
    }

    // ---------- ফাইল পাঠানো ----------

    public static function dir(): string
    {
        return storage_path('app/backups');
    }

    public function queue(string $path, string $kind): ?BackupUpload
    {
        if (! $this->ready() || ! is_file($path)) {
            return null;
        }
        $row = BackupUpload::firstOrCreate(['file' => basename($path)], ['kind' => $kind, 'status' => 'pending']);
        if ($row->status !== 'done') {
            $row->update(['status' => 'pending', 'tries' => 0]);
            UploadBackup::dispatch($row->id);
        }

        return $row;
    }

    /** পাসওয়ার্ড-জিপ (AES-256)। ছবির জিপ আবার চাপা হয় না, শুধু তালা দেয়া হয়। */
    public function encrypt(string $file): string
    {
        $target = $file.'.enc.zip';
        if (is_file($target)) {
            return $target;
        }
        if (! class_exists(ZipArchive::class) || ! defined('ZipArchive::EM_AES_256')) {
            throw new RuntimeException('The PHP zip extension on this server cannot encrypt files.');
        }
        $free = @disk_free_space(dirname($file));
        if ($free !== false && $free < filesize($file) * 1.1) {
            throw new RuntimeException('Not enough free space on the server to prepare the encrypted copy.');
        }
        $name = basename($file);
        $tmp = $target.'.tmp';
        $zip = new ZipArchive;
        $ok = $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true && $zip->addFile($file, $name)
            && $zip->setCompressionName($name, ZipArchive::CM_STORE) && $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $this->password());
        if (! $ok || ! $zip->close()) {
            @unlink($tmp);
            throw new RuntimeException('Could not encrypt the backup file.');
        }
        @chmod($tmp, 0600);
        rename($tmp, $target);

        return $target;
    }

    /** ৪০ সেকেন্ডের মতো পাঠায়; বাকি থাকলে true (আবার job) */
    public function sendSlice(BackupUpload $row): bool
    {
        $src = self::dir().'/'.$row->file;
        if (! is_file($src)) {
            throw new RuntimeException('The backup file is no longer on the server.');
        }
        $enc = $this->encrypt($src);
        $size = filesize($enc);
        if ($row->session_url && $row->size !== $size) {
            $row->fill(['session_url' => null, 'sent' => 0]); // নতুন করে তৈরি ফাইল → নতুন করে শুরু
        }
        if (! $row->session_url) {
            $r = $this->http()->withHeaders(['X-Upload-Content-Type' => 'application/zip', 'X-Upload-Content-Length' => (string) $size])
                ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id', ['name' => basename($enc), 'parents' => [$this->folder()]]);
            if ($r->status() === 404) {
                $this->s->set(self::FOLDER, null); // মালিক ফোল্ডার মুছেছে → পরের বার নতুন
            }
            if (! $r->successful() || ! $r->header('Location')) {
                throw new RuntimeException('Drive did not start the upload: '.$this->message($r));
            }
            $row->fill(['session_url' => $r->header('Location'), 'sent' => 0]);
        }
        $row->fill(['status' => 'sending', 'size' => $size, 'error' => null])->save();

        $end = microtime(true) + self::SLICE_SECONDS;
        $f = fopen($enc, 'rb');
        try {
            while (microtime(true) < $end) {
                fseek($f, $row->sent);
                $body = (string) fread($f, self::CHUNK);
                $to = $row->sent + strlen($body) - 1;
                $r = $this->http(120)->withoutRedirecting()->withHeaders(['Content-Range' => "bytes {$row->sent}-{$to}/{$size}"])
                    ->withBody($body, 'application/zip')->put($row->session_url);
                if ($r->successful()) {
                    $row->update(['status' => 'done', 'sent' => $size, 'drive_id' => $r->json('id'), 'done_at' => now(), 'session_url' => null]);
                    @unlink($enc);

                    return false;
                }
                if (in_array($r->status(), [404, 410], true)) { // লিংকের মেয়াদ শেষ
                    $row->update(['session_url' => null, 'sent' => 0]);

                    return true;
                }
                if ($r->status() !== 308) {
                    throw new RuntimeException('Drive upload stopped: '.$this->message($r));
                }
                $row->update(['sent' => preg_match('/-(\d+)$/', (string) $r->header('Range'), $m) ? (int) $m[1] + 1 : 0]);
            }
        } finally {
            fclose($f);
        }

        return true;
    }

    /** Drive-এর পুরনো ফাইল মোছা (শুধু এই সফটওয়্যারের তোলা): DB keep_days দিন, ছবি আর গোপন কাগজ ৪টা করে */
    public function prune(): void
    {
        $days = max(7, (int) $this->s->get(self::KEEP, 30));
        $old = BackupUpload::where('kind', 'db')->where('status', 'done')->where('done_at', '<', now()->subDays($days))->whereNotNull('drive_id')->get();
        $pics = fn (string $kind) => BackupUpload::where('kind', $kind)->where('status', 'done')->whereNotNull('drive_id')->orderByDesc('id')->get()->slice(4);
        foreach ($old->concat($pics('uploads'))->concat($pics('private'))->take(20) as $row) {
            $r = $this->http()->delete('https://www.googleapis.com/drive/v3/files/'.$row->drive_id);
            if ($r->successful() || $r->status() === 404) {
                $row->update(['drive_id' => null]);
            }
        }
    }

    public function lastDone(string $kind = 'db'): ?BackupUpload
    {
        return BackupUpload::where('kind', $kind)->where('status', 'done')->latest('done_at')->first();
    }

    /** সার্ভারের সবচেয়ে নতুন ব্যাকআপ */
    public static function latestLocal(string $kind = 'db'): ?string
    {
        $files = glob(self::dir().'/'.($kind === 'db' ? 'db-*.sql.gz' : $kind.'-*.zip')) ?: [];
        $files = array_filter($files, fn ($f) => ! str_ends_with($f, '.enc.zip'));
        sort($files);

        return end($files) ?: null;
    }
}
