<?php

namespace Webkul\Workspace\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Email as MimeEmail;

/**
 * An email a rep sends to a contact from the workspace.
 *
 * Replies go to the rep's own address, so conversations continue in their
 * mailbox; the CRM keeps a copy on the contact's timeline.
 */
class OutboundEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public $email,
        public string $senderName,
        public ?string $senderEmail
    ) {}

    public function build(): static
    {
        $this->from(config('mail.from.address'), $this->senderName)
            ->to($this->email->reply_to)
            ->cc($this->email->cc ?? [])
            ->subject((string) $this->email->subject)
            ->html($this->email->reply);

        if ($this->senderEmail) {
            $this->replyTo($this->senderEmail, $this->senderName);
        }

        $this->withSymfonyMessage(function (MimeEmail $message) {
            $message->getHeaders()->addIdHeader('Message-ID', $this->email->message_id);
        });

        return $this;
    }
}
