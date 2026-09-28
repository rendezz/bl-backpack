@php
    $value = ($column['value'] ?? null) ? (is_callable($column['value']) ? ($column['value'])($entry) : $column['value']) : $entry->{$column['name']};
    if($value === null || $value === '') {
        $value = "<span class='text-muted' style='font-style: italic'>empty</span>";
        $column['escaped'] = false;
    }
    $dependencies = array_combine($column['dependencies'] ?? [], array_map(fn($dep) => $entry->{$dep}, $column['dependencies'] ?? []));
@endphp
<div class="field_edit field_edit2_select2" style="display: flex; position: relative"
     data-nullable="{{ $column['nullable'] ?? true }}"
     data-dependencies="{{ json_encode($dependencies) }}"
     data-field="{{ $column['name'] }}"
     data-field-attribute="{{ $column['attribute'] ?? 'name' }}"
     data-field-label="{{ $column['label'] }}"
     data-field-id="{{ $entry->{$column['name']} }}"
     data-field-key="{{ $entry->getKeyName() }}"
     data-entry-id="{{ $entry->getKey() }}"
     data-field-escaped="{{ $column['escaped'] ?? true }}"
     data-data-source="{{ $column['data_source'] ?? '' }}"
     data-method="{{ $column['method'] ?? 'GET' }}"
     data-ajax-delay="{{ $column['delay'] ?? 500 }}"
     data-tooltip="{{ $on_update['tooltip'] ?? null }}"
>
    <span class="data-field-display"
          @if(isset($settings['tooltip']))
              data-toggle="tooltip" data-bs-toggle="tooltip" title="{{ $settings['tooltip'] }}"
      @endif
    >
        @if($column['escaped'] ?? true)
            {{ Str::limit($value, $column['limit'] ?? 999) }}
        @else
            {!! Str::limit($value, $column['limit'] ?? 999) !!}
        @endif
    </span>
    <div class="dropdown ms-1">
        <button class="btn btn-sm btn-link dropdown-toggle" type="button" id="dropdownMenuButton1"
                data-bs-toggle="dropdown" data-toggle="dropdown" aria-expanded="false"><span
                class="data-field-null"
                style="display: {{ $entry->{$column['name']} ? 'none' : 'unset' }}">{{ $settings['null_text_label'] ?? null }}</span>
        </button>
        <div class="dropdown-menu">
            <div class="form-group backpack-filter mb-0">
                <select class="form-control input-sm select2">
                </select>
            </div>
        </div>
    </div>
    <div class="ms-1" style="display: block; position:absolute; right:0">
        <div class="update_spinner spinner-grow spinner-grow-sm" style="display: none"><span
                class="sr-only">Updating...</span></div>
        <div class="update_success" style="display: none; color: rgb(54 165 54)"><i class="la la-check"></i></div>
        <div class="update_error" style="display: none; color: #FF0000"><i class="la la-times"></i></div>
    </div>
</div>

