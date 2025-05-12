@php($parent = collect(\Illuminate\Support\Facades\Route::current()->parameterNames())->last())
<a
    href="{{ url(\Baseline\Backpack\Helpers\RouteHelper::getParsedControllerRoute($parent)) }}"
    class="btn btn-info ladda-button" data-style="zoom-in"><span class="ladda-label"><i class="la la-backward"></i>
            Back to {{ \Illuminate\Support\Str::title(\Baseline\Backpack\Helpers\ControllerHelper::getControllerConfigByBasename($parent)['entity_name_strings'][1] ?? 'Parent') }}
        </span></a>
