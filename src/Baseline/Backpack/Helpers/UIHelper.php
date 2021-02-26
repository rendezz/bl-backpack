<?php


namespace Baseline\Backpack\Helpers;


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
        $crud->scriptlets[] = "\$(function() { \$('#crudTable').on('draw.dt',function() { $javascript }); })";
    }

    public static function makeListRowClickable($crud, $pre_id_url, $post_id_url = "", $target = "_self")
    {
        self::addJsOnListDraw($crud, view('baseline.js.make_row_clickable', ['pre_id_url' => $pre_id_url, 'post_id_url' => $post_id_url, 'target' => $target]));
        $crud->addButtonFromView('line', 'row_click', 'row_click', 'end');
    }

    public static function addLoaderToSave($crud, $title = null, $text = null, $icon = null)
    {
        $crud->scriptlets[] = view('baseline.js.add_loader_to_save', ['title' => $title, 'text' => $text, 'icon' => $icon]);
    }
}
