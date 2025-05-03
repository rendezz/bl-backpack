<?php


namespace Baseline\Backpack\Build;


use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\View;
use Nwidart\Modules\Facades\Module;

class CreateTool
{

    private static function moduleOrBasePath($path, $module)
    {
        return $module ? module_path($module->getName(), $path) : base_path($path);
    }
    
    public static function moduleOrBaseNamespace($namespace, $module)
    {
        return $module ? ('Modules\\' . $module->getName() . preg_replace("/^App/","",$namespace)) : $namespace;
    }

    public static function createMigration($table, $fields, $ancestors, $module = null)
    {
        if ($module) {
            $module = Module::findOrFail($module);
        }
        $date = Carbon::now()->format("Y_m_d");
        $filename = $date . "_000000_create_" . $table . ($module ? "_for_" . $module->getLowerName() : "") . "_table.php";
        $data = [
            'class' => 'Create' . implode('', array_map(function ($a) {
                    return Str::ucfirst($a);
                }, explode('_', $table))) . 'Table',
            'table' => $table,
            'fields' => $fields,
            'ancestors' => $ancestors
        ];
        $path = self::moduleOrBasePath('database/migrations/' . $filename, $module);
        self::writeViewToFile('migration', $data, $path);
        return $path;
    }

    public static function createModel($table, $model, $fields, $ancestors, $module = null)
    {
        if ($module) {
            $module = Module::findOrFail($module);
        }
        $data = [
            'model' => $model,
            'table' => $table,
            'fields' => $fields,
            'ancestors' => $ancestors,
            'module' => $module,
        ];
        $filename = $model . ".php";
        $path = self::moduleOrBasePath('app/Models/' . $filename, $module);

        self::writeViewToFile('model', $data, $path);
        return $path;
    }

    public static function createTransformer($model, $fields, $name = null, $namespace = 'App\Http\Transformers', $module = null)
    {
        if ($module) {
            $module = Module::findOrFail($module);
        }
        $namespace ??= ($module ? 'Modules\\' . $module . '\\' : '') . 'App\Http\Transformers';
        $name = $name ?? $model . 'Transformer';
        $data = [
            'model' => $model,
            'fields' => $fields ?? [],
            'class' => $name,
            'namespace' => $namespace
        ];
        $filename = "$name.php";
        $basepath = preg_replace('/(^|\\\\)App\\\\/', '$1app\\', preg_replace('/\\\\/', '/', $namespace));
        $path = base_path($basepath . '/' . $filename);

        self::writeViewToFile('transformer', $data, $path);
        return $path;
    }

    public static function createController(
        $model,
        $basename,
        $name_singular,
        $name_plural,
        $operations,
        $fields,
        $ancestors,
        $route_parent,
        $baseroute,
        $module = null,
    )
    {
        if ($module) {
            $module = Module::findOrFail($module);
        }
        $data = [
            'model' => $model,
            'basename' => $basename,
            'name_singular' => $name_singular,
            'name_plural' => $name_plural,
            'operations' => $operations,
            'fields' => $fields,
            'ancestors' => $ancestors,
            'route_parent' => $route_parent,
            'baseroute' => $baseroute,
            'module' => $module,
        ];
        $filename = $model . "Controller.php";
        $path = self::moduleOrBasePath('app/Http/Controllers/Admin/' . $filename, $module);

        self::writeViewToFile('controller', $data, $path);
        return $path;
    }

    public static function createRequest($model, $fields, $ancestors, $table, $route_parent, $module)
    {
        if ($module) {
            $module = Module::findOrFail($module);
        }
        $filename = $model . "Request.php";
        $data = [
            'model' => $model,
            'fields' => $fields,
            'ancestors' => $ancestors,
            'table' => $table,
            'route_parent' => $route_parent,
            'module' => $module,
        ];
        $path = self::moduleOrBasePath('app/Http/Requests/Admin/' . $filename,$module);
        self::writeViewToFile('request', $data, $path);
        return $path;
    }

    private static function writeViewToFile($view, $data, $file_path)
    {
        $data['tenant'] = config('tenant');
        View::addLocation(__DIR__ . '/../../../../Templates/views');
        View::addNamespace('bl-backpack', __DIR__ . '/../../../../Templates/views');
        $php = view('bl-backpack::' . $view, $data);
        if (!file_exists(dirname($file_path))) {
            mkdir(dirname($file_path), 0755, true);
        }
        file_put_contents($file_path, $php);
    }
}
