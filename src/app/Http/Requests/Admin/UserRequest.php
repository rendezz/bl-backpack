<?php
/**
 * Created by PhpStorm.
 * User: darren
 * Date: 2016-08-23
 * Time: 11:18 PM
 */

namespace App\Http\Requests\Admin;



use Baseline\Backpack\Requests\CreateUpdateRequest;

class UserRequest extends CreateUpdateRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function addCommonRules(&$rules): void {
        $rules['name'] = 'required|max:255';
        $rules['enabled'] = 'required|boolean';
    }

    public function addCreateRules(&$rules): void {
        $rules['email'] = 'required|max:255|unique:users,email';
        $rules['password'] = 'required|confirmed|min:6';
    }

    public function addUpdateRules(&$rules): void {

    }

    public function messages()
    {
        return [

        ];
    }
}
