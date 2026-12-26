<?php

/**
 * Trabalhador do teste de concorrência: sobe a aplicação, avisa que está
 * pronto, espera o sinal de largada e faz UM pedido HTTP de verdade
 * (passando por autenticação, validação e controller), gravando o status
 * da resposta num arquivo para o teste conferir.
 *
 * Uso: php concorrencia-worker.php <metodo> <caminho> <token> <json>
 *      <arquivo-pronto> <arquivo-largada> <arquivo-resultado>
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

[, $metodo, $caminho, $token, $json, $pronto, $largada, $resultado] = $argv;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

// Pronto e esperando: todos os trabalhadores largam juntos, para a
// disputa acontecer de verdade e não um pedido depois do outro.
touch($pronto);
$limite = microtime(true) + 15;
while (! file_exists($largada)) {
    if (microtime(true) > $limite) {
        file_put_contents($resultado, "0\nsem largada");

        exit(1);
    }
    usleep(500);
}

$pedido = Request::create($caminho, $metodo, [], [], [], [
    'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
], $json);

$resposta = $kernel->handle($pedido);
file_put_contents($resultado, $resposta->getStatusCode()."\n".$resposta->getContent());
$kernel->terminate($pedido, $resposta);
