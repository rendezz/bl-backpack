@if ($crud->hasAccess('popup'))
    <button type="button" class="btn btn-link" data-toggle="modal" data-target="#modal-popup"> <i class="la la-lg la-eye"></i> &nbsp;&nbsp;View</button>
    @include_once('baseline.crud.popup_modal')
@endif
