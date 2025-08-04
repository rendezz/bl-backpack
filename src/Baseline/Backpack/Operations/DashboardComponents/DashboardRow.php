<?php

namespace Baseline\Backpack\Operations\DashboardComponents;

class DashboardRow
{
    use HasColumns {
        toArray as toArrayColumns;
    }

    public string $class;

    public function __construct(?string $class = null)
    {
        $this->class = $class ?? '';
    }

    public function toArray()
    {
        return [
            'class' => $this->class,
            ...($this->toArrayColumns()),
        ];
    }
}