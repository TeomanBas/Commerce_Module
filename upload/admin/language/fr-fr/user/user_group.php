<?php
// En-tête
$_['heading_title']    = 'Groupes d\'utilisateurs';

// Texte
$_['text_success']     = 'Succès: Vous avez modifié les groupes d\'utilisateurs!';
$_['text_list']        = 'Groupe d\'utilisateurs';
$_['text_add']         = 'Ajouter un groupe d\'utilisateurs';
$_['text_edit']        = 'Modifier un groupe d\'utilisateurs';
$_['text_access']      = 'Accès';
$_['text_modify']      = 'Modifier';

// Colonne
$_['column_name']      = 'Nom du groupe d\'utilisateurs';
$_['column_action']    = 'Action';

// Entrée
$_['entry_name']       = 'Nom du groupe d\'utilisateurs';
$_['entry_permission'] = 'Permissions';
$_['entry_extension']  = 'Extensions';

// Erreur
$_['error_permission'] = 'Attention: Vous n\'avez pas la permission de modifier les groupes d\'utilisateurs!';
$_['error_name']       = 'Le nom du groupe d\'utilisateurs doit contenir entre 3 et 64 caractères!';
$_['error_user']       = 'Attention: Ce groupe d\'utilisateurs ne peut pas être supprimé car il est actuellement attribué à %s utilisateurs!';

// Commerce
$_['error_cm_role'] = 'Droits invalides. Le groupe principal est protégé ; accordez uniquement vos propres droits.';
$_['text_cm_role'] = 'Modèle de rôle';
$_['text_cm_role_custom'] = 'Personnalisé';
$_['text_cm_role_catalog'] = 'Gestionnaire catalogue';
$_['text_cm_role_sales'] = 'Opérateur ventes';
$_['text_cm_role_read'] = 'Ventes en lecture seule';
$_['help_cm_role'] = 'Le modèle remplace les sélections ; vérifiez les droits avant enregistrement.';

$_['entry_cm_action_policy'] = 'Autorisations des actions';
$_['text_cm_action_policy'] = 'Autoriser uniquement les actions HTTP listées';
$_['help_cm_action_policy'] = 'Une méthode et une route par ligne (ex. GET catalog/product.index). Les permissions de lecture et de modification restent requises. Une liste vide bloque les actions protégées. La gestion des comptes et groupes est réservée au groupe propriétaire.';
$_['error_cm_actions'] = 'Liste invalide ou route non autorisée.';
