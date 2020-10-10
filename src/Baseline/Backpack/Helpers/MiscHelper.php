<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 2018/12/06
 * Time: 4:10 PM
 */

namespace Baseline\Backpack\Helpers;


use Illuminate\Support\Facades\Log;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class MiscHelper
{
    public static function getRequesterIp()
    {
        return request()->header('X-Forwarded-For', request()->ip());
    }

    public static function convertUptimeToSecs($uptime)
    {
        $parts = [];
        preg_match_all('/(?:([0-9]+)y|)(?:([0-9]+)w|)(?:([0-9]+)d|)(?:([0-9]+)h|)(?:([0-9]+)m|)(?:([0-9]+)s|)/', $uptime, $parts);
        $total =
            (intval($parts[1][0]) * 31536000) + // years
            (intval($parts[2][0]) * 604800) + // weeks
            (intval($parts[3][0]) * 86400) + // days
            (intval($parts[4][0]) * 3600) + // hours
            (intval($parts[5][0]) * 60) + // minutes
            intval($parts[6][0]); // seconds
        return $total;
    }

    public static function camelCaseToUnderscores($string) {
        return $output = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $string));
    }

    public static function underscoresToCamelCase($string, $first_capital = false) {
        $output = preg_replace_callback('/_(.)/',function ($matches) { return strtoupper($matches[1]); },$string);
        if($first_capital) {
            $output = ucfirst($output);
        }
        return $output;
    }

    public static function underscoresToSpaceUcfirst($string, $first_capital = false) {
        $output = preg_replace_callback('/_(.)/',function ($matches) { return " ".strtoupper($matches[1]); },$string);
        if($first_capital) {
            $output = ucfirst($output);
        }
        return $output;
    }

}
