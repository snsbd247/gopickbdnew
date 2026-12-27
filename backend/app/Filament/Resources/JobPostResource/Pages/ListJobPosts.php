<?php

namespace App\Filament\Resources\JobPostResource\Pages;

use App\Filament\Resources\JobPostResource;
use App\Filament\Support\NrListPage;
use App\Models\JobApplicant;
use App\Models\JobPost;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListJobPosts extends ListRecords
{
    use NrListPage;

    protected static string $resource = JobPostResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Jobs', 'subtitle' => 'People apply at '.url('/jobs'), 'icon' => 'heroicon-o-megaphone', 'unit' => 'jobs', 'search' => 'Search job...'];
    }

    public function nrCards(): array
    {
        return [
            ['Open', $this->nrScope(JobPost::query(), 'open')->count(), 'green', 'heroicon-o-megaphone', 'open'],
            ['New applications', JobApplicant::where('stage', 'new')->count(), 'blue', 'heroicon-o-document-text', null],
            ['Interviews ahead', JobApplicant::where('stage', 'interview')->where('interview_at', '>=', now())->count(), 'amber', 'heroicon-o-calendar', null],
            ['Hired', JobApplicant::where('stage', 'hired')->count(), 'violet', 'heroicon-o-user-plus', null],
        ];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Public page', 'icon' => 'heroicon-o-arrow-top-right-on-square', 'url' => url('/jobs')],
            ...(JobPostResource::canCreate() ? [['label' => 'Add job', 'icon' => 'heroicon-o-plus', 'url' => JobPostResource::getUrl('create'), 'solid' => true]] : [])];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('status', 'open')->where(fn ($w) => $w->whereNull('closes_on')->orWhereDate('closes_on', '>=', today()));
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('department');
    }

    public function nrSearchColumns(): array
    {
        return ['title'];
    }
}
