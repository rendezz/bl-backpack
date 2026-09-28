<div class="card mb-3">
    <div
        class="card-header {{ implode(" ",$dashbox_header_classes ?? []) }} with-border d-flex justify-content-between align-items-center">
        <h5 class="card-title m-0">{!! $dashbox_title ?? "No Title" !!}
            @foreach($component['badges'] ?? [] as $badge)
                @include('bl-backpack.components.badge')
            @endforeach</h5>
        <span class="{{ \Baseline\Backpack\Helpers\UIHelper::ms() }}-1">
            @if ( $crud->buttons()->where('stack', 'dashbox')->count())
                @include('crud::inc.button_stack', ['stack' => 'dashbox', 'crudTableId' => $crud->basename.'.dashboard.'.$dashbox_basename])
            @endif
            @if ( $crud->buttons()->where('stack', 'dashbox.'.$dashbox_basename)->count())
                @include('crud::inc.button_stack', ['stack' => 'dashbox.'.$dashbox_basename])
            @endif
        </span>
        <div class="card-tools" style="margin-left: auto;">
            @if($create_url ?? null)
                <a href="{!! $create_url !!}" class="btn dashbox-create btn-sm btn-outline-primary"
                   data-toggle="tooltip" data-bs-toggle="tooltip" title="Create {{ $dashbox_title ?? "" }}"
                ><span><i class="la la-plus"></i></span></a>
            @endif
            @if($edit_url ?? null)
                <a href="{!! $edit_url !!}" class="btn dashbox-edit btn-sm btn-outline-primary"
                   data-toggle="tooltip" data-bs-toggle="tooltip" title="Edit {{ $dashbox_title ?? "" }}"
                ><span><i class="la la-edit"></i></span></a>
            @endif
            @if($list_url ?? null)
                <a href="{!! $list_url !!}" class="btn dashbox-list btn-sm btn-outline-primary"
                   data-toggle="tooltip" data-bs-toggle="tooltip" title="List {{ $dashbox_title ?? "" }}"
                ><span><i class="la la-list"></i></span></a>
            @endif
        </div>
    </div>
    <div class="card-body {{ implode(" ",$dashbox_body_classes ?? []) }} collapse show">
        @include($dashbox_body_view)
    </div>
    @if(isset($dashbox_footer_view) || $dashbox_default_footer)
        <div class="card-footer {{ implode(" ",$dashbox_footer_classes ?? []) }}">
            @if($dashbox_footer_view)
                @include($dashbox_footer_view)
            @else
                <div class="card-tools" style="float:right;">
                    @if($create_url ?? null)
                        <a href="{!! $create_url !!}" class="btn dashbox-create btn-sm btn-outline-primary"
                           data-toggle="tooltip" data-bs-toggle="tooltip" title="Create {{ $dashbox_title ?? "" }}"
                        ><span><i class="la la-plus"></i></span></a>
                    @endif
                    @if($edit_url ?? null)
                        <a href="{!! $edit_url !!}" class="btn dashbox-edit btn-sm btn-outline-primary"
                           data-toggle="tooltip" data-bs-toggle="tooltip" title="Edit {{ $dashbox_title ?? "" }}"
                        ><span><i class="la la-edit"></i></span></a>
                    @endif
                    @if($list_url ?? null)
                        <a href="{!! $list_url !!}" class="btn dashbox-list btn-sm btn-outline-primary"
                           data-toggle="tooltip" data-bs-toggle="tooltip" title="List {{ $dashbox_title ?? "" }}"
                        ><span><i class="la la-list"></i></span></a>
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>

@once
    @push('after_scripts')
        <script>
            $(function () {
                $('a[data-dashbox]').on('click', function (e) {
                    e.stopPropagation();
                });
                $('a.dashbox-list').on('click', function (e) {
                    e.stopPropagation();
                });
            });
        </script>
    @endpush
@endonce
