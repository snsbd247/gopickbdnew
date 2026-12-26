<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** বিক্রির কমিশন/ইনসেনটিভের নিয়ম (v1.47.0) */
class CommissionRule extends Model
{
    public const TYPES = ['percent' => 'Percent of sales', 'target' => 'Target bonus (steps)'];

    /** কোন বিক্রি ধরা হয় */
    public const SOURCES = [Order::SOURCE_POS => 'POS', Order::SOURCE_STORE => 'Sales (shop invoice)', Order::SOURCE_FIELD => 'Field sales (SR)'];

    protected $fillable = ['name', 'type', 'percent', 'steps', 'sources', 'employee_ids', 'is_active'];

    protected $casts = ['percent' => 'decimal:2', 'steps' => 'array', 'sources' => 'array', 'employee_ids' => 'array', 'is_active' => 'boolean'];

    protected $attributes = ['type' => 'percent', 'is_active' => true];

    /** @return string[] */
    public function sourceKeys(): array
    {
        return array_values(array_intersect(array_keys(self::SOURCES), $this->sources ?: [])) ?: array_keys(self::SOURCES);
    }

    public function covers(int $employeeId): bool
    {
        return ! $this->employee_ids || in_array($employeeId, array_map('intval', $this->employee_ids), true);
    }

    /** এই বিক্রিতে কত টাকা */
    public function amountFor(float $sales): float
    {
        if ($sales <= 0) {
            return 0;
        }
        if ($this->type === 'percent') {
            return round($sales * (float) $this->percent / 100, 2);
        }
        $hit = collect($this->steps)->filter(fn ($s) => (float) ($s['from'] ?? 0) > 0 && $sales >= (float) $s['from'])->sortByDesc(fn ($s) => (float) $s['from'])->first();

        return round((float) ($hit['amount'] ?? 0), 2);
    }

    /** "2% of sales" / "৳100,000 → ৳2,000 · ..." */
    public function summary(): string
    {
        if ($this->type === 'percent') {
            return rtrim(rtrim(number_format((float) $this->percent, 2), '0'), '.').'% of sales';
        }

        return collect($this->steps)->sortBy(fn ($s) => (float) ($s['from'] ?? 0))
            ->map(fn ($s) => '৳'.number_format((float) ($s['from'] ?? 0)).' or more → ৳'.number_format((float) ($s['amount'] ?? 0)))->implode(' · ');
    }
}
