{{--
[
    "count" => 10,
    "icon" => "la la-institution",
    "icon_color" => "bg-success",
    "label" => "Clients",
    "link" => "/admin/client"
]

--}}

<div class="col-sm-6 col-lg-3">
    <div class="card card-sm">
        <div class="card-body">
            @if(isset($link))<a href="{{ $link }}" class="text-decoration-none">@endif
            <div class="row align-items-center">
                <div class="col-auto">
                    <span class="{{ $icon_color }} text-white avatar avatar-square">
                        <i class="{{ $icon }} p-3 fs-1"></i>
                    </span>
                </div>

                <div class="col">
                    <div class="fw-medium unity-overview-count">{{ $count }}</div>
                    <div class="text-secondary">{{ $label }}</div>
                </div>
            </div>
            @if(isset($link))</a>@endif
        </div>
    </div>
</div>
