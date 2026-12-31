<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Two Factor Authentication</title>
    <style>
        body { font-family: sans-serif; max-width: 24rem; margin: 4rem auto; padding: 0 1rem; }
        label { display: block; margin-top: 1.5rem; }
        input { width: 100%; padding: .5rem; margin: .5rem 0; box-sizing: border-box; font-size: 1rem; }
        button { padding: .5rem 1rem; font-size: 1rem; }
        .error { color: #b00020; }
    </style>
</head>
<body>
    <h1>Two Factor Authentication</h1>

    @foreach ($errors->all() as $error)
        <p class="error">{{ $error }}</p>
    @endforeach
    @if (session('error'))
        <p class="error">{{ session('error') }}</p>
    @endif

    <form action="{{ route('admin.2faVerify') }}" method="POST">
        @csrf
        <label for="one_time_password">Code from your authenticator app</label>
        <input id="one_time_password" name="one_time_password" type="text" inputmode="numeric" autocomplete="one-time-code" required autofocus>
        <button type="submit">Confirm</button>
    </form>

    <form action="{{ route('admin.2fa.recovery-code.verify') }}" method="POST">
        @csrf
        <label for="recovery_code">Or a recovery code</label>
        <input id="recovery_code" name="recovery_code" type="text" autocomplete="off" required>
        <button type="submit">Use recovery code</button>
    </form>

    <form action="{{ route('logout') }}" method="POST" style="margin-top: 2rem">
        @csrf
        <button type="submit">Log out</button>
    </form>
</body>
</html>
