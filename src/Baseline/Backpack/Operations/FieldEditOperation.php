<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 26/04/2020
 * Time: 00:30
 */

namespace Baseline\Backpack\Operations;


use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Helpers\ClassHelper;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Transformers\BaseTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

trait FieldEditOperation {
    use CrudSecurity;

    protected $json_fetch_entry_transformer = null;

    /**
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupFieldEditRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        Route::post($config['route'].'/{'.$routeName.'}/field_update', [
            'as'        => $routeName.'.field_update',
            'uses'      => $controller.'@field_update',
            'operation' => 'field_update',
        ]);
    }
    protected function setupFieldEditDefaults()
    {
        $this->crud->allowAccess('dashboard');

        $this->crud->operation('list', function () {
            $this->crud->scripts[] = 'bl-backpack/js/field_edit.js';
        });
    }

    public function field_update() {
        // Check access
        $this->checkAccessOrFail();
        // validate
        //if($this->)
        // redirect
        ClassHelper::callIfExists($this,'before_field_update',$this->getId());
        try {
            $entry = $this->crud->getCurrentEntry();
            $result = new JsonResponse($this->$relationship());
        } catch (\Exception $e) {
            ClassHelper::callIfExists($this,'after_field_update',$this->getId(),null,false,$e);
            throw $e;
        }
        return ClassHelper::callIfExists($this,'after_field_update',$this->getId(),$result,$this->isSuccessful($result),null)
            ?? $result;
    }
}
