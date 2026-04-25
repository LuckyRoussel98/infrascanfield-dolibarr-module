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
	* 	\file		./infrasscanfield/class/scanlog.class.php
	* 	\ingroup	InfraS
	* 	\brief		Audit log of every document upload performed via /documents/upload
	************************************************/

	dol_include_once('/infrasscanfield/core/lib/infrasscanfield.lib.php');

	/**
	* Persists one row per successful upload from the mobile app.
	* Indexed by (modulepart, object_id) for object-based queries and by idempotency_key
	* for dedup (the same upload retried by the mobile after a failed network round-trip
	* must not create a duplicate row nor a duplicate file).
	**/
	class InfraSScanFieldScanLog
	{
		/** @var DoliDB */
		public $db;

		/** @var string Last error string */
		public $error = '';

		/** @var array Last error stack */
		public $errors = array();

		// Row fields
		public $rowid;
		public $entity;
		public $fk_user;
		public $modulepart;
		public $object_id;
		public $filename;
		public $filepath;
		public $filesize;
		public $mime_type;
		public $scan_type;
		public $geo_lat;
		public $geo_lng;
		public $geo_accuracy;
		public $scanned_at;
		public $uploaded_at;
		public $device_uuid;
		public $idempotency_key;

		/**
		* @param	DoliDB	$db		Database handler
		**/
		public function __construct($db)
		{
			$this->db	= $db;
		}

		/**
		* Look up a previous upload by idempotency_key.
		* Returns >0 with $this populated if found, 0 if not found, -1 on SQL error.
		*
		* @param	string	$idempotency_key	Idempotency key
		* @return	int
		**/
		public function fetchByIdempotency($idempotency_key)
		{
			if (empty($idempotency_key)) return 0;

			$sql	= 'SELECT rowid, entity, fk_user, modulepart, object_id, filename, filepath, filesize,';
			$sql	.= ' mime_type, scan_type, geo_lat, geo_lng, geo_accuracy, scanned_at, uploaded_at,';
			$sql	.= ' device_uuid, idempotency_key';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_scan_log';
			$sql	.= ' WHERE idempotency_key = "'.$this->db->escape($idempotency_key).'"';
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' LIMIT 1';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'SELECT failed: '.$this->db->lasterror();
				return -1;
			}
			$row	= $this->db->fetch_object($resql);
			$this->db->free($resql);
			if (!$row) return 0;

			$this->rowid			= (int) $row->rowid;
			$this->entity			= (int) $row->entity;
			$this->fk_user			= (int) $row->fk_user;
			$this->modulepart		= $row->modulepart;
			$this->object_id		= (int) $row->object_id;
			$this->filename			= $row->filename;
			$this->filepath			= $row->filepath;
			$this->filesize			= isset($row->filesize) ? (int) $row->filesize : 0;
			$this->mime_type		= $row->mime_type;
			$this->scan_type		= $row->scan_type;
			$this->geo_lat			= isset($row->geo_lat) ? $row->geo_lat : null;
			$this->geo_lng			= isset($row->geo_lng) ? $row->geo_lng : null;
			$this->geo_accuracy		= isset($row->geo_accuracy) ? $row->geo_accuracy : null;
			$this->scanned_at		= $row->scanned_at;
			$this->uploaded_at		= $row->uploaded_at;
			$this->device_uuid		= $row->device_uuid;
			$this->idempotency_key	= $row->idempotency_key;
			return 1;
		}

		/**
		* Persist a new scan log entry. The caller is expected to have :
		*   - resolved the user via the auth middleware
		*   - validated modulepart / scan_type / geolocation via lib helpers
		*   - sanitized the filename via infrasscanfield_sanitize_upload_filename()
		*   - already moved the file to its final $filepath
		*
		* Idempotency : if a row with the same idempotency_key already exists, no INSERT is
		* performed and the existing row is loaded into $this and 1 is returned.
		*
		* @param	array	$data		{
		*								  fk_user             : int,
		*								  modulepart          : string,
		*								  object_id           : int,
		*								  filename            : string,
		*								  filepath            : string (absolute or relative to DOL_DATA_ROOT),
		*								  filesize            : int|null,
		*								  mime_type           : string|null,
		*								  scan_type           : string ('document' or 'equipment_photo'),
		*								  geolocation         : { lat, lng, accuracy }|null,
		*								  scanned_at          : ISO8601 string or unix ts,
		*								  device_uuid         : string|null,
		*								  idempotency_key     : string (required)
		*								}
		* @return	int					>0 = inserted (or existing) rowid, 0 on validation error, -1 on SQL error.
		**/
		public function create($data)
		{
			global $conf;

			if (empty($data) || !is_array($data)) {
				$this->error	= 'Empty data';
				return 0;
			}
			$fk_user			= isset($data['fk_user']) ? (int) $data['fk_user'] : 0;
			$modulepart			= isset($data['modulepart']) ? (string) $data['modulepart'] : '';
			$object_id			= isset($data['object_id']) ? (int) $data['object_id'] : 0;
			$filename			= isset($data['filename']) ? (string) $data['filename'] : '';
			$filepath			= isset($data['filepath']) ? (string) $data['filepath'] : '';
			$filesize			= isset($data['filesize']) ? (int) $data['filesize'] : 0;
			$mime_type			= isset($data['mime_type']) ? (string) $data['mime_type'] : '';
			$scan_type			= isset($data['scan_type']) ? (string) $data['scan_type'] : 'document';
			$geolocation		= isset($data['geolocation']) ? $data['geolocation'] : null;
			$scanned_at			= isset($data['scanned_at']) ? $data['scanned_at'] : '';
			$device_uuid		= isset($data['device_uuid']) ? (string) $data['device_uuid'] : '';
			$idempotency_key	= isset($data['idempotency_key']) ? (string) $data['idempotency_key'] : '';

			// Validation
			if ($fk_user <= 0 || $object_id <= 0 || $filename === '' || $filepath === '' || $idempotency_key === '') {
				$this->error	= 'Missing required field';
				return 0;
			}
			if (!infrasscanfield_validate_modulepart($modulepart)) {
				$this->error	= 'Invalid modulepart';
				return 0;
			}
			if (!infrasscanfield_validate_scan_type($scan_type)) {
				$this->error	= 'Invalid scan_type';
				return 0;
			}
			if (!infrasscanfield_validate_uuid($idempotency_key, 64)) {
				$this->error	= 'Invalid idempotency_key';
				return 0;
			}
			if (!infrasscanfield_validate_geolocation($geolocation)) {
				$this->error	= 'Invalid geolocation';
				return 0;
			}

			// Idempotency dedup
			$existing	= $this->fetchByIdempotency($idempotency_key);
			if ($existing > 0) {
				return (int) $this->rowid;	// already inserted, just return existing
			}
			if ($existing < 0) {
				return -1;	// SQL error during lookup
			}

			$now		= dol_now();
			$entity		= isset($conf->entity) ? (int) $conf->entity : 1;

			// Normalize scanned_at to a SQL timestamp
			$scannedTs	= 0;
			if (is_numeric($scanned_at)) {
				$scannedTs	= (int) $scanned_at;
			} elseif (is_string($scanned_at) && $scanned_at !== '') {
				$scannedTs	= strtotime($scanned_at);
				if ($scannedTs === false) $scannedTs	= 0;
			}
			if ($scannedTs <= 0) {
				$scannedTs	= $now;
			}

			// Geolocation
			$geoLat		= null;
			$geoLng		= null;
			$geoAcc		= null;
			if ($geolocation !== null) {
				$g	= is_object($geolocation) ? (array) $geolocation : $geolocation;
				if (is_array($g) && isset($g['lat'], $g['lng'])) {
					$geoLat	= (float) $g['lat'];
					$geoLng	= (float) $g['lng'];
					if (isset($g['accuracy'])) {
						$geoAcc	= (float) $g['accuracy'];
					}
				}
			}

			$sql	= 'INSERT INTO '.MAIN_DB_PREFIX.'infrasscanfield_scan_log';
			$sql	.= ' (entity, fk_user, modulepart, object_id, filename, filepath, filesize, mime_type, scan_type,';
			$sql	.= ' geo_lat, geo_lng, geo_accuracy, scanned_at, uploaded_at, device_uuid, idempotency_key)';
			$sql	.= ' VALUES (';
			$sql	.= ' '.((int) $entity);
			$sql	.= ', '.((int) $fk_user);
			$sql	.= ', "'.$this->db->escape($modulepart).'"';
			$sql	.= ', '.((int) $object_id);
			$sql	.= ', "'.$this->db->escape($filename).'"';
			$sql	.= ', "'.$this->db->escape($filepath).'"';
			$sql	.= ', '.($filesize > 0 ? (int) $filesize : 'NULL');
			$sql	.= ', '.($mime_type === '' ? 'NULL' : '"'.$this->db->escape($mime_type).'"');
			$sql	.= ', "'.$this->db->escape($scan_type).'"';
			$sql	.= ', '.($geoLat === null ? 'NULL' : (float) $geoLat);
			$sql	.= ', '.($geoLng === null ? 'NULL' : (float) $geoLng);
			$sql	.= ', '.($geoAcc === null ? 'NULL' : (float) $geoAcc);
			$sql	.= ', "'.$this->db->idate($scannedTs).'"';
			$sql	.= ', "'.$this->db->idate($now).'"';
			$sql	.= ', '.($device_uuid === '' ? 'NULL' : '"'.$this->db->escape($device_uuid).'"');
			$sql	.= ', "'.$this->db->escape($idempotency_key).'"';
			$sql	.= ')';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				// Race condition : another process may have inserted the same idempotency_key in between
				if ($this->fetchByIdempotency($idempotency_key) > 0) {
					return (int) $this->rowid;
				}
				$this->error	= 'INSERT failed: '.$this->db->lasterror();
				dol_syslog('InfraSScanFieldScanLog::create '.$this->error, LOG_ERR);
				return -1;
			}
			$rowid	= (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'infrasscanfield_scan_log');

			$this->rowid			= $rowid;
			$this->entity			= $entity;
			$this->fk_user			= $fk_user;
			$this->modulepart		= $modulepart;
			$this->object_id		= $object_id;
			$this->filename			= $filename;
			$this->filepath			= $filepath;
			$this->filesize			= $filesize;
			$this->mime_type		= $mime_type;
			$this->scan_type		= $scan_type;
			$this->geo_lat			= $geoLat;
			$this->geo_lng			= $geoLng;
			$this->geo_accuracy		= $geoAcc;
			$this->scanned_at		= $this->db->idate($scannedTs);
			$this->uploaded_at		= $this->db->idate($now);
			$this->device_uuid		= $device_uuid;
			$this->idempotency_key	= $idempotency_key;
			return $rowid;
		}

		/**
		* List recent uploads for an object (used by /object/{modulepart}/{id} response).
		*
		* @param	string	$modulepart		Module part
		* @param	int		$object_id		Object id
		* @param	int		$limit			Max rows (default 20)
		* @return	array					List of associative arrays
		**/
		public function listForObject($modulepart, $object_id, $limit = 20)
		{
			$out	= array();
			if (empty($modulepart) || empty($object_id)) return $out;

			$sql	= 'SELECT rowid, fk_user, filename, filepath, filesize, mime_type, scan_type,';
			$sql	.= ' geo_lat, geo_lng, geo_accuracy, scanned_at, uploaded_at, device_uuid';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_scan_log';
			$sql	.= ' WHERE modulepart = "'.$this->db->escape($modulepart).'"';
			$sql	.= ' AND object_id = '.((int) $object_id);
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' ORDER BY uploaded_at DESC';
			$sql	.= ' LIMIT '.((int) max(1, min(200, $limit)));

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'SELECT failed: '.$this->db->lasterror();
				return $out;
			}
			while ($row = $this->db->fetch_object($resql)) {
				$out[]	= array(
					'rowid'			=> (int) $row->rowid,
					'fk_user'		=> (int) $row->fk_user,
					'filename'		=> $row->filename,
					'filepath'		=> $row->filepath,
					'filesize'		=> isset($row->filesize) ? (int) $row->filesize : 0,
					'mime_type'		=> $row->mime_type,
					'scan_type'		=> $row->scan_type,
					'geo_lat'		=> isset($row->geo_lat) ? (float) $row->geo_lat : null,
					'geo_lng'		=> isset($row->geo_lng) ? (float) $row->geo_lng : null,
					'geo_accuracy'	=> isset($row->geo_accuracy) ? (float) $row->geo_accuracy : null,
					'scanned_at'	=> $row->scanned_at,
					'uploaded_at'	=> $row->uploaded_at,
					'device_uuid'	=> $row->device_uuid,
				);
			}
			$this->db->free($resql);
			return $out;
		}

		/**
		* Count recent uploads for a user (used by /dashboard).
		*
		* @param	int		$fk_user		User id
		* @param	int		$days			Window in days (default 7)
		* @return	int						Count
		**/
		public function countRecentForUser($fk_user, $days = 7)
		{
			if (empty($fk_user)) return 0;
			$days	= max(1, (int) $days);
			$cutoff	= dol_now() - ($days * 86400);

			$sql	= 'SELECT COUNT(*) AS nb';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_scan_log';
			$sql	.= ' WHERE fk_user = '.((int) $fk_user);
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' AND uploaded_at > "'.$this->db->idate($cutoff).'"';

			$resql	= $this->db->query($sql);
			if (!$resql) return 0;
			$row	= $this->db->fetch_object($resql);
			$this->db->free($resql);
			return $row ? (int) $row->nb : 0;
		}

		/**
		* Purge log entries older than INFRASSCANFIELD_LOG_RETENTION_DAYS days (0 = unlimited).
		* Called by Phase 4 cron.
		*
		* @return	int		Affected rows or -1 on error
		**/
		public function purgeOld()
		{
			$days	= getDolGlobalInt('INFRASSCANFIELD_LOG_RETENTION_DAYS', 0);
			if ($days <= 0) {
				return 0;	// retention disabled
			}
			$cutoff	= dol_now() - ($days * 86400);

			$sql	= 'DELETE FROM '.MAIN_DB_PREFIX.'infrasscanfield_scan_log';
			$sql	.= ' WHERE uploaded_at < "'.$this->db->idate($cutoff).'"';
			$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';

			$resql	= $this->db->query($sql);
			if (!$resql) {
				$this->error	= 'DELETE failed: '.$this->db->lasterror();
				return -1;
			}
			return $this->db->affected_rows($resql);
		}
	}
