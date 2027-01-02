# Farmer Portal setup

The Farmer Portal runs inside this website at `/farmer/`. It uses the existing MySQL connection but keeps its own farmer login session and prefixed portal tables. It reads active customer-order totals and inventory only to calculate suggested procurement quantities; it does not read customer accounts or write customer orders or stock.

## 1. Back up the website and database

Take a file and database backup before deployment. The portal migration adds tables linked to the existing `farmers` table; it does not change customer, product-catalog, or order tables.

## 2. Apply the database migration

Using the existing site's database in phpMyAdmin, select **Import** and import `migration_farmer_portal.sql`, then `migration_farmer_email_login.sql`, then `migration_farmer_workflow.sql`, then `migration_farmer_app.sql`, `migration_farmer_app_admin.sql`, and `migration_farmer_app_contact.sql` in that order. The app migrations add crop diary, marketplace, social feed, and chat tables tied to the existing `farmers` table; the admin migration enables buyer requirement posts, and the final contact migration adds the optional marketplace phone field. The authenticated farmer landing page is `/farmer/index.php`; import all migrations before opening the new app pages. Do not run these migrations against a different site's database.

## 3. Add products and enable farmer accounts

1. Sign in to the existing MyVegBasket admin panel as an admin.
2. Open **Farmer Portal** in the admin sidebar.
3. Add portal products by selecting the matching active product from the existing website catalog. Older portal products can be linked to catalog items from the same page. If no active portal products exist, the farmer registration page initializes the portal list from active vegetables in the existing catalog. This link is required for live procurement suggestions.
4. Existing farmers can be given portal access by entering a unique email address and an initial password (at least 8 characters), then selecting the products they can supply. Share the password privately; admins can reset it by saving the account again.
5. New farmers can register from the Farmer Login page. They select products, set a password, and become active immediately after verifying their email OTP. Their farmer record and product assignments are added to the existing `farmers` table and portal tables.

## 4. Farmer sign-in

Farmers can sign in using either **Email + Password** or **Email OTP**. New registration and forgotten-password recovery both require email OTP verification. Password login does not require an SMS or email provider. Email OTP uses the site's transactional email helper, which tries configured SMTP and then the host's `mail()` function. For Gmail SMTP, create an App Password after enabling 2-Step Verification and set it on the server as the `MYVEGBASKET_SMTP_APP_PASSWORD` environment variable; do not use the normal Gmail password or commit the App Password. The site code contains no working SMTP secret by default. Configure working SMTP/mail settings and verify inbox delivery before relying on registration, recovery, or Email OTP. Check spam/junk if the app confirms that a code was sent. Email has no SMS-provider charge, but delivery and provider limits depend on the host/email provider. The farmer portal does not use customer login/session cookies.

## 5. Create and manage requests

From **Farmer Portal**, select a linked catalog product and publish its next-day requirement. The suggested quantity uses the existing procurement formula (`active order quantity + buffer stock - available stock`, never below zero); the admin can edit it before publishing. The suggestion reads existing order and stock data but does not write to customer orders or stock. Only active farmers assigned to that product see the requirement, and farmers never see stock figures.

Farmers submit the quantity they can supply, a required JPG, PNG, or WebP photo, and their proposed per-unit price. No catalog or live selling price is shown to farmers. The price discussion is a price-only thread: the admin can accept the farmer's price or counter it, and the farmer can accept the counter or propose another price. After both sides agree, the admin confirms the final quantity. Only that final confirmation creates the farmer order, payment record, and printable bill; the confirmed quantity cannot exceed the remaining requirement. Declining an offer or closing a requirement does not create a bill. Farmers see the bill and final order only after admin confirmation.

After delivery, record received quantity and quality; an optional JPG, PNG, or WebP photo is stored outside the website document root in `farmer_portal_private_uploads/`. Record payment by entering the UPI/UTR reference.

Farm app uploads are stored privately outside the document root. Listing and chat images are limited to 5 MB, chat audio to 12 MB, and feed images/videos to 20 MB. Configure PHP and the web server so `upload_max_filesize` is at least `20M`, `post_max_size` is larger (for example `24M`), and any proxy/request-body limit permits the request. Video upload support depends on available server storage and bandwidth.

## Mandi rates widget

The Farmer Home page includes official MSAMB APMC rates in a lazy-loaded iframe with direct MSAMB and Pune APMC links as a fallback. Local rates are managed from **Admin → Local Mandi Rates**. Import `migration_mandi_rates.sql` into the existing database before using the admin form; rates with the same market, crop, unit, and date are updated instead of duplicated. The public rates widget is `farmer/home_rates_widget.php` and can be included on another site page after the site's PDO `$pdo` connection is initialized. MSAMB/Pune links open their official websites; iframe embedding depends on the government server/browser allowing it.

## 6. Farmer access

Farmers use **Farmer Login** inside the public Login dropdown, or open `/farmer/login.php` directly. The login page links to registration and password recovery. Admins can set or reset an existing farmer's password from **Farmer Portal**; Email OTP is an alternative when email delivery is working. The portal includes a Marathi/English toggle, requirements/offers, approved orders, delivery/payment information, history, profile, and an offline fallback page. The **Install app** button on the portal opens the browser's PWA install prompt where supported, or shows Home Screen instructions; the website must use HTTPS. Installation adds a home-screen app shortcut and does not create an APK or copy the farmer data to the phone. Email delivery and live database behavior must be verified on the deployed host.

## Current scope

- Suggested purchase quantities are read from live site stock and active orders; the admin can override the suggestion before publishing. Customer data and catalog/live prices are not displayed to farmers, and this workflow does not write to customer orders or stock. CSV/Excel upload is not enabled.
- The existing admin login manages the portal; farmer accounts cannot access admin pages.
- The new farmer app supports crop/expense/sale records and per-crop profit/loss, farmer produce/labor/machinery listings and booking requests, booking acceptance/completion, admin buyer-demand posts and farmer responses, media posts/comments, reactions, and listing-linked chat with image/voice attachments and five-second polling. Farm Khata reports can be printed or saved as PDF through the browser print dialog and shared with WhatsApp; there is no server-generated PDF.
- Marketplace publishers may optionally add a contact mobile number; it is displayed to signed-in portal farmers with Call and WhatsApp links.
- SMS reminders/payment notifications and WhatsApp notifications are not configured.
- The portal is on the existing domain and database, but uses an independent farmer-only session cookie and its own farmer-facing pages.
