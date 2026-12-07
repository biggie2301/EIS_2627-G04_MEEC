# Courier Management System (CMS) — Enterprise Information Systems (EIS)

> **Course:** Mestrado em Engenharia Eletrotécnica e de Computadores (MEEC)  
> **Institution:** Faculdade de Engenharia da Universidade do Porto (FEUP)  
> **Group:** G04  
> **Sprint 2 Submission Deadline:** December 13 at 23:59 (Moodle Time)

---

## 1. Project Overview
A web-based Enterprise Information System for courier and logistics management. Sprint 1 delivered the requirements, the conceptual ER model and a static prototype. **Sprint 2 turns the prototype into a dynamic web application**: a MySQL/MariaDB database managed in phpMyAdmin, object-oriented PHP on the server, and a strict **3-tier architecture**.

| Tier | Where | What it does |
|---|---|---|
| **Presentation** | `public_html/` (HTML, CSS, JavaScript, Leaflet.js maps) | Shows the pages and calls the API with `fetch()` (`js/api.js`). Never touches the database. |
| **Business Logic (BLL)** | `app/bll/controllers/` + `app/bll/services/` | Controllers receive the API requests and check the user's role; services apply the business rules (pricing, capacity, dispatch, payments…). |
| **Data Access (DAL)** | `app/dal/` | The only place with SQL. Every query is a PDO prepared statement, so SQL injection is impossible. |

A request travels: page → `public_html/api/index.php` → `Router` → Controller → Service → DAO → MySQL, and the JSON answer comes back the same way.

---

## 2. Repository Structure

```
EIS_2627-G04_MEEC/
├── README.md
├── database/
│   └── cms.sql                 Physical schema + sample data (import in phpMyAdmin)
├── docs/                       Requirements, use cases, sketches, ER model + diagram
├── public_html/                ── PRESENTATION (the website root)
│   ├── index.html, login.html, team.html, client.html, courier.html, staff.html, admin.html
│   ├── css/  img/
│   ├── js/
│   │   ├── api.js              fetch() helper used by every page (CMS.api.get / post / …)
│   │   ├── status.js           order statuses: label, colour, timeline step (CMS.status)
│   │   └── <page>.js           each page's own script
│   └── api/
│       ├── .htaccess           sends every /api/... request to index.php
│       └── index.php           API front controller
├── app/                        ── SERVER CODE (not reachable from the browser)
│   ├── bootstrap.php           config, class autoloader, session
│   ├── config/
│   │   └── config.example.php  copy to config.php (your local settings, not on GitHub)
│   ├── core/                   Database (PDO), Router, Controller, Request, Response,
│   │                           Auth (session + roles), Validator, HttpClient (OSRM, MockGateway)
│   ├── bll/
│   │   ├── controllers/        one controller per API resource (OrdersController → /api/orders)
│   │   └── services/           business rules
│   └── dal/                    one DAO per table group (all the SQL)
├── storage/                    Uploaded files: e-POD signatures/photos, vehicle documents, WP5 codes
└── nbproject/                  Apache NetBeans PHP project
```

`app/`, `storage/` and `database/` each have an `.htaccess` with `Require all denied`, so Apache never serves their files directly.

---

## 3. How to run the project

The app must be opened **through Apache** (`http://localhost/...`). Opening the `.html` files directly from the disk (`file:///...`) does not work: PHP does not run and the map tiles are blocked by OpenStreetMap. The pages show a red warning if that happens.

### 3.1 Install (once per computer)
1. **XAMPP for Windows 8.5.x** (apachefriends.org), installed in `C:\xampp` with Apache, MySQL, PHP and phpMyAdmin.
2. In the XAMPP Control Panel, click **Start** for **Apache** and **MySQL** (both turn green).
3. **PHP timezone:** XAMPP Control Panel → Apache **Config** → **PHP (php.ini)** → set `date.timezone=Europe/Lisbon` → save → Stop and Start Apache.
4. **Git** and **Apache NetBeans** (Tools → Options → PHP → PHP interpreter: `C:\xampp\php\php.exe`).

### 3.2 Get the code
```bash
cd C:\xampp\htdocs
git clone https://github.com/biggie2301/EIS_2627-G04_MEEC.git
```
Keep the folder name `EIS_2627-G04_MEEC`. In NetBeans: **File → Open Project** → `C:\xampp\htdocs\EIS_2627-G04_MEEC`.

### 3.3 Create the database
1. Open `http://localhost/phpmyadmin/`.
2. On the main page (no database selected) click **Import** → **Choose file** → `database/cms.sql` → **Import**.
3. The database `cms_g04` appears on the left with 13 tables and a view.

The script deletes and recreates the database. **Import it again every time `database/cms.sql` changes** (after a `git pull`).

### 3.4 Local configuration (optional for most work)
Copy `app/config/config.example.php` to `app/config/config.php`. Without it the app uses the example file, which works with a default XAMPP (MySQL user `root`, no password). `config.php` is needed for the MockGateway payments: paste the team's slug and `sk_test_` key there. **Never commit `config.php`.**

### 3.5 Open the app
- App: `http://localhost/EIS_2627-G04_MEEC/public_html/`
- Setup check: `http://localhost/EIS_2627-G04_MEEC/public_html/api/status` → must show `"database": "connected"` and the row count of each table.
- External APIs check: `.../api/status?external=1` → OSRM reachable, MockGateway key configured.

### 3.6 Demo accounts (password `demo123` for all)

| Role | Email |
|---|---|
| Administrator | `admin@cms.pt` |
| Staff | `staff@cms.pt` |
| Courier | `courier@cms.pt` (Miguel Santos) · `sofia.courier@cms.pt` |
| Client | `client@cms.pt` (Carla Rodrigues) · `joao.client@cms.pt` · `marta.client@cms.pt` |

Couriers `tiago.courier@cms.pt` and `ines.courier@cms.pt`, and staff `joana.staff@cms.pt` and `pedro.staff@cms.pt`, are waiting for validation.

---

## 4. API conventions (for the team)
- **URL → controller:** `/api/orders/...` is handled by `app/bll/controllers/OrdersController.php`; each controller lists its own routes in `routes()`. New resource = new controller file, no shared route file to edit.
- **Answers are JSON.** Errors are `{"error": "message", "fields": {...}}` with an HTTP status (401 not logged in, 403 wrong role, 404, 409, 422 invalid data, 502 external API failed).
- **Frontend:** use `CMS.api.get/post/patch/del/upload` from `js/api.js`, and `CMS.status` from `js/status.js` for status names and badge colours.
- **Validation** happens in the browser (convenience) **and** in PHP with `Validator` (security).
- **Money and multi-step changes** use `Database::transaction()`, so they are saved completely or not at all.
- External APIs (OSRM, MockGateway) are called from PHP with `HttpClient`, never from the browser.

---

## 5. Core System Requirements & Actors
* **Clients:** register products, place orders with origin and destination GPS coordinates, pay them through MockGateway (WP1), follow every order (past and present) on the Orders page, and settle Return-to-Origin fees (WP4).
* **Couriers:** register vehicles, receive dispatch offers with a 60-second window (WP3), pool several orders into one route within the vehicle type's capacity with an OSRM multi-stop map (WP2), move orders through `Initiated → In Progress → Completed`, re-weigh parcels at pickup (WP4), and submit the e-POD with the recipient's delivery code (WP5).
* **Staff:** validate courier accounts and approve vehicles (valid insurance and inspection documents), with alerts for updated or expired documents.
* **Administrators:** validate staff, set the pricing parameters, see the analytics dashboard (orders by status, revenue by month, delivery speed, RTO rate, couriers, vehicles by type) and import/export CSV data.
* **Visitors (not logged in):** see the public numbers on the Home page (routes completed today, couriers, vehicles by type).

---

## 6. Technical Stack
* **Frontend:** HTML5, CSS3, JavaScript, Leaflet.js + OpenStreetMap tiles, OSRM routes.
* **Backend:** PHP 8 (object-oriented), PDO, sessions, cURL.
* **Database:** MySQL / MariaDB (XAMPP), managed with phpMyAdmin.
* **External APIs:** OSRM (road distance and routes), MockGateway (virtual payments).
* **Version control:** Git and GitHub (`EIS_2627-G04_MEEC`).

---

## 7. Deliverables (Sprint 2)
A single `.zip` submitted by the team leader on Moodle with:
1. PHP/HTML/CSS/JS 3-tier source code with sample test data.
2. `database/cms.sql` — physical database script with the schema and sample data inserts.
3. Self and hetero evaluation (official Moodle template).
4. Academic Report in `.pdf` (official Moodle template).
