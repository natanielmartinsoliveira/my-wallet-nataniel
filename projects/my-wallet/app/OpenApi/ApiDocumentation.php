<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'My Wallet API',
    description: 'API para cadastro, autenticação e operações de uma carteira financeira.',
)]
#[OA\Server(url: '/', description: 'Servidor atual')]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'Token',
)]
final class ApiDocumentation {}

#[OA\Schema(
    schema: 'User',
    required: ['id', 'name', 'email'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Ada Lovelace'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'ada@example.com'),
    ],
)]
final class UserSchema {}

#[OA\Schema(
    schema: 'AuthResponse',
    required: ['user', 'token'],
    properties: [
        new OA\Property(property: 'user', ref: '#/components/schemas/User'),
        new OA\Property(property: 'token', type: 'string', example: '1|token'),
    ],
)]
final class AuthResponseSchema {}

#[OA\Schema(
    schema: 'ValidationError',
    required: ['message', 'errors'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Os dados informados são inválidos.'),
        new OA\Property(
            property: 'errors',
            type: 'object',
            additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string')),
        ),
    ],
)]
final class ValidationErrorSchema {}

#[OA\Schema(
    schema: 'DomainError',
    required: ['message', 'error_code'],
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Saldo insuficiente.'),
        new OA\Property(property: 'error_code', type: 'string', example: 'insufficient_balance'),
    ],
)]
final class DomainErrorSchema {}

#[OA\Schema(
    schema: 'OperationResponse',
    required: ['transaction_id', 'balance'],
    properties: [
        new OA\Property(property: 'transaction_id', type: 'integer', example: 10),
        new OA\Property(property: 'balance', type: 'string', example: '40.00'),
    ],
)]
final class OperationResponseSchema {}

#[OA\Schema(
    schema: 'Transaction',
    required: ['id', 'type', 'status'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 10),
        new OA\Property(property: 'type', type: 'string', enum: ['deposit', 'transfer', 'reversal']),
        new OA\Property(property: 'status', type: 'string', enum: ['completed', 'reversed']),
        new OA\Property(property: 'initiated_by_user_id', type: 'integer', nullable: true),
        new OA\Property(property: 'reversed_transaction_id', type: 'integer', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ],
)]
final class TransactionSchema {}

#[OA\Schema(
    schema: 'TransactionEntry',
    required: ['id', 'transaction_id', 'wallet_id', 'amount', 'transaction'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 10),
        new OA\Property(property: 'transaction_id', type: 'integer', example: 8),
        new OA\Property(property: 'wallet_id', type: 'integer', example: 2),
        new OA\Property(property: 'amount', type: 'string', example: '-10.00'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'transaction', ref: '#/components/schemas/Transaction'),
    ],
)]
final class TransactionEntrySchema {}

final class Endpoints
{
    #[OA\Post(
        path: '/api/register',
        operationId: 'register',
        summary: 'Cadastrar usuário',
        tags: ['Autenticação'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['name', 'email', 'password'],
            properties: [
                new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Ada Lovelace'),
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'ada@example.com'),
                new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, example: 'password123'),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Usuário cadastrado', content: new OA\JsonContent(ref: '#/components/schemas/AuthResponse')),
            new OA\Response(response: 422, description: 'Dados inválidos', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(response: 429, description: 'Limite de tentativas excedido'),
        ],
    )]
    public function register(): void {}

    #[OA\Post(
        path: '/api/login',
        operationId: 'login',
        summary: 'Autenticar usuário',
        tags: ['Autenticação'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['email', 'password'],
            properties: [
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'ada@example.com'),
                new OA\Property(property: 'password', type: 'string', format: 'password', example: 'password123'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Usuário autenticado', content: new OA\JsonContent(ref: '#/components/schemas/AuthResponse')),
            new OA\Response(response: 422, description: 'Credenciais inválidas', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(response: 429, description: 'Limite de tentativas excedido'),
        ],
    )]
    public function login(): void {}

    #[OA\Post(
        path: '/api/logout',
        operationId: 'logout',
        summary: 'Encerrar sessão',
        security: [['sanctum' => []]],
        tags: ['Autenticação'],
        responses: [
            new OA\Response(response: 200, description: 'Sessão encerrada', content: new OA\JsonContent(
                properties: [new OA\Property(property: 'message', type: 'string', example: 'Logout realizado com sucesso.')],
            )),
            new OA\Response(response: 401, description: 'Não autenticado'),
        ],
    )]
    public function logout(): void {}

    #[OA\Get(
        path: '/api/wallet',
        operationId: 'walletBalance',
        summary: 'Consultar saldo',
        security: [['sanctum' => []]],
        tags: ['Carteira'],
        responses: [
            new OA\Response(response: 200, description: 'Saldo atual', content: new OA\JsonContent(
                properties: [new OA\Property(property: 'balance', type: 'string', example: '50.00')],
            )),
            new OA\Response(response: 401, description: 'Não autenticado'),
        ],
    )]
    public function wallet(): void {}

    #[OA\Get(
        path: '/api/wallet/transactions',
        operationId: 'walletTransactions',
        summary: 'Consultar extrato',
        security: [['sanctum' => []]],
        tags: ['Carteira'],
        parameters: [new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1))],
        responses: [
            new OA\Response(response: 200, description: 'Extrato paginado', content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'current_page', type: 'integer', example: 1),
                    new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/TransactionEntry')),
                    new OA\Property(property: 'per_page', type: 'integer', example: 15),
                    new OA\Property(property: 'total', type: 'integer', example: 1),
                ],
            )),
            new OA\Response(response: 401, description: 'Não autenticado'),
        ],
    )]
    public function transactions(): void {}

    #[OA\Post(
        path: '/api/wallet/deposit',
        operationId: 'deposit',
        summary: 'Realizar depósito',
        security: [['sanctum' => []]],
        tags: ['Carteira'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['amount'],
            properties: [new OA\Property(property: 'amount', type: 'string', pattern: '^\\d+(\\.\\d{1,2})?$', example: '50.00')],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Depósito realizado', content: new OA\JsonContent(ref: '#/components/schemas/OperationResponse')),
            new OA\Response(response: 401, description: 'Não autenticado'),
            new OA\Response(response: 422, description: 'Dados inválidos', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ],
    )]
    public function deposit(): void {}

    #[OA\Post(
        path: '/api/wallet/transfer',
        operationId: 'transfer',
        summary: 'Realizar transferência',
        security: [['sanctum' => []]],
        tags: ['Carteira'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['to_email', 'amount'],
            properties: [
                new OA\Property(property: 'to_email', type: 'string', format: 'email', example: 'other@example.com'),
                new OA\Property(property: 'amount', type: 'string', pattern: '^\\d+(\\.\\d{1,2})?$', example: '10.00'),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Transferência realizada', content: new OA\JsonContent(ref: '#/components/schemas/OperationResponse')),
            new OA\Response(response: 401, description: 'Não autenticado'),
            new OA\Response(response: 422, description: 'Dados inválidos ou saldo insuficiente', content: new OA\JsonContent(ref: '#/components/schemas/DomainError')),
        ],
    )]
    public function transfer(): void {}

    #[OA\Post(
        path: '/api/transactions/{transaction}/reverse',
        operationId: 'reverseTransaction',
        summary: 'Estornar transação',
        security: [['sanctum' => []]],
        tags: ['Transações'],
        parameters: [new OA\Parameter(
            name: 'transaction',
            in: 'path',
            required: true,
            schema: new OA\Schema(type: 'integer', minimum: 1),
        )],
        responses: [
            new OA\Response(response: 201, description: 'Transação estornada', content: new OA\JsonContent(ref: '#/components/schemas/OperationResponse')),
            new OA\Response(response: 401, description: 'Não autenticado'),
            new OA\Response(response: 403, description: 'Usuário não participa da transação', content: new OA\JsonContent(ref: '#/components/schemas/DomainError')),
            new OA\Response(response: 404, description: 'Transação não encontrada'),
            new OA\Response(response: 409, description: 'Transação já estornada', content: new OA\JsonContent(ref: '#/components/schemas/DomainError')),
        ],
    )]
    public function reverse(): void {}
}
