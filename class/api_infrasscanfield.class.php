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
	* 	\file		./infrasscanfield/class/api_infrasscanfield.class.php
	* 	\ingroup	InfraS
	* 	\brief		REST API endpoints exposed by the InfraSScanField module to the mobile app.
	*
	*	Auth model : the class does NOT carry the @class DolibarrApiAccess tag, so Restler does
	*	not invoke the native DOLAPIKEY check. We rely exclusively on the X-IFS-Token header :
	*	  - /auth/login is public (login + password issue a token)
	*	  - all other endpoints call $this->_authenticate() at the top to resolve the User from
	*	    the X-IFS-Token, populate the global $user (so Dolibarr's permission checks work),
	*	    and then run the business logic.
	*	The user's native DOLAPIKEY is therefore never sent to the mobile client.
	************************************************/

	use Luracast\Restler\RestException;

	require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
	require_once DOL_DOCUMENT_ROOT.'/api/class/api_access.class.php';

	dol_include_once('/infrasscanfield/core/lib/infrasscanfield.lib.php');
	dol_include_once('/infrasscanfield/class/auth.class.php');
	dol_include_once('/infrasscanfield/class/device.class.php');
	dol_include_once('/infrasscanfield/class/scanlog.class.php');

	/**
	* InfraSScanField module REST API
	*
	* All endpoints answer JSON.
	* Base URL : /api/index.php/infrasscanfield/
	**/
	class InfraSScanField extends DolibarrApi
	{
		/**
		* @var User	Authenticated user (resolved from X-IFS-Token by _authenticate()).
		*			Populated by every protected endpoint before running business logic.
		**/
		public $authUser;

		/**
		* Constructor
		**/
		public function __construct()
		{
			global $db;
			parent::__construct($db);
			$this->authUser	= null;
		}

		// ─── PUBLIC : authentication ─────────────────────────────────────────

		/**
		* Login (issue an X-IFS-Token).
		*
		* Validates credentials against the native Dolibarr User table, then registers/updates
		* the calling device and issues a fresh X-IFS-Token (lifetime configurable via
		* INFRASSCANFIELD_TOKEN_LIFETIME_DAYS, default 30).
		*
		* @param	string	$login			Dolibarr user login
		* @param	string	$password		Dolibarr user password
		* @param	string	$device_uuid	Device unique identifier
		* @param	string	$platform		'android' or 'ios'
		* @param	string	$app_version	App version (free string)
		* @return	array					{ token, expires_at, user, permissions, settings }
		*
		* @throws	RestException	400 Validation error
		* @throws	RestException	401 Bad credentials
		* @throws	RestException	403 User has no InfraSScanFieldUse permission
		* @throws	RestException	500 Internal error
		*
		* @url POST /auth/login
		**/
		public function authLogin($login, $password, $device_uuid = '', $platform = '', $app_version = '')
		{
			if (empty($login) || empty($password)) {
				throw new RestException(400, 'login and password are required');
			}
			if (!empty($device_uuid) && !infrasscanfield_validate_uuid($device_uuid, 64)) {
				throw new RestException(400, 'Invalid device_uuid');
			}
			if (!empty($platform) && !infrasscanfield_validate_platform($platform)) {
				throw new RestException(400, 'Invalid platform (allowed: android,ios)');
			}

			$auth	= new InfraSScanFieldAuth($this->db);
			$user	= $auth->verifyCredentials($login, $password);
			if (!$user) {
				sleep(1);	// Anti brute-force : same delay as native Dolibarr login
				throw new RestException(401, 'Bad credentials or disabled user');
			}
			if (empty($user->hasRight('infrasscanfield', 'InfraSScanFieldUse'))) {
				throw new RestException(403, 'User does not have permission InfraSScanFieldUse');
			}

			// License gating (Phase 1 stub — always passes)
			$license	= infrasscanfield_check_license();
			if (empty($license['valid'])) {
				throw new RestException(403, 'License invalid or expired');
			}

			// Register/update the device if a uuid was provided
			if (!empty($device_uuid)) {
				$device	= new InfraSScanFieldDevice($this->db);
				$device->registerOrUpdate((int) $user->id, $device_uuid, $platform ?: 'android', $app_version, '');
			}

			// Issue token
			$tokenInfo	= $auth->issueToken((int) $user->id, $device_uuid, 0);
			if (!$tokenInfo) {
				throw new RestException(500, 'Failed to issue token: '.$auth->error);
			}

			return array(
				'token'			=> $tokenInfo['raw_token'],
				'expires_at'	=> dol_print_date($tokenInfo['expires_at'], 'dayhourrfc'),
				'user'			=> infrasscanfield_user_to_public($user),
				'permissions'	=> infrasscanfield_user_permissions($user),
				'settings'		=> $this->_clientSettings(),
				'license'		=> array(
					'valid'			=> (bool) $license['valid'],
					'mode'			=> $license['mode'],
					'expires_at'	=> $license['expires_at'],
					'max_users'		=> (int) $license['max_users'],
					'current_users'	=> (int) $license['current_users'],
				),
			);
		}

		// ─── PROTECTED : require X-IFS-Token ─────────────────────────────────

		/**
		* Get the current authenticated user.
		*
		* @return	array		{ user, permissions, settings, instance }
		*
		* @throws	RestException	401 Missing or invalid X-IFS-Token
		*
		* @url GET /auth/me
		**/
		public function authMe()
		{
			global $mysoc;

			$user	= $this->_authenticate();

			$instance	= array(
				'name'			=> isset($mysoc->name) ? $mysoc->name : '',
				'country_code'	=> isset($mysoc->country_code) ? $mysoc->country_code : '',
				'currency'		=> isset($mysoc->currency_code) ? $mysoc->currency_code : (isset($GLOBALS['conf']->currency) ? $GLOBALS['conf']->currency : ''),
				'dol_version'	=> defined('DOL_VERSION') ? DOL_VERSION : '',
				'module_version'	=> getDolGlobalString('INFRASSCANFIELD_MAIN_VERSION', '1.0.0'),
				'entity'		=> isset($GLOBALS['conf']->entity) ? (int) $GLOBALS['conf']->entity : 1,
			);

			return array(
				'user'			=> infrasscanfield_user_to_public($user),
				'permissions'	=> infrasscanfield_user_permissions($user),
				'settings'		=> $this->_clientSettings(),
				'instance'		=> $instance,
			);
		}

		/**
		* Refresh the X-IFS-Token : issue a new token for the same user/device, then revoke the old one.
		* Call this from the mobile when the token is close to expiry (eg < 24h remaining).
		*
		* @return	array		{ token, expires_at }
		* @throws	RestException	401 Missing / invalid / expired token
		*
		* @url POST /auth/refresh
		**/
		public function authRefresh()
		{
			$user	= $this->_authenticate();

			$auth	= new InfraSScanFieldAuth($this->db);
			$rawOld	= $this->_getXIfsToken();
			// Re-fetch the old token row to get its device_uuid + rowid
			if ($auth->fetchByRawToken($rawOld) <= 0) {
				throw new RestException(401, 'Cannot fetch current token row');
			}
			$oldRowId	= $auth->rowid;
			$device_uuid	= $auth->device_uuid;

			$tokenInfo	= $auth->issueToken((int) $user->id, $device_uuid, 0);
			if (!$tokenInfo) {
				throw new RestException(500, 'Failed to issue refreshed token: '.$auth->error);
			}

			// Revoke the old token (best-effort ; fresh token already issued)
			$auth->revoke($oldRowId, 'refresh');

			return array(
				'token'			=> $tokenInfo['raw_token'],
				'expires_at'	=> dol_print_date($tokenInfo['expires_at'], 'dayhourrfc'),
			);
		}

		/**
		* Logout : revoke the current X-IFS-Token server-side. The mobile should
		* drop the token from its local secure store right after calling this.
		*
		* @return	array		{ success }
		* @throws	RestException	401 Missing / invalid token
		*
		* @url POST /auth/logout
		**/
		public function authLogout()
		{
			$this->_authenticate();

			$auth	= new InfraSScanFieldAuth($this->db);
			$rawOld	= $this->_getXIfsToken();
			if ($auth->fetchByRawToken($rawOld) > 0) {
				$auth->revoke($auth->rowid, 'logout');
			}
			return array('success' => true);
		}

		/**
		* Dashboard aggregate (single round-trip for the mobile home screen).
		*
		* Returns counters and a small slice of recent objects to populate the dashboard
		* without forcing the mobile to chain multiple API calls.
		*
		* @return	array		{ interventions_today, interventions_pending_count,
		*						invoices_recent, proposals_to_sign, scan_recent_count,
		*						sync_queue_status }
		*
		* @throws	RestException	401 Missing or invalid X-IFS-Token
		*
		* @url GET /dashboard
		**/
		public function dashboard()
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			$today_start	= dol_mktime(0, 0, 0, (int) date('m'), (int) date('d'), (int) date('Y'));
			$today_end		= $today_start + 86400 - 1;

			// Interventions assigned today (and pending count overall)
			$interventionsToday			= array();
			$interventionsPendingCount	= 0;
			$resql	= $this->db->query($this->_sqlInterventionsAssigned((int) $user->id, '', $today_start, $today_end, '', 0, 10));
			if ($resql) {
				while ($row = $this->db->fetch_object($resql)) {
					$interventionsToday[]	= $this->_formatInterventionRow($row);
				}
				$this->db->free($resql);
			}
			$resql	= $this->db->query($this->_sqlInterventionsAssigned((int) $user->id, '0', 0, 0, '', 0, 0, true));
			if ($resql) {
				$row						= $this->db->fetch_object($resql);
				$interventionsPendingCount	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}

			// Recent invoices (last 30 days)
			$invoicesRecent	= array();
			$resql	= $this->db->query($this->_sqlInvoicesAccessible($user, 'customer', '', '', 0, 5));
			if ($resql) {
				while ($row = $this->db->fetch_object($resql)) {
					$invoicesRecent[]	= $this->_formatInvoiceRow($row);
				}
				$this->db->free($resql);
			}

			// Proposals waiting for signature (status = 1 validated)
			$proposalsToSign	= array();
			$sql	= 'SELECT p.rowid, p.ref, p.fk_soc, p.total_ttc, p.datep, p.fin_validite, p.fk_statut, s.nom AS soc_name';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'propal p';
			$sql	.= ' LEFT JOIN '.MAIN_DB_PREFIX.'societe s ON s.rowid = p.fk_soc';
			$sql	.= ' WHERE p.entity IN ('.getEntity('propal').')';
			$sql	.= ' AND p.fk_statut = 1';
			$sql	.= ' ORDER BY p.datep DESC';
			$sql	.= ' LIMIT 5';
			$resql	= $this->db->query($sql);
			if ($resql) {
				while ($row = $this->db->fetch_object($resql)) {
					$proposalsToSign[]	= array(
						'id'			=> (int) $row->rowid,
						'ref'			=> $row->ref,
						'fk_soc'		=> (int) $row->fk_soc,
						'soc_name'		=> $row->soc_name,
						'total_ttc'		=> (float) $row->total_ttc,
						'date'			=> $row->datep,
						'date_end'		=> $row->fin_validite,
						'status'		=> (int) $row->fk_statut,
					);
				}
				$this->db->free($resql);
			}

			// Recent scans by user (last 7 days)
			$scanlog			= new InfraSScanFieldScanLog($this->db);
			$scanRecentCount	= $scanlog->countRecentForUser((int) $user->id, 7);

			return array(
				'interventions_today'			=> $interventionsToday,
				'interventions_pending_count'	=> $interventionsPendingCount,
				'invoices_recent'				=> $invoicesRecent,
				'proposals_to_sign'				=> $proposalsToSign,
				'scan_recent_count'				=> $scanRecentCount,
				'sync_queue_status'				=> array('pending' => 0, 'failed' => 0),	// Phase 2 placeholder
			);
		}

		/**
		* List interventions assigned to the authenticated user (paginated).
		*
		* @param	string	$status		Filter by intervention status ('' = all, '0' = draft, '1' = validated, '2' = invoiced, '3' = done)
		* @param	string	$from		Start date filter (YYYY-MM-DD)
		* @param	string	$to			End date filter (YYYY-MM-DD)
		* @param	string	$q			Free-text search (matches ref, description, soc_name)
		* @param	int		$page		Page index (0-based)
		* @param	int		$limit		Page size (1..100, default 20)
		* @return	array				{ items, total, page, limit }
		*
		* @throws	RestException	401 Missing or invalid X-IFS-Token
		* @throws	RestException	403 User has no InfraSScanFieldUse permission
		*
		* @url GET /interventions/assigned
		**/
		public function interventionsAssigned($status = '', $from = '', $to = '', $q = '', $page = 0, $limit = 20)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			$page	= max(0, (int) $page);
			$limit	= max(1, min(100, (int) $limit));

			$fromTs	= !empty($from) ? strtotime($from.' 00:00:00') : 0;
			$toTs	= !empty($to) ? strtotime($to.' 23:59:59') : 0;
			if (($from !== '' && $fromTs <= 0) || ($to !== '' && $toTs <= 0)) {
				throw new RestException(400, 'Invalid date format (expected YYYY-MM-DD)');
			}

			$items	= array();
			$resql	= $this->db->query($this->_sqlInterventionsAssigned((int) $user->id, $status, $fromTs, $toTs, $q, $page * $limit, $limit));
			if (!$resql) {
				throw new RestException(500, 'SQL error: '.$this->db->lasterror());
			}
			while ($row = $this->db->fetch_object($resql)) {
				$items[]	= $this->_formatInterventionRow($row);
			}
			$this->db->free($resql);

			// Total count
			$total	= 0;
			$resql	= $this->db->query($this->_sqlInterventionsAssigned((int) $user->id, $status, $fromTs, $toTs, $q, 0, 0, true));
			if ($resql) {
				$row	= $this->db->fetch_object($resql);
				$total	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}

			return array(
				'items'	=> $items,
				'total'	=> $total,
				'page'	=> $page,
				'limit'	=> $limit,
			);
		}

		/**
		* List invoices accessible to the authenticated user (paginated).
		*
		* For external users (linked to a thirdparty), the list is filtered to their own
		* thirdparty's invoices. For internal users, all invoices in scope are returned.
		*
		* @param	string	$type		'customer' (default) — supplier invoices come in Phase 2
		* @param	string	$status		'' = all, '0' = draft, '1' = validated, '2' = paid, '3' = abandoned
		* @param	string	$q			Free-text search (matches ref, soc_name)
		* @param	int		$page		Page index (0-based)
		* @param	int		$limit		Page size (1..100, default 20)
		* @return	array				{ items, total, page, limit }
		*
		* @throws	RestException	400 Invalid type
		* @throws	RestException	401 Missing or invalid X-IFS-Token
		* @throws	RestException	403 User has no InfraSScanFieldUse permission
		*
		* @url GET /invoices/accessible
		**/
		public function invoicesAccessible($type = 'customer', $status = '', $q = '', $page = 0, $limit = 20)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			if ($type !== 'customer') {
				// Phase 2 will add 'supplier' (api_supplier_invoices)
				throw new RestException(400, 'Only "customer" invoices are supported in Phase 1');
			}

			$page	= max(0, (int) $page);
			$limit	= max(1, min(100, (int) $limit));

			$items	= array();
			$resql	= $this->db->query($this->_sqlInvoicesAccessible($user, $type, $status, $q, $page * $limit, $limit));
			if (!$resql) {
				throw new RestException(500, 'SQL error: '.$this->db->lasterror());
			}
			while ($row = $this->db->fetch_object($resql)) {
				$items[]	= $this->_formatInvoiceRow($row);
			}
			$this->db->free($resql);

			$total	= 0;
			$resql	= $this->db->query($this->_sqlInvoicesAccessible($user, $type, $status, $q, 0, 0, true));
			if ($resql) {
				$row	= $this->db->fetch_object($resql);
				$total	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}

			return array(
				'items'	=> $items,
				'total'	=> $total,
				'page'	=> $page,
				'limit'	=> $limit,
			);
		}

		/**
		* List proposals (devis) accessible to the authenticated user.
		* External users see only their thirdparty's proposals.
		*
		* @param	string	$status		'' = all, '0' = draft, '1' = validated, '2' = signed, '3' = not signed, '4' = billed
		* @param	string	$q			Free-text search (ref, soc_name)
		* @param	int		$page		Page index (0-based)
		* @param	int		$limit		Page size
		* @return	array				{ items, total, page, limit }
		*
		* @url GET /proposals/accessible
		**/
		public function proposalsAccessible($status = '', $q = '', $page = 0, $limit = 20)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			$page	= max(0, (int) $page);
			$limit	= max(1, min(100, (int) $limit));

			$items	= array();
			$resql	= $this->db->query($this->_sqlProposalsAccessible($user, $status, $q, $page * $limit, $limit));
			if (!$resql) throw new RestException(500, 'SQL error: '.$this->db->lasterror());
			while ($row = $this->db->fetch_object($resql)) {
				$items[]	= $this->_formatProposalRow($row);
			}
			$this->db->free($resql);

			$total	= 0;
			$resql	= $this->db->query($this->_sqlProposalsAccessible($user, $status, $q, 0, 0, true));
			if ($resql) {
				$row	= $this->db->fetch_object($resql);
				$total	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}
			return array('items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit);
		}

		/**
		* List projects assigned to the authenticated user (via element_contact source=internal).
		*
		* @param	string	$status		'' = all, '0' = draft, '1' = open, '2' = closed
		* @param	string	$q			Free-text search (ref, title, soc_name)
		* @param	int		$page		Page index
		* @param	int		$limit		Page size
		* @return	array				{ items, total, page, limit }
		*
		* @url GET /projects/assigned
		**/
		public function projectsAssigned($status = '', $q = '', $page = 0, $limit = 20)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			$page	= max(0, (int) $page);
			$limit	= max(1, min(100, (int) $limit));

			$items	= array();
			$resql	= $this->db->query($this->_sqlProjectsAssigned((int) $user->id, $status, $q, $page * $limit, $limit));
			if (!$resql) throw new RestException(500, 'SQL error: '.$this->db->lasterror());
			while ($row = $this->db->fetch_object($resql)) {
				$items[]	= $this->_formatProjectRow($row);
			}
			$this->db->free($resql);

			$total	= 0;
			$resql	= $this->db->query($this->_sqlProjectsAssigned((int) $user->id, $status, $q, 0, 0, true));
			if ($resql) {
				$row	= $this->db->fetch_object($resql);
				$total	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}
			return array('items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit);
		}

		/**
		* List contracts accessible to the authenticated user.
		* External users see only their thirdparty's contracts.
		*
		* @param	string	$status		'' = all (Dolibarr stores per-line statuses ; see lines for detail)
		* @param	string	$q			Free-text search (ref, soc_name)
		* @param	int		$page		Page index
		* @param	int		$limit		Page size
		* @return	array				{ items, total, page, limit }
		*
		* @url GET /contracts/accessible
		**/
		public function contractsAccessible($status = '', $q = '', $page = 0, $limit = 20)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			$page	= max(0, (int) $page);
			$limit	= max(1, min(100, (int) $limit));

			$items	= array();
			$resql	= $this->db->query($this->_sqlContractsAccessible($user, $status, $q, $page * $limit, $limit));
			if (!$resql) throw new RestException(500, 'SQL error: '.$this->db->lasterror());
			while ($row = $this->db->fetch_object($resql)) {
				$items[]	= $this->_formatContractRow($row);
			}
			$this->db->free($resql);

			$total	= 0;
			$resql	= $this->db->query($this->_sqlContractsAccessible($user, $status, $q, 0, 0, true));
			if ($resql) {
				$row	= $this->db->fetch_object($resql);
				$total	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}
			return array('items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit);
		}

		/**
		* Search third parties (clients/suppliers) by name, code, email or phone.
		*
		* @param	string	$q			Search query (min 2 chars)
		* @param	string	$type		'' = all, 'customer', 'supplier'
		* @param	int		$page		Page index
		* @param	int		$limit		Page size
		* @return	array				{ items, total, page, limit }
		*
		* @url GET /thirdparties/search
		**/
		public function thirdpartiesSearch($q = '', $type = '', $page = 0, $limit = 20)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			$q		= trim((string) $q);
			if (dol_strlen($q) < 2) {
				throw new RestException(400, 'Search query must be at least 2 characters');
			}

			$page	= max(0, (int) $page);
			$limit	= max(1, min(100, (int) $limit));

			$items	= array();
			$resql	= $this->db->query($this->_sqlThirdpartiesSearch($user, $q, $type, $page * $limit, $limit));
			if (!$resql) throw new RestException(500, 'SQL error: '.$this->db->lasterror());
			while ($row = $this->db->fetch_object($resql)) {
				$items[]	= $this->_formatThirdpartyRow($row);
			}
			$this->db->free($resql);

			$total	= 0;
			$resql	= $this->db->query($this->_sqlThirdpartiesSearch($user, $q, $type, 0, 0, true));
			if ($resql) {
				$row	= $this->db->fetch_object($resql);
				$total	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}
			return array('items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit);
		}

		/**
		* List customer orders accessible to the authenticated user.
		* External users (linked to a thirdparty via user.socid) only see their own
		* thirdparty's orders. Internal users see all orders in scope.
		*
		* @param	string	$status		'' = all, '0' = draft, '1' = validated, '2' = shipped, '3' = closed
		* @param	string	$q			Free-text search (matches ref, soc_name)
		* @param	int		$page		Page index (0-based)
		* @param	int		$limit		Page size (1..100, default 20)
		* @return	array				{ items, total, page, limit }
		*
		* @throws	RestException	401 Missing or invalid X-IFS-Token
		* @throws	RestException	403 User has no InfraSScanFieldUse permission
		*
		* @url GET /commandes/accessible
		**/
		public function commandesAccessible($status = '', $q = '', $page = 0, $limit = 20)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			$page	= max(0, (int) $page);
			$limit	= max(1, min(100, (int) $limit));

			$items	= array();
			$resql	= $this->db->query($this->_sqlCommandesAccessible($user, $status, $q, $page * $limit, $limit));
			if (!$resql) {
				throw new RestException(500, 'SQL error: '.$this->db->lasterror());
			}
			while ($row = $this->db->fetch_object($resql)) {
				$items[]	= array(
					'id'		=> (int) $row->rowid,
					'ref'		=> $row->ref,
					'fk_soc'	=> (int) $row->fk_soc,
					'soc_name'	=> $row->soc_name,
					'date'		=> $row->date_commande,
					'total_ttc'	=> (float) $row->total_ttc,
					'status'	=> (int) $row->fk_statut,
				);
			}
			$this->db->free($resql);

			$total	= 0;
			$resql	= $this->db->query($this->_sqlCommandesAccessible($user, $status, $q, 0, 0, true));
			if ($resql) {
				$row	= $this->db->fetch_object($resql);
				$total	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}
			return array('items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit);
		}

		/**
		* List expense reports accessible to the authenticated user.
		* By default returns the user's own reports (any status). Admins or users
		* with `expensereport->readall` see everyone's reports.
		*
		* @param	string	$status		'' = all, '0' = draft, '2' = validated, '5' = approved, '6' = paid, '99' = refused
		* @param	string	$q			Free-text search (matches ref)
		* @param	int		$page		Page index
		* @param	int		$limit		Page size
		* @return	array				{ items, total, page, limit }
		*
		* @url GET /expensereports/accessible
		**/
		public function expenseReportsAccessible($status = '', $q = '', $page = 0, $limit = 20)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			$page	= max(0, (int) $page);
			$limit	= max(1, min(100, (int) $limit));

			$items	= array();
			$resql	= $this->db->query($this->_sqlExpenseReportsAccessible($user, $status, $q, $page * $limit, $limit));
			if (!$resql) {
				throw new RestException(500, 'SQL error: '.$this->db->lasterror());
			}
			while ($row = $this->db->fetch_object($resql)) {
				$items[]	= array(
					'id'		=> (int) $row->rowid,
					'ref'		=> $row->ref,
					'fk_user'	=> (int) $row->fk_user_author,
					'date'		=> $row->date_debut,
					'date_end'	=> $row->date_fin,
					'total_ttc'	=> (float) $row->total_ttc,
					'status'	=> (int) $row->fk_statut,
				);
			}
			$this->db->free($resql);

			$total	= 0;
			$resql	= $this->db->query($this->_sqlExpenseReportsAccessible($user, $status, $q, 0, 0, true));
			if ($resql) {
				$row	= $this->db->fetch_object($resql);
				$total	= $row ? (int) $row->nb : 0;
				$this->db->free($resql);
			}
			return array('items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit);
		}

		/**
		* Upload a scanned document and attach it to a Dolibarr object.
		*
		* The mobile sends the file as a base64 string in the JSON body. The server :
		*   - validates inputs (modulepart whitelist, scan_type, geolocation, idempotency_key)
		*   - de-duplicates via idempotency_key (replays return the existing scan_log row)
		*   - loads the target object, checks user write rights via Dolibarr's permission system
		*   - computes the upload directory based on the object's ref
		*   - writes the file (file_put_contents on decoded binary)
		*   - inserts an audit row in llx_infrasscanfield_scan_log
		*
		* @param	string	$modulepart			One of facture|propal|ficheinter|projet|contrat|commande|expensereport
		* @param	int		$object_id			Dolibarr object id (0 allowed for expensereport to auto-create/attach to a daily draft)
		* @param	string	$filename			Suggested filename (will be sanitized + extension whitelisted)
		* @param	string	$filedata			File content, base64 encoded
		* @param	string	$scan_type			'document' (default) or 'equipment_photo'
		* @param	array	$geolocation		Optional { lat, lng, accuracy }
		* @param	string	$scanned_at			ISO8601 timestamp on the device when the scan was made (optional)
		* @param	string	$device_uuid		Device uuid (optional)
		* @param	string	$idempotency_key	Idempotency key (uuid; required)
		* @return	array						{ success, scan_log_id, file_path, file_url, idempotent }
		*
		* @throws	RestException	400 Validation error
		* @throws	RestException	401 Missing or invalid X-IFS-Token
		* @throws	RestException	403 User has no permission on the target object
		* @throws	RestException	404 Target object not found
		* @throws	RestException	413 File too large
		* @throws	RestException	500 Internal error
		*
		* @url POST /documents/upload
		**/
		public function documentsUpload($modulepart, $object_id, $filename, $filedata, $scan_type = 'document', $geolocation = null, $scanned_at = '', $device_uuid = '', $idempotency_key = '')
		{
			global $conf;

			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldScan');

			// Validate inputs
			if (!infrasscanfield_validate_modulepart($modulepart)) {
				throw new RestException(400, 'Invalid modulepart (allowed: '.INFRASSCANFIELD_ALLOWED_MODULEPARTS.')');
			}
			$object_id	= (int) $object_id;
			if ($object_id <= 0) {
				throw new RestException(400, 'Invalid object_id');
			}
			if (!infrasscanfield_validate_scan_type($scan_type)) {
				throw new RestException(400, 'Invalid scan_type (allowed: '.INFRASSCANFIELD_ALLOWED_SCAN_TYPES.')');
			}
			if (empty($idempotency_key) || !infrasscanfield_validate_uuid($idempotency_key, 64)) {
				throw new RestException(400, 'Invalid or missing idempotency_key');
			}
			if (!infrasscanfield_validate_geolocation($geolocation)) {
				throw new RestException(400, 'Invalid geolocation');
			}
			$cleanFilename	= infrasscanfield_sanitize_upload_filename($filename);
			if ($cleanFilename === '') {
				throw new RestException(400, 'Invalid filename or unsupported extension (allowed: pdf,png,jpg,jpeg,webp,heic,heif)');
			}

			// Idempotency early check : if the same key was already processed, return its result
			$scanlog	= new InfraSScanFieldScanLog($this->db);
			if ($scanlog->fetchByIdempotency($idempotency_key) > 0) {
				return array(
					'success'		=> true,
					'idempotent'	=> true,
					'scan_log_id'	=> (int) $scanlog->rowid,
					'file_path'		=> $scanlog->filepath,
					'file_url'		=> $this->_buildDocumentUrl($scanlog->modulepart, $scanlog->filepath),
				);
			}

			// Decode base64 (filedata)
			if (empty($filedata) || !is_string($filedata)) {
				throw new RestException(400, 'Missing filedata');
			}
			// Strip data URL prefix if present (data:image/png;base64,XXXX)
			if (preg_match('#^data:[^;]+;base64,(.+)$#', $filedata, $m)) {
				$filedata	= $m[1];
			}
			$binary	= base64_decode($filedata, true);
			if ($binary === false || $binary === '') {
				throw new RestException(400, 'filedata is not valid base64');
			}
			$size		= strlen($binary);
			$maxBytes	= getDolGlobalInt('INFRASSCANFIELD_MAX_UPLOAD_SIZE_MB', 20) * 1024 * 1024;
			if ($size > $maxBytes) {
				throw new RestException(413, 'File too large ('.round($size / 1024 / 1024, 2).' MB > '.($maxBytes / 1024 / 1024).' MB)');
			}

			// Load the target object and verify write permission
			$objectInfo	= $this->_loadTargetObject($modulepart, $object_id, $user, true);
			$object		= $objectInfo['object'];
			$ref		= $objectInfo['ref'];
			$uploadDir	= $objectInfo['upload_dir'];

			// Ensure the directory exists
			require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
			if (!is_dir($uploadDir)) {
				if (dol_mkdir($uploadDir) < 0) {
					throw new RestException(500, 'Failed to create directory '.$uploadDir);
				}
			}

			// Build a unique file path : prefix with idempotency suffix to avoid clashes if user
			// uploads the same logical filename twice (different keys).
			$basename		= pathinfo($cleanFilename, PATHINFO_FILENAME);
			$extension		= pathinfo($cleanFilename, PATHINFO_EXTENSION);
			$shortIdem		= substr(preg_replace('/[^a-fA-F0-9]/', '', $idempotency_key), 0, 8);
			$finalFilename	= $basename.'_'.$shortIdem.($extension ? '.'.$extension : '');
			$finalPath		= $uploadDir.'/'.$finalFilename;

			$writeRes	= @file_put_contents($finalPath, $binary);
			if ($writeRes === false) {
				throw new RestException(500, 'Failed to write file to disk');
			}
			@chmod($finalPath, 0644);

			// Sniff MIME type (best-effort)
			$mimeType	= function_exists('mime_content_type') ? @mime_content_type($finalPath) : '';

			// Persist the audit row
			$relativePath	= $this->_relativeFilepath($objectInfo['dir_output'], $ref, $finalFilename);
			$scanLogData	= array(
				'fk_user'			=> (int) $user->id,
				'modulepart'		=> $modulepart,
				'object_id'			=> $object_id,
				'filename'			=> $finalFilename,
				'filepath'			=> $relativePath,
				'filesize'			=> $size,
				'mime_type'			=> $mimeType,
				'scan_type'			=> $scan_type,
				'geolocation'		=> $geolocation,
				'scanned_at'		=> $scanned_at,
				'device_uuid'		=> $device_uuid,
				'idempotency_key'	=> $idempotency_key,
			);
			$scanLogId	= $scanlog->create($scanLogData);
			if ($scanLogId <= 0) {
				// Rollback : remove the file we just wrote (the audit row creation failed)
				@unlink($finalPath);
				throw new RestException(500, 'Failed to record scan log: '.$scanlog->error);
			}

			// Touch the device's last_seen
			if (!empty($device_uuid)) {
				$device	= new InfraSScanFieldDevice($this->db);
				$device->touch((int) $user->id, $device_uuid);
			}

			return array(
				'success'		=> true,
				'idempotent'	=> false,
				'scan_log_id'	=> (int) $scanLogId,
				'file_path'		=> $scanLogData['filepath'],
				'file_url'		=> $this->_buildDocumentUrl($modulepart, $scanLogData['filepath']),
			);
		}

		/**
		* Unified detail endpoint for any supported Dolibarr object.
		* Returns header / lines / documents / scan_logs in one round-trip so the mobile
		* detail screen can render every tab without chaining requests.
		*
		* @param	string	$modulepart		facture|propal|ficheinter|projet|contrat
		* @param	int		$id				Object id
		* @return	array					{ type, id, ref, header, lines, documents, scan_logs }
		*
		* @throws	RestException	400 / 401 / 403 / 404
		*
		* @url GET /object/{modulepart}/{id}
		**/
		public function objectDetail($modulepart, $id)
		{
			$user	= $this->_authenticate();
			$this->_requirePermission($user, 'InfraSScanFieldUse');

			if (!infrasscanfield_validate_modulepart($modulepart)) {
				throw new RestException(400, 'Invalid modulepart');
			}
			$id	= (int) $id;
			if ($id <= 0) throw new RestException(400, 'Invalid id');

			// Reuse Phase 1 loader (read-only here)
			$objectInfo	= $this->_loadTargetObject($modulepart, $id, $user, false);
			$object		= $objectInfo['object'];
			$ref		= $objectInfo['ref'];

			// 1. Header — modulepart-specific shape, condensed for mobile
			$header		= $this->_buildObjectHeader($modulepart, $object);

			// 2. Lines — for billing-like modules (facture/propal/contrat) only
			$lines		= $this->_buildObjectLines($modulepart, $object);

			// 3. Documents on disk in the object's upload dir
			$documents	= $this->_listObjectDocuments($modulepart, $objectInfo['upload_dir']);

			// 4. Our scan_log entries for this object (audit trail)
			$scanlog		= new InfraSScanFieldScanLog($this->db);
			$scanLogs	= $scanlog->listForObject($modulepart, $id, 50);

			return array(
				'type'			=> $modulepart,
				'id'			=> $id,
				'ref'			=> $ref,
				'header'		=> $header,
				'lines'			=> $lines,
				'documents'		=> $documents,
				'scan_logs'		=> $scanLogs,
			);
		}

		// ─── PRIVATE HELPERS ─────────────────────────────────────────────────

		/**
		* Throw a structured RestException whose body Restler will render as JSON :
		*   { "error": "INVALID_MODULEPART", "message": "Human readable message", "code": 400 }
		* The mobile client decodes this body to surface the message to the user.
		*
		* @param	int		$status		HTTP status code (4xx or 5xx)
		* @param	string	$code		Stable machine code (e.g. "INVALID_MODULEPART")
		* @param	string	$message	Human-readable French message
		* @return	void
		* @throws	RestException
		**/
		private function _restError($status, $code, $message)
		{
			// Restler's RestException constructor accepts a 3rd argument $details
			// which is rendered as JSON in the response body alongside the standard error envelope.
			throw new RestException($status, $message, array('error' => $code, 'message' => $message, 'code' => $status));
		}

		/**
		* Read the X-IFS-Token from the HTTP headers (case-insensitive).
		*
		* @return	string	Token value or empty string if not present.
		**/
		private function _getXIfsToken()
		{
			$token	= '';
			if (!empty($_SERVER['HTTP_X_IFS_TOKEN'])) {
				$token	= $_SERVER['HTTP_X_IFS_TOKEN'];
			} elseif (function_exists('getallheaders')) {
				$headers	= getallheaders();
				foreach ($headers as $k => $v) {
					if (strcasecmp($k, 'X-IFS-Token') === 0) {
						$token	= $v;
						break;
					}
				}
			}
			return trim((string) $token);
		}

		/**
		* Resolve the User from the X-IFS-Token, populate global state for downstream
		* permission checks, and return the User object.
		*
		* @return	User
		* @throws	RestException 401
		**/
		private function _authenticate()
		{
			global $user, $conf;

			$token	= $this->_getXIfsToken();
			if (empty($token)) {
				throw new RestException(401, 'Missing X-IFS-Token header');
			}
			$resolved	= infrasscanfield_resolve_user_from_token($this->db, $token);
			if (!$resolved) {
				sleep(1);	// Anti brute-force
				throw new RestException(401, 'Invalid or expired X-IFS-Token');
			}

			// Populate global $user so Dolibarr's permission system works for downstream calls.
			$user					= $resolved;
			DolibarrApiAccess::$user	= $resolved;
			$this->authUser			= $resolved;

			// Make sure $conf->entity matches the user's entity (multicompany consistency)
			if (isset($resolved->entity) && (int) $resolved->entity > 0 && empty(getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE'))) {
				$conf->entity	= (int) $resolved->entity;
			}

			return $resolved;
		}

		/**
		* Throw 403 if the loaded user does not have the requested permission.
		*
		* @param	User	$user			Authenticated user
		* @param	string	$permission		Permission key (eg 'InfraSScanFieldScan')
		* @return	void
		* @throws	RestException 403
		**/
		private function _requirePermission($user, $permission)
		{
			if (empty($user->hasRight('infrasscanfield', $permission))) {
				throw new RestException(403, 'User does not have permission '.$permission);
			}
		}

		/**
		* Public client settings (DPI, compression, max upload size, token lifetime).
		* Returned at /auth/login and /auth/me so the mobile can adapt its scanner config.
		*
		* @return	array
		**/
		private function _clientSettings()
		{
			return array(
				'token_lifetime_days'	=> getDolGlobalInt('INFRASSCANFIELD_TOKEN_LIFETIME_DAYS', 30),
				'max_upload_size_mb'	=> getDolGlobalInt('INFRASSCANFIELD_MAX_UPLOAD_SIZE_MB', 20),
				'default_scan_dpi'		=> getDolGlobalInt('INFRASSCANFIELD_DEFAULT_SCAN_DPI', 200),
				'pdf_compression'		=> getDolGlobalString('INFRASSCANFIELD_PDF_COMPRESSION', 'medium'),
			);
		}

		/**
		* Build the SQL query for /interventions/assigned (and the dashboard's "today" slice).
		* If $countOnly is true, returns a SELECT COUNT(*) variant instead of a row-listing one.
		*
		* @param	int		$user_id	Authenticated user id
		* @param	string	$status		Filter on fk_statut (empty = no filter)
		* @param	int		$fromTs		>0 = filter date_valid >= fromTs
		* @param	int		$toTs		>0 = filter date_valid <= toTs
		* @param	int		$offset		Pagination offset (rows skipped)
		* @param	int		$limit		Pagination size (0 = no limit)
		* @param	bool	$countOnly	Return count(*) instead of full rows
		* @return	string				SQL query
		**/
		private function _sqlInterventionsAssigned($user_id, $status, $fromTs, $toTs, $q, $offset, $limit, $countOnly = false)
		{
			$select	= $countOnly
				? 'SELECT COUNT(DISTINCT f.rowid) AS nb'
				: 'SELECT DISTINCT f.rowid, f.ref, f.fk_soc, f.datec, f.date_valid, f.duree, f.description, f.fk_statut, s.nom AS soc_name';

			$sql	= $select;
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'fichinter f';
			$sql	.= ' LEFT JOIN '.MAIN_DB_PREFIX.'societe s ON s.rowid = f.fk_soc';
			// Assignment via Dolibarr's element_contact + c_type_contact for fichinter / internal user
			$sql	.= ' INNER JOIN '.MAIN_DB_PREFIX.'element_contact ec ON ec.element_id = f.rowid AND ec.fk_socpeople = '.((int) $user_id);
			$sql	.= ' INNER JOIN '.MAIN_DB_PREFIX.'c_type_contact ctc ON ctc.rowid = ec.fk_c_type_contact AND ctc.element = "fichinter" AND ctc.source = "internal"';
			$sql	.= ' WHERE f.entity IN ('.getEntity('fichinter').')';
			if ($status !== '') {
				$sql	.= ' AND f.fk_statut = '.((int) $status);
			}
			if ($fromTs > 0) {
				$sql	.= ' AND (f.date_valid >= "'.$this->db->idate($fromTs).'" OR f.datec >= "'.$this->db->idate($fromTs).'")';
			}
			if ($toTs > 0) {
				$sql	.= ' AND (f.date_valid <= "'.$this->db->idate($toTs).'" OR f.datec <= "'.$this->db->idate($toTs).'")';
			}
			if (!empty($q)) {
				$qLike	= '%'.$this->db->escapeforlike(trim((string) $q)).'%';
				$sql	.= ' AND (f.ref LIKE "'.$qLike.'" OR f.description LIKE "'.$qLike.'" OR s.nom LIKE "'.$qLike.'")';
			}
			if (!$countOnly) {
				$sql	.= ' ORDER BY COALESCE(f.date_valid, f.datec) DESC';
				if ($limit > 0) {
					$sql	.= ' LIMIT '.((int) $offset).', '.((int) $limit);
				}
			}
			return $sql;
		}

		/**
		* Format an intervention row from llx_fichinter into a stable mobile payload.
		*
		* @param	stdClass	$row	Database row
		* @return	array
		**/
		private function _formatInterventionRow($row)
		{
			return array(
				'id'			=> (int) $row->rowid,
				'ref'			=> $row->ref,
				'fk_soc'		=> (int) $row->fk_soc,
				'soc_name'		=> isset($row->soc_name) ? $row->soc_name : '',
				'date_creation'	=> $row->datec,
				'date_valid'	=> $row->date_valid,
				'duration'		=> isset($row->duree) ? (int) $row->duree : 0,
				'description'	=> isset($row->description) ? dol_string_nohtmltag($row->description, 0) : '',
				'status'		=> (int) $row->fk_statut,
			);
		}

		/**
		* Build the SQL query for /invoices/accessible.
		*
		* @param	User	$user		Authenticated user
		* @param	string	$type		'customer' (only one supported in Phase 1)
		* @param	string	$status		Filter on fk_statut
		* @param	int		$offset		Pagination offset
		* @param	int		$limit		Pagination size
		* @param	bool	$countOnly	Return count(*) instead of rows
		* @return	string				SQL query
		**/
		private function _sqlInvoicesAccessible($user, $type, $status, $q, $offset, $limit, $countOnly = false)
		{
			$select	= $countOnly
				? 'SELECT COUNT(DISTINCT f.rowid) AS nb'
				: 'SELECT DISTINCT f.rowid, f.ref, f.fk_soc, f.datef, f.date_valid, f.total_ttc, f.fk_statut, f.paye, s.nom AS soc_name';

			$sql	= $select;
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'facture f';
			$sql	.= ' LEFT JOIN '.MAIN_DB_PREFIX.'societe s ON s.rowid = f.fk_soc';
			$sql	.= ' WHERE f.entity IN ('.getEntity('facture').')';

			// External user (e.g. portal) : limit to their own thirdparty's invoices
			if (!empty($user->socid)) {
				$sql	.= ' AND f.fk_soc = '.((int) $user->socid);
			}
			if ($status !== '') {
				$sql	.= ' AND f.fk_statut = '.((int) $status);
			}
			if (!empty($q)) {
				$qLike	= '%'.$this->db->escapeforlike(trim((string) $q)).'%';
				$sql	.= ' AND (f.ref LIKE "'.$qLike.'" OR s.nom LIKE "'.$qLike.'")';
			}
			if (!$countOnly) {
				$sql	.= ' ORDER BY f.datef DESC, f.rowid DESC';
				if ($limit > 0) {
					$sql	.= ' LIMIT '.((int) $offset).', '.((int) $limit);
				}
			}
			return $sql;
		}

		/**
		* Build SQL for /proposals/accessible.
		**/
		private function _sqlProposalsAccessible($user, $status, $q, $offset, $limit, $countOnly = false)
		{
			$select	= $countOnly
				? 'SELECT COUNT(DISTINCT p.rowid) AS nb'
				: 'SELECT DISTINCT p.rowid, p.ref, p.fk_soc, p.datep, p.fin_validite, p.total_ttc, p.fk_statut, s.nom AS soc_name';

			$sql	= $select;
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'propal p';
			$sql	.= ' LEFT JOIN '.MAIN_DB_PREFIX.'societe s ON s.rowid = p.fk_soc';
			$sql	.= ' WHERE p.entity IN ('.getEntity('propal').')';
			if (!empty($user->socid)) $sql	.= ' AND p.fk_soc = '.((int) $user->socid);
			if ($status !== '') $sql	.= ' AND p.fk_statut = '.((int) $status);
			if (!empty($q)) {
				$qLike	= '%'.$this->db->escapeforlike(trim((string) $q)).'%';
				$sql	.= ' AND (p.ref LIKE "'.$qLike.'" OR s.nom LIKE "'.$qLike.'")';
			}
			if (!$countOnly) {
				$sql	.= ' ORDER BY p.datep DESC, p.rowid DESC';
				if ($limit > 0) $sql	.= ' LIMIT '.((int) $offset).', '.((int) $limit);
			}
			return $sql;
		}

		private function _formatProposalRow($row)
		{
			return array(
				'id'			=> (int) $row->rowid,
				'ref'			=> $row->ref,
				'fk_soc'		=> (int) $row->fk_soc,
				'soc_name'		=> isset($row->soc_name) ? $row->soc_name : '',
				'date'			=> $row->datep,
				'date_end'		=> isset($row->fin_validite) ? $row->fin_validite : null,
				'total_ttc'		=> (float) $row->total_ttc,
				'status'		=> (int) $row->fk_statut,
			);
		}

		/**
		* Build SQL for /projects/assigned. Internal-contact based, like fichinter.
		**/
		private function _sqlProjectsAssigned($user_id, $status, $q, $offset, $limit, $countOnly = false)
		{
			$select	= $countOnly
				? 'SELECT COUNT(DISTINCT p.rowid) AS nb'
				: 'SELECT DISTINCT p.rowid, p.ref, p.title, p.fk_soc, p.dateo AS date_start, p.datee AS date_end, p.fk_statut, p.opp_amount, s.nom AS soc_name';

			$sql	= $select;
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'projet p';
			$sql	.= ' LEFT JOIN '.MAIN_DB_PREFIX.'societe s ON s.rowid = p.fk_soc';
			$sql	.= ' INNER JOIN '.MAIN_DB_PREFIX.'element_contact ec ON ec.element_id = p.rowid AND ec.fk_socpeople = '.((int) $user_id);
			$sql	.= ' INNER JOIN '.MAIN_DB_PREFIX.'c_type_contact ctc ON ctc.rowid = ec.fk_c_type_contact AND ctc.element = "project" AND ctc.source = "internal"';
			$sql	.= ' WHERE p.entity IN ('.getEntity('projet').')';
			if ($status !== '') $sql	.= ' AND p.fk_statut = '.((int) $status);
			if (!empty($q)) {
				$qLike	= '%'.$this->db->escapeforlike(trim((string) $q)).'%';
				$sql	.= ' AND (p.ref LIKE "'.$qLike.'" OR p.title LIKE "'.$qLike.'" OR s.nom LIKE "'.$qLike.'")';
			}
			if (!$countOnly) {
				$sql	.= ' ORDER BY p.dateo DESC, p.rowid DESC';
				if ($limit > 0) $sql	.= ' LIMIT '.((int) $offset).', '.((int) $limit);
			}
			return $sql;
		}

		private function _formatProjectRow($row)
		{
			return array(
				'id'			=> (int) $row->rowid,
				'ref'			=> $row->ref,
				'title'			=> isset($row->title) ? $row->title : '',
				'fk_soc'		=> (int) $row->fk_soc,
				'soc_name'		=> isset($row->soc_name) ? $row->soc_name : '',
				'date_start'	=> isset($row->date_start) ? $row->date_start : null,
				'date_end'		=> isset($row->date_end) ? $row->date_end : null,
				'opp_amount'	=> isset($row->opp_amount) ? (float) $row->opp_amount : 0,
				'status'		=> (int) $row->fk_statut,
			);
		}

		/**
		* Build SQL for /contracts/accessible.
		**/
		private function _sqlContractsAccessible($user, $status, $q, $offset, $limit, $countOnly = false)
		{
			$select	= $countOnly
				? 'SELECT COUNT(DISTINCT c.rowid) AS nb'
				: 'SELECT DISTINCT c.rowid, c.ref, c.ref_customer, c.fk_soc, c.date_contrat, c.statut, s.nom AS soc_name';

			$sql	= $select;
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'contrat c';
			$sql	.= ' LEFT JOIN '.MAIN_DB_PREFIX.'societe s ON s.rowid = c.fk_soc';
			$sql	.= ' WHERE c.entity IN ('.getEntity('contrat').')';
			if (!empty($user->socid)) $sql	.= ' AND c.fk_soc = '.((int) $user->socid);
			if ($status !== '') $sql	.= ' AND c.statut = '.((int) $status);
			if (!empty($q)) {
				$qLike	= '%'.$this->db->escapeforlike(trim((string) $q)).'%';
				$sql	.= ' AND (c.ref LIKE "'.$qLike.'" OR c.ref_customer LIKE "'.$qLike.'" OR s.nom LIKE "'.$qLike.'")';
			}
			if (!$countOnly) {
				$sql	.= ' ORDER BY c.date_contrat DESC, c.rowid DESC';
				if ($limit > 0) $sql	.= ' LIMIT '.((int) $offset).', '.((int) $limit);
			}
			return $sql;
		}

		private function _formatContractRow($row)
		{
			return array(
				'id'			=> (int) $row->rowid,
				'ref'			=> $row->ref,
				'ref_customer'	=> isset($row->ref_customer) ? $row->ref_customer : '',
				'fk_soc'		=> (int) $row->fk_soc,
				'soc_name'		=> isset($row->soc_name) ? $row->soc_name : '',
				'date'			=> $row->date_contrat,
				'status'		=> (int) $row->statut,
			);
		}

		/**
		* Build SQL for /commandes/accessible.
		**/
		private function _sqlCommandesAccessible($user, $status, $q, $offset, $limit, $countOnly = false)
		{
			$select	= $countOnly
				? 'SELECT COUNT(DISTINCT c.rowid) AS nb'
				: 'SELECT DISTINCT c.rowid, c.ref, c.fk_soc, c.date_commande, c.total_ttc, c.fk_statut, s.nom AS soc_name';

			$sql	= $select;
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'commande c';
			$sql	.= ' LEFT JOIN '.MAIN_DB_PREFIX.'societe s ON s.rowid = c.fk_soc';
			$sql	.= ' WHERE c.entity IN ('.getEntity('commande').')';
			if (!empty($user->socid)) {
				$sql	.= ' AND c.fk_soc = '.((int) $user->socid);
			}
			if ($status !== '') {
				$sql	.= ' AND c.fk_statut = '.((int) $status);
			}
			if (!empty($q)) {
				$qLike	= '%'.$this->db->escapeforlike(trim((string) $q)).'%';
				$sql	.= ' AND (c.ref LIKE "'.$qLike.'" OR s.nom LIKE "'.$qLike.'")';
			}
			if (!$countOnly) {
				$sql	.= ' ORDER BY c.date_commande DESC, c.rowid DESC';
				if ($limit > 0) {
					$sql	.= ' LIMIT '.((int) $offset).', '.((int) $limit);
				}
			}
			return $sql;
		}

		/**
		* Build SQL for /expensereports/accessible.
		* Internal user (no socid) sees own reports by default ; users with
		* expensereport->readall see everyone.
		**/
		private function _sqlExpenseReportsAccessible($user, $status, $q, $offset, $limit, $countOnly = false)
		{
			$select	= $countOnly
				? 'SELECT COUNT(DISTINCT e.rowid) AS nb'
				: 'SELECT DISTINCT e.rowid, e.ref, e.fk_user_author, e.date_debut, e.date_fin, e.total_ttc, e.fk_statut';

			$sql	= $select;
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'expensereport e';
			$sql	.= ' WHERE e.entity IN ('.getEntity('expensereport').')';

			$canReadAll	= !empty($user->hasRight('expensereport', 'readall'));
			if (!$canReadAll) {
				$sql	.= ' AND e.fk_user_author = '.((int) $user->id);
			}
			if ($status !== '') {
				$sql	.= ' AND e.fk_statut = '.((int) $status);
			}
			if (!empty($q)) {
				$qLike	= '%'.$this->db->escapeforlike(trim((string) $q)).'%';
				$sql	.= ' AND e.ref LIKE "'.$qLike.'"';
			}
			if (!$countOnly) {
				$sql	.= ' ORDER BY e.date_debut DESC, e.rowid DESC';
				if ($limit > 0) {
					$sql	.= ' LIMIT '.((int) $offset).', '.((int) $limit);
				}
			}
			return $sql;
		}

		/**
		* Build SQL for /thirdparties/search.
		**/
		private function _sqlThirdpartiesSearch($user, $q, $type, $offset, $limit, $countOnly = false)
		{
			$select	= $countOnly
				? 'SELECT COUNT(DISTINCT s.rowid) AS nb'
				: 'SELECT DISTINCT s.rowid, s.nom AS name, s.code_client, s.code_fournisseur, s.client, s.fournisseur, s.email, s.phone, s.zip, s.town, c.code AS country_code';

			$sql	= $select;
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'societe s';
			$sql	.= ' LEFT JOIN '.MAIN_DB_PREFIX.'c_country c ON c.rowid = s.fk_pays';
			$sql	.= ' WHERE s.entity IN ('.getEntity('societe').')';

			// External user only sees their own thirdparty
			if (!empty($user->socid)) {
				$sql	.= ' AND s.rowid = '.((int) $user->socid);
			}
			if ($type === 'customer') $sql	.= ' AND s.client > 0';
			elseif ($type === 'supplier') $sql	.= ' AND s.fournisseur > 0';

			$qLike	= '%'.$this->db->escapeforlike(trim((string) $q)).'%';
			$sql	.= ' AND (s.nom LIKE "'.$qLike.'" OR s.code_client LIKE "'.$qLike.'" OR s.code_fournisseur LIKE "'.$qLike.'" OR s.email LIKE "'.$qLike.'" OR s.phone LIKE "'.$qLike.'")';

			if (!$countOnly) {
				$sql	.= ' ORDER BY s.nom ASC';
				if ($limit > 0) $sql	.= ' LIMIT '.((int) $offset).', '.((int) $limit);
			}
			return $sql;
		}

		private function _formatThirdpartyRow($row)
		{
			return array(
				'id'			=> (int) $row->rowid,
				'name'			=> isset($row->name) ? $row->name : '',
				'code_client'	=> isset($row->code_client) ? $row->code_client : '',
				'code_supplier'	=> isset($row->code_fournisseur) ? $row->code_fournisseur : '',
				'is_customer'	=> isset($row->client) ? (int) $row->client : 0,
				'is_supplier'	=> isset($row->fournisseur) ? (int) $row->fournisseur : 0,
				'email'			=> isset($row->email) ? $row->email : '',
				'phone'			=> isset($row->phone) ? $row->phone : '',
				'zip'			=> isset($row->zip) ? $row->zip : '',
				'town'			=> isset($row->town) ? $row->town : '',
				'country_code'	=> isset($row->country_code) ? $row->country_code : '',
			);
		}

		/**
		* Format an invoice row from llx_facture into a stable mobile payload.
		*
		* @param	stdClass	$row	Database row
		* @return	array
		**/
		private function _formatInvoiceRow($row)
		{
			return array(
				'id'			=> (int) $row->rowid,
				'ref'			=> $row->ref,
				'fk_soc'		=> (int) $row->fk_soc,
				'soc_name'		=> isset($row->soc_name) ? $row->soc_name : '',
				'date'			=> $row->datef,
				'date_valid'	=> isset($row->date_valid) ? $row->date_valid : null,
				'total_ttc'		=> (float) $row->total_ttc,
				'status'		=> (int) $row->fk_statut,
				'paid'			=> isset($row->paye) ? (int) $row->paye : 0,
			);
		}

		/**
		* Load the target Dolibarr object for an upload, verify user write permission, and
		* compute the upload directory + ref.
		*
		* @param	string	$modulepart		Whitelisted modulepart
		* @param	int		$object_id		Object id
		* @param	User	$user			Authenticated user
		* @param	bool	$requireWrite	If true, throw 403 unless user has write right on the target
		* @return	array					{ object, ref, upload_dir, dir_output }
		* @throws	RestException 404 / 403
		**/
		private function _loadTargetObject($modulepart, $object_id, $user, $requireWrite = true)
		{
			global $conf;

			$ref		= '';
			$dirOutput	= '';
			$object		= null;

			switch ($modulepart) {
				case 'facture':
					require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
					$object	= new Facture($this->db);
					$res	= $object->fetch($object_id);
					if ($res <= 0 || empty($object->id)) throw new RestException(404, 'Invoice not found');
					if ($requireWrite && empty($user->hasRight('facture', 'creer'))) throw new RestException(403, 'No write permission on invoices');
					$dirOutput	= isset($conf->facture->multidir_output[$object->entity]) ? $conf->facture->multidir_output[$object->entity] : $conf->facture->dir_output;
					break;

				case 'propal':
					require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
					$object	= new Propal($this->db);
					$res	= $object->fetch($object_id);
					if ($res <= 0 || empty($object->id)) throw new RestException(404, 'Proposal not found');
					if ($requireWrite && empty($user->hasRight('propal', 'creer'))) throw new RestException(403, 'No write permission on proposals');
					$dirOutput	= isset($conf->propal->multidir_output[$object->entity]) ? $conf->propal->multidir_output[$object->entity] : $conf->propal->dir_output;
					break;

				case 'ficheinter':
					require_once DOL_DOCUMENT_ROOT.'/fichinter/class/fichinter.class.php';
					$object	= new Fichinter($this->db);
					$res	= $object->fetch($object_id);
					if ($res <= 0 || empty($object->id)) throw new RestException(404, 'Intervention not found');
					if ($requireWrite && empty($user->hasRight('ficheinter', 'creer'))) throw new RestException(403, 'No write permission on interventions');
					$dirOutput	= isset($conf->ficheinter->multidir_output[$object->entity]) ? $conf->ficheinter->multidir_output[$object->entity] : $conf->ficheinter->dir_output;
					break;

				case 'projet':
					require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
					$object	= new Project($this->db);
					$res	= $object->fetch($object_id);
					if ($res <= 0 || empty($object->id)) throw new RestException(404, 'Project not found');
					if ($requireWrite && empty($user->hasRight('projet', 'creer'))) throw new RestException(403, 'No write permission on projects');
					$dirOutput	= isset($conf->projet->multidir_output[$object->entity]) ? $conf->projet->multidir_output[$object->entity] : $conf->projet->dir_output;
					break;

				case 'contrat':
					require_once DOL_DOCUMENT_ROOT.'/contrat/class/contrat.class.php';
					$object	= new Contrat($this->db);
					$res	= $object->fetch($object_id);
					if ($res <= 0 || empty($object->id)) throw new RestException(404, 'Contract not found');
					if ($requireWrite && empty($user->hasRight('contrat', 'creer'))) throw new RestException(403, 'No write permission on contracts');
					$dirOutput	= isset($conf->contrat->multidir_output[$object->entity]) ? $conf->contrat->multidir_output[$object->entity] : $conf->contrat->dir_output;
					break;

				default:
					throw new RestException(400, 'Unsupported modulepart: '.$modulepart);
			}

			$ref	= isset($object->ref) ? dol_sanitizeFileName($object->ref) : '';
			if (empty($ref)) {
				throw new RestException(500, 'Cannot determine object reference');
			}
			if (empty($dirOutput)) {
				throw new RestException(500, 'Cannot determine output directory for modulepart='.$modulepart);
			}
			$uploadDir	= rtrim($dirOutput, '/').'/'.$ref;

			return array(
				'object'		=> $object,
				'ref'			=> $ref,
				'upload_dir'	=> $uploadDir,
				'dir_output'	=> $dirOutput,
			);
		}

		/**
		* Compute a path relative to DOL_DATA_ROOT for storage in scan_log.filepath.
		* The first segment is the actual disk dirname (eg "propale", "facture", "ficheinter")
		* derived from the object's dir_output -- NOT the modulepart, which may differ for
		* historical reasons (e.g. modulepart=propal but dir is "propale").
		*
		* This relative path can be re-combined with DOL_DATA_ROOT to get the absolute path,
		* and is also the value fed to Dolibarr's documents.php?modulepart={modulepart}&file={ref}/{filename}
		* (where the modulepart param uses the API-level value, not the disk dirname).
		*
		* @param	string	$dirOutput		Absolute output directory of the modulepart (eg "/var/www/documents/propale")
		* @param	string	$ref			Sanitized object reference
		* @param	string	$filename		Sanitized filename
		* @return	string					Relative path (eg "propale/(PROV1)/scan_xxx.jpg")
		**/
		private function _relativeFilepath($dirOutput, $ref, $filename)
		{
			$dataRoot	= defined('DOL_DATA_ROOT') ? rtrim(constant('DOL_DATA_ROOT'), '/') : '';
			$dir		= rtrim((string) $dirOutput, '/');
			if ($dataRoot !== '' && strpos($dir, $dataRoot.'/') === 0) {
				$dir	= substr($dir, strlen($dataRoot) + 1);
			} else {
				// Fallback : take the basename only (single-level dir under DOL_DATA_ROOT)
				$dir	= basename($dir);
			}
			return $dir.'/'.$ref.'/'.$filename;
		}

		/**
		* Build a download URL for a stored document, going through Dolibarr's native
		* /api/index.php/documents/download endpoint (which the mobile can call with the
		* user's DOLAPIKEY... or — since we don't expose that — via a Phase 2 proxy).
		*
		* For Phase 1 we just return the relative path. The Phase 4 download endpoint
		* will produce a signed URL.
		*
		* @param	string	$modulepart		Modulepart
		* @param	string	$relativePath	Path returned by _relativeFilepath() (eg "propale/(PROV1)/scan_xxx.jpg")
		* @return	string					URL to documents.php with URL-encoded file param.
		*									The mobile uses it after appending its X-IFS-Token (which a Phase 2
		*									download proxy will accept). For now we return the same path the mobile
		*									can re-construct itself ; this provides forward-compat.
		**/
		private function _buildDocumentUrl($modulepart, $relativePath)
		{
			// Strip the first path segment (= the disk dirname, eg "propale") since it's not
			// what documents.php?file= expects. documents.php takes :
			//   modulepart : the API-level value (eg "propal")
			//   file       : the path relative to dir_output (eg "(PROV1)/scan_xxx.jpg")
			$rel	= $relativePath;
			$slashPos	= strpos($rel, '/');
			if ($slashPos !== false) {
				$rel	= substr($rel, $slashPos + 1);
			}
			// URL-encode the path segments (preserve "/" between them) so that parens, spaces,
			// accents survive the round-trip through the documents.php URL.
			$parts	= explode('/', $rel);
			foreach ($parts as $k => $p) {
				$parts[$k]	= rawurlencode($p);
			}
			$encoded	= implode('/', $parts);
			return '/document.php?modulepart='.rawurlencode($modulepart).'&file='.$encoded;
		}

		/**
		* Build a stable header payload for the detail endpoint, picking only the fields
		* the mobile actually displays. Avoids the verbose Dolibarr object dump.
		**/
		private function _buildObjectHeader($modulepart, $object)
		{
			global $db;

			$socName	= '';
			if (!empty($object->fk_soc)) {
				require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
				$soc		= new Societe($db);
				if ($soc->fetch((int) $object->fk_soc) > 0) {
					$socName	= $soc->name;
				}
			}

			$base	= array(
				'id'			=> isset($object->id) ? (int) $object->id : 0,
				'ref'			=> isset($object->ref) ? $object->ref : '',
				'fk_soc'		=> isset($object->fk_soc) ? (int) $object->fk_soc : 0,
				'soc_name'		=> $socName,
				'note_public'	=> isset($object->note_public) ? $object->note_public : '',
				'note_private'	=> isset($object->note_private) ? $object->note_private : '',
				'status'		=> isset($object->statut) ? (int) $object->statut : 0,
			);

			switch ($modulepart) {
				case 'facture':
					return array_merge($base, array(
						'date'			=> isset($object->date) ? $db->idate($object->date) : null,
						'date_lim_reglement'	=> isset($object->date_lim_reglement) ? $db->idate($object->date_lim_reglement) : null,
						'total_ht'		=> isset($object->total_ht) ? (float) $object->total_ht : 0,
						'total_tva'		=> isset($object->total_tva) ? (float) $object->total_tva : 0,
						'total_ttc'		=> isset($object->total_ttc) ? (float) $object->total_ttc : 0,
						'paid'			=> isset($object->paye) ? (int) $object->paye : 0,
					));
				case 'propal':
					return array_merge($base, array(
						'date'			=> isset($object->date) ? $db->idate($object->date) : (isset($object->datep) ? $db->idate($object->datep) : null),
						'fin_validite'	=> isset($object->fin_validite) ? $db->idate($object->fin_validite) : null,
						'total_ht'		=> isset($object->total_ht) ? (float) $object->total_ht : 0,
						'total_tva'		=> isset($object->total_tva) ? (float) $object->total_tva : 0,
						'total_ttc'		=> isset($object->total_ttc) ? (float) $object->total_ttc : 0,
					));
				case 'ficheinter':
					return array_merge($base, array(
						'date_creation'	=> isset($object->datec) ? $db->idate($object->datec) : null,
						'date_valid'	=> isset($object->date_valid) ? $db->idate($object->date_valid) : null,
						'duration'		=> isset($object->duree) ? (int) $object->duree : 0,
						'description'	=> isset($object->description) ? dol_string_nohtmltag($object->description, 0) : '',
					));
				case 'projet':
					return array_merge($base, array(
						'title'			=> isset($object->title) ? $object->title : '',
						'date_start'	=> isset($object->date_start) ? $db->idate($object->date_start) : (isset($object->dateo) ? $db->idate($object->dateo) : null),
						'date_end'		=> isset($object->date_end) ? $db->idate($object->date_end) : (isset($object->datee) ? $db->idate($object->datee) : null),
						'opp_amount'	=> isset($object->opp_amount) ? (float) $object->opp_amount : 0,
						'opp_status'	=> isset($object->opp_status) ? (int) $object->opp_status : 0,
						'description'	=> isset($object->description) ? dol_string_nohtmltag($object->description, 0) : '',
					));
				case 'contrat':
					return array_merge($base, array(
						'ref_customer'	=> isset($object->ref_customer) ? $object->ref_customer : '',
						'date'			=> isset($object->date_contrat) ? $db->idate($object->date_contrat) : null,
					));
				default:
					return $base;
			}
		}

		/**
		* Format the object's lines into a flat array suitable for mobile display.
		* Returns an empty array for modules that don't have business lines (eg ficheinter,
		* projet — though projet has tasks via a different relation, deferred Phase 2).
		**/
		private function _buildObjectLines($modulepart, $object)
		{
			global $db;

			if (!in_array($modulepart, array('facture', 'propal', 'contrat'), true)) {
				return array();
			}

			// Make sure lines are loaded (Dolibarr objects often need fetch_lines() explicitly)
			if (method_exists($object, 'fetch_lines') && empty($object->lines)) {
				$object->fetch_lines();
			}
			if (empty($object->lines)) return array();

			$out	= array();
			foreach ($object->lines as $line) {
				$out[]	= array(
					'id'			=> isset($line->id) ? (int) $line->id : (isset($line->rowid) ? (int) $line->rowid : 0),
					'fk_product'	=> isset($line->fk_product) ? (int) $line->fk_product : 0,
					'product_ref'	=> isset($line->product_ref) ? $line->product_ref : (isset($line->ref) ? $line->ref : ''),
					'product_label'	=> isset($line->product_label) ? $line->product_label : (isset($line->label) ? $line->label : ''),
					'description'	=> isset($line->desc) ? dol_string_nohtmltag($line->desc, 0) : (isset($line->description) ? dol_string_nohtmltag($line->description, 0) : ''),
					'qty'			=> isset($line->qty) ? (float) $line->qty : 0,
					'subprice'		=> isset($line->subprice) ? (float) $line->subprice : 0,
					'tva_tx'		=> isset($line->tva_tx) ? (float) $line->tva_tx : 0,
					'remise_percent'	=> isset($line->remise_percent) ? (float) $line->remise_percent : 0,
					'total_ht'		=> isset($line->total_ht) ? (float) $line->total_ht : 0,
					'total_tva'		=> isset($line->total_tva) ? (float) $line->total_tva : 0,
					'total_ttc'		=> isset($line->total_ttc) ? (float) $line->total_ttc : 0,
				);
			}
			return $out;
		}

		/**
		* List documents already attached on disk in the object's upload directory.
		* Uses Dolibarr's `dol_dir_list` so it picks every file regardless of how it was uploaded
		* (mobile, web UI, generated PDFs, etc.).
		**/
		private function _listObjectDocuments($modulepart, $uploadDir)
		{
			require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

			$out	= array();
			if (empty($uploadDir) || !is_dir($uploadDir)) return $out;

			// $mode=1 to load filesize on each entry (default $mode=0 leaves size=0)
			$files	= dol_dir_list($uploadDir, 'files', 0, '', '', 'date', SORT_DESC, 1);
			if (!is_array($files)) return $out;

			$dataRoot	= defined('DOL_DATA_ROOT') ? rtrim(constant('DOL_DATA_ROOT'), '/') : '';
			foreach ($files as $f) {
				$abs		= isset($f['fullname']) ? $f['fullname'] : (isset($f['name']) ? rtrim($uploadDir, '/').'/'.$f['name'] : '');
				$relative	= $abs;
				if ($dataRoot !== '' && strpos($abs, $dataRoot.'/') === 0) {
					$relative	= substr($abs, strlen($dataRoot) + 1);
				}
				$size	= isset($f['size']) ? (int) $f['size'] : 0;
				if ($size === 0 && file_exists($abs)) {
					$size	= (int) @filesize($abs);
				}
				$out[]	= array(
					'name'			=> isset($f['name']) ? $f['name'] : basename($abs),
					'size'			=> $size,
					'modified'		=> isset($f['date']) ? dol_print_date($f['date'], 'standard') : '',
					'mime'			=> function_exists('mime_content_type') && file_exists($abs) ? @mime_content_type($abs) : '',
					'file_path'		=> $relative,
					'file_url'		=> $this->_buildDocumentUrl($modulepart, $relative),
				);
			}
			return $out;
		}
	}
