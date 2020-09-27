<?php


namespace Baseline\Backpack;


use Baseline\Backpack\Crud\BaselineCrudPanel;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

class BlBpServiceProvider extends ServiceProvider
{

    /**
     * Perform post-registration booting of services.
     *
     * @return void
     */
    public function boot(Router $router)
    {
        $crud_views = [
            // Crud Stuff
            __DIR__.'/../../views/base/layouts' => resource_path('views/vendor/backpack/base/layouts'),
            __DIR__.'/../../views/crud/columns' => resource_path('views/vendor/backpack/crud/columns'),
            __DIR__.'/../../views/crud/buttons' => resource_path('views/vendor/backpack/crud/buttons'),
            __DIR__.'/../../views/crud/fields' => resource_path('views/vendor/backpack/crud/fields') ,
            // Baseline Stuff
            __DIR__.'/../../public/js' => public_path('bl-backpack/js'),
            __DIR__.'/../../views/js' => resource_path('views/baseline/js') ,
            __DIR__.'/../../views/layout' => resource_path('views/baseline/layout') ,
        ];

        $this->publishes($crud_views,'views');
        $this->publishes($crud_views, 'minimum');

        // Make our crud panel the default
        $this->app->extend('crud', function () {
            return new BaselineCrudPanel();
        });

    }

    /**
     * Register any package services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(EventServiceProvider::class);
    }
}
