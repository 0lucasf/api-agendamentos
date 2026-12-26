# API de Agendamentos

API em Laravel para cada pessoa cuidar dos próprios horários: cadastra, entra com
token e cria, lista, edita e cancela agendamentos. Ninguém vê o horário de
ninguém — pedir um agendamento de outra pessoa responde 404, igual a um id que
não existe.

Fiz este projeto para praticar autenticação por token e regras de horário que
parecem simples, mas têm detalhe: não pode agendar no passado, o fim precisa ser
depois do início e dois horários da mesma pessoa não podem se sobrepor
(encostar um no outro pode).

## Tecnologias

- PHP 8.3
- Laravel 13
- Laravel Sanctum (token de acesso)
- SQLite (banco local, sem precisar instalar servidor de banco)

## Como rodar

Pré-requisitos: PHP 8.2 ou mais novo e Composer.

```bash
git clone <url-do-repositorio>
cd api-agendamentos
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

A API sobe em `http://localhost:8000`.

O `--seed` cria um usuário de demonstração, só para testar localmente:

- E-mail: `demo@exemplo.com`
- Senha: `senha123` (fictícia, conhecida de propósito — não use em sistema real)

Ele já vem com três agendamentos de exemplo.

## Endpoints

| Método | Rota | O que faz |
| --- | --- | --- |
| POST | `/api/cadastro` | Cria a conta e devolve um token |
| POST | `/api/login` | Entra e devolve um token |
| GET | `/api/me` | Dados do usuário do token |
| POST | `/api/logout` | Revoga o token usado |
| GET | `/api/agendamentos` | Lista os meus agendamentos (paginado, 20 por página) |
| POST | `/api/agendamentos` | Cria um agendamento |
| GET | `/api/agendamentos/{id}` | Mostra um agendamento meu |
| PUT/PATCH | `/api/agendamentos/{id}` | Edita (PATCH aceita só os campos que mudam) |
| DELETE | `/api/agendamentos/{id}` | Cancela o agendamento |

A listagem aceita filtros: `?data=2030-01-10` (um dia) ou
`?de=2030-01-10T00:00:00Z&ate=2030-01-20T23:59:59Z` (período, pelo início).

## Exemplos com curl

Cadastro:

```bash
curl -X POST http://localhost:8000/api/cadastro \
  -H "Content-Type: application/json" \
  -d '{"name":"Maria Silva","email":"maria@exemplo.com","password":"senha123","password_confirmation":"senha123"}'
```

Login com o usuário de demonstração:

```bash
curl -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"demo@exemplo.com","password":"senha123"}'
```

A resposta traz um `token`. Guarde ele numa variável:

```bash
TOKEN="cole-o-token-aqui"
```

Criar um agendamento (troque a data por um dia futuro):

```bash
curl -X POST http://localhost:8000/api/agendamentos \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"titulo":"Consulta no dentista","descricao":"Levar a carteirinha.","inicio":"2030-01-10T09:00:00-03:00","fim":"2030-01-10T10:00:00-03:00"}'
```

Listar, ver um, editar e cancelar:

```bash
curl http://localhost:8000/api/agendamentos -H "Authorization: Bearer $TOKEN"
curl http://localhost:8000/api/agendamentos/1 -H "Authorization: Bearer $TOKEN"
curl -X PATCH http://localhost:8000/api/agendamentos/1 \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"titulo":"Consulta remarcada"}'
curl -X DELETE http://localhost:8000/api/agendamentos/1 -H "Authorization: Bearer $TOKEN"
```

Sem token, as rotas protegidas respondem `401`. Erro de validação responde
`422` com a mensagem em português, por exemplo:
`{"message":"...","errors":{"inicio":["Esse horário se sobrepõe a outro agendamento seu."]}}`

## Regras de horário

- O fim precisa ser depois do início.
- Não dá para criar agendamento no passado, nem mover um existente para o passado.
- Dois agendamentos do mesmo usuário não podem se sobrepor. Começar exatamente
  quando o anterior termina pode.
- O mesmo horário de outro usuário não bloqueia nada: a agenda é de cada um.
- Horários são guardados em UTC. Pode mandar com fuso (`-03:00`, por exemplo)
  que a API converte para o instante certo; a resposta volta em UTC (`+00:00`).

## Testes

```bash
php artisan test
```

Os testes cobrem cadastro, login, logout, acesso sem token, o CRUD completo,
o isolamento entre usuários (ver, editar e apagar horário alheio), sobreposição
nos quatro jeitos de invadir um horário, encostar permitido, passado, fim antes
do início, validação de campos e concorrência: processos de verdade pedindo o
mesmo horário ao mesmo tempo (criando, editando e um de cada), em que só um
passa e os demais recebem o 422 de sobreposição.

## Decisões e limitações

- Cancelar apaga o registro de verdade. Para um produto real, provavelmente
  valeria guardar um status de cancelado para ter histórico.
- O logout revoga só o token da requisição; outros aparelhos continuam logados.
  Os tokens não têm prazo de expiração configurado — valem até o logout.
- Não tem recuperação de senha, confirmação de e-mail nem tela — é só a API.
- A checagem de sobreposição e a gravação acontecem juntas, dentro de uma
  trava por usuário: pedidos simultâneos do mesmo usuário entram um de cada
  vez, então o segundo já enxerga o horário que o primeiro gravou e recebe o
  422. No MySQL/PostgreSQL a trava é na linha do usuário
  (`SELECT ... FOR UPDATE`), e usuários diferentes não se bloqueiam. No
  SQLite, que não tem trava de linha, a transação de escrita é serializada
  no banco inteiro (`BEGIN IMMEDIATE`, com espera de até 5 segundos em vez de
  erro de banco ocupado) — simples e suficiente para este tamanho de projeto.
- SQLite serve bem para rodar e testar local. Para publicar, trocaria por
  MySQL ou PostgreSQL no `.env` — as migrations não usam nada específico do SQLite.
