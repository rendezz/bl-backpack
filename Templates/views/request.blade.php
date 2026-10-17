{!! '<?php' !!}

namespace {{ \Baseline\Backpack\Build\CreateTool::moduleOrBaseNamespace("App\Http\Requests\Admin", $module) }};

use Baseline\Backpack\Requests\CreateUpdateRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class {{ $model }}Request extends CreateUpdateRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function addCommonRules(&$rules): void {
@foreach($fields ?? [] as $field)
@if($field == 'enabled')
        $rules['{{ $field }}'] = 'required|boolean';
@elseif($field == 'basename')
@elseif(Str::contains(strtolower($field),'phone'))
        $rules['{{ $field }}'] = 'required|phone:AUTO,'.implode(',',config('bl-backpack.validation.numbers_supported',[])).'|max:255';
@elseif(Str::contains(strtolower($field),'mail'))
        $rules['{{ $field }}'] = 'required|email:rfc,dns';
@elseif(Str::contains(strtolower($field),'location'))
        $rules['location'] = 'required|json';
@elseif(Str::endsWith($field,'_on'))
        $rules['{{ $field }}'] = 'required|date';
@elseif(Str::endsWith($field,'_at'))
        $rules['{{ $field }}'] = 'required|datetime';
@else
        $rules['{{ $field }}'] = 'required|max:255';
@endif
@endforeach
    }

    public function addCreateRules(&$rules): void {
@if(in_array('basename',$fields ?? []))
        $rules['basename'] = ['required','min:2','max:100','valid_basename',Rule::unique('{{ $table }}')->where(fn ($query) =>
@if($route_parent ?? null)
            $query->where('{{ $route_parent }}_id', request()->input('{{ $route_parent }}_id'))
@else
            $query->where('partner_id', PartnerHelper::currentPartnerId())
@endif
        //
        )];
@endif
    }

    public function addUpdateRules(&$rules): void {

    }

    public function messages()
    {
        return [
@foreach($fields ?? [] as $field)
    @if(Str::contains(strtolower($field),'phone'))
        '{{ $field }}.phone' => 'Please enter a valid phone number',
    @endif
@endforeach
        ];
    }
}
