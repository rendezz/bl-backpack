<?php

namespace App\Http\Requests\Admin;

use Baseline\Backpack\Requests\CreateUpdateRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TenantRequest extends CreateUpdateRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function addCommonRules(&$rules): void {
        $rules['name'] = 'required|max:255';
        $rules['location'] = 'required|json';
        $rules['telephone'] = 'required|phone:AUTO,'.implode(',',config('bl-backpack.validation.numbers_supported',[])).'|max:255';
        $rules['email'] = 'required|email:rfc,dns';
    }

    public function addCreateRules(&$rules): void {
        //$rules['basename'] = 'required|valid_basename|unique:form,basename,'.request('id','NULL').',id,partner_id,'.PartnerHelper::currentPartnerId();
    }

    public function addUpdateRules(&$rules): void {

    }

    public function messages()
    {
        return [
                'telephone.phone' => 'Please enter a valid phone number',
                ];
    }
}
