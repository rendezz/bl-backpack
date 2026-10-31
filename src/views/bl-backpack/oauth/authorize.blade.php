<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Authorize {{ $client->name }}</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f5f7; display: flex; justify-content: center; padding: 3rem 1rem; }
        .card { background: #fff; padding: 2rem; border-radius: 8px; max-width: 420px; width: 100%; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
        label, input { display: block; width: 100%; box-sizing: border-box; }
        input { padding: .5rem; margin: .25rem 0 1rem; }
        button { padding: .6rem 1.2rem; border: 0; border-radius: 4px; cursor: pointer; }
        .approve { background: #2563eb; color: #fff; }
        .error { color: #b91c1c; margin-bottom: 1rem; }
    </style>
</head>
<body>
<form class="card" method="post" action="{{ route('bl-backpack.oauth.authorize.decision') }}">
    @csrf
    @foreach($params as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <h2>Authorize {{ $client->name }}</h2>
    <p><strong>{{ $client->name }}</strong> wants to access {{ config('bl-backpack.api.name') }} on your behalf:</p>
    <ul>
        @foreach($scopes as $scope => $description)
            <li>{{ $description }}</li>
        @endforeach
    </ul>
    @if($error)
        <div class="error">{{ $error }}</div>
    @endif
    @unless($loggedIn)
        <label for="login">{{ ucfirst($column) }}</label>
        <input id="login" type="text" name="{{ $column }}" value="{{ old($column) }}" required autofocus>
        <label for="password">Password</label>
        <input id="password" type="password" name="password" required>
    @endunless
    <button class="approve" type="submit" name="decision" value="approve">Authorize</button>
    <button type="submit" name="decision" value="deny" formnovalidate>Deny</button>
</form>
</body>
</html>
