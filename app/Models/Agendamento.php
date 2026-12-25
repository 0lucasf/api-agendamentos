<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\AgendamentoFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Agendamento extends Model
{
    /** @use HasFactory<AgendamentoFactory> */
    use HasFactory;

    protected $fillable = [
        'titulo',
        'descricao',
        'inicio',
        'fim',
    ];

    protected function casts(): array
    {
        return [
            'inicio' => 'datetime',
            'fim' => 'datetime',
        ];
    }

    // Guarda sempre no fuso da aplicação (UTC), mesmo se o cliente
    // mandar o horário com outro deslocamento, ex.: 2027-01-10T09:00:00-03:00.
    protected function inicio(): Attribute
    {
        return Attribute::set(fn ($valor) => Carbon::parse($valor)->setTimezone(config('app.timezone')));
    }

    protected function fim(): Attribute
    {
        return Attribute::set(fn ($valor) => Carbon::parse($valor)->setTimezone(config('app.timezone')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
