<?php

namespace Database\Seeders;

/**
 * Real hospitals and the blood center in Butuan City (DEC-031, replaces the DEC-010 samples).
 * Names checked against the Wikipedia "List of hospitals in the Philippines" and hospital directories;
 * coordinates and streets from OpenStreetMap (Nominatim), looked up 2026-12-11. Phone numbers are left
 * empty because the sources disagree; admins can add them in Admin > Hospitals.
 */
final class ButuanHospitals
{
    public const ALL = [
        // First on purpose: the demo donor lives near it (DatabaseSeeder) and the demo script uses it.
        ['name' => 'Manuel J. Santos Hospital', 'type' => 'hospital',
            'address' => '554 Montilla Boulevard, Sikatuna, Poblacion', 'latitude' => 8.947012, 'longitude' => 125.541057],
        ['name' => 'Butuan Medical Center', 'type' => 'hospital',
            'address' => 'BMC Road, Km. 5, Baan', 'latitude' => 8.961973, 'longitude' => 125.586108],
        ['name' => 'Agusan del Norte Provincial Hospital', 'type' => 'hospital',
            'address' => 'Provincial Hospital Road, Libertad', 'latitude' => 8.948230, 'longitude' => 125.505419],
        ['name' => "Butuan Doctors' Hospital", 'type' => 'hospital',
            'address' => 'J.C. Aquino Avenue, Estacio Village, Bayanihan', 'latitude' => 8.943891, 'longitude' => 125.522236],
        ['name' => 'Caraga Hospital', 'type' => 'hospital',
            'address' => 'J.C. Aquino Avenue, Libertad', 'latitude' => 8.943630, 'longitude' => 125.518774],
        ['name' => 'Holy Child Colleges of Butuan Hospital', 'type' => 'hospital',
            'address' => 'Ferdinand Blumentritt Street, Guingona Subdivision', 'latitude' => 8.941769, 'longitude' => 125.537827],
        ['name' => 'Philippine Red Cross Blood Center (Agusan del Norte-Butuan City Chapter)', 'type' => 'blood_bank',
            'address' => 'Red Cross Compound, Capitol Drive, Guingona Subdivision', 'latitude' => 8.941191, 'longitude' => 125.534843],
    ];

    /** The sample rows earlier databases were seeded with, and the real place each one becomes. */
    public const REPLACES = [
        'Sample General Hospital' => 'Manuel J. Santos Hospital',
        'Sample Medical Center' => "Butuan Doctors' Hospital",
        'Sample City Blood Bank' => 'Philippine Red Cross Blood Center (Agusan del Norte-Butuan City Chapter)',
    ];

    /** @return array<string, mixed>|null */
    public static function named(string $name): ?array
    {
        foreach (self::ALL as $hospital) {
            if ($hospital['name'] === $name) {
                return $hospital + ['city' => 'Butuan City'];
            }
        }

        return null;
    }
}
