<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\TaxClass;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Database\Seeder;

/**
 * Starter reference data. Idempotent (matches on code) and fully editable afterwards in Setup.
 * Branches/warehouses are NOT seeded: they come from Polparts (DEC-01).
 * Vehicle models carry no years/engine codes on purpose — fill them from the Isuzu catalogue.
 *
 *   php artisan db:seed --class=ReferenceDataSeeder
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $units = [];
        foreach ([
            ['PCS', 'Piece', 0], ['SET', 'Set', 0], ['PAIR', 'Pair', 0], ['KIT', 'Kit', 0], ['BOX', 'Box', 0],
            ['DOZEN', 'Dozen', 0], ['L', 'Litre', 2], ['ML', 'Millilitre', 0], ['KG', 'Kilogram', 3], ['M', 'Metre', 2], ['DRUM', 'Drum', 0],
        ] as [$code, $name, $decimals]) {
            $units[$code] = Unit::updateOrCreate(['code' => $code], ['name' => $name, 'decimals' => $decimals, 'is_active' => true]);
        }

        foreach ([['L', 'ML', 1000], ['DOZEN', 'PCS', 12], ['PAIR', 'PCS', 2]] as [$from, $to, $factor]) {
            UnitConversion::updateOrCreate(
                ['from_unit_id' => $units[$from]->id, 'to_unit_id' => $units[$to]->id],
                ['factor' => $factor],
            );
        }

        $tax = [];
        foreach ([
            ['VAT16', 'VAT 16%', 'standard', 16, 'B', true],
            ['ZERO', 'Zero rated', 'zero_rated', 0, 'C', false],
            ['EXEMPT', 'Exempt', 'exempt', 0, 'A', false],
            ['NONVAT', 'Non-VAT', 'non_vat', 0, 'D', false],
        ] as [$code, $name, $treatment, $rate, $etims, $default]) {
            $tax[$code] = TaxClass::updateOrCreate(['code' => $code], [
                'name' => $name, 'treatment' => $treatment, 'rate' => $rate, 'etims_code' => $etims, 'is_default' => $default, 'is_active' => true,
            ]);
        }

        $tree = [
            ['ENG', 'Engine', null, [['ENG-GSK', 'Gaskets & seals'], ['ENG-INT', 'Engine internals'], ['ENG-BLT', 'Belts & tensioners']]],
            ['FLT', 'Filters', null, [['FLT-OIL', 'Oil filters'], ['FLT-FUEL', 'Fuel filters'], ['FLT-AIR', 'Air filters'], ['FLT-CAB', 'Cabin filters']]],
            ['FUEL', 'Fuel system', null, [['FUEL-INJ', 'Injectors & pumps']]],
            ['BRK', 'Brakes', null, [['BRK-PAD', 'Pads & shoes'], ['BRK-DSC', 'Discs & drums'], ['BRK-HYD', 'Hydraulics & air brakes']]],
            ['SUS', 'Suspension & steering', null, [['SUS-SHK', 'Shock absorbers'], ['SUS-SPR', 'Springs & bushes'], ['SUS-STR', 'Steering parts']]],
            ['TRN', 'Transmission & clutch', null, [['TRN-CLU', 'Clutch'], ['TRN-GBX', 'Gearbox & propshaft']]],
            ['ELE', 'Electrical', null, [['ELE-BAT', 'Batteries'], ['ELE-LMP', 'Lighting'], ['ELE-STR', 'Starters & alternators'], ['ELE-SEN', 'Sensors & switches']]],
            ['COL', 'Cooling', null, [['COL-RAD', 'Radiators & hoses'], ['COL-WPM', 'Water pumps & thermostats']]],
            ['BOD', 'Body & cab', null, [['BOD-PNL', 'Panels & mirrors'], ['BOD-GLS', 'Glass & wipers']]],
            ['LUB', 'Lubricants & fluids', 'L', [['LUB-ENG', 'Engine oil'], ['LUB-GBX', 'Gear & transmission oil'], ['LUB-CLT', 'Coolant'], ['LUB-BRK', 'Brake fluid']]],
            ['TYR', 'Tyres & wheels', null, []],
            ['ACC', 'Accessories', null, []],
            ['CON', 'Workshop consumables', null, []],
        ];

        $order = 0;
        foreach ($tree as [$code, $name, $unit, $children]) {
            $parent = Category::updateOrCreate(['code' => $code], [
                'name'                 => $name,
                'parent_id'            => null,
                'default_unit_id'      => $units[$unit ?? 'PCS']->id,
                'default_tax_class_id' => $tax['VAT16']->id,
                'sort_order'           => $order += 10,
                'is_active'            => true,
            ]);
            $childOrder = 0;
            foreach ($children as [$childCode, $childName]) {
                Category::updateOrCreate(['code' => $childCode], [
                    'name' => $childName, 'parent_id' => $parent->id, 'sort_order' => $childOrder += 10, 'is_active' => true,
                    'default_unit_id' => $units[$unit ?? 'PCS']->id, 'default_tax_class_id' => $tax['VAT16']->id,
                ]);
            }
            $parent->refreshPath();
        }

        Brand::updateOrCreate(['code' => 'ISUZU'], ['name' => 'Isuzu', 'type' => 'oem', 'country' => 'Japan', 'is_active' => true]);

        $makes = [];
        foreach ([['ISUZU', 'Isuzu'], ['TOYOTA', 'Toyota'], ['MITSUBISHI', 'Mitsubishi Fuso'], ['HINO', 'Hino'], ['NISSAN', 'Nissan'], ['MERCEDES', 'Mercedes-Benz']] as [$code, $name]) {
            $makes[$code] = VehicleMake::updateOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
        }

        foreach ([
            ['D-Max', 'pickup'], ['mu-X', 'suv'],
            ['NHR', 'light_truck'], ['NKR', 'light_truck'], ['NLR', 'light_truck'], ['NMR', 'light_truck'], ['NPR', 'light_truck'], ['NQR', 'light_truck'],
            ['FRR', 'medium_truck'], ['FSR', 'medium_truck'], ['FTR', 'medium_truck'], ['FVR', 'medium_truck'],
            ['FVZ', 'heavy_truck'], ['FXZ', 'heavy_truck'], ['EXZ', 'heavy_truck'],
        ] as [$name, $segment]) {
            VehicleModel::updateOrCreate(['make_id' => $makes['ISUZU']->id, 'name' => $name], ['segment' => $segment, 'is_active' => true]);
        }

        $this->command?->info('Reference data seeded: units, conversions, tax classes, categories, makes and Isuzu models.');
    }
}
