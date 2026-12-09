<?php

namespace Webkul\Workspace\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Services\Connections;

/**
 * A minimal client for Mistral's chat completions API.
 */
class Mistral
{
    /**
     * Whether an API key is configured.
     */
    public function configured(): bool
    {
        return (bool) $this->key();
    }

    protected function key(): ?string
    {
        return config('workspace.ai.key') ?: (app(Connections::class)->settings('ai')['api_key'] ?? null);
    }

    /**
     * Send a conversation and return the reply text.
     */
    public function chat(array $messages, array $options = []): string
    {
        if (! $this->configured()) {
            throw new AiException(trans('workspace::app.ai.errors.not-configured'));
        }

        try {
            $response = Http::baseUrl(rtrim((string) config('workspace.ai.url'), '/').'/')
                ->withToken((string) $this->key())
                ->acceptJson()
                ->timeout((int) config('workspace.ai.timeout', 60))
                ->retry(2, 1500, fn ($exception) => ! method_exists($exception, 'response') || ! $exception->response || $exception->response->status() === 429 || $exception->response->status() >= 500, throw: false)
                ->post('chat/completions', array_merge([
                    'model' => config('workspace.ai.model'),
                    'messages' => $messages,
                    'temperature' => 0.3,
                    'max_tokens' => 1200,
                ], $options));
        } catch (ConnectionException) {
            throw new AiException(trans('workspace::app.ai.errors.unreachable'));
        }

        if (! $response->successful()) {
            throw new AiException(match ($response->status()) {
                401, 403 => trans('workspace::app.ai.errors.auth'),
                429 => trans('workspace::app.ai.errors.rate-limited'),
                default => trans('workspace::app.ai.errors.failed', ['status' => $response->status()]),
            });
        }

        $content = $response->json('choices.0.message.content');

        if (is_array($content)) {
            $content = collect($content)->pluck('text')->implode('');
        }

        if (! is_string($content) || trim($content) === '') {
            throw new AiException(trans('workspace::app.ai.errors.empty'));
        }

        return trim($content);
    }

    /**
     * Send a conversation that must answer with a JSON object.
     */
    public function json(array $messages, array $options = []): array
    {
        $reply = $this->chat($messages, array_merge(['response_format' => ['type' => 'json_object']], $options));

        $reply = preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($reply));

        $data = json_decode($reply, true);

        if (! is_array($data) && preg_match('/\{.*\}/s', $reply, $match)) {
            $data = json_decode($match[0], true);
        }

        if (! is_array($data)) {
            throw new AiException(trans('workspace::app.ai.errors.empty'));
        }

        return $data;
    }
}
