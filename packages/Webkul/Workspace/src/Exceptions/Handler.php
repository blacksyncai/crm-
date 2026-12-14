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
            return response()->json(['message' => $exception->getMessage() ?: Response::$statusTexts[$exception->getStatusCode()] ?? 'Request failed'], $exception->getStatusCode());
        }

        if ($exception instanceof IntegrationException) {
            return $request->expectsJson()
                ? response()->json(['message' => $exception->getMessage()], 422)
                : response()->view('workspace::operations.integration-error', ['message' => $exception->getMessage()], 422);
        }

        return parent::render($request, $exception);
    }
}
