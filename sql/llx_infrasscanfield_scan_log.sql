--	/************************************************
--	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <https://www.infras.fr>
--	*
--	* This program is free software: you can redistribute it and/or modify
--	* it under the terms of the GNU General Public License as published by
--	* the Free Software Foundation, either version 3 of the License, or
--	* (at your option) any later version.
--	************************************************/

--	/************************************************
--	*	\file		./infrasscanfield/sql/llx_infrasscanfield_scan_log.sql
--	*	\ingroup	InfraS
--	*	\brief		Audit log of every document upload (scan + equipment photo) from the mobile app
--	************************************************/

CREATE TABLE llx_infrasscanfield_scan_log (
	rowid				INT				NOT NULL AUTO_INCREMENT PRIMARY KEY,
	entity				INT				NOT NULL DEFAULT 1,
	fk_user				INT				NOT NULL,
	modulepart			VARCHAR(64)		NOT NULL,
	object_id			INT				NOT NULL,
	filename			VARCHAR(255)	NOT NULL,
	filepath			VARCHAR(500)	NOT NULL,
	filesize			INT				NULL,
	mime_type			VARCHAR(128)	NULL,
	scan_type			VARCHAR(32)		NOT NULL DEFAULT 'document',
	geo_lat				DECIMAL(10,7)	NULL,
	geo_lng				DECIMAL(10,7)	NULL,
	geo_accuracy		FLOAT			NULL,
	scanned_at			DATETIME		NOT NULL,
	uploaded_at			DATETIME		NOT NULL,
	device_uuid			VARCHAR(64)		NULL,
	idempotency_key		VARCHAR(64)		NOT NULL,
	tms					TIMESTAMP		NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
