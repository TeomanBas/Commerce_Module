<?php
// Heading
$_['heading_title']        = 'Currencies';

// Text
$_['text_success']         = 'Success: You have modified currencies!';
$_['text_list']            = 'Currency List';
$_['text_add']             = 'Add Currency';
$_['text_edit']            = 'Edit Currency';
$_['text_iso']             = 'You can find a full list of ISO currency codes and settings <a href="http://www.xe.com/iso4217.php" target="_blank" class="alert-link">here</a>.';

// Column
$_['column_title']         = 'Currency Title';
$_['column_code']          = 'Code';
$_['column_value']         = 'Value';
$_['column_status']        = 'Status';
$_['column_date_modified'] = 'Last Updated';
$_['column_action']        = 'Action';

// Entry
$_['entry_title']          = 'Currency Title';
$_['entry_code']           = 'Code';
$_['entry_value']          = 'Value';
$_['entry_symbol_left']    = 'Symbol Left';
$_['entry_symbol_right']   = 'Symbol Right';
$_['entry_decimal_place']  = 'Decimal Places';
$_['entry_status']         = 'Status';

// Help
$_['help_code']            = 'Do not change if this is your default currency.';
$_['help_value']           = 'The value of your default currency in the current currency unit. Set to 1 for your default currency.';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify currencies!';
$_['error_extension']      = 'Warning: The currency extension could not be found!';
$_['error_title']          = 'Currency Title must be between 3 and 32 characters!';
$_['error_code']           = 'Currency Code must contain 3 characters!';
$_['error_default']        = 'Warning: This currency cannot be deleted as it is currently assigned as the default store currency!';
$_['error_store']          = 'Warning: This currency cannot be deleted as it is currently assigned to %s stores!';
$_['error_order']          = 'Warning: This currency cannot be deleted as it is currently assigned to %s orders!';

// Commerce
$_['error_cm_rate'] = 'Invalid or unavailable exchange rate. Last valid values are retained.';

$_['text_cm_base_rate'] = 'Value of one unit';
$_['entry_cm_rate_mode'] = 'Rate type';
$_['text_cm_manual'] = 'Manual';
$_['text_cm_tcmb_fx_buy'] = 'TCMB forex buying';
$_['text_cm_tcmb_fx_sell'] = 'TCMB forex selling';
$_['text_cm_tcmb_cash_buy'] = 'TCMB cash buying';
$_['text_cm_tcmb_cash_sell'] = 'TCMB cash selling';
$_['text_cm_ecb'] = 'ECB reference rate';
$_['entry_cm_direct_rate'] = 'Rate (one unit)';
$_['help_cm_direct_rate'] = 'Manual: enter the value of one unit in the fixed reference or another currency with a valid rate. Automatic: the selected provider supplies the reference rate.';
$_['help_cm_rate_mode'] = 'Automatic modes fetch immediately and refresh in the background when automatic currency updates are enabled.';
$_['entry_cm_quote'] = 'Quote currency';
$_['text_cm_fetching'] = 'Fetching the latest provider quote…';
$_['text_cm_pending'] = 'Provider unavailable or currency not published. The mode can be saved; the last valid rate is retained. Without a rate the currency remains inactive.';

$_['text_cm_automatic'] = 'Automatic';
$_['entry_cm_provider'] = 'Rate source';
$_['help_cm_provider'] = 'TCMB foreign exchange selling; ECB is a reference rate, not a bank selling rate.';
$_['text_cm_legacy'] = 'A legacy buy/cash mode is saved. Saving applies the selected source.';

$_['text_cm_reference'] = ' (Calculation reference)';
$_['text_cm_sale'] = ' (Sale currency)';
$_['text_cm_schedule'] = 'Automatic exchange rate refresh';
$_['entry_cm_schedule'] = 'Daily refresh time';
$_['help_cm_schedule'] = 'Automatic rates refresh once daily after this time. Failed attempts keep the last valid rate and retry.';
$_['text_cm_auto_disabled'] = 'Automatic refresh is disabled in System / Settings.';
$_['error_cm_schedule'] = 'Enter a valid time (HH:MM).';

$_['text_cm_reference_rate'] = 'Calculation reference';
$_['text_cm_sale_rate'] = 'Sale rate';
$_['text_cm_other_rates'] = 'Other rates';
$_['text_cm_cross_rates'] = 'Cross rates per unit';
$_['text_cm_saved_rates'] = 'Saved selling calculation rates';
$_['text_cm_preview_rates'] = 'Unsaved provider quote preview';
$_['help_cm_cross_rates'] = 'Each target uses its own saved rate. The sale currency is highlighted; unavailable rates show —. A preview does not change selling prices until saved.';

$_['help_cm_sale_rate'] = 'The automatic quote is the value of one unit in the selected sale currency. An unsaved quote is a preview only.';

$_['error_cm_partial_refresh'] = 'Some rates could not be refreshed. Valid quotes are updated; failed quotes retain their last valid rate.';
