<?php

namespace Webkul\Workspace\Sync;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * A CRM that records are pulled from.
 *
 * Every provider yields records in one normalized shape, so a single importer
 * writes them into Krayin:
 *
 * - users:      id, email, name
 * - companies:  id, name, status, owner, description, url, address, created_at
 * - contacts:   id, company_id, name, title, emails[], phones[], owner, created_at
 * - deals:      id, company_id, contact_id, title, value, state (open|won|lost),
 *               pipeline, stage, probability, close_date, owner, description, lost_reason, created_at
 * - activities: id, type (note|call|task|meeting), company_id, contact_id, deal_id,
 *               title, body, done, due_at, ends_at, owner, created_at
 * - emails:     id, company_id, contact_id, deal_id, subject, body, direction
 *               (incoming|outgoing), from, from_name, to[], sent_at, owner
 */
abstract class Provider
{
    /**
     * Create a provider for one set of credentials.
     */
    public function __construct(protected array $credentials) {}

    /**
     * The provider key stored on integrations.
     */
    abstract public static function key(): string;

    /**
     * The provider's display name.
     */
    abstract public static function label(): string;

    /**
     * Credential fields the connect form asks for: name => label key.
     */
    abstract public static function fields(): array;

    /**
     * Check the credentials and return the account's name.
     */
    abstract public function test(): string;

    /**
     * Users of the source CRM, used to match record owners by email.
     */
    abstract public function users(): iterable;

    abstract public function companies(?CarbonInterface $since = null): iterable;

    abstract public function contacts(?CarbonInterface $since = null): iterable;

    abstract public function deals(?CarbonInterface $since = null): iterable;

    abstract public function activities(?CarbonInterface $since = null): iterable;

    /**
     * Emails, for providers that expose them.
     */
    public function emails(?CarbonInterface $since = null): iterable
    {
        return [];
    }

    /** Whether unmatched contacts may be merged using their first email address. */
    public function matchContactsByEmail(): bool
    {
        return true;
    }

    /**
     * A configured HTTP client for the provider's API.
     */
    abstract protected function http(): PendingRequest;

    /**
     * GET a path and return the decoded body, failing loudly on API errors.
     */
    protected function get(string $path, array $query = []): array
    {
        $response = $this->http()->get($path, $query);

        $this->guard($response);

        return $response->json() ?? [];
    }

    /**
     * Turn an unsuccessful response into a readable sync error.
     */
    protected function guard(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $message = match ($response->status()) {
            401, 403 => trans('workspace::app.integrations.errors.auth', ['provider' => static::label()]),
            429 => trans('workspace::app.integrations.errors.rate-limited', ['provider' => static::label()]),
            default => trans('workspace::app.integrations.errors.http', [
                'provider' => static::label(),
                'status' => $response->status(),
            ]),
        };

        $detail = $response->json('error') ?? $response->json('message') ?? null;

        if (is_string($detail) && $detail !== '') {
            $message .= ' ('.mb_substr($detail, 0, 200).')';
        }

        throw new SyncException($message);
    }

    /**
     * A shared HTTP client with retries for transient failures.
     */
    protected function client(string $baseUrl): PendingRequest
    {
        return Http::baseUrl($baseUrl)
            ->acceptJson()
            ->timeout(60)
            ->retry(3, function (int $attempt, $exception) {
                $retryAfter = method_exists($exception, 'response') && $exception->response
                    ? (int) $exception->response->header('Retry-After')
                    : 0;

                return max($retryAfter * 1000, $attempt * 1000);
            }, function ($exception) {
                $status = method_exists($exception, 'response') && $exception->response ? $exception->response->status() : null;

                return $status === null || $status === 429 || $status >= 500;
            }, throw: false);
    }

    /**
     * Parse a provider timestamp into the application timezone.
     */
    protected function date(mixed $value): ?Carbon
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }

        try {
            if (is_numeric($value)) {
                $value = (int) $value;

                // Millisecond epochs (HubSpot) vs second epochs.
                return Carbon::createFromTimestamp($value > 9999999999 ? intdiv($value, 1000) : $value)->setTimezone(config('app.timezone'));
            }

            return Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Strip HTML and collapse whitespace from rich text bodies.
     */
    protected function text(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/<(br|\/p|\/div|\/li)[^>]*>/i', "\n", $value);

        $value = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5);

        $value = trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\n{3,}/", "\n\n", $value)));

        return $value === '' ? null : $value;
    }

    /**
     * A plain id from values that may be scalars or `{id|value: ...}` objects.
     */
    protected function id(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? $value['value'] ?? null;
        }

        return $value === null || $value === '' || $value === 0 ? null : (string) $value;
    }
}
