--	/************************************************
--	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <https://www.infras.fr>
--	*
--	* This program is free software: you can redistribute it and/or modify
--	* it under the terms of the GNU General Public License as published by
--	* the Free Software Foundation, either version 3 of the License, or
--	* (at your option) any later version.
--	************************************************/

--	/************************************************
--	*	\file		./infrasscanfield/sql/llx_infrasscanfield_scan_log.key.sql
--	*	\ingroup	InfraS
--	*	\brief		Indexes and constraints for llx_infrasscanfield_scan_log
--	************************************************/

ALTER TABLE llx_infrasscanfield_scan_log ADD UNIQUE INDEX uk_infrasscanfield_scan_log_idem (idempotency_key);
ALTER TABLE llx_infrasscanfield_scan_log ADD INDEX idx_infrasscanfield_scan_log_object (modulepart, object_id);
ALTER TABLE llx_infrasscanfield_scan_log ADD INDEX idx_infrasscanfield_scan_log_user (fk_user);
ALTER TABLE llx_infrasscanfield_scan_log ADD INDEX idx_infrasscanfield_scan_log_uploaded (uploaded_at);
ALTER TABLE llx_infrasscanfield_scan_log ADD INDEX idx_infrasscanfield_scan_log_type (scan_type);
