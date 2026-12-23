<?php
// Safe store configuration schema. Unlisted settings remain legacy-owned and are never exported.
return [
	'config_currency'                => ['scope' => 'global', 'type' => 'currency', 'default' => null],
	'config_sale_currency'           => ['scope' => 'store', 'type' => 'currency', 'default' => null],
	'config_currency_auto'           => ['scope' => 'global', 'type' => 'boolean', 'default' => false],
	'config_currency_update_time'    => ['scope' => 'global', 'type' => 'clock', 'default' => '18:30'],
	'config_timezone'                => ['scope' => 'store', 'type' => 'timezone', 'default' => 'UTC'],
	'config_maintenance'             => ['scope' => 'store', 'type' => 'boolean', 'default' => false],
	'theme_basic_profile'            => ['scope' => 'store', 'type' => 'profile', 'default' => 'classic'],
	'shipping_weight_volume_divisor' => ['scope' => 'store', 'type' => 'divisor', 'default' => 0]
];
