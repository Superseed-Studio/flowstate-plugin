=== FlowState ===
Contributors: flowstate
Tags: form testing, form monitoring, woocommerce testing, contact form 7, gravity forms
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automated, scheduled tests of your forms and WooCommerce checkout, with no test data left behind.

== Description ==

FlowState submits your forms and places checkout orders on a schedule in a real browser, then confirms that the entry was saved and the notification email was generated. If something breaks after an update, you get an alert with a video of the failed run.

This plugin is the site-side connector. It requires a FlowState Pro account (flowstatepro.app).

During a verified test run (and only then) the plugin:

* skips captcha and spam checks for that request only, so real visitors stay protected
* captures test emails instead of sending them, or redirects them to a test inbox
* skips CRM, newsletter and webhook integrations
* provides a test payment method for WooCommerce that real customers never see
* deletes test entries and orders when the run ends
* tells the service when plugins, themes or WordPress are updated, so your tests re-run straight away
* relaxes site-wide anti-spam (Akismet, Cloudflare Turnstile, hCaptcha, CleanTalk, OOPSpam) for verified test requests only
* allowlists the test server's IP in Wordfence, Solid Security, All-In-One Security and Defender (optional, on by default; removed again on deactivation)

Test runs are authenticated with short-lived RS256-signed tokens bound to your site. Query strings, cookies and IP addresses are never trusted.

Supported: Contact Form 7, Gravity Forms, WPForms, Forminator, Fluent Forms, Ninja Forms, Formidable Forms, Everest Forms, WS Form, Elementor Pro Forms (4.0.3 or newer), WooCommerce (classic and block checkout).

== Installation ==

1. Install and activate the plugin.
2. Click **Connect to FlowState** (on the Dashboard, the Plugins screen, or Settings → FlowState). A new tab opens: enter your email, click the link we send, confirm the site, and choose the form to test. No password and no key to copy.
3. Prefer to paste a key? Open "Connect manually (with a connection key)", paste the key from the site page in the dashboard, and save.

== External services ==

This plugin connects your site to the FlowState Pro service (https://connect.flowstatepro.app), operated by TidySite (Pty) Ltd (https://flowstatepro.app). Nothing is sent before an administrator clicks **Connect to FlowState** or saves a connection key.

* When you click Connect, your browser opens the service with this site's address and name, so you can confirm the site. The plugin then exchanges a one-time code for the connection key (server to server).
* After connecting, the plugin answers signed requests from the service during test runs, reads this site's test status for the Monitor tab, tells the service when plugins, themes or WordPress are updated, and checks the service for plugin updates.

Terms: https://flowstatepro.app/terms/ · Privacy: https://flowstatepro.app/privacy/

== Data shared ==

When the service asks, the plugin reports: plugin, WordPress and PHP versions, the names of active security plugins, the list of supported forms and the pages they appear on, and WooCommerce checkout details (checkout URL, one test product). It never sends real customer or submission data. It only reports data created by its own test runs.

== Changelog ==

= 0.5.0 =
* New: a short branded setup wizard opens when you activate the plugin: welcome, how test emails are handled, connect, done.
* FlowState now has its own item in the main WordPress menu (Monitor, Connect, Settings, Logs) instead of sitting under Settings.
* New: a FlowState widget on the WordPress Dashboard shows passed tests, anything that needs attention and the last run, or a setup prompt until the site is connected.
* The connect reminder no longer shows the logo twice.

= 0.4.4 =
* The FlowState logo now shows on the plugin's admin page and the connect prompt.

= 0.4.3 =
* New: Elementor Pro Forms (Pro 4.0.3 or newer). Finds forms in page builder data, skips their captcha and honeypot fields and CRM actions for tests, records submissions and removes the saved Collect Submissions entries afterwards.

= 0.4.2 =
* The plugin's source repository moved to Superseed-Studio/flowstate. Updates keep coming through the FlowState service as before; only advanced direct-from-GitHub setups use the new default repository.

= 0.4.1 =
* Reports which security or firewall plugins are active, so a blocked test can name the likely cause.

= 0.4.0 =
* Connect opens in a new tab and takes you straight on to choosing a form in the dashboard. Sign-in is by email link, with no password.
* A "FlowState is installed" reminder on the Dashboard and Plugins screens until the site is connected (dismissible).
* The Connect tab shows the connection status and your plan, for information. Nothing in the plugin is limited by plan.

= 0.3.4 =
* New Monitor tab: see which test flows are queued, running, passed or need attention, with recent runs, updating live. Sites connected before this need to reconnect once to turn it on.

= 0.3.3 =
* The settings page now has Connect, Settings and Logs tabs.
* Activating the plugin opens the Connect tab.

= 0.3.2 =
* Updates now come from the FlowState Pro service, so sites need no GitHub token in wp-config.php. Advanced setups can still read GitHub directly with FLOWSTATE_UPDATE_REPO or FLOWSTATE_GITHUB_TOKEN.

= 0.3.1 =
* "Connect to FlowState Pro" now goes to connect.flowstatepro.app.

= 0.3.0 =
* Renamed from Form Tester to FlowState. This is a new plugin (folder `flowstate`): install it, then use "Connect to FlowState Pro" to reconnect. The old Form Tester plugin can be deleted.

= 0.2.0 =
* WooCommerce checks: the add-to-cart button on real product pages, checkout health (total, line items, shipping, tax, customer and admin emails), a test coupon and customer registration.
* The test coupon (`flowstate-test`, 10% off) is virtual: it only exists for signed test requests and leaves nothing behind.
* Customer accounts created during a test are tagged and deleted afterwards.

= 0.1.9 =
* New "Connect to FlowState" button: confirm in the dashboard and the site connects itself (no connection key to copy). Pasting a key still works under "Connect manually".
* The connect step is protected by a random state value and a single-use code that expires after 10 minutes; the connection key itself never appears in a URL.

= 0.1.8 =
* Gravity Forms: captcha fields and the reCAPTCHA Add-On are removed for verified test requests, so invisible reCAPTCHA can't hold back test submissions.

= 0.1.7 =
* Tests re-run automatically after plugin, theme or core updates.
* Site-wide anti-spam plugins are relaxed for verified test requests only (Akismet, Cloudflare Turnstile, hCaptcha, CleanTalk, OOPSpam).
* The test server IP is allowlisted in Wordfence, Solid Security, All-In-One Security and Defender (optional), and removed on deactivation.
* The plugin keeps the service address current from signed requests.

= 0.1.6 =
* New adapters: Forminator, Fluent Forms, Ninja Forms, Formidable Forms, Everest Forms and WS Form (spam/captcha bypass for tests, submission recording, entry cleanup, integrations skipped).

= 0.1.5 =
* Each test email is logged once, even when a mail plugin (such as Postmark) runs WordPress's mail filter several times.

= 0.1.4 =
* Test runs can ask for their email to be delivered to the service's test inbox (never to real recipients), so delivery and SPF/DKIM/DMARC can be checked.

= 0.1.3 =
* Finds forms placed with page builders (Elementor, Bricks, Beaver Builder, Breakdance, Oxygen), reusable blocks and builder templates; site-wide header/footer templates map to the home page.
* Reports each form's HTML marker and the site's public URLs so the service can find forms placed any other way.

= 0.1.2 =
* Updates itself through the FlowState Pro service (no token needed). Advanced: read GitHub directly with FLOWSTATE_UPDATE_REPO / FLOWSTATE_GITHUB_TOKEN in wp-config.php.

= 0.1.1 =
* Clearer error when the site URL in FlowState does not match the site.

= 0.1.0 =
* First release.
