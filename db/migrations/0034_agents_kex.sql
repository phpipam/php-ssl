ALTER TABLE `agents`
    ADD COLUMN `kex_ok` tinyint(1) DEFAULT NULL AFTER `version`,
    ADD COLUMN `kex_error` varchar(255) DEFAULT NULL AFTER `kex_ok`;
