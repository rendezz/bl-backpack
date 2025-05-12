@php($parent = collect(\Illuminate\Support\Facades\Route::current()->parameterNames())->last())
<a
    href="{{ url(\Baseline\Backpack\Helpers\RouteHelper::getParsedControllerRoute($parent,"{".$parent."}/dashboard")) }}"
    class="btn btn-info ladda-button" data-style="zoom-in"><span class="ladda-label"><i class="la la-backward"></i>
            Back to Dashboard
        </span></a>
