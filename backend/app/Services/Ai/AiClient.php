<?php

namespace App\Services\Ai;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\AiRequest;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Claude API-র একটাই দরজা (মডিউল `ai_assistant`, plan.md §১৪.ট-১৪, v1.48.0) — অফিসিয়াল `anthropic-ai/sdk` দিয়ে।
 *
 * - key সেটিং থেকে (encrypted), মডেল সেটিং থেকে। key না দিলে কিছুই চলে না।
 * - মাসের সীমা: কত অনুরোধ আর আনুমানিক কত ডলার — পার হলে থামে।
 * - স্টাফ বাটন চেপে অপেক্ষা করে, তাই queue নয়; সময়সীমা ছোট।
 * - ফোন নম্বর কখনো পুরো পাঠানো হয় না (`mask`)।
 */
class AiClient
{
    public const MODULE = 'ai_assistant';

    public const DEFAULT_MODEL = 'claude-opus-5-6';

    /** id => [নাম, input $/1M, output $/1M, server-side fallback আছে কিনা] — দাম platform.claude.com, 2026-12 */
    public const MODELS = [
        'claude-opus-5-6' => ['Claude Opus 5.6 (best answers)', 4.0, 20.0, true],
        'claude-sonnet-5-6' => ['Claude Sonnet 5.6 (half the price)', 2.0, 10.0, true],
        'claude-haiku-5-5' => ['Claude Haiku 5.5 (cheapest, simpler answers)', 0.1, 0.5, false],
    ];

    public const DEFAULT_REQUESTS = 500;

    public const DEFAULT_USD = 10;

    private const TIMEOUT = 75;

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! \App\Sync\Node::isLocal();
    }

    /** মডিউল চালু + key দেয়া → বাটনগুলো দেখায় */
    public static function ready(): bool
    {
        return static::on() && filled(app(SettingsRepository::class)->get('ai.api_key'));
    }

    public function model(): string
    {
        $m = (string) $this->settings->get('ai.model');

        return isset(self::MODELS[$m]) ? $m : self::DEFAULT_MODEL;
    }

    /** @return array{requests:int, usd:float, max_requests:int, max_usd:float} */
    public function usage(): array
    {
        $q = AiRequest::where('created_at', '>=', now()->startOfMonth());

        return ['requests' => (clone $q)->count(), 'usd' => round((float) $q->sum('cost_usd'), 4),
            'max_requests' => max(0, (int) $this->settings->get('ai.monthly_requests', self::DEFAULT_REQUESTS)),
            'max_usd' => max(0, (float) $this->settings->get('ai.monthly_usd', self::DEFAULT_USD))];
    }

    /**
     * একটা অনুরোধ। $params: messages, system, outputConfig, tools, maxTokens — SDK-র নাম (camelCase)।
     * ফেরত আসা মেসেজের stopReason দেখে তবেই ব্যবহার করতে হবে।
     */
    public function send(string $feature, array $params, ?User $by): BetaMessage
    {
        if (! static::ready()) {
            throw new RuntimeException('AI assistant is not set up yet. Add the API key in Settings → Payment & messaging.');
        }
        $u = $this->usage();
        if ($u['requests'] >= $u['max_requests'] || $u['usd'] >= $u['max_usd']) {
            throw new RuntimeException('This month\'s AI limit is used up. The owner can raise it in Settings → Payment & messaging.');
        }
        $model = $this->model();
        $row = ['user_id' => $by?->id, 'feature' => $feature, 'model' => $model];
        // শুধু ওয়েব অনুরোধে: কমান্ড-লাইনে (cron, টেস্ট) সীমা বসালে পুরো প্রক্রিয়া মাঝপথে থামে
        app()->runningInConsole() || @set_time_limit(self::TIMEOUT * 3);
        try {
            $msg = $this->client()->beta->messages->create(...$params + ['maxTokens' => 8000, 'model' => $model]
                // নিরাপত্তা ছাঁকনিতে ভুল করে আটকালে Anthropic নিজেই অন্য মডেলে চালায়
                + (self::MODELS[$model][3] ? ['fallbacks' => 'default', 'betas' => ['server-side-fallback-2026-07-01']] : []));
        } catch (Throwable $e) {
            AiRequest::create($row + ['status' => 'failed', 'error' => mb_substr(class_basename($e).($e instanceof APIStatusException ? ' '.$e->status : ''), 0, 120)]);
            throw new RuntimeException($this->reason($e), previous: $e);
        }
        $in = (int) $msg->usage->inputTokens;
        $read = (int) $msg->usage->cacheReadInputTokens;
        $write = (int) $msg->usage->cacheCreationInputTokens;
        $out = (int) $msg->usage->outputTokens;
        [, $pi, $po] = self::MODELS[$model];
        AiRequest::create($row + ['input_tokens' => $in + $read + $write, 'output_tokens' => $out, 'status' => mb_substr((string) $msg->stopReason, 0, 40),
            'cost_usd' => round((($in + $read * 0.1 + $write * 1.25) * $pi + $out * $po) / 1_000_000, 6)]);

        return $msg;
    }

    /** সব text ব্লক জোড়া */
    public static function text(BetaMessage $m): string
    {
        return trim(implode('', array_map(fn ($b) => $b->type === 'text' ? $b->text : '', $m->content)));
    }

    /** JSON উত্তর: শেষ text ব্লক। সম্পূর্ণ না হলে exception */
    public static function json(BetaMessage $m): array
    {
        self::finished($m);
        foreach (array_reverse($m->content) as $b) {
            if ($b->type === 'text') {
                $d = json_decode($b->text, true);
                if (is_array($d)) {
                    return $d;
                }
                break;
            }
        }
        throw new RuntimeException('The AI answer was not usable. Try again.');
    }

    public static function finished(BetaMessage $m): void
    {
        match ($m->stopReason) {
            'end_turn', 'stop_sequence' => null,
            'refusal' => throw new RuntimeException('The AI did not want to answer this. Write it in another way.'),
            'max_tokens' => throw new RuntimeException('The answer was too long. Ask for something shorter.'),
            default => throw new RuntimeException('The AI answer was not complete. Try again.'),
        };
    }

    /** ফোন নম্বর ঢাকা (বাংলা সংখ্যাও): 01711111234 → 01*******34 */
    public static function mask(string $text): string
    {
        return (string) preg_replace_callback('/(?<![0-9০-৯])(?:\+?[8৮]{2})?[0০][\s-]?[1১][\s-]?[3-9৩-৯](?:[\s-]?[0-9০-৯]){8}(?![0-9০-৯])/u',
            fn ($m) => '01*******'.mb_substr($m[0], -2), $text);
    }

    private function client(): Client
    {
        // SDK নিজের HTTP client নেয়; Laravel-এর handler দিয়ে বানানো, তাই টেস্টে Http::fake() কাজ করে
        $http = new Guzzle(['handler' => Http::createPendingRequest()->buildHandlerStack(), 'laravel_data' => [], 'on_stats' => fn () => null, 'timeout' => self::TIMEOUT, 'connect_timeout' => 10]);

        return new Client(apiKey: (string) $this->settings->get('ai.api_key'), baseUrl: 'https://api.anthropic.com',
            requestOptions: ['transporter' => $http, 'maxRetries' => 1], openTelemetry: false);
    }

    private function reason(Throwable $e): string
    {
        if (! $e instanceof AuthenticationException && ! $e instanceof RateLimitException && ! $e instanceof OverloadedException && ! $e instanceof APIConnectionException) {
            report($e);
        }

        return match (true) {
            $e instanceof AuthenticationException => 'The AI key is not right. Set it again in Settings → Payment & messaging.',
            $e instanceof PaymentRequiredException, str_contains(strtolower($e->getMessage()), 'credit balance') => 'The Anthropic account has no credit left. Add credit at platform.claude.com.',
            $e instanceof PermissionDeniedException, $e instanceof NotFoundException => 'This AI key cannot use the chosen model. Choose another model in Settings.',
            $e instanceof RateLimitException, $e instanceof OverloadedException => 'The AI service is busy. Try again in a minute.',
            $e instanceof APIConnectionException => 'No answer from the AI service. Try again.',
            default => 'The AI service could not answer. Try again.',
        };
    }
}
