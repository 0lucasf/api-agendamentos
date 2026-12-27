<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Concorrência de verdade: vários processos PHP pedindo o mesmo horário
 * ao mesmo tempo, contra o banco configurado para a suíte. No SQLite
 * (padrão local) é um arquivo temporário, porque o :memory: dos outros
 * testes é uma conexão só e não disputa com ninguém. Na CI, a mesma
 * disputa roda contra MySQL e PostgreSQL reais (services), exercitando
 * a trava de linha do usuário (SELECT ... FOR UPDATE).
 *
 * O esperado: exatamente um pedido cria (201) e os demais recebem o
 * mesmo 422 de sobreposição de um pedido comum — nunca dois horários
 * sobrepostos, nunca erro 500 de banco ocupado.
 */
class AgendamentoConcorrenciaTest extends TestCase
{
    private string $diretorio;

    private string $conexao;

    /** @var array<string, string> Variáveis DB_* passadas aos trabalhadores. */
    private array $envBanco;

    private string $token;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('proc_open indisponível neste ambiente.');
        }

        $this->diretorio = sys_get_temp_dir().'/agendamentos-concorrencia-'.uniqid();
        mkdir($this->diretorio);
        $this->conexao = config('database.default');

        if ($this->conexao === 'sqlite') {
            $banco = $this->diretorio.'/banco.sqlite';
            touch($banco);
            config(['database.connections.sqlite.database' => $banco]);
            DB::purge('sqlite');
            $this->envBanco = ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $banco];
        } else {
            // MySQL/PostgreSQL da CI: os trabalhadores recebem as mesmas
            // credenciais (só de CI) e disputam no servidor de verdade.
            $cfg = config("database.connections.{$this->conexao}");
            $this->envBanco = [
                'DB_CONNECTION' => $this->conexao,
                'DB_HOST' => (string) $cfg['host'],
                'DB_PORT' => (string) $cfg['port'],
                'DB_DATABASE' => (string) $cfg['database'],
                'DB_USERNAME' => (string) $cfg['username'],
                'DB_PASSWORD' => (string) $cfg['password'],
            ];
        }

        DB::reconnect($this->conexao);
        Artisan::call('migrate:fresh', ['--force' => true]);

        $this->usuario = User::factory()->create();
        $this->token = $this->usuario->createToken('concorrencia')->plainTextToken;

        // Fecha a conexão do processo pai: quem escreve são os filhos.
        DB::disconnect($this->conexao);
    }

    protected function tearDown(): void
    {
        DB::disconnect($this->conexao);

        foreach (glob($this->diretorio.'/*') ?: [] as $arquivo) {
            @unlink($arquivo);
        }
        @rmdir($this->diretorio);

        parent::tearDown();
    }

    private function horario(int $hora): string
    {
        return now()->addDays(2)->setTime($hora, 0)->toIso8601String();
    }

    /**
     * Dispara os pedidos em processos separados, todos largando juntos,
     * e devolve os status HTTP na ordem dos pedidos.
     *
     * @param  array<int, array{0: string, 1: string, 2: array}>  $pedidos  [método, caminho, dados]
     * @return array<int, int>
     */
    private function dispararJuntos(array $pedidos): array
    {
        $largada = $this->diretorio.'/largada';
        $processos = [];

        foreach ($pedidos as $i => [$metodo, $caminho, $dados]) {
            $pronto = $this->diretorio."/pronto-{$i}";
            $resultado = $this->diretorio."/resultado-{$i}";
            $erro = $this->diretorio."/erro-{$i}";

            $processo = proc_open(
                [PHP_BINARY, __DIR__.'/../Support/concorrencia-worker.php',
                    $metodo, $caminho, $this->token, json_encode($dados),
                    $pronto, $largada, $resultado],
                [1 => ['file', $erro, 'w'], 2 => ['file', $erro, 'a']],
                $canos,
                base_path(),
                [
                    'PATH' => getenv('PATH'),
                    'APP_ENV' => 'testing',
                    'APP_KEY' => config('app.key'),
                    'APP_DEBUG' => 'false',
                    'CACHE_STORE' => 'array',
                    'SESSION_DRIVER' => 'array',
                    'QUEUE_CONNECTION' => 'sync',
                    'LOG_CHANNEL' => 'null',
                    'BCRYPT_ROUNDS' => '4',
                ] + $this->envBanco
            );

            $this->assertIsResource($processo, "Não consegui abrir o processo {$i}.");
            $processos[] = [$processo, $pronto, $resultado, $erro];
        }

        // Espera todo mundo ficar pronto e só então dá a largada.
        $limite = microtime(true) + 20;
        foreach ($processos as [, $pronto]) {
            while (! file_exists($pronto)) {
                // Sem assert dentro do loop: ele rodaria centenas de
                // vezes e inflaria a contagem de assertions da suíte.
                if (microtime(true) > $limite) {
                    $this->fail('Trabalhador não ficou pronto a tempo.');
                }
                usleep(1000);
            }
        }
        touch($largada);

        $status = [];
        foreach ($processos as [$processo, , $resultado, $erro]) {
            proc_close($processo);
            $conteudo = file_exists($resultado) ? file_get_contents($resultado) : '';
            $status[] = (int) strtok($conteudo, "\n");
            if (! in_array(end($status), [200, 201, 422], true)) {
                $this->addToAssertionCount(1);
                fwrite(STDERR, "\nResposta inesperada: {$conteudo}\n".@file_get_contents($erro)."\n");
            }
        }

        return $status;
    }

    public function test_criacoes_simultaneas_no_mesmo_horario_so_uma_passa(): void
    {
        $pedido = ['POST', '/api/agendamentos', [
            'titulo' => 'Disputado',
            'inicio' => $this->horario(9),
            'fim' => $this->horario(10),
        ]];

        $status = $this->dispararJuntos(array_fill(0, 6, $pedido));

        sort($status);
        $this->assertSame([201, 422, 422, 422, 422, 422], $status);

        DB::reconnect($this->conexao);
        $this->assertSame(1, Agendamento::count());
    }

    public function test_edicoes_simultaneas_para_o_mesmo_horario_so_uma_passa(): void
    {
        DB::reconnect($this->conexao);
        $um = Agendamento::factory()->create([
            'user_id' => $this->usuario->id,
            'inicio' => now()->addDays(2)->setTime(7, 0),
            'fim' => now()->addDays(2)->setTime(8, 0),
        ]);
        $outro = Agendamento::factory()->create([
            'user_id' => $this->usuario->id,
            'inicio' => now()->addDays(2)->setTime(11, 0),
            'fim' => now()->addDays(2)->setTime(12, 0),
        ]);
        DB::disconnect($this->conexao);

        // Os dois tentam mover para 09:00–10:00 ao mesmo tempo.
        $destino = ['inicio' => $this->horario(9), 'fim' => $this->horario(10)];
        $status = $this->dispararJuntos([
            ['PATCH', "/api/agendamentos/{$um->id}", $destino],
            ['PATCH', "/api/agendamentos/{$outro->id}", $destino],
        ]);

        sort($status);
        $this->assertSame([200, 422], $status);

        DB::reconnect($this->conexao);
        $noDestino = Agendamento::where('inicio', '<', now()->addDays(2)->setTime(10, 0))
            ->where('fim', '>', now()->addDays(2)->setTime(9, 0))
            ->count();
        $this->assertSame(1, $noDestino);
    }

    public function test_criar_e_editar_ao_mesmo_tempo_para_o_mesmo_horario_so_um_passa(): void
    {
        DB::reconnect($this->conexao);
        $existente = Agendamento::factory()->create([
            'user_id' => $this->usuario->id,
            'inicio' => now()->addDays(2)->setTime(11, 0),
            'fim' => now()->addDays(2)->setTime(12, 0),
        ]);
        DB::disconnect($this->conexao);

        // Criar 09:00–10:00 e mover o existente para 09:00–10:00, juntos:
        // os dois caminhos disputam a mesma trava, então só um entra.
        $destino = ['inicio' => $this->horario(9), 'fim' => $this->horario(10)];
        $status = $this->dispararJuntos([
            ['POST', '/api/agendamentos', ['titulo' => 'Novo'] + $destino],
            ['PATCH', "/api/agendamentos/{$existente->id}", $destino],
        ]);

        sort($status);
        $this->assertContains($status, [[200, 422], [201, 422]]);

        DB::reconnect($this->conexao);
        $noDestino = Agendamento::where('inicio', '<', now()->addDays(2)->setTime(10, 0))
            ->where('fim', '>', now()->addDays(2)->setTime(9, 0))
            ->count();
        $this->assertSame(1, $noDestino);
    }
}
