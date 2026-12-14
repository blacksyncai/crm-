<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Workspace\Repositories\ConnectionRepository;

class Suppression
{
    public function ensureAllowed(string $kind, string $value): void
    {
        $keys = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'native')->where('data->account_type', 'internal')->get()->toBase()->map(fn ($c) => $c->data['account_id'] ?? null)->filter()->push('crm')->unique()->all();
        $value = $kind === 'phone' ? ContactIdentity::phone($value) : ContactIdentity::email($value);
        if ($value && DB::table('workspace_suppressions')->whereIn('account_key', $keys)->where('kind', $kind)->where('value', $value)->exists()) {
            throw ValidationException::withMessages(['contact' => 'This destination is suppressed. Review do not contact preferences before contacting this person.']);
        }
    }
}
