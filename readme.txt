=== Multi Step Server Form for Contact Form 7 ===
Contributors: ziegel
Tags: contact form 7, multi-step form, multistep, form steps, wizard
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Multi-step forms built from separate Contact Form 7 forms: each step is its own form, processed and validated on the server before the next step.

== Description ==

As with any plugin that handles form submissions, test your chains on a staging copy of your site before you rely on them, send a few test submissions, and keep regular backups. **Use at your own risk:** Multi Step Server Form for Contact Form 7 is free software, provided "as is", without warranty of any kind, and the developer accepts no responsibility or liability for its use or for anything that may happen as a result of using it, including lost submissions, lost emails or lost data. See the "Disclaimer" section below and sections 11 and 12 of the GNU GPL.

Multi Step Server Form for Contact Form 7 turns several ordinary Contact Form 7 forms into one multi-step form on a single page. The visitor sees one step at a time, with a progress bar and a Back link. Each step is checked by Contact Form 7 on the server and saved, and only the last step sends an email. That one email can include the answers of every step.

You do not need to learn a new form builder. Every step is a normal Contact Form 7 form that you edit in Contact Form 7, with the same fields, the same validation and the same Mail tab. The plugin only connects the forms, keeps the answers in between, and puts them together at the end.

= What makes it different =

* **Each step is its own Contact Form 7 form.** You edit every step on its own in Contact Form 7: its fields, its validation, its messages. In the chain editor you can reorder the steps, and add or remove a step, without touching the other steps.
* **Each step is processed on the server.** When the visitor sends a step, the answers go to your server, are saved there encrypted, and only then does the next step open. The answers do not depend on the browser keeping them.
* **Each step is validated on the server before the next one.** Contact Form 7 checks the step on the server. A step that fails is not saved and the visitor stays on it, and steps cannot be skipped or sent out of order. Developers can add their own server-side rules to any step with the `fcms_step_validate` filter, change the saved answers of a step with the `fcms_step_data` filter, and check the last step against the answers of every step with the `fcms_final_validate` filter.

Not built in: filling the fields of a later step automatically from earlier answers or from uploaded files. Uploaded files are not kept between steps; a file field belongs in the last step.

= Features =

* One page, one shortcode. The page shows one step at a time, with a progress bar and a Back link, and the answers already given are filled in again.
* Every step is validated by Contact Form 7 on the server before it is saved. Steps cannot be skipped.
* The answers of each step wait on the server, encrypted, until the last step is sent, and are then deleted.
* Only the last form sends an email, and that email can use the fields of every step as mail-tags.
* The plugin turns off the email of the other forms for you with one `skip_mail` line in their Additional Settings. Their Mail tab is not changed, and the line is removed when a form leaves the chain or the plugin is deactivated.
* One email per submission, even when the last step is sent twice at the same moment. A late second click is told that the answers were already sent.
* Works without JavaScript too, and several chains can share one page.
* One-click creation of the forms and the page, or a chain built from forms you already have.
* Drag-and-drop or Up/Down ordering, page selection, a health check, and an optional way to paste or upload the content of each form with backup and restore.
* English interface, with a button that switches the plugin screens to Hebrew (right to left) for your user only.
* WP-CLI commands for everything.
* A file check on Settings & Help that compares the plugin files with the checksums of the release, and an automatic update step when the plugin is updated by uploading a new zip.
* No external calls, no tracking, no account.

= How it works =

1. Create a chain in **Multi Step Forms → Chains**. The plugin creates the forms and the page, or you choose existing ones.
2. Add the fields of each step in Contact Form 7. Use a different field name in every step.
3. Write the email in the Mail tab of the last form. It can use the fields of every step.
4. Open the page. The visitor sees one step at a time, and the last step sends one email.

The package contains a short introduction video with English narration and English subtitles: `assets/video/mssf-intro-en.mp4` and `assets/video/mssf-intro-en.srt`. Open the files from the plugin folder to watch them. The plugin itself does not load them.

**Multi Step Forms → Settings & Help** shows a full step-by-step guide with a numbered screenshot for every step, health check warnings and how to fix them, and troubleshooting tips, in English and in Hebrew.

= Deactivating and deleting =

Deactivating the plugin gives every form of every chain its email back, and activating it again sets the chains up again, so you do not need to delete your chains first. Deleting the plugin removes all of its data and gives every form its email back, even when Contact Form 7 is not active at that moment. Forms and pages are never deleted.

= WP-CLI =

`wp multi-step-server-form list`, `wp multi-step-server-form create`, `wp multi-step-server-form apply`, `wp multi-step-server-form import-form` and `wp multi-step-server-form disconnect`.

= Privacy =

The plugin does not contact any external service. While a visitor fills in the steps, the answers are stored encrypted (libsodium) in a transient in your own database, linked to a random token in an HttpOnly cookie named `fcms_<chain>` (`fcms_<site id>_<chain>` on multisite, with the `__Host-` prefix on HTTPS). The token changes on every saved step. The answers are deleted when the last step is sent, and otherwise expire two hours after the last saved step, and at most 24 hours after the first. To limit flooding, the plugin keeps a short-lived counter keyed by a one-way hash of the visitor's IP address. The final email is sent by Contact Form 7 as usual.

= Tested with =

Version 1.0.0 was tested by the developer on WordPress 7.2 with Contact Form 7 6.2.6 on four PHP versions: 8.3.6 (Ubuntu build), and 8.4.28, 8.5.13 and 8.6.0 (built from the official PHP source code), always with the PHP built-in server and a SQLite database. On each of the four versions every PHP file passed the syntax check, Plugin Check 2.2.0 reported no errors (static and runtime checks), and with all PHP errors displayed (E_ALL) the plugin code raised no notice, warning or deprecation. The Plugin Check admin screen test was run on PHP 8.3.6 only. PHP 8.5 and 8.6 print deprecation notices that come from WP-CLI, the testing tool, and not from the plugin. On each version a smoke test passed: a three-step chain created with WP-CLI, all three steps submitted by a visitor with one email holding every answer, the switch to the Hebrew interface, and the WP-CLI list command. These tests describe one environment and are not a promise that the plugin works on your site.

= Disclaimer =

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

In plain words: you use the plugin at your own risk. As sections 11 and 12 of the license say, the entire risk as to the quality and performance of the program is with you, and no copyright holder or distributor is liable to you for damages, including lost data, lost submissions or lost emails, arising from the use or inability to use the program, unless required by applicable law. This summary does not replace the license and is not legal advice.

Multi Step Server Form for Contact Form 7 is an independent add-on. It is not affiliated with or endorsed by Contact Form 7 or its author.

== Installation ==

1. Install and activate Contact Form 7. The plugin requires it and cannot be activated without it.
2. In **Plugins → Add New Plugin → Upload Plugin**, upload `multi-step-server-form-for-contact-form-7.zip` and activate **Multi Step Server Form for Contact Form 7**. You can also upload the `multi-step-server-form-for-contact-form-7` folder to `/wp-content/plugins/`.
3. Open **Multi Step Forms → Chains**, type a name, choose the number of steps, and click **Create chain**.
4. Add the fields of each step in Contact Form 7, and write the email in the Mail tab of the last form.
5. Send a few test submissions and check that the email arrives with every answer.

No setup of `wp-config.php` is needed. The plugin creates a random encryption key on activation.

= Updating by uploading a zip =

Do not delete the old version first: deleting the plugin removes its data. Upload the new zip in **Plugins → Add New Plugin → Upload Plugin** and click **Replace current with uploaded**. The plugin stays active, and chains, settings, the key and unfinished visitor answers are kept. The plugin runs its own update step the next time an administrator opens the dashboard. Then check **Multi Step Forms → Settings & Help → File check**.

== Frequently Asked Questions ==

= Is it safe to use on my live site? =

As with any plugin that handles form submissions, test every chain on a staging copy first, send test submissions, and keep backups. The plugin was tested and reviewed for security, but it is provided as is, without any warranty, and you use it at your own risk.

= Who can use the plugin screens? =

Only users who can manage options (administrators). Every admin action checks this capability and a nonce.

= Does it need a key in wp-config.php? =

No. The plugin creates a random key and keeps it in the database. **Multi Step Forms → Settings & Help** shows an optional `FCMS_KEY` line if you prefer to keep the key in wp-config.php. Changing the key means visitors who are in the middle of a chain must start again.

= Can I use forms I already have? =

Yes. Click **Choose forms**, add the forms in order, choose the page and save. A form can belong to one chain only.

= Which form sends the email? =

Always the last form of the chain. Write the email in its Mail tab; it can use the mail-tags of every step. A chain created in one click already lists the answers of the starter fields (`[step-1-answer]` and so on) in that email. The mail-tag `[fcms_all_steps]` prints every answer of every step with its label. If the email leaves out a field of an earlier step, the health check warns you, and the button "Add the missing fields to the email" adds a line for each one. The email of the other forms is turned off by one `skip_mail: on` line in their Additional Settings; their Mail tab is not changed.

= Can two steps use the same field name? =

They should not. The final email can keep only one value for each field name, so one answer would be lost. The health check of the chain warns about it.

= What does the health check look at? =

Errors (visitors do not see the chain until they are fixed): a missing form (deleted or in the trash), fewer than two steps, or a form used by two chains. Warnings: no page, an unpublished page, a page without the shortcode, a field name used in two steps, the email of the last form (or its Mail (2), when turned on) leaving out a field of an earlier step, the email of a step before the last one turned on again in Contact Form 7, or a file field before the last step.

= Can visitors go back, reload or use two tabs? =

Yes. Back and the progress bar open earlier steps with the answers filled in; if the current step has unsaved changes, the visitor is asked first. A reload keeps the step. If a visitor sends an older tab, they are asked to reload instead of losing answers silently. A visitor cannot jump ahead by changing the address. If you change a chain while a visitor is in the middle, the visitor is shown the step that needs an answer on the next page load. Answers of forms that did not change are kept, even when the steps were reordered or a step was inserted; only a change to the required fields of a form (adding, renaming or removing one, changing its type, making it optional, or adding a consent box) asks for that step again.

= How long are unfinished answers kept? =

Two hours after the last saved step, at most 24 hours in total, and the cookie lasts until the browser is closed. An hourly task removes expired data.

= What if a visitor blocks cookies? =

The plugin needs its own first-party cookie to find the saved answers, so without it the visitor keeps coming back to the first step.

= Do file uploads work? =

Only in the last step, because Contact Form 7 attaches files to the email of the form they are in. File fields in earlier steps are not saved, so their mail-tag appears literally in the email (for example `[your-file]`), and the health check warns about them.

= Do select fields with pipes and acceptance checkboxes work? =

Yes, in every step. In the final email `[field]` gives the part after the pipe and `[_raw_field]` the part before it, for earlier steps too. An acceptance checkbox of an earlier step is ticked again on Back and prints `1` in the email, not the consent text.

= Does it work on multisite? =

Yes, per site, with cookies named `fcms_<site id>_<chain>`. Network activation and deactivation handle every site.

= Is there a size limit? =

Yes. The answers of one step may take up to 20480 bytes (counted as UTF-8, so a Hebrew letter counts two bytes). The `FCMS_MAX_BODY` constant and the `fcms_max_body` filter change it.

= Does it work without JavaScript? =

Yes. Without JavaScript each saved step leads to the next step with a normal page load, also when the chain is placed by a synced pattern, a widget, a template or a page builder. If a step is refused (for example because the saved answers expired), the message is shown: in the form itself when it is the form on screen, otherwise above the step.

= Do my other Contact Form 7 forms change? =

No. Forms that are not in a chain work as before, even on the same page as a chain.

= What does "Form content" do? =

It updates the Form tab of a step from pasted text or an uploaded `.txt` or `.html` file (up to 256 KB). It never changes Mail, Messages or Additional Settings, and keeps up to five previous versions that you can restore. Users without `unfiltered_html` get the same filtering that Contact Form 7 applies.

= Visitors see "Too many forms were started from your connection". =

Many new chains were started from one connection or on the whole site within about ten minutes. This protects the site from flooding. Developers can change the limits with the `fcms_new_drafts_per_ip` and `fcms_new_drafts_total` filters.

= I receive one email per step. =

The email of the interim forms was turned on again. Open the chain and click **Save changes**, or run `wp multi-step-server-form apply <chain>`.

= Step 1 works but the visitor never reaches step 2. =

Check for JavaScript errors from other plugins, make sure cookies are allowed, and check page caching (see the next question).

= Does it work with page caching? =

Pages that show a chain, requests with a plugin cookie (`fcms_` or `__Host-fcms_`) and addresses with the step parameter of a chain, `fcms_step_<chain id>` (the older `fcms_step` is still read), are sent with no-cache headers and `DONOTCACHEPAGE`, which most caching plugins respect. A CDN or proxy cache must be set to bypass these cookies as well.

= My site runs behind a proxy or load balancer that handles HTTPS. =

The plugin uses WordPress's `is_ssl()` to decide on the secure `__Host-` cookie, and it does not trust a forwarded header on its own. If the proxy sends `X-Forwarded-Proto`, add this to `wp-config.php` above the line "That's all, stop editing", but only if the proxy always sets that header itself:

`if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === $_SERVER['HTTP_X_FORWARDED_PROTO'] ) { $_SERVER['HTTPS'] = 'on'; }`

= What happens when I deactivate the plugin? =

Every form of every chain gets its email back, and the chain pages show the shortcode as plain text. The chains are kept: when you activate the plugin again, the interim forms are turned off again. On multisite, network activation and deactivation do this on every site.

= Are my forms or pages deleted when I delete the plugin? =

No. Forms and pages are never deleted. Deleting the plugin gives every form its email back, even when Contact Form 7 is not active, and removes all of the plugin's own data: settings, key, saved answers (also those of chains you deleted earlier), counters and scheduled task, on every site of a multisite network.

= Does the plugin send data anywhere? =

No. It makes no external calls and loads nothing from other sites.

= Can I translate the plugin? =

Yes. It ships with English and Hebrew and a `.pot` file. The text domain is `multi-step-server-form-for-contact-form-7`.

= Where can I read how it works inside the dashboard? =

**Multi Step Forms → Settings & Help** has a step-by-step guide with a numbered screenshot for every step, explains the encryption key, runs the file check, repeats the no-warranty notice and lists the WP-CLI commands.

= Do I need to delete the old version before I update? =

No, and you should not: deleting the plugin removes its data. Upload the new zip and choose **Replace current with uploaded**, or update from the Plugins screen. Chains, settings, the key and unfinished visitor answers are kept, and the plugin sets the chains up again by itself.

= What does the File check do? =

The release zip contains `checksums.json` with the MD5 checksum of every file. The File check on **Settings & Help** compares the files on your site with it and lists changed or missing files, and PHP, JS or CSS files that do not belong to the version (often left over from an older version after a manual upload). It is shown to administrators only and makes no external calls.

= No email arrives at all. =

Send a normal Contact Form 7 form first. If that email does not arrive either, fix the mail settings of the site (for example with an SMTP plugin). Then check the Mail tab of the last form and the health check of the chain.

== Screenshots ==

1. The Chains screen: the list of chains, the own-risk notice, and the two ways to create a chain.
2. The chain editor right after a one-click creation: the health check, the steps, the page and the shortcode.
3. The editor of an existing chain, with Form content (paste or upload, with restore) and Delete chain.
4. Building a new chain from existing Contact Form 7 forms.
5. Settings & Help: a step-by-step guide with a numbered, explained screenshot for every step, plus the file check, the encryption key and the no-warranty notice.
6. The plugin screens in Hebrew, right to left, switched with one button.
7. Step 1 as the visitor sees it, with the progress bar.
8. A validation error on step 2: the step is saved only when the answers are valid.
9. The last step after it was sent: one email with the answers of every step.

== Changelog ==

= 1.0.0 =
* First release.
* An introduction video (English narration and subtitles) is included under `assets/video`.
* Chains of Contact Form 7 forms on one page with a progress bar, Back link and refill of earlier answers.
* Encrypted server-side saving of every interim step, and one email from the last step with the fields of every step.
* Admin screens: chains list with chain ids, one-click creation, building from existing forms, ordering, page selection, health check, form content with backup and restore, delete chain. Usable on small screens and in both directions.
* WP-CLI commands: list, create, apply, import-form, disconnect, with checks of every option.
* Forms created by the plugin use the language of the site, and the final form's email lists the answers of the earlier steps.
* Works without JavaScript (also in synced patterns, widgets and templates), several chains per page with one address parameter each, other address parameters kept as sent, and no-cache headers for chain pages.
* Answers are kept when the steps are reordered or a step is inserted; only a change of the required fields of a form asks for that step again.
* English interface with a per-user switch to Hebrew (right to left).
* Security hardening: rotating token in an HttpOnly cookie, required revision check, strict step order, final fields limited to the final form, single email on parallel final submissions, flood limits, filtered form content, capability and nonce checks on every admin action, HTTPS detected with `is_ssl()` only, validated custom cookie names, a send lock that is never taken over while a slow mail server is still sending.
* "Use at your own risk" notices in the plugin screens and documentation.
* Settings & Help: a step-by-step guide with one numbered screenshot per step, in English and Hebrew, with a table of contents, health check help and troubleshooting.
* Settings & Help: a File check that compares the plugin files with the checksums of the release (checksums.json) and lists changed, missing and left-over files.
* An automatic update step when the plugin files are replaced while the plugin stays active (for example "Replace current with uploaded"): the chains are set up again and the version is recorded. Chains, settings, the key and saved answers are kept.
* Health check: a warning when the email of the last form (Mail, and Mail (2) when it is turned on) leaves out a field of an earlier step, with the list of the missing mail-tags.
* Chain editor: a button "Add the missing fields to the email" that adds one "Label: [field]" line for each missing field, after a confirmation.
* New mail-tag [fcms_all_steps]: every answer of every step, one "Label: answer" line each.
* A consent box on the step just before the last one does not block the last step: the final submission keeps the last form as the current form of Contact Form 7.

== Upgrade Notice ==

= 1.0.0 =
First release.
