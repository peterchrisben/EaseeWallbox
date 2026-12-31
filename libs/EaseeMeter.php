<?php

declare(strict_types=1);

/**
 * Zählerstand (Mr) zwischen den Cloud-Werten fortschreiben – reine Rechnung ohne Symcon (Test: tests/ZaehlerTest.php).
 *
 * Die Cloud liefert den echten Zählerstand (Obs 124) nur etwa stündlich, die Energie des Ladevorgangs (Obs 121)
 * aber alle paar Minuten. Dazwischen gilt:
 *   Zählerstand = letzter echter Wert + (Energie Ladevorgang jetzt − Energie Ladevorgang beim echten Wert)
 *
 * Geht die Energie des Ladevorgangs zurück, ist das entweder ein neuer Ladevorgang oder nur ein Aussetzer bzw. ein
 * verspäteter älterer Wert (z. B. nach dem Neuverbinden). Bis Build 34 galt jeder Rückgang als neuer Ladevorgang,
 * dadurch wurde die Energie doppelt gezählt. Seit Build 35 bleibt der Zählerstand stehen, bis klar ist, was es war:
 *   - der alte Wert ist wieder erreicht     → Aussetzer, es geht normal weiter
 *   - die Werte steigen von unten neu an    → neuer Ladevorgang, der Zuwachs wird nachgetragen
 *
 * Zustand: base/session = echter Zählerstand und Energie des Ladevorgangs dazu, last/okTime = letzte gültige Energie
 * und ihre Zeit, out = ausgegebener Wert (läuft nie rückwärts), drop = offener Rückgang, fresh = Auto war seit dem
 * letzten neuen Ladevorgang abgesteckt, realTime/lastTime = Zeitstempel der Cloud (0 = unbekannt).
 */
final class EaseeMeter
{
    /** Mehr Leistung schafft keine Wallbox (3 × 32 A), kW */
    private const MAX_POWER = 23.0;

    /** Spielraum bei der Prüfung „kann das in der Zeit geladen worden sein?“, kWh */
    private const TOLERANCE = 1.0;

    /** Rückgang nach dieser Zeit auch ohne Start bei null als neuen Ladevorgang werten, Sekunden */
    private const DROP_MAX_AGE = 1800;

    /** Gespeicherten Zustand lesen – auch den von Build 15 bis 34. Eine andere Wallbox beginnt neu. */
    public static function Load(string $json, string $chargerID): array
    {
        $new = ['id' => $chargerID, 'base' => null, 'session' => null, 'last' => null, 'out' => 0.0, 'real' => null,
            'realTime' => 0.0, 'lastTime' => 0.0, 'okTime' => 0.0, 'drop' => null, 'fresh' => false];
        $m = json_decode($json, true);
        if (!is_array($m) || (isset($m['id']) && $m['id'] !== $chargerID)) {
            return $new;
        }
        return ['id' => $chargerID] + $m + $new;
    }

    /** Zeitstempel der Easee-Cloud (UTC) → Sekunden mit Nachkommastellen, 0 = unbekannt oder unglaubwürdig */
    public static function Time(string $text, int $now): float
    {
        if (!preg_match('/^(\d{4}-\d\d-\d\d)[T ](\d\d:\d\d:\d\d)(\.\d+)?\s*(Z|[+-]\d\d:?\d\d)?$/', trim($text), $p)) {
            return 0.0;
        }
        $zone = ($p[4] ?? '') === '' || $p[4] === 'Z' ? '+00:00' : $p[4];
        $time = strtotime($p[1] . 'T' . $p[2] . $zone);
        return $time === false || $time < 86400 || $time > $now + 300 ? 0.0 : $time + (float) ('0' . ($p[3] ?? ''));
    }

    /** Auto abgesteckt: Der nächste Rückgang ist sehr wahrscheinlich ein neuer Ladevorgang. */
    public static function Unplugged(array $m): array
    {
        $m['fresh'] = true;
        return $m;
    }

    /** Echter Zählerstand der Cloud (Obs 124); $time = Zeitstempel der Cloud, 0 = unbekannt */
    public static function Real(array $m, float $value, float $time, int $now, array &$log): array
    {
        if ($time > 0.0 && $time < (float) $m['realTime']) {
            $log[] = sprintf('Älterer Cloud-Wert %.3f kWh übergangen', $value);
            return $m;
        }
        // Dieselbe Meldung noch einmal (die Kontrollabfrage liefert den letzten, bis zu einer Stunde alten Wert):
        // nicht neu ansetzen, sonst ginge der Zuwachs seit dieser Meldung verloren
        $same = $m['real'] ?? $m['base'];
        if ($same !== null && abs($value - (float) $same) < 0.0005 && ((float) $m['realTime'] <= 0.0 || $time <= (float) $m['realTime'])) {
            $m['real'] = $value;
            $m['realTime'] = $time > 0.0 ? $time : (float) $m['realTime'];
            return self::Output($m);
        }
        $m['realTime'] = $time > 0.0 ? $time : (float) $m['realTime'];
        $m['real'] = $value;
        $m['base'] = $value;
        $m['session'] = $m['last'];
        if (is_array($m['drop'])) {
            $m['drop']['real'] = $m['drop']['now'];      // zählt nur, wenn sich ein neuer Ladevorgang bestätigt
        }
        $m = self::Output($m);
        $over = (float) $m['out'] - (float) self::Estimate($m);
        $log[] = sprintf('Cloud %.3f kWh', $value) . ($over > 0.05 ? sprintf(' – angezeigt werden %.3f kWh, also %.3f zu viel', $m['out'], $over) : '');
        return $m;
    }

    /** Energie des Ladevorgangs (Obs 121); $time = Zeitstempel der Cloud, 0 = unbekannt */
    public static function Session(array $m, float $value, float $time, int $now, array &$log): array
    {
        if ($time > 0.0 && $time < (float) $m['lastTime']) {
            if ($m['last'] === null || abs($value - (float) $m['last']) > 0.001) {
                $log[] = sprintf('Älterer Wert des Ladevorgangs %.3f kWh übergangen (aktuell %.3f)', $value, (float) $m['last']);
            }
            return $m;
        }
        $m['lastTime'] = $time > 0.0 ? $time : (float) $m['lastTime'];
        $stamp = $time > 0.0 ? $time : (float) $now;

        if ($m['last'] === null) {
            $m['last'] = $value;
            $m['session'] = $m['session'] ?? $value;
            $m['okTime'] = $stamp;
            return $m;
        }
        $last = (float) $m['last'];
        $limit = (float) $m['okTime'] > 0.0
            ? max(0.0, $stamp - (float) $m['okTime']) / 3600 * self::MAX_POWER + self::TOLERANCE
            : PHP_FLOAT_MAX;                             // Stand aus Build 15 bis 34 ohne Zeit

        if ($value > $last - 0.001) {
            if (is_array($m['drop'])) {
                if ($m['drop']['rises'] >= 1 && ($m['drop']['zero'] || $m['fresh']) && $value <= $limit) {
                    // Begann bei null und stieg an: neuer Ladevorgang, der den alten schon überholt hat
                    return self::Confirm($m, $value, $stamp, $log);
                }
                $m['drop'] = null;
                $log[] = sprintf('Ladevorgang wieder bei %.3f kWh – war nur ein Aussetzer', $value);
            }
            if ($value - $last > $limit && $m['session'] !== null) {
                // In der Zeit nicht zu schaffen: zählt erst mit dem nächsten Cloud-Wert
                $m['session'] = (float) $m['session'] + ($value - $last);
                $log[] = sprintf('Sprung um %.3f kWh ist in der Zeit nicht möglich (höchstens %.3f) – warte auf den Cloud-Wert', $value - $last, $limit);
            }
            $m['last'] = max($last, $value);
            $m['okTime'] = $stamp;
            return self::Output($m);
        }

        // Rückgang: erst abwarten, der Zählerstand bleibt so lange stehen
        $low = $value <= 0.05 || $value <= $last / 2;    // deutlich kleiner – ein nur etwas älterer Wert ist es nicht
        $start = $low && $value > 0.05 ? 1 : 0;
        if (!is_array($m['drop'])) {
            $m['drop'] = ['since' => $now, 'now' => $value, 'low' => $low, 'zero' => $value <= 0.05, 'rises' => $start, 'real' => null];
            $log[] = sprintf('Ladevorgang geht zurück: %.3f → %.3f kWh – abwarten', $last, $value);
        } else {
            if ($value > (float) $m['drop']['now'] + 0.001) {
                $m['drop']['rises']++;
            } elseif ($value < (float) $m['drop']['now'] - 0.001) {
                $m['drop']['rises'] = $start;
                $log[] = sprintf('Ladevorgang geht weiter zurück: %.3f → %.3f kWh (zuletzt gültig %.3f)', $m['drop']['now'], $value, $last);
            }
            $m['drop']['low'] = $m['drop']['low'] || $low;
            $m['drop']['zero'] = $m['drop']['zero'] || $value <= 0.05;
            $m['drop']['now'] = $value;
            if ($m['drop']['real'] !== null) {
                $m['drop']['real'] = min((float) $m['drop']['real'], $value);
            }
        }
        $drop = $m['drop'];
        $rising = $drop['rises'] >= ($m['fresh'] ? 1 : 2);
        if (!$rising || $value > $limit || !($drop['low'] || $now - (int) $drop['since'] >= self::DROP_MAX_AGE)) {
            return $m;
        }
        return self::Confirm($m, $value, $stamp, $log);
    }

    /** Zählerstand nach heutigem Wissen, ohne die Sperre gegen Rückwärtslaufen; null = noch kein Cloud-Wert */
    public static function Estimate(array $m): ?float
    {
        if ($m['base'] === null) {
            return null;
        }
        $grown = $m['last'] !== null && $m['session'] !== null ? (float) $m['last'] - (float) $m['session'] : 0.0;
        return (float) $m['base'] + max(0.0, $grown);
    }

    /** Ausgegebenen Wert auf den richtigen Stand setzen (darf dabei sinken) */
    public static function Reset(array $m): array
    {
        $m['out'] = (float) self::Estimate($m);
        return $m;
    }

    /** Neuer Ladevorgang: Zuwachs des alten in die Basis, der neue zählt ab 0 bzw. ab dem Cloud-Wert dazwischen */
    private static function Confirm(array $m, float $value, float $stamp, array &$log): array
    {
        if ($m['drop']['real'] === null) {
            $m['base'] = self::Estimate($m);
        }
        $m['session'] = (float) ($m['drop']['real'] ?? 0.0);
        $m['last'] = $value;
        $m['okTime'] = $stamp;
        $m['drop'] = null;
        $m['fresh'] = false;
        $log[] = sprintf('Neuer Ladevorgang bestätigt (%.3f kWh)', $value);
        return self::Output($m);
    }

    private static function Output(array $m): array
    {
        $m['out'] = max((float) $m['out'], (float) self::Estimate($m));
        return $m;
    }
}
