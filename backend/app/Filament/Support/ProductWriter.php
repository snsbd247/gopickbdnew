<?php

namespace App\Filament\Support;

use App\Models\Brand as BrandModel;
use App\Models\Category;
use App\Services\Ai\AiClient;
use App\Services\Ai\Assistant;
use App\Support\Permissions;
use App\Support\Qty;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use RuntimeException;

/** পণ্যের ফর্মে "Write with AI" (মডিউল ai_assistant, v1.48.0): ঘরগুলো ভরে দেয়, সেভ করে না */
class ProductWriter
{
    private const FIELDS = ['description' => 'Description', 'short_description' => 'Short description', 'seo_title' => 'SEO title', 'seo_description' => 'SEO description'];

    public static function make(): Forms\Components\Actions
    {
        return Forms\Components\Actions::make([
            Forms\Components\Actions\Action::make('aiWrite')->label('Write with AI')->icon('heroicon-o-sparkles')->color('gray')
                ->modalHeading('Write the product text with AI')->modalWidth('lg')->modalSubmitActionLabel('Write')
                ->modalDescription('Uses the name, category, brand, sizes and the text already in the form. Nothing is saved until you save the product, so read it first.')
                ->form([
                    Forms\Components\Textarea::make('notes')->label('Facts to include (optional)')->rows(4)->maxLength(2000)->placeholder("100% cotton\nMachine wash cold\nMade in Narayanganj"),
                    Forms\Components\CheckboxList::make('fields')->label('Write')->options(self::FIELDS)->default(array_keys(self::FIELDS))->required()->columns(2),
                ])
                ->action(function (array $data, Get $get, Set $set) {
                    abort_unless(AiClient::ready() && (Permissions::can('products', 'edit') || Permissions::can('products', 'create')), 403);
                    try {
                        $out = app(Assistant::class)->productText(self::facts($get), trim((string) ($data['notes'] ?? '')), auth()->user());
                    } catch (RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }
                    foreach (array_intersect(array_keys(self::FIELDS), $data['fields']) as $f) {
                        if ($out[$f] !== '') {
                            $set("$f.en", $out[$f]);
                        }
                    }
                    Notification::make()->title('Text written. Read it, then save the product.')->success()->send();
                }),
        ])->visible(fn () => AiClient::ready());
    }

    /** @return array<string, string> দাম আর স্টক দেয়া হয় না (বদলায়) */
    private static function facts(Get $get): array
    {
        $options = collect($get('has_variants') ? ($get('variants') ?? []) : [])->pluck('options')->filter();

        return [
            'Name' => (string) $get('name.en'),
            'Category' => (string) Category::find($get('category_id'))?->name,
            'Brand' => (string) BrandModel::find($get('brand_id'))?->name,
            'Sizes' => $options->pluck('size')->filter()->unique()->implode(', '),
            'Colours' => $options->pluck('color')->filter()->unique()->implode(', '),
            'Sold by' => (string) (Qty::UNITS[$get('unit')] ?? ''),
            'Weight in grams' => (string) $get('weight_grams'),
            'Warranty in months' => (string) $get('warranty_months'),
            'Text now' => str_replace('><', '> <', (string) $get('description.en')),
        ];
    }
}
