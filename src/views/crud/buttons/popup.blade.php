@if ($crud->hasAccess('popup'))
    <button type="button" class="btn btn-link btn-sm" data-toggle="modal" data-target="#modal-popup"> <i class="la la-eye"></i> &nbsp;&nbsp;View</button>
    @include_once('baseline.crud.popup_modal')
@endif
