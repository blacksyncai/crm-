<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Webkul\Workspace\Ai\Agent;
use Webkul\Workspace\Ai\AgentActions;
use Webkul\Workspace\Ai\AgentBrain;
use Webkul\Workspace\Ai\AgentInsights;
use Webkul\Workspace\Ai\AgentPilot;
use Webkul\Workspace\Ai\AiException;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Ai\PilotWrites;
use Webkul\Workspace\Tenancy\Tenancy;

/** The CRM agent dock: briefings, answers, email drafts and confirmed changes. It never sends, deletes or spends. */
class AgentController extends Controller
{
    public function __construct(protected Agent $agent, protected AgentActions $actions, protected AgentInsights $insights, protected AgentBrain $brain) {}

    public function brief(): JsonResponse
    {
        $briefing = $this->agent->briefing($this->currentUser(), $this->authorizedUserIds());

        return response()->json(['type' => 'brief', 'reply' => $briefing['summary']] + $briefing);
    }

    /** Jarvis's voice: Deepgram Aura first, then Cartesia; with neither, 204 and the browser speaks. */
    public function speak(): Response
    {
        $text = trim(strip_tags((string) request()->validate(['text' => 'required|string|max:4000'])['text']));
        // Deepgram is BlackSync's own account: the main workspace only, never a client workspace.
        if ($text !== '' && ! app(Tenancy::class)->current() && ($deepgram = config('workspace.voice.deepgram_key'))) {
            try {
                $audio = Http::withHeaders(['Authorization' => 'Token '.$deepgram])->timeout(30)
                    ->post('https://api.deepgram.com/v1/speak?'.http_build_query(['model' => config('workspace.voice.deepgram_voice', 'aura-2-draco-en'), 'encoding' => 'mp3']), [
                        'text' => Str::limit($text, 1900, '…'),
                    ]);
                if ($audio->successful() && $audio->body() !== '') {
                    return response($audio->body(), 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'no-store', 'X-Voice' => 'deepgram']);
                }
                logger()->warning('Jarvis Deepgram voice failed', ['status' => $audio->status(), 'body' => Str::limit($audio->body(), 200)]);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $key = config('workspace.voice.cartesia_key');
        if (! $key || $text === '') {
            return response()->noContent();
        }
        try {
            $audio = Http::withToken($key)->withHeaders(['Cartesia-Version' => '2025-04-16'])->timeout(30)
                ->post('https://api.cartesia.ai/tts/bytes', [
                    'model_id' => config('workspace.voice.cartesia_model'),
                    'transcript' => Str::limit($text, 900, '…'),
                    'voice' => ['mode' => 'id', 'id' => config('workspace.voice.cartesia_voice')],
                    'output_format' => ['container' => 'mp3', 'sample_rate' => 44100, 'bit_rate' => 128000],
                    'language' => 'en',
                ]);
        } catch (Throwable $e) {
            report($e);

            return response()->noContent();
        }
        if (! $audio->successful()) {
            logger()->warning('Jarvis voice failed', ['status' => $audio->status()]);

            return response()->noContent();
        }

        return response($audio->body(), 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'no-store']);
    }

    /** Speech to text for browsers without reliable speech recognition (iPhone Safari): Deepgram first, then Mistral, then Cartesia. */
    public function transcribe(Mistral $mistral): JsonResponse
    {
        $file = request()->validate(['audio' => 'required|file|max:10240'])['audio'];
        $type = strtolower((string) $file->getMimeType());
        if (! str_starts_with($type, 'audio/') && ! in_array($type, ['video/mp4', 'video/webm', 'application/octet-stream'], true)) {
            return response()->json(['message' => 'That recording isn\'t audio I can read.'], 422);
        }
        $ext = match (true) {
            str_contains($type, 'webm') => 'webm', str_contains($type, 'ogg') => 'ogg', str_contains($type, 'wav') => 'wav',
            str_contains($type, 'mpeg') => 'mp3', default => 'm4a',
        };
        $name = 'jarvis.'.$ext;
        $language = substr((string) request()->input('language', 'en'), 0, 2) ?: null;
        $text = null;
        $engine = null;
        // Deepgram first (fast and accurate), then Mistral, then Cartesia.
        // BlackSync's own key: client workspaces never use it.
        if (! app(Tenancy::class)->current() && ($key = config('workspace.voice.deepgram_key'))) {
            try {
                $response = Http::withHeaders(['Authorization' => 'Token '.$key])->timeout(30)
                    ->withBody(file_get_contents($file->getRealPath()), $type ?: 'application/octet-stream')
                    ->post('https://api.deepgram.com/v1/listen?'.http_build_query(array_filter(['model' => config('workspace.voice.deepgram_model', 'nova-3'), 'smart_format' => 'true', 'language' => $language])).'&'.$this->keyterms());
                $text = $response->successful() ? trim((string) $response->json('results.channels.0.alternatives.0.transcript')) : null;
                if ($response->successful()) {
                    // Deepgram heard the clip: its answer stands, even when it is "nothing said".
                    return response()->json(['text' => Str::limit($text, 2000, ''), 'engine' => 'deepgram'])->header('X-Transcriber', 'deepgram');
                }
                logger()->warning('Deepgram transcription failed', ['status' => $response->status(), 'body' => Str::limit($response->body(), 300)]);
            } catch (Throwable $e) {
                report($e);
            }
        }
        if ($text === null) {
            try {
                $text = $mistral->transcribe($file->getRealPath(), $name, $language);
                $engine = $text !== null ? 'mistral' : null;
            } catch (Throwable $e) {
                report($e);
            }
        }
        if ($text === null && ($key = config('workspace.voice.cartesia_key'))) {
            try {
                $response = Http::withToken($key)->withHeaders(['Cartesia-Version' => '2025-04-16'])->timeout(60)
                    ->attach('file', fopen($file->getRealPath(), 'r'), $name)
                    ->post('https://api.cartesia.ai/stt', array_filter(['model' => 'ink-whisper', 'language' => $language]));
                $text = $response->successful() ? trim((string) $response->json('text')) : null;
                $engine = $text !== null ? 'cartesia' : null;
                if (! $response->successful()) {
                    logger()->warning('Cartesia transcription failed', ['status' => $response->status()]);
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
        if ($text === null) {
            return response()->json(['message' => 'I couldn\'t make out the recording just now. Try again, or type it.'], 503);
        }

        return response()->json(['text' => Str::limit($text, 2000, ''), 'engine' => $engine])->header('X-Transcriber', (string) $engine);
    }

    protected function askInput(): array
    {
        return request()->validate([
            'message' => 'required|string|max:2000',
            'history' => 'nullable|array|max:20', 'history.*.role' => 'required_with:history|in:user,assistant', 'history.*.content' => 'nullable|string|max:4000',
            'page' => 'nullable|array', 'page.path' => 'nullable|string|max:300', 'page.title' => 'nullable|string|max:200',
        ]);
    }

    /**
     * The same as ask(), streamed as server-sent events, so the dock can show and speak the reply
     * while it is written: start, step, records, text (pieces of the answer), reset (drop the text
     * so far), then done with the whole result (the same shape ask() returns).
     */
    public function stream(): StreamedResponse
    {
        $input = $this->askInput();
        $text = trim((string) $input['message']);
        $user = $this->currentUser();
        $owners = $this->authorizedUserIds();

        return response()->stream(function () use ($input, $text, $user, $owners) {
            // Let each event out at once (tests capture the output in a buffer of their own).
            while (! app()->runningUnitTests() && ob_get_level() > 0) {
                ob_end_flush();
            }
            $send = function (string $event, array $data = []) {
                echo 'data: '.json_encode(['t' => $event] + $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };
            // Padding past proxy buffers, so the first words reach the browser at once.
            echo ':'.str_repeat(' ', 2048)."\n\n";
            $send('start');
            if ($this->brain->available()) {
                $began = false;
                try {
                    $run = $this->brain->run($text, $input['history'] ?? [], $input['page'] ?? [], $user, $owners, function (string $event, array $data) use ($send, &$began) {
                        $began = $began || $event === 'text';
                        $send($event, $data);
                    });
                    $send('done', ['type' => 'agent', 'reply' => $run['reply'], 'cards' => $run['cards'], 'steps' => $run['steps'], 'records' => $run['records']]);

                    return;
                } catch (AiException $e) {
                    logger()->warning('Jarvis agent fell back to simple mode', ['error' => $e->getMessage()]);
                } catch (Throwable $e) {
                    report($e);
                }
                if ($began) {
                    $send('reset');
                }
            }
            $fallback = $this->simple($text, $user, $owners);
            $send('done', (array) $fallback->getData(true));
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no']);
    }

    public function ask(): JsonResponse
    {
        $input = $this->askInput();
        $text = trim((string) $input['message']);
        $user = $this->currentUser();
        $owners = $this->authorizedUserIds();

        // The agent loop when the model is set up; the keyword routes below if it isn't or it fails.
        if ($this->brain->available()) {
            try {
                $run = $this->brain->run($text, $input['history'] ?? [], $input['page'] ?? [], $user, $owners);

                return response()->json(['type' => 'agent', 'reply' => $run['reply'], 'cards' => $run['cards'], 'steps' => $run['steps']]);
            } catch (AiException $e) {
                logger()->warning('Jarvis agent fell back to simple mode', ['error' => $e->getMessage()]);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->simple($text, $user, $owners);
    }

    /** Keyword routing: what Jarvis does when the model isn't set up or fails. */
    protected function simple(string $text, $user, ?array $owners): JsonResponse
    {
        $intent = $this->agent->understand($text);

        try {
            if ($intent['intent'] === 'brief') {
                return $this->brief();
            }
            if ($intent['intent'] === 'data') {
                return response()->json(['type' => 'brief'] + $this->insights->ask($intent['query'], $intent['days'], $user, $owners));
            }
            $lead = in_array($intent['intent'], ['draft_email', 'action', 'history'], true)
                ? ($this->agent->leadIn($text, $owners) ?? $this->agent->findLead($intent['lead'], $owners)) : null;
            if ($intent['intent'] === 'history') {
                if (! $lead) {
                    return response()->json(['type' => 'answer', 'reply' => $intent['lead'] ? 'I couldn\'t find a lead called "'.$intent['lead'].'" that you can see.' : 'Whose history? Say the company or contact name, for example: "Summarize Jeff Merrill."']);
                }

                return response()->json(['type' => 'brief'] + $this->insights->history($lead));
            }
            if ($intent['intent'] === 'draft_email') {
                if (! $lead) {
                    return response()->json(['type' => 'answer', 'reply' => $intent['lead'] ? 'I couldn\'t find a lead called "'.$intent['lead'].'" that you can see. Try the company or contact name as it appears in the CRM.' : 'Who is the email for? Say the lead or contact name, for example: "Draft a follow-up to Jeff Merrill about the walkthrough."']);
                }
                if (! $this->agent->available()) {
                    return response()->json(['type' => 'answer', 'reply' => 'Email drafts need the AI model, which isn\'t set up for this workspace yet (Settings → BlackSync AI).']);
                }

                return response()->json(['type' => 'draft', 'reply' => 'Here\'s a draft for '.$lead->name.'. Nothing is sent: review it, then send it from the lead file.', 'draft' => $this->agent->draft($lead, $intent['instruction'], $user)]);
            }
            if ($intent['intent'] === 'action') {
                if (! $this->actions->allowed($user)) {
                    return response()->json(['type' => 'answer', 'reply' => 'Your role can view records but not change them, so I can\'t set that up. Ask an admin for edit access.']);
                }
                $values = $intent['values'] + array_filter(['title' => $intent['task_title'], 'date' => $intent['due']]);
                $proposal = $this->actions->propose($intent['action'], $values, $lead, $text);
                if (isset($proposal['error'])) {
                    return response()->json(['type' => 'answer', 'reply' => $proposal['error']]);
                }

                return response()->json(['type' => 'action', 'reply' => 'Here\'s what I\'ll do'.($lead ? ' on '.$lead->name : '').'. Check it, change anything, then press Confirm. Nothing is saved until you do.', 'proposal' => $proposal]);
            }

            $briefing = $this->agent->briefing($user, $owners);

            return response()->json(['type' => 'answer', 'reply' => $this->agent->answer($text, $user, $briefing)]);
        } catch (AiException $e) {
            return response()->json(['type' => 'error', 'reply' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['type' => 'error', 'reply' => 'Something went wrong on my side. Try again in a moment.'], 500);
        }
    }

    /** Jarvis on screen: the next action for a goal, checked by PilotPolicy before the browser may run it. */
    public function pilot(AgentPilot $pilot): JsonResponse
    {
        $data = $this->pilotInput();
        abort_unless($pilot->available(), 503, 'Jarvis needs the AI model set up to work on screen.');
        try {
            return response()->json($pilot->next($data['goal'], $data['page'], $data['done'] ?? [], $this->currentUser(), $this->authorizedUserIds(), $data['notes'] ?? [], (int) ($data['count'] ?? 0), (int) ($data['stretches'] ?? 0)));
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    /**
     * The same step as pilot(), as server-sent events: "look" for each lookup as it runs and "think" for each model
     * turn, so the bar shows progress at once, then "step" with the result (or "error").
     */
    public function pilotStream(AgentPilot $pilot): StreamedResponse
    {
        $data = $this->pilotInput();
        abort_unless($pilot->available(), 503, 'Jarvis needs the AI model set up to work on screen.');
        $user = $this->currentUser();
        $owners = $this->authorizedUserIds();

        return response()->stream(function () use ($pilot, $data, $user, $owners) {
            while (! app()->runningUnitTests() && ob_get_level() > 0) {
                ob_end_flush();
            }
            $send = function (string $event, array $payload = []) {
                echo 'data: '.json_encode(['t' => $event] + $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };
            echo ':'.str_repeat(' ', 2048)."\n\n";
            $send('start');
            try {
                $step = $pilot->next($data['goal'], $data['page'], $data['done'] ?? [], $user, $owners, $data['notes'] ?? [], (int) ($data['count'] ?? 0), (int) ($data['stretches'] ?? 0),
                    fn (string $event, array $payload) => $send($event, $payload));
                $send('step', $step);
            } catch (AiException $e) {
                $send('error', ['message' => $e->getMessage()]);
            } catch (Throwable $e) {
                report($e);
                $send('error', ['message' => 'Something went wrong on that step.']);
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no']);
    }

    /** The person pressed Allow on a change Jarvis proposed. */
    public function pilotApply(PilotWrites $writes): JsonResponse
    {
        $token = request()->validate(['token' => 'required|string|size:40'])['token'];

        return response()->json($writes->apply($token, $this->currentUser()));
    }

    /** The person pressed Undo on a change Jarvis made. */
    public function pilotUndo(PilotWrites $writes): JsonResponse
    {
        $id = (int) request()->validate(['audit_id' => 'required|integer|min:1'])['audit_id'];

        return response()->json($writes->undo($id, $this->currentUser()));
    }

    protected function pilotInput(): array
    {
        return request()->validate([
            'goal' => 'required|string|max:1000', 'page' => 'required|array', 'page.path' => 'nullable|string|max:500', 'page.title' => 'nullable|string|max:300',
            'page.text' => 'nullable|string|max:20000', 'page.elements' => 'nullable|array|max:400', 'done' => 'nullable|array|max:40',
            'notes' => 'nullable|array|max:12', 'notes.*' => 'string|max:8000', 'count' => 'nullable|integer|min:0|max:1000', 'stretches' => 'nullable|integer|min:0|max:10',
        ]);
    }

    /** The person pressed Confirm on a proposal: make that change, checked from scratch. */
    public function act(): JsonResponse
    {
        $request = request()->validate(['action' => 'required|string|in:'.implode(',', AgentActions::ACTIONS), 'organization_id' => 'nullable|integer', 'fields' => 'required|array', 'fields.*' => 'nullable|string|max:65000']);
        $input = $request['fields'] + ['organization_id' => $request['organization_id'] ?? null];
        $done = $this->actions->perform($request['action'], $input, $this->currentUser(), $this->authorizedUserIds());

        return response()->json(['ok' => true] + $done);
    }

    /** Names Deepgram should expect (nova-3 keyterm prompting): Jarvis, BlackSync, the person's newest leads and the pipelines. */
    protected function keyterms(): string
    {
        $terms = collect(['Jarvis', 'BlackSync'])
            ->merge(rescue(fn () => DB::table('organizations')->orderByDesc('updated_at')->limit(40)->pluck('name'), collect(), false))
            ->merge(rescue(fn () => DB::table('lead_pipelines')->pluck('name'), collect(), false))
            ->map(fn ($t) => trim(preg_replace('/\s*\(.*\)$/', '', (string) $t)))
            ->filter(fn ($t) => $t !== '' && mb_strlen($t) <= 40 && preg_match('/\p{L}/u', $t))->unique()->take(50);

        return $terms->map(fn ($t) => 'keyterm='.rawurlencode($t))->implode('&');
    }
}
