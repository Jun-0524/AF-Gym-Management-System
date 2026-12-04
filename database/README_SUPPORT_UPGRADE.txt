SUPPORT CENTER | OPTIONAL UPDATE FOR EXISTING LOCAL INSTALLS

For an existing AF Gym V2 database that is missing support_tickets/support_messages:
1. Back up your current SQL and uploaded pictures.
2. In phpMyAdmin, select af_gymmanagement_v2_db.
3. Import database/support_upgrade.sql (CREATE TABLE IF NOT EXISTS).
4. Use the latest PHP files and open contact_admin.php / admin/support_messages.php.

New installations from install_fresh.sql already include these support tables.
Never import a fresh-install SQL script over live production or demo data.
