<?php

use App\Models\Product;
use App\Models\Supplier;

/*
| Simple lists managed with the generic CRUD screens (ResourceController).
| Field types: text, textarea, money, number, toggle, select, belongs, image.
*/

return [

    'menu' => [
        'Setup' => ['products', 'suppliers'],
    ],

    'resources' => [

        'products' => [
            'title' => 'Devices',
            'singular' => 'Device',
            'icon' => 'printer',
            'model' => Product::class,
            'search' => ['name'],
            'order' => ['sort_order', 'asc'],
            'columns' => [
                'name' => ['label' => 'Device'],
                'price' => ['label' => 'Default price', 'type' => 'money'],
                'is_active' => ['label' => 'In use', 'type' => 'toggle'],
            ],
            'fields' => [
                'name' => ['type' => 'text', 'label' => 'Device name', 'rules' => 'required|max:120'],
                'price' => ['type' => 'money', 'label' => 'Default price', 'default' => 0, 'rules' => 'nullable|numeric|min:0|max:10000000', 'help' => 'Filled in on new sales, 0 if left as it is. It can still be changed per sale.', 'col' => 6],
                'sort_order' => ['type' => 'number', 'label' => 'Order in lists', 'default' => 0, 'rules' => 'nullable|integer|min:0|max:9999', 'col' => 6],
                'is_active' => ['type' => 'toggle', 'label' => 'Show on the sale form', 'default' => true],
            ],
        ],

        'suppliers' => [
            'title' => 'Suppliers',
            'singular' => 'Supplier',
            'icon' => 'truck',
            'can' => 'suppliers',
            // Suppliers live in their own menu; this list only adds and edits them.
            'home' => 'suppliers.index',
            'keep_if_has' => ['purchases', 'challans'],
            'model' => Supplier::class,
            'search' => ['name', 'phone'],
            'order' => ['name', 'asc'],
            'columns' => [
                'name' => ['label' => 'Supplier'],
                'phone' => ['label' => 'Phone'],
                'is_active' => ['label' => 'In use', 'type' => 'toggle'],
            ],
            'fields' => [
                'name' => ['type' => 'text', 'label' => 'Supplier name', 'rules' => 'required|max:120|unique:suppliers,name,{id}'],
                'phone' => ['type' => 'text', 'label' => 'Phone', 'rules' => 'nullable|max:40', 'col' => 6],
                'address' => ['type' => 'text', 'label' => 'Address', 'rules' => 'nullable|max:255', 'col' => 6],
                'note' => ['type' => 'textarea', 'label' => 'Note', 'rules' => 'nullable|max:500', 'help' => 'Contact person, payment terms.'],
                'is_active' => ['type' => 'toggle', 'label' => 'Show on the purchase form', 'default' => true],
            ],
        ],

    ],
];
