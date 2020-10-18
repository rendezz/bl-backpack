<?php


namespace Baseline\Backpack\Responses;


use Illuminate\Contracts\Support\Jsonable;

class ApiResponse implements Jsonable
{
    protected $json = [];

    public function toJson($options = 0)
    {
        return json_encode($this->json);
    }

}
