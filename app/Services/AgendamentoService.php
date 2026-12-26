<?php

namespace App\Services;

use App\Models\Agendamento;
use App\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Criar e editar agendamento, com as regras de horário conferidas e a
 * gravação feitas dentro da mesma trava.
 *
 * Antes, a sobreposição era checada na validação do pedido e o registro
 * só era gravado depois, no controller: dois pedidos simultâneos do
 * mesmo usuário passavam os dois na checagem (nenhum tinha gravado
 * ainda) e os dois horários sobrepostos entravam. Checar e gravar
 * precisam ser uma coisa só, serializada por usuário.
 */
class AgendamentoService
{
    public function criar(User $usuario, array $dados): Agendamento
    {
        return $this->serializadoPorUsuario($usuario, function () use ($usuario, $dados) {
            $inicio = $this->instante($dados['inicio']);
            $fim = $this->instante($dados['fim']);

            $this->validaHorario($usuario, $inicio, $fim, ignorarId: null, checaPassado: true);

            return $usuario->agendamentos()->create($dados);
        });
    }

    public function atualizar(User $usuario, Agendamento $agendamento, array $dados): Agendamento
    {
        return $this->serializadoPorUsuario($usuario, function () use ($usuario, $agendamento, $dados) {
            // Relê dentro da trava, escopado ao dono: pega o estado mais
            // novo (outro pedido pode ter mexido) e horário de outra
            // pessoa — ou apagado no meio do caminho — responde 404.
            $atual = $usuario->agendamentos()
                ->whereKey($agendamento->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Na edição parcial, o que não veio no pedido continua valendo.
            $inicio = array_key_exists('inicio', $dados) ? $this->instante($dados['inicio']) : $atual->inicio;
            $fim = array_key_exists('fim', $dados) ? $this->instante($dados['fim']) : $atual->fim;

            // Só barra passado se o início foi enviado: mexer só no
            // título de um horário antigo continua podendo.
            $this->validaHorario(
                $usuario,
                $inicio,
                $fim,
                ignorarId: $atual->id,
                checaPassado: array_key_exists('inicio', $dados),
            );

            $atual->update($dados);

            return $atual->refresh();
        });
    }

    private function instante(string $valor): Carbon
    {
        return Carbon::parse($valor)->setTimezone(config('app.timezone'));
    }

    private function validaHorario(
        User $usuario,
        Carbon $inicio,
        Carbon $fim,
        ?int $ignorarId,
        bool $checaPassado,
    ): void {
        if ($fim->lessThanOrEqualTo($inicio)) {
            throw ValidationException::withMessages([
                'fim' => 'O fim precisa ser depois do início.',
            ]);
        }

        if ($checaPassado && $inicio->lessThan(now())) {
            throw ValidationException::withMessages([
                'inicio' => 'Não dá para agendar no passado.',
            ]);
        }

        // Sobreposição: encostar no fim do anterior pode, invadir não.
        // Por isso as comparações são estritas (< e >), sem igualdade.
        $conflito = $usuario->agendamentos()
            ->when($ignorarId, fn ($q) => $q->whereKeyNot($ignorarId))
            ->where('inicio', '<', $fim)
            ->where('fim', '>', $inicio)
            ->exists();

        if ($conflito) {
            throw ValidationException::withMessages([
                'inicio' => 'Esse horário se sobrepõe a outro agendamento seu.',
            ]);
        }
    }

    /**
     * Roda a operação com os pedidos do mesmo usuário um de cada vez.
     *
     * MySQL/PostgreSQL: transação comum e trava na linha do usuário
     * (SELECT ... FOR UPDATE). O segundo pedido espera o primeiro
     * terminar e, quando entra, a checagem de sobreposição já enxerga o
     * horário gravado. Usuários diferentes não se bloqueiam.
     *
     * SQLite: lockForUpdate não existe (a gramática ignora) e a
     * transação comum começa preguiçosa (DEFERRED), então a trava é o
     * BEGIN IMMEDIATE, que pega a trava de escrita do banco antes de
     * qualquer leitura. Quem chega depois espera o busy_timeout
     * (config/database.php) em vez de receber "database is locked".
     * O preço é que o SQLite serializa a escrita do banco inteiro,
     * não só a do usuário — para o tamanho deste projeto, tudo bem.
     *
     * Se já existe uma transação aberta (nos testes, o RefreshDatabase
     * envolve cada teste numa), cai para a transação aninhada comum:
     * ali é uma conexão só, sem outro processo disputando.
     */
    private function serializadoPorUsuario(User $usuario, Closure $operacao): mixed
    {
        $conexao = DB::connection();

        if ($conexao->getDriverName() === 'sqlite' && $conexao->transactionLevel() === 0) {
            $conexao->statement('BEGIN IMMEDIATE');

            try {
                $resultado = $this->comTravaDoUsuario($usuario, $operacao);
                $conexao->statement('COMMIT');

                return $resultado;
            } catch (Throwable $erro) {
                try {
                    $conexao->statement('ROLLBACK');
                } catch (Throwable) {
                    // Sem transação ativa para desfazer; o erro que
                    // importa é o original.
                }

                throw $erro;
            }
        }

        // Tentativas extras só para deadlock, que o banco desfaz inteiro;
        // erro de validação não é repetido.
        return DB::transaction(
            fn () => $this->comTravaDoUsuario($usuario, $operacao),
            attempts: 3,
        );
    }

    private function comTravaDoUsuario(User $usuario, Closure $operacao): mixed
    {
        // Trava sempre na mesma ordem (primeiro o dono, depois os
        // horários) para dois pedidos não se travarem um ao outro.
        // No SQLite isto é só uma leitura; quem trava lá é o
        // BEGIN IMMEDIATE acima.
        User::query()->whereKey($usuario->id)->lockForUpdate()->firstOrFail();

        return $operacao();
    }
}
