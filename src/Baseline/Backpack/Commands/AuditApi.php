<?php

namespace Baseline\Backpack\Commands;

use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\JsonApi\ApiAttributes;
use Illuminate\Console\Command;

class AuditApi extends Command
{
    protected $signature = 'bl-backpack:api_audit
                            {--strict : Also fail when a controller has not declared what it exposes}';

    protected $description = 'Lists what every controller exposes through the api, fails if any exposes hidden or sensitive attributes';

    public function handle()
    {
        $rows = [];
        $unsafe = false;
        $undeclared = false;
        foreach (ControllerHelper::getControllerConfigs() as $basename => $config) {
            if ($config['baseroute'] == config('tenant.global_baseroute', 'global') && !config('bl-backpack.api.include_global', false)) {
                continue;
            }
            $class = $config['controller']['class'];
            // apiAttributes() must not depend on the request, so there is no need to set the controller up
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            if (!method_exists($controller, 'jsonApiAttributes')) {
                continue;
            }
            $call = fn(string $method, ...$args) => (new \ReflectionMethod($controller, $method))->invoke($controller, ...$args);
            $attributes = $call('jsonApiAttributes');
            if ($attributes === null) {
                if ($call('jsonApiTransformer')) {
                    $rows[] = [$basename, 'TRANSFORMER', '(not audited, see the transformer)'];
                } else {
                    $undeclared = true;
                    $rows[] = [$basename, 'BLOCKED', 'no apiAttributes() declared', ''];
                }
                continue;
            }
            $model = new ($config['model']);
            $bad = $call('jsonApiUnsafeAttributes', $model);
            $unsafe = $unsafe || $bad;
            $rows[] = [
                $basename,
                $bad ? 'UNSAFE' : 'OK',
                implode(', ', ApiAttributes::names($attributes)) . ($bad ? ' [sensitive: ' . implode(', ', $bad) . ']' : ''),
            ];
        }
        $this->table(['Controller', 'Status', 'Exposed'], $rows);
        if (!config('bl-backpack.api.enabled')) {
            $this->warn('The api is currently disabled (bl-backpack.api.enabled), this is what it would expose');
        }
        if ($unsafe) {
            $this->error('Some controllers expose hidden or sensitive attributes');
        }
        if ($undeclared) {
            $this->warn('BLOCKED controllers answer every api request with a 403 until they declare apiAttributes()');
        }
        return $unsafe || ($undeclared && $this->option('strict')) ? self::FAILURE : self::SUCCESS;
    }
}
