{{--
[
    "count" => 10,
    "icon" => "la la-institution",
    "icon_color" => "bg-success",
    "label" => "Clients",
    "link" => "/admin/client"
]

--}}

<div class="col-md-3 col-sm-6 col-xs-12">
    <div class="card">
        <div class="card-body p-3 d-flex align-items-center">@if(isset($link))<a href="{{ $link }}">@endif<i class="{{ $icon }} {{ $icon_color }} p-3 font-5xl {{ \Baseline\Backpack\Helpers\UIHelper::me() }}-3"></i>@if(isset($link))</a>@endif
            <div>
                <div class="text-value-lg text-success counter-count unity-overview-count">{{ $count }}</div>
                <div class="text-muted text-uppercase font-weight-bold">{{ $label }}</div>
            </div>
        </div>
    </div>
</div>
