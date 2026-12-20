<?php

namespace App\Filament\Pages;

use App\Models\PushCampaign;
use App\Services\Push\Push;
use App\Support\Permissions;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** Customer app (মডিউল customer_app, v1.31.0): কতজন অ্যাপে নোটিফিকেশন চালু রেখেছে, অফারের push পাঠানো, আগের push */
class AppPush extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-device-phone-mobile';
    protected static ?string $title = 'App & push';
    protected static ?string $slug = 'app-push';
    protected static string $view = 'filament.pages.app-push';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Push::on() && Permissions::canOpen(static::class);
    }

    public function stats(): array
    {
        return app(Push::class)->stats();
    }

    public function campaigns()
    {
        return PushCampaign::with('creator:id,name')->latest('id')->limit(30)->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('send')->label('Send a notification')->icon('heroicon-o-paper-airplane')
                ->visible(fn () => Permissions::can('app_push', 'create'))
                ->modalHeading('Send a notification to all app users')
                ->modalDescription('Goes to every phone and computer that turned on notifications from your website (customers and visitors). Use it for offers and news — not too often.')
                ->form([
                    Forms\Components\TextInput::make('title')->label('Title')->required()->maxLength(60),
                    Forms\Components\Textarea::make('body')->label('Message')->required()->maxLength(160)->rows(3),
                    Forms\Components\TextInput::make('url')->label('Open this page when tapped')->placeholder('/category/offers or /product/...')
                        ->maxLength(200)->rule('regex:#^/[^/\\\\]#')->validationMessages(['regex' => 'A page on your website, starting with / (e.g. /products).'])
                        ->helperText('A page on your website. Empty = home page.'),
                ])
                ->action(function (array $data, Actions\Action $action) {
                    if ($this->stats()['total'] === 0) {
                        Notification::make()->title('Nobody has turned on notifications yet')->warning()->send();
                        $action->halt();
                    }
                    $c = app(Push::class)->campaign(trim($data['title']), trim($data['body']), $data['url'] ?: null, auth()->user());
                    Notification::make()->title('Sending to '.$c->sent.' '.str('device')->plural($c->sent))->success()->send();
                }),
        ];
    }
}
