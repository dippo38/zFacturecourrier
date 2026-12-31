<?php
/* Copyright (C) 2026 DIPPO <https://dippo.fr>
 * GPL v3+ - see LICENSE
 */

require '../main.inc.php';

require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

$langs->loadLangs(array('admin', 'errors', 'zfacturecourrier@zfacturecourrier'));

if (!$user->admin) {
	accessforbidden();
}

$action   = GETPOST('action', 'aZ09');
$bodyfile = DOL_DATA_ROOT . '/zfacturecourrier/corps_lettre.txt';

/*
 * Actions
 */
if ($action == 'update') {

	/* CSRF check (fix: was missing) */
	$postToken = GETPOST('token', 'alpha');
	if (empty($_SESSION['newtoken']) || $postToken === '' || $postToken !== $_SESSION['newtoken']) {
		accessforbidden();
		exit;
	}

	$merge    = GETPOST('ZFACTURECOURIER_MERGE', 'alpha') ? 1 : 0;
	$envelope = GETPOST('ZFACTURECOURIER_ENVELOPE', 'alpha') ? 1 : 0;
	$body     = (string) GETPOST('zfc_body', 'restricthtml');

	dolibarr_set_const($db, 'ZFACTURECOURIER_MERGE', $merge, 'yesno', 0, '', $conf->entity);
	dolibarr_set_const($db, 'ZFACTURECOURIER_ENVELOPE', $envelope, 'yesno', 0, '', $conf->entity);

	dol_mkdir(DOL_DATA_ROOT . '/zfacturecourrier');
	if (trim($body) !== '') {
		$res = file_put_contents($bodyfile, $body);
	} else {
		$res = (dol_is_file($bodyfile) ? dol_delete_file($bodyfile) : true);
	}
	if ($res === false) {
		setEventMessages($langs->trans('ZFcErrorSaveBody', $bodyfile), null, 'errors');
	}

	setEventMessages($langs->trans('SetupSaved'), null);

	/* Regenerate CSRF token */
	newToken();

	header('Location: ' . ($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF']));
	exit;
}

/*
 * View
 */
llxHeader('', $langs->trans('ZFcSetup'), '', '', 0, 0, '', '', '', 'mod-zfacturecourrier page-admin');

$linkback = '<a href="' . (DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1') . '">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($langs->trans('ZFcSetup'), $linkback, 'title_setup');

$currentbody = '';
if (dol_is_file($bodyfile)) {
	$currentbody = (string) file_get_contents($bodyfile);
} else {
	$currentbody = str_replace('\n', "\n", $langs->transnoentities('ZFcDefaultBody'));
}

$form_action = dol_escape_htmltag($_SERVER['SCRIPT_NAME'] ?? '');

print '<form method="POST" action="' . $form_action . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td colspan="2">' . $langs->trans('Parameter') . '</td></tr>';

print '<tr class="oddeven">';
print '<td>' . $langs->trans('ZFcMerge') . '<br><span class="small">' . $langs->trans('ZFcMergeHelp') . '</span></td>';
print '<td class="center"><input type="checkbox" name="ZFACTURECOURIER_MERGE" value="1"' . (getDolGlobalInt('ZFACTURECOURIER_MERGE', 1) ? ' checked' : '') . '></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>' . $langs->trans('ZFcEnvelope') . '<br><span class="small">' . $langs->trans('ZFcEnvelopeHelp') . '</span></td>';
print '<td class="center"><input type="checkbox" name="ZFACTURECOURIER_ENVELOPE" value="1"' . (getDolGlobalInt('ZFACTURECOURIER_ENVELOPE') ? ' checked' : '') . '></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td colspan="2">';
print $langs->trans('ZFcBody') . '<br><span class="small">' . $langs->trans('ZFcBodyHelp') . '</span><br>';
print '<textarea name="zfc_body" rows="10" class="quatrevingtpercentpercent" style="margin-top: 4px;">' . dol_escape_htmltag($currentbody, 1, 1) . '</textarea>';
print '</td>';
print '</tr>';

print '</table>';

print '<div class="tabsAction">';
print '<input type="submit" class="button" value="' . $langs->trans('Save') . '">';
print '</div>';

print '</form>';

print '<div class="info">' . $langs->trans('ZFcSetupInfo') . '</div>';

llxFooter();
$db->close();