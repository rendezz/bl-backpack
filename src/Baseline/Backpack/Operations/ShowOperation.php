<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 26/04/2020
 * Time: 00:30
 */

namespace Baseline\Backpack\Operations;

use Baseline\Backpack\Controller\BaselineCoreController;
use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Controller\JsonApiSupport;
use Baseline\Backpack\Helpers\ClassHelper;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Helpers\LogHelper;
use Illuminate\Support\Facades\Route;

trait ShowOperation
{
    use CrudSecurity;
    use BaselineCoreController;
    use JsonApiSupport;

    use \Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation {
        show as backpackShow;
    }

    /**
     * We need to override this method because it uses {id} as a parameter name, this doesn't work for nested parameters
     * Check this everytime for updated methods
     *
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupShowRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        Route::get($config['route'].'/{'.$routeName.'}/show', [
            'as'        => $routeName.'.show',
            'uses'      => $controller.'@show',
            'operation' => 'show',
        ]);
        // JSON:API style fetch of a single resource, GET {route}/{id}
        // we are leaving this here for the moment, but we may move it to list, since we don't really use show and it could impact the UI,
        // but we need to be able to fetch a single resource for the API
        ControllerHelper::setupApiRoute('get', $routeName, $controller, 'show', '/{' . $routeName . '}', 'show', 'show',
            [$routeName => '^(?!create$|json_fetch$)[^/]+$']);

    }

    public function show($id) {
        // Check access
        $this->checkAccessOrFail();
        if ($this->isJsonApi()) {
            return $this->jsonApiEntryResponse($this->crud->getCurrentEntry());
        }
        // Stop the ui from printing "Back to list"
        $this->crud->denyAccess('list');
        // Set the heading
        if(!$this->crud->getHeading()) $this->crud->setHeading($this->crud->getCurrentEntry()->name);
        // Set the subheading
        if(!$this->crud->getSubHeading()) $this->crud->setSubHeading($this->subheading ?? 'Edit');
        // Set the breadcrumbs
        $this->data['breadcrumbs'] = $this->getBreadcrumbs();
        // Run the backpack
        ClassHelper::callIfExists($this, 'before_show');
        try {
            $result = $this->backpackShow($id);
        } catch (\Exception $e) {
            ClassHelper::callIfExists($this, 'after_show', $this->getId(), null, false, $e);
            throw $e;
        }
        return ClassHelper::callIfExists($this, 'after_show', $this->getId(), $result, true, null)
            ?? $result;

    }
}
