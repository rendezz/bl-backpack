<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

use Illuminate\Support\Facades\Log;

trait HasColumns
{
    public $cols = [];

    /* special function to add a component hide the first row and column */
    public function component(?DashboardComponent $component, $col = null, $component_index = null)
    {
        if($component) {
            if (count($this->cols)) {
                if ($col === null || $col >= count($this->cols)) {
                    $col = count($this->cols);
                }
//            Log::debug("Adding component " . $component->basename . " to column " . $col);
                $this->cols[$col]->component($component, $component_index);
            } else {
//            Log::debug("Appending component " . $component->basename. "to column 0");
                $this->cols[] = (new DashboardColumn(12))->component($component, $component_index);
            }
        }
        return $this;
    }

    public function col(?DashboardColumn $column)
    {
        if($column) {
            $this->cols[] = $column;
        }
        return $this;
    }

    public function colAt(?int $index): DashboardColumn
    {
        return $this->cols[$index] ?? $this->cols[count($this->cols) - 1] ?? ($this->cols[] = new DashboardColumn());
    }

    public function toArray()
    {
        return [
            'cols' => array_map(fn($col) => $col->toArray(), $this->cols),
        ];
    }
}