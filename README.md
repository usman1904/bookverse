# BookVerse

Online bookstore. Made for my E Business lab.

**Try it:** https://bookverse-store-blond.vercel.app

## What it does
* Search that survives bad spelling
* Suggests similar books
* Small chatbot
* Cart, checkout, order tracking
* Adds books by ISBN
* 2FA login, sales dashboard
* Opens offline

## Made with
WordPress, WooCommerce, PHP, JavaScript, MySQL, Google Sheets, Vercel

## Run it (XAMPP)
1. WordPress in `htdocs/bookverse`. Add WooCommerce, WP 2FA, SuperPWA.
2. Copy the folders in `source` (plugins, themes, uploads) into `wp-content`.
3. Create database `bookverse`. Import `database/bookverse.sql`.
4. `wp-config.php`: your database details, prefix `bv_`, `FS_METHOD` set to `direct`.
5. Open http://localhost/bookverse/

Local admin: `examiner` / `bookverse`. Change it.

## Not great yet
* Chatbot only knows English
* Payment is fake, on purpose
* Full store is not hosted, only the demo

All orders and customers are made up.

## Feedback
Something broken? Know a better way? [Open an issue](../../issues). I read them.
