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
	* 	\file		./infrasscanfield/core/lib/infrasscanfield.lib.php
	* 	\ingroup	InfraS
	* 	\brief		Cross-cutting helpers for module InfraSScanField
	*				(token resolution, validation, idempotency, license stub)
	************************************************/

	/**
	* List of Dolibarr modulepart values supported by the mobile app.
	* Aligned with Dolibarr core conventions:
	*   - facture        : customer invoices (objects of class Facture)
	*   - propal         : customer proposals (objects of class Propal)
	*   - ficheinter     : customer interventions (objects of class Fichinter)
	*   - projet         : projects (objects of class Project)
	*   - contrat        : contracts (objects of class Contrat)
	*
	* The phase 1 endpoints accept these values for /documents/upload.
	* Add new values here when phase 2 widens the scope (commande, expedition, etc.).
	**/
	if (!defined('INFRASSCANFIELD_ALLOWED_MODULEPARTS')) {
		define('INFRASSCANFIELD_ALLOWED_MODULEPARTS', 'facture,propal,ficheinter,projet,contrat,commande,expensereport');
	}

	/**
	* Allowed scan_type values for /documents/upload.
	**/
	if (!defined('INFRASSCANFIELD_ALLOWED_SCAN_TYPES')) {
		define('INFRASSCANFIELD_ALLOWED_SCAN_TYPES', 'document,equipment_photo');
	}

	/**
	* Allowed mobile platforms (registered devices).
	**/
	if (!defined('INFRASSCANFIELD_ALLOWED_PLATFORMS')) {
		define('INFRASSCANFIELD_ALLOWED_PLATFORMS', 'android,ios');
	}

	/**
	* Generate a fresh raw X-IFS-Token (64 hex chars = 32 bytes of entropy).
	* The raw token is returned to the mobile client only once (at /auth/login).
	* Server-side persists only the SHA-256 hash (column token_hash).
	*
	* @return	string		Raw token (lowercase hex, 64 chars). Empty string if random_bytes is unavailable.
	**/
	function infrasscanfield_generate_raw_token()
	{
		if (!function_exists('random_bytes')) {
			return '';	// PHP < 7 — should not happen on supported range (7.4+)
		}
		try {
			return bin2hex(random_bytes(32));
		} catch (Exception $e) {
			return '';
		}
	}

	/**
	* Compute the storage hash of an X-IFS-Token.
	* Always SHA-256 hex (lowercase, 64 chars).
	*
	* @param	string		$rawToken	Raw token sent by the client
	* @return	string					Hash (lowercase hex)
	**/
	function infrasscanfield_hash_token($rawToken)
	{
		return hash('sha256', (string) $rawToken);
	}

	/**
	* Compute the SHA-256 hash of an arbitrary payload (used for sync_op dedup logging).
	*
	* @param	mixed		$payload	Array, object or string
	* @return	string					Hash (lowercase hex)
	**/
	function infrasscanfield_compute_payload_hash($payload)
	{
		$serialized	= is_string($payload) ? $payload : json_encode($payload);
		if ($serialized === false) {
			$serialized	= '';
		}
		return hash('sha256', $serialized);
	}

	/**
	* Resolve the User from a raw X-IFS-Token sent by the mobile client.
	*
	* The function :
	*   - hashes the raw token with SHA-256
	*   - SELECTs the matching active row in llx_infrasscanfield_auth_token (not revoked, not expired)
	*   - rate-limits the last_used update (max 1 update per 60 seconds)
	*   - fetches the User and loads its rights via $user->loadRights() (with $user->getrights() as fallback)
	*
	* @param	DoliDB		$db			Database handler
	* @param	string		$rawToken	Raw token from header X-IFS-Token
	* @return	User|null				Loaded User with rights, or null if invalid/expired/revoked.
	**/
	function infrasscanfield_resolve_user_from_token($db, $rawToken)
	{
		global $conf;

		if (empty($rawToken) || !is_string($rawToken) || strlen($rawToken) !== 64) {
			return null;
		}
		$hash	= infrasscanfield_hash_token($rawToken);
		$now	= dol_now();

		$sql	= 'SELECT rowid, fk_user, last_used FROM '.MAIN_DB_PREFIX.'infrasscanfield_auth_token';
		$sql	.= ' WHERE token_hash = "'.$db->escape($hash).'"';
		$sql	.= ' AND revoked = 0';
		$sql	.= ' AND expires_at > "'.$db->idate($now).'"';
		$sql	.= ' AND entity IN ('.getEntity('infrasscanfield').')';
		$sql	.= ' LIMIT 1';

		$resql	= $db->query($sql);
		if (!$resql) {
			dol_syslog('infrasscanfield_resolve_user_from_token SQL error: '.$db->lasterror(), LOG_ERR);
			return null;
		}
		$row	= $db->fetch_object($resql);
		$db->free($resql);
		if (!$row) {
			return null;
		}

		// Rate-limited last_used update (skip if updated within last 60 seconds)
		$lastUsedTs	= !empty($row->last_used) ? $db->jdate($row->last_used) : 0;
		if (($now - $lastUsedTs) > 60) {
			$updSql	= 'UPDATE '.MAIN_DB_PREFIX.'infrasscanfield_auth_token';
			$updSql	.= ' SET last_used = "'.$db->idate($now).'"';
			$updSql	.= ' WHERE rowid = '.((int) $row->rowid);
			$db->query($updSql);
		}

		require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
		$user	= new User($db);
		$res	= $user->fetch((int) $row->fk_user);
		if ($res <= 0 || empty($user->id)) {
			return null;	// Fetch failed
		}
		if (isset($user->statut) && (int) $user->statut === 0) {
			return null;	// Disabled user
		}
		// loadRights() is the canonical method since v17 ; getrights() is deprecated.
		// Fall back kept defensively for older patches that might miss the new method.
		if (method_exists($user, 'loadRights')) {
			$user->loadRights();
		} else {
			$user->getrights();
		}
		return $user;
	}

	/**
	* Whitelist check for modulepart parameter (security: prevents path traversal in upload).
	*
	* @param	string		$modulepart		modulepart from request
	* @return	bool						true if allowed
	**/
	function infrasscanfield_validate_modulepart($modulepart)
	{
		if (empty($modulepart) || !is_string($modulepart)) {
			return false;
		}
		$allowed	= explode(',', INFRASSCANFIELD_ALLOWED_MODULEPARTS);
		return in_array($modulepart, $allowed, true);
	}

	/**
	* Whitelist check for scan_type parameter.
	*
	* @param	string		$scanType		scan_type from request
	* @return	bool						true if allowed
	**/
	function infrasscanfield_validate_scan_type($scanType)
	{
		if (empty($scanType) || !is_string($scanType)) {
			return false;
		}
		$allowed	= explode(',', INFRASSCANFIELD_ALLOWED_SCAN_TYPES);
		return in_array($scanType, $allowed, true);
	}

	/**
	* Whitelist check for platform parameter.
	*
	* @param	string		$platform		platform from request
	* @return	bool						true if allowed
	**/
	function infrasscanfield_validate_platform($platform)
	{
		if (empty($platform) || !is_string($platform)) {
			return false;
		}
		$allowed	= explode(',', INFRASSCANFIELD_ALLOWED_PLATFORMS);
		return in_array($platform, $allowed, true);
	}

	/**
	* Validate a geolocation array : { lat: float, lng: float, accuracy: float }.
	* Bounds : lat ∈ [-90, 90], lng ∈ [-180, 180], accuracy >= 0.
	* Accepts null (geoloc is optional).
	*
	* @param	mixed		$geo		Geolocation payload (array|null|object)
	* @return	bool					true if valid OR null. false if malformed.
	**/
	function infrasscanfield_validate_geolocation($geo)
	{
		if ($geo === null || $geo === '') {
			return true;	// optional
		}
		if (is_object($geo)) {
			$geo	= (array) $geo;
		}
		if (!is_array($geo)) {
			return false;
		}
		if (!isset($geo['lat'], $geo['lng'])) {
			return false;
		}
		$lat	= (float) $geo['lat'];
		$lng	= (float) $geo['lng'];
		if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
			return false;
		}
		if (isset($geo['accuracy']) && (float) $geo['accuracy'] < 0) {
			return false;
		}
		return true;
	}

	/**
	* Validate a UUID v4-ish string (relaxed : accepts any 8-4-4-4-12 hex with optional dashes,
	* or a plain 32 hex chars). Also accepts our own 64-hex-char tokens.
	*
	* @param	string		$uuid			Candidate UUID
	* @param	int			$maxLen			Max length accepted (default 64)
	* @return	bool						true if valid
	**/
	function infrasscanfield_validate_uuid($uuid, $maxLen = 64)
	{
		if (empty($uuid) || !is_string($uuid) || strlen($uuid) > $maxLen) {
			return false;
		}
		// Accepts: hex chars + optional dashes, length 8..64
		return preg_match('/^[a-fA-F0-9\-]{8,'.((int) $maxLen).'}$/', $uuid) === 1;
	}

	/**
	* Sanitize a filename for storage on the documents/ tree.
	* Wraps Dolibarr's dol_sanitizeFileName + enforces max length and pdf/jpg/png extension.
	*
	* @param	string		$filename		Filename from request
	* @param	int			$maxLen			Max length (default 200)
	* @return	string						Sanitized filename, or empty string if rejected.
	**/
	function infrasscanfield_sanitize_upload_filename($filename, $maxLen = 200)
	{
		if (empty($filename) || !is_string($filename)) {
			return '';
		}
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		$clean	= dol_sanitizeFileName($filename);
		if (empty($clean) || strlen($clean) > $maxLen) {
			return '';
		}
		// Restrict extensions to safe types only
		$allowedExt	= array('pdf', 'png', 'jpg', 'jpeg', 'webp', 'heic', 'heif');
		$ext		= strtolower(pathinfo($clean, PATHINFO_EXTENSION));
		if (!in_array($ext, $allowedExt, true)) {
			return '';
		}
		return $clean;
	}

	/**
	* Phase 1 license stub — always returns valid.
	* Phase 4 will replace this with a remote backend call.
	*
	* @return	array		{
	*						  valid:           bool,
	*						  expires_at:      string|null (ISO8601 or null = unlimited),
	*						  max_users:       int (0 = unlimited),
	*						  current_users:   int,
	*						  plan:            string,
	*						  mode:            'stub' (Phase 1) | 'remote' (Phase 4)
	*						}
	**/
	function infrasscanfield_check_license()
	{
		global $db;

		$current_users	= 0;
		if (is_object($db)) {
			$sql	= 'SELECT COUNT(DISTINCT d.fk_user) AS nb';
			$sql	.= ' FROM '.MAIN_DB_PREFIX.'infrasscanfield_device d';
			$sql	.= ' WHERE d.entity IN ('.getEntity('infrasscanfield').')';
			$sql	.= ' AND d.active = 1';
			$sql	.= ' AND d.last_seen > "'.$db->idate(dol_now() - (30 * 86400)).'"';
			$resql	= $db->query($sql);
			if ($resql) {
				$row			= $db->fetch_object($resql);
				$current_users	= $row ? (int) $row->nb : 0;
				$db->free($resql);
			}
		}

		return array(
			'valid'			=> true,
			'expires_at'	=> null,
			'max_users'		=> getDolGlobalInt('INFRASSCANFIELD_LICENSE_MAX_USERS', 0),
			'current_users'	=> $current_users,
			'plan'			=> 'development',
			'mode'			=> 'stub'
		);
	}

	/**
	* Convert a User object into the lightweight payload returned by /auth/login and /auth/me.
	* Strips sensitive fields and limits payload size.
	*
	* @param	User		$user		Loaded User instance (with rights)
	* @return	array					Sanitized user info
	**/
	function infrasscanfield_user_to_public($user)
	{
		if (!is_object($user) || empty($user->id)) {
			return array();
		}
		return array(
			'id'			=> (int) $user->id,
			'login'			=> isset($user->login) ? $user->login : '',
			'firstname'		=> isset($user->firstname) ? $user->firstname : '',
			'lastname'		=> isset($user->lastname) ? $user->lastname : '',
			'email'			=> isset($user->email) ? $user->email : '',
			'admin'			=> !empty($user->admin) ? 1 : 0,
			'photo'			=> isset($user->photo) ? $user->photo : '',
			'employee'		=> !empty($user->employee) ? 1 : 0,
			'fk_soc'		=> isset($user->fk_soc) ? (int) $user->fk_soc : 0,
			'entity'		=> isset($user->entity) ? (int) $user->entity : 1,
		);
	}

	/**
	* Extract the active permissions related to the InfraSScanField scope from a loaded User.
	*
	* @param	User		$user		Loaded User instance (with rights)
	* @return	array					Map { permKey => bool }
	**/
	function infrasscanfield_user_permissions($user)
	{
		if (!is_object($user) || !method_exists($user, 'hasRight')) {
			return array();
		}
		$keys	= array(
			'InfraSScanFieldUse',
			'InfraSScanFieldScan',
			'InfraSScanFieldEquipPhoto',
			'InfraSScanFieldView',
			'InfraSScanFieldParamMenu',
			'paramBkpRest',
		);
		$out	= array();
		foreach ($keys as $k) {
			$out[$k]	= !empty($user->hasRight('infrasscanfield', $k));
		}
		return $out;
	}
