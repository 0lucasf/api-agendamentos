# Relatório de testes — API de Agendamentos

Relatório reproduzível da suíte, gerado a partir de execuções reais
(local e CI), não de leitura de código. Última validação completa:
31/12/2026 (horário de Brasília), commit `11e63a0` (expiração e
rotação de tokens).

## Como reproduzir

```bash
git clone https://github.com/0lucasf/api-agendamentos.git
cd api-agendamentos
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php vendor/bin/phpunit --testdox
composer audit --locked
```

Para rodar a mesma suíte contra MySQL ou PostgreSQL, basta apontar as
variáveis `DB_*` para um servidor real (elas têm precedência sobre o
`phpunit.xml`, que por padrão usa SQLite `:memory:`):

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
DB_DATABASE=agendamentos_test DB_USERNAME=laravel DB_PASSWORD=<senha> \
php vendor/bin/phpunit --testdox
# PostgreSQL: DB_CONNECTION=pgsql DB_PORT=5432 (demais iguais)
```

Atenção: a suíte roda `migrate:fresh` no banco apontado. Use um banco
descartável de teste, nunca um banco com dados que importam.

## Resultado

| Onde | PHP | Banco | Resultado |
| --- | --- | --- | --- |
| Local | 8.3.13 | SQLite `:memory:` | OK (45 tests, 163 assertions) |
| CI job SQLite | 8.3 | SQLite 3.46.1 | OK (45 tests, 163 assertions) |
| CI job MySQL | 8.3 | MySQL 8.4.13 (service) | OK (45 tests, 163 assertions) |
| CI job PostgreSQL | 8.3 | PostgreSQL 16 (service) | OK (45 tests, 163 assertions) |

Evidência da CI (matriz com os três bancos, incluindo os testes de
concorrência disputando no servidor de cada job):
<https://github.com/0lucasf/api-agendamentos/actions/runs/53070428354>

Cada job imprime `driver=` e `server_version=` do PDO antes de rodar,
para o log provar qual banco foi realmente usado. O workflow está em
`.github/workflows/ci.yml` (push/PR na `main` e disparo manual).

Versões: Laravel Framework 13.49.0, Sanctum 4.5.0, PHPUnit 12.5.51,
Composer 2.11.4 (local).

## Composer Audit

```text
$ composer audit --locked
No security vulnerability advisories found.
```

Rodado localmente e na CI (job SQLite, uma vez por execução da matriz),
sobre o `composer.lock` versionado.

## Os 45 testes, um a um

São 43 testes do comportamento da API + 2 testes de exemplo do esqueleto
do Laravel (`ExampleTest`), que não testam regra nenhuma e estão aqui só
para a conta fechar com o que o PHPUnit reporta. Assertions por teste
(contagem estável; ver limitação 1):

### Autenticação e isolamento de acesso — `tests/Feature/AuthTest.php` (9)

| Teste | Assertions | O que prova |
| --- | ---: | --- |
| `test_cadastro_cria_usuario_e_devolve_token` | 10 | Cadastro cria a conta e devolve token utilizável |
| `test_cadastro_recusa_email_repetido` | 3 | E-mail duplicado responde 422 |
| `test_cadastro_recusa_senha_curta_e_confirmacao_diferente` | 3 | Senha curta e confirmação divergente são recusadas |
| `test_login_com_senha_certa_devolve_token` | 3 | Login correto devolve token |
| `test_login_com_senha_errada_e_recusado` | 3 | Senha errada não entra |
| `test_me_devolve_o_usuario_do_token` | 3 | `/api/me` devolve o dono do token |
| `test_logout_revoga_o_token` | 3 | Depois do logout o mesmo token responde 401 |
| `test_sem_token_tudo_responde_401` | 7 | Todas as rotas protegidas sem token respondem 401 |
| `test_token_invalido_responde_401` | 1 | Token inventado responde 401 |

### Agendamentos, regras de horário e isolamento entre usuários — `tests/Feature/AgendamentoTest.php` (25)

| Teste | Assertions | O que prova |
| --- | ---: | --- |
| `test_cria_agendamento` | 4 | Criação devolve 201 com os dados |
| `test_descricao_e_opcional` | 2 | Descrição pode faltar |
| `test_lista_so_os_proprios_agendamentos` | 3 | Listagem não mistura agendas |
| `test_lista_filtra_por_dia_e_por_periodo` | 6 | Filtros `?data=` e `?de=&ate=` |
| `test_ve_um_agendamento_proprio` | 2 | Detalhe do próprio horário |
| `test_atualiza_agendamento` | 3 | Edição completa (PUT) |
| `test_atualizacao_parcial_so_mexe_no_que_veio` | 3 | PATCH parcial preserva o resto |
| `test_cancela_agendamento` | 3 | DELETE remove e some da listagem |
| `test_nao_ve_agendamento_de_outro_usuario` | 1 | Horário alheio responde 404 (não 403) |
| `test_nao_edita_agendamento_de_outro_usuario` | 2 | Editar horário alheio responde 404 e não altera |
| `test_nao_apaga_agendamento_de_outro_usuario` | 2 | Apagar horário alheio responde 404 e não apaga |
| `test_sobreposicao_com_o_proprio_horario_e_recusada` | 13 | Sobreposição nos quatro jeitos de invadir um horário |
| `test_encostar_no_horario_anterior_ou_seguinte_pode` | 3 | Começar quando o anterior termina é permitido |
| `test_mesmo_horario_de_outro_usuario_nao_bloqueia` | 1 | Agenda é por usuário |
| `test_editar_para_cima_de_outro_horario_proprio_e_recusado` | 3 | Mover para cima de outro horário próprio é recusado |
| `test_editar_mantendo_o_proprio_horario_pode` | 1 | Editar sem mudar o horário não conflita consigo |
| `test_editar_so_o_fim_para_cima_de_outro_horario_e_recusado` | 3 | PATCH só do fim também respeita sobreposição |
| `test_editar_so_o_titulo_de_horario_antigo_pode` | 2 | Renomear horário antigo não exige reagendar |
| `test_agendamento_no_passado_e_recusado` | 3 | Criar no passado responde 422 |
| `test_mover_para_o_passado_e_recusado` | 3 | Mover para o passado responde 422 |
| `test_fim_igual_ou_antes_do_inicio_e_recusado` | 6 | Fim igual ou antes do início é recusado |
| `test_campos_obrigatorios_e_formatos` | 9 | Campos obrigatórios e formatos validados |
| `test_horario_com_fuso_e_guardado_no_instante_certo` | 2 | Horário com fuso é guardado no instante certo (UTC) |
| `test_nao_da_para_criar_em_nome_de_outro_usuario` | 3 | `user_id` no corpo é ignorado; dono é o do token |
| `test_filtro_so_com_ate_funciona` | 3 | Filtro só com `?ate=` funciona |

### Concorrência — `tests/Feature/AgendamentoConcorrenciaTest.php` (3)

Processos PHP de verdade (`proc_open`), largando juntos contra o mesmo
banco, cada um fazendo um pedido HTTP completo (autenticação, validação
e controller) via `tests/Support/concorrencia-worker.php`:

| Teste | Assertions | Disputa |
| --- | ---: | --- |
| `test_criacoes_simultaneas_no_mesmo_horario_so_uma_passa` | 8 | 6 criações simultâneas no mesmo horário: 1× 201, 5× 422, 1 registro no banco |
| `test_edicoes_simultaneas_para_o_mesmo_horario_so_uma_passa` | 4 | 2 edições simultâneas para o mesmo destino: 1× 200, 1× 422 |
| `test_criar_e_editar_ao_mesmo_tempo_para_o_mesmo_horario_so_um_passa` | 4 | Criar e editar disputando o mesmo destino: só um passa |

Como a serialização funciona em cada banco (`AgendamentoService`):
checagem de sobreposição e gravação acontecem dentro da mesma trava por
usuário. No MySQL/PostgreSQL é transação com trava na linha do usuário
(`SELECT ... FOR UPDATE`), então usuários diferentes não se bloqueiam.
No SQLite, sem trava de linha, é `BEGIN IMMEDIATE` com `busy_timeout`
de 5s, o que serializa a escrita do banco inteiro.

Até o commit `b35d612` o teste de concorrência forçava SQLite mesmo
quando a suíte rodava em outro banco; agora ele disputa no banco
configurado, que é o que permite afirmar que a concorrência foi
validada nos três bancos na CI.

### Expiração e rotação de token — `tests/Feature/TokenExpiracaoTest.php` (6)

| Teste | Assertions | O que prova |
| --- | ---: | --- |
| `test_login_devolve_token_com_prazo_de_validade` | 7 | Login devolve `token_expira_em` ~7 dias e grava o mesmo `expires_at` |
| `test_token_valido_e_aceito_e_expirado_e_recusado` | 2 | Token válido aceito; passado o prazo, o mesmo token responde 401 |
| `test_token_antigo_sem_expires_at_respeita_o_teto_global` | 1 | Token antigo sem `expires_at`, criado há 8 dias, é recusado pelo teto global |
| `test_renovar_rotaciona_o_token_e_revoga_o_antigo` | 10 | Renovação emite token novo com prazo cheio e revoga o antigo na hora |
| `test_token_expirado_nao_renova` | 2 | Token expirado não renova (401) e nenhum token novo é emitido |
| `test_renovar_sem_token_responde_401` | 1 | Renovar sem token responde 401 |

### Exemplo do esqueleto (2)

| Teste | Assertions |
| --- | ---: |
| `Tests\Feature\ExampleTest::test_the_application_returns_a_successful_response` | 1 |
| `Tests\Unit\ExampleTest::test_that_true_is_true` | 1 |

## Banco usado em cada tipo de teste

- Testes comuns (Auth/Agendamento): `RefreshDatabase`. Local e job
  SQLite usam SQLite `:memory:`; jobs MySQL/PostgreSQL usam o servidor
  do service (`agendamentos_test`).
- Concorrência: banco compartilhado entre processos — arquivo SQLite
  temporário no modo local/SQLite, o servidor real nos jobs
  MySQL/PostgreSQL.
- As migrations não usam recurso específico de um banco; a
  compatibilidade com MySQL 8.4 e PostgreSQL 16 está provada pela CI
  acima, não presumida. Outras versões/motores (MariaDB, SQL Server,
  MySQL 5.7 etc.) **não** foram testados.

## Limitações conhecidas

1. **Contagem de assertions já foi instável.** O loop de espera dos
   trabalhadores de concorrência tinha um `assertLessThan` por
   milissegundo, e o total variava entre execuções (observado 569 e
   415). Corrigido em `b35d612`; com os testes de expiração de token
   são 163 assertions estáveis.
   Quem vir números antigos em algum registro deve desconsiderar.
2. **Sem cobertura de código medida.** Não há relatório de coverage;
   "45 testes" é contagem de casos, não percentual de linhas cobertas.
3. **Concorrência em escala pequena.** A disputa é de 6/2/2 processos
   do mesmo usuário. Não prova comportamento sob carga alta, muitos
   usuários simultâneos, nem com vários servidores de aplicação.
4. **Só o caminho feliz de rede.** Os trabalhadores chamam o kernel
   HTTP no mesmo processo filho, sem passar por servidor web real
   (Apache/Nginx/PHP-FPM) nem rede.
5. **Limitações do produto** (detalhe no README): cancelar apaga o
   registro; renovação é rotação pelo próprio token, sem refresh
   token separado; logout revoga só o token atual; sem recuperação de
   senha, confirmação de e-mail ou tela.
6. **CI sobe os dois services em todos os jobs** da matriz (o GitHub
   Actions não permite service condicional por item); cada job usa só
   o seu banco, como provam `driver=`/`server_version=` no log.
