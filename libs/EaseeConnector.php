<?php

declare(strict_types=1);

/**
 * Schnittstelle für Steuerbausteine (Typ „Wallbox“, API 1).
 *
 * Ein Steuerbaustein wählt nur die Wallbox-Instanz aus und spricht sie über vier Funktionen an:
 *   EASEE_ConnectorInfo        – welche Typen, welche Variablen beobachten
 *   EASEE_ConnectorState       – aktueller Zustand (nur gespeicherte Werte, keine Cloud-Abfrage)
 *   EASEE_ConnectorCommand     – „limit“ (kW) / „enable“ (1/0) über die Variablenaktion
 *   EASEE_ConnectorLink        – nur Anzeige, welcher Baustein die Wallbox steuert
 * Skala: Leistung kW, Energie kWh.
 *
 * Die öffentlichen Funktionen stehen in module.php (Abschnitt „Schnittstelle für Steuerbausteine“),
 * die Logik hier. In module.php mit „Connector:“ markiert.
 */
trait EaseeConnector
{
    private function ConnectorCreate(): void
    {
        $this->RegisterAttributeString('ConnectorLinks', '{}');
    }

    private function ConnectorInfoJson(): string
    {
        $watch = ['VehicleConnected', 'Charging', 'Power', 'LifetimeEnergy'];
        if (@$this->GetIDForIdent('Online') > 0) {
            $watch[] = 'Online';
        }
        return json_encode(['api' => 1, 'types' => ['Wallbox' => ['watch' => $watch]]]);
    }

    private function ConnectorStateJson(string $type): string
    {
        if ($type !== 'Wallbox') {
            return '{}';
        }
        $factor = $this->ReadPropertyInteger('PowerUnit') === 0 ? 1.0 : 0.001; // Variablen in W → kW
        $energy = null;
        $eid = @$this->GetIDForIdent('LifetimeEnergy');
        if ($eid > 0 && IPS_GetVariable($eid)['VariableUpdated'] > 0) {
            $energy = round((float) GetValue($eid), 3);
        }
        $online = true;
        $oid = @$this->GetIDForIdent('Online');
        if ($oid > 0 && IPS_GetVariable($oid)['VariableUpdated'] > 0) {
            $online = (bool) GetValue($oid);
        }
        $limit = null;
        $enabled = null;
        $tid = @$this->GetIDForIdent('TargetPower');
        if ($tid > 0 && $this->ReadAttributeBoolean('TargetKnown')) {
            $limit = round(max(0.0, (float) GetValue($tid)) * $factor, 3);
        }
        $cid = @$this->GetIDForIdent('ChargingAllowed');
        if ($cid > 0 && IPS_GetVariable($cid)['VariableUpdated'] > 0) {
            $enabled = (bool) GetValue($cid);
        }
        return json_encode([
            'connected' => (bool) $this->GetValue('VehicleConnected'),
            'charging'  => (bool) $this->GetValue('Charging'),
            'power'     => round(max(0.0, (float) $this->GetValue('Power')) * $factor, 3),
            'energy'    => $energy,
            'online'    => $online,
            'limit'     => $limit,
            'enabled'   => $enabled
        ], JSON_PRESERVE_ZERO_FRACTION);
    }

    private function ConnectorRun(string $type, string $command, float $value): bool
    {
        if ($type !== 'Wallbox') {
            $this->SendDebug('Schnittstelle', 'Unbekannter Typ: ' . $type, 0);
            return false;
        }
        switch ($command) {
            case 'limit':
                $ident = 'TargetPower';
                $kw = max(0.0, $value);
                $new = $this->ReadPropertyInteger('PowerUnit') === 0 ? $kw : $kw * 1000;
                break;
            case 'enable':
                $ident = 'ChargingAllowed';
                $new = $value > 0;
                break;
            default:
                $this->SendDebug('Schnittstelle', 'Unbekannter Befehl: ' . $command, 0);
                return false;
        }
        $active = $this->ReadPropertyBoolean('ModuleActive');
        try {
            // Über die Variablenaktion – damit Wächter, Schutzlogik und Phasenumschaltung wie bei einer Vorgabe von Hand greifen
            $this->RequestAction($ident, $new);
        } catch (Throwable $e) {
            $this->SendDebug('Schnittstelle', $command . ' ' . $value . ' abgelehnt: ' . $e->getMessage(), 0);
            return false;
        }
        if (!$active) {
            // Wert ist gemerkt und greift beim Wiedereinschalten, an die Wallbox ging aber nichts
            $this->SendDebug('Schnittstelle', $command . ' ' . $value . ' gemerkt – Steuerung ist nicht freigegeben', 0);
            return false;
        }
        $this->SendDebug('Schnittstelle', $command . ' ' . $value, 0);
        return true;
    }

    private function ConnectorSetLink(string $type, int $controllerID, bool $linked): bool
    {
        $links = $this->ConnectorLinks();
        $key = (string) $controllerID;
        if ($linked && $controllerID > 0 && IPS_InstanceExists($controllerID)) {
            $links[$key] = $type;
        } else {
            unset($links[$key]);
        }
        $this->ConnectorSaveLinks($links);
        return true;
    }

    /** Beim Übernehmen und nach dem Symcon-Start: Bausteine entfernen, die es nicht mehr gibt; Namen auffrischen. */
    private function ConnectorRefreshLinks(): void
    {
        $links = array_filter($this->ConnectorLinks(), function ($type, $id) {
            return IPS_InstanceExists((int) $id);
        }, ARRAY_FILTER_USE_BOTH);
        $this->ConnectorSaveLinks($links);
    }

    private function ConnectorLinks(): array
    {
        $links = json_decode($this->ReadAttributeString('ConnectorLinks'), true);
        return is_array($links) ? $links : [];
    }

    private function ConnectorSaveLinks(array $links): void
    {
        ksort($links, SORT_NUMERIC);
        $this->WriteAttributeString('ConnectorLinks', json_encode((object) $links));
        $names = [];
        foreach (array_keys($links) as $id) {
            $names[] = IPS_GetName((int) $id) . ' #' . $id;
        }
        $this->MaintainVariable('ConnectorLink', 'Gesteuert von', VARIABLETYPE_STRING, '', 58, $names !== []);
        if ($names !== []) {
            $text = implode(', ', $names);
            if ($this->GetValue('ConnectorLink') !== $text) {
                $this->SetValue('ConnectorLink', $text);
            }
        }
    }
}
