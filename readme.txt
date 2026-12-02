=== Floynk for WooCommerce ===
Contributors: floynk
Tags: woocommerce, bol.com, repricer, koopblok, pricing
Requires at least: 6.2
Tested up to: 7.0
Stable tag: 1.0.5
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free Bol.com repricer for WooCommerce in wp-admin. Automate Bol.com buy box pricing up to 500 products with the same engine as Floynk.

== Description ==

**Floynk for WooCommerce** is the official **free** Bol.com repricer plugin from [Floynk](https://www.floynk.com/bol-com-repricer-plugin) for Dutch and Belgian merchants who sell on Bol.com alongside their WooCommerce store.

It runs on the **same repricer engine as the paid [Floynk Bol.com Repricer](https://www.floynk.com/bol-repricer)**, built for starters directly inside **WordPress**. Install the plugin, open **Floynk** in wp-admin, connect your Bol.com seller account, and set your minimum and maximum prices per product. Every screen in the plugin is available without a license key or trial countdown — free-tier limits are enforced on your free Floynk account, not by locking plugin screens.

= What this plugin does =

* **Bol.com repricer in wp-admin** — set minimum and maximum prices, activate offers, run manual price checks ("Hunt now"), and restore pricing directly from the WooCommerce product edit screen
* **Bol.com account wizard** — connect, verify, list, and remove your Bol.com seller account without leaving WordPress
* **Repricer settings** — configure hunt behavior, timing, price rounding, and default min/max price formulas
* **Product overview** — see buy box (koopblok) status, current price, and active repricer state per product
* **Optional product fields** — enable fields for purchase price, shipping cost, EAN, and brand if you do not already store them in WooCommerce
* **Built for modern WooCommerce** — compatible with WooCommerce HPOS (High-Performance Order Storage) and WordPress multisite

= Free plugin limits =

This plugin is free and fully functional on its own, with clear starter limits on the free Floynk account:

* **Up to 500 active products** with repricing turned on at the same time (you can import more offers, but up to 500 can reprice simultaneously)
* **Manual "Hunt now" limit** — once per minute per product (automatic background repricing is not affected)
* **One WordPress site and one Bol.com seller account** per free account
* **WordPress-only** — no login to [app.floynk.com](https://app.floynk.com), and no stock sync, order sync, or multi-channel dashboard
* **Account deletion removes server data** — uninstalling after clicking **Delete Floynk account** in plugin settings permanently deletes repricers, imports, and settings from Floynk

= Scope & when to upgrade to Floynk =

This free plugin focuses strictly on **Bol.com repricing and Bol.com seller account setup** inside WordPress. It does not handle WooCommerce checkout, payments, stock synchronization, or order processing.

Need more than 500 active products, automatic **stock and order synchronization between WooCommerce and Bol.com**, invoicing, or additional marketplaces (such as Kaufland, Etsy, or Mirakl)? See the full [WooCommerce Bol.com integration](https://www.floynk.com/wordpress-woocommerce) and [Floynk Bol.com Repricer](https://www.floynk.com/bol-repricer) on Floynk Start, Groei, or Pro.

= Nederlands =

**Gratis Bol.com repricer plugin voor WooCommerce** — beheer je Bol.com prijzen en het **koopblok** direct vanuit je eigen WordPress-beheeromgeving.

Met **Floynk for WooCommerce** koppel je jouw eigen Bol.com verkoopaccount in WordPress en stel je per WooCommerce-product (op basis van EAN) een minimum- en maximumprijs in. De plugin draait op dezelfde repricer-engine als het betaalde Floynk-platform, gratis tot **500 actieve producten**.

* **Automatisch prijzen aanpassen op Bol.com** — blijf binnen je eigen minimumprijs en jaag automatisch op het koopblok
* **Direct vanuit wp-admin** — koppel je Bol.com account en beheer je repricer-instellingen zonder apart dashboard
* **Duidelijke gratis grenzen** — gratis tot 500 producten tegelijk op repricing, 1 WordPress-site en 1 Bol.com verkoopaccount, zonder tijdslimiet of proefperiode
* **Volledige WooCommerce Bol.com koppeling nodig?** Deze gratis plugin doet alleen Bol.com repricing. Wil je ook automatische **voorraadsynchronisatie** en **bestellingen** tussen WooCommerce en Bol.com (plus facturatie en kanalen zoals Kaufland en Etsy)? Kijk dan naar de volledige [WooCommerce Bol.com koppeling van Floynk](https://www.floynk.com/wordpress-woocommerce) (pakketten Start, Groei en Pro) of lees meer over de [gratis Bol.com repricer plugin](https://www.floynk.com/bol-com-repricer-plugin).

== Installation ==

1. Install **WooCommerce 7.0** or higher.
2. Install **Floynk for WooCommerce** from the WordPress.org plugin directory (or upload the zip via **Plugins → Add New → Upload Plugin**).
3. Activate the plugin.
4. Go to **Floynk** in the wp-admin menu and complete the setup wizard (store connection, Bol.com account, repricer settings).
5. Open the **Bol.com** tab if you need to add or verify seller credentials.
6. Edit a WooCommerce product that has an EAN — use the **Floynk Repricer** metabox to activate repricing, set min/max prices, and run a price check.

== Frequently Asked Questions ==

= Do I need to use the Floynk web app to run this plugin? =

No. Setup and day-to-day repricing happen entirely inside **wp-admin**. You do not need to log in to the Floynk web app. The plugin communicates with the Floynk API in the background for repricing and Bol.com account management.

= What are the limits of the free plugin? =

The free Floynk account includes:

* Up to **500 products with repricing active** at the same time (you can import more, but up to 500 can be active)
* **One manual "Hunt now" per product per minute** (background automatic repricing is unaffected)
* **One WordPress site and one Bol.com seller account** per free account
* **No Floynk web app** — no stock sync, order sync, or multi-channel dashboard at app.floynk.com

= Does this plugin sync WooCommerce stock and Bol.com orders? =

No. This free WordPress plugin is built strictly for **Bol.com repricing** and **Bol.com account setup** inside WordPress. WooCommerce continues to handle your storefront, checkout, and webshop orders. For two-way stock synchronization, order processing, and invoicing between WooCommerce and Bol.com, use a paid Floynk plan (Start, Groei, or Pro) — see [WooCommerce Bol.com koppeling](https://www.floynk.com/wordpress-woocommerce).

= Synchroniseert deze gratis plugin mijn WooCommerce voorraad en Bol.com bestellingen? =

Nee. Deze gratis plugin richt zich op **Bol.com repricing** (automatisch prijzen aanpassen voor het koopblok) tot 500 actieve producten vanuit WordPress. Voor automatische **voorraadsynchronisatie**, het verwerken van **Bol.com bestellingen**, facturatie en meerdere verkoopkanalen heb je het betaalde Floynk-platform nodig (Start, Groei of Pro). Lees meer op [floynk.com/wordpress-woocommerce](https://www.floynk.com/wordpress-woocommerce).

= Hoe werkt de gratis Bol.com repricer voor het koopblok? =

Je koppelt je eigen Bol.com verkoopaccount in WordPress en kiest per WooCommerce-product (met EAN) een minimum- en maximumprijs. Floynk past je prijs op Bol.com automatisch aan op basis van je ingestelde grenzen en strategie, zodat je nooit onder je minimumprijs verkoopt. Meer uitleg over de repricer staat op [floynk.com/bol-repricer](https://www.floynk.com/bol-repricer).

= How do I get more than 500 active products or multiple Bol.com accounts? =

Upgrade to a paid Floynk plan (**Start**, **Groei**, or **Pro**) via [floynk.com/bol-repricer](https://www.floynk.com/bol-repricer). Paid plans use the same repricer engine with higher limits and full access to the Floynk web app. Connect your paid account by pasting its API key in plugin settings — do not create a new free account.

= Where are my Bol.com credentials stored? =

Bol.com API credentials are sent over HTTPS when you connect an account in the Bol.com wizard and are stored on Floynk infrastructure used for repricing — not in your WordPress database as plain client secrets.

= Does the plugin phone home? =

The plugin communicates with the Floynk API (https://app.floynk.com) for repricing, Bol.com account management, and settings — only after you install the plugin and connect your store. It does not send anonymous telemetry, open-rate pixels, or tracking beacons. See **External services** below.

= What happens if I deactivate the plugin? =

Your WooCommerce store keeps working normally. Repricing stops. Your Floynk account and repricer data remain on Floynk servers until you remove them.

= What happens if I uninstall and delete my Floynk account? =

If you use **Delete Floynk account** in plugin settings before uninstalling, your free Floynk account and all repricer data, Bol.com imports, and settings on Floynk servers are **permanently deleted**. This cannot be undone. Disconnecting only removes the API key from WordPress and leaves your Floynk account intact.

= Is this plugin GDPR compliant? =

Floynk processes data related to repricing and marketplace accounts on your behalf when the plugin is connected. Review [Floynk's Privacy Policy](https://www.floynk.com/privacy). You remain the data controller for your WooCommerce store.

= I'm a Floynk developer. How do I point the plugin at a dev backend? =

Add `define('FLOYNK_ENVIRONMENT', 'development');` and optionally `define('FLOYNK_API_URL', 'http://localhost:8000/api');` to your `wp-config.php`. By default the plugin uses the production Floynk API.

== Screenshots ==

1. Setup wizard — connect your Floynk account in one click or paste an existing API key.
2. Bol.com wizard — add and verify seller credentials without leaving WordPress.
3. Repricer settings — hunt behavior, timing, rounding, and default price formulas.
4. Product list — buy box status, current price, and repricer on/off at a glance.
5. Per-product metabox — min/max prices, activate, hunt now, and restore.

== Changelog ==

= 1.0.5 =
* Added a Dutch (`Nederlands`) overview and Dutch FAQ answers for Bol.com repricing, koopblok, and stock/order sync scope.
* Updated plugin directory tags and deep-linked documentation pages for the free plugin, Bol.com repricer, and full WooCommerce–Bol.com integration.

= 1.0.4 =
* Clarified free-tier product limits, onboarding/account-deletion behavior, and FAQ copy for the WordPress.org listing.
* Added explicit guidance that disconnect is local-only while delete account removes Floynk-side data permanently.

= 1.0.3 =
* Fixed: restore load_plugin_textdomain() so bundled Dutch (nl_NL) translations load at runtime.
* Added bin/wporg-import-dutch-translations.sh helper for manual GlotPress import.

= 1.0.2 =
* Updated plugin directory listing copy (description, FAQ, installation).
* Ship Dutch (nl_NL) translations in the plugin package.
* Added production banners and icons on wordpress.org.

= 1.0.1 =
* Scope: the WordPress.org release is focused on the Bol.com repricer and Bol.com account management.
* Removed account-level gating from the plugin. Every feature in the plugin is shown to every user unconditionally.
* Fixed: inline admin JavaScript and CSS blocks are now enqueued via `wp_enqueue_script()` / `wp_enqueue_style()` with the script data passed through `wp_localize_script()` per the WordPress developer guidelines.
* Fixed: removed explicit translation loading; WordPress.org loads plugin translations automatically on supported WordPress versions.
* Fixed: updated the Terms and Privacy Policy URLs in readme.txt to point at live pages.
* Removed: the optional self-hosted update checker code path. The plugin now ships exclusively through WordPress.org.

= 1.0.0 =
* Initial public release.
* Connect WooCommerce to Floynk with a single API key.
* Bol.com connection wizard for configuring marketplace accounts.
* Per-product repricer settings with min/max prices and hunt/restore controls.
* Repricer configuration tab with hunt behavior, timing, rounding, and default price formulas.
* Optional custom product fields (purchase price, shipping cost, EAN, brand).
* WooCommerce HPOS (High-Performance Order Storage) compatibility.
* WordPress multisite support.

== Upgrade Notice ==

= 1.0.5 =
Listing and bilingual (EN/NL) documentation update. No code or database changes.

= 1.0.4 =
Readme and listing clarity release for free-tier limits and account deletion behavior. No database changes.

= 1.0.3 =
Fixes Dutch translations not loading in wp-admin. No database or settings changes.

= 1.0.2 =
Documentation and translation update. No required action after upgrading.

= 1.0.1 =
Compliance release: narrows the plugin scope to the Bol.com repricer and Bol.com account management, removes account-level gating, moves inline JS/CSS to enqueued assets, and cleans up translation handling per WordPress.org guidelines.

= 1.0.0 =
First public release of Floynk for WooCommerce.

== External services ==

This plugin connects to the following third-party services. By using this plugin you agree to the terms and privacy policies of these services.

**Floynk API (https://app.floynk.com)**

* **What it is:** Hosted repricing and Bol.com account services operated by Floynk B.V., used when you connect the plugin and manage repricers from wp-admin.
* **When data is sent:** When you connect your store, save settings, update min/max prices, run a hunt, or manage Bol.com accounts — typically when you use Floynk screens in wp-admin or when repricing runs for active products.
* **What data is sent:**
  * Connection credentials for your store (as an Authorization header)
  * WordPress site URL and name
  * WooCommerce product data needed for repricing (for example SKU, EAN, name, price, stock)
  * Repricer settings and price bounds you configure in the plugin
  * Plugin, WordPress, PHP, and WooCommerce versions (for compatibility)
* **Terms of Use:** https://www.floynk.com/terms
* **Privacy Policy:** https://www.floynk.com/privacy

**Bol.com (https://www.bol.com) — indirect, via Floynk**

The plugin does not call Bol.com directly. When you connect a seller account in the Bol.com wizard, credentials are sent over HTTPS to the Floynk API and used server-side for offer management and repricing.

* **Bol.com API documentation:** https://developers.bol.com/
* **Bol.com Terms of Use for Partners:** https://partnerplatform.bol.com/

== Privacy ==

This plugin does not set cookies on your storefront, does not track site visitors, and does not load third-party scripts on the public site. Admin requests related to repricing and Bol.com accounts go to the Floynk API after you connect the plugin.

== Source code ==

Source for this plugin is maintained at https://github.com/digitxbv/floynk-wordpress-plugin-free. The copy on WordPress.org is the distribution users install from the plugin directory.
