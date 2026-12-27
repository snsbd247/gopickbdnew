<?php

namespace App\Support;

use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;

/**
 * private ('local') ফাইলের আপলোড ঘরের পাহারা (v1.51.0)।
 *
 * Filament ঘরের লেখা path যাচাই করে না: ব্রাউজার থেকে `backups/...` পাঠালে সেটা সেভ হতো, আর প্রিভিউয়ের signed লিংকও পাওয়া যেত।
 * এখন শুধু ওই ঘরের নিজের ফোল্ডারের ফাইল চলে।
 */
class PrivateUploads
{
    public static function guard(FileUpload $upload): void
    {
        /** @var ?Closure $info Filament-এর নিজের প্রিভিউ */
        $info = (fn () => $this->getUploadedFileUsing)->call($upload);

        $upload->dehydrateStateUsing(static function (BaseFileUpload $component, ?array $state): mixed {
            $files = array_values(array_filter($state ?? [], fn ($f) => self::ok($component, $f)));

            return $component->isMultiple() ? $files : ($files[0] ?? null);
        })->getUploadedFileUsing(static fn (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array => self::ok($component, $file) && $info ? $info($component, $file, $storedFileNames) : null);
    }

    private static function ok(BaseFileUpload $c, mixed $file): bool
    {
        if (! is_string($file) || $c->getDiskName() !== 'local') {
            return true;
        }
        $dir = trim((string) $c->getDirectory(), '/');

        return $dir !== '' && str_starts_with($file, $dir.'/') && preg_match('#^[A-Za-z0-9][A-Za-z0-9._-]*$#', substr($file, strlen($dir) + 1)) === 1;
    }
}
