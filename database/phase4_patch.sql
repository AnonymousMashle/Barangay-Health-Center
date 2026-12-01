-- ============================================================================
-- File: database/phase4_patch.sql
-- ONLY needed if you ALREADY imported barangay_health.sql before Phase 4.
-- (A fresh import of the new barangay_health.sql already contains this.)
--
-- How to run: phpMyAdmin > click "barangay_health" on the left > SQL tab >
-- paste this file > Go. It is safe to run twice.
-- ============================================================================

USE barangay_health;

-- New permission: verify resident account registrations
INSERT IGNORE INTO permissions (code, module, description)
VALUES ('account.verify', 'accounts', 'Verify resident account registrations and link them to resident records');

-- Give it to the Administrator and the BHW
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r JOIN permissions p ON p.code = 'account.verify'
WHERE r.name IN ('admin', 'bhw');
