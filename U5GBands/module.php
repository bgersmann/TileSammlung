<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/U5GTile.php';

/**
 * Bandsteuerung für den UniFi U5G Max über uiwwand-ctl (per SSH Client).
 *
 * Der U5G vergisst die Bandauswahl bei einem Neustart, und UniFi kann sie beim
 * Provisionieren zurücksetzen. Bei aktiver Überwachung vergleicht Check() daher
 * regelmäßig Soll und Ist und setzt die Auswahl bei Abweichung neu.
 */
class U5GBands extends IPSModuleStrict
{
    use U5GTile;

    private const RETRY_SECONDS = 30;

    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->RegisterPropertyInteger('SSHInstanceID', 0);
        $this->RegisterPropertyInteger('Interval', 2);
        $this->RegisterPropertyString('LTEBands', '1,3,7,8,20,28,32,38');
        $this->RegisterPropertyString('NRBands', '1,3,7,8,20,28,38,78');

        $this->RegisterAttributeString('TargetLTE', '');
        $this->RegisterAttributeString('TargetNR', '');
        // Einstellung vor dem ersten Setzen, für "Alle freigeben".
        $this->RegisterAttributeString('Original', '');
        $this->RegisterAttributeString('Live', '{}');
        $this->RegisterAttributeInteger('BootTime', 0);
        $this->RegisterAttributeInteger('NoNetworkSince', 0);
        // '' = nur prüfen, 'apply' = Auswahl setzen, 'release' = alle Bänder freigeben
        $this->RegisterAttributeString('Pending', '');

        $this->RegisterTimer('Check', 0, 'UFGB_Check($_IPS[\'TARGET\']);');
        $this->UseHtmlTile();
    }

    public function ApplyChanges(): void
    {
        //Never delete this line!
        parent::ApplyChanges();
        $this->RegisterVariableBoolean('Active', 'Überwachung', '~Switch', 10);
        $this->EnableAction('Active');
        $this->RegisterVariableString('State', 'Status', '', 20);
        $this->RegisterVariableString('Allowed', 'Erlaubte Bänder', '', 30);
        $this->RegisterVariableInteger('Resets', 'Automatisch neu gesetzt', '', 40);
        $this->RegisterVariableInteger('LastReset', 'Zuletzt neu gesetzt', '~UnixTimestamp', 50);

        foreach ($this->GetReferenceList() as $referenceID) {
            $this->UnregisterReference($referenceID);
        }
        $ssh = $this->ReadPropertyInteger('SSHInstanceID');
        if ($ssh > 0 && IPS_InstanceExists($ssh)) {
            $this->RegisterReference($ssh);
            $this->SetStatus(IS_ACTIVE);
            $this->SetTimerInterval('Check', 5000);
        } else {
            $this->SetStatus(IS_INACTIVE);
            $this->SetTimerInterval('Check', 0);
        }
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Active':
                if ((bool) $Value && $this->ReadAttributeString('TargetLTE') === '') {
                    $this->SetValue('State', 'Bitte zuerst Bänder auswählen und übernehmen');
                    $this->TilePush();
                    return;
                }
                $this->SetValue('Active', (bool) $Value);
                $this->Schedule('');
                break;
            case 'Apply':
                $data = json_decode((string) $Value, true);
                $lte = $this->Filter((array) ($data['lte'] ?? []), 'LTEBands');
                $nr = $this->Filter((array) ($data['nr'] ?? []), 'NRBands');
                if ($lte === '') {
                    throw new Exception('Mindestens ein LTE-Band ist erforderlich');
                }
                $this->WriteAttributeString('TargetLTE', $lte);
                $this->WriteAttributeString('TargetNR', $nr);
                $this->SetValue('Active', true);
                $this->Schedule('apply');
                break;
            case 'Release':
                $this->SetValue('Active', false);
                $this->Schedule('release');
                break;
            case 'CheckNow':
                $this->Schedule($this->ReadAttributeString('Pending'));
                break;
            default:
                throw new Exception('Invalid ident: ' . $Ident);
        }
    }

    /** Prüft den U5G und setzt bei aktiver Überwachung abweichende Bänder neu. */
    public function Check(): void
    {
        $lock = 'U5GBands_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 100)) {
            return;
        }
        $next = self::RETRY_SECONDS;
        try {
            if ($this->Run()) {
                $next = max(1, $this->ReadPropertyInteger('Interval')) * 60;
            }
        } catch (Throwable $e) {
            $this->SendDebug('Check', $e->getMessage(), 0);
            $this->SetState($e->getMessage());
        } finally {
            IPS_SemaphoreLeave($lock);
            // Während des Laufs kann ein neuer Auftrag eingegangen sein.
            $this->SetTimerInterval('Check', $this->ReadAttributeString('Pending') !== '' && $next !== self::RETRY_SECONDS ? 1000 : $next * 1000);
            $this->TilePush();
        }
    }

    /** true = erledigt, false = bald erneut versuchen. */
    private function Run(): bool
    {
        // Laufzeit, SIM und Funkstatus in einer SSH-Verbindung lesen.
        $output = $this->Execute('cat /proc/uptime; ' . $this->Command(['method' => 'get-sim-state']) . '; ' . $this->Command(['method' => 'get-radio-status']));
        $lines = array_values(array_filter(array_map('trim', explode("\n", $output))));
        $sim = $this->Result($lines[1] ?? '');
        $radio = $this->Result($lines[2] ?? '') ?? [];
        $iccid = (string) ($sim['iccid'] ?? '');
        if (!preg_match('/^\d{18,22}$/', $iccid)) {
            $this->SetState('U5G startet noch oder keine SIM erkannt');
            return false;
        }

        $boot = time() - (int) (float) ($lines[0] ?? 0);
        $lastBoot = $this->ReadAttributeInteger('BootTime');
        $rebooted = $lastBoot > 0 && $boot - $lastBoot > 60;
        $this->WriteAttributeInteger('BootTime', $boot);

        $pref = $this->ReadPref($iccid);
        if ($this->ReadAttributeString('Original') === '') {
            $this->WriteAttributeString('Original', (string) json_encode($pref));
        }

        $pending = $this->ReadAttributeString('Pending');
        $message = '';
        if ($pending === 'release') {
            $want = json_decode($this->ReadAttributeString('Original'), true);
            $pref = $this->Write($iccid, $want);
            $message = 'Alle Bänder freigegeben';
        } elseif ($this->GetValue('Active')) {
            $want = $this->Target();
            $stuckOn3G = ($radio['rat-mode-active'] ?? '') === 'WCDMA';
            if ($pending === 'apply' || $stuckOn3G || !$this->Matches($pref, $want)) {
                $pref = $this->Write($iccid, $want);
                $message = 'Auswahl gesetzt';
                if ($pending !== 'apply') {
                    $this->SetValue('Resets', $this->GetValue('Resets') + 1);
                    $this->SetValue('LastReset', time());
                    $message = $rebooted ? 'Nach Neustart neu gesetzt' : ($stuckOn3G ? 'Hing auf 3G, neu gesetzt' : 'Abweichung erkannt, neu gesetzt');
                    $this->LogMessage('U5G: ' . $message . ' (LTE ' . $want['lte_band'] . ' / 5G ' . ($want['nr5g_nsa_band'] ?? 'aus') . ')', KL_NOTIFY);
                }
            }
        }
        // Nur den gerade ausgeführten Auftrag löschen, keinen inzwischen neu eingegangenen.
        if ($this->ReadAttributeString('Pending') === $pending) {
            $this->WriteAttributeString('Pending', '');
        }

        $registered = (int) ($radio['registration-state'] ?? 0) === 1;
        if ($registered || $message !== '') {
            $this->WriteAttributeInteger('NoNetworkSince', 0);
        } elseif ($this->ReadAttributeInteger('NoNetworkSince') === 0) {
            $this->WriteAttributeInteger('NoNetworkSince', time());
        }
        $this->WriteAttributeString('Live', (string) json_encode([
            'mode' => $pref['mode'],
            'lte'  => $this->Numbers($pref['lte_band']),
            'nr'   => str_contains($pref['mode'], '5gnr') ? $this->Numbers($pref['nr5g_nsa_band']) : [],
            'useL' => array_map('intval', array_column($radio['ca-lte'] ?? [], 'band')),
            'useN' => array_map('intval', array_column($radio['ca-nr'] ?? [], 'band'))
        ]));
        $nr = str_contains($pref['mode'], '5gnr') ? $pref['nr5g_nsa_band'] : 'aus';
        $allowed = 'LTE: ' . $pref['lte_band'] . ' | 5G: ' . $nr;
        if ($this->GetValue('Allowed') !== $allowed) {
            $this->SetValue('Allowed', $allowed);
        }

        if ($message === '') {
            $message = !$registered ? 'Keine Netzverbindung' : ($this->GetValue('Active') ? 'Auswahl aktiv' : 'Überwachung aus');
        }
        $this->SetState($message);
        return true;
    }

    /** Setzt die Bänder und bestätigt sie durch Zurücklesen. */
    private function Write(string $iccid, array $want): array
    {
        $params = ['iccid' => $iccid, 'mode' => $want['mode'], 'lte_band' => $want['lte_band']];
        foreach (['nr5g_sa_band', 'nr5g_nsa_band'] as $key) {
            if (isset($want[$key])) {
                $params[$key] = $want[$key];
            }
        }
        $raw = $this->Execute($this->Command(['method' => 'set-radio-pref', 'params' => $params]));
        $this->SendDebug('set-radio-pref', $raw, 0);
        if ($this->Result($raw) === null) {
            throw new Exception('U5G hat die Auswahl nicht angenommen');
        }
        for ($try = 0; $try < 3; $try++) {
            IPS_Sleep(2000);
            $pref = $this->ReadPref($iccid);
            if ($this->Matches($pref, $want)) {
                return $pref;
            }
        }
        throw new Exception('Auswahl gesetzt, aber vom U5G nicht bestätigt');
    }

    private function ReadPref(string $iccid): array
    {
        $pref = $this->Result($this->Execute($this->Command(['method' => 'get-radio-pref', 'params' => ['iccid' => $iccid]])));
        if ($pref === null || !isset($pref['mode'], $pref['lte_band'])) {
            throw new Exception('Bandeinstellung nicht lesbar');
        }
        return [
            'mode'          => (string) $pref['mode'],
            'lte_band'      => (string) $pref['lte_band'],
            'nr5g_sa_band'  => (string) ($pref['nr5g_sa_band'] ?? ''),
            'nr5g_nsa_band' => (string) ($pref['nr5g_nsa_band'] ?? '')
        ];
    }

    private function Target(): array
    {
        $want = ['mode' => 'lte', 'lte_band' => $this->ReadAttributeString('TargetLTE')];
        $nr = $this->ReadAttributeString('TargetNR');
        if ($nr !== '') {
            $want['mode'] = '5gnr,lte';
            $want['nr5g_sa_band'] = $nr;
            $want['nr5g_nsa_band'] = $nr;
        }
        return $want;
    }

    private function Matches(array $pref, array $want): bool
    {
        foreach ($want as $key => $value) {
            $a = array_map('trim', explode(',', (string) ($pref[$key] ?? '')));
            $b = array_map('trim', explode(',', (string) $value));
            sort($a);
            sort($b);
            if ($a !== $b) {
                return false;
            }
        }
        return true;
    }

    /** Shell-Befehl für eine JSON-Anfrage; die Werte sind Ziffern, Kommas und feste Wörter. */
    private function Command(array $request): string
    {
        // Nicht escapeshellarg(): das richtet sich nach dem Symcon-Server, nicht nach dem U5G.
        return "echo '" . str_replace("'", '', (string) json_encode($request)) . "' | uiwwand-ctl";
    }

    private function Execute(string $command): string
    {
        $output = @SSHC_Execute($this->ReadPropertyInteger('SSHInstanceID'), $command);
        if (!is_string($output) || trim($output) === '') {
            throw new Exception('U5G nicht erreichbar');
        }
        return $output;
    }

    private function Result(string $json): ?array
    {
        $data = json_decode(trim($json), true);
        return is_array($data) && is_array($data['result'] ?? null) && empty($data['error']) ? $data['result'] : null;
    }

    private function Numbers(string $list): array
    {
        $numbers = array_unique(array_map('intval', array_filter(array_map('trim', explode(',', $list)), 'ctype_digit')));
        sort($numbers);
        return $numbers;
    }

    private function Filter(array $bands, string $property): string
    {
        $allowed = $this->Numbers($this->ReadPropertyString($property));
        return implode(',', array_values(array_intersect($allowed, array_map('intval', $bands))));
    }

    private function Schedule(string $pending): void
    {
        $this->WriteAttributeString('Pending', $pending);
        $this->SetState($pending === '' ? 'Prüfe …' : 'Wird gesetzt …');
        $this->SetTimerInterval('Check', 200);
        $this->TilePush();
    }

    private function SetState(string $text): void
    {
        if ($this->GetValue('State') !== $text) {
            $this->SetValue('State', $text);
        }
    }

    private function TileFile(): string
    {
        return __DIR__ . '/tile.js';
    }

    private function TileState(): array
    {
        $since = $this->ReadAttributeInteger('NoNetworkSince');
        $last = (int) $this->GetValue('LastReset');
        return [
            'name'      => IPS_GetName($this->InstanceID),
            'active'    => $this->GetValue('Active'),
            'text'      => $this->GetValue('State'),
            'lte'       => $this->Numbers($this->ReadPropertyString('LTEBands')),
            'nr'        => $this->Numbers($this->ReadPropertyString('NRBands')),
            'targetLTE' => $this->Numbers($this->ReadAttributeString('TargetLTE')),
            'targetNR'  => $this->Numbers($this->ReadAttributeString('TargetNR')),
            'live'      => json_decode($this->ReadAttributeString('Live'), true),
            'noNet'     => $since > 0 && time() - $since > 240,
            'resets'    => $this->GetValue('Resets'),
            'last'      => $last > 0 ? date('d.m. H:i', $last) : ''
        ];
    }
}
