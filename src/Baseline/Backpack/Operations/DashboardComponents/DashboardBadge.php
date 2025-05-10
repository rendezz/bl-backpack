<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

class DashboardBadge
{
    public string $level;
    public ?string $tooltip;
    public ?string $text;
    public ?string $icon;
    public array $classes = [];
    public bool $wide = false;

    public function __construct($level, $text = null, $icon = null, $classes = [], $tooltip = null, $wide = false)
    {
        $this->level = $level;
        $this->tooltip = $tooltip;
        $this->text = $text;
        $this->icon = $icon;
        $this->classes = $classes;
        $this->wide = $wide;
    }

    public function toArray()
    {
        return [
            'level' => $this->level,
            'tooltip' => $this->tooltip,
            'text' => $this->text,
            'classes' => $this->classes ?? [],
            'icon' => $this->icon,
            'wide' => $this->wide,
        ];
    }
}