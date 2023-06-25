<?php


namespace Baseline\Backpack\Responses;


class SuccessResponse extends ApiResponse
{
    public function __construct() {
        $this->status = 200;
        $this->json['success'] = true;
    }
    
}
