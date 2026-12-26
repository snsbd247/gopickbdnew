<?php

namespace App\Support;

use DateTimeInterface;
use RuntimeException;
use Throwable;

/** CSV বা XLSX-এর প্রথম শিট → লেখার সারি (তারিখ Y-m-d)। বড় ফাইল আটকাতে সারি আর কলামের সীমা আছে। */
class SheetReader
{
    public const MAX_ROWS = 5000;
    public const MAX_COLS = 40;

    /** @return array<int, array<int, string>> */
    public static function rows(string $path, string $ext, int $limit = self::MAX_ROWS): array
    {
        $rows = match (strtolower($ext)) {
            'xlsx' => self::xlsx($path, $limit),
            'csv', 'txt' => self::csv($path, $limit),
            default => throw new RuntimeException('Use a CSV or Excel (.xlsx) file. For an old .xls file: open it in Excel and save as .xlsx.'),
        };

        return array_values(array_filter($rows, fn (array $r) => implode('', $r) !== ''));
    }

    private static function csv(string $path, int $limit): array
    {
        $text = (string) file_get_contents($path);
        if (str_starts_with($text, "\xFF\xFE")) {
            $text = mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE');
        } elseif (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (str_starts_with($text, 'PK') || str_starts_with($text, "\xD0\xCF")) {
            throw new RuntimeException('This is an Excel file with a wrong name. Save it as .xlsx or CSV.');
        }
        $head = substr($text, 0, 4000);
        $sep = collect([',', ';', "\t", '|'])->sortByDesc(fn ($s) => substr_count($head, $s))->first();
        $h = fopen('php://temp', 'r+');
        fwrite($h, $text);
        rewind($h);
        $out = [];
        while (count($out) < $limit && ($r = fgetcsv($h, null, $sep, '"', '')) !== false) {
            $out[] = self::clean($r);
        }
        fclose($h);

        return $out;
    }

    private static function xlsx(string $path, int $limit): array
    {
        try {
            return self::readXlsx($path, $limit);
        } catch (Throwable) {
            // কিছু প্রোগ্রামের ফাইলে styles.xml-এ numFmtId থাকে না (নিয়মে চলে, OpenSpout পারে না) — বসিয়ে আবার চেষ্টা
        }
        $copy = tempnam(sys_get_temp_dir(), 'xls');
        try {
            copy($path, $copy);
            $zip = new \ZipArchive;
            if ($zip->open($copy) === true) {
                $stat = $zip->statName('xl/styles.xml');
                if ($stat && $stat['size'] < 5_000_000) {
                    $zip->addFromString('xl/styles.xml', (string) preg_replace('/<xf(?![^>]*numFmtId)(?=[\s\/>])/', '<xf numFmtId="0"', (string) $zip->getFromName('xl/styles.xml')));
                }
                $zip->close();
            }

            return self::readXlsx($copy, $limit);
        } catch (Throwable) {
            throw new RuntimeException('This Excel file could not be read. Open it in Excel, save as .xlsx or CSV and try again.');
        } finally {
            @unlink($copy);
        }
    }

    private static function readXlsx(string $path, int $limit): array
    {
        $reader = new \OpenSpout\Reader\XLSX\Reader;
        $out = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $out[] = self::clean($row->toArray());
                    if (count($out) >= $limit) {
                        break;
                    }
                }
                break; // শুধু প্রথম শিট
            }
        } finally {
            $reader->close();
        }

        return $out;
    }

    /** @return array<int, string> */
    private static function clean(array $cells): array
    {
        return array_map(function ($v) {
            if ($v instanceof DateTimeInterface) {
                return $v->format('Y-m-d');
            }
            if (is_float($v)) {
                $v = round($v, 4);
            }

            return is_scalar($v) ? trim((string) preg_replace('/\s+/u', ' ', (string) $v)) : '';
        }, array_slice(array_values($cells), 0, self::MAX_COLS));
    }
}
