# API de Agendamentos

[![CI](https://github.com/0lucasf/api-agendamentos/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/api-agendamentos/actions/workflows/ci.yml)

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
- SQLite (banco local, sem precisar instalar servidor de banco);
  a suíte também roda em MySQL 8.4 e PostgreSQL 16 na CI

## Como rodar

Pré-requisitos: PHP 8.3 ou mais novo (com `pdo_sqlite`, `mbstring` e `xml`) e
Composer. O `composer.json` exige `"php": "^8.3"` — PHP 8.2 não instala.

```bash
git clone https://github.com/0lucasf/api-agendamentos.git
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

## Autenticação

Cadastro e login devolvem um token Sanctum e o instante em que ele expira
(`token_expira_em`). Nas rotas protegidas, mande o header
`Authorization: Bearer <token>`. Sem token, com token revogado ou com token
expirado, a resposta é `401`. Cadastro e login têm limite de 20 tentativas
por minuto por IP (`429` ao passar). O logout revoga só o token usado na
requisição; os outros aparelhos seguem logados.

Os tokens expiram em **7 dias** (ajustável por
`SANCTUM_TOKEN_EXPIRATION_MINUTES` no `.env`). Cada token nasce com
`expires_at` próprio e existe ainda um teto global contado da criação, que
também vale para token antigo emitido sem prazo — nenhum token vive para
sempre. 7 dias é o equilíbrio deste projeto: o cliente não precisa logar
toda hora, e um token vazado tem janela de validade limitada em vez de
valer até alguém perceber e fazer logout.

Antes de vencer, o cliente renova com rotação: `POST /api/token/renovar`
(com o token atual) devolve um token novo com prazo cheio e revoga o antigo
na hora. Token já expirado não renova (`401`) — precisa logar de novo. Uma
limpeza diária agendada (`sanctum:prune-expired`, em `routes/console.php`)
apaga da tabela os tokens vencidos há mais de 24 horas; ela depende do
agendador do Laravel rodando (`schedule:work` ou cron com `schedule:run`),
mas token expirado é recusado mesmo sem a limpeza.

## Endpoints

| Método | Rota | O que faz | Sucesso |
| --- | --- | --- | --- |
| POST | `/api/cadastro` | Cria a conta e devolve um token | 201 |
| POST | `/api/login` | Entra e devolve um token | 200 |
| GET | `/api/me` | Dados do usuário do token | 200 |
| POST | `/api/token/renovar` | Troca o token atual por um novo e revoga o antigo | 200 |
| POST | `/api/logout` | Revoga o token usado | 200 |
| GET | `/api/agendamentos` | Lista os meus agendamentos (paginado, 20 por página) | 200 |
| POST | `/api/agendamentos` | Cria um agendamento | 201 |
| GET | `/api/agendamentos/{id}` | Mostra um agendamento meu | 200 |
| PUT/PATCH | `/api/agendamentos/{id}` | Edita (PATCH aceita só os campos que mudam) | 200 |
| DELETE | `/api/agendamentos/{id}` | Cancela o agendamento | 200 |

A listagem aceita filtros: `?data=2030-01-10` (um dia, formato `AAAA-MM-DD`)
ou `?de=2030-01-10T00:00:00Z&ate=2030-01-20T23:59:59Z` (período, pelo início;
`ate` precisa ser igual ou depois do `de`).

## Códigos HTTP

| Código | Quando |
|---|---|
| 200 | Login, `/me`, logout, listagem, detalhe, edição e cancelamento |
| 201 | Cadastro e criação de agendamento |
| 401 | Rota protegida sem token, com token revogado ou expirado |
| 404 | Agendamento inexistente **ou de outro usuário** (a API não confirma que ele existe) |
| 422 | Validação (campos, regras de horário, sobreposição, e-mail/senha incorretos no login) |
| 429 | Mais de 20 tentativas/minuto em cadastro ou login |

## Exemplos

Cadastro — requisição:

```bash
curl -X POST http://localhost:8000/api/cadastro \
  -H "Content-Type: application/json" \
  -d '{"name":"Maria Silva","email":"maria@exemplo.com","password":"senha123","password_confirmation":"senha123"}'
```

Resposta `201`:

```json
{
  "usuario": { "id": 2, "name": "Maria Silva", "email": "maria@exemplo.com" },
  "token": "2|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "token_expira_em": "2027-01-07T12:00:00+00:00"
}
```

Login com o usuário de demonstração (resposta `200`, mesmo formato do
cadastro), já guardando o token devolvido numa variável do Bash (o
`python3` aqui serve só para extrair o campo `token` do JSON):

```bash
TOKEN=$(curl -sS -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"demo@exemplo.com","password":"senha123"}' \
  | python3 -c 'import json,sys; print(json.load(sys.stdin)["token"])')
```

Sem `python3`, faça o login sem o cano, copie o `token` da resposta e guarde
entre aspas simples: `TOKEN='cole-o-token-aqui'`.

Crie um agendamento com esse token, guardando também o `id` que a API
devolver (troque a data por um dia futuro):

```bash
RESPOSTA=$(curl -sS -X POST http://localhost:8000/api/agendamentos \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"titulo":"Consulta no dentista","descricao":"Levar a carteirinha.","inicio":"2030-01-10T09:00:00-03:00","fim":"2030-01-10T10:00:00-03:00"}')
printf '%s\n' "$RESPOSTA"
ID=$(printf '%s' "$RESPOSTA" \
  | python3 -c 'import json,sys; print(json.load(sys.stdin)["data"]["id"])')
```

Resposta `201` (horários convertidos para UTC):

```json
{
  "data": {
    "id": 4,
    "titulo": "Consulta no dentista",
    "descricao": "Levar a carteirinha.",
    "inicio": "2030-01-10T12:00:00+00:00",
    "fim": "2030-01-10T13:00:00+00:00",
    "criado_em": "2026-12-26T20:00:00+00:00",
    "atualizado_em": "2026-12-26T20:00:00+00:00"
  }
}
```

Listar (resposta paginada: `data`, `links` e `meta`), ver, editar e
cancelar — sempre usando o `$ID` retornado na criação, nunca um id fixo
chutado (o `4` da resposta de exemplo acima é só ilustração):

```bash
curl -sS http://localhost:8000/api/agendamentos -H "Authorization: Bearer $TOKEN"
curl -sS "http://localhost:8000/api/agendamentos/$ID" -H "Authorization: Bearer $TOKEN"
curl -sS -X PATCH "http://localhost:8000/api/agendamentos/$ID" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"titulo":"Consulta remarcada"}'
curl -sS -X DELETE "http://localhost:8000/api/agendamentos/$ID" -H "Authorization: Bearer $TOKEN"
# {"mensagem":"Agendamento cancelado."}
```

Erro de validação responde `422` com a mensagem em português:

```json
{
  "message": "Esse horário se sobrepõe a outro agendamento seu.",
  "errors": { "inicio": ["Esse horário se sobrepõe a outro agendamento seu."] }
}
```

## Validações

- Cadastro: `name` obrigatório (até 120 caracteres), `email` válido e único,
  `password` com pelo menos 8 caracteres e confirmação igual.
- Agendamento: `titulo` obrigatório na criação (até 120), `descricao`
  opcional (até 2000), `inicio`/`fim` datas válidas. No PATCH, só os campos
  enviados são validados/atualizados.

## Regras de horário

- O fim precisa ser depois do início.
- Não dá para criar agendamento no passado, nem mover um existente para o passado.
- Dois agendamentos do mesmo usuário não podem se sobrepor. Começar exatamente
  quando o anterior termina pode.
- O mesmo horário de outro usuário não bloqueia nada: a agenda é de cada um.
- Horários são guardados em UTC. Pode mandar com fuso (`-03:00`, por exemplo)
  que a API converte para o instante certo; a resposta volta em UTC (`+00:00`).

## Banco de dados: testado × previsto

- **Testado de verdade: SQLite, MySQL 8.4 e PostgreSQL 16.** A CI roda a
  suíte inteira nos três bancos (MySQL/PostgreSQL como services reais),
  incluindo os testes de concorrência disputando no servidor de cada um —
  no MySQL/PostgreSQL a trava por usuário é `SELECT ... FOR UPDATE`.
- **Não testado:** outras versões e motores (MariaDB, MySQL 5.7, SQL
  Server etc.). Para esses, rode a suíte com `DB_CONNECTION` apontando
  para o banco antes de tratar como compatível.

## Testes

```bash
php artisan test
```

Os testes cobrem cadastro, login, logout, acesso sem token, expiração e
rotação de token (válido aceito, expirado recusado, renovação revogando o
antigo, teto global para token antigo sem prazo), o CRUD completo,
o isolamento entre usuários (ver, editar e apagar horário alheio responde
404), e-mail sem diferenciar caixa (cadastro duplicado recusado e login
aceito com outra caixa), 401 em JSON mesmo sem header `Accept`,
sobreposição nos quatro jeitos de invadir um horário, encostar
permitido, passado, fim antes do início, validação de campos e concorrência.

Evidência de concorrência reproduzível (processos PHP de verdade disputando o
mesmo horário contra o banco configurado, largando juntos):

```bash
php artisan test --filter=AgendamentoConcorrenciaTest
```

São 3 cenários: 6 criações simultâneas no mesmo horário (exatamente um `201`,
cinco `422`, um registro no banco), 2 edições simultâneas para o mesmo
horário (um `200`, um `422`) e criar+editar ao mesmo tempo disputando o mesmo
destino (só um passa). Nunca dois horários sobrepostos, nunca erro 500 de
banco ocupado.

São 48 testes (175 assertions), rodados na CI nos três bancos junto do
`composer audit`. O relatório reproduzível da rodada anterior, um a um, o
banco de cada execução e as limitações, está em
[docs/relatorio-testes.md](docs/relatorio-testes.md).

## Decisões e limitações

- Cancelar apaga o registro de verdade. Para um produto real, provavelmente
  valeria guardar um status de cancelado para ter histórico.
- O logout revoga só o token da requisição; outros aparelhos continuam logados.
- A renovação é rotação autenticada pelo próprio token, sem refresh token
  separado: quem tiver um token ainda válido consegue renová-lo. O prazo de
  7 dias limita a janela de um token vazado que ninguém renova, mas não
  substitui revogar (logout) quando há suspeita de vazamento.
- Não tem recuperação de senha, confirmação de e-mail nem tela — é só a API.
- A checagem de sobreposição e a gravação acontecem juntas, dentro de uma
  trava por usuário: pedidos simultâneos do mesmo usuário entram um de cada
  vez, então o segundo já enxerga o horário que o primeiro gravou e recebe o
  422. No MySQL/PostgreSQL a trava é na linha do usuário
  (`SELECT ... FOR UPDATE`), e usuários diferentes não se bloqueiam. No
  SQLite, que não tem trava de linha, a transação de escrita é serializada
  no banco inteiro (`BEGIN IMMEDIATE`, com espera de até 5 segundos em vez de
  erro de banco ocupado) — simples e suficiente para este tamanho de projeto.
- SQLite serve bem para rodar e testar local. Para publicar, dá para trocar
  por MySQL ou PostgreSQL no `.env` — a suíte inteira passa nos três na CI
  (ver "testado × previsto" acima e o relatório de testes).

## Licença

MIT — veja [LICENSE](LICENSE). Projeto de portfólio de Lucas França.
