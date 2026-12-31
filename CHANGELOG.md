# Changelog

What was built and fixed, newest first. Dates are commit dates. The full detail is in the git history.

---

## 31 December 2026

**Results inbox.** One list of lab results and imaging reports waiting for each doctor's review, critical first, with one-click review of normal results and a menu count. Imaging permissions created for doctors and administrators (they had never existed, so the Imaging screen couldn't be opened).

**Doc Tracker moved.** It only ever listed imaging reports received from outside imaging systems, which are reviewed in the Imaging work queue, so it's no longer a main menu item. It is now "Incoming reports log", linked from the Imaging page.

**Read-only API.** OAuth 2.0 client-credentials API on each centre's own address, with per-credential areas, patient identity level, branches, IP allowlist, expiry and rate limit; secret rotation, pause and revoke; brute-force lockout; full request log including which patients' records went out; patient opt-out; platform-wide stop switch; public developer guide and OpenAPI file; admin manual. Also fixed: centre settings were cached across centres within one process (affected jobs that loop over centres).

**Insurance claim forms.** A shared library of insurers' claim forms with full version history (insurer's date, upload date, live and replaced dates, change notes, check-for-newer reminders), a visual box editor with test prints and layout import/export, and printing filled forms from an invoice with every print kept. Beacon's health claim form layout included. Claim summary sheet for insurers without a form. New libraries: setasign/fpdi and fpdf (server), pdf-lib and pdfjs-dist (browser, platform pages only).

**Labs, stage 3: outside labs, printing, repeat tests.** Per-lab signed result feeds (HL7 v2 or FHIR R4) with a message log and match-by-hand for unmatched messages; printed lab request forms and barcoded specimen labels with a label-size setting; standing orders that repeat tests on a schedule, created ahead by a daily job (`labs:standing-orders`, 05:23).

**Labs, stage 2: results.** Order page with results entry (panels expanded into their tests), automatic flags from reference ranges and new per-test critical limits, the lab's report attached as a file, doctor review with a note, and amendments after review that keep the earlier value and a reason. Critical results are flagged on the order, the worklist, the Labs menu and the ordering doctor's screen. Overdue results view, emailing results to the patient, and a per-patient results page with trends, linked from the patient file. Doctors and nurses can enter results (`lab.results.enter`).

**Labs, stage 1.** New Labs menu and worklist; Order labs on the doctor's and nurse's screens and the Labs page, with panels, prices, fasting warnings and scheduling for a date; collection charges each test to the visit (or a lab bill when there is no visit), editable at checkout; outside-lab tests are then sent to a chosen outside lab while in-house tests stay with the centre. Settings → Lab Tests & Prices with each test's price, in-house or outside-lab setting, usual lab, fasting and turnaround, plus the centre's outside labs. Loads 102 tests and 15 panels for T&T with no prices, each on the price list; the existing Full Blood Count and Comprehensive Metabolic Panel prices are kept. New permissions `lab.specimens.collect` and `lab.catalogue.manage`; nurses can now order labs. Results entry, doctor review and trends follow in stage 2.

---

## 30 December 2026

**Sign-in lockout and reCAPTCHA on centre sign-in.** Accounts lock after a set number of failed sign-ins (5 by default) for a set time (5 minutes by default), configurable in the new Settings → Sign-in security tab, which also lists and unlocks locked accounts. Two-step code failures count too. The sign-in and forgot-password pages use invisible reCAPTCHA v3. **Fixed:** the old lockout lasted 15 minutes, never told staff they were locked, relocked after a single wrong password once it expired, and shared its counter between centres. The forgot-password page had no rate limit.

**Platform and centres kept out of search engines.** Every page the app serves, including the platform admin, sends `X-Robots-Tag: noindex, nofollow` and a robots meta tag, and nginx adds the same header to static files on those addresses. The app's robots.txt no longer blocks crawling, so search engines can read the noindex instruction (a blocked page can still be listed if linked elsewhere).

**Sitemap.** The website build now writes `sitemap.xml` (for Google Search Console) and `robots.txt`, kept in step with the pages automatically, and adds canonical links to every page. The thank-you page is marked noindex. Centre and platform addresses now serve a robots.txt that keeps them out of search engines.

**Contact form and enquiry address.** The Contact page has a contact form. Free trials, demo requests and contact messages are emailed through SMTP2GO to the addresses in Platform → Settings → Website forms, sales@chakraltd.com by default (previously platform admins). Contact messages appear in Platform → Sign-ups. `signup_requests.centre_name` is now optional.

**Email documents and post-checkout thank-you.** New Email buttons send invoices, prescriptions, lab results, imaging reports and care instructions to patients as PDFs from the centre, logged in the new `document_emails` table and the audit trail. Checkout now sends a thank-you email with the next appointment or follow-up, the doctor's instructions, the medicines, what was paid, and the invoice and prescription attached; it can be configured in Settings → Email. Invoices can now be produced as PDFs from the centre's invoice template. Emails are sent immediately rather than queued. The old prescription email job, which was never used and would not have found the centre's data, is unchanged and still unused.

**New phone numbers.** The website and the sign-up emails now show (868) 289-0096 and (868) 610-1347 in place of (868) 688-8886. The numbers in emails are set in Platform → Settings.

**Free trials, demo requests and platform email.** The website gets free-trial and book-a-demo pages with invisible Google reCAPTCHA v3, a trap field and rate limits. Sign-ups are stored in the platform database, platform admins get an alert email, and the person gets a thank-you. New Platform → Sign-ups screens let an admin approve a trial, which creates the centre with a trial subscription and emails the login details with a temporary password. New Platform → Settings holds the SMTP2GO account for all system mail, the reCAPTCHA keys and the sign-up options. All email now goes out from noreply@ttmed.app through that account: centres' mail carries the centre's name and replies go to the centre. The per-centre SMTP settings were removed. Patient and centre names in reminder and prescription emails are now escaped. The website now uses the TTMed logo. `deploy/pull.sh` now also runs platform migrations; it previously skipped the platform folder. New tables `platform_settings` and `signup_requests`.

**TTMed logo and working white label.** The TTMed logo (redrawn as SVG from the original artwork, with versions for light and dark backgrounds and a new browser icon) now appears on all sign-in pages, the side menu, the platform admin and new branded error pages. A static TTMed error page was added for nginx to show when PHP can't answer. Settings → Branding was rebuilt around one logo and a "Use our own logo" switch. When it's on, the centre's logo replaces TTMed's on that centre's sign-in pages, menu, browser tab and every printed document, with a small "Powered by TTMed" kept in the corner. **Fixed:** uploaded logos never appeared. They were saved in Laravel's private storage folder while the screens looked elsewhere, and the menu turned any logo into a white silhouette. A logo uploaded before this fix is brought across automatically the first time the centre is used. The unused brand colour setting was removed. Uploading now needs the settings.manage permission; it previously needed none.

## 17 December 2026

**Phone numbers ready for SMS and WhatsApp.** Patient phones are entered as local numbers with the country code added from the patient's country, stored as E.164 (+18687771234) and displayed as 1-868-777-1234. Country is now a dropdown. Existing patient phones are converted by a migration; any that can't be read are left as they were. Search, the patient list, reception, the follow-ups report, self-registration and Data Import all use the new format.

**Patient number format setting.** Settings → Patient IDs now sets the prefix and number of digits for new patient numbers, with a live preview of the next one. Existing patients are not renumbered. Before this the prefix could not be changed in the app, so every centre's new patients got PT numbers.

**Guided migration.** Data Import now has a guided migration for centres moving from other medical software: a checklist of import steps in dependency order, saved column matches per previous system (the second file from the same system is matched automatically), a reconciliation of every row with CSV download, and complete, reopen and abandon actions. Files in a migration keep the migration's source name. New tables `data_migrations` and `data_import_profiles`, and `data_imports.migration_id`.

**Data import.** New Settings → Data Import screen for bringing a centre's existing data over from another system using Excel or CSV files. It covers patients, eight kinds of patient history, insurance companies, suppliers, inventory items, opening stock and the price list, with downloadable templates for each. Columns are matched automatically and confirmed by the person importing. Every row is checked and shown before anything is saved. Records already in TTMed are never changed, duplicates are skipped, and possible patient matches and patients who already have history wait for a decision (link, import as new, add or skip). Per-import status, per-row results, and downloadable rows to fix are included. Adds the `data.import` permission, given to administrators and managers. Deployed to production the same day.

**Compare files.** A "Compare files" button on the patient file and the doctor's patient panel lets you pick any two files from the patient's record (imaging, documents, lab attachments) across all visits and view them side by side, with zoom, pan, linked zoom, swap and invert. It replaces the old comparison, which only worked for two imaging reports.
**Fixed:** imaging uploaded from the patient file never displayed. It was stored with a path the viewer didn't check, and every file was served as a PDF even when it was a JPG X-ray. All patient files now stream through one permission-checked, audited route.

**Visit charges and add-ons.** Each visit has a charge sheet for doctors and nurses, and price-list items can carry add-ons (for example an IV drip with fluids, vitamins, pain relief and anti-nausea medication). Recorded procedures charge themselves according to Settings → Automatic Charges. The doctor's completion step now leaves the bill as a draft; checkout finalizes it. Charges added after a bill is finalized go on a follow-up bill, so the finalized bill is never changed. The price-list editor gained item type, "charged per" unit and an add-ons editor, plus an option to load example IV and injection items.
**Fixed:** editing an existing price-list item opened a blank form.

**ICD-10.** Every centre now holds the full ICD-10-CM FY2026 list (about 74,700 codes). Code boxes search it as you type and show the condition next to each code. Search works by code, by words and by common abbreviations, and codes not on the list are refused. The doctor's diagnosis search no longer calls an outside service.

**Demo data.** New `tenant:demo-extras` command adds data for the newer features to an existing demo centre without wiping it. The full demo reseed includes it automatically.
**Fixed:** per-centre medical files under `storage/tenants` are now excluded from git.

## 16 December 2026

**Medical background.** One panel for allergies, conditions, medications, past surgeries and family and social history, used on the patient file, in the nurse's assessment and in the doctor's consultation. Doctors and nurses can update it during a visit. Every change is audited.
**Fixed:** the Add buttons for allergies, conditions and diagnostics on the patient file did nothing.

**Patient photos.** Webcam or upload on the registration form, the patient file and the Edit page. Photos appear in the patient list and at ID size on the file, with click to enlarge.

**Patient IDs.** National ID, driver's permit and passport are merged into one required field with format checks per document type, no spaces or symbols, and a foreign resident override. IDs are unique, and duplicates tell you who already has the number. A driver's permit is matched with or without its trailing letter. Possible duplicates by name and date of birth are flagged when registering. The rules are adjustable in Settings → Patient IDs.

**Phone capture.** Documents can be added to a patient's file from a phone by scanning a QR code.

**Fixed:** patient registration and several other saves crashed after writing, so testers could not create patients.

## 8 December 2026

**Roles and individual permissions.** Users can be given or denied specific permissions on top of their role. Approver settings were added for purchasing and inventory.
**Fixed:** the template editor was cut off on small or zoomed screens.

## 5 to 7 December 2026

**Inventory phase 1.** Items, categories, locations, batches with expiry, box tracking for consumables, adjustments with approval, stock counts, low-stock and expiry alerts.
**Purchasing.** Suppliers with supplier numbers, purchase orders with approval, printing through an editable template, receiving into stock with part deliveries, and purchasing reports.
**Templates.** The document templates screen was restructured.

## 1 to 4 December 2026

**AI and integrations.** AI scribe (optional local Whisper transcription), PubMed evidence search, OpenEvidence link-out, EMR/EHR record imports with staging, and a Modules switchboard to turn these on per centre.
**Settings → Queue Screens** lists each branch's waiting-room display link.
**Fixed:** pages that could not scroll in the workspace layout; tenant migrations failing on MySQL because of index names over 64 characters.

## 28 to 30 November 2026

**Specialty modules** for 35 specialties, with Chakra demo data for specialists.
**Pediatrics** with CDC growth charts and developmental milestones.
**Vaccines** tracked against the T&T EPI schedule.
**Observation** workflow and observation room management.
**Reports** rebuilt: branch filtering, print and CSV export.
**Marketing website** on ttmed.app.
**Session timeout warning**, with expired sessions returning to login.
**Fixed:** the staff edit form always opening as a new staff member, and a dark enterprise theme applied across the sidebar.

## 19 to 22 November 2026

**Clinical workflow, end to end.** The doctor consultation wizard (note, prescription builder, instruction sheet with follow-up, billing selector), the inline document viewer, vitals auto-save, doctor procedures, full visit history, awaiting checkout with the checkout panel at reception, the public waiting-room queue screen with nurse and doctor call-in, the GrapesJS template editor with default templates, QR patient self-registration, white-label branding, insurance form templates, the imaging work queue, the document tracker, the blood glucose unit setting, and the centre timezone with a live sidebar clock.
**Platform portal.** Platform users, centre provisioning, plans, centre users and centre deletion with confirmation.
**Demo data.** The Shiva Medical Centre demo seeder and `tenant:seed-demo`.
**Deploy script** that clears caches, migrates every centre and restarts PHP-FPM.
**Fixed:** many first-week production issues, including tenant resolution order, Hestia/Nginx configuration, route parameter mismatches, page-expired errors on save and modal layout.

## 18 November 2026

**Phases 0 to 12 built:** architecture; foundation (multi-tenancy, authentication, roles); branches, settings, staff, services and insurance; patients; reception and queues; nursing with lab and imaging orders and LIS/RIS/PACS integration; doctor consultations; prescriptions, documents and medical certificates; appointments; billing and cash management; laboratory and inventory; reporting; security hardening, backups, Sentry and production readiness.
