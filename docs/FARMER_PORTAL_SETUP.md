# Farmer Portal setup

The Farmer Portal runs inside this website at `/farmer/`. It uses the existing MySQL connection but keeps its own farmer login session and prefixed portal tables. It does not read or write customer accounts or customer orders.

## 1. Back up the website and database

Take a file and database backup before deployment. The portal migration adds tables linked to the existing `farmers` table; it does not change customer, product-catalog, or order tables.

## 2. Apply the database migration

Using the existing site's database in phpMyAdmin, select **Import** and import `migration_farmer_portal.sql`. Confirm that all `farmer_portal_*` tables were created. Do not run this migration against a different site's database.

## 3. Add products and enable farmer accounts

1. Sign in to the existing MyVegBasket admin panel as an admin.
2. Open **Farmer Portal** in the admin sidebar.
3. Add each portal product with Marathi and English names and a unit.
4. Enable portal access for an active farmer, enter the farmer's 10-digit mobile number, and select the products that farmer can supply.
5. The farmer record must already exist in the site's existing procurement/farmers list.

## 4. Configure OTP SMS

Farmer sign-in uses the site's existing 2Factor OTP helper. Configure a valid 2Factor API key in the site's existing OTP configuration before enabling farmer logins. The farmer portal does not use customer login/session cookies. SMS notifications for new requests and payments are not sent by this initial integration; only sign-in OTP is sent.

## 5. Create and manage requests

From **Farmer Portal**, create a request for an enabled farmer and assigned product. Set the request date to the pickup date, choose a future confirmation deadline before pickup, and enter the pickup location. Farmers can confirm, reduce, or decline the request until the deadline.

After delivery, record received quantity and quality; an optional JPG, PNG, or WebP photo is stored outside the website document root in `farmer_portal_private_uploads/`. Record payment by entering the UPI/UTR reference.

## 6. Farmer access

Farmers use **Farmer Login** in the public navigation, or open `/farmer/login.php` directly. They receive an OTP on the mobile number enabled by the admin. The farmer portal includes a Marathi/English toggle, request dashboard, delivery/payment information, history, profile, and an offline fallback page. OTP delivery and live database behavior must be verified on the deployed host.

## Current scope

- Purchase quantities are entered manually in the Farmer Portal admin page. Customer-order import and Excel/CSV upload are not enabled.
- The existing admin login manages the portal; farmer accounts cannot access admin pages.
- General SMS reminders/payment notifications and WhatsApp notifications are not configured.
- The portal is on the existing domain and database, but uses an independent farmer-only session cookie and its own farmer-facing pages.
