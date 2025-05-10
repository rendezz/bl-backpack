<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

use App\Helpers\SiteHelper;
use App\Models\Site;
use Baseline\Backpack\Helpers\BlBackpackHelper;
use Baseline\Backpack\Helpers\MiscHelper;

class DashboardMultiTab
{
    use HasBadges {
        HasBadges::toArray as toArrayBadges;
    }
    
    public $basename;
    public $tabs = [];
    public $label;

    public function __construct(string $label, string $basename)
    {
        $this->label = $label;
        $this->basename = $basename;
    }

    public function tab(?DashboardTab $tab)
    {
        if($tab) {
            $this->tabs[] = $tab;
        }
        return $this;
    }

    public function toArray()
    {
        return [
            'label' => $this->label,
            'basename' => $this->basename,
            'tabs' => array_map(fn($tab) => $tab->toArray(), $this->tabs),
            ...($this->toArrayBadges())
        ];
    }
}
