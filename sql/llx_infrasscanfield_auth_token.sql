--	/************************************************
--	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <https://www.infras.fr>
--	*
--	* This program is free software: you can redistribute it and/or modify
--	* it under the terms of the GNU General Public License as published by
--	* the Free Software Foundation, either version 3 of the License, or
--	* (at your option) any later version.
--	************************************************/

--	/************************************************
--	*	\file		./infrasscanfield/sql/llx_infrasscanfield_auth_token.sql
--	*	\ingroup	InfraS
--	*	\brief		X-IFS-Token protection layer on top of native DOLAPIKEY user
--	*	\note		token_hash stores SHA-256 of the raw token; raw token is sent to client only at creation time
--	************************************************/

CREATE TABLE llx_infrasscanfield_auth_token (
	rowid			INT				NOT NULL AUTO_INCREMENT PRIMARY KEY,
	entity			INT				NOT NULL DEFAULT 1,
	token_hash		VARCHAR(64)		NOT NULL,
	fk_user			INT				NOT NULL,
	device_uuid		VARCHAR(64)		NULL,
	date_creation	DATETIME		NOT NULL,
	expires_at		DATETIME		NOT NULL,
	last_used		DATETIME		NULL,
	revoked			TINYINT(1)		NOT NULL DEFAULT 0,
	revoked_at		DATETIME		NULL,
	revoked_reason	VARCHAR(64)		NULL,
	tms				TIMESTAMP		NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
