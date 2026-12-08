<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Mail\OutboundEmail;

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

        $user = $this->currentUser();

        $messageId = Str::uuid()->toString().'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'crm.local');

        Event::dispatch('email.create.before');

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

        try {
            Mail::send(new OutboundEmail($email, $user->name, $user->email));

            $email = $this->emailRepository->update(['folders' => ['sent']], $email->id);
        } catch (Throwable $exception) {
            report($exception);

            $this->emailRepository->update(['folders' => ['draft']], $email->id);

            return response()->json([
                'message' => trans('workspace::app.leads.view.composer.email-failed', ['error' => mb_substr($exception->getMessage(), 0, 200)]),
            ], 422);
        }

        Event::dispatch('email.create.after', $email);

        return response()->json(['message' => trans('workspace::app.leads.view.composer.email-sent', ['email' => $data['to']])]);
    }
}
