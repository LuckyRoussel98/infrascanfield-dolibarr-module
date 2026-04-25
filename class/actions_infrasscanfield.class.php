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
	* 	\file		./infrasscanfield/class/actions_infrasscanfield.class.php
	* 	\ingroup	InfraS
	* 	\brief		Hook to overload class file for the module InfraS
	************************************************/

	// Libraries ************************************
	dol_include_once('/infrasscanfield/core/lib/infrasscanfieldAdmin.lib.php');
	dol_include_once('/infrasscanfield/core/lib/infrasscanfield.lib.php');

	// Description and activation class *************
	class Actionsinfrasscanfield
	{
		private $db;	// @var DoliDB Database handler
		public $results	= array();	// @var array Hook results. Propagated to $hookmanager->resArray for later reuse
		public $resprints;	// @var string String displayed by executeHook() immediately after return
		public $error;	// @var string
		public $errors	= array();	// @var array Errors

		/**
		* Constructor
		*
		* @param	DATABASE	$db		db object
		* @return				void
		**/
		public function __construct($db)
		{
			$this->db	= $db;
		}

		/**
		* When login (../main.inc.php)
		*
		* @param	array()			$parameters		Hook metadatas (context, etc...)
		* @param	CommonObject	&$object		The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
		* @param	string			&$action		Current action (if set). Generally create or edit or null
		* @param	HookManager		$hookmanager	Hook manager propagated to allow calling another hook
		* @return	int								< 0 on error
		**/
		public function afterLogin($parameters, &$object, &$action, $hookmanager)
		{
			global $langs;

			$langs->load('infrasscanfield@infrasscanfield');

			$currentversion	= array();
			$currentversion	= infrasscanfield_getLocalVersionMinDoli('infrasscanfield');
			if (!getDolGlobalString('INFRASSCANFIELD_DISABLE_CHECK_VERSION_MAX', '') && version_compare(explode('.', DOL_VERSION)[0], explode('.', $currentversion[4])[0], '>')) {
				setEventMessages($langs->trans('InfraSScanFieldWarningMaxVersion', DOL_VERSION, $currentversion[0], $currentversion[4]), null, 'warnings');
			}
			return 0;
		}
	}
