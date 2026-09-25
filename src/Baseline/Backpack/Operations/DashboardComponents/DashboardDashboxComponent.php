<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

use Baseline\Backpack\Operations\DashboardComponents\DashboardComponent;
use Baseline\Backpack\Operations\DashboardComponents\HasBadges;

class DashboardDashboxComponent extends DashboardComponent
{
    use HasBadges {
        toArray as toArrayBadges;
    }

    public function __construct(string $title, string $basename, string $body_view, string $footer_view = null, array $data = [], $header_classes = [], $body_classes = ["p-0"], $footer_classes = [], bool $default_footer = true)
    {
        $data['dashbox_title'] = $title;
        $data['dashbox_body_view'] = $body_view;
        $data['dashbox_footer_view'] = $footer_view;
        $data['dashbox_basename'] = $basename;
        $data['dashbox_header_classes'] = $header_classes;
        $data['dashbox_body_classes'] = $body_classes;
        $data['dashbox_footer_classes'] = $footer_classes;
        $data['dashbox_default_footer'] = $default_footer;
        parent::__construct($basename, "bl-backpack.layout.dashbox", $data);
    }

    public function toArray()
    {
        return [
            ...(parent::toArray()),
            ...($this->toArrayBadges())
        ];
    }
}
