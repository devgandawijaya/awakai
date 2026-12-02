<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

class OpenApiController extends Controller
{
    /**
     * Dynamically generate OpenAPI 3.0.3 specification from registered API v1 routes.
     * GET /api/v1/openapi.json
     */
    public function spec(): JsonResponse
    {
        $paths = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_starts_with($uri, 'api/v1')) {
                continue;
            }

            $openApiPath = '/' . ltrim(substr($uri, strlen('api/v1')), '/');
            if ($openApiPath === '/') {
                $openApiPath = '/';
            }

            $methods = array_values(array_filter(
                $route->methods(),
                fn (string $m) => !in_array($m, ['HEAD', 'OPTIONS'], true)
            ));

            $middlewares = $route->gatherMiddleware();
            $requiresAuth = in_array('auth:sanctum', $middlewares, true);
            $requiresTenant = in_array('tenant.context', $middlewares, true);

            $segment = explode('/', trim($openApiPath, '/'))[0] ?? 'system';
            $tag = ucfirst($segment ?: 'system');

            foreach ($methods as $method) {
                $lower = strtolower($method);
                $operation = [
                    'tags' => [$tag],
                    'summary' => $route->getActionName(),
                    'security' => $requiresAuth ? [['BearerAuth' => []]] : [],
                    'parameters' => [],
                    'responses' => [
                        '200' => [
                            'description' => 'Standard AwakAi JSON envelope response',
                            'content' => [
                                'application/json' => [
                                    'schema' => ['$ref' => '#/components/schemas/ApiEnvelope'],
                                ],
                            ],
                        ],
                        '401' => ['description' => 'Unauthenticated'],
                        '403' => ['description' => 'Forbidden or invalid tenant context'],
                        '422' => ['description' => 'Validation error'],
                    ],
                ];

                if ($requiresTenant) {
                    $operation['parameters'][] = [
                        'name' => 'X-Company-ID',
                        'in' => 'header',
                        'required' => true,
                        'schema' => ['type' => 'string', 'format' => 'uuid'],
                        'description' => 'Active tenant company UUID',
                    ];
                }

                if (preg_match_all('/\{([^}]+)\}/', $openApiPath, $matches)) {
                    foreach ($matches[1] as $param) {
                        $operation['parameters'][] = [
                            'name' => $param,
                            'in' => 'path',
                            'required' => true,
                            'schema' => ['type' => 'string'],
                        ];
                    }
                }

                $paths[$openApiPath][$lower] = $operation;
            }
        }

        ksort($paths);

        return response()->json([
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'AwakAi Multi-Tenant SaaS API',
                'version' => '1.1.0',
                'description' => 'REST API for AwakAi AI Social Media Automation & Publishing SaaS Platform.',
            ],
            'servers' => [
                ['url' => '/api/v1', 'description' => 'AwakAi API v1 Gateway'],
            ],
            'components' => [
                'securitySchemes' => [
                    'BearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'Sanctum Token',
                    ],
                ],
                'schemas' => [
                    'ApiEnvelope' => [
                        'type' => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean'],
                            'message' => ['type' => 'string'],
                            'data' => ['nullable' => true],
                            'meta' => ['type' => 'object', 'nullable' => true],
                        ],
                    ],
                ],
            ],
            'paths' => $paths,
        ]);
    }

    /**
     * Serve lightweight Swagger UI page backed by /api/v1/openapi.json.
     * GET /docs
     */
    public function ui(): Response
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>AwakAi API Documentation (OpenAPI 3.0)</title>
  <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5/swagger-ui.css" />
</head>
<body style="margin:0;background:#ffffff;">
  <div id="swagger-ui"></div>
  <script src="https://unpkg.com/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
  <script>
    window.onload = () => {
      window.ui = SwaggerUIBundle({
        url: '/api/v1/openapi.json',
        dom_id: '#swagger-ui',
        persistAuthorization: true
      });
    };
  </script>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
