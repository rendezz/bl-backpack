<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 26/04/2020
 * Time: 00:30
 */

namespace Baseline\Backpack\Operations;


use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Helpers\ControllerHelper;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

trait SecretOperation
{
    use CrudSecurity;

    private $secret_attribute = "secret";

    /**
     * @param mixed $secret_attribute
     */
    public function setSecretAttribute($secret_attribute)
    {
        $this->secret_attribute = $secret_attribute;
    }

    /**
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupSecretRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        Route::get($config['route'].'/{'.$routeName.'}/secret', [
            'as'        => $routeName.'.secret',
            'uses'      => $controller.'@secret',
            'operation' => 'secret',
        ]);
    }


    public function secret() {
        // Check access
        $this->checkAccessOrFail();
        // get current entry
        $object = $this->crud->getCurrentEntry();
        if($object) {
            return json_encode(['secret' => $object->{$this->secret_attribute}]);
        }
        abort(404);
    }
}
