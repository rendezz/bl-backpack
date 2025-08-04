@extends("bl-backpack.layout.dashboard")

@section('content')
    @include('bl-backpack.pages.dashboard_content', ['content' => $dashboard])
@endsection
