@php
    /*
     * [
     *  'entry' => <model>,
     *  'attribute' => 'attribute_name',
     *  'null_text_label' => '<text if null>', //optional
     *  'limit' => 32, // optional
     *  'nullable' => true/false // optional,
     *  'scope_closest' => 'tr', // update all field_edit records within the scope. (row by default)
     * ]
    */
    $null_text_label ??= null;
    $nullable ??= true;
    $format_value ??= [];
    $limit ??= 32;
@endphp
<div class="field_edit_text field_edit" style="display: flex; align-items: center"
     data-nullable="{{ $nullable ?? true }}"
     data-field="{{ $attribute }}"
     data-field-value="{{ $entry->{$attribute} }}"
     data-field-limit="{{ $limit }}"
     data-entry-id="{{ $entry->getKey() }}"
     data-format-value="{{ $format_value['value'] ?? ("{".$attribute."}") }}"
     data-tooltip="{{ $format_value['tooltip'] ?? null }}"
>
    <span class="display-field-edit"></span>
    <button class="btn btn-xs-baseline btn-outline-info
            data-toggle="tooltip" data-bs-toggle="tooltip" title="Edit">
        <span class="data-field-null" style="display: {{ $entry->{$attribute} ? 'none' : 'unset' }}">{{ $null_text_label }}</span>
        <span><i class="la la-edit"></i></span>
    </button>
    <input type="text" name="text" style="display: none; width: 90%" />
    <div class="{{ \Baseline\Backpack\Helpers\UIHelper::ps() }}-1">
        <div class="update_spinner spinner-grow spinner-grow-sm" style="display: none"><span class="sr-only">Updating...</span></div>
        <div class="update_success" style="display: none; color: rgb(54 165 54)"><i class="la la-check"></i></div>
        <div class="update_error" style="display: none; color: #FF0000"><i class="la la-times"></i></div>
    </div>
</div>

@push('after_scripts')
    <script>
        textFieldEditSetValue('{{ $entry->{$attribute} }}',$('.field_edit_text[data-field={{ $attribute }}]'))
    </script>
@endpush
