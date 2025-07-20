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
use Baseline\Backpack\Operations\DashboardComponents\DashboardComponent;
use Baseline\Backpack\Operations\DashboardComponents\DashboardRow;
use Baseline\Backpack\Operations\DashboardComponents\DashboardTab;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

trait DashboardOperation
{
    use CrudSecurity;

    private $dashboard_view;
    private $rows = [];
    private $tabs = [];
    private $shortcuts = [];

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
    }

    protected function setupDashboardDefaults()
    {
        $this->crud->allowAccess('dashboard');

        $this->crud->operation(['list', 'field_edit'], function () {
            if ($this->crud->hasAccess('dashboard')) {
                $this->crud->addButton('line', 'dashboard', 'view', 'crud::buttons.dashboard', 'beginning');
            }
        });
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
                $result = view('bl-backpack.pages.dashboard', [...($this->data), 'dashboard' => ['rows' => array_map(fn($row) => $row->toArray(), $this->rows)]])->render();
            } elseif ($this->tabs) {
                $result = view('bl-backpack.pages.tabbed_dashboard', [...($this->data), 'dashboard' => ['tabs' => $this->getTabs(), 'shortcuts' => $this->getShortcuts()]])->render();
            } elseif ($dashboard_view = $this->crud->getDashboardView()) {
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

    public function row(...$rows)
    {
        foreach ($rows as $row) {
            if ($row) {
                $this->rows[] = $row;
            }
        }
        return $this;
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

    private static $registered_dashboard_components = [];
    private static $registered_dashboard_tabs = [];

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

    public static function registerDashboardTab(DashboardTab $tab, $tab_index = null, \Closure $show_if = null)
    {
        self::$registered_dashboard_tabs[] = [
            'tab' => $tab,
            'tab_index' => $tab_index,
            'show_if' => $show_if,
        ];
    }

    private function getTabs()
    {
        // This allows us to insert a dashboard component into the dashboard at render time
        // This is useful for components that are not known at the time of dashboard creation
        // get controller tabs
        // add tabs
        $tabs = $this->tabs;
        foreach (self::$registered_dashboard_tabs as $tab) {
            if (count($tabs)) {
                if($tab['show_if'] && !$tab['show_if']($this)) {
                    continue; // skip this tab if the show_if closure returns false
                }
                if ($tab['tab_index'] === null || $tab['tab_index'] >= count($tabs)) {
                    $tab['tab_index'] = count($tabs);
                }
                array_splice($tabs, $tab['tab_index'], 0, [$tab['tab']]);
            } else {
                $tabs[] = $tab['tab'];
            }
        }

        // now add the components
        foreach (self::$registered_dashboard_components as $component) {
            if ($tab = array_filter($tabs, fn($tab) => $tab->basename == $component['tab_basename'])[0] ?? 0) {
                $tab->component($component['component'], $component['row'], $component['col'], $component['component_index']);
            }
        }
        return array_map(fn($tab) => $tab->toArray(), $tabs);
    }

    private function getShortcuts()
    {
        return array_map(fn($shortcut) => $shortcut->toArray(), $this->shortcuts);
    }

    public static function getDashboxes()
    {
        $_dashboxes = [];
        foreach (self::$registered_dashboard_components as $component) {
            $_dashboxes[] = $component['component']->basename;
        }
        return $_dashboxes;
    }
}
