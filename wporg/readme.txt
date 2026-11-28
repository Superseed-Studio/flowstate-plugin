=== FlowState: Form and Checkout Testing ===
Contributors: tidysite
Tags: form testing, form monitoring, woocommerce, contact form 7, gravity forms
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically test your WordPress forms and WooCommerce checkout, and get an alert the moment one stops working. No test data left behind.

== Description ==

Broken forms and checkouts fail silently. Visitors see a thank-you message while the email goes nowhere, and you find out weeks later. FlowState tests them for you, on a schedule and after every plugin, theme or WordPress update.

FlowState runs in two parts:

* **This plugin** is the connector on your site. It lets the FlowState service run tests safely and leaves nothing behind.
* **The FlowState service** (a free account at flowstatepro.app) opens your site in a real browser, fills in and submits your forms, places a WooCommerce test order, and checks that the entry was saved and the notification email was generated. If something breaks, you get an alert by email, Slack or webhook, with a video of the failed run.

The free plan covers up to 3 sites with 1 form each. Paid plans add more forms and more frequent tests. See flowstatepro.app for current plans.

= What the plugin does during a verified test run (and only then) =

* Skips captcha and spam checks for that one request, so real visitors stay protected.
* Captures test emails instead of sending them, or redirects them to a test inbox you choose.
* Skips CRM, newsletter and webhook integrations for the test submission.
* Provides a test payment method for WooCommerce that real customers never see.
* Deletes test entries, orders and accounts when the run ends.
* Tells the service when plugins, themes or WordPress are updated, so tests re-run straight away.

Test runs are authenticated with short-lived RS256-signed tokens bound to your site. Query strings, cookies and IP addresses are never trusted.

= Easy setup =

A short wizard opens when you activate the plugin: choose what happens to test emails, click Connect, sign in with an email link (no password), and pick your first form.

= Supported forms and stores =

Contact Form 7, Gravity Forms, WPForms, Forminator, Fluent Forms, Ninja Forms, Formidable Forms, Everest Forms, WS Form, Elementor Pro Forms (4.0.3 or newer) and WooCommerce (classic and block checkout).

= In WordPress =

* A **FlowState** menu with a live Monitor board (queued, testing, passed, needs attention) and recent runs.
* A **Dashboard widget** with the current status at a glance.

== Installation ==

1. Install and activate the plugin. The setup wizard opens.
2. Choose what should happen to test emails.
3. Click **Connect to FlowState**, enter your email, click the link we send and confirm the site.
4. Choose the form to test first. Your first test takes about a minute.

Prefer to paste a key? Open FlowState > Connect, expand "Connect manually", paste the key from the site page in the FlowState dashboard and save.

== Frequently Asked Questions ==

= Do I need a FlowState account? =

Yes. The plugin only connects your site to the FlowState service, which runs the tests. The free plan needs no card.

= Does it send anything before I connect? =

No. Nothing is sent until an administrator clicks Connect to FlowState or saves a connection key.

= Will tests email my customers or fill my CRM? =

No. By default test emails are recorded and never sent, and CRM, newsletter and webhook integrations are skipped for test submissions. You can instead redirect test emails to an inbox you control, to check that delivery works.

= Will tests leave entries or orders behind? =

No. Test entries, orders and accounts are deleted when each run ends, with an hourly sweep as a backstop.

= Does it weaken my spam protection? =

Only for requests carrying a valid signed test token from the FlowState service. Real visitors, and requests without a valid token, are checked as normal.

= Can it change my security plugin settings? =

Only if you choose to. Under FlowState > Settings you can allowlist the FlowState test server in Wordfence, Solid Security, All-In-One Security and Defender. It is off by default and is removed again when you deactivate the plugin.

= How do I disconnect? =

FlowState > Connect > Disconnect. Deleting the plugin removes its settings and data from your site.

== External services ==

This plugin connects your site to the FlowState service (https://connect.flowstatepro.app), operated by TidySite (Pty) Ltd (https://flowstatepro.app). The plugin does not work without it. Nothing is sent before an administrator clicks **Connect to FlowState** or saves a connection key.

* **When you click Connect:** your browser opens the service with this site's address and name, so you can confirm the site. The plugin then exchanges a one-time code for the connection key (server to server).
* **After connecting:** the plugin answers signed requests from the service during test runs, reads this site's test status for the Monitor board and Dashboard widget, and tells the service when plugins, themes or WordPress are updated.

Data shared, when the service asks: plugin, WordPress and PHP versions, the names of active security plugins, the list of supported forms and the pages they appear on, and WooCommerce checkout details (checkout URL and one test product). The plugin never sends real customer or submission data. It only reports data created by its own test runs.

Terms: https://flowstatepro.app/terms/
Privacy: https://flowstatepro.app/privacy/

== Source code ==

The plugin has no build step: the PHP, CSS and JavaScript in this plugin are the readable source. Development happens at https://github.com/Superseed-Studio/flowstate-plugin, where issues and pull requests are welcome.

== Changelog ==

= 0.5.0 =
* First release on WordPress.org.
* Setup wizard on activation: welcome, test emails, connect, done.
* Top-level FlowState menu (Monitor, Connect, Settings, Logs) and a Dashboard widget.
* Allowlisting the test server in security plugins is optional and off by default.

== Upgrade Notice ==

= 0.5.0 =
First release on WordPress.org.
