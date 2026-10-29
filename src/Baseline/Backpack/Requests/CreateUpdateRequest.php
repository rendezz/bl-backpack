<?php

namespace Baseline\Backpack\Requests;

use Baseline\Backpack\Helpers\RouteHelper;
use Illuminate\Foundation\Http\FormRequest;

abstract class CreateUpdateRequest extends FormRequest
{
    use JsonApiInputFormat;

    public function rules(){
        if(RouteHelper::is_create()) {
            return $this->getCreateRules();
        }
        if(RouteHelper::is_update()) {
            return $this->getUpdateRules();
        }
        return [];
    }

    public function getCreateRules() {
        $rules = [];
        $this->addCommonRules($rules);
        $this->addCreateRules($rules);
        return $rules;
    }

    public function getUpdateRules() {
        $rules = [];
        $this->addCommonRules($rules);
        $this->addUpdateRules($rules);
        return $rules;
    }

    abstract public function addCreateRules(& $rules): void;

    abstract public function addUpdateRules(& $rules): void;

    abstract public function addCommonRules(& $rules): void;
}