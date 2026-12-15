<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ReviewResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\Product;
use App\Models\Review;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ReviewResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Review::class;
    protected static ?string $navigationIcon = 'heroicon-o-star';
    protected static ?string $navigationGroup = 'Content';
    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $n = Review::where('status', Review::STATUS_PENDING)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\Select::make('product_id')->label('Product')
                    ->relationship('product', 'slug')
                    ->getOptionLabelFromRecordUsing(fn (Product $p) => $p->name)
                    ->searchable()->preload()->nullable(),
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\Select::make('rating')->required()->options([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★'])->default(5),
                Forms\Components\Select::make('status')->required()->options([
                    Review::STATUS_PENDING => 'Pending', Review::STATUS_APPROVED => 'Approved', Review::STATUS_REJECTED => 'Rejected',
                ])->default(Review::STATUS_PENDING),
                Forms\Components\Textarea::make('comment')->required()->rows(3)->columnSpanFull(),
                Forms\Components\FileUpload::make('avatar')->image()->avatar()->directory('reviews')->maxSize(4096),
                Forms\Components\Toggle::make('show_on_home')->label('Show on homepage'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\ImageColumn::make('avatar')->circular(),
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('product.name')->label('Product')->limit(30),
                Tables\Columns\TextColumn::make('rating')->formatStateUsing(fn ($state) => str_repeat('★', (int) $state)),
                Tables\Columns\TextColumn::make('comment')->limit(60)->wrap(),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'approved' => 'success', 'rejected' => 'danger', default => 'warning',
                }),
                Tables\Columns\ToggleColumn::make('show_on_home')->label('Home'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected']),
            ])
            ->actions([Tables\Actions\EditAction::make()])
            ->bulkActions([
                Tables\Actions\BulkAction::make('approve')->icon('heroicon-o-check')->color('success')
                    ->action(fn (Collection $records) => $records->each->update(['status' => Review::STATUS_APPROVED])),
                Tables\Actions\BulkAction::make('reject')->icon('heroicon-o-x-mark')->color('danger')
                    ->action(fn (Collection $records) => $records->each->update(['status' => Review::STATUS_REJECTED])),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReviews::route('/'),
            'create' => Pages\CreateReview::route('/create'),
            'edit' => Pages\EditReview::route('/{record}/edit'),
        ];
    }
}
