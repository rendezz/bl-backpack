<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

use App\Helpers\SiteHelper;
use App\Models\Site;
use Baseline\Backpack\Helpers\BlBackpackHelper;
use Baseline\Backpack\Helpers\MiscHelper;

class DashboardTab
{
    use HasRows {
        HasRows::toArray as toArrayRows;
    }

    use HasBadges {
        HasBadges::toArray as toArrayBadges;
    }
    
    public $label;
    public $basename;

    public function __construct(string $label, string $basename = null)
    {
        $this->label = $label;
        $this->basename = $basename ?? BlBackpackHelper::transformToBasename($label, 16, false, "_", false);
    }


    public function toArray()
    {
        return [
            'label' => $this->label,
            'basename' => $this->basename,
            ...($this->toArrayRows()),
            ...($this->toArrayBadges()),
        ];
    }
}
