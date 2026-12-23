<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Validation\ValidationException;
use Webkul\Contact\Repositories\PersonRepository;

class ContactIdentity
{
    public static function email(?string $value): ?string
    {
        $value = mb_strtolower(trim($value ?? ''));

        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
    }

    public static function phone(?string $value): ?string
    {
        $value = preg_replace('/[^0-9+]/', '', $value ?? '');
        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/', $value) ? $value : null;
    }

    public function matches(?string $email, ?string $phone, ?array $ownerIds = null)
    {
        return app(PersonRepository::class)->getModel()->newQuery()->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->where(function ($q) use ($email, $phone) {
            $q->whereRaw('1=0');
            if ($email) {
                $q->orWhereRaw('LOWER(emails) like ?', ['%"'.addcslashes($email, '%_\\').'"%']);
            }if ($phone) {
                $q->orWhere('contact_numbers', 'like', '%"'.addcslashes($phone, '%_\\').'"%');
            }
        })->limit(10)->get();
    }

    /**
     * For website forms, where a repeat submitter should always land: the email match first, then the most recently
     * updated contact. Never crosses the owner boundary.
     */
    public function best(?string $email, ?string $phone, ?array $ownerIds = null)
    {
        $matches = $this->matches($email, $phone, $ownerIds);
        if ($matches->count() <= 1) {
            return $matches->first();
        }
        $byEmail = $email ? $matches->filter(fn ($p) => collect($p->emails ?? [])->contains(fn ($e) => self::email($e['value'] ?? null) === $email)) : collect();

        return ($byEmail->isNotEmpty() ? $byEmail : $matches)->sortByDesc(fn ($p) => (string) $p->updated_at)->first();
    }

    public function one(?string $email, ?string $phone, ?array $ownerIds = null)
    {
        $matches = $this->matches($email, $phone, $ownerIds);
        if ($matches->count() > 1) {
            throw ValidationException::withMessages(['contact' => 'Multiple matching contacts require manual review. No contact was selected.']);
        }

        return $matches->first();
    }
}
