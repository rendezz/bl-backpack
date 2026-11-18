<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 25/04/2020
 * Time: 23:35
 */

namespace Baseline\Backpack\Controller;


use Baseline\Backpack\Helpers\ControllerHelper;
use Baseline\Backpack\Helpers\DebugHelper;
use Baseline\Backpack\Helpers\TenantHelper;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

trait CrudSecurity
{
    public $ignore_parents = [];
    public $map_parents = [];

    public function ignoreParentsWithEntries($controller, $parent_name)
    {
        $controller->ignore_parents[$controller->basename][$parent_name] = 1;
    }

    public function mapParentToAlternateId($controller, $parent_name, $mapped_name)
    {
        $controller->map_parents[$controller->basename][$parent_name] = $mapped_name;
    }

    /**
     * checks if the current user has access to the route.
     */
    public function checkAccessOrFail()
    {
        // First check he has access to this partner
        $user = backpack_user();
        if (!$user) {
            Log::error("Failed to find user, denying access");
            abort(403);
        }
        $this->checkTokenAbilityOrFail($user);
        // currently the user's partner id has to match his session partner_id
        if (!TenantHelper::userAccessToCurrentTenant($user)) {
            Log::error("User $user->email doesn't have access to tenant " . TenantHelper::currentTenantId() . ", denying access");
            abort(403);
        }
        // The partner has to be valid
        if (TenantHelper::currentTenantId()) {
            if (!TenantHelper::isValidTenant(TenantHelper::currentTenantId())) {
                Log::error("User $user->email cannot proceed to tenant " . TenantHelper::currentTenantId() . " as they are invalid, denying access");
                abort(403);
            }
        }
        // If he is a super user accessing the global baseroute, he is good
        if (preg_match('%^' . config('tenant.global_baseroute') . '/%', request()->path())) {
            if (TenantHelper::amISuperTenant()) {
                return true;
            } else {
                Log::error("User $user->email is attempting to access the global area but he is not a super tenant");
                abort(403);
            }
        }

        // Checks whether current partner has access to the chain of objects
        // one at a time
        $known_basenames = collect(ControllerHelper::getControllerConfigs())->pluck('basename')->toArray();
        $parameters = [];
        foreach (Route::current()->parameters() as $key => $value) {
            if (in_array($key, $known_basenames)) {
                $parameters[$key] = $value;
            }
        }

        //Log::debug("Checking ".$user->email." permissions on ".request()->path().", ". count($parameters) . " parameters . ".json_encode($parameters));
        try {
            // If there are parameters to check
            if (count($parameters) > 0) {
//                DebugHelper::logSqlQueries();
                $securityWheres = [];
                foreach ($parameters as $parameter => $value) {
//                    Log::debug("Checking user " . $user->email . ", tenant " . TenantHelper::currentTenantId() . " has access to $parameter -> " . $value);
                    // Get the model of the parameter
                    $modelType = ControllerHelper::getControllerConfigByBasename($parameter)['model'];
                    //Log::debug("Trying to access $modelType");
                    // Accessing of the partner model is forbidden
                    //      unless its under the global baseroute and you're the super partner
                    //      or its your own partner
                    if ($modelType == config('tenant.model') && !preg_match('|^' . config('tenant.global_baseroute') . '/|', request()->path())) {
                        // trying to access another partner, no
                        if ($value != TenantHelper::currentTenantId()) {
                            Log::error("Access is denied, user " . $user->email . " is trying to access the partner model of $value, when its bound to " . TenantHelper::currentTenantId());
                            abort(403, "Access is denied, the requested resource is not available");
                        }
                        $model = new $modelType();
                        // If this parameter doesn't exist
                        if (!$model->where("id", $value)->first()) {
                            Log::error("Access is denied, user " . $user->email . " is not allowed to access $parameter $value, it doesn't seem to exist");
                            abort(403, "Access is denied, the requested resource is not available");
                        }

                    } else {
                        // we don't check tenant ownership on specific classes
                        if (property_exists($modelType, 'is_non_tenant')) {
                            $model = new $modelType();
                            if ($model->is_non_tenant) {
//                                Log::debug("Skipping tenant check for $parameter, it is a non tenant model");
                                continue;
                            }
                        }


                        // check it exists
                        $model = new $modelType();
                        foreach ($securityWheres as $parent_name => $parent_value) {
                            $model = $model->where($parent_name, $parent_value);
                        }
                        // If this model doesn't exist (with the parent constraints), then we abort
                        if (!$model->where("id", $value)->first()) {
                            Log::error("Access is denied, user " . $user->email . " is not allowed to access $parameter $value (where=" . json_encode($securityWheres) . "), it doesn't seem to exist with constraints");
                            abort(404, "Access is denied, the requested resource is not available");
                        }

                        // otherwise, we check our session's partner id matches the parameter we are trying to access.
                        if (in_array('IsTenant', class_uses($modelType)) && !TenantHelper::checkCurrentTenantOwns($value, $modelType)) {
                            Log::error("Access is denied, user " . $user->email . " is not allowed to access $parameter $value, the tenant doesn't own that $parameter");
                            abort(403, "Access is denied, the requested resource is not available");
                        }
                    }
                    // check map and ignore
                    if (isset($this->map_parents[$this->basename][$parameter])) {
                        $mapped_name = $this->map_parents[$this->basename][$parameter];
                        $securityWheres[$mapped_name . "_id"] = $value;
                    } elseif (!isset($this->ignore_parents[$this->basename][$parameter])) {
                        $securityWheres[$parameter . "_id"] = $value;
                    }
                }
            }
        } catch (\Exception $e) {
            if ($e instanceof HttpException) {
                // this is an abort()
                throw $e;
            } else {
                Log::error("Failed to check permissions for " . $user->email . " on route " . request()->path() . " : " . $e->getMessage(), ['exception' => $e]);
                abort(500, "Access is denied, an unexpected error occurred during the security check");
            }
        }
    }

    /**
     * Personal access tokens must carry the 'jsonapi' ability (or crud:<basename>:<operation>), and
     * the 'global' ability for the global base route. Session users are unaffected.
     */
    protected function checkTokenAbilityOrFail($user)
    {
        if (!backpack_auth() instanceof \Baseline\Backpack\Auth\BackpackSanctumGuard || !backpack_auth()->viaToken()) {
            return;
        }
        $operation = $this->crud->getCurrentOperation();
        if (!$user->tokenCan('jsonapi') && !$user->tokenCan("crud:{$this->basename}:{$operation}")) {
            Log::error("Token for $user->email lacks the ability for {$this->basename}:{$operation}, denying access");
            abort(403);
        }
        if (preg_match('%^(' . preg_quote(trim(config('bl-backpack.api.prefix', 'api'), '/'), '%') . '/)?' . preg_quote(config('tenant.global_baseroute'), '%') . '/%', request()->path()) && !$user->tokenCan('global')) {
            Log::error("Token for $user->email lacks the 'global' ability, denying access");
            abort(403);
        }
    }

}
