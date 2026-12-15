<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/U5GTile.php';

/** Statuskachel: stellt die Variablen des vorhandenen U5G-Leseskripts dar. */
class U5GStatus extends IPSModuleStrict
{
    use U5GTile;

    private const ARCHIVE_GUID = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    private const HISTORY_POINTS = 120;
    private const HISTORY_CACHE = 300;

    private const IDENTS = [
        'SIM_Provider', 'SIM_Active', 'SIM_PLMN', 'LTE_RSSI', 'LTE_RSRP', 'LTE_RSRQ', 'LTE_SNR',
        '5G_RSRP', '5G_RSRQ', '5G_SNR', 'LTE_Bands', '5G_Bands', 'LTE_Cell_ID', 'LTE_eNB_ID', 'LTE_Sector_ID', 'LTE_TAC', 'LTE_PCI'
    ];

    public function Create(): void
    {
        //Never delete this line!
        parent::Create();
        $this->RegisterPropertyInteger('SourceID', 0);
        $this->RegisterPropertyInteger('SSHInstanceID', 0);
        $this->RegisterPropertyInteger('StaleMinutes', 5);
        $this->RegisterPropertyInteger('HistoryHours', 24);
        $this->RegisterTimer('Push', 0, 'UFGS_Refresh($_IPS[\'TARGET\']);');
        $this->UseHtmlTile();
    }

    public function ApplyChanges(): void
    {
        //Never delete this line!
        parent::ApplyChanges();
        foreach ($this->GetMessageList() as $senderID => $messages) {
            foreach ($messages as $message) {
                $this->UnregisterMessage($senderID, $message);
            }
        }
        foreach ($this->GetReferenceList() as $referenceID) {
            $this->UnregisterReference($referenceID);
        }
        $variables = $this->Variables();
        foreach ($variables as $id) {
            $this->RegisterReference($id);
            $this->RegisterMessage($id, VM_UPDATE);
        }
        $ssh = $this->ReadPropertyInteger('SSHInstanceID');
        if ($ssh > 0 && IPS_InstanceExists($ssh)) {
            $this->RegisterReference($ssh);
        }
        $this->SetBuffer('History', '');
        $this->SetStatus(count($variables) > 0 ? IS_ACTIVE : IS_INACTIVE);
        $this->Refresh();
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        // Das Leseskript schreibt viele Variablen nacheinander: gesammelt übertragen.
        $this->SetTimerInterval('Push', 1500);
    }

    /** Überträgt den Zustand; danach jede Minute, damit auch ausbleibende Werte auffallen. */
    public function Refresh(): void
    {
        $this->SetTimerInterval('Push', 60000);
        $this->SetBuffer('Radio', (string) json_encode($this->ReadRadio()));
        $this->TilePush();
    }

    /**
     * Aktive Bänder und 5G-Werte direkt vom U5G. qmicli --nas-get-rf-band-info
     * (im Leseskript) nennt im NSA-Betrieb nur die LTE-Bänder.
     */
    private function ReadRadio(): ?array
    {
        $ssh = $this->ReadPropertyInteger('SSHInstanceID');
        if ($ssh <= 0 || !IPS_InstanceExists($ssh)) {
            return null;
        }
        $output = @SSHC_Execute($ssh, "echo '{\"method\":\"get-radio-status\"}' | uiwwand-ctl");
        $radio = is_string($output) ? (json_decode(trim($output), true)['result'] ?? null) : null;
        if (!is_array($radio) || !isset($radio['ca-lte'], $radio['ca-nr'])) {
            return null;
        }
        $bands = static fn (array $list, string $prefix): string => implode(' + ', array_map(
            static fn (array $c): string => $prefix . (int) $c['band'] . (isset($c['dl-bw-mhz']) ? ' (' . (float) $c['dl-bw-mhz'] . ' MHz)' : ''),
            $list
        ));
        $result = [
            'LTE_Bands' => $bands($radio['ca-lte'], 'B') ?: 'Keine',
            '5G_Bands'  => $bands($radio['ca-nr'], 'n') ?: 'Keine'
        ];
        foreach (['rsrp-nr' => '5G_RSRP', 'rsrq-nr' => '5G_RSRQ', 'snr-nr' => '5G_SNR'] as $key => $ident) {
            if (is_numeric($radio[$key] ?? null)) {
                $result[$ident] = round((float) $radio[$key], 1);
            }
        }
        return $result;
    }

    private function Variables(): array
    {
        $source = $this->ReadPropertyInteger('SourceID');
        $result = [];
        if ($source > 0 && IPS_ObjectExists($source)) {
            foreach (self::IDENTS as $ident) {
                $id = @IPS_GetObjectIDByIdent($ident, $source);
                if ($id !== false && IPS_VariableExists($id)) {
                    $result[$ident] = $id;
                }
            }
        }
        return $result;
    }

    /** Verlauf aus dem Archiv, auf HISTORY_POINTS Stützstellen verdichtet (5 min gecacht). */
    private function History(array $variables): ?array
    {
        $hours = $this->ReadPropertyInteger('HistoryHours');
        $archives = IPS_GetInstanceListByModuleID(self::ARCHIVE_GUID);
        if ($hours <= 0 || count($archives) === 0) {
            return null;
        }
        $cache = json_decode($this->GetBuffer('History'), true);
        if (is_array($cache) && time() - $cache['t1'] < self::HISTORY_CACHE) {
            return $cache;
        }

        $end = time();
        $start = $end - $hours * 3600;
        $records = [];
        $first = $end;
        foreach (['LTE_RSRP', 'LTE_RSRQ', 'LTE_SNR', '5G_RSRP', '5G_RSRQ', '5G_SNR', '5G_Bands'] as $ident) {
            $id = $variables[$ident] ?? 0;
            if ($id === 0 || !AC_GetLoggingStatus($archives[0], $id)) {
                continue;
            }
            // Das Archiv speichert nur Änderungen: den letzten Wert vor dem Zeitraum mitnehmen.
            $list = array_merge(
                @AC_GetLoggedValues($archives[0], $id, $start, $end, 0) ?: [],
                @AC_GetLoggedValues($archives[0], $id, 0, $start - 1, 1) ?: []
            );
            if (count($list) > 0) {
                $records[$ident] = array_reverse($list);
                $first = min($first, $records[$ident][0]['TimeStamp']);
            }
        }
        // Solange das Archiv jünger als der Zeitraum ist, nicht überwiegend leer zeichnen.
        $start = max($start, min($first, $end - 3600));

        $bands = $this->Sample($records['5G_Bands'] ?? [], $start, $end);
        $result = ['t0' => $start, 't1' => $end, 's' => []];
        foreach ($records as $ident => $list) {
            if ($ident === '5G_Bands') {
                continue;
            }
            [$net, $key] = explode('_', $ident);
            $points = $this->Sample($list, $start, $end);
            if ($net === '5G') {
                // Ohne 5G-Verbindung bleibt der letzte Wert stehen: dort eine Lücke lassen.
                foreach ($points as $i => $point) {
                    $points[$i] = $bands[$i] === 'Keine' ? null : $point;
                }
            }
            $result['s'][$key][$net] = $points;
        }
        $this->SetBuffer('History', (string) json_encode($result));
        return $result;
    }

    /** Mittelwert je Abschnitt; ohne neuen Wert gilt der vorherige weiter, vor dem ersten null. */
    private function Sample(array $records, int $start, int $end): array
    {
        $points = [];
        $last = null;
        $index = 0;
        for ($i = 1; $i <= self::HISTORY_POINTS; $i++) {
            $until = $start + ($end - $start) * $i / self::HISTORY_POINTS;
            $values = [];
            while ($index < count($records) && $records[$index]['TimeStamp'] <= $until) {
                $last = $records[$index]['Value'];
                if ($records[$index]['TimeStamp'] >= $start) {
                    $values[] = $last;
                }
                $index++;
            }
            $points[] = count($values) > 0 && is_numeric($last) ? round(array_sum($values) / count($values), 1) : $last;
        }
        return $points;
    }

    private function TileFile(): string
    {
        return __DIR__ . '/tile.js';
    }

    private function TileState(): array
    {
        $values = [];
        $updated = 0;
        $variables = $this->Variables();
        foreach ($variables as $ident => $id) {
            $values[$ident] = GetValue($id);
            $updated = max($updated, IPS_GetVariable($id)['VariableUpdated']);
        }
        $values = array_merge($values, json_decode($this->GetBuffer('Radio'), true) ?: []);
        return [
            'name'    => IPS_GetName($this->InstanceID),
            'v'       => $values,
            'ids'     => $variables,
            'hist'    => $this->History($variables),
            'updated' => $updated > 0 ? date('d.m. H:i', $updated) : '',
            'stale'   => time() - $updated > $this->ReadPropertyInteger('StaleMinutes') * 60
        ];
    }
}
