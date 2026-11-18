<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 25/04/2020
 * Time: 23:49
 */

namespace Baseline\Backpack\Operations;


use Backpack\CRUD\app\Library\Widget;
use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Controller\JsonApi\JsonApiListSupport;
use Baseline\Backpack\Helpers\ClassHelper;
use Baseline\Backpack\Helpers\ControllerHelper;
use Backpack\CRUD\app\Library\CrudPanel\Traits\Search;
use Baseline\Backpack\Helpers\MiscHelper;
use Baseline\Backpack\Helpers\UIHelper;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

trait ListOperation
{
    // We need this for our automatic limits
    use CrudSecurity;
    use JsonApiListSupport;

    // we want to use the functionality from backpack, but we need to stick our own stuff in there
    use \Backpack\CRUD\app\Http\Controllers\Operations\ListOperation {
        index as backpackIndex;
        search as backpackSearch;
        setupListDefaults as backpackSetupListDefaults;
    }

    /**
     * We need to create our own here because theirs doesn't cater for nested routes
     * @param $segment
     * @param $routeName
     * @param $controller
     */
    protected function setupListRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        $entity = $this->jsonApiEntityName($routeName);
        $this->registerApiDocumentation('list', "Returns a paginated collection of {$entity} resources. "
            . "Shape the response with these parameters, which are identical for GET (query string) and POST /search (query string or JSON body): "
            . "`page[number]` and `page[size]` for paging (size is capped at the server maximum), "
            . "`sort` as a comma separated list of columns with `-` for descending (e.g. `-created_at,name`), "
            . "`filter[field]=a,b` for membership or `filter[field][operator]=value` with operators eq, ne, in, contains, starts, ends, gt, gte, lt, lte and null (true/false), "
            . "`filter[relation_id]=5` to filter on the foreign key of a relationship (e.g. `filter[team_id]=5`), "
            . "`filter[search]=term` for the text search of the web list, "
            . "`include` with comma separated relationships to return in `included`, "
            . "and `fields[type]` with comma separated attributes to return. "
            . "Only the attributes and relationship foreign keys returned by this API can be filtered or sorted. "
            . "Dotted relationship filters such as `filter[author.name]` are only accepted where this API lists them.");
        Route::get($config['route'] . '/', [
            'as' => $routeName . '.index',
            'uses' => $controller . '@index',
            'operation' => 'list',
        ]);

        Route::post($config['route'] . '/search', [
            'as' => $routeName . '.search',
            'uses' => $controller . '@search',
            'operation' => 'list',
        ]);

        Route::get($config['route'] . '/{' . $routeName . '}/details', [
            'as' => $routeName . '.showDetailsRow',
            'uses' => $controller . '@showDetailsRow',
            'operation' => 'list',
        ]);

        // In the web space, the list operation doesn't actuallty get anything, it lays it all out, so we actually use
        // the search method for both in the api, just that the search method in a get context has no search parameters,
        // so it returns the whole list, but in a post context it has search parameters, so it returns a filtered list
        ControllerHelper::setupApiRoute('get', $routeName, $controller, 'index', '', 'search', 'list', [], null, $this->apiDocumentation('list'), $this->apiDocumentation());
        ControllerHelper::setupApiRoute('post', $routeName, $controller, 'search', '/search', 'search', 'list', [], null, $this->apiDocumentation('list'), $this->apiDocumentation());
    }

    public function setupListDefaults()
    {
        $this->crud->macro('showChildrenButtons', function (bool $show) {
            $this->setOperationSetting('children.buttons.show', $show);
        });

        $this->crud->macro('getChildrenButtons', function () {
            if ($this->getOperationSetting('children.buttons.show')) {
                $inline = [];
                $dropdown = [];
                $children = collect(ControllerHelper::getControllerConfigs())->where('parent', $this->basename)->toArray();
                foreach ($children as $child) {
                    if (!MiscHelper::getNestedArrayValuesSafely($child, ['parent_index', 'disabled'])) {
                        if (MiscHelper::getNestedArrayValuesSafely($child, ['parent_index', 'type']) == 'inline') {
                            $inline[] = UIHelper::buildButton($child);
                        } else {
                            $dropdown[] = UIHelper::buildButton($child);
                        }
                    }
                }
                uasort($inline, function ($a, $b) {
                    return $a['priority'] <=> $b['priority'];
                });
                uasort($dropdown, function ($a, $b) {
                    return $a['priority'] <=> $b['priority'];
                });
                return ['dropdown' => $dropdown, 'inline' => $inline];
            }
        });

        $this->backpackSetupListDefaults();
        // replacing the macro call with the underlying method
        $this->crud->setOperationSetting('children.buttons.show', true);
        Widget::add('filters_scripts')
            ->type('script')
            ->content('bl-backpack/js/filters.js');
        // Adding the children buttons
        $this->crud->addButtonFromView('line', 'children', 'children', 'beginning');
        // Adding the record information holder
        $this->crud->addButtonFromView('line', 'record_info_holder', 'record_info_holder', 'end');
    }

    public function index()
    {
        // Check that we have access to this route
        $this->checkAccessOrFail();
        // JSON:API clients get the collection document, not the datatable page
        if ($this->isJsonApi()) {
            return $this->jsonApiCollectionResponse();
        }
        // Setup breadcrumbs
        $this->data['breadcrumbs'] = $this->getBreadcrumbs();
        // Every search result, load the tooltips again
        // Every search result, init the copyable fields
        UIHelper::addJsOnListDraw($this->crud, 'initTooltips(); initDataCopiableFields();');
        // Call backpacks function()
        ClassHelper::callIfExists($this, 'before_index');
        try {
            $result = $this->backpackIndex();
        } catch (\Exception $e) {
            ClassHelper::callIfExists($this, 'after_index', null, false, $e);
            throw $e;
        }
        return ClassHelper::callIfExists($this, 'after_index', $result, true, null)
            ?? $result;
    }

    /**
     * The search method
     */
    public function search()
    {
        // Checks if we have access to this route
        $this->checkAccessOrFail();
        // the api uses this method for the list, JSON:API clients get the collection document, not the datatable payload
        if ($this->isJsonApi()) {
            return $this->jsonApiCollectionResponse();
        }
        // Backpack does the 'total' count without any core where clause, meaning it returns the count of every record in the table
        // This is bad (lose partner and parent scope), so we need a 'total' with our limits
        // Lets get our count before backpack applies the searches and filters (but with our clause)
        // we override this because we might not be actually searching the DB
        $totalRows = $this->trust_count ? 0 : $this->crud->count();
        // Call backpacks function()
        ClassHelper::callIfExists($this, 'before_search');
        try {
            $value = $this->backpackSearch();
        } catch (\Exception $e) {
            ClassHelper::callIfExists($this, 'after_search', null, false, $e);
            throw $e;
        }
        if (!$this->trust_count) {
            $value['recordsTotal'] = $totalRows;
        }
        return ClassHelper::callIfExists($this, 'after_search', $value, $this->isSuccessful($value), null)
            ?? $value;
    }
}
