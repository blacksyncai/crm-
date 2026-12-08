<?php

namespace Webkul\Workspace\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * An invitation to join the CRM.
 */
class InvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public $invitation,
        public string $url,
        public string $inviterName
    ) {}

    public function build(): static
    {
        return $this->to($this->invitation->email, $this->invitation->name)
            ->subject(trans('workspace::app.team.mail.subject', ['name' => $this->inviterName, 'app' => config('app.name')]))
            ->view('workspace::emails.invitation', [
                'invitation' => $this->invitation,
                'url' => $this->url,
                'inviterName' => $this->inviterName,
            ]);
    }
}
