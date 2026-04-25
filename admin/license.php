<?php
	/************************************************
	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <https://www.infras.fr>
	*
	* This program is free software: you can redistribute it and/or modify
	* it under the terms of the GNU General Public License as published by
	* the Free Software Foundation, either version 3 of the License, or
	* (at your option) any later version.
	*
	* This program is distributed in the hope that it will be useful,
	* but WITHOUT ANY WARRANTY; without even the implied warranty of
	* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	* GNU General Public License for more details.
	*
	* You should have received a copy of the GNU General Public License
	* along with this program.  If not, see <http://www.gnu.org/licenses/>.
	************************************************/

	/************************************************
	* 	\file		./infrasscanfield/admin/license.php
	* 	\ingroup	InfraS
	* 	\brief		License page (Phase 1 stub - always returns valid; Phase 4 will call remote backend)
	************************************************/

	// Dolibarr environment *************************
	require '../config.php';

	// Libraries ************************************
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	dol_include_once('/infrasscanfield/core/lib/infrasscanfieldAdmin.lib.php');

	// Translations *********************************
	$langs->loadLangs(array('admin', 'errors', 'infrasscanfield@infrasscanfield'));

	// Access control *******************************
	$accessright	= !empty($user->admin) || !empty($user->hasRight('infrasscanfield', 'InfraSScanFieldParamMenu')) ? 1 : 0;
	if (empty($accessright)) {
		accessforbidden();
	}

	// Actions **************************************
	$action	= GETPOST('action', 'alpha');
	if ($action == 'saveLicense' && !empty($user->admin)) {
		$key	= GETPOST('INFRASSCANFIELD_LICENSE_KEY', 'alphanohtml');
		$result	= dolibarr_set_const($db, 'INFRASSCANFIELD_LICENSE_KEY', $key, 'chaine', 0, 'InfraSScanField module', $conf->entity);
		if ($result == 1) {
			setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
		} else {
			setEventMessages($langs->trans('Error'), null, 'errors');
		}
	}

	// init variables *******************************
	// Phase 1 stub : the license is always considered valid locally.
	// Phase 4 will call a remote backend (infras.fr/license) to validate the key,
	// count active users (infrasscanfield->use right + last_seen in last 30 days), and enforce limits.
	$license_status_valid	= 1;
	$license_max_users		= getDolGlobalInt('INFRASSCANFIELD_LICENSE_MAX_USERS', 0);	// 0 = unlimited
	$license_key			= getDolGlobalString('INFRASSCANFIELD_LICENSE_KEY', '');
	// Active users count (preview of Phase 4 metric)
	$current_active_users	= 0;
	$sql					= 'SELECT COUNT(DISTINCT d.fk_user) AS nb';
	$sql					.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_device d';
	$sql					.= ' WHERE d.entity IN ('.getEntity('infrasscanfield').')';
	$sql					.= ' AND d.active = 1';
	$sql					.= ' AND d.last_seen > "'.$db->idate(dol_now() - (30 * 86400)).'"';
	$resql					= $db->query($sql);
	if ($resql) {
		$row					= $db->fetch_object($resql);
		$current_active_users	= $row ? (int) $row->nb : 0;
		$db->free($resql);
	}

	// View *****************************************
	$page_name	= $langs->trans('InfraSScanField').' - '.$langs->trans('InfraSScanFieldLicenseTitle');
	llxHeader('', $page_name);
	$linkback	= !empty($user->admin) ? '<a href = "'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>' : '';
	print load_fiche_titre($page_name, $linkback, 'title_setup');

	// Configuration header *************************
	$head	= infrasscanfield_admin_prepare_head();
	$picto	= 'infrasscanfield@infrasscanfield';
	print dol_get_fiche_head($head, 'license', $langs->trans('InfraSScanField'), 0, $picto);

	// Stub mode banner
	print '	<div class = "info" style = "margin-bottom: 1em;">'
			.$langs->trans('InfraSScanFieldLicenseStubMode')
		.'</div>';

	// License key form
	print '	<form action = "'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" method = "post" enctype = "multipart/form-data">
				<input type = "hidden" name = "token" value = "'.newToken().'">
				<input type = "hidden" name = "action" value = "saveLicense">
				<table class = "noborder centpercent">
					<tr class = "liste_titre">
						<td>'.$langs->trans('InfraSScanFieldLicenseStatus').'</td>
						<td>'.$langs->trans('Value').'</td>
					</tr>
					<tr class = "oddeven">
						<td>'.$langs->trans('InfraSScanFieldLicenseStatus').'</td>
						<td><span style = "color: green; font-weight: bold;">&#10003; '.$langs->trans('InfraSScanFieldLicenseStatusValid').'</span></td>
					</tr>
					<tr class = "oddeven">
						<td>'.$langs->trans('InfraSScanFieldLicenseMaxUsers').'</td>
						<td>'.($license_max_users > 0 ? ((int) $license_max_users) : $langs->trans('InfraSScanFieldLicenseUnlimited')).'</td>
					</tr>
					<tr class = "oddeven">
						<td>'.$langs->trans('InfraSScanFieldLicenseCurrentUsers').'</td>
						<td>'.((int) $current_active_users).'</td>
					</tr>
					<tr class = "oddeven">
						<td>'.$langs->trans('InfraSScanFieldLicenseExpiresAt').'</td>
						<td>'.$langs->trans('InfraSScanFieldLicenseNotApplicable').'</td>
					</tr>';
	if (!empty($user->admin)) {
		print '		<tr class = "oddeven">
						<td>'.$langs->trans('InfraSScanFieldLicenseKey').'<br><span class = "opacitymedium">'.$langs->trans('InfraSScanFieldLicenseKeyHelp').'</span></td>
						<td><input type = "text" name = "INFRASSCANFIELD_LICENSE_KEY" class = "minwidth300 flat" value = "'.dol_escape_htmltag($license_key).'"></td>
					</tr>
					<tr class = "oddeven">
						<td colspan = "2" class = "center"><input type = "submit" class = "button" value = "'.dol_escape_htmltag($langs->trans('Save')).'"></td>
					</tr>';
	} else {
		print '		<tr class = "oddeven">
						<td>'.$langs->trans('InfraSScanFieldLicenseKey').'</td>
						<td>'.($license_key !== '' ? str_repeat('*', max(0, strlen($license_key) - 4)).substr($license_key, -4) : '<span class = "opacitymedium">-</span>').'</td>
					</tr>';
	}
	print '		</table>
			</form>';

	print dol_get_fiche_end();
	llxFooter();
	$db->close();
