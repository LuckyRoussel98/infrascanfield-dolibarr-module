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
	* 	\file		./infrasscanfield/class/device.class.php
	* 	\ingroup	InfraS
	* 	\brief		Mobile device registry for the InfraSScanField app
	************************************************/

	dol_include_once('/infrasscanfield/core/lib/infrasscanfield.lib.php');

	/**
	* Tracks (fk_user, device_uuid) pairs registered against the InfraSScanField app.
	* Used to :
	*   - count active users for license checks (Phase 4)
	*   - send push notifications to a specific device (Phase 3)
	*   - revoke a specific device's auth tokens on demand
	**/
	class InfraSScanFieldDevice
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
		public $fk_user;
		public $device_uuid;
		public $platform;
		public $app_version;
		public $push_token;
		public $last_seen;
		public $date_creation;
		public $active;

		/**
		* @param	DoliDB	$db		Database handler
		**/
		public function __construct($db)
		{
			$this->db	= $db;
		}

		/**
		* Register or update a device (UPSERT on (fk_user, device_uuid, entity)).
		* Sets last_seen = NOW() and active = 1.
		*
		* @param	int		$fk_user		User id
		* @param	string	$device_uuid	Device uuid (required)
		* @param	string	$platform		'android' or 'ios' (required)
		* @param	string	$app_version	App version string
		* @param	string	$push_token		Optional push token (FCM/APNS)
		* @return	int						Row id on success, <=0 on failure.
		**/
		public function registerOrUpdate($fk_user, $device_uuid, $platform, $app_version = '', $push_token = '')
		{
			global $conf;

			if (empty($fk_user) || !is_numeric($fk_user)) {
				$this->error	= 'Invalid fk_user';
				return 0;
			}
			if (!infrasscanfield_validate_uuid($device_uuid, 64)) {
				$this->error	= 'Invalid device_uuid';
				return 0;
			}
			if (!infrasscanfield_validate_platform($platform)) {
				$this->error	= 'Invalid platform (allowed: android,ios)';
				return 0;
			}

			$now		= dol_now();
			$entity		= isset($conf->entity) ? (int) $conf->entity : 1;

			// Check existing
			$existing	= $this->fetchByUserDevice((int) $fk_user, $device_uuid);
			if ($existing > 0) {
				// UPDATE
				$sql	= 'UPDATE '.MAIN_DB_PREFIX.'infrasscanfield_device';
				$sql	.= ' SET platform = "'.$this->db->escape($platform).'"';
				$sql	.= ', app_version = "'.$this->db->escape($app_version).'"';
				if ($push_token !== '') {
					$sql	.= ', push_token = "'.$this->db->escape($push_token).'"';
				}
				$sql	.= ', last_seen = "'.$this->db->idate($now).'"';
				$sql	.= ', active = 1';
				$sql	.= ' WHERE rowid = '.((int) $this->rowid);

				$resql	= $this->db->query($sql);
				if (!$resql) {
					$this->error	= 'UPDATE failed: '.$this->db->lasterror();
					return 0;
				}
				return (int) $this->rowid;
			}

			// INSERT
			$sql	= 'INSERT INTO '.MAIN_DB_PREFIX.'infrasscanfield_device';
			$sql	.= ' (entity, fk_user, device_uuid, platform, app_version, push_token, last_seen, date_creation, active)';
			$sql	.= ' VALUES (';
			$sql	.= ' '.((int) $entity);
			$sql	.= ', '.((int) $fk_user);
			$sql	.= ', "'.$this->db->escape($device_uuid).'"';
			$sql	.= ', "'.$this->db->escape($platform).'"';
			$sql	.= ', "'.$this->db->escape($app_version).'"';
			$sql	.= ', '.($push_token === '' ? 'NULL' : '"'.$this->db->escape($push_token).'"');
			$sql	.= ', "'.$this->db->idate($now).'"';
			$sql	.= ', "'.$this->db->idate($now).'"';
			$sql	.= ', 1';
			$sql	.= ')';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'INSERT failed: '.$this->db->lasterror();
				dol_syslog('InfraSScanFieldDevice::registerOrUpdate '.$this->error, LOG_ERR);
				return 0;
			}
			$rowid	= (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'infrasscanfield_device');

			$this->rowid			= $rowid;
			$this->entity			= $entity;
			$this->fk_user			= (int) $fk_user;
			$this->device_uuid		= $device_uuid;
			$this->platform			= $platform;
			$this->app_version		= $app_version;
			$this->push_token		= $push_token;
			$this->last_seen		= $this->db->idate($now);
			$this->date_creation	= $this->db->idate($now);
			$this->active			= 1;
			return $rowid;
		}

		/**
		* Fetch a device row by (fk_user, device_uuid).
		* Loads $this on success.
		*
		* @param	int		$fk_user		User id
		* @param	string	$device_uuid	Device uuid
		* @return	int						>0 if found, 0 if not, -1 on SQL error
		**/
		public function fetchByUserDevice($fk_user, $device_uuid)
		{
			if (empty($fk_user) || empty($device_uuid)) {
				return 0;
			}
			$sql	= 'SELECT rowid, entity, fk_user, device_uuid, platform, app_version, push_token, last_seen, date_creation, active';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_device';
			$sql	.= ' WHERE fk_user = '.((int) $fk_user);
			$sql	.= ' AND device_uuid = "'.$this->db->escape($device_uuid).'"';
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
			$this->rowid			= (int) $row->rowid;
			$this->entity			= (int) $row->entity;
			$this->fk_user			= (int) $row->fk_user;
			$this->device_uuid		= $row->device_uuid;
			$this->platform			= $row->platform;
			$this->app_version		= $row->app_version;
			$this->push_token		= $row->push_token;
			$this->last_seen		= $row->last_seen;
			$this->date_creation	= $row->date_creation;
			$this->active			= (int) $row->active;
			return 1;
		}

		/**
		* Touch last_seen on a device (called on every authenticated API hit, rate-limited).
		*
		* @param	int		$fk_user		User id
		* @param	string	$device_uuid	Device uuid
		* @return	int						1 on update, 0 if not found, -1 on SQL error
		**/
		public function touch($fk_user, $device_uuid)
		{
			if (empty($fk_user) || empty($device_uuid)) {
				return 0;
			}
			$now	= dol_now();
			$sql	= 'UPDATE '.MAIN_DB_PREFIX.'infrasscanfield_device';
			$sql	.= ' SET last_seen = "'.$this->db->idate($now).'"';
			$sql	.= ' WHERE fk_user = '.((int) $fk_user);
			$sql	.= ' AND device_uuid = "'.$this->db->escape($device_uuid).'"';
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' AND (last_seen IS NULL OR last_seen < "'.$this->db->idate($now - 60).'")';	// rate-limit : 60 s

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'UPDATE failed: '.$this->db->lasterror();
				return -1;
			}
			return $this->db->affected_rows($resql) > 0 ? 1 : 0;
		}

		/**
		* Deactivate a device (eg user-initiated logout / device unregister).
		* Does NOT delete the row : kept for audit + license counting purposes.
		* Companion call : revoke all auth tokens of this device via InfraSScanFieldAuth.
		*
		* @param	int		$fk_user		User id
		* @param	string	$device_uuid	Device uuid
		* @return	int						1 if deactivated, 0 if not found, -1 on SQL error
		**/
		public function deactivate($fk_user, $device_uuid)
		{
			if (empty($fk_user) || empty($device_uuid)) {
				return 0;
			}
			$sql	= 'UPDATE '.MAIN_DB_PREFIX.'infrasscanfield_device';
			$sql	.= ' SET active = 0';
			$sql	.= ' WHERE fk_user = '.((int) $fk_user);
			$sql	.= ' AND device_uuid = "'.$this->db->escape($device_uuid).'"';
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' AND active = 1';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'UPDATE failed: '.$this->db->lasterror();
				return -1;
			}
			return $this->db->affected_rows($resql) > 0 ? 1 : 0;
		}

		/**
		* List active devices for a user.
		*
		* @param	int		$fk_user		User id
		* @return	array					List of device rows (associative arrays)
		**/
		public function listActiveByUser($fk_user)
		{
			$out	= array();
			if (empty($fk_user)) return $out;

			$sql	= 'SELECT rowid, device_uuid, platform, app_version, last_seen, date_creation';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_device';
			$sql	.= ' WHERE fk_user = '.((int) $fk_user);
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' AND active = 1';
			$sql	.= ' ORDER BY last_seen DESC';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'SELECT failed: '.$this->db->lasterror();
				return $out;
			}
			while ($row = $this->db->fetch_object($resql)) {
				$out[]	= array(
					'rowid'			=> (int) $row->rowid,
					'device_uuid'	=> $row->device_uuid,
					'platform'		=> $row->platform,
					'app_version'	=> $row->app_version,
					'last_seen'		=> $row->last_seen,
					'date_creation'	=> $row->date_creation,
				);
			}
			$this->db->free($resql);
			return $out;
		}

		/**
		* Count active users (= distinct fk_user with at least one active device whose
		* last_seen is within the last 30 days). Used by the license stub / Phase 4 enforcement.
		*
		* @param	int		$days		Window size in days (default 30)
		* @return	int					Number of distinct active users
		**/
		public function countActiveUsers($days = 30)
		{
			$days	= max(1, (int) $days);
			$cutoff	= dol_now() - ($days * 86400);

			$sql	= 'SELECT COUNT(DISTINCT fk_user) AS nb';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_device';
			$sql	.= ' WHERE entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' AND active = 1';
			$sql	.= ' AND last_seen > "'.$this->db->idate($cutoff).'"';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'SELECT failed: '.$this->db->lasterror();
				return 0;
			}
			$row	= $this->db->fetch_object($resql);
			$this->db->free($resql);
			return $row ? (int) $row->nb : 0;
		}
	}
