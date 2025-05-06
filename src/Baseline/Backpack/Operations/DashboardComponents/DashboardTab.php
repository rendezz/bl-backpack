<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

use App\Helpers\SiteHelper;
use App\Models\Site;
use Baseline\Backpack\Helpers\BlBackpackHelper;
use Baseline\Backpack\Helpers\MiscHelper;

class DashboardTab
{
    use HasRows {
        toArray as toArrayRows;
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
        ];
    }
}