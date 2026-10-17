<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 2016-08-23
 * Time: 11:18 PM
 */

namespace App\Http\Requests\Admin;



use Baseline\Backpack\Requests\CreateUpdateRequest;

class TemplateCrudRequest extends CreateUpdateRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function addCommonRules(&$rules): void {
        //$rules['name'] = 'required|max:255';
        //$rules['enabled'] = 'required|boolean';
    }

    public function addCreateRules(&$rules): void {
        //$rules['basename'] = 'required|valid_basename|unique:form,basename,'.request('id','NULL').',id,partner_id,'.PartnerHelper::currentPartnerId();
    }

    public function addUpdateRules(&$rules): void {

    }

    public function messages()
    {
        return [

        ];
    }
}
