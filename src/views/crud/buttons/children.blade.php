@php($children = collect(\Baseline\Backpack\Helpers\ControllerHelper::getControllerConfigs())->where('parent',$crud->basename)->toArray())
@foreach($children as $child)
    @if(\Baseline\Backpack\Helpers\MiscHelper::getNestedArrayValuesSafely($child,['parent_index','disabled']) !== true)
        <a href="{{ url($crud->route.'/'.$entry->id.'/'.$child['basename']) }}" class="btn btn-sm btn-link"><i
                    class="la {{ $child['icon'] ?? '' }}"></i> {{ \Baseline\Backpack\Helpers\ControllerHelper::getParentIndexLabelFromControllerConfig($child) }}
        </a>
    @endif
@endforeach
