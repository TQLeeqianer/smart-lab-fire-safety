# XAMPP MariaDB Recovery Record

Date: 2026-08-12

## Diagnosis

- XAMPP was running MariaDB in standalone mode while an automatic Windows
  `mysql` service pointed to the same data directory.
- A second start attempt could not lock `ibdata1` and reported that the file
  must be writable.
- After a clean shutdown, MariaDB also reported a stale/corrupt Aria checkpoint.

## Safety measures

- Verified all 31 `smart_lab_fire_safety` tables with `mysqlcheck` before repair.
- Exported a complete SQL backup to
  `C:\xampp\mysql\backup\smart_lab_fire_safety-20260812-183332.sql`.
- Backed up every Aria table and log to
  `C:\xampp\mysql\backup\aria-recovery-20260812-183656` before repair.
- Did not remove or replace `ibdata1` or any Smart Lab InnoDB table file.

## Repair performed

- Repaired the MariaDB system Aria tables with `aria_chk` while MariaDB was
  stopped.
- Rebuilt the stale Aria checkpoint logs.
- Zerofilled all 24 Aria system tables so they use the current control-file
  identity.
- Confirmed that all 114 tables across all databases pass `mysqlcheck`.
- Confirmed that the repaired startup log contains no errors and that Laravel
  and phpMyAdmin can connect to `smart_lab_fire_safety`.

## Operating rule

Use one MariaDB startup method only. When using the XAMPP Control Panel, do not
also start the Windows `mysql` service against the same data directory.

The Windows `mysql` service was still registered as `Automatic` after recovery.
Changing or uninstalling that service requires an administrator action that was
not available to the repair process. In the elevated XAMPP Control Panel, click
the green service check mark beside MySQL once to unregister the service, then
use only the MySQL Start/Stop button in XAMPP.
