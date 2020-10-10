@php($children = collect(\Baseline\Backpack\Helpers\ControllerHelper::getControllerConfigs())->where('parent',$crud->basename)->toArray())
@foreach($children as $child)
<a href="{{ url($crud->route.'/'.$entry->id.'/'.$child['basename']) }}" class="btn btn-sm btn-link"><i
        class="la {{ $child['icon'] ?? '' }}"></i> {{ implode(" ",array_map('ucfirst',explode(" ",$child['entity_name_strings'][1]))) }}
</a>
@endforeach
