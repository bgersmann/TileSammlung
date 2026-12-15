<?php

declare(strict_types=1);

/**
 * Gemeinsamer Unterbau der U5G-Kacheln. U5GBase.html enthält Stil und JS-Helfer,
 * die tile.js des Moduls nur die Funktion render().
 */
trait U5GTile
{
    public function GetVisualizationTile(): string
    {
        $json = (string) json_encode($this->TileState(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        return str_replace(
            ['/*TILE_SCRIPT*/', '/*INITIAL_STATE*/null'],
            [(string) file_get_contents($this->TileFile()), $json],
            (string) file_get_contents(__DIR__ . '/U5GBase.html')
        );
    }

    private function TilePush(): void
    {
        $json = (string) json_encode($this->TileState(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === $this->GetBuffer('TileLast')) {
            return;
        }
        $this->SetBuffer('TileLast', $json);
        $this->UpdateVisualizationValue($json);
    }

    private function UseHtmlTile(): void
    {
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
    }
}
