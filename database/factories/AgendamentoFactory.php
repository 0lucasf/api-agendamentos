<?php

namespace Database\Factories;

use App\Models\Agendamento;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Agendamento>
 */
class AgendamentoFactory extends Factory
{
    protected $model = Agendamento::class;

    public function definition(): array
    {
        $inicio = now()->addDays(fake()->numberBetween(1, 30))
            ->setTime(fake()->numberBetween(8, 16), 0);

        return [
            'user_id' => User::factory(),
            'titulo' => fake()->sentence(3),
            'descricao' => fake()->optional()->sentence(),
            'inicio' => $inicio,
            'fim' => $inicio->copy()->addHour(),
        ];
    }
}
