<?php
declare(strict_types=1);

// Geplante Aufgabe (plugin.json «tasks»): easychurch stoesst den Nachtlauf an, das Ergebnis steht unter System → Geplante Aufgaben.
require __DIR__ . '/../lib/functions.php';
require __DIR__ . '/../lib/hooks.php';
require __DIR__ . '/../lib/nightly.php';
@set_time_limit(900);   // mehrere Geraete nacheinander, jedes mit eigener Wartezeit
runHook(static function (array $payload): array {
    if (($payload['event'] ?? '') !== 'task' || ($payload['task'] ?? '') !== 'nightly') {
        return [1, ['Unbekannte Aufgabe.']];
    }
    return cronSetDefaultsSummary(...cronSetDefaultsRun());
});
