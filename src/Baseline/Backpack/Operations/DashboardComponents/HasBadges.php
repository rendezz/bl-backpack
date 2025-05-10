<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

trait HasBadges
{
    public $badges = [];

    public function badge(?DashboardBadge $badge)
    {
        if($badge) {
            $this->badges[] = $badge;
        }
        return $this;
    }

    public function toArray()
    {
        return [
            'badges' => array_map(fn($badge) => $badge->toArray(), $this->badges),
        ];
    }
}