<?php
// Site
$_['site_url']          = HTTP_SERVER;

// Language
$_['language_code']     = \Opencart\System\Library\InstallLanguage::DEFAULT_CODE;
// Enable a locale only after its complete language files and SQL seed pass CI.
$_['install_languages'] = \Opencart\System\Library\InstallLanguage::ENABLED;

// Template
$_['template_engine']   = 'twig';

// Error
$_['error_display']     = true;

// Actions
$_['action_default']    = 'install/step_1';
$_['action_error']      = 'error/not_found';
$_['action_pre_action'] = [
	'startup/install',
	'startup/database'
];

// Action Events
$_['action_event']      = [];
