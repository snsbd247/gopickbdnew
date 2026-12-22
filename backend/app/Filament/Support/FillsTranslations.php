<?php

namespace App\Filament\Support;

/**
 * EditRecord পেজে ব্যবহার করতে হবে: translatable কলামগুলোকে
 * ['en' => ...] অ্যারে হিসেবে ফর্মে ভরাট করে।
 */
trait FillsTranslations
{
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        foreach ($record->translatable ?? [] as $attribute) {
            // English only (v1.39.0): the English box shows the English text, or the old text if only that exists
            $t = $record->getTranslations($attribute);
            $data[$attribute] = ['en' => $t['en'] ?? (reset($t) ?: null)];
        }

        return $data;
    }
}
