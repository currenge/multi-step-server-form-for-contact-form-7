# Multi Step Server Form for Contact Form 7

> As with any plugin that handles form submissions, test your chains on a staging copy of your site before you rely on them, send a few test submissions, and keep regular backups.
> **⚠️ Use at your own risk.** Multi Step Server Form for Contact Form 7 is free software, provided **"as is", without warranty of any kind**. The developer accepts **no responsibility or liability** for the use of this plugin or for anything that may happen as a result of using it, including lost submissions, lost emails or lost data. The full no-warranty terms are in sections 11 and 12 of the [LICENSE](LICENSE) (GNU GPL, version 2 or later).

Multi Step Server Form for Contact Form 7 turns several ordinary Contact Form 7 forms into one multi-step form on a single page. The visitor sees one step at a time, with a progress bar and a Back link. Each step is checked by Contact Form 7 on the server and saved, and only the last step sends an email. That one email can include the answers of every step.

**What makes it different.**

- **Each step is its own Contact Form 7 form.** You edit every step on its own in Contact Form 7: its fields, its validation, its messages. In the chain editor you can reorder the steps, and add or remove a step, without touching the other steps.
- **Each step is processed on the server.** When the visitor sends a step, the answers go to your server, are saved there encrypted, and only then does the next step open. The answers do not depend on the browser keeping them.
- **Each step is validated on the server before the next one.** Contact Form 7 checks the step on the server. A step that fails is not saved and the visitor stays on it, and steps cannot be skipped or sent out of order. Developers can add their own server-side rules to any step with the `fcms_step_validate` filter, change the saved answers of a step with the `fcms_step_data` filter, and check the last step against the answers of every step with the `fcms_final_validate` filter.

Not built in: filling the fields of a later step automatically from earlier answers or from uploaded files. Uploaded files are not kept between steps; a file field belongs in the last step.

You do not need to learn a new form builder. Every step is a normal Contact Form 7 form that you edit in Contact Form 7, with the same fields, the same validation and the same Mail tab. The plugin only connects the forms, keeps the answers in between, and puts them together at the end.

---

## Contents

1. [Before you start](#before-you-start)
2. [What you need](#what-you-need)
3. [Installation](#installation)
4. [Step-by-step guide](#step-by-step-guide)
   1. [Create a chain in one click](#step-1-create-a-chain-in-one-click)
   2. [Or build a chain from forms you already have](#step-2-or-build-a-chain-from-forms-you-already-have)
   3. [The chain editor](#step-3-the-chain-editor)
   4. [Edit the fields of each step in Contact Form 7](#step-4-edit-the-fields-of-each-step-in-contact-form-7)
   5. [Write the email in the Mail tab of the last form](#step-5-write-the-email-in-the-mail-tab-of-the-last-form)
   6. [The page as the visitor sees it](#step-6-the-page-as-the-visitor-sees-it)
   7. [The finished screen and the one email](#step-7-the-finished-screen-and-the-one-email)
   8. [Health check warnings and how to fix them](#step-8-health-check-warnings-and-how-to-fix-them)
   9. [Troubleshooting](#step-9-troubleshooting)
5. [Settings and Help](#settings-and-help)
6. [Hebrew interface](#hebrew-interface)
7. [Introduction video](#introduction-video)
8. [WP-CLI commands](#wp-cli-commands)
9. [Privacy and security](#privacy-and-security)
10. [Updating to a new version](#updating-to-a-new-version)
11. [Deactivating and deleting the plugin](#deactivating-and-deleting-the-plugin)
12. [For developers: settings and filters](#for-developers-settings-and-filters)
13. [What was tested](#what-was-tested)
14. [License and disclaimer](#license-and-disclaimer)

A long list of questions and answers about every part of the plugin is in [FAQ.md](FAQ.md). The step-by-step guide is also available in Hebrew: [docs/GUIDE-he.md](docs/GUIDE-he.md).

---

## Before you start

Please read this short section even if you skip the rest.

The plugin turns off the email of every step except the last one, because those steps only save answers. It does this with one `skip_mail: on` line that it adds to the Additional Settings of those forms, between two `# multi-step-server-form` comment lines; the Mail tab is not changed. The line is removed when a form leaves the chain, when the chain is deleted, and when the plugin is deactivated or deleted, so no form stays silent by mistake.

As with any plugin that handles form submissions, test your chains yourself before you depend on them. Send a few test submissions, check that the email arrives with all the answers, and keep a backup of your site. The plugin is provided at your own risk, as described in the [disclaimer](#license-and-disclaimer).

## What you need

- WordPress 7.1 or later.
- PHP 8.3 or later, with the sodium extension. Sodium has been bundled with PHP since version 7.2, and most hosts enable it, but you may want to check with your host.
- Contact Form 7. The plugin was tested with Contact Form 7 version 6.2.6. The plugin declares Contact Form 7 as a required plugin, so WordPress will not activate the plugin until Contact Form 7 is installed and active.
- An administrator account. Only users who can manage options (administrators) can open the plugin screens.

## Installation

1. Install and activate **Contact Form 7** from **Plugins → Add New Plugin**.
2. In **Plugins → Add New Plugin → Upload Plugin**, choose the file `multi-step-server-form-for-contact-form-7.zip`, click **Install Now**, and then **Activate**. You can also unzip the file and upload the `multi-step-server-form-for-contact-form-7` folder to `/wp-content/plugins/`.
3. A new **Multi Step Forms** item appears in the dashboard menu, with two screens: **Chains** and **Settings & Help**.

On activation the plugin creates a random encryption key and stores it in the database. You do not need to edit `wp-config.php`. Nothing is sent anywhere: the plugin makes no calls to outside services.

Already using an older version? See [Updating to a new version](#updating-to-a-new-version): you do not need to remove the old version first.

## Step-by-step guide

The same guide, with the same pictures, is on the **Multi Step Forms → Settings & Help** screen inside the plugin. The red numbers in each picture match the numbered explanations of that step.

### Step 1: Create a chain in one click

The quickest way to start. Open **Multi Step Forms → Chains** and use the **Create a new chain** box.

![The "Create a new chain" box on the Chains screen, with the chain name, the number of steps, the page and the "Create chain" button](docs/images/docs-en-guide-01-create-chain.png)

1. Type a name for the chain, for example "Service request". The new page gets the same name.
2. Choose how many steps the chain has, from 2 to 20. Each step is one Contact Form 7 form.
3. Choose the page. The default, **Create a new page for this chain**, makes a new page with the shortcode already in it.
4. Click **Create chain**. The plugin creates one blank form per step and the page, turns off the email of every step except the last one, and opens the chain editor.

The new forms are named after the chain (for example "Service request – Step 1"). Every step except the last one gets a starter field (`[step-1-answer]`, `[step-2-answer]` and so on) and a **Next** button. The last form keeps the normal Contact Form 7 starter fields and email, and its message body also lists the starter fields of the earlier steps, so the first test email already shows every answer. The texts of the new forms are in the language of the site. The chain already works at this point: open the page and you will see step 1.

### Step 2: Or build a chain from forms you already have

If your forms already exist in Contact Form 7, click **Choose forms** in the **Build from existing forms** box.

![The screen for a new chain from existing forms, with two forms added as steps, the page choice and the "Create chain" button](docs/images/docs-en-guide-02-build-from-forms.png)

1. In **Add a step**, choose a form. A form can belong to only one chain, so a form that is already used in another chain is shown but cannot be chosen. You can also choose "+ New blank form".
2. Click **Add**. Repeat for every step, in the order the visitor fills them in.
3. Change the order by dragging a step, or with **Up** and **Down**. **Remove** takes a form out of the list; the form itself is not deleted.
4. Choose the page that shows the chain: a new page, an existing page, or no page for now.
5. Click **Create chain**.

Remember that the **last** form is the one that sends the email.

### Step 3: The chain editor

Click the name of a chain on the Chains screen to open its editor. The list also shows the id of each chain under its name; the id is used in the shortcode and in the WP-CLI commands.

![The chain editor with the health check, the list of steps and their labels, "Add a step", the page, the shortcode and the "Save changes" button](docs/images/docs-en-guide-03-chain-editor.png)

1. **Health check**: tells whether the chain is ready. "All checks passed" means the chain is active. [Step 8](#step-8-health-check-warnings-and-how-to-fix-them) explains the warnings.
2. **Steps**: the forms in the order the visitor fills them in. Drag a step by its handle, or use **Up** and **Down**, to change the order. Click the name of a form to open it in Contact Form 7. **Remove** takes a form out of the chain; the form is kept and sends its own email again.
3. The label shows what each step does: "Final step: sends the email" for the last step, "Sends no email (answers are saved)" for every other step.
4. **Add a step**: adds another existing form, or a new blank form, at the end of the list. A chain needs at least two forms; if you try to save fewer, the editor shows the error next to the steps and keeps everything you typed.
5. **Page**: the page that shows the chain. The plugin adds the shortcode to the page you choose.
6. **Shortcode**: the **Copy** button copies it, for example `[multi_step_server_form id="order_request"]`, if you want to show the chain on another page yourself.
7. Click **Save changes**. Nothing is changed before you save.

Further down, the editor has two more sections:

- **Form content**: an optional way to update the Form tab of each step by pasting its text or uploading a `.txt` or `.html` file. The plugin writes only the Form tab (never Mail, Messages or Additional Settings) and keeps up to five previous versions that you can restore with **Restore the previous version**. Administrators without the `unfiltered_html` capability get the same filtering that Contact Form 7 applies.
- **Delete chain (forms and page are kept)**: deletes only the chain. The forms and the page are kept, and every form sends its own email again.

### Step 4: Edit the fields of each step in Contact Form 7

Each step is a normal Contact Form 7 form. In the chain editor, click the name of a step to open it (or open it from **Contact → Contact Forms**).

![The Form tab of step 2 in Contact Form 7, with a field named fc-email](docs/images/docs-en-guide-04-cf7-form-tab.png)

1. In the **Form** tab, add the fields of this step. Give each field a name that no other step uses, for example `fc-name` in step 1 and `fc-email` in step 2. Two fields with the same name would overwrite each other in the email, and the health check warns about it.
2. You do not need to change the email settings of the first steps. The plugin turns their email off for you with a `skip_mail` line in the **Additional Settings** tab, and removes the line when the form leaves the chain.

Then click **Save** in Contact Form 7. You can also paste the text of each form in **Form content** at the bottom of the chain editor.

A few field types need a word:

- **File fields** work only in the last step, because Contact Form 7 attaches files to the email of the form they are in. File fields in earlier steps are not saved, so their mail-tag appears literally in the email (for example `[your-file]`), and the health check warns about them.
- **Drop-down menus, radio buttons and checkboxes with pipes** (`"Label|value"`) work in every step: in the final email `[field]` gives the part after the pipe and `[_raw_field]` the part before it, for earlier steps too.
- **Acceptance checkboxes** are ticked again when the visitor goes back. In the final email an acceptance field of an earlier step prints `1` when it was accepted, not the consent text. Write the text you need next to the mail-tag.
- **Size.** The answers of one step may take up to 20480 bytes, counted as UTF-8 (a Hebrew letter counts two bytes). Larger steps are refused with a message.

### Step 5: Write the email in the Mail tab of the last form

Only the last form of the chain sends an email. Open it in Contact Form 7, then open its **Mail** tab.

![The Mail tab of the last form in Contact Form 7. The message body uses fields from all three steps](docs/images/docs-en-guide-05-cf7-mail-tab.png)

1. The list of mail-tags includes the fields of every step of the chain, not only the fields of this form.
2. Fill in **To**, **From** and **Subject** as for any Contact Form 7 form.
3. In **Message body**, use the fields of every step, for example `[fc-name]` from step 1, `[fc-email]` from step 2 and `[fc-message]` from step 3. Then save the form.

**Shortcut:** put `[fcms_all_steps]` in **Message body**. It prints every answer of every step, one "Label: answer" line each, with an empty line between steps. The label is the text of the `<label>` around the field in the Form tab, or the field name when there is none. Consent boxes, files and anti-spam fields are left out.

If the email leaves out a field of an earlier step, the health check of the chain warns you, and the button **Add the missing fields to the email** adds one line for each missing field (see [step 8](#step-8-health-check-warnings-and-how-to-fix-them)).

You do not need to change the Mail tab of the other steps. Mail (2), the autoresponder of Contact Form 7, works in the last form as usual.

### Step 6: The page as the visitor sees it

Open the page of the chain to test it. The visitor sees one step at a time, in the language of the site.

![Step 2 of 3 on the page: the progress numbers, the Back link, an email field with an error message, and the button](docs/images/docs-en-guide-06-visitor-step.png)

1. The numbers show the progress. A step that is already done can be clicked to go back to it.
2. **Back** returns to the previous step. The answers given there are filled in again. If the visitor changed the current step without sending it, they are asked before they leave it.
3. Each step is checked by Contact Form 7 on the server when the visitor clicks the button, so a mistake, such as an email address that is not valid, is shown on the same step. The step is saved only when its answers are valid.
4. The button saves the step on the server and opens the next step.

A few details that help in practice:

- If the visitor reloads the page, they stay on the step they reached. A visitor cannot jump ahead by changing the address.
- The step is kept in the address as `fcms_step_<chain id>` (for example `?fcms_step_order_request=2`), so several chains on one page stay apart. Other parameters of the address, such as `utm_source`, are kept.
- If you change a chain while a visitor is in the middle, the visitor is shown the step that needs an answer on the next page load. Answers of forms that did not change are kept, even when you reordered the steps or inserted a step.
- JavaScript is not required. Without it, each saved step leads to the next step with a normal page load, with a **Continue to step N** link as a fallback.
- If the visitor has the same chain open in two tabs and sends an older tab, they are asked to reload the page instead of losing answers silently.
- Saved answers expire two hours after the last saved step, and in any case 24 hours after the first one.
- Ordinary Contact Form 7 forms on your site are not affected, even on the same page as a chain.

### Step 7: The finished screen and the one email

![The thank-you message after the last step, and the one email with the answers of all three steps](docs/images/docs-en-guide-07-finished-and-email.png)

1. After the last step, the visitor sees the usual thank-you message of Contact Form 7.
2. You receive one email, written by the Mail tab of the last form, with the answers of every step. The saved steps are then removed from the server. Even if the last step is sent twice at the same moment (a double click, two tabs), only one email is sent.

### Step 8: Health check warnings and how to fix them

The health check at the top of the chain editor lists what needs attention. A **warning** means the chain works, but something should be fixed. An **error** locks the chain: its forms refuse submissions and send no email until it is fixed, and administrators see a short message on the page instead of the chain.

![A health check with three warnings: the page has no shortcode, the email leaves out a field of an earlier step, and one field name is used in two steps](docs/images/docs-en-guide-08-health-check.png)

1. "The page does not contain the shortcode of this chain": click **Add the shortcode to the page**, or paste the shortcode into the page yourself.
2. "The Mail tab of the last form does not show these answers of earlier steps": click **Add the missing fields to the email** and confirm. One line `Label: [field]` is added for each missing field, above the signature line (`-- `) of the email, or at its end. You can edit the lines later in the Mail tab. Or put `[fcms_all_steps]` in the message body. The same check covers Mail (2) when it is turned on.
3. "The field ... appears in steps ...": rename the field in one of the forms, so that each step uses its own names.

Other messages you may see:

| Message | What to do |
|---|---|
| No page is linked to this chain. | Choose a page in **Page of this chain** and save. |
| The page of this chain is not published. | Publish the page in WordPress. |
| The email of step N is not turned off in Contact Form 7. | Click **Save changes** in the chain editor (or run `wp multi-step-server-form apply <chain>`). |
| Step N has a file field. | Move the file field to the last step. |
| Form N does not exist or is in the trash. (error) | Restore the form in Contact Form 7, or remove the step and choose another form. |
| A chain needs at least two forms. (error) | Add another step and save. |
| Form N is used in more than one chain. (error) | Remove the form from one of the chains. |

### Step 9: Troubleshooting

![The Additional Settings tab of step 1 in Contact Form 7, with the lines that the plugin added to turn the email of the step off](docs/images/docs-en-guide-09-additional-settings.png)

1. The **Additional Settings** tab of every step except the last one holds the lines of the plugin, between `# multi-step-server-form:begin` and `# multi-step-server-form:end`. They turn the email of that step off. Do not edit or remove them; the plugin manages them.

- **Caching or a CDN.** The chain page must not be cached. The plugin sends no-cache headers and defines `DONOTCACHEPAGE` (respected by most caching plugins), but some caching plugins and every CDN or reverse-proxy cache need a rule: exclude the chain page from the cache, and bypass the cache for visitors who have a cookie whose name starts with `fcms_` or `__Host-fcms_`. See [Page caching and CDNs](#page-caching-and-cdns).
- **No email received.** First send a normal Contact Form 7 form on your site. If that email does not arrive either, the mail settings of the site need fixing, for example with an SMTP plugin. Then check the Mail tab of the last form, and check that the health check shows no error.
- **One email per step.** The email of the interim forms was turned on again in Contact Form 7. Open the chain and click **Save changes**, or run `wp multi-step-server-form apply <chain>`.
- **File fields.** Put them in the last step only. Files are not kept between steps.
- **Step 1 works but the visitor never reaches step 2.** Check for JavaScript errors from other plugins, make sure cookies are allowed, and check page caching.
- **Deactivation.** Deactivating the plugin gives every form its email back, and the page shows the shortcode as plain text until you activate it again. See [Deactivating and deleting the plugin](#deactivating-and-deleting-the-plugin).

## Settings and Help

**Multi Step Forms → Settings & Help** starts with a table of contents and the step-by-step guide above, with the same numbered pictures (the Hebrew pictures when the plugin screens are in Hebrew). It then explains how the encryption key is kept, runs a file check, repeats the no-warranty notice, explains deactivation, and lists the WP-CLI commands. The pictures are files inside the plugin; the screen loads nothing from other sites.

The encryption key is created automatically and kept in the database. If you prefer to keep it outside the database, the screen shows a ready-made `define( 'FCMS_KEY', '…' );` line with a random key that you can copy into `wp-config.php` (a new random key is suggested each time the screen loads; any of them works), above the line "That's all, stop editing". If you set a key that is shorter than 32 characters, the screen warns you. Changing the key means that visitors who are in the middle of a chain at that moment have to start again.

**File check.** Every release zip contains a `checksums.json` file with the MD5 checksum of every file of that version. The **File check** section compares the files on your site with that list. It shows "All N plugin files match version X." when everything is in place. Otherwise it lists changed files, missing files, and PHP, JS or CSS files that are not part of the version (usually left over from an older version after the plugin was uploaded by hand). Only administrators see it, it runs only when the screen is opened, and it reads only files inside the plugin folder.

## Hebrew interface

The plugin screens are in English, left to right. The **Hebrew** button at the top of every plugin screen switches the plugin screens to Hebrew, right to left, for your user only. The **English** button switches back. Other users and the rest of the dashboard are not affected.

![The chain editor in Hebrew, right to left](docs/images/he/docs-he-guide-03-chain-editor.png)

Visitors see the plugin's messages in the language of the site. The plugin ships with English and Hebrew translations, and a `.pot` file for other languages. A Hebrew version of the step-by-step guide is in [docs/GUIDE-he.md](docs/GUIDE-he.md).

## Introduction video

The plugin folder contains a short introduction video of about 72 seconds, with English narration and English subtitles: `assets/video/mssf-intro-en.mp4` (about 3.2 MB) and the subtitles file `assets/video/mssf-intro-en.srt`. The video shows how to create a chain, edit the steps in Contact Form 7, write the email, and what the visitor sees. The plugin does not load or play the files; open them from the plugin folder with any video player. The video makes no external calls. A link to the same video on YouTube may be added to `readme.txt` later.

## WP-CLI commands

Everything you can do on the screens can also be done from the command line:

```
wp multi-step-server-form list
wp multi-step-server-form create --title="Order" --steps=3
wp multi-step-server-form create --title="Order" --forms=12,13,14 --page=new
wp multi-step-server-form apply <chain>
wp multi-step-server-form import-form <chain> <step> <file>
wp multi-step-server-form disconnect <chain>
```

- `list` shows every chain with its forms, page and status.
- `create` creates a chain, either with new forms (`--steps`, a whole number from 2 to 20) or from existing forms (`--forms`, form ids above 0 in order, separated by commas). `--page` can be `new`, `none` or the id of an existing page. Any other value stops the command with an error message and a non-zero exit code. If the id made from the name is already taken, a number is added (for example `order_2`) and a warning tells you the new id.
- `apply` runs the setup of a chain again (the `skip_mail` line on interim steps, email on for the last form).
- `import-form` writes the content of a file into the Form tab of one step, with a backup.
- `disconnect` deletes a chain (the forms and the page are kept) and gives every form its email back.

## Privacy and security

The plugin makes **no calls to external services** and loads no files from other sites.

While a visitor fills in the steps, their answers are stored in your own database as a WordPress transient, **encrypted** with libsodium (`secretbox`). The transient is linked to a random token in a cookie named `fcms_<chain>` (`fcms_<site id>_<chain>` on multisite, with the `__Host-` prefix on HTTPS sites). The cookie is `HttpOnly` and `SameSite=Lax`, so page scripts cannot read it. The token changes every time a step is saved. The answers are deleted as soon as the final email is sent, and expire on their own as described above. The final email itself is sent by Contact Form 7 in the usual way, so it is stored or logged only if you use another plugin that does that.

The plugin was reviewed for common attacks, and protections are built in. Every admin action checks both the administrator capability and a security token (nonce). Every interim step is validated on the server by Contact Form 7 before it is saved. Steps cannot be skipped or sent out of order. A submission from an older tab is detected. Only the final form's own fields are taken from the final request, and the answers of earlier steps come only from the encrypted server copy. Two final submissions at the same moment send only one email: an atomic lock in the database lets one request send, and then turns into a "sent" marker so that a late duplicate cannot send again. New drafts are limited per connection and per site to slow down flooding. Uploaded form content is limited to `.txt` and `.html` files and is filtered for users without `unfiltered_html`.

No software is free of bugs, and no list of protections is a guarantee. Please keep WordPress, PHP, Contact Form 7 and the plugin up to date, and use the plugin at your own risk.

### Page caching and CDNs

Answers depend on the visitor's cookie, so chain pages must not be cached. The plugin sends no-cache headers and defines `DONOTCACHEPAGE` (respected by most caching plugins) on a page that shows a chain, on any request with a plugin cookie (`fcms_…` or `__Host-fcms_…`), and on any address with a `fcms_step…` parameter. A CDN or reverse-proxy cache does not see `DONOTCACHEPAGE`, so set it to bypass the cache for these cookies.

### HTTPS behind a proxy

The plugin decides whether to use the `Secure` `__Host-` cookie with WordPress's `is_ssl()` only. It does not trust `X-Forwarded-Proto` by itself, because any client can send that header. If your site runs behind a proxy or load balancer that handles HTTPS and always sets this header, tell WordPress in `wp-config.php`, above the line "That's all, stop editing":

```php
if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === $_SERVER['HTTP_X_FORWARDED_PROTO'] ) {
	$_SERVER['HTTPS'] = 'on';
}
```

### Privacy policy

If you add a privacy policy to your site, you may want to mention that multi-step forms keep the answers in an encrypted temporary record and a cookie until the form is sent. This is a suggestion only, not legal advice.

## Updating to a new version

You do not need to delete or deactivate the old version, and you should not: deleting the plugin removes its data. To update by hand:

1. Take a backup of your site.
2. In **Plugins → Add New Plugin → Upload Plugin**, upload the zip of the new version (for example `multi-step-server-form-for-contact-form-7.zip`) and click **Install Now**.
3. WordPress sees that the plugin is already installed and offers **Replace current with uploaded**. Click it.

The plugin stays active, and your chains, settings, encryption key and the answers of visitors who are in the middle of a chain are kept. Because the plugin is not activated again, the plugin runs its own update step the next time an administrator opens the dashboard (or on the next WP-CLI command or scheduled task): it records the new version and sets every chain up again, which changes nothing when everything is already in place. Then open **Multi Step Forms → Settings & Help** and check that the **File check** says that all files match the new version. If it lists extra files, they are left over from an older version and can be deleted.

To check the zip itself before you upload it, compare its checksum with the one published with the release, for example with `sha256sum multi-step-server-form-for-contact-form-7.zip` (Linux), `shasum -a 256 multi-step-server-form-for-contact-form-7.zip` (macOS) or `Get-FileHash multi-step-server-form-for-contact-form-7.zip` (Windows PowerShell).

## Deactivating and deleting the plugin

**Deactivating** the plugin gives every form of every chain its email back (the plugin removes its `skip_mail` lines), and the chain pages show the shortcode as plain text. The chains are kept, and activating the plugin again sets them up again. On multisite, network activation and deactivation do this on every site. You do not need to delete your chains before you deactivate; delete a chain only when you want to remove it for good.

**Deleting** the plugin from the Plugins screen runs a clean-up on every site of a multisite network. Every form of every chain gets its email back, even when Contact Form 7 is not active at that moment. Then all of the plugin's data is removed: chains, encryption key, the stored plugin version, form sources and backups, saved answers of visitors (also those of chains you deleted earlier), locks, flood counters and the scheduled task. **Your forms and pages are never deleted.**

## For developers: settings and filters

You can change the defaults by defining constants in `wp-config.php`:

| Constant | Default | Meaning |
|---|---|---|
| `FCMS_KEY` | (none) | Encryption key. When it is not set, a random key is kept in the database. |
| `FCMS_TTL` | `7200` | Seconds a draft lives after the last saved step. |
| `FCMS_CAP` | `86400` | Maximum lifetime of a draft in seconds, from its first step. |
| `FCMS_MAX_BODY` | `20480` | Maximum size of one saved step, in bytes of its UTF-8 JSON form. |
| `FCMS_REV_CHECK` | `true` | Detect submissions from an older tab. |
| `FCMS_STRICT_ORDER` | `true` | Refuse a step when an earlier step was not saved. |
| `FCMS_ENABLED` | `true` | Set to `false` to turn off the front-end behaviour of every chain. |

Filters, all prefixed with `fcms_`: `fcms_error_message`, `fcms_response_key`, `fcms_merge_steps`, `fcms_final_posted_data`, `fcms_final_validate`, `fcms_max_body`, `fcms_new_drafts_per_ip` (default 30 new drafts from one connection in about 10 minutes), `fcms_new_drafts_total` (default 1000 new drafts on the whole site in about 10 minutes), `fcms_no_cors_namespaces`, `fcms_step_data`, `fcms_step_validate`, `fcms_invalidate_steps` and `fcms_refill_value`. Each filter is documented in the source where it is applied.

## What was tested

Version 1.0.0 was tested by the developer on WordPress 7.2 with Contact Form 7 6.2.6 on four PHP versions: 8.3.6 (Ubuntu build), and 8.4.28, 8.5.13 and 8.6.0 (built from the official PHP source code), always with the PHP built-in server and a SQLite database. On each of the four versions every PHP file passed the syntax check, Plugin Check 2.2.0 reported no errors (static and runtime checks), and with all PHP errors displayed (E_ALL) the plugin code raised no notice, warning or deprecation. The Plugin Check admin screen test was run on PHP 8.3.6 only. PHP 8.5 and 8.6 print deprecation notices that come from WP-CLI, the testing tool, and not from the plugin. On each version a smoke test passed: a three-step chain created with WP-CLI, all three steps submitted by a visitor with one email holding every answer, the switch to the Hebrew interface, and the WP-CLI list command. These tests describe one environment and are not a promise that the plugin works on your site.

These tests describe one environment on one date. They are not a promise that the plugin will work on your site. Please test it yourself.

## License and disclaimer

Multi Step Server Form for Contact Form 7 is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 2 of the License, or (at your option) any later version. The full license is in the [LICENSE](LICENSE) file.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

In plain words: **you use the plugin at your own risk.** The plugin is provided as is. As sections 11 and 12 of the license say, the entire risk as to the quality and performance of the program is with you, and no copyright holder or distributor is liable to you for damages, including lost data, lost submissions or lost emails, arising from the use or inability to use the program, unless required by applicable law. This paragraph summarises the license for convenience; the license text is what applies. It is not legal advice.

"Contact Form 7" is the name of a separate plugin by its own author. Multi Step Server Form for Contact Form 7 is an independent add-on and is not affiliated with or endorsed by Contact Form 7 or its author. "WordPress" is a trademark of the WordPress Foundation.
