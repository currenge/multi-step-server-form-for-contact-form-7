# Multi Step Server Form for Contact Form 7: Frequently Asked Questions

> As with any plugin that handles form submissions, test your chains before you rely on them, send a few test submissions, and keep backups.
> **⚠️ Use at your own risk.** Multi Step Server Form for Contact Form 7 is free software, provided **"as is", without warranty of any kind**. The developer accepts **no responsibility or liability** for the use of the plugin or for anything that may happen as a result of using it, including lost submissions, lost emails or lost data. See sections 11 and 12 of the [LICENSE](LICENSE). Nothing in this FAQ is a warranty or legal advice.

The answers below describe version 1.0.0. A step-by-step guide with pictures is in [README.md](README.md#step-by-step-guide) and on the **Multi Step Forms → Settings & Help** screen. If something here does not match what you see, the plugin's behaviour on your site is what counts, and you are welcome to report the difference.

---

## General

### What does the plugin do, in one sentence?

It shows several Contact Form 7 forms as the steps of one form on a single page, saves the answers of each step on the server, and lets the last form send one email with all the answers.

### Why not just build one long Contact Form 7 form?

You can, and for short forms that is often simpler. A chain helps when a form is long enough that visitors give up, when you want each part checked before the visitor moves on, or when you want to reuse forms you already have. Because every step is checked on the server before it is saved, the visitor sees mistakes early, close to where they made them.

### Is the plugin a form builder?

No. You build and edit every step in Contact Form 7, as usual. The plugin only connects the forms into a chain, keeps the answers in between, and merges them for the final email.

### Is the plugin made by the author of Contact Form 7?

No. Multi Step Server Form for Contact Form 7 is an independent add-on. It is not affiliated with or endorsed by Contact Form 7 or its author.

### Is it free?

Yes. The plugin is free software under the GNU General Public License, version 2 or later. There is no paid version, no account and no tracking.

### Is there a video that shows how it works?

Yes. The plugin folder contains a short introduction video with English narration and English subtitles: `assets/video/mssf-intro-en.mp4` and `assets/video/mssf-intro-en.srt`. The plugin does not load or play them; open them from the plugin folder with a video player. See [Introduction video](README.md#introduction-video).

### Who is responsible if something goes wrong?

As with any plugin that handles form submissions, test your chains on a staging site, send test submissions, and keep backups. Beyond that, the responsibility is yours: the plugin is provided as is, without any warranty, and the developer accepts no liability for any loss or damage that may result from using it. This is the standard position of free software under the GPL (sections 11 and 12 of the license).

---

## Requirements and installation

### What do I need?

WordPress 7.1 or later, PHP 8.3 or later with the sodium extension, and Contact Form 7. Version 1.0.0 was tested with WordPress 7.2, Contact Form 7 6.2.6 and PHP 8.3.6, 8.4.28, 8.5.13 and 8.6.0.

### Why does WordPress refuse to activate the plugin?

The plugin declares Contact Form 7 as a required plugin. Install and activate Contact Form 7 first, then activate the plugin.

### How do I check that my server has sodium?

Sodium has been bundled with PHP since version 7.2 and most hosts enable it. **Tools → Site Health → Info → Server** in WordPress shows the PHP version, and your host can confirm the extensions. If sodium is missing, the plugin cannot encrypt the saved steps, so ask your host to enable it.

### Do I need to edit wp-config.php?

No. On activation the plugin creates a random encryption key and stores it in the database. Keeping the key in `wp-config.php` instead is optional (see [Encryption key](#encryption-key)).

### Who can use the plugin screens?

Only users who can manage options, which normally means administrators. Editors, authors and subscribers do not see the menu and cannot run any action of the plugin, even with a direct link.

### Does it work on multisite?

Yes, per site. Each site has its own chains, key and data, and its cookies are named `fcms_<site id>_<chain>`, so sites of one network that share a cookie path stay apart. Network activation and deactivation set up or turn off the chains of every site, and uninstalling cleans up every site. As always, test it on your network first.

---

## Creating chains

### What is the fastest way to start?

Open **Multi Step Forms → Chains**, type a name in **Create a new chain**, choose the number of steps and "Create a new page for this chain", and click **Create chain**. The plugin creates the forms and the page, and the chain works immediately. Then replace the starter fields of each form with your own.

### What does "Create chain" create, exactly?

One Contact Form 7 form per step, named "<chain name> – Step 1", "– Step 2" and so on, and, if you chose a new page, one page with the shortcode. Every step except the last gets a single starter field (`[step-1-answer]`, `[step-2-answer]` ...) and a **Next** button, and its email is turned off. The last form gets the normal Contact Form 7 starter fields and email, and its message body also lists the starter fields of the earlier steps, so the first test email shows every answer.

### Why are new forms in my site's language?

Visitors see the forms, so the plugin creates them in the language of the site (for example a Hebrew **Next** button on a Hebrew site), whatever language you chose for the plugin screens. The same is true for `wp multi-step-server-form create`.

### Can I use forms I already have?

Yes. Click **Choose forms** in **Build from existing forms**, add the forms in order, choose the page, and save. You can mix existing forms and new blank forms.

### How many steps can a chain have?

At least two. The one-click screen offers 2 to 20 steps. There is no separate limit when you build from existing forms, but very long chains are harder for visitors.

### Can one form be part of two chains?

No. A form can belong to one chain only, because the plugin changes its email settings for that chain. Forms already used by another chain are shown in the list but cannot be chosen.

### Can I have several chains on my site?

Yes. Each chain has its own forms, page and shortcode.

### Can I put two chains on the same page?

Yes. Each chain keeps its step in its own address parameter, `fcms_step_<chain id>`, so two chains on one page do not affect each other. Other parameters of the address, such as `utm_source`, are kept as the browser sent them (line breaks encoded as %0D or %0A are removed for safety) when the visitor moves between steps. Links with the older `fcms_step` parameter still work, but on a page with two chains that parameter moves both chains, so link with the parameter of each chain. One chain per page is still the simplest for visitors.

### What is the chain id, and can I change it?

The id is created from the chain name when the chain is created (for example `order_request`) and is used in the shortcode, in the step parameter of the address, in the cookie name and in the WP-CLI commands. The chains list shows it under each name. If the id is already taken, a number is added (`order_request_2`); `wp multi-step-server-form create` warns you when that happens. The id does not change when you rename the chain, so that existing pages keep working.

### Can I put the shortcode on a page myself?

Yes. Copy it with the **Copy** button, for example `[multi_step_server_form id="order_request"]`, and paste it into any page. Then choose that page in the chain editor, so that the health check knows where the chain lives. The page needs only the shortcode; the plugin draws the progress bar and the forms.

---

## Editing chains

### How do I change the order of the steps?

Open the chain, drag a step by its handle or use the **Up** and **Down** buttons, and click **Save changes**. The last form in the list is always the final step that sends the email. The plugin updates the email settings of the forms for you when you save.

### What happens when I remove a step?

The form leaves the chain, the plugin removes its `skip_mail` line so that it sends its own email again, and the form itself is kept in Contact Form 7. The chain must still have at least two forms; if you try to save fewer, the editor shows an error next to the steps and keeps what you typed.

### Can I change the steps while visitors are filling them in?

Yes. The saved answers remember which form, and which required fields of the form, each step came from. A visitor who is in the middle is shown the step that needs an answer on the next page load, instead of sending an incomplete email:

- If you reorder the steps, the answers of every form are kept and filled in again under the form's new place.
- If you insert a step, only the new step is asked; the answers of the other forms are kept.
- If you remove a form from the chain, its answers are no longer used. If you add the same form back before the visitor saves another step, the answers come back, still checked against the form's required fields.
- Adding or editing an optional field keeps the answers. Only a change to the required fields of a form (adding, renaming or removing one, changing its type, making it optional, or adding a consent box) asks for that step again.

### Why are there "Sends no email (answers are saved)" and "Final step" badges?

They show what each form does in the chain. Interim steps only save answers, so their email is off. The final step sends the one email of the chain.

### I changed the order and the email now comes from a different form. Why?

The email is always sent by the last form in the chain. When a form becomes the last one, its own Mail tab is used; when it stops being last, a `skip_mail` line turns its email off and its Mail tab stays as it was. Check the Mail tab of the form that is now last.

### What does the Health check look at?

Errors (the chain is not shown to visitors until you fix them): a form of the chain no longer exists or is in the trash (a trashed form counts as missing until you restore it), the chain has fewer than two steps, or a form is used by two chains. Warnings (the chain still runs): no page is linked, the page is not published, the page does not contain the shortcode, the same field name appears in two steps, the email of the last form (or its Mail (2), when turned on) leaves out a field of an earlier step, the email of an interim step was turned on again, or a step before the last one has a file field.

### What do visitors see when a chain has an error?

Nothing from the chain. Logged-in administrators see a short message on the page that explains that the chain is not valid and should be fixed in the plugin.

---

## Fields and the email

### Why must every step use different field names?

At the end, the answers of all steps are put together into one set of fields for the final email. If two steps use the same name, only one value can survive, so one answer would be lost. The health check warns you when this happens.

### How do I put the answers of earlier steps in the email?

Write the email in the Mail tab of the **last** form and use the mail-tags of every step, for example `[your-name]` from step 1 and `[your-email]` from step 2. The plugin adds the fields of the earlier steps to the list of mail-tags that Contact Form 7 shows in the Mail tab of the last form.

### Is there one mail-tag for all the answers?

Yes: `[fcms_all_steps]`. In the email of the last form it prints every answer of every step, one "Label: answer" line each, with an empty line between steps. The label is the text of the `<label>` around the field in the Form tab, or the field name when there is none. Consent boxes, files and anti-spam fields are left out. In an HTML email the answers are escaped.

### The email does not show an answer of an earlier step. What do I do?

Open the chain. If the email of the last form leaves out a field of an earlier step, the health check shows the warning "The Mail tab of the last form does not show these answers of earlier steps", with the missing mail-tags. Click **Add the missing fields to the email** and confirm: one line `Label: [field]` is added for each missing field, above the signature line (`-- `) of the email, or at its end. Or put `[fcms_all_steps]` in the message body. Forms that you connect from existing forms keep their own email text, so this check is the way to see what is missing.

### Do I need to change the Mail tab of the interim steps?

No. The plugin turns their email off for you by adding one `skip_mail: on` line to their Additional Settings, between `# multi-step-server-form:begin` and `# multi-step-server-form:end` comment lines. It does not change their Mail tab, so there is nothing to back up. The lines are removed when the form leaves the chain or the plugin is deactivated.

### Can I use Mail (2), the autoresponder?

Yes, on the last form, as usual. `skip_mail` turns off Mail and Mail (2) of the interim steps, and both come back when the line is removed.

### Do file uploads work in interim steps?

No. Contact Form 7 attaches uploaded files to the email of the form they are in, and interim steps do not send email. Files of earlier steps are not saved, so the mail-tag of such a field appears literally in the email (for example `[your-file]`), and the health check warns when a step before the last one has a file field. Put file fields in the last step.

### Do drop-down menus, radio buttons and checkboxes with pipes work?

Yes, in every step. As in Contact Form 7, with an option such as `"Sales team|sales@example.com"` the mail-tag `[field]` gives the part after the pipe and `[_raw_field]` the part before it. This works for fields of earlier steps too, and the choice is selected again when the visitor goes back.

### How do acceptance checkboxes appear in the email?

An acceptance checkbox is ticked again when the visitor goes back. In the final email, an acceptance field of an earlier step prints `1` when it was accepted; the consent text that Contact Form 7 uses for an acceptance field of the same form is not available for earlier steps. Write the text you need next to the mail-tag in the Mail tab.

### How much can one step hold?

Up to 20480 bytes of answers per step, counted in UTF-8 (a Latin letter counts one byte, a Hebrew letter two). A larger step is refused with "This step is too large to be saved." A developer can change the limit with the `FCMS_MAX_BODY` constant or the `fcms_max_body` filter.

### Do conditional fields, quizzes or other Contact Form 7 add-ons work?

Every step is a normal Contact Form 7 form, so many add-ons may work within one step. Version 1.0.0 was tested with Contact Form 7 alone, so other add-ons are not tested and you should check them yourself.

### Can I use CAPTCHA or spam protection?

Contact Form 7's own spam checks run on every step as usual. If you use a CAPTCHA add-on, placing it on the last step is usually enough. This was not tested with specific CAPTCHA add-ons.

---

## Form content (paste or upload)

### What is the "source" of a form?

The text that you last pasted or uploaded for that form in Form content. The plugin keeps it and compares it with the current Form tab, so you can see when the form was changed in Contact Form 7 afterwards.

### What is the Form content section for?

It lets you update the Form tab of each step by pasting its text or uploading a `.txt` or `.html` file, which is handy when you keep your forms in files or copy them between sites. You can still edit forms directly in Contact Form 7 instead.

### What exactly does it change?

Only the Form tab of the chosen form. It never touches Mail, Mail (2), Messages or Additional Settings.

### Can I undo an update?

Yes. Before each update the plugin keeps the previous text, up to five versions per form. **Restore the previous version** puts the last one back.

### What do "Same as the source" and "No source yet" mean?

"Same as the source" means the form matches the text you last gave the plugin. "No source yet" means you have not given the plugin any text for that form; this is normal if you edit forms in Contact Form 7. If the form was changed in Contact Form 7 after you gave the text, the plugin shows that it differs and offers to update it.

### Why did some of my HTML disappear after uploading?

If your user does not have the `unfiltered_html` capability (common on multisite), the plugin applies the same filter that Contact Form 7 applies to the Form tab, which removes scripts and other unsafe HTML. This protects your visitors.

### Which files can I upload, and how large?

`.txt` and `.html` files only, up to 256 KB. Other file types are refused.

---

## What visitors see

### What does a visitor see?

One step at a time, a progress bar with the step numbers, a **Back** link from step 2 onward, and the usual Contact Form 7 messages.

### What happens when a visitor makes a mistake?

Contact Form 7 checks the step on the server. If something is wrong, the visitor sees the normal error messages, stays on the same step, and nothing is saved until the answers are valid.

### Can visitors go back?

Yes. The **Back** link and the numbers of finished steps in the progress bar open earlier steps, with the answers already filled in. If the visitor changed the current step without sending it, they are asked before they leave it. If they change an earlier step and send it again, the new answers replace the old ones. After each move the keyboard focus goes to the status heading of the step, so screen reader users hear where they are.

### What happens on reload?

The visitor stays on the step they reached, and earlier answers are kept.

### Can a visitor skip a step by changing the address?

No. The page never shows a step later than the first step that has not been saved, and the server refuses a step when an earlier step is missing.

### What if the visitor has the chain open in two tabs?

If they send an older tab after the chain was changed in another tab, they see "Your answers were changed in another browser tab. Please reload the page.", and nothing is overwritten silently.

### How long are answers kept if the visitor stops in the middle?

Two hours after the last saved step, and never more than 24 hours after the first one. After that, the visitor sees "Your saved answers were not found or have expired. Please start again from the first step." and starts again. Expired data is removed by WordPress and by an hourly clean-up task. The cookie itself lasts only until the browser is closed, so closing the browser also means starting again.

### What if the visitor blocks cookies?

The plugin needs its own cookie to link the visitor to their saved answers. Without it, the server cannot find the saved answers, so the visitor keeps coming back to the first step. The cookie is first-party, set only when a visitor sends a step, and needed for the form to work.

### Does the visitor need JavaScript?

No. With JavaScript, Contact Form 7 sends each step without reloading the page and a small script moves the visitor to the next step. Without JavaScript, the browser sends the step normally and the plugin redirects it to the next step (HTTP 303) on the same address, also when the chain is placed by a synced pattern, a widget, a template or a page builder; a **Continue to step N** link is shown as a fallback. If a step is refused (for example because the saved answers expired), the message is shown: in the form itself when it is the form on screen, otherwise above the step.

### What does a visitor see when the site is busy or under attack?

If too many new forms are started from one connection, or on the whole site, in a short time, the visitor sees "Too many forms were started from your connection. Please try again in a few minutes." If the same final step is sent twice at the same moment (a double click, two tabs, a script), an atomic lock lets only one request send the email; the other is told to wait. After the email is sent the lock stays as a "sent" marker for a while, so a late duplicate cannot send a second email; the visitor is told "Your answers were already sent. Thank you."

### Do my other Contact Form 7 forms change?

No. Forms that are not in a chain work exactly as before, even on the same page as a chain.

---

## Encryption key

### What is the key for?

It encrypts the answers that wait on the server between steps.

### Where is the key kept?

By default, in the database (the `fcms_secret` option). Optionally, you can keep it in `wp-config.php` as `FCMS_KEY`; **Settings & Help** shows a ready line with a random key to copy.

### Why would I move the key to wp-config.php?

If someone ever gets a copy of your database but not your files, the saved answers stay unreadable. It is optional extra protection.

### What happens if I change the key?

Visitors who are in the middle of a chain at that moment cannot continue and must start again. Emails already sent are not affected.

### The screen warns that my key is short. What should I do?

Use the random line that **Settings & Help** shows, or any random value of at least 32 characters.

---

## Privacy and security

### Does the plugin send data anywhere?

No. It makes no calls to external services and loads nothing from other sites. The final email is sent by Contact Form 7 through your site, as usual.

### What does the plugin store about visitors?

While a visitor is in the middle of a chain: their answers, encrypted, in a temporary record (a transient) in your database, a random token in a cookie named `fcms_<chain>` (`fcms_<site id>_<chain>` on multisite), and a short-lived counter keyed by a one-way hash of their IP address for flood protection. The answers are deleted when the final email is sent, and the rest expires on its own.

### Is the cookie secure?

It is `HttpOnly` (page scripts cannot read it), `SameSite=Lax`, and `Secure` with the `__Host-` prefix on HTTPS sites. The token in it changes every time a step is saved. HTTPS is detected with WordPress's `is_ssl()` only; see the next question if your site is behind a proxy.

### My site is behind a proxy or load balancer that handles HTTPS. What do I need?

The plugin does not trust the `X-Forwarded-Proto` header by itself, because any client can send it. If your proxy always sets that header, tell WordPress in `wp-config.php`, above the line "That's all, stop editing":

```php
if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === $_SERVER['HTTP_X_FORWARDED_PROTO'] ) {
	$_SERVER['HTTPS'] = 'on';
}
```

Then `is_ssl()` is true, and WordPress and the plugin both treat the request as HTTPS (the plugin then uses the `__Host-` cookie).

### Do I need to mention the plugin in my privacy policy?

That depends on your laws and your site, and this FAQ is not legal advice. Many site owners mention that multi-step forms keep answers in an encrypted temporary record and a cookie until the form is sent.

### Was the plugin checked for security?

Yes. Version 1.0.0 went through a security review with proof-of-concept attempts, including injection, cross-site scripting, cross-site request forgery, permission bypass, skipping or replaying steps, overriding fields from the final request, parallel final submissions, flooding, token fixation and malicious uploads. Every issue found was fixed and tested again. Every admin action checks the administrator capability and a nonce, and all output is escaped. Still, no review can prove that software has no bugs, and you use the plugin at your own risk.

### How do I report a security problem?

Please report it privately to the developer through the plugin's support channel on WordPress.org, without publishing the details, so it can be fixed before it is disclosed.

---

## WP-CLI

### Which commands exist?

`wp multi-step-server-form list`, `create`, `apply`, `import-form` and `disconnect`. See the README for examples.

### What does `wp multi-step-server-form apply` do?

It runs the setup of a chain again: adds the `skip_mail` line to the interim steps and makes sure the last form sends its email. It is useful after you have edited forms by hand.

### Can I script the creation of many chains?

Yes. `wp multi-step-server-form create --title="..." --steps=N` or `--forms=ID,ID,ID` with `--page=new|none|<id>` can be run in scripts. `--steps` must be a whole number from 2 to 20, and `--forms` must be form ids above 0; any other value stops the command with an error message and a non-zero exit code. When the id made from the title is already taken, the command prints a warning with the id it used. Test on a staging site first.

---

## Interface language

### How do I switch the plugin screens to Hebrew?

Click **Hebrew** at the top of any plugin screen. Click **English** to switch back.

### Does that change the language for other users or visitors?

No. The choice is saved for your user only, and only for the plugin screens. Visitors see the plugin's messages in the language of the site.

### Can I translate the plugin into another language?

Yes. The plugin includes a `.pot` file in the `languages` folder, and every text goes through the WordPress translation functions with the text domain `multi-step-server-form-for-contact-form-7`.

---

## Deactivating, deleting and updating

### What should I do before deactivating the plugin?

Nothing. Deactivating gives every form of every chain its email back: the plugin removes its `skip_mail` lines. The chains are kept, and activating the plugin again turns the email of the interim steps off again. On multisite, network activation and deactivation do this on every site.

### What happens to the chain pages while the plugin is deactivated?

They show the shortcode as plain text, and every form of the chain sends its own email if someone uses it elsewhere. Activate the plugin again to bring the chains back, or delete a chain (**Delete chain** in the editor, or `wp multi-step-server-form disconnect <chain>`) when you want to remove it for good.

### What happens when I delete the plugin?

Every form of every chain gets its email back, then the plugin removes all of its data: chains, key, the stored plugin version, form sources and backups, saved visitor answers (also those of chains you deleted earlier), locks, flood counters and scheduled task, on every site of a multisite network.

### Are my forms or pages deleted?

No. Forms and pages are never deleted, not when you delete a chain and not on uninstall.

### What if Contact Form 7 is not active when I delete the plugin?

The plugin still removes its `skip_mail` lines from the forms directly in the database, so every form sends its email again when Contact Form 7 is back, and then removes its data. Email settings that very early versions backed up are kept in the form if they cannot be put back.

### Will updates keep my chains?

Yes. Chains, settings, the encryption key and the answers of visitors who are in the middle of a chain are stored in the database, not in the plugin folder, so an update keeps them. As with any update, take a backup first.

### How do I update by uploading a zip?

Do not delete the old version (deleting removes the plugin's data). In **Plugins → Add New Plugin → Upload Plugin**, upload the zip of the new version, then click **Replace current with uploaded**. The plugin stays active. See [Updating to a new version](README.md#updating-to-a-new-version) in the README.

### Why does nothing happen right after the update?

Nothing needs to happen. Because the plugin stays active, WordPress does not run its activation step. The plugin notices the new version by itself the next time an administrator opens the dashboard (or on the next WP-CLI command or scheduled task), records it in the `fcms_version` option, and sets every chain up again. This step can run any number of times and changes nothing when everything is already in place.

### What does the File check on Settings & Help do?

Every release zip contains a `checksums.json` file with the MD5 checksum of every file of that version. The File check compares the plugin files on your site with that list and shows either "All N plugin files match version X." or a list of changed files, missing files, and PHP, JS or CSS files that are not part of the version. Only administrators see it, and it runs only when the screen is opened. It reads files inside the plugin folder only and makes no external calls.

### The File check lists extra files. What should I do?

They are usually left over from an older version, after a manual upload or copy that did not remove old files. They are not part of the current version, so you can delete them, or upload the zip of the current version again with **Replace current with uploaded**, which replaces the whole folder.

### The File check lists changed or missing files.

A file was edited, an upload was interrupted, or something else changed the plugin. Upload the zip of the current version again with **Replace current with uploaded**. If you did not change the file yourself and it changes again, ask your host to check the site.

### The File check says "checksums.json is missing".

The plugin was not installed from a release zip (for example from a copy of the source code), or the file was deleted. Everything else works; only the check is not available.

---

## Troubleshooting

### The page shows `[multi_step_server_form id="..."]` as text.

The plugin is not active, or the shortcode was typed inside a block that does not run shortcodes. Activate the plugin and use a Shortcode block or a Paragraph block.

### Step 1 works but the visitor never reaches step 2.

Check that JavaScript is not broken by another plugin (look at the browser console), that cookies are allowed, and that no cache is serving a stored copy of the chain page (see the next question).

### Does the plugin work with page caching and CDNs?

Yes, when the cache respects it. A page that shows a chain, any request with a plugin cookie (`fcms_…` or `__Host-fcms_…`) and any address with a step parameter (`fcms_step_<chain id>`, or the older `fcms_step`) get no-cache headers, and the plugin defines `DONOTCACHEPAGE`, which most caching plugins respect. A CDN or reverse-proxy cache does not see that constant: set it to bypass the cache when one of these cookies is present.

### No email arrives at all.

First send a normal Contact Form 7 form on your site. If that email does not arrive either, the mail settings of the site need fixing, for example with an SMTP plugin; the plugin only decides which form sends. Then check the Mail tab of the last form of the chain, and check that the health check of the chain shows no error (a chain with an error refuses submissions).

### The final email does not contain the answers of earlier steps.

Make sure the email is written in the Mail tab of the **last** form, that it uses the mail-tags of the earlier steps, and that every step uses different field names. Check the Health check of the chain.

### I receive one email per step.

The `skip_mail` line of the interim forms was removed, for example by editing Additional Settings by hand. Open the chain and click **Save changes**, or run `wp multi-step-server-form apply <chain>`; the plugin adds the line again. The health check warns about this.

### Visitors see "Too many forms were started from your connection".

Many new chains were started from one connection or on the whole site within about ten minutes. This protects your site from flooding. If many real visitors share one connection (for example in an office), a developer can raise the limit with the `fcms_new_drafts_per_ip` filter.

### Visitors see "Your answers were changed in another browser tab".

They sent an older copy of the chain. They should continue in their most recent tab.

### I see "The chosen page does not exist".

The page you chose was deleted or is not a page. Choose another page or "Create a new page for this chain".

---

## Disclaimer

Multi Step Server Form for Contact Form 7 is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details. **Use it at your own risk.** The developer accepts no liability for any loss or damage resulting from its use, to the extent allowed by applicable law. This summary does not replace the license and is not legal advice.
