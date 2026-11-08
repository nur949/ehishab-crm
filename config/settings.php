<?php

/*
| Settings, grouped into tabs. Field types match config/admin.php.
*/

return [

    'general' => [
        'title' => 'General', 'icon' => 'settings',
        'fields' => [
            'site_name' => ['type' => 'text', 'label' => 'Company name', 'help' => 'Shown in the sidebar, page titles and exports.'],
            'company_phone' => ['type' => 'text', 'label' => 'Office phone'],
            'company_address' => ['type' => 'textarea', 'label' => 'Office address', 'rows' => 2],
        ],
    ],

    'sales' => [
        'title' => 'Sales', 'icon' => 'receipt',
        'fields' => [
            'default_maintenance_fee' => ['type' => 'money', 'label' => 'Default maintenance charge', 'help' => 'Added by itself to every new sale. It can still be changed on the sale.'],
        ],
    ],

    'installs' => [
        'title' => 'Installs', 'icon' => 'truck',
        'fields' => [
            'home_districts' => ['type' => 'text', 'label' => 'Districts the full-time team covers', 'default' => 'Dhaka, Gazipur, Narayanganj, Narsingdi, Munshiganj, Manikganj', 'help' => 'Comma separated. Installs here go to full-time engineers first; anywhere else goes to a freelancer who works there.'],
            'big_install_devices' => ['type' => 'number', 'label' => 'Devices that make a big install', 'default' => 5, 'help' => 'A far install with this many devices or more goes to a full-time engineer first.'],
        ],
    ],

    'feedback' => [
        'title' => 'Feedback', 'icon' => 'star',
        'fields' => [
            'feedback_ask_days' => ['type' => 'number', 'label' => 'Ask for feedback up to', 'default' => 60, 'help' => 'Days after an install. Older installs leave the Waiting list on the Feedback page.'],
            'incentive_rating' => ['type' => 'number', 'label' => 'Client rating that earns the incentive', 'default' => 4.5, 'help' => 'Out of 5. An engineer whose client reviews in a month average this or more earns the incentive for that month.'],
            'incentive_min_reviews' => ['type' => 'number', 'label' => 'Reviews needed in the month', 'default' => 1, 'help' => 'So one review alone does not decide it, raise this.'],
            'incentive_amount' => ['type' => 'money', 'label' => 'Incentive amount', 'help' => 'Shown on the engineer page. Leave empty to only mark who earned it.'],
        ],
    ],

    'suppliers' => [
        'title' => 'Suppliers', 'icon' => 'truck',
        'fields' => [
            'challan_note' => ['type' => 'textarea', 'label' => 'Note on every challan', 'rows' => 2, 'help' => 'Filled into the note box when sending a device list to a supplier. It can still be changed each time.'],
        ],
    ],

    'notifications' => [
        'title' => 'Notifications', 'icon' => 'bell',
        'fields' => [
            'push_required' => ['type' => 'toggle', 'label' => 'Everyone must turn on notifications to use the CRM', 'default' => true, 'help' => 'Off lets people in without them, for example if the browser notification service is down.'],
        ],
    ],

    'branding' => [
        'title' => 'Branding', 'icon' => 'palette',
        'fields' => [
            'logo' => ['type' => 'image', 'label' => 'Logo', 'help' => 'Transparent PNG or SVG, used on the sign-in page.'],
            'logo_light' => ['type' => 'image', 'label' => 'Logo for the dark sidebar'],
            'favicon' => ['type' => 'image', 'label' => 'Browser icon', 'help' => 'Square PNG of the logo mark. Falls back to the logo.'],
        ],
    ],

];
