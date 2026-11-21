<?php


namespace Baseline\Backpack\Helpers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;


class DebugHelper
{

    private static bool $sqlListenerRegistered = false;

    public static function logSqlQueries(int $maxFrames = 5, string|array|null $includeVendor = null, ?string $routePath = null) {
        if (self::$sqlListenerRegistered) {
            return;
        }
        self::$sqlListenerRegistered = true;

        $prefix = $routePath !== null ? trim($routePath, '/') : null;
        $packages = array_map(fn ($p) => trim($p, '/'), (array) ($includeVendor ?? []));
        $vendorSeparator = DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR;

        DB::listen(function ($query) use ($maxFrames, $packages, $prefix, $vendorSeparator) {
            if ($prefix !== null) {
                $path = trim(request()->path(), '/');
                if ($path !== $prefix && !str_starts_with($path, $prefix.'/')) {
                    return;
                }
            }

            $origin = collect(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))
                ->filter(function ($f) use ($packages, $vendorSeparator) {
                    if (!isset($f['file'])) {
                        return false;
                    }
                    if (!str_contains($f['file'], $vendorSeparator)) {
                        return true;
                    }
                    foreach ($packages as $package) {
                        $packagePath = $vendorSeparator.str_replace('/', DIRECTORY_SEPARATOR, $package).DIRECTORY_SEPARATOR;
                        if (str_contains($f['file'], $packagePath)) {
                            return true;
                        }
                    }
                    return false;
                })
                ->take($maxFrames)
                ->map(fn ($f) => basename($f['file']).':'.$f['line'])
                ->implode(' <- ');

            Log::debug("DB[".getmypid()."][".$query->connectionName."] ".$query->sql
                . " : [" . implode(",", $query->bindings) . "] : " . $query->time
                . " | at " . $origin);
        });

    }

}
