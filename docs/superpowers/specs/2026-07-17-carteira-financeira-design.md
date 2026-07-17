# Carteira Financeira — Design

Data: 2026-07-17
Status: Aprovado para implementação

## Contexto

Teste técnico para dev PHP/Laravel: construir uma "carteira financeira" onde
usuários se cadastram, autenticam, depositam e transferem saldo entre si, com
suporte a estorno de operações. Avaliação foca em segurança, código limpo,
arquitetura, tratamento de erros, modelagem de dados e conhecimento de
padrões (SOLID).

O ambiente Docker do repositório pai (`docker-compose.yml`, `php.dockerfile`,
`confs/servers/server.conf`) já está preparado para rodar uma app Laravel
via nginx + php-fpm + MySQL. Um projeto Laravel 12 (`laravel/laravel`, PHP
^8.2, instalado localmente com PHP 8.3) já foi criado em
`projects/my-wallet` — vazio de lógica de negócio, apenas o skeleton
padrão. Existe também um `projects/example-app` mais antigo, não utilizado
neste teste (será deixado intocado).

Um arquivo `Insomnia_2025-01-24.json` na raiz do repo contém uma coleção de
um teste anterior não relacionado ("fornecedores") — serve apenas de
referência de convenção (login/register via `Accept: application/json`,
Sanctum bearer token), não define os endpoints deste projeto.

**Restrições operacionais**:

1. O ambiente onde este código é escrito não tem PHP, Composer funcional
   nem Docker CLI acessíveis. Todo o código é escrito "a frio", sem rodar
   `artisan`, `composer require/install` ou `docker compose up`. O usuário
   roda os containers e a suíte de testes no seu WSL/Docker e reporta
   falhas para correção.
2. A raiz do repositório pai (`docker-compose.yml`, `php.dockerfile`,
   `confs/`) está em modo somente-leitura neste ambiente (restrição de
   permissão do compartilhamento WSL↔Windows). `projects/my-wallet/` é
   totalmente gravável e é tratado como o repositório git de trabalho desta
   entrega. As 3 alterações necessárias na raiz (ver seção Infraestrutura)
   são entregues como conteúdo pronto para o usuário colar manualmente.

## Objetivo

Entregar uma API REST (Sanctum) + telas web mínimas (Blade, sessão) que
cobrem: cadastro, login, depósito, transferência, estorno e extrato, com
persistência em ledger auditável no MySQL do compose.

## Fora de escopo

- Múltiplas moedas.
- Notificações (email/push) de transações.
- Painel administrativo.
- Observabilidade avançada (métricas/tracing) — fica só logging padrão do
  Laravel.
- Idempotency-Key em requisições de API (mencionado como possível evolução,
  não implementado).

## Infraestrutura (ajustes necessários — aplicados manualmente pelo usuário)

- `docker-compose.yml`: serviço `php` passa a usar `php:8.3-fpm` e o
  `entrypoint`/`command` aponta para `/var/www/projects/my-wallet` em vez de
  `example-app`.
- `php.dockerfile`: `FROM php:8.3-fpm`.
- `confs/servers/server.conf`: `root /var/www/projects/my-wallet/public;`.
- `projects/my-wallet/.env` (gravável, ajustado diretamente):
  `DB_CONNECTION=mysql`, `DB_HOST=db`, `DB_PORT=3306` (porta interna do
  container, não a `3308` exposta ao host), `DB_DATABASE=test_db`,
  `DB_USERNAME=devuser`, `DB_PASSWORD=devpass`,
  `APP_URL=http://localhost:8082`.
- `composer.json` do projeto ganha `laravel/sanctum` como dependência
  (adicionado manualmente ao require, já que não há como rodar
  `composer require` aqui — o usuário roda `composer install` para
  materializar o `vendor/` e atualizar o `composer.lock`).
- `projects/example-app` não é tocado.

## Arquitetura

Camadas dentro do Laravel padrão:

- **Controllers** (`app/Http/Controllers`) — tradução HTTP ↔ Actions,
  validação via Form Requests, sem lógica de negócio.
- **Actions/Services** (`app/Domain/Wallet/Actions`) — regras de negócio
  puras: `DepositMoney`, `TransferMoney`, `ReverseTransaction`. Recebem
  modelos/DTOs, retornam modelos/DTOs, lançam exceptions de domínio.
  Testáveis isoladamente (unit tests), sem depender do ciclo HTTP.
- **Models/Eloquent** — persistência (`User`, `Wallet`, `Transaction`,
  `TransactionEntry`).
- **Policies** — autorização (`WalletPolicy`, `TransactionPolicy`).
- **Exceptions de domínio** — mapeadas centralmente para respostas HTTP no
  exception handler.

Motivo: separar regra de negócio financeira de HTTP permite testar as
Actions sem subir rotas, e trocar a camada de apresentação (API/Web) sem
duplicar lógica — ambas chamam as mesmas Actions.

## Modelagem de dados

```
users
  id, name, email (unique), password (hash), timestamps

wallets
  id, user_id (unique, FK users), balance DECIMAL(15,2) default 0, timestamps
  -- balance é um cache derivado do ledger, mantido consistente em
  -- transação de banco + lock; nunca é a fonte de verdade isolada.

transactions
  id, type ENUM(deposit, transfer, reversal), status ENUM(completed, reversed),
  initiated_by_user_id (FK users), reversed_transaction_id (nullable, FK
  transactions.id, self-referencing), created_at, updated_at

transaction_entries
  id, transaction_id (FK transactions), wallet_id (FK wallets),
  amount DECIMAL(15,2) -- assinado: positivo = crédito, negativo = débito
  timestamps
```

Regras:

- Depósito → 1 `transaction` (type=deposit) + 1 `transaction_entry`
  (+amount na wallet).
- Transferência → 1 `transaction` (type=transfer) + 2 `transaction_entries`
  (-amount na wallet origem, +amount na wallet destino).
- Estorno → nova `transaction` (type=reversal,
  reversed_transaction_id=original.id) com entries invertidas das da
  original; a `transaction` original tem `status` atualizado para
  `reversed` (impede estorno duplicado). O saldo (`wallets.balance`) é
  recalculado pelas mesmas regras de débito/crédito.
- `wallets.balance` é sempre reconstruível como
  `SUM(transaction_entries.amount) WHERE wallet_id = ...` — usado em teste
  de integridade/seed, não no caminho quente.

## Regras de negócio

- **Transferência**: dentro de `DB::transaction()`, lock pessimista
  (`lockForUpdate`) nas duas wallets envolvidas, sempre na ordem crescente
  de `wallet.id` (evita deadlock entre transferências concorrentes e
  opostas). Verifica `balance >= amount` da wallet de origem; insuficiente
  → `InsufficientBalanceException` (HTTP 422). Não pode transferir para si
  mesmo.
- **Depósito**: soma ao saldo atual da própria wallet autenticada,
  independentemente do saldo (inclusive negativo) — sem checagem de limite.
- **Estorno**: remetente OU destinatário da transação original (usuário
  autenticado deve ser um dos dois) pode solicitar, sem prazo. Bloqueado se
  `status = reversed` → `TransactionAlreadyReversedException` (409). Não é
  permitido estornar uma transação do tipo `reversal` (evita cadeia
  infinita). Pode deixar saldo negativo — é esperado.
- Todos os valores são `DECIMAL(15,2)`; nunca usar float em cálculos (usar
  string/bcmath ou o tipo decimal do Eloquent) para evitar erro de
  arredondamento.

## Endpoints

Autenticação (web = sessão + CSRF; API = Sanctum bearer token; mesmos
Controllers/Actions por trás):

- `POST /register`, `POST /api/register`
- `POST /login`, `POST /api/login` (API retorna token Sanctum)
- `POST /logout`, `POST /api/logout` (revoga token atual)

Carteira (autenticado):

- `GET /api/wallet` — saldo atual
- `GET /api/wallet/transactions` — extrato paginado (entries da wallet do
  usuário)
- `POST /api/wallet/deposit` `{amount}`
- `POST /api/wallet/transfer` `{to_email, amount}`
- `POST /api/transactions/{transaction}/reverse`

Web: `GET /dashboard` — tela única com saldo, extrato e formulários de
depósito/transferência/estorno, chamando os mesmos Actions internamente
(sem duplicar regra de negócio).

## Tratamento de erros

Exceptions de domínio dedicadas, capturadas no `bootstrap/app.php`
(exception handler do Laravel 12) e traduzidas para JSON consistente
(`{"message": ..., "error_code": ...}`) nas rotas de API, e mensagens
flash/validation errors nas rotas web:

- `InsufficientBalanceException` → 422
- `TransactionAlreadyReversedException` → 409
- `UnauthorizedReversalException` (usuário não é remetente/destinatário) →
  403
- `SelfTransferException` (transferir para a própria wallet) → 422
- Validação de entrada via Form Requests (`amount` numérico > 0,
  `to_email` existe e é diferente do usuário autenticado) → 422 padrão do
  Laravel.

## Segurança

- Senhas com hash bcrypt (`BCRYPT_ROUNDS=12`, já no `.env`).
- Sanctum para API (tokens pessoais, revogáveis no logout); sessão + CSRF
  para as rotas web.
- Policies garantindo que um usuário só opera na própria wallet e só
  estorna transações das quais participa.
- Rate limiting (`throttle:6,1`) em `login`/`register` para mitigar força
  bruta.
- Mass assignment protegido (`$fillable` explícito nos models).
- Toda operação que muta saldo roda dentro de `DB::transaction()` com
  `lockForUpdate` — evita condição de corrida / double-spend em
  transferências concorrentes.
- Nenhum dado sensível (senha, token) em logs.

## Testes

- **Unit** (`tests/Unit`): `DepositMoney`, `TransferMoney`,
  `ReverseTransaction` isolados (saldo suficiente/insuficiente, estorno
  duplicado, estorno por não-participante, saldo negativo após estorno).
- **Feature** (`tests/Feature`): fluxo HTTP completo — registro, login,
  depósito, transferência (sucesso e saldo insuficiente), estorno (sucesso,
  duplicado, não autorizado), extrato paginado, e um teste de concorrência
  simulando duas transferências simultâneas sobre a mesma wallet
  (verificando que o lock evita saldo inconsistente).
- Rodados via `php artisan test` dentro do container (o usuário executa e
  reporta falhas).

## Documentação

- `projects/my-wallet/README.md` (sobrescrevendo o README padrão do
  Laravel): setup local via Docker (reaproveitando os passos do
  `README.md` da raiz do repo pai), decisões de arquitetura resumidas,
  lista de endpoints com exemplos de request/response.
- Coleção Postman versionada em
  `projects/my-wallet/docs/wallet.postman_collection.json` cobrindo todos
  os endpoints.

## Riscos / decisões em aberto

- Sem execução local de Docker/PHP, não há como validar sintaxe/testes
  antes da entrega — mitigado por escrita cuidadosa e instruções claras de
  verificação para o usuário rodar (`docker-compose build && up -d`,
  depois `composer install`, `artisan migrate`, `artisan test` dentro do
  container `webdev-php`).
- A raiz do repositório pai é somente-leitura neste ambiente; as 3
  alterações de infraestrutura serão entregues como texto pronto para o
  usuário aplicar manualmente (não como diffs de arquivo já commitados).
- `projects/example-app` fica intocado; se não for mais necessário, pode
  ser removido depois, fora do escopo desta entrega.
