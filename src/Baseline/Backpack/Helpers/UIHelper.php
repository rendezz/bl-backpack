<?php


namespace Baseline\Backpack\Helpers;


use Backpack\CRUD\app\Library\CrudPanel\CrudPanel;
use Backpack\CRUD\app\Library\Widget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class UIHelper
{

    /**
     * Method adds a javascript snippet to be called when a datatable is refreshed
     * function() { .... } is not necessary, just fill in the dots
     *
     * @param $crud
     * @param $javascript
     */
    public static function addJsOnListDraw($crud, $javascript)
    {
        $crud->scriptlets[] = "\$(function() { crud.table.on('draw.dt',function() { $javascript }); })";
    }

    public static function makeListRowClickToAddress($crud, $pre_id_url, $post_id_url = "")
    {
        if (!Str::endsWith($pre_id_url, '/')) {
            $pre_id_url = $pre_id_url . "/";
        }
        if ($post_id_url && !Str::startsWith($post_id_url, '/')) {
            $post_id_url = "/" . $post_id_url;
        }
        self::makeListRowClickable($crud, "function() { location.href = '$pre_id_url' + id + '$post_id_url'; }");
    }

    public static function makeListRowClickable($crud, $function)
    {
        self::addJsOnListDraw($crud, view('bl-backpack.js.on_row_click', ['function' => $function]));
        $crud->addButtonFromView('line', 'row_click', 'row_click', 'end');
    }

    public static function addLoaderToSave($crud, $title = null, $text = null, $icon = null)
    {
        $crud->scriptlets[] = view('bl-backpack.js.add_loader_to_save', ['title' => $title, 'text' => $text, 'icon' => $icon]);
    }

    /**
     * @param $child
     * @return array
     */
    public static function buildButton($child): array
    {
        return [
            'icon' => MiscHelper::getNestedArrayValuesSafely($child, ['icon']) ?? 'la-cog',
            'basename' => MiscHelper::getNestedArrayValuesSafely($child, ['basename']),
            'type' => MiscHelper::getNestedArrayValuesSafely($child, ['parent_index', 'type']) ?? 'inline',
            'label' => MiscHelper::getNestedArrayValuesSafely($child, ['parent_index', 'label']) ?? MiscHelper::ucfirst_all($child['entity_name_strings'][1]),
            'priority' => MiscHelper::getNestedArrayValuesSafely($child, ['parent_index', 'priority']) ?? 10,
        ];
    }

    public static function getThresholdBadge(int|float|Carbon $value, int|float|Carbon $first_threshold, int|float|Carbon $second_threshold, $reverse = false)
    {
        if (self::thresholdCompareLtEq($value, $first_threshold)) {
            return self::badgeClass($reverse ? 'danger' : 'success');
        } else if (self::thresholdCompareLtEq($value, $second_threshold)) {
            return self::badgeClass('warning');
        } else {
            return self::badgeClass($reverse ? 'success' : 'danger');
        }
    }

    public static function getThresholdMarker(int|float|Carbon $value, int|float|Carbon $first_threshold, int|float|Carbon $second_threshold, $default_marker, $first_threshold_marker, $second_threshold_marker)
    {
        if (self::thresholdCompareLtEq($value, $first_threshold)) {
            return $first_threshold;
        } else if (self::thresholdCompareLtEq($value, $second_threshold)) {
            return $second_threshold;
        } else {
            return $default_marker;
        }
    }

    private static function thresholdCompareLtEq(int|float|Carbon $first, int|float|Carbon $second)
    {
        if ($first instanceof Carbon) {
            // same as saying $first <= $second
            return $second->isAfter($first);
        }
        return $first <= $second;
    }

    public static function mapBadge($value, $reverse_map, $default_badge = 'danger')
    {
        foreach ($reverse_map as $badge => $values) {
            if (is_array($values)) {
                if (in_array($value, $values)) {
                    return self::badgeClass($badge);
                }
            } else {
                if ($values == $value) {
                    return self::badgeClass($badge);
                }
            }
        }
        return $default_badge ? self::badgeClass($default_badge) : "";
    }

    public static function isBootstrap5()
    {
        return config('backpack.ui.view_namespace_fallback') == 'backpack.theme-tabler::'
            || config('backpack.ui.view_namespace_fallback') == 'backpack.theme-coreuiv4::';
    }

    public static function isBootstrap4()
    {
        return config('backpack.ui.view_namespace_fallback') == 'backpack.theme-coreuiv2::';
    }

    public static function addBackToParentIndexButton($crud)
    {
        $crud->button('back_to_index')->type('view')->stack('top')->view('crud::buttons.back_to_parent_index')->position('beginning');
    }

    public static function addBackToDashboardButton($crud)
    {
        $crud->button('back_to_index')->type('view')->stack('top')->view('crud::buttons.back_to_dashboard')->position('beginning');
    }

    public static function addAutoRefresh(CrudPanel $crud, $options = null)
    {
        $crud->filter('refresh')
            ->label("Refresh")
            ->name('refresh')->type('select2')
            ->options($options ?? ['0' => 'Disable', '10' => '10 seconds', '30' => '30 seconds', '60' => '1 minute', '300' => '5 minutes', '600' => '10 minutes', '1800' => '30 minutes'])
            ->whenActive(function ($value) {
            });
        Widget::add('refresh_script')
            ->type('script')
            ->content('bl-backpack/js/refresh.js');
    }

    /**
     * @return void
     */
    public static function addFieldPopulateJs(): void
    {
        /*  Add something like this in your page
         <script>
             addPopulateSelect2FromSelect2("client_id", "site_id", function (id) {
                 return "/admin/issue/fetch/sites?client_id=" + id;
             }, {cleared: true, method: 'POST'});
         </script>
         */

        Widget::add('populate_script')
            ->type('script')
            ->content('bl-backpack/js/field_populate.js');
    }

    /**
     * @return void
     */
    public static function addSpacer(CrudPanel $crud, int $size): void
    {
        $crud->field('spacer' . SecurityHelper::random_str(5))->label('')->type('custom_html')->value('')
            ->wrapper(['class' => 'form-group col-md-' . $size]);
    }

    /**
     * @return string
     */
    public static function badgeClass($badge): string
    {
        return (self::isBootstrap5() ? "bg" : "badge") . "-$badge";
    }
    
    public static function bs4() { return self::isBootstrap4(); }
    public static function bs5() { return self::isBootstrap5(); }
    
    /* bs agnostic methods */
    public static function ps() { return self::isBootstrap5() ? "ps" : "pl"; }
    public static function pe() { return self::isBootstrap5() ? "pe" : "pr"; }
    public static function ms() { return self::isBootstrap5() ? "ms" : "ml"; }
    public static function me() { return self::isBootstrap5() ? "me" : "mr"; }
    public static function bg() { return self::isBootstrap5() ? "bg" : "badge"; }

    public static function bpTheme() {
        $theme = config('backpack.ui.view_namespace_fallback');
        if ($theme == 'backpack.theme-tabler::') {
            return 'tabler';
        } else if ($theme == 'backpack.theme-coreuiv4::') {
            return 'coreuiv4';
        } else if ($theme == 'backpack.theme-coreuiv2::') {
            return 'coreuiv2';
        } else {
            return 'unknown';
        }
    }
    
}
