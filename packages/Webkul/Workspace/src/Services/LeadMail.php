<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\DB;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Workspace\Repositories\MailLinkRepository;

class LeadMail
{
    public function addresses($organization): array
    {
        return $organization->persons->flatMap(fn ($person) => collect($person->emails ?? [])->map(fn ($e) => strtolower(trim(is_array($e) ? ($e['value'] ?? '') : $e))))->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->take(200)->values()->all();
    }

    public function query($organization)
    {
        $personIds = $organization->persons->pluck('id')->all();
        $leadIds = DB::table('leads')->whereIn('person_id', $personIds ?: [0])->pluck('id');
        $addresses = $this->addresses($organization);
        $userId = auth()->guard('user')->id();

        return app(EmailRepository::class)->getModel()->newQuery()->whereNull('parent_id')->where(function ($q) use ($personIds, $leadIds, $addresses, $userId) {
            $q->whereIn('person_id', $personIds ?: [0])->orWhereIn('lead_id', $leadIds);
            if ($addresses) {
                $q->orWhere(function ($mail) use ($addresses, $userId) {
                    $mail->whereExists(fn ($owned) => $owned->selectRaw('1')->from('workspace_mail_links as owned_link')->join('workspace_connections as owned_box', 'owned_box.id', '=', 'owned_link.connection_id')->whereColumn('owned_link.email_id', 'emails.id')->where('owned_box.user_id', $userId)->where('owned_box.kind', 'mailbox'));
                    $mail->where(function ($participants) use ($addresses) {
                        $participants->whereRaw('1=0');
                        foreach ($addresses as $address) {
                            foreach (['from', 'sender', 'reply_to', 'cc'] as $field) {
                                $participants->orWhereRaw('LOWER(emails.`'.$field.'`) LIKE ?', ['%"'.addcslashes($address, '%_\\').'"%']);
                            }
                        }
                    });
                });
            }
        });
    }

    public function organizationFor($email, ?array $owners)
    {
        if (! $email) {
            return null;
        }
        $self = DB::table('workspace_connections')->where('kind', 'mailbox')->where('user_id', auth()->guard('user')->id())->pluck('address')->map(fn ($a) => strtolower($a))->all();
        $addresses = collect(array_merge($email->from ?? [], $email->reply_to ?? [], $email->cc ?? []))->map(fn ($a) => strtolower($a))->filter(fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL) && ! in_array($a, $self))->unique()->take(100)->all();
        if (! $addresses) {
            return null;
        }
        $companies = app(OrganizationRepository::class)->getModel()->when($owners !== null, fn ($q) => $q->whereIn('user_id', $owners))->whereHas('persons', function ($q) use ($addresses) {
            $q->where(function ($q) use ($addresses) {
                $q->whereRaw('1=0');
                foreach ($addresses as $address) {
                    $q->orWhereRaw('LOWER(emails) LIKE ?', ['%"'.addcslashes($address, '%_\\').'"%']);
                }
            });
        })->limit(2)->get();

        return $companies->count() === 1 ? $companies->first() : null;
    }

    public function links($emails)
    {
        return app(MailLinkRepository::class)->getModel()->whereIn('email_id', $emails->pluck('id'))->whereIn('connection_id', DB::table('workspace_connections')->where('kind', 'mailbox')->where('user_id', auth()->guard('user')->id())->select('id'))->get()->keyBy('email_id');
    }
}
