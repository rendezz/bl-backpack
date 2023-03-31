@include('crud::fields.inc.wrapper_start')
@php($current = old($field['name']) ? old($field['name']) : ($field['value'] ?? []))
<label>{!! $field['label'] !!}</label>
@if(isset($field['prefix']) || isset($field['suffix']))
    <div class="input-group"> @endif
        @if(isset($field['prefix']))
            <div class="input-group-prepend"><span class="input-group-text">{!! $field['prefix'] !!}</span></div>
        @endif
        <select data-type="tags" name="{{ $field['name'] }}[]" class="form-control" multiple="multiple" data-seperators="{{ $field['seperators'] ?? ', ' }}">
            @if(isset($entry) && ($current ?? []))
                @foreach($current as $tag)
                    <option selected="selected">{{ $tag }}</option>
                @endforeach
            @endif
            @foreach(array_diff($field['tags'] ?? [],$current ?? []) as $tag)
                <option>{{ $tag }}</option>
            @endforeach
        </select>
        @if(isset($field['suffix']))
            <div class="input-group-append"><span class="input-group-text">{!! $field['suffix'] !!}</span></div>
        @endif
        @if(isset($field['prefix']) || isset($field['suffix'])) </div>
@endif
{{-- HINT --}}
@if (isset($field['hint']))
    <p class="help-block">{!! $field['hint'] !!}</p>
@endif
@include('crud::fields.inc.wrapper_end')


@push('crud_fields_scripts')
    @loadOnce('tagsCode')
    <script>
        $(function () {
            $("select[data-type=tags]").each(function () {
                $(this).select2({
                    tags: true,
                    tokenSeparators: $(this).data('seperators').split(''),
                    width: '100%',
                });
            });
        });
    </script>
    @endLoadOnce
@endpush
