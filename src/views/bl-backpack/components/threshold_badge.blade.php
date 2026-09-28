<span
    class="badge {{ \Baseline\Backpack\Helpers\UIHelper::getThresholdBadge($value, $first_threshold, $second_threshold, $reverse ?? false) }}"
    @if($tooltip ?? null)
        data-toggle="tooltip" data-bs-toggle="tooltip" title="{{ $tooltip }}"
    @elseif($threshold_tooltips ?? null)
        data-toggle="tooltip" data-bs-toggle="tooltip" title="{{ \Baseline\Backpack\Helpers\UIHelper::getThresholdMarker($value, $first_threshold, $second_threshold, $threshold_tooltips[($reverse ?? false) ? 2 : 0], $threshold_tooltips[1], $threshold_tooltips[($reverse ?? false) ? 0 : 2]) }}"
    @endif
>{{ $display_value ?? $value }}</span>
