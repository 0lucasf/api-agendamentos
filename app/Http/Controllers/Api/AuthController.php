<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function cadastro(Request $request): JsonResponse
    {
        $this->normalizarEmail($request);

        $dados = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required' => 'Informe o nome.',
            'name.max' => 'O nome pode ter no máximo 120 caracteres.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já está cadastrado.',
            'password.required' => 'Informe a senha.',
            'password.min' => 'A senha precisa ter pelo menos 8 caracteres.',
            'password.confirmed' => 'A confirmação da senha não confere.',
        ]);

        // Unicidade sem diferenciar caixa: "Maria@exemplo.com" e
        // "maria@exemplo.com" são a mesma conta. A checagem cobre
        // inclusive registro antigo gravado com maiúsculas; o índice
        // único do banco é a última trava numa corrida simultânea.
        if (User::whereRaw('LOWER(email) = ?', [$dados['email']])->exists()) {
            throw ValidationException::withMessages([
                'email' => ['Este e-mail já está cadastrado.'],
            ]);
        }

        try {
            $usuario = User::create($dados);
        } catch (QueryException $e) {
            // Dois cadastros simultâneos com o mesmo e-mail: quem perde a
            // corrida recebe o mesmo 422 de e-mail repetido, não um 500.
            // Outro erro de banco não é disfarçado de validação.
            if (! in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw $e;
            }

            throw ValidationException::withMessages([
                'email' => ['Este e-mail já está cadastrado.'],
            ]);
        }

        return response()->json([
            'usuario' => $this->dadosDoUsuario($usuario),
            ...$this->emitirToken($usuario),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $this->normalizarEmail($request);

        $dados = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'password.required' => 'Informe a senha.',
        ]);

        $usuario = User::whereRaw('LOWER(email) = ?', [$dados['email']])->first();

        if (! $usuario || ! Hash::check($dados['password'], $usuario->password)) {
            throw ValidationException::withMessages([
                'email' => ['E-mail ou senha incorretos.'],
            ]);
        }

        return response()->json([
            'usuario' => $this->dadosDoUsuario($usuario),
            ...$this->emitirToken($usuario),
        ]);
    }

    /**
     * Renovação com rotação: emite um token novo (com prazo cheio) e
     * revoga o token usado nesta requisição. O cliente troca o token
     * guardado pelo novo sem precisar digitar a senha de novo; o token
     * antigo para de valer na hora, então uma cópia vazada dele não
     * serve depois da renovação. Token já expirado não renova: a rota
     * exige autenticação, então ele recebe 401 e precisa logar.
     */
    public function renovarToken(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $tokenAtual = $usuario->currentAccessToken();

        $resposta = $this->emitirToken($usuario);

        // Só revoga o antigo depois que o novo existe: se a emissão
        // falhar, o cliente continua com o token atual válido. O
        // instanceof cobre autenticação por sessão (token transitório,
        // sem registro na tabela para apagar).
        if ($tokenAtual instanceof PersonalAccessToken) {
            $tokenAtual->delete();
        }

        return response()->json([
            'usuario' => $this->dadosDoUsuario($usuario),
            ...$resposta,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'usuario' => $this->dadosDoUsuario($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        // Revoga só o token usado nesta requisição; outros aparelhos seguem logados.
        $request->user()->currentAccessToken()->delete();

        return response()->json(['mensagem' => 'Logout feito.']);
    }

    /**
     * Emite um token com prazo de validade explícito (expires_at),
     * além do teto global de config/sanctum.php. Devolve o token e o
     * instante em que ele expira, para o cliente saber quando renovar
     * (POST /api/token/renovar) ou logar de novo.
     *
     * @return array{token: string, token_expira_em: ?string}
     */
    private function emitirToken(User $usuario): array
    {
        $ttlMinutos = (int) config('sanctum.expiration');

        // TTL <= 0 desliga a expiração (mesma semântica do guard do
        // Sanctum para o teto global). O padrão é 7 dias; desligar é
        // decisão explícita de quem opera, via .env.
        $expiraEm = $ttlMinutos > 0 ? now()->addMinutes($ttlMinutos) : null;

        $token = $usuario->createToken('api', ['*'], $expiraEm);

        return [
            'token' => $token->plainTextToken,
            'token_expira_em' => $expiraEm?->toIso8601String(),
        ];
    }

    /**
     * E-mail sempre em minúsculas (e sem espaços nas pontas) antes de
     * validar/gravar/buscar, para a caixa digitada não criar conta
     * duplicada nem impedir o login. Entrada malformada (array etc.)
     * fica como está e cai na validação, sem erro 500.
     */
    private function normalizarEmail(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }

        $nome = $request->input('name');
        if (is_string($nome)) {
            $request->merge(['name' => trim($nome)]);
        }
    }

    private function dadosDoUsuario(User $usuario): array
    {
        return [
            'id' => $usuario->id,
            'name' => $usuario->name,
            'email' => $usuario->email,
        ];
    }
}
