=== Maintenance Report by Paul Potoki ===
Contributors: potokipaul
Author: Paul Potoki
Author URI: https://potokipaul.com/
Plugin URI: https://potokipaul.com/portfolio/maintenance-report-plugin/
Tags: maintenance, report, security, updates, uptime, monthly report, client report
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Beautiful automated monthly website maintenance reports with charts, branding, scheduled email delivery and PDF export.

== Description ==

Maintenance Report Pro generates a polished monthly maintenance report for your WordPress site and (optionally) emails it to you and/or your client at the end of every month.

Each report includes:

* **WordPress core** version + available update status
* **Plugin updates** — installed, active, up-to-date and a list of pending updates (current → new version)
* **Theme updates** — active theme + pending updates
* **Content activity** — posts, pages, any custom post types, media uploads and comments created during the month
* **Security & protection** — brute-force attempts detected, failed logins, security fixes, malware removed, backups
* **Maintenance log** — manually recorded fixes, optimizations, notes (plus auto-captured security events)
* **Site health score** — a computed 0–100 grade with action items
* **Charts** — email-safe charts that also print to PDF

== Features ==

* Scheduled automatic email delivery (last day of the month, or a fixed day covering the previous month), with automatic retry
* On-demand "View / Download PDF" (browser print-to-PDF) and "Email now" buttons
* Full branding: logo, company name, client name, primary color, custom footer
* Automatic brute-force / failed-login monitoring (configurable)
* Manual maintenance log with type, severity, date and description, and bulk delete
* Browse reports for any of the last 12 months

== Installation ==

1. Upload the `maintenance-report` folder to `/wp-content/plugins/` (or upload the ZIP via Plugins → Add New → Upload).
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Go to **Maint. Report → Settings** to set your branding, recipients and schedule.
4. Use **Maint. Report → Maintenance Log** to record security fixes, backups, etc.
5. Use **Maint. Report → Dashboard** to preview, download as PDF, or email a report on demand.

== Frequently Asked Questions ==

= The scheduled email didn't arrive =
WordPress cron only runs when your site receives traffic. For reliable timing, set up a real server cron hitting wp-cron.php, and make sure your site can send email (an SMTP plugin is strongly recommended).

= Can I send to my client directly? =
Yes — add multiple comma-separated addresses in Settings → Recipient email(s).

= Does brute-force detection replace a security plugin? =
No. It provides lightweight failed-login/brute-force logging for reporting purposes. Keep a dedicated security plugin/firewall for active protection.

= How is uptime worked out? =
Uptime is 100% less any recorded downtime, so it shows 100% when nothing was measured or logged. WordPress cron only runs when someone visits, so a quiet hour looks the same as an outage. If your server runs a real cron job at least every 15 minutes, turn on "Measure uptime" in Settings. Downtime you log yourself is always included.

== Changelog ==

= 1.2 =
* Changed: Security bars in the report now use the severity color of the most severe entry of each type that month. Failed logins use the Info color.
* Changed: the accent color setting is gone; the report uses the primary color throughout.
* Changed: the report header no longer repeats the site name, and Content activity is hidden when there was none.
* New: redesigned report. Clearer header, key figures and update lists, easier to read on phones, and the PDF fills the full page width.
* Changed: the plugin is now called Maintenance Report by Paul Potoki. The default report footer is updated to match; custom footers are left alone.
* New: optional "Delete all data when the plugin is removed" setting. It is off by default, so data is kept.
* Security: failed logins with an over-long username could keep a brute-force attack out of the log.
* Security: parallel login attempts could overwrite each other's count and stay under the brute-force threshold. Counting is now atomic.
* Security: the first login attempts from an address, when sent at the same moment, were counted as one. Each is counted now.
* Security: IPv6 attempts are counted per /64 network, so switching addresses within it no longer avoids detection.
* Security: automatic brute-force entries are limited to 200 a day, so an attack can't fill the database. Failed logins are always counted.
* Security: the company name can no longer alter the sender address of the report email, and recipients must be valid email addresses.
* Fixed: malformed requests to the admin screens could cause a PHP error, and log titles over 255 characters were silently lost.
* Fixed: content figures counted drafts, pending and private items. Only published items count now.
* New: rebuilt dashboard. Simpler, responsive, and no longer loads Chart.js from a CDN.
* New: select maintenance log or downtime entries and delete them all at once. The log is now paginated, so older entries can be reached.
* New: choose the hour the report is sent.
* Changed: a report sent on a fixed day now covers the previous month instead of the month that just started.
* Changed: uptime shows 100% when no downtime was recorded. Heartbeat gaps count as downtime only with the new "Measure uptime" setting on.
* Changed: automatic brute-force entries are summed up in one line in the report, without IP addresses or usernames.
* Changed: failed logins and brute-force attempts are no longer described as "blocked"; the plugin records them.
* Fixed: the uptime heartbeat was never scheduled.
* Fixed: a failed or missed monthly email was never retried.
* Fixed: scheduled reports could miss a pending WordPress core update.
* Fixed: core updates were recorded without the previous version, and updates installed by uploading a ZIP were not recorded.
* Fixed: past months showed today's health and pending updates. The status is now saved each month, and every report states its date.
* Fixed: apostrophes in log entries were saved with a backslash.
* Fixed: the month list repeated and skipped months late in the month.
* Fixed: tables are now created and upgraded after a plugin update, not only on activation.
* Fixed: report header text could be invisible in Outlook and in PDFs.

= 1.1.1 =
* Fixed: failed-login tracking could silently stay off on sites where the settings option predated the "track logins" setting (missing key was never falling back to its default of enabled). Failed logins — wrong username or wrong password — are now counted correctly regardless of how the settings option was originally saved.
* Fixed: KPI cards in the emailed report (Plugins updated, Themes updated, Posts/Pages added, Uptime, Failed logins) could render at different widths and heights depending on label length, since the table cells had no fixed size. Cards are now equal width and height.
* Security: brute-force detection no longer trusts client-supplied CF-Connecting-IP / X-Forwarded-For headers unconditionally — these could be spoofed on a direct request to defeat per-IP failed-login counting entirely. CF-Connecting-IP is now only trusted when the connection is verified to actually originate from a Cloudflare edge IP; X-Forwarded-For is no longer trusted at all.

= 1.1.0 =
* Added website uptime monitoring via a 5-minute heartbeat (with automatic monthly reset and a manual "Reset heartbeat" control).
* Added WordPress core / plugin / theme update history (records "upgraded from X to Y" with dates).
* Fixed failed-login tracking so every blocked attempt (wrong username or password) is counted.
* Made email charts client-safe: replaced inline SVG donut/bar charts with HTML/table-based versions so they render correctly in Gmail, Outlook, etc.
* Security & Failed Logins section now hides any metric that has no value.
* Dashboard is now full-width and fully responsive.
* Removed a duplicate "Visit plugin site" link on the Plugins screen.

= 1.0.0 =
* Initial release.
