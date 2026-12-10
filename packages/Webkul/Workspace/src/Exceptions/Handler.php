<?php

namespace Webkul\Workspace\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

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

        return parent::render($request, $exception);
    }
}
