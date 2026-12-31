# TTMed — Feature Guide

This guide describes what TTMed does today, module by module, in the order a patient moves through a medical centre. Each module states who uses it. What any one person can do is controlled by roles and individual permissions (see Access and security at the end).

---

## Platform administration

The platform portal runs on its own subdomain and is used by the TTMed operator, not by medical centres. From it the operator creates and provisions medical centres (each gets its own database and database user), assigns subscription plans, manages platform staff, and manages each centre's users and their links to centres. Centres can be suspended or deleted, with a typed confirmation of the centre code before deletion.

Platform staff do not automatically see patient records. Any support access to a centre's clinical data has to be time-limited, justified and audited.

## Medical centre setup

**Branches.** A centre can have several branches, each with its own operating hours, queue and waiting-room screen.

**Settings.** Centre-wide settings include the timezone (the sidebar clock follows it), branding (logo and colours for white-label printouts), the blood glucose unit (mmol/L or mg/dL), backup schedules with on-demand backups and downloads, and queue screen options. Values an administrator might reasonably want to change have their own settings screen rather than being hard-coded.

**Staff and doctors.** Staff profiles hold contact details, role, branch and, for doctors, registration number, specialty and qualifications. Staff can be deactivated and reactivated. Specialties come preloaded with a Trinidad and Tobago list that centres can edit.

**Services and price list.** Every billable item lives on the price list with a code, price, tax and a type: consultation, procedure, IV therapy, IV fluid, IV additive, medicine given in clinic, supplies, observation or bed time, lab test, imaging, certificate, or other. An item can be charged "per" a unit such as a bag, vial or hour. An item can also carry add-ons, which are other price-list items offered with it. An IV drip, for example, offers fluids, vitamins, pain relief and anti-nausea medication, and the cannula and giving set can be marked "usually included". Settings → Automatic Charges can load an example set of IV, injection and observation items with placeholder prices.

**Insurance providers.** Providers are kept with their claim form templates. Patients can be linked to a provider and policy.

**Document templates.** Prescriptions, medical certificates, sick leave and fit-to-work notes, referral letters, insurance forms, instruction sheets and purchase orders all print through editable templates. The templates screen uses the GrapesJS visual editor, with zoom, fullscreen and placeholder tokens. Each centre starts with defaults and can edit its own copies without touching the system originals.

**Modules.** A switchboard turns optional features on or off per centre: the specialty modules, the AI scribe, evidence search and record imports.

**Data import.** Settings → Data Import moves a centre's existing data over from its previous system using spreadsheets (.xlsx or .csv, up to 10,000 rows per file). There are fifteen kinds of import: insurance companies, patients, allergies, medical conditions, medicines, past surgeries, family history, vital signs, past visits, vaccines given, past lab results, suppliers, inventory items, opening stock and the price list. Each kind has a downloadable Excel and CSV template, and the Excel template has an instructions sheet listing every column with an example. Files from another system don't need to match the template: after upload, TTMed matches columns by name (including common alternatives like "Surname", "DOB" or "Chart No") and the person confirms or changes each match against sample values from the file.

Every row is checked before anything is saved. Each row ends up as ready, already in TTMed, needs a decision, or has errors, and each error says exactly what is wrong. Nothing that already exists is changed. A patient whose ID number is already in TTMed is skipped. A patient who only looks similar (same name, same surname and date of birth, same phone, email, or the same ID number under another document type) is shown next to the possible matches, and the person chooses: same person (link), different person (import as new), or skip. Rows repeated within the file are caught too. History rows must match exactly one active patient, by TTMed patient number, the old system's patient ID, ID number, or name plus date of birth, and a number that points at a different person is an error, never a guess. When a patient already has history of that kind, the person chooses per patient (or for the whole file) whether to add to it or skip. Items already on the record are skipped. Inventory items with an existing code or barcode are skipped rather than updated. Opening stock is never loaded twice for the same lot and location. Past visits, vaccines and lab results go to the read-only External Records tab and never become TTMed consultations or signed notes.

Checking and importing run in small batches with a progress bar, so large files don't time out. Each import has a status and per-row results that can be filtered and searched. The rows to fix, or the full results, download as CSV with the original columns so the file can be corrected and uploaded again; rows that already made it in then show as "already in TTMed". An import can be cancelled before it starts (nothing is written) or stopped part-way. Uploads are deleted as soon as they are read. Imports need the "Import data from other systems" permission (administrators and managers), plus the normal permission for each kind of data, such as medical history access for history files.

**Guided migration.** For a centre moving over from other medical software, "Start a guided migration" on the Data Import page turns the whole move into one checklist. The person names the previous system and ticks the kinds of data it holds, and TTMed lays the steps out in dependency order (insurance companies before patients, patients before any history, suppliers before inventory items, items before opening stock), warning when a step is started before the one it relies on. Each step has its template, an upload box, its files and their status, and can be marked not needed. Every file still goes through the normal checks, review and decisions, and stays tied to the migration and to the previous system's name, which the mapping screen can't change. Column matches the person confirms are saved per previous system and kind of data, so the next file from that system is matched for them, with a note saying so. A reconciliation table accounts for every row in every file (imported, linked to an existing patient, already in TTMed, skipped, errors, not yet imported) and shows how many TTMed patients are tied to their old-system ID. It downloads as CSV for sign-off. The migration can only be marked complete when no import is still open and every step is either done or marked not needed. It can be reopened, or abandoned, which cancels open imports and keeps what was already imported.

---

## Patients

**Registration.** Reception registers patients with demographics, contact details, insurance, emergency contact and structured family history. Patients can also register themselves by scanning a QR code on their own phone, and reception can show a new-patient QR from the reception dashboard.

**Labs.** A Labs item in the menu opens the lab worklist: orders grouped by stage (to collect, scheduled, collected and to send out, being done in-house, at the outside lab, results in, reviewed, cancelled), with counts, search, an "ordered by me" filter, urgent and fasting flags, and the date a scheduled test is due. Doctors order from the consultation screen and nurses from the nursing assessment, both with an Order labs button, and anyone allowed can start a new order from the Labs page. The order panel searches the test list, offers one-click panels, shows each test's price and whether it is done in-house or by an outside lab, adds up the total, warns when a test needs fasting, and either orders for this visit or schedules collection on a date, as routine or urgent, with notes for the lab and instructions for the patient. Nothing is charged at ordering. When the specimen is taken (Specimen taken), each test is charged at its price-list price onto the patient's visit if they have one open today, or onto a lab bill for reception if not; the amount can still be changed at checkout. In-house tests then stay with the centre; outside-lab tests move on to Send to lab, where the outside lab is chosen. Orders can be cancelled with a reason only before the specimen is taken. Every step is audited.

**Lab results.** Each lab order has its own page (from the Labs worklist or a patient's Lab results button) with its progress from ordered to reviewed, the notes and instructions, and the results table. A panel is entered as its tests (a lipid profile is four results). As a result is typed it is flagged against the test's reference range and critical limits: low, high, abnormal (for words such as reactive, positive or detected), or critical low/high. Critical limits come preset for glucose, haemoglobin, INR, calcium, magnesium, phosphate, troponin, creatinine and HbA1c. Partly entered orders show as partial; once every test has a result the order waits for the doctor. The lab's own report (PDF, JPG or PNG, up to 10 MB) can be attached and kept in the centre's private storage, and an order can be marked complete when the report covers everything. Only doctors can review; the review records who, when and an optional note. Before review a result can be corrected; after review it can only be amended with a reason, and the earlier value is kept and shown. A critical result shows a red banner on the order, a CRITICAL badge in the worklist, a red count on the Labs menu, and an alert on the ordering doctor's screen until it is reviewed. The Labs menu shows each doctor how many of their orders have results waiting. An Overdue view lists specimens whose results are later than the slowest test's usual turnaround. Results can be emailed to the patient as a PDF from the order page. Each patient's Lab results page lists every test's latest value with its flag and range, a trend line where there are several results, the full history, and all their orders.

**Lab tests and prices.** The test list starts with 102 tests and 15 panels chosen for medical centres in Trinidad and Tobago: diabetes and cardiovascular checks (HbA1c, fasting glucose, lipid profile, kidney function, urine microalbumin), haematology (full blood count, sickle cell screen, haemoglobin electrophoresis, G6PD, group and Rh, clotting), thyroid and hormones, antenatal booking bloods, infections common here (dengue NS1 and antibodies, leptospirosis, chikungunya, Zika, HIV, hepatitis, syphilis), urine and stool tests, cultures, Pap and HPV, tumour markers and point-of-care tests. Each has its specimen, container, units, a typical adult reference range, fasting requirement and usual turnaround. Settings → Lab Tests & Prices sets each test's and panel's price (stored on the price list, starting with no price), whether it is done in-house or by an outside lab, its usual outside lab, fasting, turnaround and whether it can be ordered; centres can add their own tests and keep a list of the outside labs they use. Nurses can now order labs, and doctors and nurses can record specimen collection.

**Emailing documents to patients.** Invoices, prescriptions, lab results, imaging reports and care instructions have an Email button on the screens where they're shown: the invoice page and billing list, the prescription page and list, the lab results history, the imaging workqueue and the checkout panel. It opens a small form with the patient's email filled in from their file (it can be changed), an optional note, and sends the document as a PDF from the centre, with the centre's name and logo and replies going to the centre's own email. Prescriptions are sent exactly as issued: the stored PDF is attached, never rebuilt. A lab or imaging report the lab sent as a PDF is attached as received; otherwise TTMed prints one from the results. Only finalized invoices and issued prescriptions can be sent, and only by staff whose role can see that document. Every email, sent or failed, is logged with the recipient and attachments, and successful ones are in the audit trail. Emails are sent immediately, so staff see straight away whether one went.

**Thank-you email after checkout.** When a patient with an email on file is checked out, whether by collecting payment or with the Check out button, they get a thank-you from the centre. It gives their next booked appointment (or, if none is booked, when the doctor wants to see them again), what they paid and any balance, the doctor's care instructions, and the medicines prescribed. The invoice and prescription are attached as PDFs. It is sent once per visit, never holds up checkout if it fails, and the checkout panel says who it went to. Settings → Email lets the centre switch it off, choose whether to attach the invoice and prescription and include the instructions, and add its own line of text.

**Free trials, demo requests and contact messages.** The website (ttmed.app) has a free-trial sign-up page, a book-a-demo page and a contact form on the Contact page, linked from the header, footer and every call-to-action. Each form asks for the person's name, role, email (required, because login details are sent there), phone, centre name, type of practice, number of doctors and branches, area, current system and a message. The trial form also asks for the web address they'd like (checked against taken and reserved names), and the demo form for the best time to call. Errors appear beside each field without reloading, and a thank-you message replaces the form. The forms are protected by Google reCAPTCHA v3, which is invisible to visitors, plus a hidden trap field, a minimum time on the page, rate limits, and a check that the form came from the TTMed website. Submissions that look automated get the same thank-you but are kept aside as spam, and nobody is emailed. Each genuine submission is stored before any email is sent. Each one is emailed through SMTP2GO to the addresses in Platform → Settings → Website forms (sales@chakraltd.com unless changed, and more can be added), with the sender as reply-to so they can be answered directly, and the person gets a thank-you email explaining what happens next. Platform → Sign-ups lists them by status (waiting, approved, declined, spam) with search. Opening one shows the details and team notes. Approving a trial, for super admins and admins only, creates the medical centre on the chosen web address with a trial subscription (30 days by default, adjustable), a centre-administrator login for the person, and emails them the address, username and a temporary password they must change at first sign-in. Support staff can view sign-ups and mark them contacted but can't approve.

**Platform email (SMTP2GO).** Platform → Settings (super admins only) holds the SMTP2GO account that every TTMed email goes through: sign-up alerts, login details, password resets and every centre's appointment reminders and prescriptions. Mail comes from noreply@ttmed.app; a centre's mail shows the centre's name as the sender and sets the centre's own email as the reply-to address, so patient replies reach the centre. The password is stored encrypted and never shown again, and there's a send-test button. Centres no longer enter mail server details; their Email tab explains how their mail is sent and has a test button. The same page holds the reCAPTCHA keys and minimum score, who gets sign-up alerts, the trial length, the default trial plan and the website address forms are accepted from.

**Sign-in security.** Each centre's sign-in page locks an account after 5 wrong passwords (or wrong two-step codes) for 5 minutes, from every computer; both numbers are set in Settings → Sign-in security (3 to 10 attempts, 1 to 60 minutes). Staff are warned when two or fewer attempts are left, and told how long a lock has to run. Unknown usernames are counted and locked the same way with the same messages, so the page never reveals which usernames exist. Counts are kept per centre. The same tab lists anyone currently locked out, with an Unlock now button. There is also a limit on attempts from one computer across all usernames. The sign-in and forgot-password pages are protected by invisible Google reCAPTCHA v3, using the keys in Platform → Settings; a centre can switch it off for its own pages. Sign-ins reCAPTCHA refuses don't count against the account. Locks and unlocks are audited.

**Logo and white label.** TTMed's logo appears on every sign-in page, at the top of the side menu, on the browser tab, on the platform admin screens and on branded error pages (page not found, no access, session expired, server error, maintenance, centre not found). A static TTMed page is also shown by nginx if the app itself can't answer. A centre admin can show their own logo instead from Settings → Branding: upload a PNG, JPG or WebP and tick "Use our own logo". It applies immediately, for that centre only, on its sign-in pages, the menu, the browser tab and every printed document (prescriptions, medical certificates, lab and imaging reports, care instructions, reports, purchase orders and all document templates, including ones the centre has edited). TTMed makes its own copies of the upload: trimmed of empty space with a plain white background made see-through for screens, a letterhead-sized copy on white for documents, and a square icon for the browser tab. The original file isn't kept, and SVG isn't accepted. A small "Powered by TTMed" shows in the corner of a white-labeled centre's sign-in pages and at the foot of the menu. Unticking the box brings TTMed's logo back and keeps the upload for later. Documents already generated and stored are not changed.

**Patient phone numbers.** Staff type a local number (777-1234) and the country code is added from the patient's country, shown beside the box (1-868 for Trinidad and Tobago, 1-246 for Barbados, and so on). Country is a dropdown of the countries patients usually come from, plus "Other country". A number from another country can be typed in full with its code. Numbers are stored in the international E.164 format (+18687771234), which SMS gateways take as-is and WhatsApp takes without the plus, and are shown to people as 1-868-777-1234. Searching by 777-1234, 868-777-1234 or 1-868-777-1234 all find the patient. Unreadable numbers are rejected on the registration form, the patient file, self-registration and Data Import.

**Patient IDs.** Every adult patient needs an ID number, which can be a national ID, a driver's permit or a passport, all in one field. The number is checked against that document's format: a national ID is 11 digits, a driver's permit is 6 digits with an optional trailing letter, and a passport is 6 to 9 letters or numbers. Spaces and symbols are rejected. A "Foreign resident" box allows foreign documents of other lengths. IDs are unique: registering a number that already belongs to someone tells you whose it is, and a driver's permit matches whether or not the trailing letter was typed. Similar names and dates of birth raise a "possible duplicate" prompt before a new record is created. Whether IDs are required, the age under which they are optional (18 by default), and the length and character rules for each document type are all set in Settings → Patient IDs. The same screen sets the format of TTMed's own patient number (prefix, such as PT or SHV, and number of digits), with a preview of the next number. A change only applies to patients registered or imported afterwards; existing patients keep their numbers, and a number already taken is always skipped.

**Photos.** A patient's photo can be taken with a webcam or uploaded, on the registration form, the patient file or the Edit page. Photos are cropped, stripped of location and camera data, stored privately and shown in the patient list and at ID size on the patient file, where clicking enlarges them.

**Patient file.** The profile shows demographics, the photo, alerts, visit history with full clinical detail (vitals, notes, diagnoses, procedures, prescriptions, labs, referrals, instructions and follow-ups), documents, imaging, and the specialty and vaccine tabs. Quick actions send the patient to the queue, open the full edit form, show the patient's intake QR, and compare files.

**Medical background.** Allergies (with reaction and severity), conditions, current medications (with dose, frequency and route), past surgeries, and family and social history are kept in one panel. The same panel appears on the patient file, in the nurse's assessment and in the doctor's consultation, so doctors and nurses can update it during a visit. Duplicate entries are caught, and every change is audited against the visit it was made in.

**Documents and phone capture.** Staff upload documents to the patient file with a category and description. A document can also be added from a phone: the screen shows a QR code, and the photo taken on the phone lands in the patient's file. Documents support versions, and every view or download is logged.

**Compare files.** "Compare files" on the patient file and the doctor's patient panel opens a viewer listing every viewable file on the record across all visits: imaging, scanned documents and lab attachments. Pick any two, for example last month's chest X-ray and this week's, and they open side by side. You can zoom with buttons or the scroll wheel (it zooms toward the cursor), drag to pan, double-click to fit, link the zoom of both sides, swap sides and invert an X-ray. Each file type keeps its own permission, files are streamed privately, and each view is audited.

---

## Reception and the queue

**Check-in.** Reception checks a patient in from the patient file or the reception dashboard, choosing the branch, doctor and visit type (walk-in, appointment, emergency, follow-up), and can upload documents at check-in. A patient cannot be queued twice on the same day, and reception can remove someone from the queue.

**Queue pipeline.** Each patient moves through waiting, with nurse, awaiting doctor, with doctor, observation (if needed), awaiting checkout and completed. Priority patients are flagged with a reason. Patients can be transferred between doctors.

**Waiting-room screen.** Each branch has a public queue display for a TV, with a readable branch code in the URL. It shows the patient being called by the nurse or doctor, a 12-hour clock and an optional news feed, and how long a call stays on screen is configurable. Settings → Queue Screens lists each branch's display link.

**Checkout.** When the doctor finishes, the patient moves to awaiting checkout. Reception opens the checkout panel, which puts everything charged during the visit onto the bill, finalizes it and takes payment by cash, card, LINX, cheque, insurance, waiver or other. Partial payments are supported.

## Nursing

The nursing station shows the nurse's queue. The nurse calls the patient in (the call also shows on the waiting-room screen), records vitals with auto-save, completes the assessment (allergies and medications reviewed, the medical background panel, nursing notes), records procedures and adds charges. Procedures include injections, dressings, ECG, nebulisation, catheterisation, IV lines, sutures, blood draws, urinalysis, enemas and oxygen. The nurse then sends the patient to the doctor, and the assessment saves automatically on the way.

## Doctor's consultation

The doctor's dashboard has three panels: the queue, the consultation and the patient context. The doctor calls the patient in, and the SOAP note opens with the chief complaint shown above it. The context panel shows the medical background, the latest vitals, nursing notes, documents from this visit, previous visits (with more loaded on demand), labs and imaging.

**Diagnoses with ICD-10.** Every centre's database carries the full ICD-10-CM list (about 74,700 billable codes, FY2026). Wherever a code is entered, typing the first letters searches the list and shows each matching code with its condition, so the doctor can see what they are choosing. Search works by code ("e11"), by words ("type 2 diabetes") and by common abbreviations ("htn", "copd", "uti"). Codes that are not on the list are refused.

**Finishing the visit.** Finalizing the note leads through a short wizard: the prescription builder, the patient instruction sheet (with follow-up scheduling) and the billing selector. Notes are signed when finalized and are not silently changed afterwards.

**Observation.** A patient can be sent to observation in a named observation room and reviewed again before discharge. Rooms are managed in Settings.

**Specialty modules.** Specialist doctors get extra structured sections in the consultation and the patient file for their specialty, covering 35 specialties including pediatrics (CDC growth charts and developmental milestones), pregnancy, gynaecology, contraception, cardiology, ophthalmology and internal medicine. Each doctor's modules are set on their profile.

**Vaccines.** Vaccinations are tracked against the Trinidad and Tobago EPI schedule, with due and overdue doses shown on the patient file and in the consultation.

**AI and evidence (optional).** An AI scribe can listen to the consultation (transcribed locally with Whisper, or in the cloud) and draft the note for the doctor to review. PubMed search and an OpenEvidence link help with clinical questions. Audio and transcripts are cleared on a schedule.

**Record imports.** Records can be pulled from connected EMR/EHR systems into a staging area. Confident patient matches are imported, and the rest wait for review. For a one-off move from a previous system, use Data Import (see Medical centre setup).

## Prescriptions, documents and certificates

Prescriptions are built from a medication list with dose, frequency, route and duration, issued with a number and printed through the centre's template. Medical certificates, sick leave, fit-to-work notes, referral letters and instruction sheets print the same way. The document tracker follows where physical patient files are.

## Appointments and follow-ups

Doctors' schedules, availability and unavailability drive appointment booking. Follow-ups set during a visit appear as pending until booked. The week view shows the coming two weeks.

## Laboratory and imaging

Doctors order lab tests and imaging (X-ray, ultrasound and others). Results arrive manually or through LIS, RIS and PACS integrations, with PDF reports attached. Critical findings are flagged, and the doctor acknowledges and reviews results. The imaging work queue tracks orders through to reviewed reports. Imaging brought in by the patient can be uploaded to the patient file and then opens in the viewer like any other image.

---

## Billing and cash

**Visit charges.** Every visit has a charge sheet, available to the doctor under Procedures Performed and to the nurse on a Charges tab. Staff search the price list, set a quantity and tick add-ons. For example, the nurse charges an IV drip with saline, Vitamin B and pain relief, and the doctor later uses "+ Add to this" to add anti-nausea medication to the same drip. Recorded procedures charge themselves automatically, according to the mapping in Settings → Automatic Charges. Prices are copied when a charge is added, so later price changes do not alter what a patient was charged. A charge can be removed only by the person who added it or by billing staff, a reason is required, and every change is audited.

**Bills.** The doctor's "complete visit" step adds the services they ticked to the charge sheet and leaves the bill as a draft. At checkout every charge goes onto the bill and the bill is finalized. A finalized bill is never changed: anything charged after that goes on a follow-up bill for the same visit, and checkout collects both in turn. On the invoice screen, billing staff see any visit charges not yet billed and can add them to a draft or create the follow-up bill. Discounts, cancellation with a reason, and insurance claims are supported.

**Cash management.** Cashiers open a shift with a float, take payments during it, and close it with a cash count that is checked against expected takings and then approved. Payment references and invoice numbers are sequential per day.

Stock is not yet deducted when a vial or bag is charged. Linking price-list items to inventory items is planned for the next inventory phase.

## Inventory and purchasing

**Inventory.** Items are organised by category and stored by location and batch, with expiry dates and box tracking for consumables (boxes and the units inside them). Stock levels, movements, adjustments with approval, stock counts and low-stock and expiry alerts are all recorded.

**Purchasing.** Suppliers have their own numbers. Purchase orders go through approval, print through an editable template and are received into stock, including part deliveries. Settings → Inventory & Purchasing holds the thresholds and approver rules.

## Reports

Thirty reports, each with branch and date filters, print and CSV export, covering:

- **Clinical:** visits, wait times, queue outcomes, top diagnoses, prescribing, referrals, vaccinations, specialty activity, observation usage, lab and imaging activity, medical certificates, new patients, appointments, cancellations, follow-ups
- **Financial:** revenue summary, revenue by doctor and by service, payments by method, outstanding invoices, insurance claims, cashier shifts
- **Stock and purchasing:** inventory stock, movements, purchase orders, outstanding deliveries, goods received, supplier spend
- **Staff:** doctor activity

---

## Access and security

**Roles and permissions.** Each centre starts with standard roles: administrator, manager, senior medical staff, doctor, specialist, nurse, junior medical staff, receptionist, cashier, records clerk, accountant and auditor. Roles bundle about 90 permissions, and individual users can be given or denied specific permissions on top of their role. Doctors and nurses can record medical history without being able to edit a patient's demographics.

**Isolation and audit.** Every centre has its own database. A user can never reach another centre's records by changing a URL, an ID or a request, and ordinary centre users cannot switch centres. Sensitive actions (clinical changes, charges, payments, settings, file views) are written to an audit log. Sessions warn before they time out, and expired sessions return to the login page.

**Files.** Medical files are stored privately per centre and served only through authenticated routes that check permission for that type of file. They are never exposed through public URLs.

## Demo data

`tenant:seed-demo {code}` loads a complete demo centre: branches, staff, a price list, about 20 patients with history, past visits, today's live queue, a two-week schedule, follow-ups, inventory and purchasing. `tenant:demo-extras {code}` adds data for the newer features to an existing demo centre without wiping it: varied patient ID types, illustrated photos, ICD-10 coded conditions, past surgeries, X-rays a month apart to compare, letters and lab reports, and visit charges including a billed IV visit with a follow-up bill. All demo content is fictional and labelled as demo.
