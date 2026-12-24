<?php
// Heading
$_['heading_title']    = 'Weight Based Shipping';

// Text
$_['text_extension']   = 'Extensions';
$_['text_success']     = 'Success: You have modified weight based shipping!';
$_['text_edit']        = 'Edit Weight Based Shipping';

// Entry
$_['entry_rate']       = 'Rates';
$_['entry_tax_class']  = 'Tax Class';
$_['entry_geo_zone']   = 'Geo Zone';
$_['entry_status']     = 'Status';
$_['entry_sort_order'] = 'Sort Order';

// Help
$_['help_rate']        = 'Example: 5:10.00,7:12.00 Weight:Cost,Weight:Cost, etc.';

// Error
$_['error_permission'] = 'Warning: You do not have permission to modify weight based shipping!';

$_['error_rate'] = 'Invalid shipping tariff. Enter increasing weight limits and non-negative prices. Example: 5:10.00,7:12.00.';
$_['entry_volume_divisor'] = 'Volumetric divisor';
$_['help_volume_divisor'] = '0: disabled. Enter your carrier contract divisor in cm³/kg. Products with missing dimensions receive no quote. The greater of actual and total volumetric weight is used.';
$_['error_volume_divisor'] = 'The volumetric divisor must be an integer between 0 and 100000.';
$_['text_preview'] = 'Tariff calculator';
$_['help_preview'] = 'Test the tariff before saving. The amount excludes tax and uses the reference currency. If volumetric pricing is enabled, enter the billable weight converted to the store weight unit.';
$_['entry_preview_zone'] = 'Geo zone';
$_['entry_preview_weight'] = 'Billable weight (store unit)';
$_['button_preview_tariff'] = 'Calculate';
$_['text_preview_uncovered'] = 'No tariff covers this weight.';
$_['error_preview'] = 'Enter a valid weight and a tariff with increasing weight limits.';
