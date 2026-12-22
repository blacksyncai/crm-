<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Workspace\Ai\Agent;
use Webkul\Workspace\Ai\AiException;
use Webkul\Workspace\Ai\Mistral;

/** The CRM agent dock: briefings, email drafts and task proposals. It never sends, deletes or spends. */
class AgentController extends Controller
{
    public function __construct(protected Agent $agent) {}

    public function brief(): JsonResponse
    {
        $briefing = $this->agent->briefing($this->currentUser(), $this->authorizedUserIds());

        return response()->json(['type' => 'brief', 'reply' => $briefing['summary']] + $briefing);
    }

    /** Jarvis's voice: Cartesia when its key is set; otherwise 204 and the browser speaks. */
    public function speak(): Response
    {
        $text = trim(strip_tags((string) request()->validate(['text' => 'required|string|max:4000'])['text']));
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

    /** Speech to text for browsers without reliable speech recognition (iPhone Safari): Mistral first, then Cartesia. */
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
        try {
            $text = $mistral->transcribe($file->getRealPath(), $name, $language);
        } catch (Throwable $e) {
            report($e);
        }
        if ($text === null && ($key = config('workspace.voice.cartesia_key'))) {
            try {
                $response = Http::withToken($key)->withHeaders(['Cartesia-Version' => '2025-04-16'])->timeout(60)
                    ->attach('file', fopen($file->getRealPath(), 'r'), $name)
                    ->post('https://api.cartesia.ai/stt', array_filter(['model' => 'ink-whisper', 'language' => $language]));
                $text = $response->successful() ? trim((string) $response->json('text')) : null;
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

        return response()->json(['text' => Str::limit($text, 2000, '')]);
    }

    public function ask(): JsonResponse
    {
        $text = trim((string) request()->validate(['message' => 'required|string|max:2000'])['message']);
        $user = $this->currentUser();
        $owners = $this->authorizedUserIds();
        $intent = $this->agent->understand($text);

        try {
            if ($intent['intent'] === 'brief') {
                return $this->brief();
            }
            if (in_array($intent['intent'], ['draft_email', 'create_task'], true)) {
                $lead = $this->agent->leadIn($text, $owners) ?? $this->agent->findLead($intent['lead'], $owners);
                if (! $lead && $intent['intent'] === 'draft_email') {
                    return response()->json(['type' => 'answer', 'reply' => $intent['lead'] ? 'I couldn\'t find a lead called "'.$intent['lead'].'" that you can see. Try the company or contact name as it appears in the CRM.' : 'Who is the email for? Say the lead or contact name, for example: "Draft a follow-up to Jeff Merrill about the walkthrough."']);
                }
                if ($intent['intent'] === 'draft_email') {
                    if (! $this->agent->available()) {
                        return response()->json(['type' => 'answer', 'reply' => 'Email drafts need the AI model, which isn\'t set up for this workspace yet (Settings → BlackSync AI).']);
                    }

                    return response()->json(['type' => 'draft', 'reply' => 'Here\'s a draft for '.$lead->name.'. Nothing is sent: review it, then send it from the lead file.', 'draft' => $this->agent->draft($lead, $intent['instruction'], $user)]);
                }

                return response()->json(['type' => 'task', 'reply' => 'Want me to add this task?'.($lead ? '' : ' (No lead matched, so it won\'t be linked to one.)'), 'task' => [
                    'title' => $intent['task_title'] ?: $text,
                    'due' => $intent['due'],
                    'organization_id' => $lead?->id,
                    'lead' => $lead?->name,
                ]]);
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
}
