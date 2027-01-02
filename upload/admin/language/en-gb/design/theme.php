<?php
// Heading
$_['heading_title']     = 'Theme Editor';

// Text
$_['text_success']      = 'Success: You have modified themes!';
$_['text_add']          = 'Add Theme';
$_['text_edit']         = 'Edit Theme';
$_['text_default']      = 'Default';
$_['text_extension']    = 'Extensions';
$_['text_code']         = 'Template Code Editor';
$_['text_twig']         = 'The theme editor uses the template language Twig. You can read about <a href="https://twig.symfony.com/doc/" target="_blank" class="alert-link">Twig syntax here</a>.';

// Column
$_['column_store']      = 'Store';
$_['column_route']      = 'Route';
$_['column_status']     = 'Status';
$_['column_date_added'] = 'Date Added';
$_['column_action']     = 'Action';

// Entry
$_['entry_store']       = 'Store';
$_['entry_route']       = 'Choose Template';
$_['entry_code']        = 'Code';
$_['entry_status']      = 'Status';

// Error
$_['error_permission']  = 'Warning: You do not have permission to modify the theme editor!';
$_['error_file']        = 'Warning: Template file does not exist!';

$_['error_cm_syntax'] = 'Twig syntax or policy error. Line';
$_['error_cm_workspace'] = 'Workspace request failed. Check the source, Sass syntax and permission; reopen the file if its revision changed.';

$_['error_cm_archive'] = 'Theme package rejected. Check file size, the v2 manifest, security rules and duplicate theme IDs.';

$_['error_cm_active_changed'] = 'The active theme changed. Copy your unsaved code and reopen the theme editor.';
$_['error_cm_export'] = 'Theme export failed. The v2 contract supports Twig, CSS, JS and valid config/data JSON documents; review custom SCSS sources first.';

$_['error_cm_lifecycle'] = 'Theme action failed. The theme may be live, archived or built in. Refresh the theme manager.';
