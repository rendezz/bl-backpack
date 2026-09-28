@foreach($content['rows'] as $row)
    <div class="{{ $row['class'] ?? 'row' }} @if(!$loop->first) mt-3 @endif">
        @foreach($row['cols'] as $col)
            <div class="{{ $col['class'] ?? ("col col-md-".($col['width'] ?? 6)." offset-md-".($col['offset'] ?? 0)) }}">
                @if(isset($col['rows']))
                    @include('bl-backpack.pages.dashboard_content', ['content' => $col])
                @else
                    @foreach($col['components'] as $component)
                        @include($component['view'], $component['data'])
                    @endforeach
                @endif
            </div>
        @endforeach
    </div>
@endforeach
