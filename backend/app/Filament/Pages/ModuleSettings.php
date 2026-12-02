<?php

namespace App\Filament\Pages;

use App\Support\Modules;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Settings → Modules (ফেজ ৯): কোন মডিউল চালু থাকবে। শুধু Platform owner দেখে —
 * ক্লায়েন্টের Super Admin-ও না (মডিউল আলাদা দামে বিক্রি করা যায়)।
 */
class ModuleSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-puzzle-piece';
    protected static ?string $title = 'Modules';
    protected static ?string $slug = 'modules';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false; // Settings হাব থেকে

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isPlatformOwner();
    }

    public function mount(): void
    {
        $this->form->fill(Modules::states());
    }

    public function form(Form $form): Form
    {
        $built = [];
        $coming = [];
        foreach (Modules::ALL as $key => [$label, $desc, , $phase]) {
            $toggle = Forms\Components\Toggle::make($key)->label($label)->helperText($desc);
            if ($phase === null) {
                $built[] = $toggle;
            } else {
                $coming[] = $toggle->disabled()->helperText($desc.' — coming in phase '.$phase.'.');
            }
        }

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Modules for this shop')
                ->description('Only you (platform owner) can see this page. A switched-off module disappears from the admin menu, its pages and its website pages. Data is kept — switching it on again brings everything back.')
                ->columns(2)->schema($built),
            Forms\Components\Section::make('Coming modules')->columns(2)->collapsible()->schema($coming),
        ]);
    }

    public function save(): void
    {
        Modules::save($this->form->getState());
        Notification::make()->title('Modules saved')->success()->send();
    }
}
