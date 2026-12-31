# BookVerse

Online bookstore. The website was the easy part. This repo is mostly about everything behind it.

**Try it:** https://bookverse-store-blond.vercel.app  
**Sales dashboard:** https://bookverse-store-blond.vercel.app/kpi/

![Home page](docs/home.png)

## The problem
Buyers message five sellers to find one book. Sellers track orders in chats and notebooks. Nobody knows the real stock.

So: one store, one stock count, every order in one place. Website, shop and social media.

## How it fits together
![Architecture](docs/architecture.png)

WooCommerce handles the cart and orders. Everything special is in [my own plugin](source/plugins/bookverse-core/inc), one file per feature.

## KPIs
![KPI dashboard](docs/kpi.png)

| KPI | Result | Why it matters |
|---|---|---|
| Revenue | Rs 427,980 | 6 months, all channels |
| Average order | Rs 3,754 | Free delivery starts at Rs 5,000. Room to push it up |
| Repeat customers | 61.4% | Are people coming back? |
| Cancelled | 8.1% | Lost sales |
| Shop and social | 40% of revenue | Website numbers alone would miss this |

Sample orders, not real sales. The math is real: [analytics.php](source/plugins/bookverse-core/inc/analytics.php)

## Security
![Login blocked](docs/lockout.png)

* 5 wrong passwords, blocked for 15 minutes
* 2FA with an authenticator app
* Same error for wrong username and wrong password, so nobody can guess accounts
* Usernames hidden from the public API
* Shop manager can't touch plugins or settings
* XML RPC login off

Code: [security.php](source/plugins/bookverse-core/inc/security.php)

## Payments
![Sandbox payment](docs/sandbox.png)

Cash on Delivery, plus a sandbox gateway I can approve or decline.

* No card fields, so no card data to leak
* Declined payment means failed order, cart stays
* Online demo takes prices from the server, never the browser

Next: JazzCash or Easypaisa. Code: [gateway.php](source/plugins/bookverse-core/inc/gateway.php)

## Database
![Database](docs/database.png)

* MySQL is the main one
* Google Sheets gets a copy after every change, so staff can read it without a login
* Copy fails? It tries again
* Emails, phones and addresses never go to the sheet

Code: [sheets.php](source/plugins/bookverse-core/inc/sheets.php)

## Suggestions, search, chatbot
![Search with a typo](docs/search.png)

* Suggestions: 80% similar text, 20% bought together
* Search fixes typos. "habbits" still works
* Chatbot shows orders only to their owner

Code: [recommender.php](source/plugins/bookverse-core/inc/recommender.php), [search.php](source/plugins/bookverse-core/inc/search.php), [chatbot.php](source/plugins/bookverse-core/inc/chatbot.php)

## Phone and offline
![Phone](docs/mobile.png)

Installs like an app. Pages you visited open offline. Cart and account are never saved on the device.

## What broke
| Problem | Fix |
|---|---|
| Dashboard crashed for the shop manager | WordPress wanted FTP. Set direct file access |
| Google Sheets replies unreadable | Google redirects them. Read the reply separately |
| Online orders 5 hours early | UTC. Converted the time |
| Best sellers showed the worst sellers | Sorted the wrong way |

92 checks after that. All passed. [Tests](source/tests)

## What the labs taught me
| Lab topic | Where it ended up |
|---|---|
| Requirements and UI | Problem first, then pages |
| Catalog and variants | Paperback and hardcover, own price and stock |
| APIs | Book details by ISBN, Google Sheets |
| Selling on many channels | One stock count, channel on every order |
| Login and access control | Roles, 2FA |
| PWA | Install, offline pages |

## Not great yet
* Full store runs locally. Only the demo is online
* No order emails
* Chatbot only knows English

## Run it (XAMPP)
1. WordPress in `htdocs/bookverse`. Add WooCommerce, WP 2FA, SuperPWA.
2. Copy the folders in `source` (plugins, themes, uploads) into `wp-content`.
3. Create database `bookverse`. Import `database/bookverse.sql`.
4. `wp-config.php`: your database details, prefix `bv_`, `FS_METHOD` set to `direct`.
5. Open http://localhost/bookverse/

Local admin: `examiner` / `bookverse`. Change it.

## Feedback
Know a better way to do any of this? [Open an issue](../../issues). I read them.
