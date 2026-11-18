<?php


namespace Baseline\Backpack\Model\Traits;


use Baseline\Backpack\Helpers\TenantHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

trait IsTenant
{
    // true while the scope resolves auth, so the User query auth triggers doesn't re-enter the scope
    protected static bool $resolvingTenantAuth = false;

    public function __construct(array $attributes = [])
    {
        $this->addTenantIdToFillable();
        parent::__construct($attributes);
    }

    // updates fillable with the tenant id foreign key

    public function addTenantIdToFillable()
    {
        if (!in_array(config('tenant.foreign_key'), $this->fillable)) {
            $this->fillable[] = config('tenant.foreign_key');
        }
    }

    public static function bootIsTenant()
    {
        // Adds the relation dynamically
        Builder::macro(config('tenant.relation'), function () {
            return $this->getModel()->belongsTo(config('tenant.model'), config('tenant.foreign_key'));
        });
        static::addGlobalScope('tenant', function (Builder $builder) {
            $debugOn = config('tenant.global_scope_debug', false);
            $table = null;
            if (!Route::current()) {
                return;
            }
            $table ??= new static();
            // cater for the case where the model is a non tenant model (no tenant foreign key) but the route is a tenant route.
            // In this case, we don't want to add the scope because it will fail.
            if(property_exists($table,'is_non_tenant') && ($table->is_non_tenant ?? false)) {
                if ($debugOn) {
                    Log::debug('Skipping tenant scope on ' . $table->getTable() . ' because it is a non-tenant model');
                }
                return;
            }
            // only process the scope if this route contains the tenant middleware
            if (!in_array('tenant', Route::current()?->middleware() ?? [])) {
                if ($debugOn) {
                    Log::debug('Skipping tenant scope on ' . $table->getTable() . ' because route [' . Route::current()?->uri() . '] does not have tenant middleware, [' . implode(',', Route::current()?->middleware() ?? []) . ']');
                }
                return;
            }
            // nested query triggered by authentication itself
            if (self::$resolvingTenantAuth) {
                if ($debugOn) {
                    Log::debug('Skipping tenant scope on ' . $table->getTable() . ' because already resolving auth');
                }
                return;
            }

            self::$resolvingTenantAuth = true;
            try {
                if ($debugOn) {
                    Log::debug('Checking if authenticated for tenant scope on ' . $table->getTable());
                }
                $authed = auth()->check() || backpack_auth()->check();
            } finally {
                if ($debugOn) {
                    Log::debug('Finished checking if authenticated for tenant scope on ' . $table->getTable() . '. Authenticated: ' . ($authed ? 'true' : 'false'));
                }
                self::$resolvingTenantAuth = false;
            }

            // not authenticated in any way: don't scope
            if (!$authed) {
                if ($debugOn) {
                    Log::debug('Not adding tenant scope to ' . $table->getTable() . ' because not authenticated');
                }
                return;
            }

            if ($debugOn) {
                Log::debug('Adding tenant scope to ' . $table->getTable() . ' for tenant id ' . TenantHelper::currentTenantId());
            }
            $builder->where(
                $table->getTable() . '.' . config('tenant.foreign_key'),
                TenantHelper::currentTenantId()
            );
        });
    }

    public function getAttribute($key)
    {
        $method_name = config('tenant.relation');
        if ($key == $method_name) {
            return $this->$method_name()->first();
        }
        return parent::getAttribute($key);
    }

}
