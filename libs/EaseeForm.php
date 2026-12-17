<?php

declare(strict_types=1);

/**
 * Hilfen für die Formulare: Felder per Name ändern (auch in Panels und RowLayouts)
 * und Werte für die Überblickszeile lesbar formatieren.
 */
class EaseeForm
{
    /** Eigenschaften eines Formularelements setzen – gesucht wird in „elements“ und „actions“, auch verschachtelt. */
    public static function Set(array $form, string $name, array $props): array
    {
        foreach (['elements', 'actions'] as $part) {
            if (isset($form[$part]) && is_array($form[$part])) {
                $form[$part] = self::Walk($form[$part], $name, $props);
            }
        }
        return $form;
    }

    private static function Walk(array $items, string $name, array $props): array
    {
        foreach ($items as $i => $item) {
            if (!is_array($item)) {
                continue;
            }
            if (($item['name'] ?? '') === $name) {
                $items[$i] = array_merge($item, $props);
            }
            if (isset($item['items']) && is_array($item['items'])) {
                $items[$i]['items'] = self::Walk($item['items'], $name, $props);
            }
        }
        return $items;
    }

    /** Teile mit „  ·  “ verbinden, leere Teile weglassen. */
    public static function Join(array $parts): string
    {
        return implode('  ·  ', array_values(array_filter($parts, function ($p) {
            return $p !== '' && $p !== null;
        })));
    }

    /** Zeitpunkt: heute nur Uhrzeit, sonst Datum und Uhrzeit; 0 = „noch nie“. */
    public static function Time(int $ts, bool $seconds = true): string
    {
        if ($ts <= 0) {
            return 'noch nie';
        }
        $time = date($seconds ? 'H:i:s' : 'H:i', $ts);
        return date('Y-m-d', $ts) === date('Y-m-d') ? $time : date('d.m.', $ts) . ' ' . $time;
    }

    /** Zahl mit deutschem Komma und Tausenderpunkt. */
    public static function Number(float $value, int $digits): string
    {
        return number_format($value, $digits, ',', '.');
    }
}
