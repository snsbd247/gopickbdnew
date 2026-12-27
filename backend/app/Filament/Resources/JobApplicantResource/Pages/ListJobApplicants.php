<?php

namespace App\Filament\Resources\JobApplicantResource\Pages;

use App\Filament\Resources\JobApplicantResource;
use App\Filament\Support\NrListPage;
use App\Models\JobApplicant;
use App\Models\JobPost;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListJobApplicants extends ListRecords
{
    use NrListPage;

    protected static string $resource = JobApplicantResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Applications', 'subtitle' => 'People who applied for your jobs', 'icon' => 'heroicon-o-document-text', 'unit' => 'applications', 'search' => 'Search name or mobile...'];
    }

    public function nrCards(): array
    {
        $n = JobApplicant::selectRaw('stage, count(*) n')->groupBy('stage')->pluck('n', 'stage');

        return collect(['new' => ['blue', 'heroicon-o-inbox'], 'short' => ['violet', 'heroicon-o-star'], 'interview' => ['amber', 'heroicon-o-calendar'], 'selected' => ['green', 'heroicon-o-check-circle']])
            ->map(fn ($c, $k) => [JobApplicant::STAGES[$k][0], (int) ($n[$k] ?? 0), $c[0], $c[1], $k])->values()->all();
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return isset(JobApplicant::STAGES[$card]) ? $q->where('stage', $card) : $q;
    }

    public function nrFilters(): array
    {
        return ['post' => ['All jobs', JobPost::orderByDesc('id')->pluck('title', 'id')->all()], 'stage' => ['All stages', array_map(fn ($s) => $s[0], JobApplicant::STAGES)]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('post')->when($this->fv('post'), fn ($w, $v) => $w->where('job_post_id', $v))->when($this->fv('stage'), fn ($w, $v) => $w->where('stage', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'phone', 'email'];
    }
}
