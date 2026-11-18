<!-- text input -->
@php
    $value = $field['value'] instanceof Closure ? $field['value']($entry) : $field['value'];
    if(isset($field['options']) && ($field['options'][$field['value']] ?? null)) {
        $value = $field['options'][$field['value']];
    }
@endphp
@include('crud::fields.inc.wrapper_start')
    <label>{!! $field['label'] !!}</label>
    @include('crud::fields.inc.translatable_icon')
    <div class="pt-2 ps-2">
        {{ $value }}{{ (array_key_exists('suffix', $field) ? $field['suffix'] : '') }}
    </div>

    {{-- HINT --}}
    @if (isset($field['hint']))
        <p class="help-block">{!! $field['hint'] !!}</p>
    @endif
@include('crud::fields.inc.wrapper_end')

