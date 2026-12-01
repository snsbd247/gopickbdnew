<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Grid;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Set;
use Illuminate\Support\Str;

/**
 * দুই ভাষার (EN/BN) ইনপুট পাশাপাশি।
 * স্টেট পাথ "name.en" / "name.bn" — spatie translatable মডেলে অ্যারে হিসেবে সেভ হয়।
 * এডিট পেজে ফর্ম ভরাট করার জন্য App\Filament\Support\FillsTranslations ট্রেইট লাগবে।
 */
class Bilingual
{
    public static function text(string $field, string $label, bool $required = false, ?string $slugTarget = null, int $max = 255): Grid
    {
        $en = TextInput::make("{$field}.en")
            ->label("{$label} (English)")
            ->required($required)
            ->maxLength($max);

        if ($slugTarget) {
            $en->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Set $set, ?string $operation) use ($slugTarget) {
                    if ($operation === 'create' && $state) {
                        $set($slugTarget, Str::slug($state));
                    }
                });
        }

        return Grid::make(2)->schema([
            $en,
            TextInput::make("{$field}.bn")->label("{$label} (বাংলা)")->maxLength($max),
        ]);
    }

    public static function textarea(string $field, string $label, bool $required = false, int $rows = 3): Grid
    {
        return Grid::make(2)->schema([
            Textarea::make("{$field}.en")->label("{$label} (English)")->required($required)->rows($rows),
            Textarea::make("{$field}.bn")->label("{$label} (বাংলা)")->rows($rows),
        ]);
    }

    public static function rich(string $field, string $label): Grid
    {
        $toolbar = ['bold', 'italic', 'underline', 'bulletList', 'orderedList', 'h2', 'h3', 'link', 'undo', 'redo'];

        return Grid::make(1)->schema([
            RichEditor::make("{$field}.en")->label("{$label} (English)")->toolbarButtons($toolbar),
            RichEditor::make("{$field}.bn")->label("{$label} (বাংলা)")->toolbarButtons($toolbar),
        ]);
    }
}
