<?php

declare(strict_types=1);

/**
 * Installierte Version im Formular: letzte Zeile in „actions“, z. B. „Easee Wallbox 1.0 (Build 26) vom 11.12.2026“.
 * Wird beim Öffnen aus der installierten library.json gelesen – so sieht man sofort, ob ein Update angekommen ist.
 */
class EaseeVersion
{
    public static function Text(): string
    {
        $lib = @json_decode((string) @file_get_contents(__DIR__ . '/../library.json'), true);
        if (!is_array($lib)) {
            return 'Easee Wallbox';
        }
        $text = ($lib['name'] ?? 'Easee Wallbox') . ' ' . ($lib['version'] ?? '?');
        if (isset($lib['build'])) {
            $text .= ' (Build ' . (int) $lib['build'] . ')';
        }
        if (!empty($lib['date'])) {
            $text .= ' vom ' . gmdate('d.m.Y', (int) $lib['date']);
        }
        return $text;
    }

    public static function Append(array $form): array
    {
        $form['actions'] = array_values($form['actions'] ?? []);
        $form['actions'][] = ['type' => 'Label', 'caption' => self::Text(), 'italic' => true, 'color' => 0x808080];
        return $form;
    }
}
