<?php

namespace App\Filament\Support;

/**
 * EditRecord পেজে ব্যবহার করতে হবে: translatable কলামগুলোকে
 * ['en' => ..., 'bn' => ...] অ্যারে হিসেবে ফর্মে ভরাট করে।
 */
trait FillsTranslations
{
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();

        foreach ($record->translatable ?? [] as $attribute) {
            $data[$attribute] = $record->getTranslations($attribute);
        }

        return $data;
    }
}
