<?php

namespace App\Core\Exceptions;

use App\Core\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->renderable(function (ValidationException $e, $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return ApiResponse::error(
                    message: 'The given data was invalid.',
                    errors: $e->errors(),
                    statusCode: 422,
                    errorCode: 'ERR_VALIDATION_FAILED'
                );
            }
        });

        $this->renderable(function (AuthenticationException $e, $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return ApiResponse::error(
                    message: 'Unauthenticated or session expired.',
                    statusCode: 401,
                    errorCode: 'ERR_UNAUTHENTICATED'
                );
            }
        });

        $this->renderable(function (AuthorizationException $e, $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return ApiResponse::error(
                    message: $e->getMessage() ?: 'Forbidden: insufficient permissions for this resource.',
                    statusCode: 403,
                    errorCode: 'ERR_FORBIDDEN'
                );
            }
        });

        $this->renderable(function (NotFoundHttpException $e, $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return ApiResponse::error(
                    message: 'Requested resource not found.',
                    statusCode: 404,
                    errorCode: 'ERR_NOT_FOUND'
                );
            }
        });

        $this->renderable(function (HttpException $e, $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                return ApiResponse::error(
                    message: $e->getMessage() ?: 'An HTTP error occurred.',
                    statusCode: $e->getStatusCode(),
                    errorCode: 'ERR_HTTP_' . $e->getStatusCode()
                );
            }
        });

        $this->renderable(function (Throwable $e, $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                $status = 500;
                $message = config('app.debug') ? $e->getMessage() : 'Internal server error occurred.';
                return ApiResponse::error(
                    message: $message,
                    statusCode: $status,
                    errorCode: 'ERR_INTERNAL_SERVER'
                );
            }
        });
    }
}
