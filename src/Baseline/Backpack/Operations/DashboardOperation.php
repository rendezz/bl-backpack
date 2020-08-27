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
use Illuminate\Support\Facades\Route;

trait DashboardOperation
{
    use CrudSecurity;

    protected function setupDashboardRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        Route::get($config['route'].'/{'.$routeName.'}/dashboard', [
            'as'        => $routeName.'.dashboard',
            'uses'      => $controller.'@dashboard',
            'operation' => 'dashboard',
        ]);
        Route::get($config['route'].'/{'.$routeName.'}/show', [
            'as'        => $routeName.'.redirect_to_dashboard',
            'uses'      => $controller.'@redirect_to_dashboard',
            'operation' => 'redirect_to_dashboard',
        ]);
    }

    protected function setupDashboardDefaults()
    {
        $this->crud->allowAccess('dashboard');

        $this->crud->operation('list', function () {
            $this->crud->addButton('line', 'dashboard', 'view', 'crud::buttons.dashboard', 'beginning');
        });
    }

    public function redirect_to_dashboard() {
        return redirect(preg_replace('%/show$%','dashboard',request()->path())."/dashboard");
    }

    public function setupDashboardOperation() {
        $this->checkAccessOrFail();
        // Setup the nav menu
        $this->setNavMenu();
        $this->crud->setHeading($this->crud->getCurrentEntry()->name);
        $this->crud->setSubHeading($this->subheading ?? 'Dashboard');
        $this->data['breadcrumbs'] = $this->getBreadcrumbs();
        $this->data['entry'] = $this->crud->getCurrentEntry();
        $this->data['crud'] = $this->crud;
    }

}
