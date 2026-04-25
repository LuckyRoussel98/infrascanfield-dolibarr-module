--	/************************************************
--	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <https://www.infras.fr>
--	*
--	* This program is free software: you can redistribute it and/or modify
--	* it under the terms of the GNU General Public License as published by
--	* the Free Software Foundation, either version 3 of the License, or
--	* (at your option) any later version.
--	************************************************/

--	/************************************************
--	*	\file		./infrasscanfield/sql/llx_infrasscanfield_sync_op.key.sql
--	*	\ingroup	InfraS
--	*	\brief		Indexes and constraints for llx_infrasscanfield_sync_op
--	************************************************/

ALTER TABLE llx_infrasscanfield_sync_op ADD UNIQUE INDEX uk_infrasscanfield_sync_op_idem (idempotency_key);
ALTER TABLE llx_infrasscanfield_sync_op ADD INDEX idx_infrasscanfield_sync_op_user (fk_user);
ALTER TABLE llx_infrasscanfield_sync_op ADD INDEX idx_infrasscanfield_sync_op_status (status, date_creation);
