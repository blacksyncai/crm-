<?php

namespace Webkul\Workspace\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use Webkul\Workspace\Platform\IntegrationException;

class Handler extends \Webkul\Admin\Exceptions\Handler
{
    public function render($request, Throwable $exception)
    {
        $expired = $exception instanceof TokenMismatchException || ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() === 419);
        if ($expired) {
            $message = trans('workspace::app.common.session-expired');
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'login_url' => route('admin.session.create')], 419);
            }

            return redirect()->guest(route('admin.session.create'))->with('warning', $message);
        }
        if ($exception instanceof AuthenticationException && $request->is(trim(config('app.admin_path'), '/').'/*')) {
            return $request->expectsJson()
                ? response()->json(['message' => trans('workspace::app.common.session-expired'), 'login_url' => route('admin.session.create')], 401)
                : redirect()->guest(route('admin.session.create'));
        }

        if ($exception instanceof HttpExceptionInterface && ($request->expectsJson() || $request->is('workspace-ingest/*'))) {
            $status = $exception->getStatusCode();
            $body = ['message' => $exception->getMessage() ?: Response::$statusTexts[$status] ?? 'Request failed'];
            if ($status === 429) {
                $body['message'] = 'Too many requests. Wait a moment and try again.';
            }
            if ($status === 422) {
                $body['errors'] = (object) [];
            }

            // Keep headers such as Retry-After on rate-limited responses.
            return response()->json($body, $status, $exception->getHeaders());
        }

        // Krayin shows every other status as "500 Internal Server Error" when debug is off; keep the real one.
        if ($exception instanceof HttpExceptionInterface && ! config('app.debug') && in_array($exception->getStatusCode(), [400, 405, 409, 410, 413, 422, 423, 429], true)) {
            $status = $exception->getStatusCode();

            return response()->view('admin::errors.index', [
                'errorCode' => (string) $status,
                'errorMessage' => $status === 429 ? null : (trim((string) $exception->getMessage()) ?: null),
            ], $status, $exception->getHeaders());
        }

        if ($exception instanceof IntegrationException) {
            return $request->expectsJson()
                ? response()->json(['message' => $exception->getMessage()], 422)
                : response()->view('workspace::operations.integration-error', ['message' => $exception->getMessage()], 422);
        }

        return parent::render($request, $exception);
    }
}
