# Gym Management System

A database-backed website for running a gym: members register, log in, manage memberships, book trainer
appointments, create workout plans and record test payments. Administrators manage trainers and equipment and
view summary reports.

- **Database:** MySQL (`gym_db`, 12 tables). Schema in `backend/create.sql`, sample data in `data/*.csv`
  loaded by `backend/load.sql`.
- **Backend:** plain PHP 8.1+ with PDO. Each file in `backend/` is a JSON endpoint.
- **Frontend:** static HTML, CSS and JavaScript in `frontend/`. Pages call the backend with `fetch`.

## Requirements

- PHP 8.1 or newer with the `pdo_mysql` and `mbstring` extensions enabled in `php.ini`
- MySQL 8 (installed locally, or in Docker as shown below)

## Setup

### 1. Start MySQL

With Docker:

```powershell
docker run -d --name gym-mysql -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=gym_db -p 3306:3306 mysql:8 --local-infile=1
```

Later, use `docker start gym-mysql` to start it again.

### 2. Create the tables and load the sample data

Run these from the project root, because `load.sql` reads `data/*.csv` using relative paths.

With a local MySQL client:

```powershell
mysql -u root -p --local-infile=1 -e "SET GLOBAL local_infile=1; CREATE DATABASE IF NOT EXISTS gym_db;"
Get-Content backend\create.sql, backend\load.sql | mysql -u root -p --local-infile=1 gym_db
```

With the Docker container (no local MySQL client needed):

```powershell
docker exec gym-mysql mkdir -p /work
docker cp backend gym-mysql:/work/backend
docker cp data gym-mysql:/work/data
docker exec gym-mysql sh -c "cd /work && mysql -uroot -proot -e 'SET GLOBAL local_infile=1' && cat backend/create.sql backend/load.sql | mysql -uroot -proot --local-infile=1 gym_db"
```

To reset to the sample data, drop and recreate the database first:
`DROP DATABASE gym_db; CREATE DATABASE gym_db;`

### 3. Run the website

```powershell
$env:DB_USER = 'root'; $env:DB_PASS = 'root'; php -S localhost:8000 backend/router.php
```

Open <http://localhost:8000>. `backend/router.php` sends `/backend/*.php` requests to the API and serves
everything else from `frontend/`.

## Demo accounts

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@example.test` | `AdminDemo#2026` |

These are demo values for local testing only. Sample members `maya@example.test` and `leo@example.test` have
their own sample memberships, appointments and payments. To try the member pages from scratch, register a new
account on the Register page.

## Features and where they are

| Page | Create | Read | Update | Delete |
|---|---|---|---|---|
| Register / Login / Logout | New member account | Login checks email and password hash | — | Logout ends the session |
| Membership | Subscribe to a plan | Membership history | Upgrade, renew, cancel, auto-renew | — |
| Appointments | Book a trainer session (overlap check) | Your appointments | — | Delete an appointment |
| Workouts | Create a workout plan | Your workout plans | — | Delete a workout plan |
| Payments | Record a test payment | Transaction history | — | — |
| Admin | Add a trainer, add equipment | Equipment list and reports | Change equipment status | Delete equipment |

**Reports** (Admin page) use `GROUP BY` with `COUNT` and `SUM`:

- Revenue by membership plan (memberships, payments, total revenue)
- Appointments per trainer (total and still scheduled)
- Equipment by status

## Security and validation

- **SQL injection:** every query that uses user input is a prepared statement with `?` placeholders
  (for example `backend/login.php`). `backend/db.php` turns off emulated prepares, so MySQL receives the SQL
  and the values separately.
- **Passwords** are stored as bcrypt hashes (`password_hash` / `password_verify`).
- **Input validation:** the browser checks required fields and lengths, and every endpoint checks again on the
  server. Bad input gets a clear message (HTTP 422). Conflicts, such as a duplicate email or a double-booked
  trainer, get HTTP 409.
- **Authorization:** members can only see and delete their own records (`WHERE ... AND MemberId = ?`), and the
  Admin endpoints require `IsAdmin`.
- **Forged requests:** every change needs a per-session token sent in a request header.
- **XSS:** pages write database values with `textContent`, never as HTML.
