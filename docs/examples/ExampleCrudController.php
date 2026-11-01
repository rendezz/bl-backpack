<?php

namespace App\Http\Controllers\Admin;

use Backpack\CRUD\app\Http\Controllers\CrudController;
use Baseline\Backpack\Controller\BaselineCoreController;
use Baseline\Backpack\Helpers\FilterHelper;
use Baseline\Backpack\Operations\CreateOperation;
use Baseline\Backpack\Operations\DeleteOperation;
use Baseline\Backpack\Operations\ListOperation;
use Baseline\Backpack\Operations\ShowOperation;
use Baseline\Backpack\Operations\ShowApiOperation;
use Baseline\Backpack\Operations\UpdateOperation;
use Baseline\Backpack\Requests\CreateUpdateRequest;

/**
 * The form request of the example controller. The rules are read by the API spec and by the create/update validation.
 */
class ExampleCrudRequest extends CreateUpdateRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function addCommonRules(&$rules): void
    {
        $rules['name'] = 'required|max:255';
        $rules['enabled'] = 'required|boolean';
    }

    public function addCreateRules(&$rules): void
    {
    }

    public function addUpdateRules(&$rules): void
    {
    }
}

/**
 * Example: a CRUD controller with JSON:API support.
 *
 * The JSON:API routes are enabled with 'json_api_routes' => true. The same routes answer browser and JSON:API requests
 * (send Accept: application/vnd.api+json for JSON:API). Set 'mcp_tools' => true to also publish them as MCP tools
 * (only the reads with 'readonly'). Only the attributes registered in the setup*Defaults() methods
 * are returned, and only those can be filtered or sorted on. The API is default deny: an operation without a
 * registration exposes only its id.
 *
 * Assumes an App\Models\Example model with a `name` and an `enabled` column.
 *
 * See docs/JsonApiOperations.md for the full documentation.
 */
class ExampleCrudController extends CrudController
{
    use BaselineCoreController;

    // For list/index
    use ListOperation;
    // For show (the browser detail view)
    use ShowOperation;
    // For show (the JSON:API show route)
    use ShowApiOperation;
    // For edit/update
    use UpdateOperation;
    // For create/store
    use CreateOperation;
    // For deletion
    use DeleteOperation;

    public static $crud_config = [
        'model' => 'App\Models\Example',
        'entity_name_strings' => ['example', 'examples'],
        'basename' => 'example',
        // true adds the JSON:API routes for this controller (default false)
        'json_api_routes' => true,
        // true publishes the JSON:API routes as MCP tools, 'readonly' only the reads (default false)
        'mcp_tools' => false,
    ];

    public function setup()
    {
        // Sets up the controller
        $this->setupController();
        // The validation is set here (not in the create/update setups) so the api spec can read the rules of the request
        $this->crud->setValidation(ExampleCrudRequest::class);
    }

    /** Everything the API returns (and the only attributes it can filter or sort on), nothing else is ever exposed */
    private const API_ATTRIBUTES = ['name', 'enabled'];

    protected function setupApiDefaults()
    {
        // not in the setup() method, because it isn't called until too late
        $this->registerApiAttributes('list', self::API_ATTRIBUTES);
        $this->registerApiAttributes('show', self::API_ATTRIBUTES);
        $this->registerApiAttributes('create', self::API_ATTRIBUTES);
        $this->registerApiAttributes('update', self::API_ATTRIBUTES);
    }

    protected function setupListOperation()
    {
        // Columns
        $this->crud->addColumn(['name' => 'name', 'label' => 'Name', 'type' => 'text']);
        $this->crud->addColumn(['name' => 'enabled', 'label' => 'Enabled', 'type' => 'active_checkbox']);
        // Filters
        FilterHelper::addEnabledFilter($this->crud, 'Enabled', 'enabled');

        // set default order
        if (!request()->has('order')) {
            $this->crud->orderBy('name');
        }
    }

    protected function setupCreateOperation()
    {
        $this->setupCommonFields();
        $this->crud->replaceSaveActions([
            'name' => 'Save',
            'redirect' => function ($crud, $request, $itemId) {
                return $this->crud->route;
            }
        ]);
    }

    protected function setupUpdateOperation()
    {
        $this->setupCommonFields();
        $this->crud->replaceSaveActions([
            'name' => 'Save',
            'redirect' => function ($crud, $request, $itemId) {
                return $this->crud->route;
            }
        ]);
    }

    /**
     * Fields shared by the create and update forms
     */
    private function setupCommonFields()
    {
        $this->crud->addField(['name' => 'name', 'label' => 'Name', 'type' => 'text']);
        $this->crud->addField(['name' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => 1]);
    }
}
