# Carteira Financeira

API REST (+ telas web mínimas) de carteira financeira: cadastro, login,
depósito, transferência e estorno, com saldo apoiado por um ledger de
lançamentos auditável.

## Rodando localmente

A partir da raiz do repositório pai (`teste-dev-php`):

```bash
docker compose build
docker compose up -d
docker compose exec php bash
```

Dentro do container:

```bash
cd /var/www/projects/my-wallet
php artisan migrate
php artisan test
```

A aplicação fica disponível em `http://localhost:8082`.

## Documentação da API

O Swagger UI fica disponível em `http://localhost:8082/api/documentation`.
Para testar rotas protegidas, faça cadastro ou login, copie o token retornado e
informe-o no botão **Authorize**.

Para gerar novamente o arquivo OpenAPI após alterar a documentação:

```bash
php artisan l5-swagger:generate
```

Arquivos disponíveis no repositório:

- [Especificação OpenAPI](storage/api-docs/api-docs.json)
- [Coleção Postman](docs/wallet.postman_collection.json)

## Arquitetura

- **Controllers** (`app/Http/Controllers`) fazem só tradução HTTP e
  validação (Form Requests) — nenhuma regra de negócio.
- **Actions** (`app/Domain/Wallet/Actions`) concentram as regras de
  negócio financeiras (`RegisterUser`, `DepositMoney`, `TransferMoney`,
  `ReverseTransaction`), compartilhadas entre a API e as telas web.
- **Ledger**: cada depósito/transferência/estorno grava uma `transaction`
  com uma ou mais `transaction_entries` assinadas (crédito positivo,
  débito negativo). `wallets.balance` é um cache sempre reconstruível a
  partir da soma das entries. Estornar nunca edita histórico — cria uma
  nova transação com as entries invertidas.
- **Exceptions de domínio** (`app/Domain/Wallet/Exceptions`) são mapeadas
  centralmente em `bootstrap/app.php` para respostas JSON
  `{"message": ..., "error_code": ...}`.

## Qualidade e segurança

- **Autenticação e autorização**: a API utiliza tokens do Laravel Sanctum.
  Operações financeiras exigem autenticação e passam por policies que limitam
  o acesso à própria carteira ou às transações das quais o usuário participa.
- **Validação**: os dados de entrada são tratados por Form Requests. Cadastro e
  login possuem rate limit para reduzir tentativas abusivas.
- **Consistência financeira**: depósitos, transferências e estornos são
  executados em transações de banco. As carteiras são bloqueadas com
  `lockForUpdate()` antes da alteração do saldo, evitando condições de corrida.
- **Rastreabilidade**: o saldo é apoiado por um ledger imutável. Estornos criam
  lançamentos inversos em vez de editar o histórico original.
- **Tratamento de erros**: exceções de domínio são convertidas em respostas com
  status HTTP e `error_code` estável. Erros de validação seguem o formato do
  Laravel.
- **Separação de responsabilidades**: controllers cuidam do protocolo HTTP,
  Form Requests validam entradas, policies autorizam ações e classes em
  `app/Domain/Wallet/Actions` implementam os casos de uso.
- **Padrões e SOLID**: a aplicação usa Action, Policy e Dependency Injection.
  Os casos de uso são pequenos e compartilhados entre API e interface web,
  evitando duplicação das regras financeiras.
- **Modelagem**: cada usuário possui uma única carteira. Transações possuem
  lançamentos assinados, participantes, tipo, status e referência para o
  estorno original. Chaves estrangeiras e índice único protegem as relações.

## Endpoints

| Método | Rota | Auth | Descrição |
|---|---|---|---|
| POST | `/api/register` | — | Cria usuário + carteira (saldo 0), retorna token |
| POST | `/api/login` | — | Retorna token Sanctum |
| POST | `/api/logout` | Bearer | Revoga o token atual |
| GET | `/api/wallet` | Bearer | Saldo atual |
| GET | `/api/wallet/transactions` | Bearer | Extrato paginado |
| POST | `/api/wallet/deposit` | Bearer | `{amount}` — deposita |
| POST | `/api/wallet/transfer` | Bearer | `{to_email, amount}` — transfere |
| POST | `/api/transactions/{id}/reverse` | Bearer | Estorna uma transação da qual o usuário participa |

Exemplo de fluxo via curl:

```bash
curl -X POST http://localhost:8082/api/register \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"name":"Ada","email":"ada@example.com","password":"password123"}'

curl -X POST http://localhost:8082/api/wallet/deposit \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "Authorization: Bearer <token>" -d '{"amount":"50.00"}'
```

Telas web equivalentes em `/register`, `/login` e `/dashboard`.

## Testes

```bash
php artisan test
```

Roda contra SQLite em memória (configurado em `phpunit.xml`), sem
dependência do MySQL do Docker.
