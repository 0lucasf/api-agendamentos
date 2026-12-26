<?php

namespace App\Http\Requests;

use App\Models\Agendamento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Formato do pedido: campos obrigatórios, tipos e tamanhos.
 *
 * As regras de horário (fim depois do início, nada no passado, sem
 * sobreposição) ficam no AgendamentoService, porque elas precisam ser
 * conferidas dentro da trava que serializa os pedidos do usuário —
 * checar aqui, fora da trava, reabriria a corrida entre dois pedidos
 * simultâneos. As mensagens e o 422 continuam os mesmos.
 */
class AgendamentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $atual = $this->route('agendamento');

        // Horário de outra pessoa: 404 antes de qualquer validação,
        // igual a um id que não existe.
        if ($atual instanceof Agendamento && $atual->user_id !== $this->user()->id) {
            abort(404);
        }

        return true;
    }

    public function rules(): array
    {
        $criando = $this->isMethod('post');

        return [
            'titulo' => [$criando ? 'required' : 'sometimes', 'string', 'max:120'],
            'descricao' => ['nullable', 'string', 'max:2000'],
            'inicio' => [$criando ? 'required' : 'sometimes', 'date'],
            'fim' => [$criando ? 'required' : 'sometimes', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'titulo.required' => 'Informe o título do agendamento.',
            'titulo.string' => 'O título precisa ser um texto.',
            'titulo.max' => 'O título pode ter no máximo 120 caracteres.',
            'descricao.string' => 'A descrição precisa ser um texto.',
            'descricao.max' => 'A descrição pode ter no máximo 2000 caracteres.',
            'inicio.required' => 'Informe o início do agendamento.',
            'inicio.date' => 'O início precisa ser uma data e hora válidas.',
            'fim.required' => 'Informe o fim do agendamento.',
            'fim.date' => 'O fim precisa ser uma data e hora válidas.',
        ];
    }
}
