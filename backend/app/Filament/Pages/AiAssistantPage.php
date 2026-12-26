<?php

namespace App\Filament\Pages;

use App\Services\Ai\AiClient;
use App\Services\Ai\Assistant;
use App\Services\Ai\ShopTools;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use RuntimeException;

/** AI assistant: দোকানের প্রশ্ন (মডিউল ai_assistant, v1.48.0)। কথাবার্তা সার্ভারে রাখা হয় না, পাতা ছাড়লেই শেষ */
class AiAssistantPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-sparkles';
    protected static ?string $title = 'AI assistant';
    protected static ?string $slug = 'assistant';
    protected static string $view = 'filament.pages.ai-assistant';
    protected static bool $shouldRegisterNavigation = false;

    /** @var array<int, array{q:string, a:string}> */
    #[Locked]
    public array $chat = [];

    public string $question = '';

    public static function canAccess(): bool
    {
        return AiClient::on() && Permissions::canOpen(static::class);
    }

    public function isReady(): bool
    {
        return AiClient::ready();
    }

    public function usage(): array
    {
        return app(AiClient::class)->usage();
    }

    /** যেসব রিপোর্ট দেখতে পারে, সেগুলোর মতো নমুনা প্রশ্ন */
    public function samples(): array
    {
        $r = ShopTools::reports();

        return array_values(array_filter([
            isset($r['sales.product']) ? 'Which products sold most this month?' : null,
            isset($r['sales.monthly']) ? 'Compare this month\'s sales with last month.' : null,
            isset($r['stock.low']) ? 'What should I reorder now?' : null,
            isset($r['customers.dues']) ? 'Who owes us the most?' : null,
            isset($r['money.expenses']) ? 'Where did we spend the most this month?' : null,
        ]));
    }

    public function ask(?string $sample = null): void
    {
        abort_unless(static::canAccess(), 403);
        if ($sample !== null) {
            $this->question = $sample;
        }
        $this->validate(['question' => ['required', 'string', 'max:2000']], ['question.required' => 'Write a question.']);
        try {
            $a = app(Assistant::class)->ask($this->question, $this->chat, auth()->user());
            $this->chat[] = ['q' => trim($this->question), 'a' => $a];
            $this->chat = array_slice($this->chat, -20);
            $this->question = '';
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function clear(): void
    {
        $this->chat = [];
    }

    /** AI-এর markdown → নিরাপদ HTML (ভেতরের HTML আর লিংক/ছবি চলে না) */
    public static function html(string $md): HtmlString
    {
        return new HtmlString(strip_tags(Str::markdown($md, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]),
            '<p><br><strong><em><ul><ol><li><table><thead><tbody><tr><th><td><h1><h2><h3><h4><code><blockquote><hr>'));
    }
}
