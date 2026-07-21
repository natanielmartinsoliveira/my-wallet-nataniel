# My Wallet

Aplicação de carteira financeira desenvolvida em Laravel. O sistema possui cadastro e autenticação de usuários, depósito, transferência, estorno e consulta do extrato.

## Como executar

Copie o arquivo de ambiente e suba os contêineres:

```bash
cp projects/my-wallet/.env.example projects/my-wallet/.env
docker compose up -d --build
```

Execute as migrações:

```bash
docker compose exec -w /var/www/projects/my-wallet php php artisan migrate
```

A aplicação ficará disponível em [http://localhost:8082](http://localhost:8082).

A documentação interativa da API fica disponível em [http://localhost:8082/api/documentation](http://localhost:8082/api/documentation). Use o botão **Authorize** para informar o token retornado pelo cadastro ou login.

## Testes

```bash
docker compose exec -w /var/www/projects/my-wallet php php artisan test
```

Para encerrar o ambiente:

```bash
docker compose down
```

Os detalhes da arquitetura e dos endpoints estão em [`projects/my-wallet/README.md`](projects/my-wallet/README.md).
