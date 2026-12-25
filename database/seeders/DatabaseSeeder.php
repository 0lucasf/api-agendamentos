<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Usuário de demonstração, só para testar localmente.
     * A senha abaixo é fictícia e conhecida de propósito (está no README);
     * nunca use algo assim num sistema de verdade.
     */
    public function run(): void
    {
        $usuario = User::updateOrCreate(
            ['email' => 'demo@exemplo.com'],
            ['name' => 'Usuário Demo', 'password' => 'senha123']
        );

        $exemplos = [
            ['titulo' => 'Consulta no dentista', 'descricao' => 'Levar a carteirinha do plano.', 'dias' => 2, 'hora' => 9],
            ['titulo' => 'Reunião com cliente', 'descricao' => 'Apresentar a proposta nova.', 'dias' => 3, 'hora' => 14],
            ['titulo' => 'Aula de inglês', 'descricao' => null, 'dias' => 5, 'hora' => 19],
        ];

        foreach ($exemplos as $exemplo) {
            $inicio = now()->addDays($exemplo['dias'])->setTime($exemplo['hora'], 0);

            $usuario->agendamentos()->updateOrCreate(
                ['titulo' => $exemplo['titulo']],
                [
                    'descricao' => $exemplo['descricao'],
                    'inicio' => $inicio,
                    'fim' => $inicio->copy()->addHour(),
                ]
            );
        }
    }
}
