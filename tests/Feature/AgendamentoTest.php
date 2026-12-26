<?php

namespace Tests\Feature;

use App\Models\Agendamento;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AgendamentoTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = User::factory()->create();
        Sanctum::actingAs($this->usuario);
    }

    private function horario(int $dias = 2, int $hora = 9, int $minuto = 0): Carbon
    {
        return now()->addDays($dias)->setTime($hora, $minuto);
    }

    private function dados(array $extra = []): array
    {
        return array_merge([
            'titulo' => 'Consulta no dentista',
            'descricao' => 'Levar a carteirinha.',
            'inicio' => $this->horario()->toIso8601String(),
            'fim' => $this->horario(hora: 10)->toIso8601String(),
        ], $extra);
    }

    private function criar(array $extra = []): Agendamento
    {
        return Agendamento::factory()->create(array_merge([
            'user_id' => $this->usuario->id,
            'inicio' => $this->horario(),
            'fim' => $this->horario(hora: 10),
        ], $extra));
    }

    public function test_cria_agendamento(): void
    {
        $this->postJson('/api/agendamentos', $this->dados())
            ->assertCreated()
            ->assertJsonPath('data.titulo', 'Consulta no dentista')
            ->assertJsonPath('data.descricao', 'Levar a carteirinha.');

        $this->assertDatabaseHas('agendamentos', [
            'user_id' => $this->usuario->id,
            'titulo' => 'Consulta no dentista',
        ]);
    }

    public function test_descricao_e_opcional(): void
    {
        $dados = $this->dados();
        unset($dados['descricao']);

        $this->postJson('/api/agendamentos', $dados)
            ->assertCreated()
            ->assertJsonPath('data.descricao', null);
    }

    public function test_lista_so_os_proprios_agendamentos(): void
    {
        $this->criar(['titulo' => 'Meu horário']);
        Agendamento::factory()->create(['titulo' => 'Horário de outra pessoa']);

        $this->getJson('/api/agendamentos')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.titulo', 'Meu horário');
    }

    public function test_lista_filtra_por_dia_e_por_periodo(): void
    {
        $this->criar(['titulo' => 'Dia dois']);
        $this->criar([
            'titulo' => 'Dia cinco',
            'inicio' => $this->horario(dias: 5),
            'fim' => $this->horario(dias: 5, hora: 10),
        ]);

        $dia = $this->horario(dias: 5)->format('Y-m-d');
        $this->getJson("/api/agendamentos?data={$dia}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.titulo', 'Dia cinco');

        $de = $this->horario(dias: 4)->toIso8601String();
        $this->getJson('/api/agendamentos?de='.urlencode($de))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.titulo', 'Dia cinco');
    }

    public function test_ve_um_agendamento_proprio(): void
    {
        $agendamento = $this->criar();

        $this->getJson("/api/agendamentos/{$agendamento->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $agendamento->id);
    }

    public function test_atualiza_agendamento(): void
    {
        $agendamento = $this->criar();

        $this->putJson("/api/agendamentos/{$agendamento->id}", $this->dados([
            'titulo' => 'Consulta remarcada',
            'inicio' => $this->horario(hora: 11)->toIso8601String(),
            'fim' => $this->horario(hora: 12)->toIso8601String(),
        ]))->assertOk()->assertJsonPath('data.titulo', 'Consulta remarcada');

        $this->assertDatabaseHas('agendamentos', ['titulo' => 'Consulta remarcada']);
    }

    public function test_atualizacao_parcial_so_mexe_no_que_veio(): void
    {
        $agendamento = $this->criar(['titulo' => 'Antes']);

        $this->patchJson("/api/agendamentos/{$agendamento->id}", ['titulo' => 'Depois'])
            ->assertOk()
            ->assertJsonPath('data.titulo', 'Depois');

        $this->assertTrue($agendamento->refresh()->inicio->equalTo($this->horario()));
    }

    public function test_cancela_agendamento(): void
    {
        $agendamento = $this->criar();

        $this->deleteJson("/api/agendamentos/{$agendamento->id}")->assertOk();

        $this->assertDatabaseMissing('agendamentos', ['id' => $agendamento->id]);
        $this->getJson("/api/agendamentos/{$agendamento->id}")->assertNotFound();
    }

    public function test_nao_ve_agendamento_de_outro_usuario(): void
    {
        $deOutro = Agendamento::factory()->create();

        $this->getJson("/api/agendamentos/{$deOutro->id}")->assertNotFound();
    }

    public function test_nao_edita_agendamento_de_outro_usuario(): void
    {
        $deOutro = Agendamento::factory()->create(['titulo' => 'Intocável']);

        $this->putJson("/api/agendamentos/{$deOutro->id}", $this->dados())
            ->assertNotFound();

        $this->assertDatabaseHas('agendamentos', ['titulo' => 'Intocável']);
    }

    public function test_nao_apaga_agendamento_de_outro_usuario(): void
    {
        $deOutro = Agendamento::factory()->create();

        $this->deleteJson("/api/agendamentos/{$deOutro->id}")->assertNotFound();

        $this->assertDatabaseHas('agendamentos', ['id' => $deOutro->id]);
    }

    public function test_sobreposicao_com_o_proprio_horario_e_recusada(): void
    {
        $this->criar(); // 09:00–10:00

        // Começa dentro, termina dentro, engloba e fica dentro: tudo recusa.
        foreach ([[9, 30, 10, 30], [8, 30, 9, 30], [8, 0, 11, 0], [9, 15, 9, 45]] as [$hi, $mi, $hf, $mf]) {
            $this->postJson('/api/agendamentos', $this->dados([
                'inicio' => $this->horario(hora: $hi, minuto: $mi)->toIso8601String(),
                'fim' => $this->horario(hora: $hf, minuto: $mf)->toIso8601String(),
            ]))->assertUnprocessable()->assertJsonValidationErrors('inicio');
        }

        $this->assertDatabaseCount('agendamentos', 1);
    }

    public function test_encostar_no_horario_anterior_ou_seguinte_pode(): void
    {
        $this->criar(); // 09:00–10:00

        $this->postJson('/api/agendamentos', $this->dados([
            'titulo' => 'Logo depois',
            'inicio' => $this->horario(hora: 10)->toIso8601String(),
            'fim' => $this->horario(hora: 11)->toIso8601String(),
        ]))->assertCreated();

        $this->postJson('/api/agendamentos', $this->dados([
            'titulo' => 'Logo antes',
            'inicio' => $this->horario(hora: 8)->toIso8601String(),
            'fim' => $this->horario(hora: 9)->toIso8601String(),
        ]))->assertCreated();

        $this->assertDatabaseCount('agendamentos', 3);
    }

    public function test_mesmo_horario_de_outro_usuario_nao_bloqueia(): void
    {
        Agendamento::factory()->create([
            'inicio' => $this->horario(),
            'fim' => $this->horario(hora: 10),
        ]);

        $this->postJson('/api/agendamentos', $this->dados())->assertCreated();
    }

    public function test_editar_para_cima_de_outro_horario_proprio_e_recusado(): void
    {
        $this->criar(); // 09:00–10:00
        $segundo = $this->criar([
            'inicio' => $this->horario(hora: 11),
            'fim' => $this->horario(hora: 12),
        ]);

        $this->patchJson("/api/agendamentos/{$segundo->id}", [
            'inicio' => $this->horario(hora: 9, minuto: 30)->toIso8601String(),
            'fim' => $this->horario(hora: 10, minuto: 30)->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('inicio');
    }

    public function test_editar_mantendo_o_proprio_horario_pode(): void
    {
        $agendamento = $this->criar();

        $this->patchJson("/api/agendamentos/{$agendamento->id}", [
            'titulo' => 'Mesmo horário, título novo',
            'inicio' => $this->horario()->toIso8601String(),
            'fim' => $this->horario(hora: 10)->toIso8601String(),
        ])->assertOk();
    }

    public function test_editar_so_o_fim_para_cima_de_outro_horario_e_recusado(): void
    {
        $primeiro = $this->criar(); // 09:00–10:00
        $this->criar([
            'inicio' => $this->horario(hora: 11),
            'fim' => $this->horario(hora: 12),
        ]);

        // Só o fim muda: o início que já estava gravado continua valendo
        // na checagem, então esticar até 11:30 invade o próximo.
        $this->patchJson("/api/agendamentos/{$primeiro->id}", [
            'fim' => $this->horario(hora: 11, minuto: 30)->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('inicio');
    }

    public function test_editar_so_o_titulo_de_horario_antigo_pode(): void
    {
        $antigo = $this->criar([
            'inicio' => now()->subDays(2)->setTime(9, 0),
            'fim' => now()->subDays(2)->setTime(10, 0),
        ]);

        $this->patchJson("/api/agendamentos/{$antigo->id}", ['titulo' => 'Título corrigido'])
            ->assertOk()
            ->assertJsonPath('data.titulo', 'Título corrigido');
    }

    public function test_agendamento_no_passado_e_recusado(): void
    {
        $this->postJson('/api/agendamentos', $this->dados([
            'inicio' => now()->subHour()->toIso8601String(),
            'fim' => now()->addHour()->toIso8601String(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('inicio');
    }

    public function test_mover_para_o_passado_e_recusado(): void
    {
        $agendamento = $this->criar();

        $this->patchJson("/api/agendamentos/{$agendamento->id}", [
            'inicio' => now()->subDay()->toIso8601String(),
            'fim' => now()->subDay()->addHour()->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('inicio');
    }

    public function test_fim_igual_ou_antes_do_inicio_e_recusado(): void
    {
        foreach ([9, 8] as $horaFim) {
            $this->postJson('/api/agendamentos', $this->dados([
                'fim' => $this->horario(hora: $horaFim)->toIso8601String(),
            ]))->assertUnprocessable()->assertJsonValidationErrors('fim');
        }
    }

    public function test_campos_obrigatorios_e_formatos(): void
    {
        $this->postJson('/api/agendamentos', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['titulo', 'inicio', 'fim']);

        $this->postJson('/api/agendamentos', $this->dados([
            'titulo' => str_repeat('a', 121),
            'inicio' => 'não é uma data',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['titulo', 'inicio']);
    }

    public function test_horario_com_fuso_e_guardado_no_instante_certo(): void
    {
        // 09:00 em -03:00 é 12:00 UTC.
        $dia = now()->addDays(2)->format('Y-m-d');

        $resposta = $this->postJson('/api/agendamentos', $this->dados([
            'inicio' => "{$dia}T09:00:00-03:00",
            'fim' => "{$dia}T10:00:00-03:00",
        ]))->assertCreated();

        $this->assertStringStartsWith("{$dia}T12:00:00", $resposta->json('data.inicio'));
    }

    public function test_nao_da_para_criar_em_nome_de_outro_usuario(): void
    {
        $outro = User::factory()->create();

        $this->postJson('/api/agendamentos', $this->dados(['user_id' => $outro->id]))
            ->assertCreated();

        $this->assertDatabaseHas('agendamentos', ['user_id' => $this->usuario->id]);
        $this->assertDatabaseMissing('agendamentos', ['user_id' => $outro->id]);
    }

    public function test_filtro_so_com_ate_funciona(): void
    {
        $this->criar(['titulo' => 'Perto']);
        $this->criar([
            'titulo' => 'Longe',
            'inicio' => $this->horario(dias: 20),
            'fim' => $this->horario(dias: 20, hora: 10),
        ]);

        $ate = $this->horario(dias: 10)->toIso8601String();
        $this->getJson('/api/agendamentos?ate='.urlencode($ate))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.titulo', 'Perto');
    }
}
