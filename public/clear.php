<?php

use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$commands = [
    'optimize:clear',
    'route:clear',
    'config:clear',
    'cache:clear',
    'view:clear',
];

$results = [];

foreach ($commands as $command) {
    $kernel->call($command);
    $results[$command] = trim($kernel->output()) ?: 'done';
}

header('Content-Type: application/json');
echo json_encode([
    'status' => 'success',
    'message' => 'Application cache cleared.',
    'commands' => $results,
], JSON_PRETTY_PRINT);
