<?php

declare(strict_types=1);

/**
 * „Hilfe zu diesem Abschnitt“ (Build 34): zugeklappter Kasten als Letztes in jedem Bereich – ein Satz, worum es geht,
 * dann je Feld eine kurze Erklärung, darunter der Knopf zur passenden Stelle im README.
 * Aufbau der Texte: Name des Bereichs => [Einleitung, [Feld => Satz oder mehrere Zeilen], Sprungmarke im README].
 * Die Sprungmarken stehen im README als <a id="hilfe-…"></a> vor der Überschrift (geprüft in tests/FormularTest.php).
 */
final class EaseeHelp
{
    private const DOCS = 'https://github.com/peterchrisben/EaseeWallbox#';

    public const WALLBOX = [
        'SetupPanel' => ['Eine Instanz steht für eine Wallbox.', [
            'Seriennummer der Wallbox' => 'Steht auf dem Typenschild. Alle Wallboxen des Easee-Kontos stehen auch unten in der Liste.',
            'Wallbox nicht gefunden'   => 'Dann passt die Seriennummer nicht zum Easee-Konto in der Easee Cloud.'
        ], 'hilfe-einrichtung'],
        'ControlPanel' => ['Legt fest, ob Symcon die Wallbox nur anzeigt oder auch steuert.', [
            'Nicht freigegeben'                => 'Symcon zeigt nur an. Vorgaben werden gemerkt, aber nicht gesendet. Auch die Knöpfe unten ändern dann nichts an der Wallbox.',
            'Freigegeben'                      => 'Symcon gibt die Ladeleistung vor und achtet darauf, dass die Wallbox sich daran hält.',
            'Nur das Laden stoppen'            => 'Dafür nicht hier ausschalten, sondern „Laden erlaubt“ ausschalten oder 0 kW vorgeben.',
            'Mehrere Wallboxen oder Equalizer' => 'Nicht freigeben. Easee nimmt die Vorgabe für die ganze Zuleitung an, nicht für die einzelne Wallbox.'
        ], 'hilfe-steuerung'],
        'LoxonePanel' => ['Die Variablen heißen wie die Ein- und Ausgänge des Wallbox-Bausteins in Loxone Config.', [
            'Zuordnung'    => 'Die Liste zeigt, welche Variable an welchen Ein- oder Ausgang gehört.',
            'Eigene Namen' => 'Selbst umbenannte Variablen behalten ihren Namen.'
        ], 'hilfe-loxone'],
        'PowerPanel' => ['Vorgegeben wird eine Leistung. Das Modul rechnet sie für die Wallbox in Ampere um.', [
            'Regelmodus'                       => [
                'Direkt: Jede Vorgabe gilt sofort. Richtig, wenn Loxone oder ein Energiemanager regelt.',
                'Mit Schutzlogik: Das Modul bremst häufige Wechsel selbst.'
            ],
            'Vorgabe unter Mindeststrom'       => 'Unter etwa 1,4 kW kann kein Auto laden. Dann Pause oder mit dem kleinsten Strom laden.',
            'Vorgabe zwischen 1- und 3-phasig' => 'Zwischen 3,7 und 4,1 kW gibt es keine passende Stufe.',
            'Stromauflösung'                   => '1 A sind etwa 230 W bei einer Phase und 690 W bei drei Phasen.',
            'Höchststrom je Phase'             => 'So viel, wie Zuleitung und Sicherung erlauben. 16 A sind 11 kW.'
        ], 'hilfe-regelung'],
        'PhasePanel' => ['Bis 3,7 kW lädt das Auto mit einer Phase, ab 4,1 kW mit drei.', [
            'Phasenwahl'              => 'Ist eine Variable der Instanz: automatisch, fest 1-phasig oder fest 3-phasig.',
            'Phasenmodus der Wallbox' => 'Muss für die Automatik auf „Automatisch“ stehen. Dafür gibt es unten einen Knopf.',
            'Pause beim Wechsel'      => 'Die Easee unterbricht das Laden selbst für etwa 25 bis 30 Sekunden.'
        ], 'hilfe-phasen'],
        'ProtectionPanel' => ['Wirkt nur im Regelmodus „Mit Schutzlogik“.', [
            'Start- und Stoppverzögerung' => 'So lange muss genug oder zu wenig Leistung da sein, bevor das Laden beginnt oder endet.',
            'Phasenwechsel'               => 'Gewechselt wird erst nach der Wartezeit, und nicht öfter als im Mindestabstand.',
            'Mindeständerung'             => 'Kleinere Änderungen werden nicht gesendet.'
        ], 'hilfe-schutzlogik'],
        'SafetyPanel' => ['Was soll gelten, wenn Symcon ausfällt?', [
            '0 = kein Ablauf (empfohlen)' => 'Die letzte Vorgabe bleibt, bis das Auto abgesteckt oder die Wallbox neu gestartet wird.',
            'Mit Ablaufzeit'              => 'Danach gilt der Strom, der in Easee für den Betrieb ohne Cloud hinterlegt ist. Das kann volle Leistung sein.'
        ], 'hilfe-ablaufzeit'],
        'PollPanel' => ['Normalerweise nichts ändern: Die Werte kommen per Push von selbst.', [
            'Mit Push'                  => 'Die Abfrage ist dann nur eine Kontrolle.',
            'Ohne Push'                 => 'Nur wichtig, wenn Push ausgeschaltet oder gestört ist. Easee erlaubt 100 Abfragen in 5 Minuten für das ganze Konto.',
            'Zählerstand fortschreiben' => 'Easee meldet den Zählerstand nur etwa stündlich. Dazwischen zählt das Modul die Energie des Ladevorgangs dazu.',
            'Zählerstand auf Easee-Wert setzen' => 'Nur nötig, wenn zu viel angezeigt wird. Ohne den Knopf bleibt der Zählerstand stehen, bis Easee ihn eingeholt hat.'
        ], 'hilfe-abfragen'],
        'EmsPanel' => ['Nur nötig, wenn das NRG-Stack EMS benutzt wird (ab Version 0.110.0).', [
            'Was es liest'         => 'Ladeleistung, Zählerstand, Status und ob ein Auto angesteckt ist. Es steuert die Wallbox nicht.',
            'Zusätzliche Abfragen' => 'Mit freigegebener Steuerung fragt das Modul alle 5 Minuten ab, damit die Werte frisch bleiben.'
        ], 'hilfe-ems'],
        'VariablePanel' => ['Nicht benötigte Variablen lassen sich hier abwählen.', [
            'Ohne Haken'         => 'Die Variable wird beim Übernehmen gelöscht. Wieder angehakt bekommt sie eine neue ID.',
            'Spalte „Hinweis“'   => 'Archivierte und benötigte Variablen bleiben, auch ohne Haken.',
            'Nicht in der Liste' => 'Die wichtigsten Variablen wie Vorgabe, Leistung und Status sind immer da.'
        ], 'hilfe-variablen']
    ];

    public const CLOUD = [
        'SetupPanel' => ['Dieselbe Anmeldung wie in der Easee-App.', [
            'Verbindung testen' => 'Zeigt, ob die Anmeldung klappt und welche Wallboxen im Konto sind.'
        ], 'hilfe-einrichtung'],
        'PushPanel' => ['Über Push kommen die Werte sofort, ohne ständiges Abfragen.', [
            'Push getrennt'    => 'Das Modul verbindet sich selbst neu. Mit „Push neu verbinden“ geht es sofort.',
            'WebSocket Client' => 'Nichts von Hand ändern. Adresse und „Aktiv“ setzt das Modul selbst.',
            'Push-Verlauf'     => 'Zeigt die letzten Verbindungen und Fehler. Bei Problemen hilft ein Screenshot davon.'
        ], 'hilfe-push']
    ];

    public const EQUALIZER = [
        'SetupPanel' => ['Die Instanz liest nur mit und verändert nichts am Equalizer.', [
            'Netzleistung'          => 'Plus heißt Bezug aus dem Netz, Minus heißt Einspeisung.',
            'Wie oft kommen Werte?' => 'Das bestimmt Easee. Die Leistung kommt meist mehrmals pro Minute, Zählerstände deutlich seltener.'
        ], 'hilfe-equalizer']
    ];

    /** Hilfe ans Ende jedes Bereichs setzen, für den es einen Text gibt. */
    public static function Append(array $form, array $texts): array
    {
        foreach (['elements', 'actions'] as $part) {
            foreach ($form[$part] ?? [] as $i => $element) {
                if (($element['type'] ?? '') === 'ExpansionPanel' && isset($texts[$element['name'] ?? ''])) {
                    $form[$part][$i]['items'][] = self::Box(...$texts[$element['name']]);
                }
            }
        }
        return $form;
    }

    private static function Box(string $intro, array $topics, string $anchor): array
    {
        $items = [['type' => 'Label', 'caption' => $intro]];
        foreach ($topics as $title => $lines) {
            $items[] = ['type' => 'Label', 'caption' => (string) $title, 'bold' => true];
            foreach ((array) $lines as $line) {
                $items[] = ['type' => 'Label', 'caption' => $line];
            }
        }
        $items[] = ['type' => 'Button', 'caption' => 'In der Doku lesen', 'link' => true, 'onClick' => sprintf("echo '%s%s';", self::DOCS, $anchor)];
        return ['type' => 'ExpansionPanel', 'caption' => 'Hilfe zu diesem Abschnitt', 'expanded' => false, 'items' => $items];
    }
}
