<?php

use App\Setup\Resources;

/*
 | Setup tables served by the generic SetupController (/setup/{resource}).
 | To add one: create a CrudResource subclass, register it here, add its permission group to config/permissions.php.
 */
return [

    'resources' => [
        'branches'         => Resources\BranchResource::class,
        'warehouses'       => Resources\WarehouseResource::class,
        'bins'             => Resources\BinResource::class,
        'units'            => Resources\UnitResource::class,
        'unit-conversions' => Resources\UnitConversionResource::class,
        'categories'       => Resources\CategoryResource::class,
        'brands'           => Resources\BrandResource::class,
        'vehicle-makes'    => Resources\VehicleMakeResource::class,
        'vehicle-models'   => Resources\VehicleModelResource::class,
        'tax-classes'      => Resources\TaxClassResource::class,
        'product-attributes' => Resources\ProductAttributeResource::class,
    ],

    'sections' => [
        'locations' => [
            'label'       => 'Locations',
            'description' => 'Where stock is held: branches → warehouses → bins.',
            'resources'   => ['branches', 'warehouses', 'bins'],
        ],
        'catalogue' => [
            'label'       => 'Catalogue setup',
            'description' => 'Reference data that products are built from.',
            'resources'   => ['categories', 'product-attributes', 'brands', 'units', 'unit-conversions', 'tax-classes', 'vehicle-makes', 'vehicle-models'],
        ],
    ],

];
