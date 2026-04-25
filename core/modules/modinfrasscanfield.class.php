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
	* 	\file		./infrasscanfield/core/modules/modinfrasscanfield.class.php
	* 	\ingroup	InfraS
	* 	\brief		Description and activation file for module InfraSScanField
	************************************************/

	// Libraries ************************************
	include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	dol_include_once('/infrasscanfield/core/lib/infrasscanfieldAdmin.lib.php');

	// Description and activation class *************
	class modinfrasscanfield extends DolibarrModules
	{
		/**
		* Constructor. Define names, constants, directories, boxes, permissions
		* @param DoliDB $db Database handler
		**/
		function __construct($db)
		{
			global $langs, $conf;

			$langs->load('infrasscanfield@infrasscanfield');

			infrasscanfield_test_php_ext();

			$this->db				= $db;
			$this->numero			= 500150;												// Unique Id for module
			$this->name				= preg_replace('/^mod/i', '', get_class($this));		// Module label (no space allowed)
			$this->editor_name		= '<b>InfraS - Lucky Rousse</b>';
			$this->editor_email		= 'support@infras.fr';
			$editor_web				= 'https://www.infras.fr/';
			$this->editor_url		= $editor_web;
			$this->url_last_version	= $editor_web.'jdownloads/Modules_Dolibarr/'.$this->name.'/'.$this->name.'.txt';
			$this->rights_class		= $this->name;											// Key text used to identify module (for permissions, menus, etc...)
			$isDolinfras			= isModEnabled('dolinfras');
			$family					= $isDolinfras ? getDolGlobalString('DOLINFRAS_FAMILY') : 'Modules '.$langs->trans('basenameScanField');
			$this->family			= $family;																				// used to group modules in module setup page
			$this->familyinfo		= array($family => array('position' => '001', 'label' => $langs->trans($family)));
			$this->module_position	= 100015;
			$this->description		= $langs->trans('Module500150Desc');					// Module description
			$this->version			= $this->getLocalVersion();								// Version : 'development', 'experimental', 'dolibarr' or 'dolibarr_deprecated' or version
			$this->const_name		= 'MAIN_MODULE_'.strtoupper($this->name);				// llx_const table to save module status enabled/disabled
			$this->special			= 0;													// Where to store the module in setup page (0=common,1=interface,2=others,3=very specific)
			$this->picto			= $this->name.'@'.$this->name;							// Name of image file used for this module. If in theme => 'pictovalue' ; if in module => 'pictovalue@module' under name object_pictovalue.png
			$this->module_parts		= array(
											'hooks'	=> array('login'),
											'css'	=> array('css' => '/'.$this->name.'/css/'.$this->name.'.css.php')
										);														// Defined all module parts (triggers, login, substitutions, menus, css, etc...)
			$this->dirs				= array(
											'/'.$this->name.'/sql',								// SQL backup directory
											'/'.$this->name.'/documents'						// Default documents storage (per-entity)
										);
			$this->config_page_url	= array('infrasscanfieldsetup.php@'.$this->name);		// List of php page, stored into mymodule/admin directory, to use to setup module.
			// Dependencies
			$this->hidden			= false;												// A condition to hide module
			$this->depends			= array();												// List of modules id that must be enabled if this module is enabled
			$this->requiredby		= array();												// List of modules id to disable if this one is disabled
			$this->conflictwith		= array();												// List of modules id this module is in conflict with
			$this->langfiles		= array($this->name."@".$this->name);
			// Constants
			$this->const			= array();												// List of particular constants to add when module is enabled (loaded from sql/data.sql)
			$this->tabs				= array();
			if (! isset($conf->infrasscanfield->enabled)) {
				$conf->infrasscanfield			= new stdClass();
				$conf->infrasscanfield->enabled	= 0;
			}
			$this->dictionaries		= array();										// Dictionaries
			$this->boxes			= array();										// List of boxes
			$this->cronjobs			= array();										// List of cron jobs entries to add (Phase 4 : license check)

			// Permissions ********************************
			$r						= 0;
			$this->rights[$r][0]	= $this->numero + $r;							// id de la permission
			$this->rights[$r][1]	= $langs->trans('InfraSScanFieldPermUse');		// libelle de la permission
			$this->rights[$r][3]	= 1;											// Permission par defaut activée
			$this->rights[$r][4]	= 'InfraSScanFieldUse';							// $user->hasRight('infrasscanfield', 'InfraSScanFieldUse')
			$r++;
			$this->rights[$r][0]	= $this->numero + $r;
			$this->rights[$r][1]	= $langs->trans('InfraSScanFieldPermScan');
			$this->rights[$r][3]	= 1;											// Activée par défaut (validé : Phase 1)
			$this->rights[$r][4]	= 'InfraSScanFieldScan';
			$r++;
			$this->rights[$r][0]	= $this->numero + $r;
			$this->rights[$r][1]	= $langs->trans('InfraSScanFieldPermEquipPhoto');
			$this->rights[$r][3]	= 1;											// Activée par défaut (validé : Phase 1)
			$this->rights[$r][4]	= 'InfraSScanFieldEquipPhoto';
			$r++;
			$this->rights[$r][0]	= $this->numero + $r;
			$this->rights[$r][1]	= $langs->trans('InfraSScanFieldPermView');
			$this->rights[$r][3]	= 1;
			$this->rights[$r][4]	= 'InfraSScanFieldView';
			$r++;
			$this->rights[$r][0]	= $this->numero + $r;
			$this->rights[$r][1]	= $langs->trans('InfraSScanFieldPermMenu');
			$this->rights[$r][3]	= 1;
			$this->rights[$r][4]	= 'InfraSScanFieldParamMenu';
			$r++;
			$this->rights[$r][0]	= $this->numero + $r;
			$this->rights[$r][1]	= $langs->trans('InfraSScanFieldPermBkpRest');
			$this->rights[$r][3]	= 0;
			$this->rights[$r][4]	= 'paramBkpRest';

			// Menus **************************************
			$this->menu				= array();
			$caret					= '&nbsp;&nbsp;<span class = "caret	caret--left"></span>&nbsp;';
			$r						= 0;
			if (!empty(infrasscanfield_no_topmenu())) {
				// Menu Outils => entrée InfraS (uniquement si pas déjà créé par un autre module InfraS)
				$this->menu[$r]		= array(
											'fk_menu'	=> 'fk_mainmenu=tools',
											'type'		=> 'left',
											'titre'		=> 'InfraS',
											'mainmenu'	=> 'tools',
											'leftmenu'	=> 'infras',
											'url'		=> '/core/tools.php?mainmenu=tools',
											'langs'		=> $this->name.'@'.$this->name,
											'position'	=> 50,
											'enabled'	=> 1,
											'perms'		=> 1,
											'target'	=> '',
											'user'		=> 0
										);
				$r++;
			}
			// Entrée InfraS - sous-titre InfraSScanField
			$this->menu[$r]			= array(
										'fk_menu'	=> 'fk_mainmenu=tools,fk_leftmenu=infras',
										'type'		=> 'left',
										'titre'		=> $langs->trans('InfraSScanField'),
										'mainmenu'	=> '',
										'leftmenu'	=> $this->name,
										'url'		=> '/core/tools.php?leftmenu='.$this->name,
										'langs'		=> $this->name.'@'.$this->name,
										'position'	=> 150,
										'enabled'	=> '$conf->'.$this->name.'->enabled',
										'perms'		=> '1',
										'target'	=> '',
										'user'		=> 0
									);
			$r++;
			// Sous-titre InfraSScanField - Changelog
			$this->menu[$r]			= array(
										'fk_menu'	=> 'fk_mainmenu=tools,fk_leftmenu=infras',
										'type'		=> 'left',
										'titre'		=> $caret.$langs->trans('InfraSScanFieldParamsChangelog'),
										'mainmenu'	=> '',
										'leftmenu'	=> '',
										'url'		=> '/'.$this->name.'/admin/changelog.php?leftmenu='.$this->name,
										'langs'		=> $this->name.'@'.$this->name,
										'position'	=> 151,
										'enabled'	=> !empty(isModEnabled($this->name)),
										'perms'		=> '$user->hasRight("'.$this->name.'", "InfraSScanFieldParamMenu")',
										'target'	=> '',
										'user'		=> 0
									);
			$r++;
			// Sous-titre InfraSScanField - Paramètres
			$this->menu[$r]			= array(
										'fk_menu'	=> 'fk_mainmenu=tools,fk_leftmenu=infras',
										'type'		=> 'left',
										'titre'		=> $caret.$langs->trans('InfraSScanFieldParamsSetup'),
										'mainmenu'	=> '',
										'leftmenu'	=> '',
										'url'		=> '/'.$this->name.'/admin/infrasscanfieldsetup.php?leftmenu='.$this->name,
										'langs'		=> $this->name.'@'.$this->name,
										'position'	=> 152,
										'enabled'	=> '$conf->'.$this->name.'->enabled',
										'perms'		=> '$user->hasRight("'.$this->name.'", "InfraSScanFieldParamMenu")',
										'target'	=> '',
										'user'		=> 0
									);
			$r++;
			// Sous-titre InfraSScanField - Licence
			$this->menu[$r]			= array(
										'fk_menu'	=> 'fk_mainmenu=tools,fk_leftmenu=infras',
										'type'		=> 'left',
										'titre'		=> $caret.$langs->trans('InfraSScanFieldParamsLicense'),
										'mainmenu'	=> '',
										'leftmenu'	=> '',
										'url'		=> '/'.$this->name.'/admin/license.php?leftmenu='.$this->name,
										'langs'		=> $this->name.'@'.$this->name,
										'position'	=> 153,
										'enabled'	=> '$conf->'.$this->name.'->enabled',
										'perms'		=> '$user->hasRight("'.$this->name.'", "InfraSScanFieldParamMenu")',
										'target'	=> '',
										'user'		=> 0
									);
		}

		/**
		*	Function called when module is enabled.
		*	The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
		*	It also creates data directories and the four llx_infrasscanfield_* tables via _load_tables().
		*	@param		string		$options		Options when enabling module ('', 'noboxes')
		*	@return		int							1 if OK, 0 if KO
		**/
		function init($options = '')
		{
			global $conf, $db;

			$sql	= array();
			// Loads .sql files from /infrasscanfield/sql/ : 4 tables + their .key.sql + data.sql for default constants
			$this->_load_tables('/'.$this->name.'/sql/');
			infrasscanfield_restore_module ($this->name);
			dolibarr_set_const($db, 'INFRASSCANFIELD_DOL_VERSION',	DOL_VERSION,	'chaine', 0, 'InfraSScanField module', $conf->entity);
			dolibarr_set_const($db, 'INFRASSCANFIELD_MAIN_VERSION',	$this->version,	'chaine', 0, 'InfraSScanField module', $conf->entity);
			return $this->_init($sql, $options);
		}

		/**
		* Function called when module is disabled.
		* Removes constants from llx_const but **keeps** llx_infrasscanfield_* tables (audit preservation).
		* Manual purge required if tables must be dropped.
		* @param		string		$options		Options when disabling module ('', 'noboxes')
		* @return		int							1 if OK, 0 if KO
		**/
		function remove($options = '')
		{
			global $conf;

			infrasscanfield_bkup_module ($this->name);
			$sql	= array(
						'DELETE FROM '.$this->db->prefix().'const WHERE name LIKE "INFRASSCANFIELD\_%" AND entity = '.((int) $conf->entity)
					);
			return $this->_remove($sql, $options);
		}

		/**
		* Function called to check module name from local changelog.
		* Control of the min version of Dolibarr needed.
		* If Dolibarr version doesn't match the min version the module is disabled (unless INFRASSCANFIELD_DISABLE_CHECK_VERSION_MIN is set).
		* @return		string		current version or error message
		**/
		function getLocalVersion()
		{
			global $conf, $langs;

			if (getDolGlobalString('INFRAS_PHP_EXT_XML', '') == -1)	return $langs->trans('InfraSScanFieldChangelogXMLError');
			$currentversion											= array();
			$currentversion											= infrasscanfield_getLocalVersionMinDoli($this->name);
			$this->need_dolibarr_version							= $currentversion[1];
			$this->phpmin											= explode('.', $currentversion[5]);	// Minimum version of PHP required by module
			$this->phpmax											= explode('.', $currentversion[6]);	// Maximum version of PHP required by module
			if (!getDolGlobalString('INFRASSCANFIELD_DISABLE_CHECK_VERSION_MIN', '') && version_compare($currentversion[1], DOL_VERSION, '>')) {
				$this->disabled	= true;
			}
			return $currentversion[0];
		}

		/**
		* Function called to view changelog
		* @return		string		html view
		**/
		function getChangeLog()
		{
			$currentversion	= infrasscanfield_getLocalVersionMinDoli($this->name);
			$ChangeLog		= infrasscanfield_getChangeLog($this->name, $currentversion[0], $currentversion[2], $currentversion[3], 0);
			return $ChangeLog;
		}
	}
