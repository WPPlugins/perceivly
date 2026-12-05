=== Perceivly Accessibility Monitor ===
Contributors: perceivly
Tags: accessibility, wcag, a11y, ada, alt text
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See your Perceivly accessibility score and top issues in WordPress, start checks, and apply AI fix suggestions with one click. No overlay widget.

== Description ==

[Perceivly](https://perceivly.com) checks your website for accessibility issues on a schedule (WCAG 2.2, levels A and AA), explains each issue in plain language and keeps a dated evidence log of your work. This plugin connects your WordPress site to your Perceivly account.

* **Your score in WordPress**: the accessibility score, issue counts by severity and the top 10 open issues, on the plugin screen and in a dashboard widget.
* **Scan now**: start a new check without leaving WordPress.
* **Apply AI fixes with one click**: review a fix Perceivly suggested, such as missing alt text or a button label, click Apply, and click Undo to take it back. Alt text for media library images is saved on the image; other fixes are applied to the page as it is served.
* **Evidence log**: every Apply and Undo is recorded in Perceivly with the date and who clicked.

The plugin never changes your site on its own. Nothing happens until an administrator clicks Apply, and every change can be undone. It adds no overlay widget and no script to your pages.

Automated checks find only part of all accessibility issues. Some need a manual review, such as keyboard use and whether alt text really describes the image. Using this plugin does not make a site compliant with any law or standard by itself.

= What you need =

A Perceivly account (there is a free plan) with your site added, and a site key for it: in Perceivly, open the site, then **Site settings → WordPress plugin → Create site key**.

The fixes themselves come from the Perceivly service: it checks your pages, writes the AI suggestions and, for changes that can be made safely to your HTML, prepares a ready-to-apply change. Which of these your Perceivly account includes depends on its plan at Perceivly. The plugin applies every ready-to-apply change Perceivly sends; for the others it shows the suggested code for you to use by hand. Nothing in the plugin is locked or limited.

== External services ==

This plugin connects to the Perceivly service (https://perceivly.com), run by Perceivly, to show your site's accessibility results and to record fixes in your evidence log. Nothing is sent until an administrator saves a site key.

After you connect:

* When an administrator opens the Perceivly screen or the WordPress dashboard (with the Perceivly widget), the plugin asks Perceivly for the site's status and AI fix suggestions. It sends the site key; the answer is cached for 10 minutes.
* When an administrator clicks Scan now, the plugin asks Perceivly to start a check. Perceivly's crawler then visits your public pages, as it does for scheduled checks.
* When an administrator clicks Apply or Undo, the plugin tells Perceivly which fix was applied or undone, how (media library or page), and the display name of the user who clicked.

Your visitors' data is never sent. Front-end pages make no requests to Perceivly. Perceivly Terms: https://perceivly.com/terms. Privacy policy: https://perceivly.com/privacy.

AI fix suggestions are written by Claude, an AI model by Anthropic, inside Perceivly when someone asks for one there; the plugin never sends anything to Anthropic.

== Installation ==

1. Install and activate the plugin.
2. Go to **Perceivly** in the admin menu.
3. Paste the site key from Perceivly (Site settings → WordPress plugin) and click Connect.

== Frequently Asked Questions ==

= Does this plugin make my site accessible? =

No plugin can do that on its own. Perceivly finds issues automated tests can detect, explains them and helps you fix and track them. Some issues need a manual review.

= Does it add an overlay or a toolbar to my site? =

No. Perceivly is a no-overlay tool: fixes change your site's own HTML, and only when you click Apply.

= What happens when I deactivate or delete the plugin? =

Fixes applied to pages as they are served stop when the plugin is deactivated. Alt text saved on media library images stays, because it is ordinary content. Deleting the plugin removes its settings and log.

= A fix didn't change my page. Why? =

The plugin changes an element only if it still looks exactly as it did when Perceivly checked the page, so it never overwrites something edited since. Run a new check in Perceivly to see the current state.

== Screenshots ==

1. The Perceivly screen: score, issue counts and top issues.
2. AI fix suggestions with Apply and Undo.
3. The dashboard widget.

== Changelog ==

= 1.0.0 =
* First release: connect with a site key, score and top issues, Scan now, dashboard widget, one-click Apply and Undo for AI fixes.

== Upgrade Notice ==

= 1.0.0 =
First release.
