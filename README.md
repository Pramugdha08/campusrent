# CampusRent — Campus Rental & Marketplace Platform

CampusRent is a web-based campus marketplace that allows students to list, discover, rent, and purchase items within their college community. It provides a centralized platform for managing item listings, rental requests, purchases, virtual coin transactions, and item handovers.

The project is developed using PHP and MySQL with a modular MVC architecture.

## 1. Project Objectives

- Provide students with a common platform to rent and purchase items.
- Allow students to list their own items for rent, sale, or both.
- Simplify communication and coordination between item owners and interested students through structured transaction workflows.
- Maintain transparent rental and purchase records.
- Manage virtual coins for rental deposits and purchases.
- Provide secure handover verification between transaction participants.

## 2. Features

### User Authentication
- Student registration and login.
- Password hashing and session-based authentication.
- Unique email and USN validation.
- Authenticated dashboard and navigation.

### Marketplace Management
- Browse available items.
- Search listings and filter by category.
- View item details and pricing.
- Add new item listings.
- Edit and delete your own listings.
- Upload item images.
- Support for rental, purchase, and combined listings.

### Rental Management
- Send rental requests to item owners.
- Accept or reject rental requests.
- Validate rental dates and prevent overlapping active rentals.
- Hold virtual coins when a rental is accepted.
- Schedule item handovers.
- Cancel eligible rental requests.
- Track rental status.
- Support a two-step return process: renter marks the item returned, and owner confirms receipt.

### Purchase Management
- Purchase available items using virtual coins.
- Deduct coins from the buyer and credit the seller.
- Cancel eligible purchases and process refunds.
- Schedule and verify purchase handovers.
- Update purchase and item statuses after successful handover.

### Virtual Coin Management
- Initial coin grant upon registration.
- View current coin balance.
- View paginated coin transaction history.
- Hold and release coins for rentals.
- Process purchase debits and credits.
- Handle eligible refunds.
- Maintain an auditable transaction ledger and prevent duplicate transactions.

### Campus Handover Management
- Schedule a meeting location, date, and time.
- Generate a unique six-character handover verification code.
- Show the code only to the authorized renter or buyer.
- Allow the owner or seller to verify the code.
- Prevent unauthorized and repeated verification.
- Track handover verification status.

### Database and Transaction Management
- Shared PDO database connection.
- Transaction handling and nested savepoint support.
- Foreign key and unique constraints.
- Database-level integrity checks and triggers.
- Protection against invalid coin balances and duplicate operations.

## 3. Technology Stack

| Layer | Technologies |
|---|---|
| Backend | PHP 8 |
| Database | MySQL / MariaDB |
| Database Access | PDO |
| Frontend | HTML5, CSS3, JavaScript |
| Styling | Custom CSS |
| Local Development | XAMPP |
| Database Administration | phpMyAdmin |
| Version Control | Git and GitHub |
| Architecture | Model-View-Controller (MVC) |

## 4. System Architecture

CampusRent follows a layered MVC architecture.

```text
                 User / Browser
                       |
                       v
                Public Entry Points
                       |
                       v
                   Controllers
                       |
                       v
                    Services
                       |
                       v
                  Repositories
                       |
                       v
                 Database Layer
                       |
                       v
                 MySQL / MariaDB
```

**Responsibilities of each layer:**

- **Views:** Display application pages and forms.
- **Controllers:** Handle incoming requests and coordinate application operations.
- **Services:** Implement business rules and transaction workflows.
- **Repositories:** Handle database queries and persistence.
- **Database Layer:** Manage PDO connections and database transactions.

## 5. Database Design

The project uses a MySQL/MariaDB relational database.

The database contains nine main tables:

| Table | Purpose |
|---|---|
| `students` | Student accounts and coin balances |
| `categories` | Item categories |
| `items` | Marketplace listings |
| `rental_requests` | Rental request records |
| `rentals` | Rental transaction records |
| `purchases` | Purchase transaction records |
| `handovers` | Handover details and verification |
| `coin_transactions` | Virtual coin transaction ledger |
| `notifications` | Student notifications |

The database includes foreign keys, unique constraints, indexes, integrity checks, and triggers to maintain data consistency.

Eight reference item categories are seeded during database setup.

**Database schema:** `database/campusrent.sql`

## 6. Project Modules and Team Contributions

The project was developed collaboratively and integrated into one application.

| Module | Responsibilities |
|---|---|
| Member 1 | User authentication, profile-related functionality and utilities |
| Member 2 | Item listing, marketplace browsing, categories and search |
| Member 3 | Rental management and purchase management |
| Member 4 | Database foundation, virtual coin management and campus handover management |

All modules use shared database contracts, repositories, services, and domain models.

## 7. Installation and Local Setup

### Prerequisites

- Windows, Linux, or macOS
- XAMPP
- PHP 8 or later
- MySQL or MariaDB
- Git
- Web browser

### Step 1: Clone the Repository

```bash
git clone --branch integration/member1-auth --single-branch https://github.com/Pramugdha08/campusrent.git
```

Alternatively, download the repository as a ZIP file from GitHub.

### Step 2: Move the Project into XAMPP

For Windows, place the project folder inside:

```text
C:\xampp\htdocs\campusrent
```

### Step 3: Start XAMPP

1. Open XAMPP Control Panel.
2. Start Apache.
3. Start MySQL.

### Step 4: Import the Database

1. Open phpMyAdmin:

   `http://localhost/phpmyadmin`

2. Select the Import option.
3. Choose:

   `database/campusrent.sql`

4. Click Go to import the database.

The SQL file creates the `campusrent` database, its tables, constraints, triggers, and reference categories.

### Step 5: Check Database Configuration

Open:

`config/database.php`

The default XAMPP configuration is:

```php
Host:     127.0.0.1
Port:     3306
Database: campusrent
Username: root
Password: (empty by default)
```

Update the configuration if your local MySQL credentials are different.

### Step 6: Check Application URL

Open:

`config/app.php`

Set the base URL according to your local XAMPP configuration.

For the default Apache port:

```text
/campusrent/public
```

If Apache uses a custom port, include that port in the browser URL.

### Step 7: Run the Application

Open:

```text
http://localhost/campusrent/public/
```

You can now register a student account, log in, and explore CampusRent.

## 8. Automated Testing

The project includes automated test suites for database operations, coin management, handover workflows, rental management, and purchase management.

Run the following commands from the project root:

**Member 4 tests — Database, Coins and Handovers**

```bash
php tests/run_tests.php
```

**Member 3 tests — Rental and Purchase workflows**

```bash
php tests/test_member3.php
```

**Member 2 tests — Marketplace**

```bash
php tests/marketplace_tests.php
```

The test suites use a MySQL/MariaDB database to verify application behavior.

### Latest Recorded Test Results

| Test Suite | Passed | Failed |
|---|---:|---:|
| Member 4 | 28 | 0 |
| Member 3 | 14 | 0 |
| Member 2 | 9 | 0 |
| **Total** | **51** | **0** |

These results reflect the recorded test runs during project integration.

## 9. Security and Data Integrity

CampusRent incorporates the following safeguards:

- Password hashing.
- Session-based authentication.
- CSRF protection for protected operations.
- Prepared statements through PDO.
- Role and ownership checks.
- Foreign key constraints.
- Database transactions and rollback handling.
- Duplicate transaction prevention.
- Non-negative coin balance enforcement.
- Coin ledger immutability.
- Restricted access to handover verification codes.
- Validation of transaction status transitions.

## 10. Current Scope and Limitations

CampusRent uses virtual coins within the application. It does not implement real-money payment processing.

The platform focuses on campus item listings, rentals, purchases, coin transactions, and physical handover coordination.

The current project does not include integrated delivery services, GPS tracking, or real-time chat.

## 11. Future Enhancements

Potential improvements include:

- Online deployment and public demo access.
- Improved notification functionality.
- Enhanced mobile responsiveness.
- Additional user profile features.
- More extensive end-to-end testing.
- Improved reporting and administrative tools.

## 12. Repository

**GitHub:** https://github.com/Pramugdha08/campusrent

**Integrated Branch:** `integration/member1-auth`

The integrated branch contains the combined implementation of all four members' modules.

---

## Acknowledgement

CampusRent was developed as a collaborative academic project. The project demonstrates the integration of PHP, MySQL, database management, MVC architecture, transaction processing, and collaborative software development.