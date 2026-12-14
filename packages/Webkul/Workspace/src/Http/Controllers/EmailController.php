<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Mail\OutboundEmail;
use Webkul\Workspace\Platform\Suppression;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\MailLinkRepository;
use Webkul\Workspace\Services\Mailboxes;

class EmailController extends Controller
{
    public function __construct(
        protected OrganizationRepository $organizationRepository,
        protected EmailRepository $emailRepository,
        protected LeadRepository $leadRepository
    ) {}

    /**
     * Send an email to a lead's contact and keep it on the timeline.
     */
    public function send(int $id): JsonResponse
    {
        $organization = $this->organizationRepository->with('persons')->findOrFail($id);

        $this->ensureOwnerVisible($organization->user_id);

        $data = $this->validate(request(), [
            'mailbox_id' => 'nullable|integer',
            'to' => 'required|email|max:255',
            'cc' => 'nullable|string|max:1000',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:50000',
            'person_id' => 'nullable|integer',
            'lead_id' => 'nullable|integer',
        ]);

        $person = ! empty($data['person_id']) ? $organization->persons->firstWhere('id', (int) $data['person_id']) : null;

        $person ??= $organization->persons->first(fn ($candidate) => collect($candidate->emails)->pluck('value')->map(fn ($email) => strtolower($email))->contains(strtolower($data['to'])));

        $leadId = null;

        if (! empty($data['lead_id'])) {
            $leadId = $this->leadRepository->getModel()->newQuery()
                ->whereKey((int) $data['lead_id'])
                ->whereIn('person_id', $organization->persons->pluck('id')->all() ?: [0])
                ->value('id');
        }

        $cc = collect(preg_split('/[\s,;]+/', (string) ($data['cc'] ?? '')))->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))->values()->all();

        foreach (array_merge([$data['to']], $cc) as $address) {
            app(Suppression::class)->ensureAllowed('email', $address);
        }
        $user = $this->currentUser();

        $messageId = Str::uuid()->toString().'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'crm.local');

        $account = ! empty($data['mailbox_id'])
            ? app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'mailbox')->where('user_id', $user->id)->findOrFail($data['mailbox_id'])
            : null;

        Event::dispatch('email.create.before');

        [$email, $link] = DB::transaction(function () use ($data, $cc, $user, $messageId, $person, $leadId, $account) {
            $email = $this->emailRepository->create([
                'subject' => $data['subject'],
                'reply' => nl2br(e($data['body'])),
                'reply_to' => [$data['to']],
                'cc' => $cc,
                'name' => $user->name,
                'unique_id' => $messageId,
                'message_id' => $messageId,
                'reference_ids' => [$messageId],
                'person_id' => $person?->id,
                'lead_id' => $leadId,
                'is_read' => 1,
            ]);

            $link = $account ? app(MailLinkRepository::class)->create(['connection_id' => $account->id, 'email_id' => $email->id, 'remote_id' => 'draft:'.$messageId]) : null;

            return [$email, $link];
        });

        try {
            if ($account) {
                $remote = app(Mailboxes::class)->send($account, $data['to'], $cc, $data['subject'], $data['body']);
                $link->update(['remote_id' => $remote]);
                $email->update(['from' => [$account->address], 'sender' => [$account->address]]);
            } else {
                Mail::send(new OutboundEmail($email, $user->name, $user->email));
            }

            $email = $this->emailRepository->update(['folders' => ['sent']], $email->id);
        } catch (Throwable $exception) {
            report($exception);

            $this->emailRepository->update(['folders' => ['draft']], $email->id);

            return response()->json([
                'message' => trans('workspace::app.leads.view.composer.email-failed', ['error' => 'The provider could not confirm delivery. Check your account connection before retrying.']),
            ], 422);
        }

        Event::dispatch('email.create.after', $email);

        return response()->json(['message' => trans('workspace::app.leads.view.composer.email-sent', ['email' => $data['to']])]);
    }
}
