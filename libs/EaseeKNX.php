<?php

declare(strict_types=1);

/**
 * Beschreibung der Variablen für connect2KNX (Schnittstelle Version 1, freiwillig – ohne connect2KNX nie aufgerufen).
 * https://github.com/peterchrisben/connect2KNX-Dokumentation/blob/main/SCHNITTSTELLE.md
 *
 * Es wird nur beschrieben: nichts angelegt, nichts geändert, kein Netzwerk.
 */
trait EaseeKNX
{
    /**
     * @param array $roles  Ident => Rolle
     * @param array $values Ident => Wertliste (dieselbe Konstante wie in der Darstellung der Variable)
     */
    private function KNXDescription(string $device, array $roles, array $values = []): string
    {
        $variables = [];
        foreach ($roles as $ident => $role) {
            if (@IPS_GetObjectIDByIdent($ident, $this->InstanceID) === false) {
                continue; // abgewählt oder in dieser Einstellung nicht vorhanden
            }
            $entry = ['ident' => $ident, 'role' => $role];
            if (isset($values[$ident])) {
                // Als Objekt: Listen, die lückenlos ab 0 zählen, würden im JSON sonst ihre Nummern verlieren
                $entry['values'] = (object) $values[$ident];
            }
            $variables[] = $entry;
        }
        if ($variables === []) {
            return '';
        }
        return (string) json_encode(['version' => 1, 'device' => $device, 'variables' => $variables], JSON_UNESCAPED_UNICODE);
    }
}
