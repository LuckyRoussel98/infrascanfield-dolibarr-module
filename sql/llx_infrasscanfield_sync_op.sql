--	/************************************************
--	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <https://www.infras.fr>
--	*
--	* This program is free software: you can redistribute it and/or modify
--	* it under the terms of the GNU General Public License as published by
--	* the Free Software Foundation, either version 3 of the License, or
--	* (at your option) any later version.
--	************************************************/

--	/************************************************
--	*	\file		./infrasscanfield/sql/llx_infrasscanfield_sync_op.sql
--	*	\ingroup	InfraS
--	*	\brief		Idempotency dedup for offline batch sync operations (Phase 2)
--	************************************************/

CREATE TABLE llx_infrasscanfield_sync_op (
	rowid			INT				NOT NULL AUTO_INCREMENT PRIMARY KEY,
	entity			INT				NOT NULL DEFAULT 1,
	idempotency_key	VARCHAR(64)		NOT NULL,
	fk_user			INT				NOT NULL,
	op_type			VARCHAR(64)		NOT NULL,
	payload_hash	VARCHAR(64)		NULL,
	status			VARCHAR(16)		NOT NULL,
	result_json		TEXT			NULL,
	error_message	VARCHAR(500)	NULL,
	date_creation	DATETIME		NOT NULL,
	processed_at	DATETIME		NULL,
	tms				TIMESTAMP		NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
