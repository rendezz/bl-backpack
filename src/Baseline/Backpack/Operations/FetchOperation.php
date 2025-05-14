<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 26/04/2020
 * Time: 00:30
 */

namespace Baseline\Backpack\Operations;


use App\Helpers\Networking;
use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Helpers\BugFixHelper;
use Baseline\Backpack\Helpers\ClassHelper;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Model\Traits\TenantedVersionableTrait;
use Baseline\Backpack\Transformers\BaseTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

trait FetchOperation
{
    use CrudSecurity;
    use \Backpack\Pro\Http\Controllers\Operations\FetchOperation {
        fetch as backpackFetch;
    }

    protected function setupFetchOperationRoutes($segment, $routeName, $controller)
    {
        // get all method names on the current model that start with "fetch" (ex: fetchCategory)
        // if a method that looks like that is present, it means we need to add the routes that fetch that entity
        preg_match_all('/(?<=^|;)fetch([^;]+?)(;|$)/', implode(';', get_class_methods($this)), $matches);

        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        if (count($matches[1])) {
            foreach ($matches[1] as $methodName) {
                Route::post($config['route'] . '/fetch/' . Str::kebab($methodName), [
                    'as' => $routeName . '.fetch' . Str::studly($methodName),
                    'uses' => $controller . '@fetch' . $methodName,
                    'operation' => 'FetchOperation',
                ]);
            }
        }
    }

    private function fetch($args)
    {
        // we introduce this method because the base fetch method is "HORRIBLY" data leaky.  It returns the entire model contents to the browser, which is a terrible, hidden
        // exposure of data, it literally makes my skin crawl.
        // we need to return emptiness by default and only what is requested by the "secure" code of the fetch<name> method
        $fetch_attributes = $args['fetch_attributes'] ?? [];
        // add "id" if its missing
        if (!in_array('id', $fetch_attributes)) {
            $fetch_attributes[] = 'id';
        }
        $results = $this->backpackFetch($args);
        return $results->map(function ($entry) use ($fetch_attributes) {
            $keyed_attributes = [];
            $other_attributes = [];
            foreach($fetch_attributes as $attrIndex => $attrValue) {
                if(is_int($attrIndex)) {
                    // this is an indexed item, just take the value
                    $keyed_attributes[] = $attrValue;
                } else {
                    if(is_callable($attrValue)) {
                        $entry->{$attrIndex} = $attrValue($entry);
                    } else {
                        $entry->{$attrIndex} = $attrValue;
                    }
                    $keyed_attributes[] = $attrIndex;
                }
            }
            $new_entry = $entry->only($keyed_attributes);
            return $new_entry;
        })->toArray();
    }

    protected function getPendingFormValue($field_name): mixed
    {
        return collect(request()->input('form'))->filter(fn($value) => $value['name'] === $field_name)->first()['value'] ?? request()->input($field_name) ?? null;
    }
}
