<?php

namespace Baseline\Backpack\Controller;

use Baseline\Backpack\ApiSpec\ApiSpecBuilder;
use Baseline\Backpack\Helpers\ControllerHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * Minimal MCP server (streamable HTTP, JSON responses only) exposing the JSON:API routes as tools.
 * A tool call is dispatched as an internal JSON:API request carrying the caller's bearer token, so
 * authentication, abilities, tenant scoping and validation are exactly those of the HTTP API.
 */
class McpController extends Controller
{
    private const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public function handle(Request $request)
    {
        if (!$request->isMethod('post')) {
            return response('', 405, ['Allow' => 'POST']);
        }
        if (!backpack_auth()->check()) {
            return response()->json(['error' => 'unauthorized'], 401, ['WWW-Authenticate' => OAuthController::challenge()]);
        }
        $payload = $request->json()->all();
        if (!$payload) {
            return $this->rpcError(null, -32700, 'Parse error');
        }
        $batch = array_is_list($payload);
        $responses = [];
        foreach ($batch ? $payload : [$payload] as $message) {
            $response = $this->dispatch($request, is_array($message) ? $message : []);
            if ($response !== null) {
                $responses[] = $response;
            }
        }
        if (!$responses) {
            return response('', 202);
        }

        return response()->json($batch ? $responses : $responses[0]);
    }

    private function dispatch(Request $request, array $message): ?array
    {
        $id = $message['id'] ?? null;
        $method = $message['method'] ?? null;
        if (!is_string($method)) {
            return $id === null ? null : $this->rpcErrorBody($id, -32600, 'Invalid request');
        }
        // notifications carry no id and get no response
        if ($id === null) {
            return null;
        }
        $params = (array)($message['params'] ?? []);

        return match ($method) {
            'initialize' => $this->result($id, array_filter([
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::PROTOCOL_VERSIONS, true)
                    ? $params['protocolVersion'] : self::PROTOCOL_VERSIONS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => (string)config('bl-backpack.api.name'), 'version' => (string)config('bl-backpack.api.version')],
                'instructions' => ApiSpecBuilder::globalDocumentation(),
            ], fn($value) => $value !== null)),
            'ping' => $this->result($id, new \stdClass()),
            'tools/list' => $this->result($id, ['tools' => array_values(array_map(fn($t) => $t['definition'], $this->tools()))]),
            'tools/call' => $this->callTool($request, $id, $params),
            default => $this->rpcErrorBody($id, -32601, 'Method not found'),
        };
    }

    private function callTool(Request $request, $id, array $params): array
    {
        $tool = $this->tools()[$params['name'] ?? ''] ?? null;
        if (!$tool) {
            return $this->rpcErrorBody($id, -32602, 'Unknown tool');
        }
        $arguments = (array)($params['arguments'] ?? []);
        $route = $tool['route'];
        $uri = $route->uri();
        foreach ($tool['parameters'] as $parameter) {
            $value = $arguments['params'][$parameter] ?? null;
            if (!is_scalar($value) || $value === '') {
                return $this->result($id, $this->toolText("Missing path parameter '$parameter'", true));
            }
            $uri = preg_replace('/\{' . preg_quote($parameter, '/') . '\??\}/', rawurlencode((string)$value), $uri);
        }
        $method = $tool['method'];
        $query = is_array($arguments['query'] ?? null) ? $arguments['query'] : [];
        $body = in_array($method, ['POST', 'PATCH'], true) && isset($arguments['body']) ? json_encode($arguments['body']) : null;

        $server = [
            'HTTP_ACCEPT' => 'application/vnd.api+json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $request->bearerToken(),
        ];
        if ($body !== null) {
            $server['CONTENT_TYPE'] = 'application/vnd.api+json';
        }
        // scheme and host from the app url, so the self links and pagination of the result are not built from localhost
        $root = $this->appRoot($request);
        $sub = Request::create($root . '/' . ltrim($uri, '/') . ($query ? '?' . http_build_query($query) : ''), $method, [], [], [], $server, $body);

        $response = $this->dispatchInternally($sub);
        $text = $response->getContent();

        return $this->result($id, $this->toolText($text === '' ? 'HTTP ' . $response->getStatusCode() : $text, $response->getStatusCode() >= 400));
    }

    private function dispatchInternally(Request $sub)
    {
        $app = app();
        $original = $app->make('request');
        try {
            return $app->handle($sub);
        } finally {
            $app->instance('request', $original);
            Facade::clearResolvedInstance('request');
        }
    }

    /**
     * Scheme and host (with port) of config('app.url'), the request's own when the app url has none.
     * The path is left out: the sub-request is routed from the root.
     */
    private function appRoot(Request $request): string
    {
        $parts = parse_url((string)config('app.url'));
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return $request->getSchemeAndHttpHost();
        }
        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * Whether an api route is published as an MCP tool: its controller opts in with 'mcp_tools',
     * and 'readonly' drops the write routes.
     */
    public static function publishesTool(Route $route): bool
    {
        $name = $route->getName();
        if (!$name || !str_starts_with($name, 'bl-backpack.api.') || !$route->getAction('api_operation')
            || str_starts_with($route->getActionName(), ApiAuthController::class)) {
            return false;
        }
        $controller = $route->getAction('api_controller');
        if (!$controller || !ControllerHelper::hasMcpTools($controller)) {
            return false;
        }
        return !(ControllerHelper::isMcpToolsReadonly($controller)
            && in_array($route->getAction('api_name'), ControllerHelper::JSON_API_WRITE_ROUTES, true));
    }

    /** @return array<string, array{definition: array, route: Route, method: string, parameters: array}> */
    private function tools(): array
    {
        $tools = [];
        foreach (RouteFacade::getRoutes() as $route) {
            if (!self::publishesTool($route)) {
                continue;
            }
            $name = $route->getName();
            $toolName = preg_replace('/[^A-Za-z0-9_-]/', '_', substr($name, strlen('bl-backpack.api.')));
            $method = array_values(array_diff($route->methods(), ['HEAD', 'PUT']) ?: ['PUT'])[0];
            $parameters = $route->parameterNames();
            $description = $route->getAction('api_documentation')
                ?: strtoupper($method) . ' /' . $route->uri() . ' (JSON:API ' . $route->getAction('api_operation') . ')';
            $properties = [
                'query' => ['type' => 'object', 'description' => 'JSON:API query parameters, e.g. {"filter":{"name":"x"},"include":"author","page":{"number":1}}'],
            ];
            if ($parameters) {
                $properties['params'] = [
                    'type' => 'object',
                    'description' => 'Path parameters',
                    'properties' => array_fill_keys($parameters, ['type' => 'string']),
                    'required' => $parameters,
                ];
            }
            if (in_array($method, ['POST', 'PATCH'], true)) {
                $properties['body'] = ['type' => 'object', 'description' => 'JSON:API document, e.g. {"data":{"type":"...","attributes":{}}}'];
            }
            $tools[$toolName] = [
                'route' => $route,
                'method' => $method,
                'parameters' => $parameters,
                'definition' => [
                    'name' => $toolName,
                    'description' => (string)$description,
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => $properties,
                        'required' => $parameters ? ['params'] : [],
                    ],
                ],
            ];
        }
        ksort($tools);

        return $tools;
    }

    private function toolText(string $text, bool $isError): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }

    private function result($id, $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    private function rpcErrorBody($id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    private function rpcError($id, int $code, string $message): JsonResponse
    {
        return response()->json($this->rpcErrorBody($id, $code, $message), 400);
    }
}
