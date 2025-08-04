<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;

class DashboardColumn
{
    use HasRows {
        toArray as toArrayRows;
        component as componentRows;
    }

    public $components = [];

    public int $width;

    public function __construct(int $width, int $offset = 0, string $class = "")
    {
        $this->width = $width;
        $this->offset = $offset;
        $this->class = $class;
    }

    /**
     * Add a component to the column
     *
     * @param DashboardComponent $component
     */
    public function component(?DashboardComponent $component, $component_index = null)
    {
        if($component) {
            if (count($this->components)) {
                if ($component_index === null || $component_index > count($this->components)) {
//                Log::debug($component_index.'vs'.count($this->components));
                    $component_index = count($this->components);
                }
//            Log::debug("Inserting component " . $component->basename . " to index " . $component_index);
                // insert into the array at this index, shifting the rest of the array
                array_splice($this->components, $component_index, 0, [$component]);
            } else {
//            Log::debug("Appending component " . $component->basename. "to index 0");
                $this->components[] = $component;
            }
        }
        return $this;
    }

    /**
     * Add a component to the column at a specific index
     *
     * @param int $index
     * @param DashboardComponent $component
     */
    public function componentAt(int $index, DashboardComponent $component)
    {
        if (isset($this->components[$index])) {
            $this->components[$index] = $component;
        } else {
            $this->components[] = $component;
        }
        return $this;
    }

    public function toArray()
    {
        if ($this->rows) {
            return $this->toArrayRows();
        }
        return [
            'width' => $this->width,
            'offset' => $this->offset,
            'class' => $this->class,
            'components' => array_map(fn($component) => $component->toArray(), $this->components),
        ];
    }
}
