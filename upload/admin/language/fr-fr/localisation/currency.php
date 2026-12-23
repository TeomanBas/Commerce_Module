<?php
// En-tête
$_['heading_title']        = 'Devises';

// Texte
$_['text_success']         = 'Succès: Vous avez modifié les devises!';
$_['text_list']            = 'Liste des devises';
$_['text_add']             = 'Ajouter une devise';
$_['text_edit']            = 'Modifier une devise';
$_['text_iso']             = 'Vous pouvez trouver une liste complète des codes ISO des devises et des paramètres <a href="http://www.xe.com/iso4217.php" target="_blank" class="alert-link">ici</a>.';

// Colonne
$_['column_title']         = 'Nom de la devise';
$_['column_code']          = 'Code';
$_['column_value']         = 'Valeur';
$_['column_status']        = 'Statut';
$_['column_date_modified'] = 'Dernière mise à jour';
$_['column_action']        = 'Action';

// Entrée
$_['entry_title']          = 'Nom de la devise';
$_['entry_code']           = 'Code';
$_['entry_value']          = 'Valeur';
$_['entry_symbol_left']    = 'Symbole à gauche';
$_['entry_symbol_right']   = 'Symbole à droite';
$_['entry_decimal_place']  = 'Nombre de décimales';
$_['entry_status']         = 'Statut';

// Aide
$_['help_code']            = 'Ne pas modifier si c\'est votre devise par défaut.';
$_['help_value']           = 'La valeur de votre devise par défaut dans l\'unité de la devise actuelle. Mettez 1 pour votre devise par défaut.';

// Erreur
$_['error_permission']     = 'Attention: Vous n\'avez pas la permission de modifier les devises!';
$_['error_extension']      = 'Attention: L\'extension de devise n\'a pas pu être trouvée!';
$_['error_title']          = 'Le nom de la devise doit contenir entre 3 et 32 caractères!';
$_['error_code']           = 'Le code de la devise doit contenir 3 caractères!';
$_['error_default']        = 'Attention: Cette devise ne peut pas être supprimée car elle est actuellement définie comme la devise par défaut de la boutique!';
$_['error_store']          = 'Attention: Cette devise ne peut pas être supprimée car elle est actuellement attribuée à %s boutiques!';
$_['error_order']          = 'Attention: Cette devise ne peut pas être supprimée car elle est actuellement attribuée à %s commandes!';

// Commerce
$_['error_cm_rate'] = 'Taux invalide ou indisponible. Les dernières valeurs valides sont conservées.';

$_['text_cm_base_rate'] = 'Valeur d’une unité';
$_['entry_cm_rate_mode'] = 'Type de taux';
$_['text_cm_manual'] = 'Manuel';
$_['text_cm_tcmb_fx_buy'] = 'TCMB achat devises';
$_['text_cm_tcmb_fx_sell'] = 'TCMB vente devises';
$_['text_cm_tcmb_cash_buy'] = 'TCMB achat espèces';
$_['text_cm_tcmb_cash_sell'] = 'TCMB vente espèces';
$_['text_cm_ecb'] = 'Taux de référence BCE';
$_['entry_cm_direct_rate'] = 'Taux (une unité)';
$_['help_cm_direct_rate'] = 'Manuel : saisir la valeur pour une unité dans la référence fixe ou une autre devise dont le taux est valide. Automatique : le fournisseur sélectionné fournit le taux de référence.';
$_['help_cm_rate_mode'] = 'Les modes automatiques récupèrent le taux immédiatement et le mettent à jour en arrière-plan si l’actualisation automatique est active.';
$_['entry_cm_quote'] = 'Devise de cotation';
$_['text_cm_fetching'] = 'Récupération du dernier taux…';
$_['text_cm_pending'] = 'Fournisseur indisponible ou devise non publiée. Le mode peut être enregistré ; le dernier taux valide est conservé. Sans taux, la devise reste inactive.';

$_['text_cm_automatic'] = 'Automatique';
$_['entry_cm_provider'] = 'Source du taux';
$_['help_cm_provider'] = 'Vente de devises TCMB ; le taux BCE est un taux de référence, pas un taux de vente.';
$_['text_cm_legacy'] = 'Un ancien mode est enregistré. Enregistrer applique la source sélectionnée.';

$_['text_cm_reference'] = ' (Référence de calcul)';
$_['text_cm_sale'] = ' (Devise de vente)';
$_['text_cm_schedule'] = 'Actualisation automatique des taux';
$_['entry_cm_schedule'] = 'Heure quotidienne';
$_['help_cm_schedule'] = 'Les taux automatiques sont actualisés une fois par jour après cette heure. En cas de panne, le dernier taux valide est conservé.';
$_['text_cm_auto_disabled'] = 'La mise à jour automatique est désactivée dans Système / Paramètres.';
$_['error_cm_schedule'] = 'Saisissez une heure valide (HH:MM).';

$_['text_cm_reference_rate'] = 'Référence de calcul';
$_['text_cm_sale_rate'] = 'Taux de vente';
$_['text_cm_other_rates'] = 'Autres taux';
$_['text_cm_cross_rates'] = 'Taux croisés par unité';
$_['text_cm_saved_rates'] = 'Taux de calcul enregistrés';
$_['text_cm_preview_rates'] = 'Aperçu du taux non enregistré';
$_['help_cm_cross_rates'] = 'Chaque devise cible utilise son propre taux enregistré. La devise de vente est mise en évidence ; — signifie indisponible. Un aperçu ne modifie pas les prix avant enregistrement.';

$_['help_cm_sale_rate'] = 'Le taux automatique indique la valeur pour une unité dans la devise de vente sélectionnée. Un taux non enregistré est un aperçu.';

$_['error_cm_partial_refresh'] = 'Certains taux sont indisponibles. Les taux valides sont actualisés ; les autres conservent leur dernière valeur valide.';
