<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JobPostResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\JobPost;
use App\Services\Recruitment\Recruitment;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** চাকরির বিজ্ঞপ্তি (মডিউল recruitment); পাবলিক পাতা /jobs */
class JobPostResource extends Resource
{
    protected static ?string $model = JobPost::class;
    protected static ?string $navigationIcon = 'heroicon-o-megaphone';
    protected static ?string $modelLabel = 'job';
    protected static ?string $slug = 'hr/jobs';
    protected static ?string $recordTitleAttribute = 'title';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Recruitment::on() && Permissions::canOpen(static::class);
    }

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema([
            Forms\Components\Section::make('Job')->columns(2)->schema([
                Forms\Components\TextInput::make('title')->required()->maxLength(160)->placeholder('Sales officer')->columnSpanFull(),
                Forms\Components\Select::make('department_id')->label('Department')->options(fn () => Department::where('is_active', true)->orderBy('name')->pluck('name', 'id'))->searchable(),
                Forms\Components\Select::make('designation_id')->label('Designation')->options(fn () => Designation::orderBy('name')->pluck('name', 'id'))->searchable()->helperText('Used when you add the person to staff.'),
                Forms\Components\Select::make('employment_type')->label('Type')->options(Employee::TYPES)->default('full_time')->required()->selectablePlaceholder(false),
                Forms\Components\TextInput::make('vacancies')->label('How many people')->integer()->minValue(1)->maxValue(999)->default(1)->required(),
                Forms\Components\TextInput::make('place')->label('Work place')->maxLength(120),
                Forms\Components\TextInput::make('salary')->label('Salary (shown to people)')->maxLength(80)->placeholder('15,000 to 18,000 a month'),
                Forms\Components\DatePicker::make('closes_on')->label('Last day to apply')->native(false)->displayFormat('d M Y'),
                Forms\Components\Select::make('status')->options(array_map(fn ($s) => $s[0], JobPost::STATES))->default('draft')->required()->selectablePlaceholder(false)->helperText('People see it and can apply only when it is Open.'),
                Forms\Components\Textarea::make('description')->label('Work, skills and other details')->required()->rows(8)->maxLength(8000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            Tables\Columns\TextColumn::make('title')->weight('bold')->wrap()->description(fn (JobPost $r) => $r->department?->name),
            Tables\Columns\TextColumn::make('vacancies')->label('People')->alignEnd(),
            Tables\Columns\TextColumn::make('applicants_count')->label('Applied')->counts('applicants')->alignEnd()->url(fn (JobPost $r) => JobApplicantResource::getUrl('index', ['f' => ['post' => $r->id]]))->color('primary'),
            Tables\Columns\TextColumn::make('closes_on')->label('Last day')->date('M j, Y')->placeholder('—'),
            Tables\Columns\TextColumn::make('state')->label('Status')->html()->state(fn (JobPost $r) => Ui::pill(...$r->state())),
        ])->actions([
            Tables\Actions\Action::make('openPage')->iconButton()->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->tooltip('See the page')->url(fn (JobPost $r) => $r->url())->openUrlInNewTab()->visible(fn (JobPost $r) => $r->status === 'open'),
            Tables\Actions\EditAction::make()->iconButton(),
            Tables\Actions\DeleteAction::make()->iconButton()->modalDescription('All applications for this job and their CVs are deleted too.'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListJobPosts::route('/'), 'create' => Pages\CreateJobPost::route('/create'), 'edit' => Pages\EditJobPost::route('/{record}/edit')];
    }
}
