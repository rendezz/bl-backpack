@if(isset($crud))
    <div id="modal_holder">
        <div></div>
        @foreach($crud->modals as $modal)
            {{ $modal }}
        @endforeach
    </div>
@endif
