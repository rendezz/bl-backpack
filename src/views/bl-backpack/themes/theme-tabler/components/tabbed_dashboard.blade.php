@extends("bl-backpack.layout.dashboard")
{{--

$dashboard = [
    'shortcuts' => [
        [
            'basename' => 'shortcut1',
            'view' => 'someview',
            'data' => []
        ]
    ],
    'tabs' => [
        'tab1' => [
            'label' => 'Tab Label',
            'badges' => [
                [
                    'level' => 'danger',
                    'tooltip' => '3 Notifications',
                    'text' => '3',
                    'classes' => [],
                ]
            ],
            'rows' => [
                [
                    'cols' => [
                        [
                            'basename' => 'col1',
                            'width' => '6',
                            'view' => 'baseline.end_user.dashboard.summary',
                            'data' => [
                            ],
                        ]
                    ]
                ]
            ]
        ]
     ],
];

--}}
@section('content')
    <div class="tab-container">
        <div class="nav-tabs-custom">
            <ul class="nav nav-tabs d-print-none" role="tablist">
                @foreach($dashboard['tabs'] as $tab)
                    @if($tab['tabs'] ?? null)
                        <li class="nav-item dropdown" role="presentation">
                            <a class="nav-link dropdown-toggle" data-bs-toggle="dropdown" href="#"
                               role="button" aria-haspopup="true"
                               aria-expanded="false">{!! $tab['label'] !!}@foreach($tab['badges'] ?? [] as $badge)
                                    @include('bl-backpack.components.badge')
                                @endforeach</a>
                            <div class="dropdown-menu">
                                @foreach($tab['tabs'] as $tab2)
                                    <a class="dropdown-item" href="#tab_{{ $tab2['basename'] }}"
                                       data-name="{{ $tab2['basename'] }}"
                                       tab_name="{{ $tab['basename'] }}"
                                       data-bs-toggle="tab">{{ $tab2['label'] }}@foreach($tab2['badges'] ?? [] as $badge)
                                            @include('bl-backpack.components.badge')
                                        @endforeach</a>
                                @endforeach
                            </div>
                        </li>
                    @else
                        <li class="nav-item" role="presentation"><a class="nav-link {{ $loop->first ? 'active' : '' }}"
                                                                    href="#tab_{{ $tab['basename'] }}"
                                                                    data-bs-toggle="tab"
                                                                    tab_name="{{ $tab['basename'] }}"
                                                                    data-name="{{ $tab['basename'] }}">{{ $tab['label'] }} @foreach($tab['badges'] ?? [] as $badge)
                                    @include('bl-backpack.components.badge')
                                @endforeach</a>
                        </li>
                    @endif
                @endforeach
                @if($dashboard['shortcuts'] ?? null)
                    <li class="nav-item {{ \Baseline\Backpack\Helpers\UIHelper::ms() }}-auto" style="float: right;">
                    <span style="display: block; margin: 7px 7px 0px 0px">
                        @foreach($dashboard['shortcuts'] as $shortcut)
                            @include($shortcut['view'],$shortcut['data'])
                        @endforeach
                    </span>
                    </li>
                @endif
            </ul>
            <div class="tab-content">
                @foreach($dashboard['tabs'] as $tab)
                    @php($tabs = $tab['tabs'] ?? null ? $tab['tabs'] : [$tab])
                    @foreach($tabs as $tab2)
                        <div role="tabpanel" class="tab-pane {{ $loop->parent->first ? 'active show' : '' }}"
                             id="tab_{{ $tab2['basename'] }}">
                            @include('bl-backpack.pages.dashboard_content', ['content' => $tab2])
                        </div>
                    @endforeach
                @endforeach
            </div>
        </div>
    </div>
@endsection
