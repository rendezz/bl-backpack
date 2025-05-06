<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

use Illuminate\Contracts\View\View;

class DashboardComponent
{
    public string $basename;
    public string $view;
    public $data = [];

    public function __construct(?string $basename, string $view, array $data = [])
    {
        $this->data = $data;
        $this->view = $view;
        $this->basename = $basename;
    }

    public function toArray()
    {
        return [
            'basename' => $this->basename,
            'view' => $this->view,
            'data' => $this->data,
        ];
    }
}