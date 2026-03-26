# Lumière Restaurant Website
## Setup Guide

### Files
| File | Purpose |
|------|---------|
| `index.html` | Full front-end (all 6 pages) |
| `reserve.php` | Reservation form → MySQL + email |
| `contact.php` | Contact form → email |

---

### Front-End Only (No PHP)
Simply open `index.html` in any browser. All 6 pages, the interactive menu,
gallery lightbox, and form validation work entirely in the browser.

---

### Full Stack (with PHP backend)

**Requirements:** PHP 8.0+, MySQL 5.7+ / MariaDB 10.4+

1. **Copy all files** to your web server's document root (e.g. `/var/www/html/lumiere/`).

2. **Create the database:**
   ```sql
   CREATE DATABASE lumiere_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   The `reservations` table is auto-created on first booking if your DB user has CREATE privilege.

3. **Configure `reserve.php`** — edit the `$config` array:
   ```php
   $config = [
       'db_host'     => 'localhost',
       'db_name'     => 'lumiere_db',
       'db_user'     => 'YOUR_DB_USER',
       'db_pass'     => 'YOUR_DB_PASS',
       'admin_email' => 'reservations@yourdomain.com',
       'from_email'  => 'noreply@yourdomain.com',
       'from_name'   => 'Lumière Restaurant',
   ];
   ```

4. **Wire up the forms** — in `index.html`, update `submitReservation()` to POST to `reserve.php`:
   ```js
   // In submitReservation(), replace the setTimeout with:
   const res = await fetch('reserve.php', {
     method: 'POST',
     headers: { 'Content-Type': 'application/json' },
     body: JSON.stringify({ fname, lname, email, phone, date, time, guests, occasion, notes })
   });
   const json = await res.json();
   showToast(json.message);
   ```

5. **Visit** `http://your-server/lumiere/index.html`

---

### Features
- **Home** — Hero, feature bar, about section, testimonials, footer
- **Menu** — Tabbed menu cards with hover effects and dish imagery
- **About** — Story, team section
- **Gallery** — Masonry grid with lightbox popup (keyboard navigation: ← → Esc)
- **Reservations** — Validated form with date range, PHP stores to MySQL & sends emails
- **Contact** — Contact form with auto-reply

### Responsive Breakpoints
- Desktop: 1024px+
- Tablet: 768–1024px
- Mobile: <768px (hamburger nav)
