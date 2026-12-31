<?php

declare(strict_types=1);

/**
 * Prüft die Fortschreibung des Zählerstands (libs/EaseeMeter.php) ohne Symcon.
 * Aufruf: php tests/ZaehlerTest.php   (Rückgabe 0 = ok, 1 = Fehler)
 *
 * Ablauf je Fall: [Minute, 'c' = Cloud-Zählerstand | 's' = Energie Ladevorgang | 'u' = abgesteckt | 'r' = Button, Wert, (Zeitstempel-Minute)]
 */

require_once __DIR__ . '/../libs/EaseeMeter.php';

const T0 = 1798700000;

function run(array $steps, ?array $m = null): array
{
    $m = $m ?? EaseeMeter::Load('', 'EH123456');
    $outs = [];
    $log = [];
    foreach ($steps as $s) {
        [$min, $kind, $value] = $s;
        $now = T0 + (int) round($min * 60);
        $time = isset($s[3]) ? (float) (T0 + $s[3] * 60) : 0.0;
        $before = (float) $m['out'];
        if ($kind === 'c') {
            $m = EaseeMeter::Real($m, 1000.0 + $value, $time, $now, $log);
        } elseif ($kind === 's') {
            $m = EaseeMeter::Session($m, $value, $time, $now, $log);
        } elseif ($kind === 'u') {
            $m = EaseeMeter::Unplugged($m);
        } else {
            $m = EaseeMeter::Reset($m);
        }
        if ($kind !== 'r' && $m['out'] < $before) {
            $outs['rückwärts'] = true;
        }
        $m = EaseeMeter::Load((string) json_encode($m), 'EH123456'); // wie nach einem Neustart
        $outs[] = round($m['out'] - 1000.0, 3);
    }
    return [$outs, $m, $log];
}

$fail = 0;
function check(string $name, $is, $want): void
{
    global $fail;
    $ok = $is === $want || (is_float($want) && abs((float) $is - $want) < 0.002);
    $fail += $ok ? 0 : 1;
    printf("%s %s: %s%s\n", $ok ? 'OK    ' : 'FEHLER', $name, json_encode($is), $ok ? '' : ' statt ' . json_encode($want));
}
function last(array $r)
{
    return isset($r[0]['rückwärts']) ? 'rückwärts' : end($r[0]);
}

$start = [[0, 'c', 0.0], [0, 's', 0.0], [100, 's', 15.0], [200, 's', 29.9]];
check('Aussetzer auf 0', last(run([...$start, [201, 's', 0.0], [205, 's', 30.7]])), 30.7);
check('… mit Cloud-Wert dazwischen', last(run([...$start, [201, 's', 0.0], [202, 'c', 29.9], [205, 's', 30.7]])), 30.7);
check('… und weiter bis Ladeende', last(run([...$start, [201, 's', 0.0], [205, 's', 30.7], [280, 's', 40.31], [281, 'c', 40.31]])), 40.31);
check('Etwas älterer Wert ohne Zeit', last(run([...$start, [201, 's', 29.8], [201, 's', 29.85], [201, 's', 29.88], [205, 's', 30.7]])), 30.7);
check('Etwas älterer Wert mit Zeit', last(run([[0, 'c', 0.0, 0], [0, 's', 0.0, 0], [200, 's', 29.9, 200], [201, 's', 29.0, 195], [205, 's', 30.7, 205]])), 30.7);
check('Aussetzer zweimal', last(run([...$start, [201, 's', 0.0], [205, 's', 30.7], [206, 's', 0.0], [210, 's', 31.5]])), 31.5);
check('Aussetzer nach dem Abstecken', last(run([...$start, [201, 'u', 0], [202, 's', 0.0], [203, 's', 29.9]])), 29.9);
check('… mit etwas älterem Wert', last(run([...$start, [201, 'u', 0], [202, 's', 0.0], [203, 's', 29.8], [204, 's', 29.9]])), 29.9);
check('Neuer Ladevorgang, z. B. Phasenwechsel', last(run([...$start, [201, 's', 0.0], [206, 's', 0.4], [216, 's', 2.0]])), 31.9);
check('Neuer Ladevorgang nach Abstecken', last(run([...$start, [201, 'u', 0], [300, 's', 0.0], [305, 's', 0.4]])), 30.3);
check('Neuer Ladevorgang ohne die 0', last(run([...$start, [201, 'u', 0], [300, 's', 0.6]])), 30.5);
check('Neuer Ladevorgang mit Cloud-Wert dazwischen', last(run([...$start, [201, 's', 0.0], [206, 's', 0.4], [207, 'c', 30.3], [216, 's', 2.0], [220, 's', 2.5]])), 32.4);
check('Drei Ladevorgänge', last(run([...$start, [201, 's', 0.0], [206, 's', 0.4], [216, 's', 2.0], [230, 's', 0.0], [240, 's', 1.0], [250, 's', 2.0]])), 33.9);
check('Aussetzer über einen Zwischenwert', last(run([...$start, [201, 's', 12.0], [202, 's', 29.95]])), 29.95);
check('Aussetzer über 0 und Zwischenwert', last(run([...$start, [201, 's', 0.0], [202, 's', 12.0], [203, 's', 29.95]])), 29.95);
check('Symcon war 3 h aus, neuer Ladevorgang läuft', last(run([...$start, [380, 's', 12.0], [385, 's', 12.8]])), 42.7);
check('Symcon war 1 h aus, gleicher Ladevorgang', last(run([...$start, [260, 's', 40.0]])), 40.0);
check('Unmöglicher Sprung', last(run([...$start, [201, 's', 60.0]])), 29.9);
check('… der Cloud-Wert stellt es richtig', last(run([...$start, [201, 's', 60.0], [202, 'c', 60.0], [212, 's', 61.0]])), 61.0);
check('Älterer Cloud-Wert', last(run([[0, 'c', 0.0, 0], [0, 's', 0.0, 0], [60, 's', 10.0, 60], [61, 'c', 10.0, 61], [62, 'c', 5.0, 30], [70, 's', 11.0, 70]])), 11.0);
check('Abfrage wiederholt den Cloud-Wert', last(run([[0, 'c', 0.0, 0], [0, 's', 0.0, 0], [10, 's', 2.0, 10], [11, 'c', 0.0, 0], [20, 's', 3.0, 20], [21, 'c', 0.0, 0], [30, 's', 5.0, 30]])), 5.0);
check('… auch ohne Zeit', last(run([[0, 'c', 0.0], [0, 's', 0.0], [10, 's', 2.0], [11, 'c', 0.0], [20, 's', 3.0]])), 3.0);
check('Neue Instanz: erst Ladevorgang, dann Cloud', last(run([[0, 's', 5.0], [1, 'c', 100.0], [11, 's', 6.0]])), 101.0);

// Stand aus Build 34 mit doppelt gezähltem Ladevorgang
$old = EaseeMeter::Load('{"base":1040.31,"session":40.31,"last":40.31,"out":1061.38}', 'EH123456');
check('Alter Stand: läuft nicht zurück', last(run([[0, 'c', 40.31]], $old)), 61.38);
check('Alter Stand: Button setzt richtig', last(run([[0, 'c', 40.31], [1, 'r', 0]], $old)), 40.31);
check('… und zählt danach weiter', last(run([[0, 'c', 40.31], [1, 'r', 0], [2, 'u', 0], [60, 's', 0.0], [70, 's', 1.0], [80, 's', 2.0]], $old)), 42.31);
check('Andere Wallbox beginnt neu', EaseeMeter::Load('{"id":"EH1","base":5,"session":1,"last":1,"out":5}', 'EH2')['base'], null);
check('Zeit UTC', EaseeMeter::Time('2026-12-31T11:29:08.1234567Z', T0 + 86400), (float) strtotime('2026-12-31T11:29:08+00:00') + 0.1234567);
check('Zeit in der Zukunft', EaseeMeter::Time('2030-01-01T00:00:00Z', T0), 0.0);
check('Zeit unlesbar', EaseeMeter::Time('gestern', T0), 0.0);

echo $fail === 0 ? "Alle Prüfungen ok.\n" : $fail . " Fehler.\n";
exit($fail === 0 ? 0 : 1);
