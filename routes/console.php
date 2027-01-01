<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Limpeza dos tokens expirados: apaga da tabela os que venceram há
// mais de 24 horas (a folga evita apagar token no limite do prazo).
// Token expirado já é recusado pelo guard mesmo sem a limpeza; isto é
// só para a tabela não crescer para sempre. Precisa do agendador do
// Laravel rodando (php artisan schedule:work ou cron chamando
// schedule:run a cada minuto).
Schedule::command('sanctum:prune-expired --hours=24')->daily();
