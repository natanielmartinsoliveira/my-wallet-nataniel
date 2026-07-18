<!doctype html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <title>Carteira</title>
</head>
<body>
    <h1>Minha carteira</h1>

    <form method="POST" action="/logout">
        @csrf
        <button type="submit">Sair</button>
    </form>

    @if (session('success'))
        <p>{{ session('success') }}</p>
    @endif
    @if (session('error'))
        <p>{{ session('error') }}</p>
    @endif

    <p>Saldo atual: <strong>{{ $wallet->balance }}</strong></p>

    <h2>Depositar</h2>
    <form method="POST" action="/dashboard/deposit">
        @csrf
        <label>Valor<br><input type="text" name="amount"></label>
        <button type="submit">Depositar</button>
    </form>

    <h2>Transferir</h2>
    <form method="POST" action="/dashboard/transfer">
        @csrf
        <label>E-mail do destinatário<br><input type="email" name="to_email"></label><br>
        <label>Valor<br><input type="text" name="amount"></label>
        <button type="submit">Transferir</button>
    </form>

    <h2>Extrato</h2>
    <table>
        <thead>
            <tr><th>Data</th><th>Tipo</th><th>Valor</th><th>Ação</th></tr>
        </thead>
        <tbody>
            @foreach ($entries as $entry)
                <tr>
                    <td>{{ $entry->created_at }}</td>
                    <td>{{ $entry->transaction->type }}</td>
                    <td>{{ $entry->amount }}</td>
                    <td>
                        @if ($entry->transaction->status !== 'reversed' && $entry->transaction->type !== 'reversal')
                            <form method="POST" action="/dashboard/transactions/{{ $entry->transaction_id }}/reverse">
                                @csrf
                                <button type="submit">Estornar</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{ $entries->links() }}
</body>
</html>
