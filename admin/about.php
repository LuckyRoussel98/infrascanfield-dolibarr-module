<?php
	/************************************************
	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <http://www.infras.fr>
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
	* 	\file		./infrasscanfield/admin/about.php
	* 	\ingroup	InfraS
	* 	\brief		about page
	************************************************/

	// Dolibarr environment *************************
	require '../config.php';

	// Libraries ************************************
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/parsemd.lib.php';
	dol_include_once('/infrasscanfield/core/lib/infrasscanfieldAdmin.lib.php');

	// Translations *********************************
	$langs->loadLangs(array('admin', 'errors', 'infrasscanfield@infrasscanfield'));

	// Access control *******************************
	$accessright	= !empty($user->admin) || !empty($user->hasRight('infrasscanfield', 'InfraSScanFieldParamSpecif')) ? 1 : 0;
	if (empty($accessright)) {
		accessforbidden();
	}

	// Actions **************************************
	$action	= GETPOST('action','alpha');
	if ($action == 'dwnChangelog') {
		$result	= infrasscanfield_dwnChangelog('infrasscanfield');
	}

	// init variables *******************************
	$currentversion	= infrasscanfield_getLocalVersionMinDoli('infrasscanfield');
	$content		= dolMd2Html(file_get_contents(dol_buildpath('infrasscanfield/README.md', 0)),
								 'parsedown',
								 array ('doc/'		=> dol_buildpath('infrasscanfield/doc/', 1),
										'img/'		=> dol_buildpath('infrasscanfield/img/', 1),
										'images/'	=> dol_buildpath('infrasscanfield/images/', 1)
										)
								);

	// View *****************************************
	$page_name		= $langs->trans('InfraSScanField') .' - '. $langs->trans('About');
	llxHeader('', $page_name);
	$linkback		= !empty($user->admin) ? '<a href = "'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>' : '';
	print load_fiche_titre($page_name, $linkback, 'title_setup');

	// Configuration header *************************
	$head	= infrasscanfield_admin_prepare_head();
	$picto	= 'infrasscanfield@infrasscanfield';
	print dol_get_fiche_head($head, 'about', $langs->trans('modcomnameTechInfos'), 0, $picto);

	// About page goes here *************************
	if ($conf->use_javascript_ajax) {
		print '	<script type = "text/javascript">
					$(function () {
						$(window).scroll(function() {
							if ($(this).scrollTop() > 200 ) {
								$(".infrasScrollUp").css("right", "30px");
							} else {
								$(".infrasScrollUp").removeAttr("style");
					}
						});
					});
				</script>';
	}
	print '		<form action = "'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" method = "post" enctype = "multipart/form-data">
					<input type = "hidden" name = "token" value = "'.newToken().'">
					<div class = "moduledesclong">'.$content.'<div>
				</form>
				<a class = "infrasScrollUp" href = "#top">'.img_picto($langs->trans('Top'), 'angle-double-up').'</a>';
	print dol_get_fiche_end();
	llxFooter();
	$db->close();
