<?php

return [
    'name'        => env('SHOP_NAME', 'E-Shop'),
    'address'     => env('SHOP_ADDRESS', 'Kallar Syedan, Rawalpindi'),
    'phone'       => env('SHOP_PHONE', '+92 306 5923078'),
    'phone_raw'   => env('SHOP_PHONE_RAW', '923065923078'),
    'whatsapp'    => env('SHOP_WHATSAPP', '+92 306 5923078'),
    'whatsapp_raw'=> env('SHOP_WHATSAPP_RAW', '923065923078'),
    'email'       => env('SHOP_EMAIL', 'info@eshop.test'),
    'currency'    => env('SHOP_CURRENCY', 'Rs'),
    'shipping'    => (float) env('SHOP_SHIPPING_COST', 300),
    'map_query'   => env('SHOP_MAP_QUERY', 'Kallar Syedan, Rawalpindi'),
];
