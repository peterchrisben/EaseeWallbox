<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/EaseeVersion.php';
require_once __DIR__ . '/../libs/EaseeForm.php';
require_once __DIR__ . '/../libs/EaseeHelp.php';
require_once __DIR__ . '/../libs/EaseeKNX.php';

/**
 * Easee Equalizer (Gerät unter Easee Cloud) – nur lesen: Netzbezug, Einspeisung, Zählerstände.
 */
class EaseeEqualizer extends IPSModule
{
    use EaseeKNX;

    private const SPLITTER = '{5FD11832-BF89-40A8-B49B-405783EEB6B5}';
    private const TO_PARENT = '{2B9E74AC-9022-4EC7-B69F-1DAA196FCFF2}';

    /** Observation => Variable (developer.easee.com/docs/equalizer-observations) */
    private const OBS = [
        40 => 'ImportPower',
        41 => 'ExportPower',
        45 => 'ImportEnergy',
        46 => 'ExportEnergy'
    ];

    /** Kontrollabfrage in Sekunden – mit Push nur zur Sicherheit (Limit gilt für alle Instanzen zusammen) */
    private const POLL_PUSH = 600;
    private const POLL_NO_PUSH = 120;

    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyString('EqualizerID', '');
        $this->RegisterAttributeString('LastID', '');
        $this->RegisterTimer('TimerInit', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], "TimerInit", 0);');
        $this->RegisterTimer('TimerPoll', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], "TimerPoll", 0);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $this->RegisterVariableFloat('GridPower', 'Netzleistung (+ Bezug, − Einspeisung)', $this->Display(' kW', 2), 1);
        $this->RegisterVariableFloat('ImportPower', 'Netzbezug', $this->Display(' kW', 2), 2);
        $this->RegisterVariableFloat('ExportPower', 'Einspeisung', $this->Display(' kW', 2), 3);
        $this->RegisterVariableFloat('ImportEnergy', 'Zählerstand Bezug', $this->Display(' kWh', 2), 4);
        $this->RegisterVariableFloat('ExportEnergy', 'Zählerstand Einspeisung', $this->Display(' kWh', 2), 5);
        $this->RegisterVariableInteger('LastValue', 'Letzter Leistungswert', ['PRESENTATION' => VARIABLE_PRESENTATION_DATE_TIME, 'DATE' => 1, 'TIME' => 2], 6);

        $id = $this->EqualizerID();
        // Die Cloud-Instanz verteilt alle Geräte über das Feld „ChargerID“ (Seriennummer)
        $this->SetReceiveDataFilter('.*"ChargerID":"(\*|' . preg_quote($id, '/') . ')".*');

        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }

        $this->SetTimerInterval('TimerInit', 0);
        $this->SetTimerInterval('TimerPoll', 0);
        if ($id !== $this->ReadAttributeString('LastID')) {
            // Anderer Equalizer: Werte des alten nicht mit denen des neuen verrechnen
            $this->SetBuffer('Import', '');
            $this->SetBuffer('Export', '');
            $this->WriteAttributeString('LastID', $id);
        }
        if ($id === '') {
            $this->SetStatus(202);
            return;
        }
        $this->SetTimerInterval('TimerInit', 1000);
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message == IPS_KERNELSTARTED) {
            $this->ApplyChanges();
        } elseif ($Message == FM_CONNECT && $this->EqualizerID() !== '') {
            $this->SetTimerInterval('TimerInit', 1000);
        }
    }

    public function GetCompatibleParents(): string
    {
        return json_encode(['type' => 'connect', 'moduleIDs' => [self::SPLITTER]]);
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'TimerInit':
                $this->SetTimerInterval('TimerInit', 0);
                $this->Subscribe();
                $this->Poll();
                break;
            case 'TimerPoll':
                $this->Poll();
                break;
            default:
                throw new Exception('Ungültiger Ident: ' . $Ident);
        }
    }

    /** Werte sofort abfragen. */
    public function Update(): bool
    {
        return $this->Poll();
    }

    /** Beschreibung der Variablen für connect2KNX (JSON), '' = nichts anzubieten. */
    public function GetKNXDescription(): string
    {
        return $this->KNXDescription('Stromzähler', [
            'GridPower'    => 'power',
            'ImportPower'  => 'power',
            'ExportPower'  => 'power',
            'ImportEnergy' => 'energy',
            'ExportEnergy' => 'energy'
        ]);
    }

    public function ReceiveData($JSONString)
    {
        $data = json_decode($JSONString, true);
        if (!is_array($data) || $this->EqualizerID() === '') {
            return '';
        }
        switch ($data['Type'] ?? '') {
            case 'Observation':
                $this->ApplyObservation((int) ($data['ID'] ?? 0), $data['Value'] ?? null, (string) ($data['Time'] ?? ''));
                break;
            case 'PushState':
                // Abos erneuert die Cloud-Instanz selbst beim Verbinden
                $this->SetBuffer('PushConnected', !empty($data['Connected']) ? '1' : '0');
                $this->SchedulePoll();
                break;
        }
        return '';
    }

    public function GetConfigurationForm()
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $res = $this->ParentCall(['Function' => 'GetEqualizers']);
        $form = EaseeForm::Set($form, 'FoundEqualizers', ['values' => is_array($res['data'] ?? null) ? $res['data'] : []]);

        $id = $this->EqualizerID();
        $status = (int) $this->GetStatus();
        $form = EaseeForm::Set($form, 'SetupPanel', [
            'caption'  => $id !== '' ? 'Einrichtung (Seriennummer ' . $id . ')' : 'Einrichtung',
            'expanded' => $id === '' || $status === 201
        ]);
        $form = EaseeForm::Set($form, 'Overview', ['caption' => $this->OverviewLine($id, $status)]);
        $form = EaseeHelp::Append($form, EaseeHelp::EQUALIZER);
        return json_encode(EaseeVersion::Append($form));
    }

    private function OverviewLine(string $id, int $status): string
    {
        if ($id === '') {
            return 'Seriennummer des Equalizers unter „Einrichtung“ eintragen und „Änderungen übernehmen“.';
        }
        if ($status === 201) {
            return '○ Equalizer im Easee-Konto nicht gefunden – Seriennummer unter „Einrichtung“ prüfen.';
        }
        if ($status === 200) {
            return '○ Keine Verbindung zur Easee Cloud – Cloud-Instanz prüfen.';
        }
        if ($this->GetValue('LastValue') === 0) {
            return '○ Noch keine Werte vom Equalizer erhalten.';
        }
        return EaseeForm::Join([
            $this->GetBuffer('PushConnected') === '1' ? '● Verbunden' : '● Verbunden (ohne Push)',
            'Netzbezug ' . EaseeForm::Number($this->GetValue('ImportPower'), 2) . ' kW',
            'Einspeisung ' . EaseeForm::Number($this->GetValue('ExportPower'), 2) . ' kW',
            'letzter Leistungswert ' . EaseeForm::Time($this->GetValue('LastValue'))
        ]);
    }

    private function Subscribe(): void
    {
        $res = $this->ParentCall(['Function' => 'Subscribe', 'ChargerID' => $this->EqualizerID()]);
        $this->SetBuffer('PushConnected', !empty($res['push']) ? '1' : '0');
    }

    private function Poll(): bool
    {
        $id = $this->EqualizerID();
        if ($id === '') {
            return false;
        }
        $res = $this->ParentCall([
            'Function' => 'Request',
            'Method'   => 'GET',
            'Path'     => '/state/' . rawurlencode($id) . '/observations?ids=' . implode(',', array_keys(self::OBS))
        ]);
        if (empty($res['ok'])) {
            $code = (int) ($res['status'] ?? 0);
            $this->SendDebug('Abfrage', 'Fehler: ' . ($res['error'] ?? ''), 0);
            if ($code === 403 || $code === 404) {
                $this->ChangeStatus(201);
                $this->SchedulePoll(600);
            } else {
                if ($code !== 429) { // Abfrage-Limit: nur warten, die Verbindung ist in Ordnung
                    $this->ChangeStatus(200);
                }
                $this->SchedulePoll(max(60, (int) ($res['retryAfter'] ?? 60)));
            }
            return false;
        }
        $list = $res['data'] ?? [];
        if (is_array($list) && is_array($list['observations'] ?? null)) {
            $list = $list['observations'];
        }
        foreach (is_array($list) ? $list : [] as $obs) {
            if (is_array($obs)) {
                $this->ApplyObservation((int) ($obs['id'] ?? ($obs['observationId'] ?? 0)), $obs['value'] ?? null, (string) ($obs['timestamp'] ?? ''));
            }
        }
        $this->ChangeStatus(102);
        $this->SchedulePoll();
        return true;
    }

    private function SchedulePoll(int $seconds = 0): void
    {
        if ($seconds <= 0) {
            $seconds = $this->GetBuffer('PushConnected') === '1' ? self::POLL_PUSH : self::POLL_NO_PUSH;
        }
        $this->SetTimerInterval('TimerPoll', $seconds * 1000);
    }

    private function ApplyObservation(int $obs, $value, string $time): void
    {
        $ident = self::OBS[$obs] ?? '';
        if ($ident === '' || !is_numeric($value)) {
            return;
        }
        $value = (float) $value;
        $this->SetIfChanged($ident, $value);
        if ($obs !== 40 && $obs !== 41) {
            return;
        }
        $this->SetBuffer($obs === 40 ? 'Import' : 'Export', (string) $value);
        $this->SetIfChanged('GridPower', round((float) $this->GetBuffer('Import') - (float) $this->GetBuffer('Export'), 3));
        // Zeitpunkt der Messung (nicht des Empfangs) – daran sieht man, wie alt der Wert ist
        $ts = $this->ParseTime($time);
        if ($ts > $this->GetValue('LastValue')) {
            $this->SetValue('LastValue', $ts);
        }
    }

    /** Zeitstempel von Easee (UTC, mit oder ohne Zeitzone); fehlt er oder liegt er in der Zukunft, gilt „jetzt“. */
    private function ParseTime(string $time): int
    {
        try {
            $ts = $time !== '' ? (new DateTime($time, new DateTimeZone('UTC')))->getTimestamp() : 0;
        } catch (Throwable $e) {
            $ts = 0;
        }
        return $ts > 0 ? min($ts, time()) : time();
    }

    private function SetIfChanged(string $ident, float $value): void
    {
        // Beim allerersten Mal immer schreiben, sonst bleibt bei 0 „Nie“ als letzte Aktualisierung stehen
        if ($this->GetValue($ident) !== $value || IPS_GetVariable($this->GetIDForIdent($ident))['VariableUpdated'] === 0) {
            $this->SetValue($ident, $value);
        }
    }

    private function ChangeStatus(int $status): void
    {
        if ((int) $this->GetStatus() !== $status) {
            $this->SetStatus($status);
        }
    }

    private function Display(string $suffix, int $digits): array
    {
        return ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => $suffix, 'DIGITS' => $digits];
    }

    private function ParentCall(array $data): array
    {
        if ((int) IPS_GetInstance($this->InstanceID)['ConnectionID'] === 0) {
            return ['ok' => false, 'error' => 'Keine Easee-Cloud-Instanz verbunden'];
        }
        $data['DataID'] = self::TO_PARENT;
        try {
            $result = $this->SendDataToParent(json_encode($data));
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        $decoded = json_decode((string) $result, true);
        return is_array($decoded) ? $decoded : ['ok' => false, 'error' => 'Keine Antwort von Easee Cloud'];
    }

    private function EqualizerID(): string
    {
        return strtoupper(trim($this->ReadPropertyString('EqualizerID')));
    }
}
