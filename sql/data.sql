--	/************************************************
--	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <https://www.infras.fr>
--	*
--	* This program is free software: you can redistribute it and/or modify
--	* it under the terms of the GNU General Public License as published by
--	* the Free Software Foundation, either version 3 of the License, or
--	* (at your option) any later version.
--	************************************************/

--	/************************************************
--	*	\file		./infrasscanfield/sql/data.sql
--	*	\ingroup	InfraS
--	*	\brief		Default constants for module InfraSScanField (loaded at module activation)
--	************************************************/

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';

-- Default configuration constants for InfraSScanField (one row per entity)
INSERT INTO llx_const (name, entity, value, type, visible, note) VALUES ('INFRASSCANFIELD_TOKEN_LIFETIME_DAYS',	'__ENTITY__', '30',  'chaine', '0', 'InfraSScanField module - X-IFS-Token validity in days');
INSERT INTO llx_const (name, entity, value, type, visible, note) VALUES ('INFRASSCANFIELD_MAX_UPLOAD_SIZE_MB',	'__ENTITY__', '20',  'chaine', '0', 'InfraSScanField module - Max upload size per file in MB');
INSERT INTO llx_const (name, entity, value, type, visible, note) VALUES ('INFRASSCANFIELD_LOG_RETENTION_DAYS',	'__ENTITY__', '0',   'chaine', '0', 'InfraSScanField module - Scan log retention in days (0 = unlimited)');
INSERT INTO llx_const (name, entity, value, type, visible, note) VALUES ('INFRASSCANFIELD_DEFAULT_SCAN_DPI',	'__ENTITY__', '200', 'chaine', '0', 'InfraSScanField module - Default scan DPI (150/200/300)');
INSERT INTO llx_const (name, entity, value, type, visible, note) VALUES ('INFRASSCANFIELD_PDF_COMPRESSION',	'__ENTITY__', 'medium', 'chaine', '0', 'InfraSScanField module - PDF compression level (low/medium/high)');
INSERT INTO llx_const (name, entity, value, type, visible, note) VALUES ('INFRASSCANFIELD_LICENSE_KEY',		'__ENTITY__', '',    'chaine', '0', 'InfraSScanField module - License key (Phase 4)');
INSERT INTO llx_const (name, entity, value, type, visible, note) VALUES ('INFRASSCANFIELD_LICENSE_MAX_USERS',	'__ENTITY__', '0',   'chaine', '0', 'InfraSScanField module - Max active users authorized by license (0 = unlimited - Phase 1 stub)');

SET FOREIGN_KEY_CHECKS = 1;
