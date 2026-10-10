@extends(backpack_view('blank'))

@php
    $defaultBreadcrumbs = [
      trans('backpack::crud.admin') => url(config('backpack.base.route_prefix'), 'dashboard'),
      $crud->entity_name_plural => url($crud->route),
      trans('backpack::crud.preview') => false,
    ];

    // if breadcrumbs aren't defined in the CrudController, use the default breadcrumbs
    $breadcrumbs = $breadcrumbs ?? $defaultBreadcrumbs;
@endphp

@push("after_styles")
    <link rel="stylesheet" href="{{ asset('bl-backpack/css/dashboard.css') }}">
@endpush

@push('after_scripts')
    <script>
        $(function () {
            let selectedTab = (window.location.hash ?? "-").substring(1);
            if (selectedTab) {
                $('.nav-tabs a[href="#tab_' + selectedTab + '"]').tab('show');
            }
        });
    </script>
@endpush

@section('header')
    <section class="container-fluid d-print-none" style="height:50px; align-content: center;">
        @if(isset($nav))
            @include($nav.'.nav')
        @endif
        <h2>
            <span><a href="/{{ $dashboard_back_arrow_route ?? $crud->route }}"
                     data-toggle="tooltip" data-bs-toggle="tooltip"
                     title="{{ $dashboard_back_arrow_text ?? "Back to list" }}"><i
                        class="la la-arrow-left"></i></a></span>
            <span class="text-capitalize">{!! $crud->getHeading() ?? $crud->entity_name_plural !!}</span>
            @if ( $crud->buttons()->where('stack', 'top')->count())
                @include('crud::inc.button_stack', ['stack' => 'top'])
            @endif
{{--            @foreach(\App\Helpers\BadjrTutorialHelper::getBadjrTutorials($crud->basename.".".$crud->getOperation()) as $tutorial)--}}
{{--                @include('baseline.badjr_tutorial.large_button', ['tutorial' => $tutorial])--}}
{{--            @endforeach--}}
{{--            @include('baseline.badjr_tutorial.add_tutorial_large')--}}
{{--            <small>{!! $crud->getSubheading() ?? mb_ucfirst(trans('backpack::crud.preview')).' '.$crud->entity_name !!}.</small>--}}
        </h2>
    </section>
@endsection
