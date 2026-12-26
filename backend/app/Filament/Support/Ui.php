<?php

namespace App\Filament\Support;

use App\Services\Report\DashboardData;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/** তালিকার সেলের ছোট HTML টুকরো (সব e() দিয়ে নিরাপদ) — UI.md §৩.চ */
class Ui
{
    /** tone: green, amber, red, blue, violet, pink, gray */
    public static function pill(string $text, string $tone = 'gray'): HtmlString
    {
        $class = ['green' => 'st-delivered', 'amber' => 'st-pending', 'red' => 'st-cancelled', 'blue' => 'st-confirmed', 'violet' => 'nr-pill-violet', 'pink' => 'nr-pill-pink', 'gray' => 'st-on_hold', 'orange' => 'st-processing'][$tone] ?? 'st-on_hold';

        return new HtmlString('<span class="nr-pill '.$class.'">'.e($text).'</span>');
    }

    /** ছবি + নাম + নিচে ছোট লেখা */
    public static function thumb(?string $path, string $title, ?string $sub = null, bool $bn = true): HtmlString
    {
        $src = $path ? (str_starts_with($path, 'http') ? $path : Storage::disk('public')->url($path)) : \App\Support\Brand::placeholder();

        return new HtmlString('<span class="nr-prod-cell"><img src="'.e($src).'" alt="" loading="lazy"'.($path ? '' : ' data-ph').'><span><b'.($bn ? ' class="nr-bn"' : '').'>'.e($title).'</b>'
            .($sub !== null && $sub !== '' ? '<small>'.e($sub).'</small>' : '').'</span></span>');
    }

    /** দুই লাইন: মোটা + ছোট */
    public static function two(?string $top, ?string $bottom = null): HtmlString
    {
        return new HtmlString('<span class="nr-two"><b class="nr-bn">'.e($top ?? '—').'</b>'.($bottom ? '<small>'.e($bottom).'</small>' : '').'</span>');
    }

    public static function money(float|int|string|null $v): string
    {
        return '৳ '.DashboardData::bdt((float) $v);
    }

    /** বার + % (ব্যবহার, কনভার্শন) */
    public static function bar(?float $pct, string $label = ''): HtmlString
    {
        if ($pct === null) {
            return new HtmlString('<span class="nr-dash-empty">—</span>');
        }
        $p = max(0, min(100, $pct));
        $tone = $p >= 80 ? 'red' : ($p >= 50 ? 'amber' : 'green');

        return new HtmlString('<span class="nr-success t-'.$tone.'"><span class="bar"><span style="width:'.$p.'%"></span></span><b>'.e($label !== '' ? $label : round($pct).'%').'</b></span>');
    }
}
