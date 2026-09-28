<span
    class="badge ms-1 {{ \Baseline\Backpack\Helpers\UIHelper::bg() }}-{{ $badge['level'] }} noti-badge{{ \Baseline\Backpack\Helpers\UIHelper::bs4() ? '-bs4' : '' }} {{ ($badge['wide'] ?? false) ? 'noti-badge-wide' : '' }}{{ implode(" ",$badge['classes'] ?? []) }}"
    data-toggle="tooltip" data-bs-toggle="tooltip"
    title="{{ $badge['tooltip'] }}">{!! $badge['text'] ?? "<i class='la la-".$badge['icon']."'></i>" !!}</span>
