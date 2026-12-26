<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AgendamentoRequest;
use App\Http\Resources\AgendamentoResource;
use App\Models\Agendamento;
use App\Services\AgendamentoService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AgendamentoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'data' => ['nullable', 'date_format:Y-m-d'],
            'de' => ['nullable', 'date'],
            'ate' => ['nullable', 'date', 'after_or_equal:de'],
        ], [
            'data.date_format' => 'A data precisa estar no formato AAAA-MM-DD.',
            'de.date' => 'O filtro "de" precisa ser uma data válida.',
            'ate.date' => 'O filtro "ate" precisa ser uma data válida.',
            'ate.after_or_equal' => 'O filtro "ate" precisa ser igual ou depois do "de".',
        ]);

        $query = $request->user()->agendamentos()->orderBy('inicio');

        if (! empty($filtros['data'])) {
            $dia = Carbon::parse($filtros['data']);
            $query->whereBetween('inicio', [$dia->copy()->startOfDay(), $dia->copy()->endOfDay()]);
        }

        if (! empty($filtros['de'])) {
            $query->where('inicio', '>=', Carbon::parse($filtros['de'])->setTimezone(config('app.timezone')));
        }

        if (! empty($filtros['ate'])) {
            $query->where('inicio', '<=', Carbon::parse($filtros['ate'])->setTimezone(config('app.timezone')));
        }

        return AgendamentoResource::collection($query->paginate(20));
    }

    public function store(AgendamentoRequest $request, AgendamentoService $servico): JsonResponse
    {
        // O serviço confere as regras de horário e grava dentro da
        // trava por usuário, para pedidos simultâneos não se sobreporem.
        $agendamento = $servico->criar($request->user(), $request->validated());

        return (new AgendamentoResource($agendamento))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Agendamento $agendamento): AgendamentoResource
    {
        $this->garanteDono($request, $agendamento);

        return new AgendamentoResource($agendamento);
    }

    public function update(AgendamentoRequest $request, Agendamento $agendamento, AgendamentoService $servico): AgendamentoResource
    {
        // A posse já foi conferida no AgendamentoRequest (404 se for de
        // outro) e o serviço confere de novo ao reler dentro da trava.
        $atualizado = $servico->atualizar($request->user(), $agendamento, $request->validated());

        return new AgendamentoResource($atualizado);
    }

    public function destroy(Request $request, Agendamento $agendamento): JsonResponse
    {
        $this->garanteDono($request, $agendamento);
        $agendamento->delete();

        return response()->json(['mensagem' => 'Agendamento cancelado.']);
    }

    /**
     * Horário de outra pessoa responde 404, igual a um id que não existe:
     * assim a API nem confirma que aquele registro existe.
     */
    private function garanteDono(Request $request, Agendamento $agendamento): void
    {
        abort_if($agendamento->user_id !== $request->user()->id, 404);
    }
}
