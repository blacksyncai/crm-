<?php

namespace Webkul\Workspace\Services;

use Webkul\Workspace\Http\Controllers\CommunicationCenterController;

/**
 * Which conversations are really waiting on you: the newest message came in from a
 * CRM contact, and it isn't a promotion, a mailing list, a calendar notice, an
 * automated sender, a teammate, or a "thanks, sounds good" that needs no answer.
 */
class NeedsReply
{
    /** Free mail domains: sharing one with a sender doesn't make them a teammate. */
    protected const PUBLIC_DOMAINS = ['gmail.com', 'googlemail.com', 'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'icloud.com', 'me.com', 'aol.com', 'proton.me', 'protonmail.com'];

    /**
     * Narrow a query over `emails` (joined to workspace_mail_links as `$link`) to candidates.
     *
     * @param  iterable<string>  $mailboxes  the user's own mailbox addresses
     */
    public function scope($query, iterable $mailboxes, string $email = 'emails', string $link = 'ml')
    {
        $query->whereJsonContains("{$email}.folders", 'inbox')->whereNotNull("{$email}.person_id")
            ->whereRaw("COALESCE({$link}.metadata,'{}') NOT LIKE '%CATEGORY_PROMOTIONS%'")
            ->whereRaw("COALESCE({$link}.metadata,'{}') NOT LIKE '%list_unsubscribe%'")
            ->whereRaw("COALESCE({$email}.subject,'') NOT REGEXP ?", ['^(accepted|declined|tentative|tentatively accepted|updated invitation|invitation|proposed new time|new event|canceled event|cancelled event|meeting forward notification|automatic reply|out of office|auto[- ]?reply|undeliverable|delivery status notification)[: ]'])
            ->whereRaw("LOWER(COALESCE({$email}.`from`,'')) NOT REGEXP ?", ['no-?reply|do-?not-?reply|notifications?@|mailer-daemon|postmaster@|calendar-notification|bounce']);
        foreach ($mailboxes as $address) {
            $address = strtolower((string) $address);
            $domain = substr(strrchr($address, '@') ?: '', 1);
            if ($domain !== '' && ! in_array($domain, self::PUBLIC_DOMAINS, true)) {
                $query->whereRaw("LOWER(COALESCE({$email}.`from`,'')) NOT LIKE ?", ['%@'.$domain.'"%']);
            } elseif ($address !== '') {
                $query->whereRaw("LOWER(COALESCE({$email}.`from`,'')) NOT LIKE ?", ['%"'.$address.'"%']);
            }
        }

        return $query;
    }

    /** A short sign-off ("Thanks!", "All sounds good", "Got it") that closes the loop. */
    public function isCloser(?string $body): bool
    {
        $text = $this->newText($body);
        if ($text === '' || str_contains($text, '?') || mb_strlen($text) > 600) {
            return false;
        }
        $first = trim(strtok($text, "\n") ?: '');

        return mb_strlen($first) <= 90 && (bool) preg_match('/^[\s*_"]*(thanks?( you| so much| again| a lot)?|thx|ty|many thanks|much appreciated|(i )?appreciate (it|you|that)|sounds (good|great)|all (sounds )?good|perfect|great|awesome|got it|will do|noted|ok(ay)?|done|received|submitted|it has been submitted|cool|amazing|wonderful|confirmed|see you (then|there|tomorrow))\b/i', $first);
    }

    /** What the sender wrote this time: the quoted history and forwarded parts cut off. */
    public function newText(?string $body): string
    {
        $text = CommunicationCenterController::plain($body);
        $text = preg_split('/\n\s*(On .{4,200}wrote:|-{2,} ?Original Message ?-{2,}|-{5,} ?Forwarded message|From: .+\n|_{10,}|>)/i', "\n".$text)[0] ?? $text;

        return trim(preg_replace('/^On .{4,200}wrote:.*$/ims', '', $text));
    }
}
