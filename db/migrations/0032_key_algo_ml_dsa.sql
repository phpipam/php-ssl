ALTER TABLE `csrs`
    MODIFY COLUMN `key_algo` enum('RSA','EC','ML-DSA') NOT NULL DEFAULT 'RSA';
ALTER TABLE `csr_templates`
    MODIFY COLUMN `key_algo` enum('RSA','EC','ML-DSA') NOT NULL DEFAULT 'RSA';
