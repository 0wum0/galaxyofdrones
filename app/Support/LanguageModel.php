<?php

namespace App\Support;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The language models which can write texts for the game. All services except
 * the last one have a free plan, so the paid one is only used at the end.
 */
class LanguageModel
{
    /**
     * The value of a service which is not used.
     */
    const NONE = 'none';

    const ANTHROPIC_VERSION = '2026-10-21';

    const PROVIDERS = [
        'groq' => [
            'title' => 'Groq',
            'key' => 'game.story.groq_key',
            'model' => 'game.story.groq_model',
            'models' => [
                'openai/gpt-oss-120b' => 'GPT-OSS 120B (empfohlen)',
                'qwen/qwen3.8-27b' => 'Qwen 3.8 27B',
                'openai/gpt-oss-20b' => 'GPT-OSS 20B (klein und schnell)',
                self::NONE => 'Nicht benutzen',
            ],
        ],
        'cloudflare' => [
            'title' => 'Cloudflare',
            'key' => 'game.story.cloudflare_key',
            'model' => 'game.story.cloudflare_model',
            'models' => [
                '@cf/openai/gpt-oss-120b' => 'GPT-OSS 120B (empfohlen)',
                '@cf/google/gemma-4-26b-a4b-it' => 'Gemma 4 26B von Google',
                self::NONE => 'Nicht benutzen',
            ],
        ],
        'openrouter' => [
            'title' => 'OpenRouter',
            'key' => 'game.story.openrouter_key',
            'model' => 'game.story.openrouter_model',
            // Only free models, so an account with money is not charged.
            'models' => [
                'z-ai/glm-5.3:free' => 'GLM 5.3 (empfohlen)',
                'google/gemma-4-31b-it:free' => 'Gemma 4 31B von Google',
                'nvidia/nemotron-3-ultra-550b-a55b:free' => 'Nemotron 3 Ultra von NVIDIA',
                self::NONE => 'Nicht benutzen',
            ],
        ],
        'anthropic' => [
            'title' => 'Anthropic',
            'key' => 'game.story.api_key',
            'model' => 'game.story.model',
            'models' => [
                'claude-opus-5-6' => 'Claude Opus 5.6 (schreibt am besten, teuer)',
                'claude-sonnet-5-6' => 'Claude Sonnet 5.6 (halber Preis)',
                'claude-haiku-5-5' => 'Claude Haiku 5.5 (mit Abstand am billigsten)',
                self::NONE => 'Nicht benutzen',
            ],
        ],
    ];

    const MAX_TOKENS = 2500;

    /**
     * Get the services which are ready, the free ones first.
     *
     * @return array
     */
    public function providers(array $values = [])
    {
        $get = fn ($key) => $values[$key] ?? config($key);

        return array_keys(array_filter(static::PROVIDERS, fn ($provider) => $get($provider['key']) && $get($provider['model']) !== static::NONE));
    }

    /**
     * Ask for a JSON object with these texts.
     *
     * @param int|null $timeout the seconds, if somebody is waiting for it
     *
     * @return array with the "texts" (null if they are unusable) or a "problem"
     */
    public function ask($provider, $prompt, $content, array $names, $timeout = null)
    {
        try {
            $response = $this->request($provider, $prompt, $content, $names, $timeout);
        } catch (Throwable $e) {
            // The request holds the key, so the error is not written to the log.
            return ['problem' => 'Der Dienst war nicht erreichbar.', 'pause' => null];
        }

        // A router can report an error inside of a good answer.
        if (! $response->successful() || $response->json('error')) {
            $wait = $response->header('retry-after');

            return ['problem' => $this->explain($response), 'pause' => is_numeric($wait) ? (int) $wait : null];
        }

        [$isFinished, $text] = $provider === 'anthropic'
            ? [$response->json('stop_reason') === 'end_turn', collect($response->json('content'))->firstWhere('type', 'text')['text'] ?? '']
            : [$response->json('choices.0.finish_reason') === 'stop', $response->json('choices.0.message.content')];

        return ['texts' => $isFinished && is_string($text) ? $this->decode($text) : null];
    }

    /**
     * Check the key. This request is free.
     *
     * @return string|null
     */
    public function check($provider, array $values)
    {
        $get = fn ($key) => $values[$key] ?? config($key);
        $model = $get(static::PROVIDERS[$provider]['model']);
        $account = $get('game.story.cloudflare_account');

        if ($provider === 'cloudflare' && ! $account) {
            return 'Bitte gib auch die Konto-ID an.';
        }

        $url = match ($provider) {
            'groq' => "https://api.groq.com/openai/v1/models/{$model}",
            'cloudflare' => "https://api.cloudflare.com/client/v4/accounts/{$account}/ai/models/search?per_page=1",
            'openrouter' => 'https://openrouter.ai/api/v1/key',
            'anthropic' => "https://api.anthropic.com/v1/models/{$model}",
        };

        try {
            $response = $this->client($provider, $get(static::PROVIDERS[$provider]['key']))->timeout(10)->get($url);
        } catch (Throwable $e) {
            return 'Der Dienst ist gerade nicht erreichbar. Bitte versuche es später noch einmal.';
        }

        return $response->successful() ? null : $this->explain($response);
    }

    /**
     * @return Response
     */
    protected function request($provider, $prompt, $content, array $names, $timeout = null)
    {
        $model = config(static::PROVIDERS[$provider]['model']);
        $client = $this->client($provider, config(static::PROVIDERS[$provider]['key']));
        $schema = [
            'type' => 'object',
            'properties' => array_fill_keys($names, ['type' => 'string']),
            'required' => $names,
            'additionalProperties' => false,
        ];

        if ($provider === 'anthropic') {
            return $client->timeout($timeout ?? 60)->post('https://api.anthropic.com/v1/messages', [
                'model' => $model,
                'max_tokens' => 4000,
                'system' => $prompt,
                'messages' => [['role' => 'user', 'content' => $content]],
                'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            ]);
        }

        // Not every free model knows the schema, so it is a part of the text too.
        $data = ['messages' => [
            ['role' => 'system', 'content' => $prompt."\n\nAnswer only with one JSON object with the keys \"".implode('" and "', $names).'". Each value is a string.'],
            ['role' => 'user', 'content' => $content],
        ]];

        return $client->timeout($timeout ?? 45)->post(...match ($provider) {
            'groq' => ['https://api.groq.com/openai/v1/chat/completions', $data + [
                'model' => $model,
                'max_completion_tokens' => static::MAX_TOKENS,
                'reasoning_effort' => 'low',
                'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'texts', 'strict' => true, 'schema' => $schema]],
            ]],
            'cloudflare' => ['https://api.cloudflare.com/client/v4/accounts/'.config('game.story.cloudflare_account').'/ai/v1/chat/completions', $data + [
                'model' => $model,
                'max_tokens' => static::MAX_TOKENS,
            ]],
            // The other free models help if the chosen one is busy or gone.
            'openrouter' => ['https://openrouter.ai/api/v1/chat/completions', $data + [
                'models' => array_slice(array_values(array_unique([
                    $model, ...array_diff(array_keys(static::PROVIDERS['openrouter']['models']), [static::NONE]),
                ])), 0, 3),
                'max_tokens' => static::MAX_TOKENS,
                'reasoning' => ['effort' => 'low'],
            ]],
        });
    }

    protected function client($provider, $key)
    {
        $client = Http::connectTimeout(5)->withoutRedirecting();

        return $provider === 'anthropic'
            ? $client->withHeaders(['x-api-key' => $key, 'anthropic-version' => static::ANTHROPIC_VERSION])
            : $client->withToken($key);
    }

    /**
     * Read the object. Some models write something around it.
     *
     * @return array|null
     */
    protected function decode($text)
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = $start === false || $end === false ? null : json_decode(substr($text, $start, $end - $start + 1), true);

        return is_array($data) ? $data : null;
    }

    /**
     * @return string
     */
    protected function explain(Response $response)
    {
        $status = $response->successful() ? (int) $response->json('error.code') : $response->status();
        $message = $response->json('error.message') ?? $response->json('errors.0.message');

        $text = match (true) {
            $status === 401 => 'Der API-Schlüssel ist ungültig.',
            $status === 403 => 'Der API-Schlüssel darf das nicht.',
            $status === 404 => 'Der API-Schlüssel hat keinen Zugriff auf dieses Modell.',
            $status === 429 => 'Das Limit des API-Kontos ist erreicht.',
            $status >= 500 => 'Der Dienst ist gerade überlastet.',
            default => 'Der Dienst hat die Anfrage abgelehnt.',
        };

        return is_string($message) ? $text.' ('.mb_substr($message, 0, 200).')' : $text;
    }
}
