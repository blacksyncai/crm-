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
     * Speech to text (Voxtral). Returns null when no key is set or the call fails.
     */
    public function transcribe(string $path, string $filename, ?string $language = null): ?string
    {
        if (! $this->configured()) {
            return null;
        }
        $response = Http::baseUrl(rtrim((string) config('workspace.ai.url'), '/').'/')
            ->withToken($this->key())->timeout(60)
            ->attach('file', fopen($path, 'r'), $filename)
            ->post('audio/transcriptions', array_filter(['model' => config('workspace.ai.transcribe_model', 'voxtral-mini-latest'), 'language' => $language]));
        if (! $response->successful()) {
            logger()->warning('Mistral transcription failed', ['status' => $response->status()]);

            return null;
        }

        return trim((string) $response->json('text'));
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
                ], array_diff_key($options, ['_retried' => true])));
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

        $content = $this->text($response->json('choices.0.message.content'));

        // A reasoning model can spend the whole budget thinking and never answer: give it room once.
        if (trim($content) === '' && $response->json('choices.0.finish_reason') === 'length' && empty($options['_retried'])) {
            return $this->chat($messages, array_merge($options, ['max_tokens' => (int) ($options['max_tokens'] ?? 1200) * 4 + 2000, '_retried' => true]));
        }

        if (! is_string($content) || trim($content) === '') {
            throw new AiException(trans('workspace::app.ai.errors.empty'));
        }

        return trim($content);
    }

    /**
     * One turn with tools: returns the assistant message (content and tool_calls) and token usage.
     *
     * @return array{message: array, usage: array, finish: ?string}
     */
    public function turn(array $messages, array $tools, array $options = []): array
    {
        if (! $this->configured()) {
            throw new AiException(trans('workspace::app.ai.errors.not-configured'));
        }
        try {
            $response = Http::baseUrl(rtrim((string) config('workspace.ai.url'), '/').'/')
                ->withToken((string) $this->key())->acceptJson()
                ->timeout((int) config('workspace.ai.agent_timeout', 45))
                ->retry(2, 1500, fn ($exception) => ! method_exists($exception, 'response') || ! $exception->response || $exception->response->status() === 429 || $exception->response->status() >= 500, throw: false)
                ->post('chat/completions', array_filter(array_merge([
                    'model' => config('workspace.ai.agent_model') ?: config('workspace.ai.model'),
                    'messages' => $messages,
                    'tools' => $tools ?: null,
                    'tool_choice' => $tools ? 'auto' : null,
                    'parallel_tool_calls' => $tools ? true : null,
                    'temperature' => 0.2,
                    'max_tokens' => 1500,
                ], $options), fn ($v) => $v !== null));
        } catch (ConnectionException) {
            throw new AiException(trans('workspace::app.ai.errors.unreachable'));
        }
        if (! $response->successful()) {
            logger()->warning('Jarvis model call failed', ['status' => $response->status(), 'error' => mb_substr((string) $response->body(), 0, 300)]);

            throw new AiException(match ($response->status()) {
                401, 403 => trans('workspace::app.ai.errors.auth'),
                429 => trans('workspace::app.ai.errors.rate-limited'),
                default => trans('workspace::app.ai.errors.failed', ['status' => $response->status()]),
            });
        }
        $message = (array) $response->json('choices.0.message');
        $message['content'] = $this->text($message['content'] ?? '');

        return ['message' => $message, 'usage' => (array) $response->json('usage'), 'finish' => $response->json('choices.0.finish_reason')];
    }

    /** The answer text of a reply, leaving out any reasoning ("thinking") parts. */
    protected function text(mixed $content): string
    {
        if (! is_array($content)) {
            return is_string($content) ? $content : '';
        }

        return collect($content)->filter(fn ($part) => is_array($part) && ($part['type'] ?? 'text') === 'text')->pluck('text')->filter(fn ($text) => is_string($text))->implode('');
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

            // Models sometimes put raw line breaks inside JSON strings.
            if (! is_array($data)) {
                $data = json_decode(preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"/s', fn ($m) => str_replace(["\r\n", "\r", "\n", "\t"], ['\\n', '\\n', '\\n', '\\t'], $m[0]), $match[0]), true);
            }
        }

        if (! is_array($data)) {
            throw new AiException(trans('workspace::app.ai.errors.empty'));
        }

        return $data;
    }
}
