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
	* 	\file		./infrasscanfield/class/auth.class.php
	* 	\ingroup	InfraS
	* 	\brief		X-IFS-Token authentication layer for the InfraSScanField mobile API
	************************************************/

	dol_include_once('/infrasscanfield/core/lib/infrasscanfield.lib.php');

	/**
	* Manages the X-IFS-Token protection layer on top of the native Dolibarr User authentication.
	*
	* Tokens are stored as SHA-256 hashes in llx_infrasscanfield_auth_token. The raw token
	* is returned to the mobile client only once (at /auth/login) and never persisted server-side.
	**/
	class InfraSScanFieldAuth
	{
		/** @var DoliDB */
		public $db;

		/** @var string Last error string */
		public $error = '';

		/** @var array Last error stack */
		public $errors = array();

		// Row fields (populated after fetch())
		public $rowid;
		public $entity;
		public $token_hash;
		public $fk_user;
		public $device_uuid;
		public $date_creation;
		public $expires_at;
		public $last_used;
		public $revoked;
		public $revoked_at;
		public $revoked_reason;

		/**
		* @param	DoliDB	$db		Database handler
		**/
		public function __construct($db)
		{
			$this->db	= $db;
		}

		/**
		* Verify a user's credentials against the native Dolibarr user table.
		* Wraps Dolibarr's auth backend (preserves modes : password hashed via dol_hash with native algos).
		*
		* @param	string		$login			Login
		* @param	string		$password		Plain-text password
		* @return	User|null					User loaded with rights on success, null on failure
		**/
		public function verifyCredentials($login, $password)
		{
			global $conf;

			if (empty($login) || empty($password) || !is_string($login) || !is_string($password)) {
				return null;
			}

			require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
			$user		= new User($this->db);
			$res		= $user->fetch(0, $login, '', 0, isset($conf->entity) ? (int) $conf->entity : -1);
			if ($res <= 0 || empty($user->id)) {
				return null;
			}
			if (isset($user->statut) && (int) $user->statut === 0) {
				return null;	// Disabled user
			}

			// Native Dolibarr password verification — supports historical and current hash algorithms.
			require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
			$hashedDb	= isset($user->pass_indatabase_crypted) ? $user->pass_indatabase_crypted : '';
			$plainDb	= isset($user->pass_indatabase) ? $user->pass_indatabase : '';
			$ok			= false;
			if (!empty($hashedDb) && function_exists('dol_verifyHash') && dol_verifyHash($password, $hashedDb)) {
				$ok	= true;
			} elseif (!empty($plainDb) && hash_equals((string) $plainDb, (string) $password)) {
				// Legacy unhashed password (deprecated mode) — retained for compatibility
				$ok	= true;
			}
			if (!$ok) {
				return null;
			}
			// loadRights() is the canonical method since v17 ; getrights() kept as fallback.
			if (method_exists($user, 'loadRights')) {
				$user->loadRights();
			} else {
				$user->getrights();
			}
			return $user;
		}

		/**
		* Issue a new X-IFS-Token for a logged-in user.
		* Returns the raw token (to be sent ONCE to the client) along with metadata.
		*
		* @param	int		$fk_user			User id
		* @param	string	$device_uuid		Device identifier (optional but recommended)
		* @param	int		$lifetime_days		Validity duration in days. Defaults to INFRASSCANFIELD_TOKEN_LIFETIME_DAYS.
		* @return	array|null					{ raw_token, token_hash, rowid, expires_at } on success, null on failure
		**/
		public function issueToken($fk_user, $device_uuid = '', $lifetime_days = 0)
		{
			global $conf;

			if (empty($fk_user) || !is_numeric($fk_user)) {
				$this->error	= 'Invalid fk_user';
				return null;
			}
			if ($lifetime_days <= 0) {
				$lifetime_days	= getDolGlobalInt('INFRASSCANFIELD_TOKEN_LIFETIME_DAYS', 30);
			}
			$lifetime_days	= max(1, min(365, (int) $lifetime_days));

			$rawToken	= infrasscanfield_generate_raw_token();
			if (empty($rawToken)) {
				$this->error	= 'Cannot generate secure random token';
				return null;
			}
			$hash		= infrasscanfield_hash_token($rawToken);
			$now		= dol_now();
			$expires	= $now + ($lifetime_days * 86400);

			$sql	= 'INSERT INTO '.MAIN_DB_PREFIX.'infrasscanfield_auth_token';
			$sql	.= ' (entity, token_hash, fk_user, device_uuid, date_creation, expires_at, revoked)';
			$sql	.= ' VALUES (';
			$sql	.= ' '.((int) (isset($conf->entity) ? $conf->entity : 1));
			$sql	.= ', "'.$this->db->escape($hash).'"';
			$sql	.= ', '.((int) $fk_user);
			$sql	.= ', '.(empty($device_uuid) ? 'NULL' : '"'.$this->db->escape($device_uuid).'"');
			$sql	.= ', "'.$this->db->idate($now).'"';
			$sql	.= ', "'.$this->db->idate($expires).'"';
			$sql	.= ', 0';
			$sql	.= ')';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'INSERT failed: '.$this->db->lasterror();
				dol_syslog('InfraSScanFieldAuth::issueToken '.$this->error, LOG_ERR);
				return null;
			}
			$rowid	= $this->db->last_insert_id(MAIN_DB_PREFIX.'infrasscanfield_auth_token');

			return array(
				'raw_token'		=> $rawToken,
				'token_hash'	=> $hash,
				'rowid'			=> (int) $rowid,
				'expires_at'	=> $expires,
				'fk_user'		=> (int) $fk_user,
				'device_uuid'	=> $device_uuid,
			);
		}

		/**
		* Look up a token (by raw value) and load the row in $this.
		* Verifies that the token is not revoked and not expired.
		*
		* @param	string	$rawToken	Raw token from header X-IFS-Token
		* @return	int					>0 if found and active, 0 if not found / expired / revoked, -1 on SQL error
		**/
		public function fetchByRawToken($rawToken)
		{
			if (empty($rawToken) || strlen($rawToken) !== 64) {
				return 0;
			}
			$hash	= infrasscanfield_hash_token($rawToken);
			$now	= dol_now();

			$sql	= 'SELECT rowid, entity, token_hash, fk_user, device_uuid, date_creation, expires_at, last_used, revoked, revoked_at, revoked_reason';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_auth_token';
			$sql	.= ' WHERE token_hash = "'.$this->db->escape($hash).'"';
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' LIMIT 1';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'SELECT failed: '.$this->db->lasterror();
				return -1;
			}
			$row	= $this->db->fetch_object($resql);
			$this->db->free($resql);
			if (!$row) {
				return 0;
			}

			$expiresTs	= !empty($row->expires_at) ? $this->db->jdate($row->expires_at) : 0;
			if (!empty($row->revoked) || $expiresTs <= $now) {
				return 0;
			}

			$this->rowid			= (int) $row->rowid;
			$this->entity			= (int) $row->entity;
			$this->token_hash		= $row->token_hash;
			$this->fk_user			= (int) $row->fk_user;
			$this->device_uuid		= $row->device_uuid;
			$this->date_creation	= $row->date_creation;
			$this->expires_at		= $row->expires_at;
			$this->last_used		= $row->last_used;
			$this->revoked			= (int) $row->revoked;
			$this->revoked_at		= $row->revoked_at;
			$this->revoked_reason	= $row->revoked_reason;
			return 1;
		}

		/**
		* Mark the loaded token (or a token by id) as revoked.
		*
		* @param	int		$rowid		Token row id (defaults to $this->rowid)
		* @param	string	$reason		Free-text reason (eg "logout", "device_unregistered")
		* @return	int					1 if OK, <=0 if KO
		**/
		public function revoke($rowid = 0, $reason = '')
		{
			$id	= (int) ($rowid > 0 ? $rowid : $this->rowid);
			if ($id <= 0) {
				$this->error	= 'No token loaded or rowid given';
				return 0;
			}
			$now	= dol_now();
			$sql	= 'UPDATE '.MAIN_DB_PREFIX.'infrasscanfield_auth_token';
			$sql	.= ' SET revoked = 1';
			$sql	.= ', revoked_at = "'.$this->db->idate($now).'"';
			$sql	.= ', revoked_reason = "'.$this->db->escape($reason).'"';
			$sql	.= ' WHERE rowid = '.$id;
			$sql	.= ' AND revoked = 0';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'UPDATE failed: '.$this->db->lasterror();
				return -1;
			}
			return 1;
		}

		/**
		* Revoke ALL active tokens of a given user (eg : password change, account disabled).
		*
		* @param	int		$fk_user	User id
		* @param	string	$reason		Reason
		* @return	int					Number of revoked rows, or -1 on error
		**/
		public function revokeAllForUser($fk_user, $reason = 'global_revoke')
		{
			if (empty($fk_user)) return 0;
			$now	= dol_now();
			$sql	= 'UPDATE '.MAIN_DB_PREFIX.'infrasscanfield_auth_token';
			$sql	.= ' SET revoked = 1';
			$sql	.= ', revoked_at = "'.$this->db->idate($now).'"';
			$sql	.= ', revoked_reason = "'.$this->db->escape($reason).'"';
			$sql	.= ' WHERE fk_user = '.((int) $fk_user);
			$sql	.= ' AND revoked = 0';
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'UPDATE failed: '.$this->db->lasterror();
				return -1;
			}
			return $this->db->affected_rows($resql);
		}

		/**
		* Garbage-collect expired tokens (kept for retention but mark as revoked).
		* Intended to be called by a Phase 4 cron.
		*
		* @return	int		Affected rows or -1 on error
		**/
		public function purgeExpired()
		{
			$now	= dol_now();
			$sql	= 'UPDATE '.MAIN_DB_PREFIX.'infrasscanfield_auth_token';
			$sql	.= ' SET revoked = 1';
			$sql	.= ', revoked_at = "'.$this->db->idate($now).'"';
			$sql	.= ', revoked_reason = "expired"';
			$sql	.= ' WHERE revoked = 0';
			$sql	.= ' AND expires_at <= "'.$this->db->idate($now).'"';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'UPDATE failed: '.$this->db->lasterror();
				return -1;
			}
			return $this->db->affected_rows($resql);
		}
	}
