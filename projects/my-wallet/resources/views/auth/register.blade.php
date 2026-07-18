<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <title>Cadastro — Carteira</title>
</head>
<body>
    <h1>Cadastro</h1>

    @if ($errors->any())
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="/register">
        @csrf
        <label>Nome<br><input type="text" name="name" value="{{ old('name') }}"></label><br>
        <label>E-mail<br><input type="email" name="email" value="{{ old('email') }}"></label><br>
        <label>Senha<br><input type="password" name="password"></label><br>
        <button type="submit">Cadastrar</button>
    </form>

    <p><a href="/login">Já tenho conta</a></p>
</body>
</html>
