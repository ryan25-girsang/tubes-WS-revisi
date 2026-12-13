<?php

namespace App\Support;

class JawabanTautan
{
    public static function render(string $teks, array $tautan): string
    {
        $aman = e($teks);

        $peta = [];
        foreach ($tautan as $label => $slug) {
            if (! is_string($label) || ! is_string($slug) || $label === '') {
                continue;
            }
            if (! self::slugAman($slug)) {
                continue;
            }
            $peta[$label] = $slug;
        }

        if ($peta !== []) {
            $label = array_keys($peta);
            usort($label, fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

            foreach ($label as $satu) {
                $anchor = '<a href="/museum/' . e($peta[$satu]) . '">' . e($satu) . '</a>';

                $aman = str_replace(e($satu), $anchor, $aman);
            }
        }

        return nl2br($aman);
    }

    private static function slugAman(string $slug): bool
    {
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
    }
}