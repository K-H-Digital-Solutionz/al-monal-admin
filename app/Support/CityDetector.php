<?php

namespace App\Support;

use Illuminate\Support\Collection;

class CityDetector
{
    public static function detect(?string $address): string
    {
        if (!$address || trim($address) === '') {
            return 'Unknown';
        }

        $text = $address;

        $cities = [
            'Makkah Alhada', 'Makkah alhada', 'Al Hada', 'Alhada',
            'Makkah Jumam', 'Makkah jumam', 'Jumum', 'Al Jumum',
            'Hafar Al Batin', 'Hafar Al batan', 'Hafr Al Batin', 'Hafar Albatin',
            'Khamis Mushait', 'khamis Mashit', 'Khamis Mashait',
            'Al Khobar', 'Al-Khobar', 'Khobar',
            'Al Qassim', 'Al Qasim', 'Qassim', 'Qasim', 'Buraidah', 'Buraydah',
            'Al Ahsa', 'Al Hasa', 'Al hasa', 'Hofuf', 'hofof', 'Al Hofuf',
            'Al Kharj', 'Alkharj', 'Al-Kharj',
            'Al Majmaah', 'Majmaa', 'Majmaah', 'Al Majmaa',
            'Shaqra', 'Shagra', 'Shaqraa',
            'Rabigh',
            'Yanbu', 'Yanbo',
            'Jazan', 'Jezan', 'Jizan',
            'Najran', 'Nijran',
            'Jubail', 'Al Jubail',
            'Baqiq', 'Buqayq', 'Abqaiq',
            'Dammam',
            'Madinah', 'Madina', 'Medina', 'Al Madinah',
            'Jeddah', 'Jaddah', 'Jiddah',
            'Makkah', 'Mecca',
            'Riyadh',
            'Taif', 'At Taif', 'At-Taif',
            'Hail', "Ha'il",
            'Tabuk',
            'Abha',
        ];

        $map = [
            'Jaddah' => 'Jeddah',
            'Jiddah' => 'Jeddah',
            'Madina' => 'Madinah',
            'Medina' => 'Madinah',
            'Al Madinah' => 'Madinah',
            'Mecca' => 'Makkah',
            'Makkah jumam' => 'Makkah Jumam',
            'Jumum' => 'Makkah Jumam',
            'Al Jumum' => 'Makkah Jumam',
            'Makkah alhada' => 'Makkah Alhada',
            'Al Hada' => 'Makkah Alhada',
            'Alhada' => 'Makkah Alhada',
            'Yanbo' => 'Yanbu',
            'Jezan' => 'Jazan',
            'Jizan' => 'Jazan',
            'Nijran' => 'Najran',
            'Al Qasim' => 'Al Qassim',
            'Qasim' => 'Al Qassim',
            'Qassim' => 'Al Qassim',
            'Buraidah' => 'Al Qassim',
            'Buraydah' => 'Al Qassim',
            'Al hasa' => 'Al Ahsa (Hofuf)',
            'Al Hasa' => 'Al Ahsa (Hofuf)',
            'Al Ahsa' => 'Al Ahsa (Hofuf)',
            'Hofuf' => 'Al Ahsa (Hofuf)',
            'hofof' => 'Al Ahsa (Hofuf)',
            'Al Hofuf' => 'Al Ahsa (Hofuf)',
            'Majmaa' => 'Majmaah',
            'Al Majmaa' => 'Majmaah',
            'Al Majmaah' => 'Majmaah',
            'Shagra' => 'Shaqra',
            'Shaqraa' => 'Shaqra',
            'Alkharj' => 'Al Kharj',
            'Al-Kharj' => 'Al Kharj',
            'khamis Mashit' => 'Khamis Mushait',
            'Khamis Mashait' => 'Khamis Mushait',
            'Hafar Al batan' => 'Hafar Al Batin',
            'Hafr Al Batin' => 'Hafar Al Batin',
            'Hafar Albatin' => 'Hafar Al Batin',
            'Al Jubail' => 'Jubail',
            'Buqayq' => 'Baqiq',
            'Abqaiq' => 'Baqiq',
            'At Taif' => 'Taif',
            'At-Taif' => 'Taif',
            "Ha'il" => 'Hail',
            'Al-Khobar' => 'Al Khobar',
            'Khobar' => 'Al Khobar',
        ];

        foreach ($cities as $city) {
            if (preg_match('/\b' . preg_quote($city, '/') . '\b/iu', $text)) {
                return $map[$city] ?? $city;
            }
        }

        if (preg_match('/,\s*([A-Za-z\x{0600}-\x{06FF} ]+?)\s+\d{4,5}\s*,/u', $text, $m)) {
            $guess = trim($m[1]);
            if (mb_strlen($guess) >= 3 && mb_strlen($guess) <= 40) {
                return $guess;
            }
        }

        return 'Other / Unknown';
    }

    public static function groupByCity(Collection $orders, string $addressField = 'destination_address'): Collection
    {
        return $orders
            ->groupBy(fn ($o) => self::detect($o->{$addressField} ?? null))
            ->map(fn ($group, $city) => [
                'city'  => $city,
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->values();
    }
}
