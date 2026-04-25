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
	* 	\file		./infrasscanfield/admin/infrasscanfieldsetup.php
	* 	\ingroup	InfraS
	* 	\brief		Setup page for module InfraSScanField
	************************************************/

	// Dolibarr environment *************************
	require '../config.php';

	// Libraries ************************************
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	dol_include_once('/infrasscanfield/core/lib/infrasscanfieldAdmin.lib.php');

	// Translations *********************************
	$langs->loadLangs(array('admin', 'errors', 'infrasscanfield@infrasscanfield'));

	// Access control *******************************
	$accessright	= !empty($user->admin) || !empty($user->hasRight('infrasscanfield', 'paramBkpRest')) ? 2 : (!empty($user->hasRight('infrasscanfield', 'InfraSScanFieldParamMenu')) ? 1 : 0);
	if (empty($accessright)) {
		accessforbidden();
	}

	// Actions **************************************
	$form			= new Form($db);
	$formfile		= new FormFile($db);
	$formother		= new FormOther($db);
	$confirm_mesg	= '';
	$action			= GETPOST('action', 'alpha');
	$confirm		= GETPOST('confirm', 'alpha');
	$result			= '';
	// Backup / Restore
	if ($action == 'bkupParams') {
		$result	= infrasscanfield_bkup_module ('infrasscanfield');
	}
	if ($action == 'restoreParams') {
		$result	= infrasscanfield_restore_module ('infrasscanfield');
	}
	// On / Off toggles (none in Phase 1 - kept for future use)
	if (preg_match('/set_(.*)/', $action, $reg)) {
		$confkey	= $reg[1];
		$result		= dolibarr_set_const($db, $confkey, GETPOSTINT('value'), 'chaine', 0, 'InfraSScanField module', $conf->entity);
	}
	// Update buttons management
	if (preg_match('/update_(.*)/', $action, $reg)) {
		$list		= array(
						'Gen'	=> array(
									'INFRASSCANFIELD_TOKEN_LIFETIME_DAYS',
									'INFRASSCANFIELD_MAX_UPLOAD_SIZE_MB',
									'INFRASSCANFIELD_LOG_RETENTION_DAYS',
									'INFRASSCANFIELD_DEFAULT_SCAN_DPI',
									'INFRASSCANFIELD_PDF_COMPRESSION'
								)
					);
		$confkey	= $reg[1];
		$error		= 0;
		if (!empty($list[$confkey])) {
			foreach ($list[$confkey] as $constname) {
				$constvalue	= GETPOST($constname, 'alpha');
				$result		= dolibarr_set_const($db, $constname, $constvalue, 'chaine', 0, 'InfraSScanField module', $conf->entity);
			}
		}
	}
	if ($result == 1) {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
	if ($result == -1) {
		setEventMessages($langs->trans('Error'), null, 'errors');
	}

	// View *****************************************
	$page_name		= $langs->trans('InfraSScanField').' - '.$langs->trans('InfraSScanFieldSetup');
	llxHeader('', $page_name);
	echo $confirm_mesg;
	$linkback		= !empty($user->admin) ? '<a href = "'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>' : '';
	print load_fiche_titre($page_name, $linkback, 'title_setup');
	$titleoption	= '';

	// Configuration header *************************
	$head	= infrasscanfield_admin_prepare_head();
	$picto	= 'infrasscanfield@infrasscanfield';
	print dol_get_fiche_head($head, 'infrasscanfieldsetup', $langs->trans('InfraSScanField'), 0, $picto);

	// Setup page ***********************************
	if (!empty($conf->use_javascript_ajax)) {
		print '	<script src = "'.dol_buildpath('/includes/jquery/plugins/jquerytreeview/lib/jquery.cookie.js', 1).'"></script>
				<script type = "text/javascript">
					var cookieName = "infrasscanfield_tblPSexp";
					jQuery(document).ready(function() {
						var tblPSexp = "";
						$.isSet = function(testVar) {
							return typeof(testVar) !== "undefined" && testVar !== null && testVar !== "";
						};
						if ($.cookie && $.isSet($.cookie(cookieName))) {
							tblPSexp = $.cookie(cookieName);
						}
						$(".toggle_bloc").hide();
						if (tblPSexp) {
							$("[name=" + tblPSexp + "]").toggle();
						}
					});
					$(function () {
						$(".foldable .toggle_bloc_title").click(function() {
							if ($(this).siblings().is(":visible")) {
								$(".toggle_bloc").hide();
							} else {
								$(".toggle_bloc").hide();
								$(this).siblings().show();
							}
							$.cookie(cookieName, "", { expires: 1, path: "/" });
							$(".toggle_bloc").each(function() {
								if ($(this).is(":visible")) {
									$.cookie(cookieName, $(this).attr("name"), { expires: 1, path: "/" });
								}
							});
						});
						$(window).scroll(function() {
							if ($(this).scrollTop() > 200 )	{
								$(".infrasscanfieldScrollUp").css("right", "30px");
							} else {
								$(".infrasscanfieldScrollUp").removeAttr("style");
							}
						});
					});
				</script>';
	}
	print '	<form action = "'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" method = "post" enctype = "multipart/form-data">
				<input type = "hidden" name = "token" value = "'.newToken().'">';
	// Backup / Restore (admin or paramBkpRest only)
	if ($accessright == 2)	infrasscanfield_print_backup_restore();
	print '		<div class = "foldable">';
	print infrasscanfield_load_title('<span class = "infrastitleparam">'.$langs->trans('InfraSScanFieldParamTitleComp').'</span>', $titleoption, dol_buildpath('/infrasscanfield/img/option_tool.png', 1), 1, '', '');
	print '			<table name = "tblGen" class = "noborder toggle_bloc centpercent">';
	$metas	= array('30px', '*', '90px', '156px', '120px');
	infrasscanfield_print_colgroup($metas);
	$metas	= array(array(1, 2, 1, 1), 'NumberingShort', 'Description', $langs->trans('Status').' / '.$langs->trans('Value'), '&nbsp;');
	infrasscanfield_print_liste_titre($metas);
	if (! empty($accessright)) {
		$num	= 2;
		infrasscanfield_print_btn_action('Gen', $langs->trans('InfraSScanFieldParamCautionSave'), 4);
		// Token lifetime (days)
		$metas	= array('type' => 'number', 'class' => 'flat quatrevingtpercent right', 'dir' => 'rtl', 'min' => '1', 'max' => '365', 'step' => '1');
		$desc	= $langs->trans('InfraSScanFieldTokenLifetime1').'<br>'.$langs->trans('InfraSScanFieldTokenLifetime2');
		$num	= infrasscanfield_print_input('INFRASSCANFIELD_TOKEN_LIFETIME_DAYS', 'input', $desc, '', $metas, 2, 1, '', $num);
		// Max upload size (MB)
		$metas	= array('type' => 'number', 'class' => 'flat quatrevingtpercent right', 'dir' => 'rtl', 'min' => '1', 'max' => '200', 'step' => '1');
		$desc	= $langs->trans('InfraSScanFieldMaxUploadSize1').'<br>'.$langs->trans('InfraSScanFieldMaxUploadSize2');
		$num	= infrasscanfield_print_input('INFRASSCANFIELD_MAX_UPLOAD_SIZE_MB', 'input', $desc, '', $metas, 2, 1, '', $num);
		// Log retention (days)
		$metas	= array('type' => 'number', 'class' => 'flat quatrevingtpercent right', 'dir' => 'rtl', 'min' => '0', 'max' => '3650', 'step' => '1');
		$desc	= $langs->trans('InfraSScanFieldLogRetention1').'<br>'.$langs->trans('InfraSScanFieldLogRetention2');
		$num	= infrasscanfield_print_input('INFRASSCANFIELD_LOG_RETENTION_DAYS', 'input', $desc, '', $metas, 2, 1, '', $num);
		// Default DPI (150/200/300)
		$metas	= array('type' => 'number', 'class' => 'flat quatrevingtpercent right', 'dir' => 'rtl', 'min' => '72', 'max' => '600', 'step' => '50');
		$desc	= $langs->trans('InfraSScanFieldDefaultDpi1').'<br>'.$langs->trans('InfraSScanFieldDefaultDpi2');
		$num	= infrasscanfield_print_input('INFRASSCANFIELD_DEFAULT_SCAN_DPI', 'input', $desc, '', $metas, 2, 1, '', $num);
		// PDF compression (low/medium/high - free text input for now)
		$metas	= array('type' => 'text', 'class' => 'flat quatrevingtpercent right', 'pattern' => 'low|medium|high');
		$desc	= $langs->trans('InfraSScanFieldPdfCompression1').'<br>'.$langs->trans('InfraSScanFieldPdfCompression2');
		$num	= infrasscanfield_print_input('INFRASSCANFIELD_PDF_COMPRESSION', 'input', $desc, '', $metas, 2, 1, '', $num);
		infrasscanfield_print_final(4);
	}
	print '			</table>';
	print '		</div>';
	print '	</form>
			<a class = "infrasscanfieldScrollUp" href = "#top">'.img_picto($langs->trans('Top'), 'angle-double-up').'</a>';
	print dol_get_fiche_end();
	llxFooter();
	$db->close();
