<?php

namespace Baseline\Backpack\Commands;

use Baseline\Backpack\ApiSpec\ApiSpecBuilder;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Helpers\JsonApi\ApiAttributesHelper;
use Illuminate\Console\Command;

class AuditApi extends Command
{
    protected $signature = 'bl-backpack:api_audit {controller? : Only audit the controller with this basename}';

    protected $description = 'Lists what every operation exposes through the api, fails if any exposes hidden or sensitive attributes';

    public function handle()
    {
        $rows = [];
        $unsafe = false;
        $builder = new ApiSpecBuilder();
        $only = $this->argument('controller');
        $configs = ControllerHelper::getControllerConfigs();
        if ($only !== null && !isset($configs[$only])) {
            $this->error("No controller with basename '$only'");
            return self::FAILURE;
        }
        foreach ($configs as $basename => $config) {
            if ($only !== null && (string)$basename !== $only) {
                continue;
            }
            if ($config['baseroute'] == config('tenant.global_baseroute', 'global') && !config('bl-backpack.api.include_global', false)) {
                continue;
            }
            $class = $config['controller']['class'];
            if (!ControllerHelper::hasJsonApiRoutes($class)) {
                continue;
            }
            // the registrations live in setup{Operation}Defaults(), which the builder runs on a controller built without its constructor
            $controller = $builder->withDefaults((new \ReflectionClass($class))->newInstanceWithoutConstructor());
            if (!method_exists($controller, 'jsonApiOperations')) {
                continue;
            }
            $call = fn(string $method, ...$args) => (new \ReflectionMethod($controller, $method))->invoke($controller, ...$args);
            $allowed = $controller::jsonApiSensitiveAllowlist();
            $readonly = ControllerHelper::isJsonApiReadonly($class);
            foreach ($call('jsonApiOperations') as $operation) {
                // a readonly controller publishes no write routes, so its write operations are not exposed
                if ($readonly && in_array($operation, ControllerHelper::JSON_API_WRITE_OPERATIONS, true)) {
                    continue;
                }
                $attributes = $call('jsonApiAttributes', $operation);
                $bad = ApiAttributesHelper::unsafe($attributes, new ($config['model']), $allowed);
                $unsafe = $unsafe || $bad;
                $rows[] = [
                    $basename,
                    $operation,
                    $bad ? 'UNSAFE' : 'OK',
                    implode(', ', ApiAttributesHelper::names($attributes)) . ($bad ? ' [sensitive: ' . implode(', ', $bad) . ']' : ''),
                ];
            }
        }
        $this->table(['Controller', 'Operation', 'Status', 'Exposed'], $rows);
        if (!config('bl-backpack.api.enabled')) {
            $this->warn('The api is currently disabled (bl-backpack.api.enabled), this is what it would expose');
        }
        if ($unsafe) {
            $this->error('Some operations expose hidden or sensitive attributes');
        }
        return $unsafe ? self::FAILURE : self::SUCCESS;
    }
}
