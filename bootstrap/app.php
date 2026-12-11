<?php

use App\Http\Middleware\CheckRole;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api/v1', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => CheckRole::class,
        ]);

        // Adresses des proxys de confiance : config/trustedproxy.php (variable TRUSTED_PROXIES).
        // L'en-tête X-Forwarded-Prefix n'est pas accepté : l'application n'en a pas besoin.
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $exception): bool => $request->is('api/*')
                || $request->expectsJson(),
        );

        // Erreurs 404, 405, 429 et 500 de l'API en français, au format {"message": "..."}.
        // Les autres erreurs (401, 403, 409, 422...) gardent leur message.
        // Une erreur 500 imprévue garde ses détails quand APP_DEBUG=true, pour le développement.
        $exceptions->render(function (Throwable $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            $serverErrorMessage = 'Erreur interne du serveur. Réessayez plus tard.';

            if ($exception instanceof HttpExceptionInterface) {
                $retryAfterSeconds = max(1, (int) ($exception->getHeaders()['Retry-After'] ?? 60));
                $message = match ($exception->getStatusCode()) {
                    404 => 'Ressource introuvable.',
                    405 => 'Méthode non autorisée pour cette adresse.',
                    429 => 'Trop de tentatives. Réessayez dans '.$retryAfterSeconds.' '.($retryAfterSeconds > 1 ? 'secondes' : 'seconde').'.',
                    500 => $serverErrorMessage,
                    default => null,
                };

                return $message === null
                    ? null
                    : response()->json(['message' => $message], $exception->getStatusCode(), $exception->getHeaders());
            }

            if (
                $exception instanceof AuthenticationException
                || $exception instanceof ValidationException
                || $exception instanceof HttpResponseException
                || config('app.debug')
            ) {
                return null;
            }

            return response()->json(['message' => $serverErrorMessage], 500);
        });
    })->create();
