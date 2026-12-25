<?php

namespace App\Http\Requests;

use App\Models\Agendamento;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Na edição parcial, o que não veio no pedido continua valendo.
            $atual = $this->route('agendamento');
            $inicio = $this->filled('inicio')
                ? Carbon::parse($this->input('inicio'))->setTimezone(config('app.timezone'))
                : $atual?->inicio;
            $fim = $this->filled('fim')
                ? Carbon::parse($this->input('fim'))->setTimezone(config('app.timezone'))
                : $atual?->fim;

            if (! $inicio || ! $fim) {
                return;
            }

            if ($fim->lessThanOrEqualTo($inicio)) {
                $validator->errors()->add('fim', 'O fim precisa ser depois do início.');

                return;
            }

            // Criar no passado não faz sentido; na edição, só barra se o início
            // foi enviado (mexer só no título de um horário antigo continua ok).
            if ($this->isMethod('post') || $this->filled('inicio')) {
                if ($inicio->lessThan(now())) {
                    $validator->errors()->add('inicio', 'Não dá para agendar no passado.');

                    return;
                }
            }

            // Sobreposição: encostar no fim do anterior pode, invadir não.
            // Por isso as comparações são estritas (< e >), sem igualdade.
            $conflito = $this->user()->agendamentos()
                ->when($atual, fn ($q) => $q->whereKeyNot($atual->id))
                ->where('inicio', '<', $fim)
                ->where('fim', '>', $inicio)
                ->exists();

            if ($conflito) {
                $validator->errors()->add(
                    'inicio',
                    'Esse horário se sobrepõe a outro agendamento seu.'
                );
            }
        });
    }
}
