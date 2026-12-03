<?php

declare(strict_types=1);

/**
 * Variablen auswählen (Build 22).
 *
 * Standard: alle Variablen angelegt. Wählbare Variablen lassen sich im Formular abwählen;
 * ohne Haken wird die Variable beim Übernehmen gelöscht – außer
 *   - sie wird archiviert (Archiv-Schutz, Logging-Status wird nur gelesen) oder
 *   - eine eingeschaltete Funktion braucht sie („Benötigt für“, z. B. NRG-Stack EMS → Aktive Phasen).
 * Feste Variablen (Vorgabe, Zustand, Leistung, Zählerstand, Status, Online …) stehen nicht in der Liste.
 *
 * Werte abgewählter Variablen merkt sich das Modul intern (Buffer), damit Wächter und Phasenumschaltung
 * unverändert arbeiten. Die Phasenwahl wird zusätzlich als Attribut gespeichert (Einstellung des Benutzers).
 */
trait EaseeSelection
{
    /** Wählbare Variablen in Formular-Reihenfolge: Ident => Standardname. */
    private function OptCatalog(): array
    {
        return [
            'PhaseSelection'     => 'Phasenwahl',
            'SessionEnergy'      => 'Energie Ladevorgang',
            'ActivePhases'       => 'Aktive Phasen',
            'CurrentL1'          => 'Strom L1',
            'CurrentL2'          => 'Strom L2',
            'CurrentL3'          => 'Strom L3',
            'CurrentN'           => 'Strom N',
            'Voltage'            => 'Spannung',
            'VoltageL1'          => 'Spannung L1',
            'VoltageL2'          => 'Spannung L2',
            'VoltageL3'          => 'Spannung L3',
            'SetCurrent'         => 'Vorgegebener Strom',
            'SetPhases'          => 'Vorgegebene Phasen',
            'ReasonNoCurrent'    => 'Strombegrenzung (Easee)',
            'ChargerCurrent'     => 'Ladestrom-Freigabe der Wallbox',
            'ChargerEnabled'     => 'Wallbox eingeschaltet',
            'CableLockPermanent' => 'Kabel dauerhaft verriegeln',
            'CableLocked'        => 'Kabel verriegelt',
            'ChargerPhaseMode'   => 'Phasenmodus Wallbox',
            'ErrorCode'          => 'Fehlercode',
            'Firmware'           => 'Firmware'
        ];
    }

    /** Gibt es die Variable bei diesem Anschluss überhaupt? (Strom N und Spannung je Phase nur bei 3 Phasen + N + PE) */
    private function OptAvailable(string $ident): bool
    {
        if (in_array($ident, ['CurrentN', 'VoltageL1', 'VoltageL2', 'VoltageL3'], true)) {
            return $this->ReadPropertyInteger('GridType') === 0;
        }
        return true;
    }

    /** Welche eingeschaltete Funktion braucht die Variable? '' = keine. */
    private function OptNeededBy(string $ident): string
    {
        if ($ident === 'ActivePhases' && $this->ReadPropertyBoolean('EmsInterface')) {
            return 'NRG-Stack EMS';
        }
        return '';
    }

    private function OptSelection(): array
    {
        $map = [];
        $rows = json_decode($this->ReadPropertyString('VariableSelection'), true);
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (isset($row['Ident'])) {
                $map[(string) $row['Ident']] = !empty($row['Show']);
            }
        }
        return $map;
    }

    private function OptLogged(string $ident): bool
    {
        $vid = @$this->GetIDForIdent($ident);
        if (!$vid || !function_exists('AC_GetLoggingStatus')) {
            return false;
        }
        $archives = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        return isset($archives[0]) && AC_GetLoggingStatus($archives[0], $vid);
    }

    /** Soll die Variable angelegt sein? */
    private function OptWanted(string $ident): bool
    {
        if (!array_key_exists($ident, $this->OptCatalog())) {
            return true;
        }
        if (!$this->OptAvailable($ident)) {
            return false;
        }
        if ($this->OptNeededBy($ident) !== '' || $this->OptLogged($ident)) {
            return true;
        }
        return $this->OptSelection()[$ident] ?? true; // Standard: angelegt
    }

    /** Wählbare Variable anlegen oder entfernen. */
    private function OptVar(string $type, string $ident, string $name, $presentation, int $position, bool $action = false): void
    {
        if (!$this->OptWanted($ident)) {
            $this->UnregisterVariable($ident);
            return;
        }
        $isNew = !@$this->GetIDForIdent($ident);
        $this->{'RegisterVariable' . $type}($ident, $name, $presentation, $position);
        if ($action) {
            $this->EnableAction($ident);
        }
        if ($isNew) {
            // Wieder angehakt: zuletzt bekannten Wert übernehmen
            $known = $this->OptKnown($ident);
            if ($known !== null) {
                $this->SetValue($ident, $known);
            }
        }
    }

    /** Wert merken – auch wenn die Variable abgewählt ist. */
    private function Remember(string $ident, $value): void
    {
        if (!array_key_exists($ident, $this->OptCatalog())) {
            return;
        }
        $this->SetBuffer('V_' . $ident, json_encode($value));
        if ($ident === 'PhaseSelection' && $this->ReadAttributeInteger('PhaseSelectionKept') !== (int) $value) {
            $this->WriteAttributeInteger('PhaseSelectionKept', (int) $value);
        }
    }

    private function OptKnown(string $ident)
    {
        if ($ident === 'PhaseSelection') {
            return $this->ReadAttributeInteger('PhaseSelectionKept');
        }
        $raw = $this->GetBuffer('V_' . $ident);
        return $raw === '' ? null : json_decode($raw, true);
    }

    /** Wert lesen – aus der Variable oder, wenn abgewählt, aus dem Merker. */
    private function Val(string $ident, $default)
    {
        if (@$this->GetIDForIdent($ident)) {
            return $this->GetValue($ident);
        }
        $known = $this->OptKnown($ident);
        return $known ?? $default;
    }

    /** Wert setzen (Variable, falls vorhanden) und merken. */
    private function Put(string $ident, $value): void
    {
        $this->SetIfChanged($ident, $value);
    }

    private function OptRows(?bool $all = null): array
    {
        $saved = $this->OptSelection();
        $rows = [];
        foreach ($this->OptCatalog() as $ident => $default) {
            if (!$this->OptAvailable($ident)) {
                continue;
            }
            $vid = @$this->GetIDForIdent($ident);
            $note = $this->OptNeededBy($ident);
            $note = $note !== '' ? 'benötigt für ' . $note : '';
            if ($this->OptLogged($ident)) {
                $note = 'wird archiviert – bleibt';
            }
            $show = $all ?? ($saved[$ident] ?? true);
            $rows[] = [
                'Show'  => $note !== '' ? true : $show,
                'Name'  => $vid ? IPS_GetName($vid) : $default,
                'Value' => $vid ? GetValueFormatted($vid) : '– (nicht angelegt)',
                'Note'  => $note,
                'Ident' => $ident
            ];
        }
        return $rows;
    }

    /** Liste im Formular füllen, Anzahl in den Titel. */
    private function SelectionForm(array $form): array
    {
        $rows = $this->OptRows();
        $created = count(array_filter($rows, function ($r) {
            return strpos($r['Value'], '– (nicht') !== 0;
        }));
        $walk = function (array &$items) use (&$walk, $rows, $created) {
            foreach ($items as &$item) {
                if (($item['name'] ?? '') === 'VariableSelection') {
                    $item['values'] = $rows;
                }
                if (($item['name'] ?? '') === 'VariablePanel') {
                    $item['caption'] = sprintf('Variablen auswählen (%d von %d angelegt)', $created, count($rows));
                }
                if (isset($item['items']) && is_array($item['items'])) {
                    $walk($item['items']);
                }
            }
        };
        foreach (['elements', 'actions'] as $part) {
            if (isset($form[$part]) && is_array($form[$part])) {
                $walk($form[$part]);
            }
        }
        return $form;
    }

    private function SelectAll(bool $show): void
    {
        $this->UpdateFormField('VariableSelection', 'values', json_encode($this->OptRows($show)));
    }
}
