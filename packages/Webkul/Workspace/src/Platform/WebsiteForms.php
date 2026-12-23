<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\ExternalEventRepository;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * Website leads that arrive as Web3Forms notification emails in a synced mailbox.
 *
 * New submissions become CRM leads on their own (through the same intake as signed website events);
 * older ones wait in a review list until someone picks which to add.
 */
class WebsiteForms
{
    public const SENDER = 'notify@web3forms.com';

    protected const KEYS = ['name', 'email', 'phone', 'company', 'industry', 'usecase', 'message', 'firstname', 'lastname', 'fullname', 'source', 'formtype', 'submittedat', 'subject', 'website', 'budget', 'role', 'title', 'teamsize', 'notes', 'plan', 'page', 'url'];

    /** Submission emails in synced mailboxes, newest first. */
    public function emails(?array $mailboxOwners = null, int $limit = 200)
    {
        return DB::table('emails')->join('workspace_mail_links as l', 'l.email_id', '=', 'emails.id')
            ->join('workspace_connections as box', 'box.id', '=', 'l.connection_id')->where('box.kind', 'mailbox')
            ->when($mailboxOwners !== null, fn ($q) => $q->whereIn('box.user_id', $mailboxOwners))
            ->whereRaw('LOWER(emails.`from`) LIKE ?', ['%'.self::SENDER.'%'])
            ->where('emails.subject', 'not like', 'Fwd:%')->where('emails.subject', 'not like', 'Unsubscribe%')
            ->orderByDesc('emails.created_at')->limit($limit)
            ->get(['emails.id', 'emails.subject', 'emails.reply', 'emails.message_id', 'emails.created_at', 'box.user_id as owner_id']);
    }

    /** The fields of one submission, or null when the email is not a form submission. */
    public function parse(string $body): ?array
    {
        $html = preg_replace('#<(br|/p|/div|/tr|/td|/li|/h[1-6])\b[^>]*>#i', "\n", $body);
        $lines = collect(explode("\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)))->map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)))->filter(fn ($l) => $l !== '')->values();
        $fields = [];
        // "key : value" lines (plain-text notifications).
        foreach ($lines as $line) {
            if (preg_match('/^([A-Za-z][A-Za-z_ ]{0,30}?)\s*:\s*(.+)$/', $line, $m) && in_array($key = $this->key($m[1]), self::KEYS, true)) {
                $fields[$key] ??= $m[2];
            }
        }
        if (! isset($fields['email']) && ! isset($fields['phone'])) {
            // A label line, then its value on the lines that follow (HTML notifications).
            $fields = [];
            $start = $lines->search(fn ($l) => Str::contains($l, 'Details below'));
            $key = null;
            foreach ($lines->slice($start === false ? 0 : $start + 1) as $line) {
                if (Str::startsWith($line, ['Visitor IP', 'Report Spam', "Don't want these emails", 'Powered by Web3Forms', 'This e-mail was sent'])) {
                    break;
                }
                if (in_array($this->key($line), self::KEYS, true) && ! isset($fields[$this->key($line)])) {
                    $key = $this->key($line);
                    $fields[$key] = '';
                } elseif ($key) {
                    $fields[$key] = trim($fields[$key]."\n".$line);
                }
            }
        }
        $fields = array_filter(array_map(fn ($v) => Str::limit(trim($v), $v === ($fields['message'] ?? null) ? 4000 : 255, ''), $fields), fn ($v) => $v !== '');
        $name = $fields['fullname'] ?? $fields['name'] ?? trim(($fields['firstname'] ?? '').' '.($fields['lastname'] ?? ''));
        $email = ContactIdentity::email($fields['email'] ?? null);
        $phone = $this->phone($fields['phone'] ?? (preg_match('/^[\d\s().+-]{7,}$/', (string) $name) ? $name : null));
        if (! $email && ! $phone) {
            return isset($fields['name']) || isset($fields['usecase']) ? ['skip' => 'No valid email or phone'] + $fields : null;
        }

        return array_filter([
            'name' => $name !== '' && $name !== ($fields['phone'] ?? null) ? $name : ($email ?? $phone),
            'email' => $email, 'phone' => $phone, 'company' => $fields['company'] ?? null,
            'message' => trim(collect(['usecase' => 'Use case', 'industry' => 'Industry', 'message' => 'Message'])->map(fn ($label, $k) => isset($fields[$k]) ? $label.': '.$fields[$k] : null)->filter()->implode("\n")) ?: null,
            'product_interest' => $fields['usecase'] ?? null, 'industry' => $fields['industry'] ?? null,
            'form_name' => $fields['formtype'] ?? 'Website form', 'landing_page' => $fields['source'] ?? null,
            'submitted_at' => $fields['submittedat'] ?? null,
        ]) + ['skip' => $this->skipReason($fields, $email)];
    }

    /** Why a submission should not become a lead, or null. */
    protected function skipReason(array $fields, ?string $email): ?string
    {
        if (Str::startsWith(Str::lower($fields['company'] ?? ''), 'job application') || Str::startsWith(Str::lower($fields['usecase'] ?? ''), 'careers')) {
            return 'Job application';
        }
        $own = DB::table('workspace_connections')->where('kind', 'mailbox')->pluck('address')->map(fn ($a) => Str::lower(Str::after($a, '@')))->filter()->unique()->all();
        if ($email && (in_array(Str::after($email, '@'), $own, true) || DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->exists())) {
            return 'Sent by your own team';
        }

        return null;
    }

    protected function key(string $label): string
    {
        return Str::lower(preg_replace('/[^A-Za-z]/', '', $label));
    }

    /** E.164, reading a bare 10-digit number as North American. */
    protected function phone(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (! str_starts_with(trim((string) $value), '+') && strlen($digits) === 10) {
            $value = '+1'.$digits;
        } elseif (! str_starts_with(trim((string) $value), '+') && strlen($digits) === 11 && $digits[0] === '1') {
            $value = '+'.$digits;
        }

        return ContactIdentity::phone($value);
    }

    /** The intake connection that website-form emails go through, made on first use. */
    public function connection(int $ownerId)
    {
        $connections = app(ConnectionRepository::class)->getModel()->newQuery();
        // data->via, not a text match: MySQL stores JSON as {"via": "mail"}, so '"via":"mail"' never matched there and a new
        // connection was made on every look, hiding which submissions were already in the CRM.
        $existing = (clone $connections)->where('kind', 'ingestion')->where('provider', 'website')->where('user_id', $ownerId)->where('data->via', 'mail')->orderBy('id')->first();
        if ($existing) {
            return $existing;
        }
        // BlackSync's website leads land on its Inbound board; a client workspace's land in its own default pipeline.
        $pipeline = app(Tenancy::class)->current() ? DB::table('lead_pipelines')->orderByDesc('is_default')->orderBy('id')->first() : InboundBoard::install();
        $stage = $pipeline ? InboundBoard::firstStage($pipeline->id) : null;

        return $connections->create([
            'kind' => 'ingestion', 'provider' => 'website', 'user_id' => $ownerId, 'address' => (string) Str::uuid(), 'status' => 'connected',
            // The signed HTTP endpoint for this connection stays closed: nobody holds this secret.
            'credentials' => ['webhook_secret' => Str::random(64)],
            'data' => array_filter(['label' => 'Web3Forms (website emails)', 'enabled' => true, 'via' => 'mail', 'since' => now()->toIso8601String(), 'pipeline_id' => $stage?->lead_pipeline_id, 'stage_id' => $stage?->id]),
        ]);
    }

    /** The event a submission email already became, if any. */
    protected function eventFor($connection, $email)
    {
        $ids = DB::table('workspace_connections')->where('kind', 'ingestion')->where('provider', 'website')->where('user_id', $connection->user_id)->where('data->via', 'mail')->pluck('id')->push($connection->id)->unique()->all();

        return app(ExternalEventRepository::class)->getModel()->newQuery()->whereIn('connection_id', $ids)->where('external_id', $this->externalId($email))->orderByDesc('id')->first();
    }

    protected function externalId($email): string
    {
        return 'mail:'.($email->message_id ?: $email->id);
    }

    /**
     * Turn new submission emails into leads. Only emails that arrived after the connection was made go in on their own;
     * pass ids to add older ones someone picked.
     *
     * @return array{added: int, skipped: int, failed: int}
     */
    public function import(?array $ids = null, ?array $mailboxOwners = null): array
    {
        $result = ['added' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($this->emails($mailboxOwners) as $email) {
            $connection = $this->connection((int) $email->owner_id);
            if ($ids === null ? Carbon::parse($email->created_at)->lt(Carbon::parse($connection->data['since'] ?? now())) : ! in_array($email->id, $ids)) {
                continue;
            }
            if ($this->eventFor($connection, $email)) {
                continue;
            }
            $fields = $this->parse((string) $email->reply);
            if (! $fields || ! empty($fields['skip'])) {
                $result['skipped']++;

                continue;
            }
            try {
                $event = app(EventInbox::class)->receive($connection, $this->externalId($email), 'website_form', collect($fields)->except(['skip', 'submitted_at'])->all() + ['email_id' => $email->id], $email->created_at);
                if ($event->refresh()->status !== 'processed') {
                    app(EventInbox::class)->process($event->id);
                }
                $result['added']++;
            } catch (Throwable $e) {
                report($e);
                $result['failed']++;
            }
        }

        return $result;
    }

    /** Older submissions not yet in the CRM, for review. */
    public function backlog(?array $mailboxOwners = null): array
    {
        return $this->emails($mailboxOwners)->map(function ($email) {
            $connection = $this->connection((int) $email->owner_id);
            $event = $this->eventFor($connection, $email);
            $fields = $this->parse((string) $email->reply);

            return $fields ? ['id' => $email->id, 'at' => $email->created_at, 'subject' => $email->subject, 'fields' => $fields, 'status' => $event?->status, 'organization_id' => $event?->organization_id, 'error' => $event?->error] : null;
        })->filter()->values()->all();
    }
}
