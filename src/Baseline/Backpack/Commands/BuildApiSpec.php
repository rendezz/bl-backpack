<?php

namespace Baseline\Backpack\Commands;

use Baseline\Backpack\ApiSpec\ApiSpecBuilder;
use Baseline\Backpack\ApiSpec\OpenApiRenderer;
use Baseline\Backpack\ApiSpec\PostmanRenderer;
use Illuminate\Console\Command;

class BuildApiSpec extends Command
{
    protected $signature = 'bl-backpack:api_spec
                            {--output-dir= : Directory for the files, defaults to public/bl-backpack/api}
                            {--base-url= : Server url of the spec and the base url variable in the environment, defaults to app.url}
                            {--name= : The name of the api, defaults to bl-backpack.api.name}
                            {--variable-prefix= : Prefix of the variables in the postman collection and environment, defaults to bl_backpack_}
                            {--only= : Comma separated formats to write: openapi, postman (default: both)}';

    protected $aliases = ['bl-backpack:postman'];

    protected $description = 'Builds the api spec: an OpenAPI document and a Postman collection and environment of the bl-backpack.api routes which are not blocked';

    public function handle()
    {
        if (!config('bl-backpack.api.enabled')) {
            $this->error('The api is disabled, set bl-backpack.api.enabled to true first');
            return self::FAILURE;
        }
        $formats = array_filter(array_map('trim', explode(',', $this->option('only') ?: 'openapi,postman')));
        if ($invalid = array_diff($formats, ['openapi', 'postman'])) {
            $this->error('Unknown format(s): ' . implode(', ', $invalid) . ' (use openapi, postman)');
            return self::FAILURE;
        }

        $variablePrefix = $this->option('variable-prefix') ?: ApiSpecBuilder::VARIABLE_PREFIX;
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $variablePrefix)) {
            $this->error("Invalid variable prefix '$variablePrefix', use letters, digits and underscores (not starting with a digit)");
            return self::FAILURE;
        }

        $spec = (new ApiSpecBuilder($variablePrefix))->build();
        foreach ($spec['blocked'] as $route) {
            $this->line("<comment>Skipping $route, the api refuses it (a secret without \$crud_config['json_api_allow_sensitive'])</comment>", null, 'v');
        }
        foreach ($spec['warnings'] as $warning) {
            $this->warn($warning);
        }
        if (!$spec['auth'] && !$spec['resources']) {
            $this->error('No usable ' . ApiSpecBuilder::PREFIX . '* routes were found, register api attributes in the controllers first');
            return self::FAILURE;
        }

        $name = $this->option('name') ?: config('bl-backpack.api.name', 'bl-backpack API');
        $baseUrl = rtrim($this->option('base-url') ?: config('app.url'), '/');
        $dir = rtrim($this->option('output-dir') ?: public_path('bl-backpack/api'), '/');
        @mkdir($dir, 0775, true);
        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        $write = function (string $file, array $document) use ($dir, $flags) {
            file_put_contents("$dir/$file", json_encode($document, $flags));
            $this->info("Written $dir/$file");
        };

        if (in_array('openapi', $formats)) {
            $write('openapi.json', (new OpenApiRenderer())->render($spec, $name, $baseUrl, (string)config('bl-backpack.api.version', '1.0.0')));
        }
        if (in_array('postman', $formats)) {
            $postman = new PostmanRenderer($spec['variable_prefix']);
            $write('bl-backpack.postman_collection.json', $postman->collection($spec, $name));
            $write('bl-backpack.postman_environment.json', $postman->environment($name, $baseUrl, !empty($spec['oauth'])));
        }
        $this->line('<info>Auth</info>: ' . implode(', ', array_column($spec['auth'], 'name')));
        foreach ($spec['resources'] as $basename => $resource) {
            $endpoints = array_map(
                fn($endpoint) => $endpoint['name'] . ($endpoint['mcp'] ? ' (jsonapi/mcp)' : ' (jsonapi)'),
                $resource['endpoints']
            );
            $this->line("<info>$basename</info>: " . implode(', ', $endpoints));
        }
        return self::SUCCESS;
    }
}
