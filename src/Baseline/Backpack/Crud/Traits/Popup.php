<?php

namespace Baseline\Backpack\Crud\Traits;

trait Popup
{
    /**
     * Gets the popup template.
     *
     * @return string name of the template file
     */
    public function getPopupView()
    {
        return $this->get('popup.view') ?? 'crud::popup';
    }
}
