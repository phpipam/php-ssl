ALTER TABLE `hosts`
    ADD COLUMN `kex_group` varchar(64) DEFAULT NULL AFTER `tls_version`,
    ADD COLUMN `kex_pq` tinyint(1) DEFAULT NULL AFTER `kex_group`;
