# StageX Theatre Booking Site (A6)

StageX is a simple theatre booking system built with plain PHP, Bootstrap and MySQL.  It follows a lightweight MVC pattern and uses stored procedures for **all** database operations.  Version **A6** builds upon the A5 release by aligning the customer seat selection page with the administrator view and introducing an automatic payment expiry mechanism.  In both admin and customer views, the seating map now preserves blank spaces for missing seats and uses the **real seat numbers** defined in the database.  A new routine automatically expires pending payments after 15 minutes, cancels the associated booking and frees up seats.  All data‑access logic lives in MySQL routines; no inline SQL remains in the PHP code.

## Features

* Guests can browse plays and performances without logging in.
* Customers can register, verify their email via a six‑digit OTP, select seats for a performance, view an order summary and pay via VNPay.
* Administrators can create theatres with any number of rows and columns, assign seat categories and approve theatres once the seating map is finalised.
* Theatres are created in a **pending** state (`Chờ xử lý`).  Pending theatres cannot be selected when creating performances.  Once approved, a theatre becomes **active** (`Đã hoạt động`) and may host performances.
* The seating grid supports “holes” (missing seats) within a row.  When seats are removed from a row by leaving their category unassigned, remaining seats in that row are renumbered contiguously.  The new `real_seat_number` column stores this renumbered position (e.g. seat A3 becomes A1 if seats A1–A2 do not exist).
* Each performance maintains its own seat state in the new `seat_performance` table.  When a performance is created the system copies all seats from the selected theatre into `seat_performance` with status `trống`; tickets update this table to `đã đặt` to lock seats on a per‑performance basis.

## Database routines

All queries are encapsulated in MySQL stored procedures defined in `stagex_1_db.sql`.  Version **A2** introduces significant changes to the schema and routines:

* **Seating schema** – the `seats` table no longer stores a status.  Instead it now includes a `real_seat_number` column.  When seat categories are assigned or cleared via `proc_update_seat_category_range`, the procedure recalculates contiguous seat numbers for each row and sets `real_seat_number = 0` for seats without a category.
* **Theatre status** – the `theaters` table now has a `status` column (`Chờ xử lý` or `Đã hoạt động`).  New theatres are inserted with status `Chờ xử lý`.  Use the routine `proc_approve_theater` to change the status to `Đã hoạt động` after validating the seating map.
* **Per‑performance seat state** – the new `seat_performance` table stores seat availability for each performance.  When `proc_create_performance` is called it inserts the performance and immediately copies all seats for the selected theatre into `seat_performance` with status `trống`.  Booking tickets updates this table to `đã đặt`.
* **`proc_create_theater`** – now inserts the theatre in a pending state and generates seats with `real_seat_number` equal to the physical seat number.
* **`proc_update_seat_category_range`** – assigns or clears seat categories for a range and recalculates `real_seat_number` values for that row.  Seats without categories get `real_seat_number = 0`.
* **`proc_create_performance`** – creates a performance and populates `seat_performance` for it.
* **`proc_approve_theater`** – updates the theatre status to `Đã hoạt động`.  Additional checks should be performed in application code to ensure that no entire rows or columns are left without seats before calling this procedure.
* Existing routines such as `proc_get_seats_for_theater` have been updated to return the new `real_seat_number` column.  All controllers and models have been updated to call these procedures exclusively.  Fallback `SELECT` statements and direct `UPDATE` statements have been removed.

### Importing the database

When deploying the database, import `stagex_1_db.sql` via phpMyAdmin or the MySQL CLI.  Ensure your MySQL user has permission to create routines.  The SQL file defines tables, seed data and all stored procedures necessary for the application.  The sample data for bookings, tickets and payments has been removed to simplify the schema migration.

## Changes in this revision

This **A6** release introduces two key enhancements on top of the A5 workflow:

* **Unified seat layout for customers and administrators** – the customer seat map now mirrors the administrative seat plan.  When browsing seats for a performance, customers see blank spaces where seats do not exist.  These gaps are preserved to maintain the physical layout of the theatre, and seat labels use the contiguous `real_seat_number` values.  Only seats with a category can be selected; blank cells are non‑interactive.

* **Automatic payment expiry** – a new stored procedure `proc_expire_pending_payments` cancels any payments that remain in the `Đang chờ` (pending) state for longer than 15 minutes.  The routine updates the payment status to `Thất bại`, marks the corresponding booking as `Đã hủy`, cancels any tickets and resets the seat status in `seat_performance` to `trống`.  The `Payment` model exposes `expirePendingPayments()`, and controllers call this method before rendering the seat selection or payment page to ensure stale transactions are purged.

In addition, this revision carries forward all improvements from A5:

* The `seats` table has been redefined.  The `status` field has been removed and a new `real_seat_number` column added.  The sample data has been updated to include seats for only the three active theatres.  Seats are generated by stored procedures instead.
* A new `seat_performance` table models seat availability per performance.  Performances created through `proc_create_performance` automatically populate this table.
* The `theaters` table now includes a `status` field to indicate whether a venue is pending approval or active.  `proc_create_theater` sets this field to `Chờ xử lý`.
* Seat category updates are handled exclusively by `proc_update_seat_category_range`, which now recalculates `real_seat_number` values on each change.
* A minimal approval routine, `proc_approve_theater`, sets the theatre status to `Đã hoạt động`.  The admin interface should only allow creating performances in active theatres.  The `PerformanceAdminController` filters the theatre list accordingly.
* Data inserts for `bookings`, `payments` and `tickets` tables have been commented out to avoid conflicts with the new seat mapping.  These tables remain empty when the schema is imported.
* Existing controllers and models have been adjusted to filter pending theatres from the performance creation drop‑down and to work with the updated stored procedures.

* The administrator seat map now leverages `real_seat_number` for its labels.  Seats without a category (representing gaps in the physical grid) display a blank cell, and numbered seats reflect their contiguous numbering.  This makes it easy for administrators to see how the seating will appear to customers once the theatre is approved.

While the underlying schema and routines now support dynamic row/column adjustments and theatre approval, the user interface has only been partially updated.  Further enhancements may be required to provide inputs for adding/removing rows and columns and to perform validation before approval.

## Setup

1. Create a database named `stagex_db` in your MySQL server.
2. Import `stagex_db.sql` to create the schema, seed data and routines.
3. Configure your environment in `config/config.php`, `config/vnpay.php` and `config/mail.php`.
4. Deploy the contents of the `public/` directory to your web server (e.g. Apache `htdocs`).
5. Access the site via `public/index.php`.

Enjoy StageX!