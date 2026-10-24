<?php

use Illuminate\Support\Facades\Route;

// Every API controller (see ControllerHelper::getApiControllers) registers its own routes in setupApiRoutes().
Route::group([
    'prefix'     => config('bl-backpack.api.prefix', 'api/bl-backpack/v1'),
    'middleware' => ['api'],
], function () {
    // load the auth routes
    \Baseline\Backpack\Controller\ApiAuthController::setupApiRoutes(config('bl-backpack.api.auth_route_group', 'auth'));
});
