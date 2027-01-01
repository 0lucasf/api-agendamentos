<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Expiração e rotação dos tokens Sanctum.
 *
 * Antes, os tokens não tinham prazo: valiam até o logout. Agora cada
 * token nasce com expires_at (7 dias por padrão, ver
 * config/sanctum.php) e o guard também impõe o teto global contado da
 * criação, o que cobre token antigo emitido sem expires_at.
 */
class TokenExpiracaoTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_devolve_token_com_prazo_de_validade(): void
    {
        User::factory()->create([
            'email' => 'maria@exemplo.com',
            'password' => 'senha123',
        ]);

        $resposta = $this->postJson('/api/login', [
            'email' => 'maria@exemplo.com',
            'password' => 'senha123',
        ])->assertOk()->assertJsonStructure(['usuario', 'token', 'token_expira_em']);

        // O prazo devolvido é o mesmo gravado no token, ~7 dias à frente.
        $expiraEm = Carbon::parse($resposta->json('token_expira_em'));
        $this->assertTrue(
            $expiraEm->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()),
            "token_expira_em fora do esperado: {$expiraEm}"
        );

        $token = PersonalAccessToken::sole();
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->equalTo($expiraEm));
    }

    public function test_token_valido_e_aceito_e_expirado_e_recusado(): void
    {
        $usuario = User::factory()->create();
        $token = $usuario->createToken('api', ['*'], now()->addMinute())->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk();

        // Passado o prazo, o mesmo token responde 401.
        $this->travel(2)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_token_antigo_sem_expires_at_respeita_o_teto_global(): void
    {
        $usuario = User::factory()->create();

        // Token como os emitidos antes desta mudança: sem expires_at,
        // criado há mais tempo que o teto de 7 dias.
        $token = $usuario->createToken('api')->plainTextToken;
        PersonalAccessToken::sole()->forceFill([
            'created_at' => now()->subDays(8),
        ])->save();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_renovar_rotaciona_o_token_e_revoga_o_antigo(): void
    {
        $usuario = User::factory()->create();
        $tokenAntigo = $usuario->createToken('api', ['*'], now()->addDay())->plainTextToken;

        $resposta = $this->withToken($tokenAntigo)
            ->postJson('/api/token/renovar')
            ->assertOk()
            ->assertJsonStructure(['usuario', 'token', 'token_expira_em']);

        $tokenNovo = $resposta->json('token');
        $this->assertNotSame($tokenAntigo, $tokenNovo);

        // Sobrou um token só: o novo, com prazo cheio de novo.
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertTrue(
            PersonalAccessToken::sole()->expires_at->isAfter(now()->addDays(6))
        );

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenAntigo)->getJson('/api/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenNovo)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('usuario.id', $usuario->id);
    }

    public function test_token_expirado_nao_renova(): void
    {
        $usuario = User::factory()->create();
        $token = $usuario->createToken('api', ['*'], now()->subMinute())->plainTextToken;

        $this->withToken($token)->postJson('/api/token/renovar')->assertUnauthorized();

        // Nenhum token novo foi emitido na tentativa.
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_renovar_sem_token_responde_401(): void
    {
        $this->postJson('/api/token/renovar')->assertUnauthorized();
    }
}
