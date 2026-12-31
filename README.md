# AHASS Assist — web version (PHP + MySQL)

Workshop administration for Honda AHASS: registration → Service Advisor → Mechanic →
Final Inspector → Billing, plus Partmen (spareparts). Runs on localhost, works in any
browser on PC and phone (responsive, no app install).

## Requirements
- XAMPP (or Laragon/WAMP) with **PHP 8.1+** and **MySQL/MariaDB**
- Nothing else. Bootstrap is bundled locally, so it works without internet.

## Setup (XAMPP, ~3 minutes)
1. Copy this folder to `C:\xampp\htdocs\ahass` (the folder name becomes the URL).
2. Start **Apache** and **MySQL** in the XAMPP control panel.
3. Open http://localhost/phpmyadmin → **Import** → choose `database/schema.sql` → Go.
   Then import `database/seed.sql` the same way.
4. Open **http://localhost/ahass/** and log in.

If your MySQL root has a password, or the folder lives elsewhere, edit `config/config.php`.

### Demo accounts (password for all: `1234` — change before real use)
| Username     | Role(s)                                  |
|--------------|-------------------------------------------|
| `sa01`       | Service Advisor                           |
| `mechanic01` | Mekanik                                   |
| `fi01`       | Final Inspector                           |
| `partmen01`  | Partmen                                   |
| `demo01`     | all four (use "Ganti Role" in the top menu) |

### Opening it from phones / other PCs
Find the server PC's LAN IP (`ipconfig`), then browse to `http://<that-ip>/ahass/`
from any device on the same Wi-Fi. Allow Apache through the Windows firewall if prompted.

## What is built so far
- Real login (hashed passwords), per-user roles, role switching, logout
- Role-based access: a page for one role cannot be opened with another role
- Home dashboard per role, with a live count
- **Registration** (plate check, atomic daily queue number, validation)
- **SA queue list** (waiting motors)

## Security notes
Prepared statements everywhere (SQL injection), all output escaped (XSS), CSRF token on
every POST, session ID regenerated on login, `config/`, `includes/`, `database/` blocked
from the web by `.htaccess`. Set `APP_DEBUG` to `false` in `config/config.php` for real use.

## Layout
```
config/      settings           includes/   db, auth, helpers, layout
database/    schema.sql, seed   api/        small JSON endpoints
sa/ mechanic/ fi/ partmen/      one folder per role's pages
assets/      css, js, vendor (Bootstrap, offline)
```

## Next modules (tables already exist in schema.sql)
SA PKB form → Mechanic (clock-in, timer, pause log) → Sparepart request/issue/receive →
Final Inspector → Billing → Promo & Sparepart management.
