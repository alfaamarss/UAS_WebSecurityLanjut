<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves interactive Swagger UI and OpenAPI 3.0 specification.
 * Automatically disabled in production unless SWAGGER_ENABLED=true
 * to follow Minimize Attack Surface principle.
 */
class SwaggerController extends Controller
{
    public function ui(): View
    {
        $this->ensureEnabled();

        return view('swagger');
    }

    public function spec(): Response
    {
        $this->ensureEnabled();

        $path = resource_path('openapi/openapi.json');
        if (! is_file($path)) {
            throw new NotFoundHttpException('OpenAPI specification not found.');
        }

        return response((string) file_get_contents($path), 200, [
            'Content-Type' => 'application/json',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function ensureEnabled(): void
    {
        $enabled = filter_var(
            config('app.swagger_enabled', env('SWAGGER_ENABLED', ! app()->isProduction())),
            FILTER_VALIDATE_BOOLEAN,
        );

        if (! $enabled) {
            throw new NotFoundHttpException('API documentation is disabled.');
        }
    }
}
