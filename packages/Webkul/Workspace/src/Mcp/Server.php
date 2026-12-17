<?php

namespace Webkul\Workspace\Mcp;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Workspace\Mcp\Tools\Activities;
use Webkul\Workspace\Mcp\Tools\Companies;
use Webkul\Workspace\Mcp\Tools\Contacts;
use Webkul\Workspace\Mcp\Tools\Deals;
use Webkul\Workspace\Mcp\Tools\Insights;
use Webkul\Workspace\Mcp\Tools\Legacy;
use Webkul\Workspace\Mcp\Tools\Services;
use Webkul\Workspace\Mcp\Tools\Views;
use Webkul\Workspace\Mcp\Tools\Workspace;

/**
 * Tool registry and execution: schema validation, grant checks, idempotency,
 * confirmation for guarded actions, audit logging and structured results.
 */
class Server
{
    public const VERSION = '2.0.0';

    public const PROVIDERS = [Legacy::class, Workspace::class, Companies::class, Contacts::class, Deals::class, Activities::class, Views::class, Services::class, Insights::class];

    /** Keys whose values never leave the server or enter the audit log. */
    protected const SECRET = '/pass(word)?|secret|token|api[_-]?key|credential|authorization|refresh|cookie|signature/i';

    /** @var array<string, Tool>|null */
    protected ?array $tools = null;

    /** @return array<string, Tool> */
    public function all(): array
    {
        if ($this->tools === null) {
            $this->tools = [];
            foreach (self::PROVIDERS as $provider) {
                foreach (app($provider)->tools() as $tool) {
                    $this->tools[$tool->name] = $tool;
                }
            }
        }

        return $this->tools;
    }

    /** Tools the signed-in user's role allows, whatever this connection was granted. */
    public function permitted(): array
    {
        return array_filter($this->all(), fn (Tool $tool) => collect($tool->permissions)->every(fn ($key) => bouncer()->hasPermission($key)));
    }

    /** Tools a connection can call right now. */
    public function available(Context $context): array
    {
        return array_filter($this->permitted(), fn (Tool $tool) => $context->allows($tool->access));
    }

    public function list(Context $context): array
    {
        return array_values(array_map(fn (Tool $tool) => $tool->definition(), $this->available($context)));
    }

    public function call(string $name, array $arguments, Context $context): array
    {
        $started = microtime(true);
        $tool = $this->permitted()[$name] ?? null;

        if (! $tool) {
            return $this->error(isset($this->all()[$name]) ? "Your CRM role does not allow {$name}. Ask a workspace admin to adjust your role." : "Unknown tool {$name}. Call tools/list for the available tools.");
        }

        if (! $context->allows($tool->access)) {
            $this->log($tool, $context, $arguments, 'denied', null, 'Connection lacks '.$tool->access.' access.', $started);

            return $this->error(sprintf(
                'This connection was granted %s access, and %s needs %s access. Open BlackSync CRM → Settings → AI Integrations and allow %s for this connection, then retry.',
                implode(' + ', $context->scopes) ?: 'read', $name, $tool->access, $tool->access === 'manage' ? 'full management' : 'changes'
            ));
        }

        $key = $arguments['idempotency_key'] ?? null;
        $confirmToken = $arguments['confirm_token'] ?? null;

        try {
            $input = app(SchemaValidator::class)->validate($tool->schema(), $arguments);
            unset($input['idempotency_key'], $input['confirm_token']);
            $hash = hash('sha256', $name.'|'.json_encode($this->canonical($input)));

            if ($tool->changes() && is_string($key) && $key !== '') {
                $previous = DB::table('workspace_mcp_calls')->where('user_id', $context->user->id)->where('idempotency_key', $key)->first();
                if ($previous) {
                    abort_unless($previous->tool === $name && $previous->request_hash === $hash, 409, 'idempotency_key was already used for a different request. Use a new key for a new change.');
                    if ($previous->status === 'ok') {
                        return $this->result(['replayed' => true, 'note' => 'Already applied by an earlier call with this idempotency_key; nothing changed now.'] + (json_decode($previous->result ?? '[]', true) ?: []));
                    }
                    // A failed or unconfirmed attempt may be retried under the same key.
                    DB::table('workspace_mcp_calls')->where('id', $previous->id)->update(['idempotency_key' => null]);
                }
            }

            if ($tool->confirm) {
                $cacheKey = is_string($confirmToken) ? 'mcp-confirm:'.hash('sha256', $confirmToken) : null;
                $pending = $cacheKey ? Cache::get($cacheKey) : null;
                if ($pending && $pending['user_id'] === $context->user->id && $pending['hash'] === $hash) {
                    Cache::forget($cacheKey);
                    $context->confirmed = true;
                } elseif ($preview = ($tool->confirm)($input, $context)) {
                    $token = Str::random(40);
                    Cache::put('mcp-confirm:'.hash('sha256', $token), ['user_id' => $context->user->id, 'hash' => $hash], now()->addMinutes(15));
                    $this->log($tool, $context, $arguments, 'confirmation_required', $preview, null, $started, null, null);

                    return $this->result([
                        'status' => 'confirmation_required',
                        'message' => ($confirmToken ? 'That confirm_token is invalid, expired or was issued for different arguments. ' : '').'Nothing has changed yet. Show this preview to the user and, only if they agree, call '.$name.' again with the same arguments plus confirm_token.',
                        'preview' => $this->scrub($preview),
                        'confirm_token' => $token,
                        'expires_in_minutes' => 15,
                    ]);
                }
            }

            $run = fn () => ($tool->handler)($input, $context);
            $data = $tool->changes() && ! $tool->openWorld ? DB::transaction($run) : $run();
            $data = $this->scrub(is_array($data) ? $data : ['result' => $data]);

            $id = $this->log($tool, $context, $arguments, 'ok', $tool->changes() ? $data : ['returned' => $this->size($data)], null, $started, $key, $hash);
            if ($tool->changes() && ! array_is_list($data)) {
                $data['audit_id'] = $id;
                if ($context->undo) {
                    $data['undo'] = 'Call undo_ai_change with audit_id '.$id.' to reverse this.';
                }
                DB::table('workspace_mcp_calls')->where('id', $id)->update(['result' => json_encode($data)]);
            }

            return $this->result($data);
        } catch (ValidationException $exception) {
            $message = implode(' ', $exception->validator->errors()->all());
            $this->log($tool, $context, $arguments, 'error', null, $message, $started);

            return $this->error('Invalid input: '.$message);
        } catch (ModelNotFoundException) {
            $this->log($tool, $context, $arguments, 'error', null, 'Record not found or outside access.', $started);

            return $this->error('No such record, or it is outside your access. Search first and use an id from the results.');
        } catch (HttpException $exception) {
            $message = match (true) {
                in_array($exception->getStatusCode(), [401, 403]) && in_array($exception->getMessage(), ['', 'Unauthorized', 'Forbidden', 'This action is unauthorized.', trans('admin::app.errors.unauthorized')]) => 'You do not have access to that record or action.',
                $exception->getStatusCode() === 404 && $exception->getMessage() === '' => 'No such record, or it is outside your access.',
                default => $exception->getMessage() ?: 'The request was refused.',
            };
            $this->log($tool, $context, $arguments, 'error', null, $message, $started);

            return $this->error($message);
        } catch (\Throwable $exception) {
            report($exception);
            $detail = $exception instanceof QueryException ? 'Database error' : class_basename($exception);
            $id = $this->log($tool, $context, $arguments, 'error', null, $detail.': '.Str::limit($exception->getMessage(), 300), $started);

            return $this->error("The CRM could not complete {$name} (reference #{$id}). Nothing was saved. Check the ids and required fields, then retry; if it repeats, the error is logged in Settings → AI Integrations.");
        }
    }

    public function result(array $data): array
    {
        $text = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $result = ['content' => [['type' => 'text', 'text' => $text]]];
        if (! array_is_list($data)) {
            $result['structuredContent'] = $data;
        }

        return $result;
    }

    public function error(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }

    /** Removes anything secret-looking from data leaving the server. */
    public function scrub(mixed $value, int $depth = 0): mixed
    {
        if (! is_array($value) || $depth > 12) {
            return $value;
        }
        foreach ($value as $key => $item) {
            if (is_string($key) && preg_match(self::SECRET, $key) && ! in_array($key, ['confirm_token', 'token_expires_at'], true)) {
                unset($value[$key]);

                continue;
            }
            $value[$key] = $this->scrub($item, $depth + 1);
        }

        return $value;
    }

    protected function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($item) => $this->canonical($item), $value);
    }

    protected function size(array $data): int|string
    {
        foreach (['data', 'results', 'items'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                return count($data[$key]);
            }
        }

        return array_is_list($data) ? count($data) : 'record';
    }

    protected function redact(array $arguments): array
    {
        $clean = [];
        foreach ($arguments as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET, $key) && $key !== 'confirm_token') {
                $clean[$key] = '[redacted]';
            } elseif ($key === 'confirm_token') {
                $clean[$key] = 'present';
            } elseif (is_array($value)) {
                $clean[$key] = count($value) > 50 ? ['items' => count($value)] : $this->redact($value);
            } else {
                $clean[$key] = is_string($value) ? Str::limit($value, 500) : $value;
            }
        }

        return $clean;
    }

    protected function log(Tool $tool, Context $context, array $arguments, string $status, ?array $result, ?string $error, float $started, ?string $key = null, ?string $hash = null): int
    {
        try {
            return DB::table('workspace_mcp_calls')->insertGetId([
                'connection_id' => $context->connectionId,
                'user_id' => $context->user->id,
                'client_name' => Str::limit((string) $context->clientName, 95),
                'tool' => $tool->name,
                'access' => $tool->access,
                'status' => $status,
                'arguments' => json_encode($this->redact($arguments)),
                'result' => $result === null ? null : json_encode($result, JSON_PARTIAL_OUTPUT_ON_ERROR),
                'error' => $error,
                'idempotency_key' => $status === 'ok' && $key !== '' ? $key : null,
                'request_hash' => $hash,
                'undo' => $status === 'ok' && $context->undo ? Crypt::encryptString(json_encode($context->undo)) : null,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return 0;
        }
    }
}
