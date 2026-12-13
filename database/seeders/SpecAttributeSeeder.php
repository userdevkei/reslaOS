<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\ProductAttribute;
use Illuminate\Database\Seeder;

/**
 * Starter specification attributes, assigned to the ReferenceDataSeeder categories.
 * Idempotent (matches on code). Nothing is marked required: Polparts decides that per category.
 *
 *   php artisan db:seed --class=SpecAttributeSeeder
 */
class SpecAttributeSeeder extends Seeder
{
    public function run(): void
    {
        // code, name, type, unit, options, categories, sort
        $defs = [
            ['POSITION',   'Fitting position',    'multiselect', null, ['Front', 'Rear', 'Left', 'Right', 'Upper', 'Lower', 'Inner', 'Outer'], ['BRK', 'SUS', 'BOD', 'ELE-LMP'], 10],
            ['OD_MM',      'Outer diameter',      'number', 'mm', null, ['FLT', 'BRK-DSC', 'TRN-CLU', 'COL-RAD'], 20],
            ['ID_MM',      'Inner diameter',      'number', 'mm', null, ['FLT', 'COL-RAD'], 30],
            ['HEIGHT_MM',  'Height / length',     'number', 'mm', null, ['FLT', 'SUS-SHK', 'BRK-PAD'], 40],
            ['THREAD',     'Thread size',         'text', null, null, ['FLT-OIL', 'FLT-FUEL'], 50],
            ['FILTER_TYPE','Filter type',         'select', null, ['Spin-on', 'Cartridge / element', 'Inline'], ['FLT-OIL', 'FLT-FUEL'], 60],
            ['VOLTAGE',    'Voltage',             'select', 'V', ['12', '24'], ['ELE'], 70],
            ['CAPACITY_AH','Capacity',            'number', 'Ah', null, ['ELE-BAT'], 80],
            ['CCA',        'Cold cranking amps',  'number', 'A', null, ['ELE-BAT'], 90],
            ['WATTAGE',    'Wattage',             'number', 'W', null, ['ELE-LMP'], 100],
            ['VISCOSITY',  'Viscosity grade',     'select', null, ['0W-20', '5W-30', '5W-40', '10W-30', '10W-40', '15W-40', '20W-50', 'SAE 30', 'SAE 40', '75W-90', '80W-90', '85W-140'], ['LUB-ENG', 'LUB-GBX'], 110],
            ['API_SPEC',   'API / OEM specification', 'text', null, null, ['LUB'], 120],
            ['PACK_SIZE',  'Pack size',           'number', 'L', null, ['LUB'], 130],
            ['SPLINES',    'Number of splines',   'number', null, null, ['TRN-CLU'], 140],
            ['MATERIAL',   'Material',            'text', null, null, [], 150],
            ['WEIGHT_KG',  'Weight',              'number', 'kg', null, [], 160],
            ['COUNTRY',    'Country of origin',   'text', null, null, [], 170],
            ['WARRANTY_M', 'Warranty',            'number', 'months', null, [], 180],
        ];

        $categories = Category::pluck('id', 'code');

        foreach ($defs as [$code, $name, $type, $unit, $options, $cats, $sort]) {
            $attribute = ProductAttribute::updateOrCreate(['code' => $code], [
                'name' => $name, 'data_type' => $type, 'unit' => $unit, 'options' => $options,
                'sort_order' => $sort, 'is_active' => true,
            ]);
            $attribute->categories()->syncWithoutDetaching(collect($cats)->map(fn ($c) => $categories[$c] ?? null)->filter()->values()->all());
        }
    }
}
