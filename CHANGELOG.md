# Changelog

All notable changes to this project are documented in this file.

## [1.0.0]

First release of Multi Step Server Form for Contact Form 7.

### Added
- An introduction video (English narration and subtitles) in `assets/video/`: `mssf-intro-en.mp4` and `mssf-intro-en.srt`.
- Chains of Contact Form 7 forms on one page with a progress bar, Back link and refill of earlier answers.
- Encrypted server-side saving of every interim step, and one email from the last step with the fields of every step.
- Admin screens: chains list with chain ids, one-click creation, building from existing forms, ordering, page selection, health check, form content with backup and restore, delete chain. Usable on small screens and in both directions.
- WP-CLI commands: list, create, apply, import-form, disconnect, with checks of every option.
- Forms created by the plugin use the language of the site, and the final form's email lists the answers of the earlier steps.
- Works without JavaScript (also in synced patterns, widgets and templates), several chains per page with one address parameter each, other address parameters kept as sent, and no-cache headers for chain pages.
- Answers are kept when the steps are reordered or a step is inserted; only a change of the required fields of a form asks for that step again.
- English interface with a per-user switch to Hebrew (right to left).
- Security hardening: rotating token in an HttpOnly cookie, required revision check, strict step order, final fields limited to the final form, single email on parallel final submissions, flood limits, filtered form content, capability and nonce checks on every admin action, HTTPS detected with `is_ssl()` only, validated custom cookie names, a send lock that is never taken over while a slow mail server is still sending.
- "Use at your own risk" notices in the plugin screens and documentation.
- Settings & Help: a step-by-step guide with one numbered screenshot per step, in English and Hebrew, with a table of contents, health check help and troubleshooting.
- Settings & Help: a File check that compares the plugin files with the checksums of the release (checksums.json) and lists changed, missing and left-over files.
- An automatic update step when the plugin files are replaced while the plugin stays active (for example "Replace current with uploaded"): the chains are set up again and the version is recorded. Chains, settings, the key and saved answers are kept.
- Health check: a warning when the email of the last form (Mail, and Mail (2) when it is turned on) leaves out a field of an earlier step, with the list of the missing mail-tags.
- Chain editor: a button "Add the missing fields to the email" that adds one "Label: [field]" line for each missing field, after a confirmation.
- New mail-tag [fcms_all_steps]: every answer of every step, one "Label: answer" line each.
- A consent box on the step just before the last one does not block the last step: the final submission keeps the last form as the current form of Contact Form 7.
