<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

use Illuminate\Support\Facades\Log;

trait HasRows
{
    public $rows = [];

    /* special function to add a component hide the first row and column */
    public function component(?DashboardComponent $component, $row = null, $col = null, $component_index = null)
    {
        if($component) {
            if (count($this->rows)) {
                if ($row === null || $row >= count($this->rows)) {
                    $row = count($this->rows);
                }
//            Log::debug("Adding component " . $component->basename . " to row " . $row);
                $this->rows[$row]->component($component, $col, $component_index);
            } else {
//            Log::debug("Appending row " . $component->basename. " to row 0");
                $this->rows[] = (new DashboardRow())->component($component, $col, $component_index);
            }
        }
        return $this;
    }

    /* special function to add a column hide the first row */
    public function col(?DashboardColumn $column)
    {
        if($column) {
            if ($this->rows) {
                $this->rows[0]->col($column);
            } else {
                $this->rows[] = (new DashboardRow())->col($column);
            }
        }
        return $this;
    }

    public function row(?DashboardRow $row)
    {
        if($row) {
            $this->rows[] = $row;
        }
        return $this;
    }

    public function rowAt(?int $index): DashboardRow
    {
        // attempts to get a row at the given index, otherwise adds one
        return $this->rows[$index] ?? $this->rows[count($this->rows) - 1] ?? ($this->rows[] = new DashboardRow());
    }

    public function toArray()
    {
        return ['rows' => array_map(fn($row) => $row->toArray(), $this->rows)];
    }
}