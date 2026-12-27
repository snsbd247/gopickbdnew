<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JobApplicantResource\Pages;
use App\Filament\Support\Ui;
use App\Models\JobApplicant;
use App\Services\Recruitment\Recruitment;
use App\Support\Permissions;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** চাকরির আবেদন (মডিউল recruitment) */
class JobApplicantResource extends Resource
{
    protected static ?string $model = JobApplicant::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $modelLabel = 'application';
    protected static ?string $slug = 'hr/applications';
    protected static ?string $recordTitleAttribute = 'name';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Recruitment::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false; // পাবলিক পাতা থেকে আসে
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->recordUrl(fn (JobApplicant $r) => static::getUrl('view', ['record' => $r]))->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->description(fn (JobApplicant $r) => $r->phone),
            Tables\Columns\TextColumn::make('post.title')->label('Job')->wrap()->description(fn (JobApplicant $r) => $r->created_at->format('M j, Y')),
            Tables\Columns\TextColumn::make('experience')->placeholder('—')->wrap(),
            Tables\Columns\TextColumn::make('expected_salary')->label('Wants')->alignEnd()->placeholder('—')->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('rating')->label('Marks')->alignEnd()->placeholder('—')->formatStateUsing(fn ($state) => $state.'/10'),
            Tables\Columns\TextColumn::make('stage')->html()->formatStateUsing(fn ($state) => Ui::pill(...JobApplicant::STAGES[$state]))->description(fn (JobApplicant $r) => $r->stage === 'interview' ? $r->interview_at?->format('M j, g:i A') : null),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (JobApplicant $r) => static::getUrl('view', ['record' => $r])),
            Tables\Actions\Action::make('viewCv')->iconButton()->icon('heroicon-o-arrow-down-tray')->color('gray')->tooltip('Get the CV')->visible(fn (JobApplicant $r) => filled($r->cv))->url(fn (JobApplicant $r) => route('admin.applicants.cv', $r->id)),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListJobApplicants::route('/'), 'view' => Pages\ViewJobApplicant::route('/{record}')];
    }
}
