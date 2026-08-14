<?php

namespace Baseline\Backpack\Helpers;

class CrudPanelHelper
{
    static function getChildrenButtons(CrudPanel $crudPanel) {
        if ($crudPanel->getOperationSetting('children.buttons.show')) {
            $inline = [];
            $dropdown = [];
            $children = collect(ControllerHelper::getControllerConfigs())->where('parent', $crudPanel->basename)->toArray();
            foreach ($children as $child) {
                if (!MiscHelper::getNestedArrayValuesSafely($child, ['parent_index', 'disabled'])) {
                    if (MiscHelper::getNestedArrayValuesSafely($child, ['parent_index', 'type']) == 'inline') {
                        $inline[] = UIHelper::buildButton($child);
                    } else {
                        $dropdown[] = UIHelper::buildButton($child);
                    }
                }
            }
            uasort($inline, function ($a, $b) {
                return $a['priority'] <=> $b['priority'];
            });
            uasort($dropdown, function ($a, $b) {
                return $a['priority'] <=> $b['priority'];
            });
            return ['dropdown' => $dropdown, 'inline' => $inline];
        }
    }
}