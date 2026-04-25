--	/************************************************
--	* Copyright (C) 2026	Lucky Rousse - <luckaroussel98@gmail.com>	InfraS - <https://www.infras.fr>
--	*
--	* This program is free software: you can redistribute it and/or modify
--	* it under the terms of the GNU General Public License as published by
--	* the Free Software Foundation, either version 3 of the License, or
--	* (at your option) any later version.
--	*
--	* This program is distributed in the hope that it will be useful,
--	* but WITHOUT ANY WARRANTY; without even the implied warranty of
--	* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
--	* GNU General Public License for more details.
--	*
--	* You should have received a copy of the GNU General Public License
--	* along with this program.  If not, see <http://www.gnu.org/licenses/>.
--	************************************************/

--	/************************************************
--	*	\file		./infrasscanfield/sql/llx_infrasscanfield_device.sql
--	*	\ingroup	InfraS
--	*	\brief		Mobile devices registered against the InfraSScanField app
--	************************************************/

CREATE TABLE llx_infrasscanfield_device (
	rowid			INT				NOT NULL AUTO_INCREMENT PRIMARY KEY,
	entity			INT				NOT NULL DEFAULT 1,
	fk_user			INT				NOT NULL,
	device_uuid		VARCHAR(64)		NOT NULL,
	platform		VARCHAR(16)		NOT NULL,
	app_version		VARCHAR(32)		NULL,
	push_token		VARCHAR(255)	NULL,
	last_seen		DATETIME		NULL,
	date_creation	DATETIME		NOT NULL,
	tms				TIMESTAMP		NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	active			TINYINT(1)		NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
