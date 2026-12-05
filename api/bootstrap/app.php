<?php

use App\Exceptions\Identity\VerificationDraftConflict;
use App\Http\Middleware\IdentityVerificationHttpContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use App\Exceptions\Identity\InvalidVerificationDocument;

return Application::configure(basePath: dirname(__DIR__))->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->prepend(IdentityVerificationHttpContract::class);
    })->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'code',
            'access_token',
            'refresh_token',
            'national_id',
            'national_id_ciphertext',
            'birth_date',
            'mobile',
            'submitted_mobile',
            'document'
        ]);


        $exceptions->dontReport([
            VerificationDraftConflict::class,
            InvalidVerificationDocument::class,
        ]);

        $exceptions->shouldRenderJsonWhen(
            function (Request $request, Throwable $exception): bool {
                return IdentityVerificationHttpContract::appliesTo($request) || $request->expectsJson();
            },
        );

        $exceptions->render(
            function (VerificationDraftConflict $exception, Request $request) {
                if (! IdentityVerificationHttpContract::appliesTo($request)) {
                    return null;
                }

                return response()->json([
                    'message' => $exception->getMessage(),
                ], 409);
            },
        );

        $exceptions->render(
            function (InvalidVerificationDocument $exception, Request $request) {
                if (! IdentityVerificationHttpContract::appliesTo($request)) {
                    return null;
                }

                return response()->json([
                    'message' => 'The uploaded document is invalid.',
                    'errors' => [
                        'document' => [
                            'The document image is invalid or exceeds the allowed limits.',
                        ],
                    ],
                ], 422);
            },
        );

        $exceptions->report(function (Throwable $exception) {
            if (! app()->bound('request') || ! app('request') instanceof Request || ! IdentityVerificationHttpContract::appliesTo(app('request'))) {
                return null;
            }

            Log::error('Identity verification request failed.', [
                'exception_type' => $exception::class,
            ]);

            return false;
        });

        $exceptions->respond(
            function (Response $response, Throwable $exception, Request $request): Response {
                if (! IdentityVerificationHttpContract::appliesTo($request)) {
                    return $response;
                }

                $status = $response->getStatusCode();

                if ($response instanceof JsonResponse && $status >= 400 && ! in_array($status, [409, 422], true)) {
                    $message = match ($status) {
                        401 => 'Unauthenticated.',
                        403 => 'Forbidden.',
                        404 => 'Resource not found.',
                        405 => 'Method not allowed.',
                        415 => 'Unsupported media type.',
                        419 => 'CSRF token mismatch.',
                        429 => 'Too many requests.',
                        413 => 'Request payload is too large.',
                        default => $status >= 500
                            ? 'An internal server error occurred.'
                            : 'Unable to process the request.',
                    };

                    $response->setData([
                        'message' => $message,
                    ]);
                }

                $response->headers->set(
                    'Cache-Control',
                    'private, no-store'
                );

                return $response;
            },
        );
    })
    ->create();
