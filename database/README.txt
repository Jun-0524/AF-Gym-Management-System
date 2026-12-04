AF GYM | PUBLIC REPOSITORY DATABASE GUIDE

NEW INSTALL:
1. Import install_fresh.sql into a NEW EMPTY database server using phpMyAdmin.
2. It creates af_gymmanagement_v2_db, all required tables and only standard membership plans.
3. NO PRESET USERS OR PASSWORDS are included.
4. Copy ../db.example.php to ../db.php and configure local connection settings.
5. Run php create_admin.php from the project root in a trusted terminal.
6. Create Trainer accounts from Admin; Members can register normally.

EXISTING LOCAL INSTALL:
- Back up existing SQL and image files first.
- Do not import install_fresh.sql over an existing populated database.
- support_upgrade.sql is only needed if Support Center tables are absent.

This public version intentionally excludes database exports and all user records.
