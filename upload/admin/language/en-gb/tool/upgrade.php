<?php
// Heading
$_['heading_title']        = 'System Updates';

// Text
$_['text_success']         = 'Success: You are using the latest version %s!';
$_['text_upgrade']         = 'Check Latest Version';
$_['text_information']     = 'Version Information';
$_['text_current_version'] = 'Current Version';
$_['text_latest_version']  = 'Latest Version';
$_['text_date_added']      = 'Release Date';
$_['text_change']          = 'Change Log';
$_['text_status']          = 'Upgrade Status';
$_['text_ready']           = 'Click the upgrade button to upgrade to the latest version...';
$_['text_download']        = 'Downloading latest...';
$_['text_install']         = 'Copying files...';
$_['text_patch']           = 'Applying patches...';

// Button
$_['button_upgrade']       = 'Upgrade';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify upgrades!';
$_['error_version']        = 'Version is lower than the current version!';
$_['error_download']       = 'Upgrade could not be downloaded!';
$_['error_file']           = 'Upgrade file could not be found!';
$_['error_directory']      = 'Could not create directory %s!';
$_['error_copy']           = 'Could not copy file %s to %s!';
$_['error_unzip']          = 'Zip file could not be opened!';

// Commerce_Module update status
$_['text_update_product']          = 'Product';
$_['text_update_provider']         = 'Update source';
$_['text_update_provider_pending'] = 'Not configured';
$_['text_update_service']          = 'Update service';
$_['text_update_pending']          = 'Not available';
$_['text_update_notice']           = 'Legacy application upgrades are disabled. Independent updates will be available after configuration.';
$_['error_updater_disabled']       = 'Application updates are currently disabled.';

// Commerce release verification
$_['text_cm_release_pending'] = 'Waiting for signed package';
$_['text_cm_release_invalid'] = 'Invalid signature or package';
$_['text_cm_release_available'] = 'Signature verified; operator preflight required';
$_['text_cm_release_current'] = 'No newer release';
$_['text_cm_release_notice'] = 'An authorized operator must stage the GitHub Release package and signature in protected storage. Installation requires operator-managed backups and migrations; no web file replacement.';

// Platform health
$_['text_cm_health'] = 'System health';
$_['text_cm_health_storage'] = 'Storage writable';
$_['text_cm_health_private'] = 'Storage outside web root';
$_['text_cm_health_disk'] = 'Free disk space';
$_['text_cm_health_installer'] = 'Installer protection';
$_['text_cm_health_rate_worker'] = 'Rate worker heartbeat';
$_['text_cm_health_ok'] = 'OK';
$_['text_cm_health_warning'] = 'Review required';
$_['text_cm_health_disabled'] = 'Disabled';
$_['text_cm_health_notice'] = 'Local checks only; not a security audit or a guarantee of rate freshness.';
