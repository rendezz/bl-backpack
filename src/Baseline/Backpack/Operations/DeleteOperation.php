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

trait DeleteOperation
{
    use CrudSecurity;

    use \Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation {
        destroy as backpackDestroy;
    }

    /**
     * We need to override this method because it uses {id} as a parameter name, this doesn't work for nested parameters
     * Check this everytime for updated methods
     *
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupDeleteRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        Route::delete($config['route'].'/{'.$routeName.'}', [
            'as'        => $routeName.'.destroy',
            'uses'      => $controller.'@destroy',
            'operation' => 'delete',
        ]);
    }

    public function destroy($id) {
        // Check access
        $this->checkAccessOrFail();
        // Remember, the $id passed in here is wrong for nested routes, so we replace it
        $id = $this->crud->getCurrentEntryId();
        // we don't need to further check to match $id, because there is only one from the route
        // Run the backpack update
        $result = $this->backpackDestroy($id);
        return $result;
    }

}
