<?php
// Heading
$_['heading_title']    = 'User Groups';

// Text
$_['text_success']     = 'Success: You have modified user groups!';
$_['text_list']        = 'User Group';
$_['text_add']         = 'Add User Group';
$_['text_edit']        = 'Edit User Group';
$_['text_access']      = 'Access';
$_['text_modify']      = 'Modify';

// Column
$_['column_name']      = 'User Group Name';
$_['column_action']    = 'Action';

// Entry
$_['entry_name']       = 'User Group Name';
$_['entry_permission'] = 'Permissions';
$_['entry_extension']  = 'Extensions';

// Error
$_['error_permission'] = 'Warning: You do not have permission to modify user groups!';
$_['error_name']       = 'User Group Name must be between 3 and 64 characters!';
$_['error_user']       = 'Warning: This user group cannot be deleted as it is currently assigned to %s users!';

// Commerce
$_['error_cm_role'] = 'Invalid role permissions. The primary group is protected; grant only permissions you hold.';
$_['text_cm_role'] = 'Role template';
$_['text_cm_role_custom'] = 'Custom';
$_['text_cm_role_catalog'] = 'Catalogue manager';
$_['text_cm_role_sales'] = 'Sales operator';
$_['text_cm_role_read'] = 'Read-only sales';
$_['help_cm_role'] = 'The template replaces selections; review permissions before saving.';

$_['entry_cm_action_policy'] = 'Action permissions';
$_['text_cm_action_policy'] = 'Allow only listed HTTP actions';
$_['help_cm_action_policy'] = 'One method and route per line (e.g. GET catalog/product.index). Access/modify permissions still apply. An empty list denies all protected actions. Account and group management is reserved for the owner group.';
$_['error_cm_actions'] = 'Invalid action list or an action without route access.';
