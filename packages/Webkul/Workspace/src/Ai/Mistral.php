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
                    'max_tokens' => (int) config('workspace.ai.agent_max_tokens', 4000),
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

    /**
     * Like turn(), streamed: each piece of answer text goes to $onText as it arrives, so the
     * dock can show and speak it before the whole reply is written. Tool calls are gathered whole.
     */
    public function streamTurn(array $messages, array $tools, array $options, callable $onText): array
    {
        if (! $this->configured()) {
            throw new AiException(trans('workspace::app.ai.errors.not-configured'));
        }
        try {
            $response = Http::baseUrl(rtrim((string) config('workspace.ai.url'), '/').'/')
                ->withToken((string) $this->key())->withHeaders(['Accept' => 'text/event-stream'])
                ->withOptions(['stream' => true])->timeout((int) config('workspace.ai.agent_timeout', 45))
                ->post('chat/completions', array_filter(array_merge([
                    'model' => config('workspace.ai.agent_model') ?: config('workspace.ai.model'),
                    'messages' => $messages,
                    'tools' => $tools ?: null,
                    'tool_choice' => $tools ? 'auto' : null,
                    'parallel_tool_calls' => $tools ? true : null,
                    'temperature' => 0.2,
                    'max_tokens' => (int) config('workspace.ai.agent_max_tokens', 4000),
                    'stream' => true,
                ], $options), fn ($v) => $v !== null));
        } catch (ConnectionException) {
            throw new AiException(trans('workspace::app.ai.errors.unreachable'));
        }
        if (! $response->successful()) {
            logger()->warning('Jarvis model stream failed', ['status' => $response->status(), 'error' => mb_substr((string) $response->body(), 0, 300)]);

            throw new AiException(match ($response->status()) {
                401, 403 => trans('workspace::app.ai.errors.auth'),
                429 => trans('workspace::app.ai.errors.rate-limited'),
                default => trans('workspace::app.ai.errors.failed', ['status' => $response->status()]),
            });
        }
        $content = '';
        $calls = [];
        $usage = [];
        $finish = null;
        $line = function (string $line) use (&$content, &$calls, &$usage, &$finish, $onText) {
            $line = trim($line);
            if (! str_starts_with($line, 'data:')) {
                return;
            }
            $data = trim(substr($line, 5));
            if ($data === '' || $data === '[DONE]') {
                return;
            }
            $json = json_decode($data, true);
            if (! is_array($json)) {
                return;
            }
            $usage = (array) ($json['usage'] ?? $usage);
            $choice = (array) ($json['choices'][0] ?? []);
            $finish = $choice['finish_reason'] ?? $finish;
            $delta = (array) ($choice['delta'] ?? []);
            foreach ((array) ($delta['tool_calls'] ?? []) as $i => $call) {
                $index = (int) ($call['index'] ?? $i);
                $calls[$index]['id'] = $calls[$index]['id'] ?? ($call['id'] ?? 'call'.$index);
                $calls[$index]['type'] = 'function';
                $calls[$index]['function']['name'] = ($calls[$index]['function']['name'] ?? '').($call['function']['name'] ?? '');
                $arguments = $call['function']['arguments'] ?? '';
                $calls[$index]['function']['arguments'] = ($calls[$index]['function']['arguments'] ?? '').(is_string($arguments) ? $arguments : json_encode($arguments));
            }
            $piece = $this->text($delta['content'] ?? '');
            if ($piece !== '') {
                $content .= $piece;
                if (! $calls) {
                    $onText($piece);
                }
            }
        };
        $body = $response->toPsrResponse()->getBody();
        $buffer = '';
        while (! $body->eof()) {
            $buffer .= $body->read(2048);
            while (($at = strpos($buffer, "\n")) !== false) {
                $line(substr($buffer, 0, $at));
                $buffer = substr($buffer, $at + 1);
            }
        }
        $line($buffer);
        ksort($calls);

        return ['message' => ['role' => 'assistant', 'content' => $content, 'tool_calls' => array_values($calls) ?: null], 'usage' => $usage, 'finish' => $finish];
    }

    /**
     * A web search answered by Mistral's web_search tool (Conversations API, not stored).
     *
     * @return array{answer: string, sources: array<int, array{title: string, url: string}>, searches: int}
     */
    public function webSearch(string $question): array
    {
        if (! $this->configured()) {
            throw new AiException(trans('workspace::app.ai.errors.not-configured'));
        }
        try {
            $response = Http::baseUrl(rtrim((string) config('workspace.ai.url'), '/').'/')
                ->withToken((string) $this->key())->acceptJson()->timeout(45)
                ->post('conversations', [
                    'model' => config('workspace.ai.search_model', 'mistral-medium-latest'),
                    'inputs' => mb_substr($question, 0, 1000),
                    'tools' => [['type' => 'web_search']],
                    'store' => false,
                    'instructions' => 'Research for a B2B sales rep. Business facts only: what the company does, size, locations, leadership, recent news, and a person\'s public professional role. Never look for home addresses, family, health or other private details. Be brief: at most 6 short bullets, each with a source.',
                    'completion_args' => ['max_tokens' => 700, 'temperature' => 0.2],
                ]);
        } catch (ConnectionException) {
            throw new AiException(trans('workspace::app.ai.errors.unreachable'));
        }
        if (! $response->successful()) {
            logger()->warning('Jarvis web search failed', ['status' => $response->status()]);

            throw new AiException(trans('workspace::app.ai.errors.failed', ['status' => $response->status()]));
        }
        $answer = '';
        $sources = [];
        foreach ((array) $response->json('outputs') as $output) {
            if (($output['type'] ?? '') !== 'message.output') {
                continue;
            }
            foreach ((array) ($output['content'] ?? []) as $chunk) {
                if (is_string($chunk)) {
                    $answer .= $chunk;
                } elseif (($chunk['type'] ?? '') === 'text') {
                    $answer .= (string) ($chunk['text'] ?? '');
                } elseif (($chunk['type'] ?? '') === 'tool_reference' && ! empty($chunk['url']) && preg_match('#^https?://#i', (string) $chunk['url'])) {
                    $sources[$chunk['url']] = ['title' => mb_substr((string) ($chunk['title'] ?? $chunk['url']), 0, 120), 'url' => (string) $chunk['url']];
                }
            }
        }

        return ['answer' => trim($answer), 'sources' => array_values($sources), 'searches' => (int) $response->json('usage.connectors.web_search', 1)];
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
