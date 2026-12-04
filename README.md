# AF Gym Management System

**Web-based gym membership, personal training booking and administration platform**

![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![Frontend](https://img.shields.io/badge/Frontend-HTML%20%7C%20CSS%20%7C%20JavaScript-663399)
![Status](https://img.shields.io/badge/Status-Academic%20Project-555555)

> **Portfolio project:** AF Gym brings multiple gym workflows into one role-based PHP/MySQL web application. This repository is a *privacy-safe source-code showcase*: database passwords, private SQL exports, example account credentials and uploaded profile/article photos are deliberately not included.

## Project overview

AF Gym Management System provides one platform for gym administrators, personal trainers and members. It focuses on managing subscriptions, training availability and bookings, virtual-wallet payments, support requests and operational reporting.

### Highlights

- **Role-based access control:** Super Admin, Normal Admin, Trainer and Member dashboards with different permissions.
- **Membership management:** Basic (RM80), Premium (RM150) and VIP (RM250) plans, including plan switching and renewal workflows.
- **Trainer scheduling & booking:** Trainer profiles, available time slots, member booking requests and trainer confirmation/decline workflows.
- **VIP booking benefits:** Two complimentary personal training sessions per membership cycle and priority access to eligible time slots.
- **Virtual wallet:** Simulated top-ups, membership/booking charges and applicable refund or VIP free-session restoration. **No real payment gateway is connected.**
- **Support Center:** Members and trainers send support requests; administrators respond, resolve tickets and trigger in-app notifications.
- **Articles & Fitness Stories:** Administrators manage published fitness content and optional uploaded cover images.
- **Reporting:** Admin analytics and six-sheet Excel (.xlsx) exports for members, trainers, memberships, bookings, wallet transactions and analytics.
- **Responsive interface:** Desktop/mobile layouts and basic session, CSRF, access-control and upload protections.

## User roles

| Role | Representative capabilities |
| --- | --- |
| **Super Admin** | All admin operations; create, edit and deactivate other admin accounts |
| **Normal Admin** | Manage trainers, plans, content, support requests, reporting and read-only wallet oversight |
| **Trainer** | Maintain profile, publish availability, approve/decline bookings and contact admin |
| **Member** | Register, manage membership and virtual wallet, book trainers, see notifications and contact admin |

## Architecture & technologies

- **Backend:** PHP 8.2+ (procedural PHP with reusable helpers), PHP sessions and MySQLi prepared statements
- **Database:** MySQL/MariaDB, foreign keys and transactional payment/booking logic
- **Frontend:** HTML5, CSS3, vanilla JavaScript
- **Local development:** Apache and MySQL via XAMPP
- **Exports:** Native PHP XLSX writer (no Composer package required)

```mermaid
flowchart TD
    A[Member] -->|Book training| B[Booking and payment logic]
    T[Trainer] -->|Set availability and approve| B
    B --> D[(MySQL / MariaDB)]
    D --> N[In-app notifications]
    G[Admin] -->|Manage content, plans and support| D
    G -->|Generate reports| X[Analytics and XLSX Export]
```

## Screenshots

Actual application screenshots have **not** been included in this public package, to prevent private account data appearing online. Add screenshots in `docs/screenshots/` after hiding emails, phone numbers, personal information and any browser/local paths.

Recommended screenshots: homepage, Super Admin dashboard, membership plans, trainer profiles and booking workflow, Support Center and Analytics/Export Reports.

## Local setup (XAMPP)

> **Use a new/empty local database.** The supplied SQL is intentionally schema-only (plus three generic membership plans). It does **not** restore existing users or bookings.

1. Install **XAMPP** with Apache, PHP 8.2+ and MySQL/MariaDB. Start Apache and MySQL.
2. Place/clone this repository at `C:\xampp\htdocs\af_gymmanagement` (the app uses `/af_gymmanagement/` URLs).
3. In phpMyAdmin, **Import** `database/install_fresh.sql` into a *new, empty* local server. The script creates `af_gymmanagement_v2_db` and all required tables, including the Support Center.
4. Copy `db.example.php` to **`db.php`** and edit its connection values if needed (for example, set `$port = 3307;` if MySQL actually listens on 3307). Do **not** commit `db.php`.
5. In **Windows Command Prompt**, navigate to the project directory and create the initial Super Admin via CLI:

   ```bat
   cd C:\xampp\htdocs\af_gymmanagement
   C:\xampp\php\php.exe create_admin.php
   ```

   This one-time tool prompts for an admin name, email and a password you choose; it does not use public default credentials. **The password is visible while typing in the command prompt**, so run it privately.
6. Visit `http://localhost/af_gymmanagement/`, sign in as Super Admin and create trainer accounts via the Admin panel. Members can register through the site.
7. To display actual trainer photos or article covers, upload your own appropriately licensed images through the application.

If you're upgrading an **existing** local installation instead of starting clean, back up your database and photos first, and use `database/support_upgrade.sql` only if you have not already installed the Support Center tables. **Do not import `install_fresh.sql` over a populated database.**

## Demonstration workflow

1. An administrator creates a trainer account and configures membership plans.
2. The trainer completes their profile and publishes an available session.
3. A member registers, adds **virtual** credits and activates a membership.
4. The member books a session. The trainer reviews and confirms the request.
5. The member receives an in-app notification and can review booking/payment history.
6. A member can contact Admin; Admin responds from the Support Inbox.
7. Admin checks Analytics and exports an Excel report.

## Security and project limitations

- Configuration is local to each environment; secrets and any user-uploaded files are excluded from Git.
- Access to role-specific features is checked server-side. SQL access uses prepared statements in relevant user-input flows.
- The virtual wallet is a **simulation** for academic demonstration; it does not process real payments or represent actual business revenue.
- This is a **portfolio / academic implementation**, not a production-audited payment, privacy or security system. Deploying publicly would require a secured host, HTTPS, credential rotation, real payment compliance, hardened backups, and further testing.
- Photos were deliberately omitted because ownership/permission for publishing them in a public repository has not been verified.

## Project structure

```text
af_gymmanagement/
├── admin/              # Admin accounts, trainers, analytics, XLSX, support
├── member/             # Member dashboard, subscriptions, wallet and bookings
├── trainer/            # Trainer profile, availability and booking workflow
├── assets/             # Client-side scripts and placeholder SVGs
├── uploads/            # Empty, protected upload directories
├── database/           # Clean fresh-install SQL and optional support upgrade
├── docs/screenshots/   # Instructions for adding privacy-safe screenshots
├── auth.php            # Role/session enforcement
├── db.example.php      # Example connection config (copy locally to db.php)
├── create_admin.php    # CLI-only initial Super Admin bootstrap
├── contact_admin.php   # Member/Trainer Support Center
├── index.php           # Homepage
└── README.md
```

---

**Project type:** Academic / portfolio application  
**Project name:** AF Gym Management System  
**Source availability:** Public-safe showcase edition; personal data and local files are not bundled.
