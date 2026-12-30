<?php

use App\Http\Middleware\AuthorizeModule;
use App\Http\Middleware\PreventCaching;
use App\Http\Middleware\RejectUnreadableText;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->api(prepend: [PreventCaching::class, RejectUnreadableText::class]);
        $middleware->alias(['module' => AuthorizeModule::class]);

        // API only: answer 401 instead of redirecting to a login page that does not exist.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Errors have one shape: {success: false, message, errors?}.
        $exceptions->respond(function (Response $response, Throwable $e) {
            if ($response instanceof JsonResponse && $response->getStatusCode() >= 400) {
                $body = $response->getData(true);

                // The default text names the model class.
                if ($e->getPrevious() instanceof ModelNotFoundException) {
                    $body['message'] = 'Not found.';
                }
                $response->setData(['success' => false] + $body);
            }

            return $response;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );
    })
    ->create();
