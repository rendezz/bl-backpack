<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 20/08/2019
 * Time: 22:05
 */

namespace Baseline\Backpack\Helpers;


use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TenantHelper
{
    private const CACHE_TTL = 60;

    private static function cache() {
        return Cache::store('array');
    }

    public static function flushTenantCache() {
        self::cache()->flush();
    }

    public static function currentUserId() {
        return backpack_user()?->id;
    }

    public static function currentTenant() {
        $tenant_id = self::currentTenantId();
        return self::cache()->remember("current_tenant:$tenant_id", self::CACHE_TTL, function () use ($tenant_id) {
            $tenant_class = config('tenant.model');
            return $tenant_class::find($tenant_id);
        });
    }

    public static function currentTenantId() {
        $via_token = backpack_auth() instanceof \Baseline\Backpack\Auth\BackpackSanctumGuard && backpack_auth()->viaToken();
        $key = json_encode([backpack_user()?->id, auth()?->user()?->id, session(config('tenant.foreign_key')), $via_token]);
        return self::cache()->remember("current_tenant_id:$key", self::CACHE_TTL, function () {
            return self::resolveCurrentTenantId();
        });
    }

    private static function resolveCurrentTenantId() {
        // token authenticated requests have no session, the tenant is always the token owner's
        if (backpack_auth() instanceof \Baseline\Backpack\Auth\BackpackSanctumGuard && backpack_auth()->viaToken()) {
            return backpack_user()->{config('tenant.foreign_key')};
        }
        if($tenant_id = session(config('tenant.foreign_key'))) {
            return $tenant_id;
        } else {
            return backpack_user()?->{config('tenant.foreign_key')}
                ?? auth()?->user()?->{config('tenant.foreign_key')};
        }
    }

    public static function getTenantFromUser($user) {
        $tenant_id = $user->{config('tenant.foreign_key')};
        return self::cache()->remember("tenant_from_user:$tenant_id", self::CACHE_TTL, function () use ($tenant_id) {
            $tenant_class = config('tenant.model');
            return $tenant_class::find($tenant_id);
        });
    }

    public static function userAccessToCurrentTenant($user) {
        return $user->{config('tenant.foreign_key')} == self::currentTenantId();
    }

    public static function isValidTenant($id) {
        return self::cache()->remember("valid_tenant:$id", self::CACHE_TTL, function () use ($id) {
            $tenant_class = config('tenant.model');
            return $tenant_class::where('id',$id)->where('enabled',1)->first() != null;
        });
    }

    public static function checkCurrentTenantOwns($id,$class) {
        $current_tenant_id = self::currentTenant()->id;
        if($morph = Relation::getMorphedModel($class)) {
            $class = $morph;
        }
        $obj = $class::find($id);
        if($obj) {
            $tenant_key = config('tenant.model') == $class ? 'id' : config('tenant.foreign_key');
            $result = $obj->{$tenant_key} == $current_tenant_id;
            if(!$result) {
                LogHelper::hack("Possible hack attempt, trying to access a $class with id $id to tenant ".$current_tenant_id." when its tenant is ".$obj->{$tenant_key});
            }
            return $result;
        } else {
            Log::error("Failed to find an object of type $class with id $id");
        }
        return false;
    }

    public static function amISuperTenant() {
        // we changed this because you have to be hard bound to the super tenant
        $user = backpack_user();
        return $user !== null && $user->{config('tenant.foreign_key')} == config('tenant.super_tenant');
    }

    public static function ownedObjectsQuery($model,$tenant_id = null)
    {
        if(!$tenant_id) $tenant_id = self::currentTenantId();
        return $model::where(config('tenant.foreign_key'),$tenant_id);
    }

    public static function newOwnedObject($model,$tenant_id = null)
    {
        if(!$tenant_id) $tenant_id = self::currentTenantId();
        return new $model([
            config('tenant.foreign_key') => $tenant_id
        ]);
    }

    public static function validationRuleUniqueInTenant($table,$column,$ignore = 'NULL') {
        return "unique:$table,$column,$ignore,id,".config('tenant.foreign_key').",".self::currentTenantId();
    }

    public static function generateBasename($name)
    {
        return trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower($name)), '-');
    }

    public static function generateUniqueBasename($name, $field_name, $query)
    {
        $basename = self::generateBasename($name);
        $try_query = clone $query;
        if($try_query->where($field_name,$basename)->first()) {
            $basename = SecurityHelper::random_str_unique_in_db(4, $query, $field_name, 'abcdefghijklmnopqrstuvwxyz', $basename."-");
        }
        return $basename;
    }
}
