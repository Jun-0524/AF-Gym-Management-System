# Security & privacy notice

This repository deliberately excludes:

- `db.php` and environment-specific database credentials
- Database exports containing users, password hashes, wallet/booking history, or private support messages
- Preset local testing accounts
- User-uploaded trainer profile photos and article cover images

A clean installation must use `db.example.php`, `database/install_fresh.sql`, and the CLI-only `create_admin.php` bootstrap. Never publish real member, trainer, transaction or support records.

This application is an academic portfolio prototype. Do not expose a local XAMPP server to the internet or connect payment services without a separate security review and production hardening.

If you discover a vulnerability, report it privately to the repository maintainer rather than creating a public issue with exploit details or credentials.
