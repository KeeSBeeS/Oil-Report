<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Static reference data for elements and fluid properties.
 * Kept in code (not the model) so labels and categories are consistent
 * across every report.
 */
final class ElementInfo
{
    private const NAMES = [
        'Fe' => 'Iron',      'Cu' => 'Copper',    'Pb' => 'Lead',      'Cr' => 'Chromium',
        'Al' => 'Aluminium', 'Sn' => 'Tin',       'Ni' => 'Nickel',    'Ag' => 'Silver',
        'Ti' => 'Titanium',  'V'  => 'Vanadium',  'Mn' => 'Manganese', 'Cd' => 'Cadmium',
        'Sb' => 'Antimony',  'W'  => 'Tungsten',
        'Si' => 'Silicon',   'Na' => 'Sodium',    'K'  => 'Potassium', 'B'  => 'Boron',
        'Ca' => 'Calcium',   'Mg' => 'Magnesium', 'Zn' => 'Zinc',      'P'  => 'Phosphorus',
        'Mo' => 'Molybdenum','Ba' => 'Barium',
    ];

    private const CATEGORIES = [
        // wear metals
        'Fe' => 'wear_metal', 'Cu' => 'wear_metal', 'Pb' => 'wear_metal', 'Cr' => 'wear_metal',
        'Al' => 'wear_metal', 'Sn' => 'wear_metal', 'Ni' => 'wear_metal', 'Ag' => 'wear_metal',
        'Ti' => 'wear_metal', 'V'  => 'wear_metal', 'Mn' => 'wear_metal', 'Cd' => 'wear_metal',
        'Sb' => 'wear_metal', 'W'  => 'wear_metal',
        // contaminants
        'Si' => 'contaminant', 'Na' => 'contaminant', 'K' => 'contaminant',
        // additives (can also be contaminants depending on the oil)
        'B'  => 'additive', 'Ca' => 'additive', 'Mg' => 'additive', 'Zn' => 'additive',
        'P'  => 'additive', 'Mo' => 'additive', 'Ba' => 'additive',
    ];

    private const PROPERTY_NAMES = [
        'visc40'            => 'Viscosity @ 40 °C',
        'visc100'           => 'Viscosity @ 100 °C',
        'vi'                => 'Viscosity Index',
        'tbn'               => 'Base Number (TBN)',
        'an'                => 'Acid Number (AN)',
        'water_ppm'         => 'Water',
        'water_pct'         => 'Water',
        'soot_pct'          => 'Soot',
        'fuel_dilution_pct' => 'Fuel Dilution',
        'glycol_pct'        => 'Glycol',
        'oxidation'         => 'Oxidation (FTIR)',
        'nitration'         => 'Nitration (FTIR)',
        'sulphation'        => 'Sulphation (FTIR)',
        'flash_point'       => 'Flash Point',
        'bdv_kv'            => 'Breakdown Voltage',
        'ift_mn_m'          => 'Interfacial Tension',
        'rpvot_pct'         => 'RPVOT Retained',
        'iso_code'          => 'ISO 4406 Cleanliness',
    ];

    /**
     * Probable component source for a wear metal, by application.
     * Phrased as possibilities - the report must not present these as diagnoses.
     */
    private const SOURCES = [
        'diesel_engine' => [
            'Fe' => 'Cylinder liners, camshaft, crankshaft, valve train',
            'Cu' => 'Bearing bushings, oil cooler core, thrust washers',
            'Pb' => 'Bearing overlay material',
            'Cr' => 'Piston ring plating, hardened shafts',
            'Al' => 'Pistons, bearing backing, turbocharger housing',
            'Sn' => 'Bearing overlay, bushings',
            'Ni' => 'Valve alloys, turbocharger components',
            'Si' => 'Airborne dirt ingress, silicone sealant, antifoam additive',
            'Na' => 'Coolant leak or saltwater ingress',
            'K'  => 'Coolant leak',
        ],
        'hydraulic' => [
            'Fe' => 'Pump internals, valve spools, cylinder bores',
            'Cu' => 'Bushings, oil cooler core, brass fittings',
            'Cr' => 'Rod plating, roller bearings',
            'Al' => 'Pump housings, valve bodies',
            'Si' => 'Dirt ingress through breathers, rod seals or reservoir',
            'Zn' => 'Anti-wear additive (ZDDP) or galvanised component attack',
        ],
        'gearbox' => [
            'Fe' => 'Gear teeth, shafts, bearing races',
            'Cu' => 'Bearing cages, bushings, synchroniser rings',
            'Cr' => 'Bearing races, hardened gear surfaces',
            'Si' => 'Dirt ingress via seals or breather',
            'Pb' => 'Bearing overlay or leaded bronze components',
        ],
        'compressor' => [
            'Fe' => 'Rotors, bearings, cylinder walls',
            'Cu' => 'Oil cooler core, bearings',
            'Si' => 'Intake air filtration bypass',
        ],
        'turbine' => [
            'Fe' => 'Journal bearings, shaft, piping scale',
            'Cu' => 'Bearing cages, cooler tubes',
            'Si' => 'Dirt ingress, silicone antifoam',
        ],
        'transformer' => [
            'Cu' => 'Winding conductors',
            'Fe' => 'Core laminations, tank corrosion',
        ],
    ];

    public static function name(string $symbol): string
    {
        return self::NAMES[$symbol] ?? $symbol;
    }

    public static function category(string $symbol): string
    {
        return self::CATEGORIES[$symbol] ?? 'wear_metal';
    }

    public static function propertyName(string $parameter): string
    {
        return self::PROPERTY_NAMES[$parameter] ?? ucfirst(str_replace('_', ' ', $parameter));
    }

    public static function source(string $symbol, string $application): ?string
    {
        return self::SOURCES[$application][$symbol]
            ?? self::SOURCES['diesel_engine'][$symbol]
            ?? null;
    }

    /** Human label for an application enum value. */
    public static function applicationLabel(string $application): string
    {
        return match ($application) {
            'diesel_engine' => 'Diesel Engine',
            'gas_engine'    => 'Gas Engine',
            'hydraulic'     => 'Hydraulic System',
            'gearbox'       => 'Gearbox',
            'compressor'    => 'Compressor',
            'turbine'       => 'Turbine',
            'transformer'   => 'Transformer',
            default         => 'Other',
        };
    }

    /** @return array<string,string> */
    public static function applications(): array
    {
        return [
            'diesel_engine' => 'Diesel Engine',
            'gas_engine'    => 'Gas Engine',
            'hydraulic'     => 'Hydraulic System',
            'gearbox'       => 'Gearbox',
            'compressor'    => 'Compressor',
            'turbine'       => 'Turbine',
            'transformer'   => 'Transformer',
            'other'         => 'Other',
        ];
    }
}
