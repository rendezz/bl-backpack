<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 26/04/2020
 * Time: 00:30
 */

namespace Baseline\Backpack\Operations;

use Backpack\CRUD\app\Library\Widget;
use Baseline\Backpack\Controller\CrudSecurity;
use Baseline\Backpack\Helpers\ClassHelper;
use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Operations\DashboardComponents\DashboardComponent;
use Baseline\Backpack\Operations\DashboardComponents\DashboardDashboxComponent;
use Baseline\Backpack\Operations\DashboardComponents\DashboardRow;
use Baseline\Backpack\Operations\DashboardComponents\DashboardTab;
use Illuminate\Support\Facades\Route;

trait DashboardOperation
{
    use CrudSecurity;

    private static $registered_dashboard_components = [];
    private static $registered_dashboard_tabs = [];
    private $dashboard_view;
    private $rows = [];
    private $tabs = [];
    private $shortcuts = [];
    private $_tabs = null; // this will end up with the tabs and only be calculated once

    public static function registerDashboardComponent(DashboardComponent $component, $tab_basename = null, $row = null, $col = null, $component_index = null)
    {
        // This allows us to insert a dashboard component into the dashboard at render time
        // This is useful for components that are not known at the time of dashboard creation
        self::$registered_dashboard_components[] = [
            'component' => $component,
            'tab_basename' => $tab_basename,
            'row' => $row,
            'col' => $col,
            'component_index' => $component_index,
        ];
    }

    public static function registerDashboardTab(DashboardTab $tab, $tab_index = null, \Closure $show_if = null, \Closure $promo_if = null, $promo_tab = null)
    {
        // This allows us to insert a dashboard tab into the dashboard at render time
        // This is useful for tabs that are not known at the time of dashboard creation
        // show_if is a closure that returns true if the tab should be shown, false otherwise
        // promo_if is a closure that returns true if the tab should be promoted, false otherwise
        self::$registered_dashboard_tabs[] = [
            'tab' => $tab,
            'tab_index' => $tab_index,
            'show_if' => $show_if ?? fn() => true, // show by default
            'promo_if' => $promo_if ?? fn() => false, // do not promo by default
            'promo_tab' => $promo_tab ?? self::defaultDashboardPromoTab(), // if this is set, the tab will be promoted
        ];
    }

    private static function defaultDashboardPromoTab()
    {
        return new DashboardTab(
            label: 'Promoted',
            basename: 'promoted_tab')->row(
            new DashboardRow(12)->component(
                new DashboardComponent('promo_component', 'bl-backpack::components.promo_component'))
        );
    }

    public function row(...$rows)
    {
        foreach ($rows as $row) {
            if ($row) {
                $this->rows[] = $row;
            }
        }
        return $this;
    }

    public function refreshDashboardOnUpdate()
    {
        Widget::add('refresh_on_update_script')
            ->type('script')
            ->content('/bl-backpack/js/dashboard_refresh.js');
    }

    public function last_updated_at()
    {
        // Check access
        $this->checkAccessOrFail();
        $entry = $this->crud->getCurrentEntry();
        return response()->json(['last_updated_at' => $entry ? (string)$entry->updated_at : null]);
    }

    public function redirect_to_dashboard()
    {
        return redirect(preg_replace('%/show$%', 'dashboard', request()->path()) . "/dashboard");
    }

    public function setDashboardView($view)
    {
        $this->dashboard_view = $view;
    }

    public function dashboard()
    {
        // Check access
        $this->checkAccessOrFail();
        // Set the heading
        if (!$this->crud->getHeading()) $this->crud->setHeading($this->crud->getCurrentEntry()->name);
        // Set the subheading
        if (!$this->crud->getSubHeading()) $this->crud->setSubHeading($this->subheading ?? 'Dashboard');
        // Set the breadcrumbs
        $this->data['breadcrumbs'] = $this->getBreadcrumbs();
        // Make sure entry gets into view
        $this->data['entry'] = $this->crud->getCurrentEntry();
        // Make sure crud
        $this->data['crud'] = $this->crud;
        // show the view
        ClassHelper::callIfExists($this, 'before_dashboard');
        try {
            if ($this->rows) {
                $result = view('bl-backpack.pages.dashboard', [...($this->data), 'dashboard' => ['rows' => $this->getRows()]])->render();
            } elseif ($this->tabs) {
                $result = view('bl-backpack.pages.tabbed_dashboard', [...($this->data), 'dashboard' => ['tabs' => $this->getTabs(), 'shortcuts' => $this->getShortcuts()]])->render();
            } elseif ($dashboard_view = $this->crud->get('dashboard.view') ?? (view()->exists('crud::dashboard') ? 'crud::dashboard' : null)) {
                $result = view($dashboard_view, $this->data)->render();
            } else {
                throw new \Exception("No dashboard view set");
            }
        } catch (\Exception $e) {
            ClassHelper::callIfExists($this, 'after_dashboard', $this->getId(), null, false, $e);
            throw $e;
        }
        return ClassHelper::callIfExists($this, 'after_dashboard', $this->getId(), $result, true, null)
            ?? $result;

    }

    /**
     * @return array
     */
    public function getRows(): array
    {
        return array_map(fn($row) => $row->toArray(), $this->rows);
    }

    private function getTabs()
    {
        // This allows us to insert a dashboard component into the dashboard at render time
        // This is useful for components that are not known at the time of dashboard creation
        // get controller tabs
        // add tabs
        if ($this->_tabs !== null) {
            return array_map(fn($tab) => $tab->toArray(), $this->_tabs);
        }
        
        // _tabs is only calculated once, so we can cache the result, otherwise we get duplicates because this modifies the tabs tree in place
        
        $tabs = $this->tabs;
        // Adds Tabs
        foreach (self::$registered_dashboard_tabs as $tab_data) {
            if ($tab = self::getTab($tab_data)) {
                if (count($tabs)) {
                    if ($tab_data['tab_index'] === null || $tab_data['tab_index'] >= count($tabs)) {
                        $tab_data['tab_index'] = count($tabs);
                    }
                    array_splice($tabs, $tab_data['tab_index'], 0, [$tab]);
                } else {
                    $tabs[] = $tab;
                }
            }
//            if (count($tabs)) {
//                if ($tab['show_if']($this)) {
//                    if ($tab['tab_index'] === null || $tab['tab_index'] >= count($tabs)) {
//                        $tab['tab_index'] = count($tabs);
//                    }
//                    array_splice($tabs, $tab['tab_index'], 0, [$tab['tab']]);
//                }
//            } else {
//                $tabs[] = $tab['tab'];
//            }
        }

        // now add the components
        foreach (self::$registered_dashboard_components as $component) {
            if ($tab = array_filter($tabs, fn($tab) => $tab->basename == $component['tab_basename'])[0] ?? 0) {
                $tab->component($component['component'], $component['row'], $component['col'], $component['component_index']);
            }
        }

        $this->_tabs = $tabs;
        return array_map(fn($tab) => $tab->toArray(), $this->_tabs);
    }

    private function getTab(array $tab_data): ?DashboardTab
    {
        if ($tab_data['show_if']($this->crud->getCurrentEntry())) {
            return $tab_data['tab'];
        } else if ($tab_data['promo_if']($this->crud->getCurrentEntry())) {
            return $tab_data['promo_tab'];
        }
        return null;
    }

    private function getShortcuts()
    {
        return array_map(fn($shortcut) => $shortcut->toArray(), $this->shortcuts);
    }

    public function shortcut(...$shortcuts)
    {
        foreach ($shortcuts as $shortcut) {
            if ($shortcut) {
                $this->shortcuts[] = $shortcut;
            }
        }
        return $this;
    }

    public function tab(...$tabs)
    {
        foreach ($tabs as $tab) {
            if ($tab) {
                $this->tabs[] = $tab;
            }
        }
        return $this;
    }

    protected function setupDashboardRoutes($segment, $routeName, $controller)
    {
        $config = ControllerHelper::getControllerConfigByBasename($routeName);
        Route::get($config['route'] . '/{' . $routeName . '}/dashboard', [
            'as' => $routeName . '.dashboard',
            'uses' => $controller . '@dashboard',
            'operation' => 'dashboard',
        ]);
        Route::get($config['route'] . '/{' . $routeName . '}/show', [
            'as' => $routeName . '.redirect_to_dashboard',
            'uses' => $controller . '@redirect_to_dashboard',
            'operation' => 'redirect_to_dashboard',
        ]);
        // setup last_updated_at route
        Route::get($config['route'] . '/{' . $routeName . '}/last_updated_at', [
            'as' => $routeName . '.last_updated_at',
            'uses' => $controller . '@last_updated_at',
            'operation' => 'last_updated_at',
        ]);

        // Dashboard doesn't have APi methods, so we don't need to set up API routes for it
    }

    protected function setupDashboardDefaults()
    {
        // Macros
        $this->crud->macro('getDashboardView', function () {
            return $this->get('dashboard.view') ?? (view()->exists('crud::dashboard') ? 'crud::dashboard' : null);
        });

        $this->crud->macro('setDashboardView', function ($view) {
            $this->set('dashboard.view', $view);
        });
        // Access
        $this->crud->allowAccess('dashboard');

        $this->crud->operation(['list', 'field_edit'], function () {
            if ($this->crud->hasAccess('dashboard')) {
                $this->crud->addButton('line', 'dashboard', 'view', 'crud::buttons.dashboard', 'beginning');
            }
        });
    }

    private function getDashboxes()
    {
        $_dashboxes = [];
        if ($this->rows) {
            $_dashboxes = $this->getDashboxesFromRows($this->getRows());
        } else {
//            dd($this->getTabs());
            foreach ($this->getTabs() as $tab) {
                if (isset($tab['tabs'])) {
                    foreach ($tab['tabs'] as $subtab) {
                        $_dashboxes = array_merge($_dashboxes, $this->getDashboxesFromRows($subtab['rows']));
                    }
                } elseif (isset($tab['rows'])) {
                    $_dashboxes = array_merge($_dashboxes, $this->getDashboxesFromRows($tab['rows']));
                }
            }
        }
        return $_dashboxes;
    }

    private function getDashboxesFromRows($rows)
    {
        $_dashboxes = [];
        foreach ($rows as $row) {
            foreach ($row['cols'] as $col) {
                if (isset($col['rows'])) {
                    $_dashboxes = array_merge($_dashboxes, $this->getDashboxesFromRows($col['rows']));
                } else {
                    foreach ($col['components'] as $component) {
                        if (($component['type'] ?? null) === DashboardDashboxComponent::class) {
                            $_dashboxes[] = $component['basename'];
                        }
                    }
                }
            }
        }
        return $_dashboxes;
    }

}
