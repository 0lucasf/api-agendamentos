<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_cadastro_cria_usuario_e_devolve_token(): void
    {
        $resposta = $this->postJson('/api/cadastro', [
            'name' => 'Maria Silva',
            'email' => 'maria@exemplo.com',
            'password' => 'senha123',
            'password_confirmation' => 'senha123',
        ]);

        $resposta->assertCreated()
            ->assertJsonPath('usuario.name', 'Maria Silva')
            ->assertJsonPath('usuario.email', 'maria@exemplo.com')
            ->assertJsonStructure(['usuario' => ['id', 'name', 'email'], 'token']);

        $this->assertDatabaseHas('users', ['email' => 'maria@exemplo.com']);
        // A senha nunca volta na resposta.
        $resposta->assertJsonMissingPath('usuario.password');
    }

    public function test_cadastro_recusa_email_repetido(): void
    {
        User::factory()->create(['email' => 'maria@exemplo.com']);

        $this->postJson('/api/cadastro', [
            'name' => 'Outra Maria',
            'email' => 'maria@exemplo.com',
            'password' => 'senha123',
            'password_confirmation' => 'senha123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_cadastro_recusa_senha_curta_e_confirmacao_diferente(): void
    {
        $this->postJson('/api/cadastro', [
            'name' => 'Maria Silva',
            'email' => 'maria@exemplo.com',
            'password' => 'curta',
            'password_confirmation' => 'outra-senha',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_login_com_senha_certa_devolve_token(): void
    {
        User::factory()->create([
            'email' => 'maria@exemplo.com',
            'password' => 'senha123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'maria@exemplo.com',
            'password' => 'senha123',
        ])->assertOk()->assertJsonStructure(['usuario', 'token']);
    }

    public function test_login_com_senha_errada_e_recusado(): void
    {
        User::factory()->create([
            'email' => 'maria@exemplo.com',
            'password' => 'senha123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'maria@exemplo.com',
            'password' => 'senha-errada',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_me_devolve_o_usuario_do_token(): void
    {
        $usuario = User::factory()->create();
        $token = $usuario->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('usuario.id', $usuario->id)
            ->assertJsonPath('usuario.email', $usuario->email);
    }

    public function test_logout_revoga_o_token(): void
    {
        $usuario = User::factory()->create();
        $token = $usuario->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // O guard fica resolvido entre pedidos no mesmo teste; limpar força
        // a conferência real do token revogado, como num pedido HTTP novo.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_sem_token_tudo_responde_401(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();
        $this->getJson('/api/agendamentos')->assertUnauthorized();
        $this->postJson('/api/agendamentos', [])->assertUnauthorized();
        $this->getJson('/api/agendamentos/1')->assertUnauthorized();
        $this->putJson('/api/agendamentos/1', [])->assertUnauthorized();
        $this->deleteJson('/api/agendamentos/1')->assertUnauthorized();
    }

    public function test_token_invalido_responde_401(): void
    {
        $this->withToken('token-que-nao-existe')->getJson('/api/me')->assertUnauthorized();
    }

    public function test_cadastro_recusa_email_repetido_com_caixa_diferente(): void
    {
        $this->postJson('/api/cadastro', [
            'name' => 'Maria Silva',
            'email' => 'Maria@Exemplo.com',
            'password' => 'senha123',
            'password_confirmation' => 'senha123',
        ])->assertCreated()->assertJsonPath('usuario.email', 'maria@exemplo.com');

        $this->postJson('/api/cadastro', [
            'name' => 'Outra Maria',
            'email' => 'MARIA@EXEMPLO.COM',
            'password' => 'senha123',
            'password_confirmation' => 'senha123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_aceita_email_com_caixa_diferente(): void
    {
        User::factory()->create([
            'email' => 'maria@exemplo.com',
            'password' => 'senha123',
        ]);

        $this->postJson('/api/login', [
            'email' => 'MARIA@Exemplo.COM',
            'password' => 'senha123',
        ])->assertOk()->assertJsonStructure(['usuario', 'token']);
    }

    public function test_sem_token_sem_header_json_responde_401_e_nao_500(): void
    {
        // Cliente que não manda Accept: application/json (curl simples,
        // navegador) também recebe 401 em JSON, nunca redirect/500.
        $this->get('/api/me')->assertUnauthorized()
            ->assertJsonPath('message', 'Não autenticado.');
        $this->get('/api/agendamentos')->assertUnauthorized();
    }
}
