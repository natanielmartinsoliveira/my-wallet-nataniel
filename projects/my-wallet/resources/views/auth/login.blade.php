<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <title>Entrar — Carteira</title>
</head>
<body>
    <h1>Entrar</h1>

    @if ($errors->any())
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="/login">
        @csrf
        <label>E-mail<br><input type="email" name="email" value="{{ old('email') }}"></label><br>
        <label>Senha<br><input type="password" name="password"></label><br>
        <button type="submit">Entrar</button>
    </form>

    <p><a href="/register">Criar conta</a></p>
</body>
</html>
