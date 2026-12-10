<?php

namespace App\Support;

class CopyNameSuggester
{
    public function suggest(?string $name): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            return '';
        }

        $name = str_replace(["\t", "\r", "\n"], ' ', $name);

        $replacements = [
            '/\btempered\s*glass\b/iu' => 'TC',
            '/\banti\s*gores\b/iu' => 'TC',
            '/\bscreen\s*protector\b/iu' => 'TC',
            '/\b(?:hands?\s*free|handfree|headfree|headset)\b/iu' => 'HF',
            '/\bmicro\s*usb\b/iu' => 'Micro',
            '/\btype[\s-]*c\b/iu' => 'Type C',
            '/\bunlimited\b/iu' => 'Unl',
            '/\b(\d+)\s*gb\b/iu' => '$1 gb',
            '/\bhari\b/iu' => 'hr',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $name = preg_replace($pattern, $replacement, $name) ?? $name;
        }

        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        return trim($name);
    }
}
