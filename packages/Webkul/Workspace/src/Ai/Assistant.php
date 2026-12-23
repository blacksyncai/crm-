<?php

namespace Webkul\Workspace\Ai;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Email\Models\EmailProxy;
use Webkul\Lead\Models\LeadProxy;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Services\EmailMemory;
use Webkul\Workspace\Services\LeadInsights;

/**
 * Sales assistance built on a lead's CRM history.
 */
class Assistant
{
    public function __construct(protected Mistral $mistral) {}

    /**
     * Whether the assistant can be used.
     */
    public function available(): bool
    {
        return $this->mistral->configured();
    }

    /**
     * A brief on a company: where things stand, what to do next, what could go wrong.
     *
     * @return array{summary: string, next_steps: array<string>, risks: array<string>, temperature: string}
     */
    public function brief($organization): array
    {
        $data = $this->mistral->json([
            ['role' => 'system', 'content' => $this->system().' Answer with a JSON object only: {"summary": string (2-4 sentences on where the relationship stands), "next_steps": array of up to 4 short, specific actions, "risks": array of up to 3 short risks (empty if none), "temperature": one of "hot", "warm", "cold"}. Base everything on the record; never invent facts, names or numbers.'],
            ['role' => 'user', 'content' => "CRM record:\n\n".$this->context($organization)],
        ]);

        $list = fn ($value) => collect(is_array($value) ? $value : [])->map(fn ($item) => is_string($item) ? trim($item) : null)->filter()->take(4)->values()->all();

        return [
            'summary' => trim((string) ($data['summary'] ?? '')) ?: trans('workspace::app.ai.brief.no-summary'),
            'next_steps' => $list($data['next_steps'] ?? []),
            'risks' => array_slice($list($data['risks'] ?? []), 0, 3),
            'temperature' => in_array($data['temperature'] ?? null, ['hot', 'warm', 'cold']) ? $data['temperature'] : 'warm',
        ];
    }

    /**
     * A draft email to a contact at the company.
     *
     * @return array{subject: string, body: string}
     */
    public function draftEmail($organization, $person, string $instruction, string $senderName): array
    {
        $recipient = $person ? $person->name.($person->job_title ? " ({$person->job_title})" : '') : 'the company';

        $data = $this->mistral->json([
            ['role' => 'system', 'content' => $this->system().' Write sales emails that are short (under 160 words), plain-text, warm and specific to the history provided, with one clear call to action. No placeholders like [Name]; sign off with the sender\'s first name. Answer with a JSON object only: {"subject": string, "body": string}.'],
            ['role' => 'user', 'content' => "Sender: {$senderName}\nRecipient: {$recipient}\nWhat the email should do: ".($instruction !== '' ? $instruction : 'a helpful follow-up that moves the deal forward')."\n\nCRM record:\n\n".$this->context($organization)],
        ], ['temperature' => 0.6]);

        $body = trim((string) ($data['body'] ?? ''));

        if ($body === '') {
            throw new AiException(trans('workspace::app.ai.errors.empty'));
        }

        return [
            'subject' => Str::limit(trim((string) ($data['subject'] ?? '')), 180, '') ?: trans('workspace::app.ai.draft.default-subject', ['name' => $organization->name]),
            'body' => $body,
        ];
    }

    /**
     * Rewrite a note or message.
     */
    public function rewrite(string $text, string $mode): string
    {
        $instructions = [
            'clean' => 'Clean up these sales notes: fix grammar and structure them as short bullet points. Keep every fact, number and name; add nothing.',
            'shorter' => 'Make this text about half as long while keeping its meaning and every fact.',
            'friendlier' => 'Rewrite this text so it sounds warmer and more personable, keeping every fact.',
            'formal' => 'Rewrite this text in a polished, professional tone, keeping every fact.',
        ];

        return $this->mistral->chat([
            ['role' => 'system', 'content' => $this->system().' '.($instructions[$mode] ?? $instructions['clean']).' Reply with the rewritten text only.'],
            ['role' => 'user', 'content' => mb_substr($text, 0, 8000)],
        ]);
    }

    /**
     * The shared system prompt.
     */
    protected function system(): string
    {
        return 'You are a sharp, practical sales assistant inside a CRM. Today is '.now()->format('l, F j, Y').'.';
    }

    /**
     * A compact text rendering of everything the CRM knows about a company.
     */
    public function context($organization): string
    {
        $organization->loadMissing(['persons', 'user']);

        $personIds = $organization->persons->pluck('id')->all() ?: [0];

        $statusId = app(LeadStatusRepository::class)->statusMap([$organization->id])[$organization->id] ?? null;

        $status = $statusId ? app(LeadStatusRepository::class)->find($statusId)?->name : null;

        $lines = ["Company: {$organization->name}"];

        $lines[] = 'Status: '.($status ?? 'none').' · Owner: '.($organization->user?->name ?? 'unassigned');

        $lines[] = "\nContacts:";

        foreach ($organization->persons->take(15) as $person) {
            $email = collect($person->emails)->pluck('value')->first();

            $lines[] = "- {$person->name}".($person->job_title ? ", {$person->job_title}" : '').($email ? " <{$email}>" : '');
        }

        $leads = LeadProxy::modelClass()::query()->with('stage')->whereIn('person_id', $personIds)->latest()->limit(10)->get();

        $lines[] = "\nOpportunities:";

        foreach ($leads as $lead) {
            $lines[] = "- {$lead->title}: ".core()->formatBasePrice((float) $lead->lead_value).', stage '.($lead->stage?->name ?? '?')
                .($lead->expected_close_date ? ', expected close '.$lead->expected_close_date->format('M j, Y') : '')
                .($lead->closed_at ? ', closed '.Carbon::parse($lead->closed_at)->format('M j, Y') : '');
        }

        if ($leads->isEmpty()) {
            $lines[] = '- none';
        }

        $activityIds = DB::table('person_activities')->whereIn('person_id', $personIds)->pluck('activity_id')
            ->merge(DB::table('lead_activities')->whereIn('lead_id', $leads->pluck('id')->all() ?: [0])->pluck('activity_id'))
            ->unique()
            ->all();

        $activities = ActivityProxy::modelClass()::query()
            ->whereIn('id', $activityIds ?: [0])
            ->where('type', '!=', 'system')
            ->latest()
            ->limit(25)
            ->get();

        $open = $activities->where('is_done', 0)->where('type', '!=', 'note');

        $lines[] = "\nOpen tasks:";

        foreach ($open as $task) {
            $lines[] = '- '.($task->title ?: $task->type).($task->schedule_from ? ' (due '.$task->schedule_from->format('M j, Y').')' : '');
        }

        if ($open->isEmpty()) {
            $lines[] = '- none';
        }

        $lines[] = "\nRecent activity (newest first):";

        foreach ($activities->where('is_done', 1)->take(20) as $activity) {
            $lines[] = '- '.$activity->created_at?->format('M j, Y').' '.strtoupper($activity->type === 'lunch' ? 'task' : $activity->type)
                .($activity->title ? ": {$activity->title}" : '')
                .($activity->comment ? ' — '.Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($activity->comment))), 300) : '');
        }

        // Everything the synced mailboxes and calendars hold about them (by address, company domain or name).
        $viewer = auth()->guard('user')->user();
        $memory = $viewer ? rescue(fn () => app(LeadInsights::class)->forViewer($organization, $viewer), null, false) : null;
        if ($memory && (($memory['facts']['emails'] ?? 0) > 0 || ! empty($memory['meetings']))) {
            $lines[] = "\n".app(EmailMemory::class)->forPrompt($memory);
        }

        $emails = $memory && ($memory['facts']['emails'] ?? 0) ? collect() : EmailProxy::modelClass()::query()
            ->whereIn('person_id', $personIds)
            ->latest()
            ->limit(10)
            ->get();

        if ($emails->isNotEmpty()) {
            $lines[] = "\nRecent emails (newest first):";

            foreach ($emails as $email) {
                $direction = in_array('inbox', (array) $email->folders) ? 'FROM CONTACT' : 'TO CONTACT';

                $lines[] = '- '.$email->created_at?->format('M j, Y')." {$direction}: ".($email->subject ?? '')
                    .' — '.Str::limit(trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $email->reply)))), 400);
            }
        }

        return mb_substr(implode("\n", $lines), 0, 14000);
    }
}
