# AYUDA-CHECK: Automated Cash Assistance Eligibility Checker

A web-based system for publishing barangay cash assistance programs, receiving
resident applications, checking them automatically with OCR-assisted validation,
and verifying complete applications strictly first come, first served (FCFS).

* **Stack:** HTML5, CSS3, JavaScript · PHP 8 (PDO) · MySQL / MariaDB · PaddleOCR.js
* **Runs on:** XAMPP (Apache + MySQL/MariaDB + PHP 8.0 or newer; 8.2 recommended)
* **Roles:** Resident, Barangay Secretary, Barangay Captain
* **Version 2:** new green design with light and dark mode, popups and drawers,
  Organization Settings, and residency verification. The approved workflow, the
  100% rule and FCFS processing are unchanged. See section 8.

---

## 1. Installation (XAMPP)

1. Copy the `ayuda-check` folder into `C:\xampp\htdocs\` (Windows) or `/opt/lampp/htdocs/` (Linux).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **phpMyAdmin** (http://localhost/phpmyadmin), click **Import**, choose
   `database/ayuda_check.sql`, and click **Go**. The script creates the
   `ayuda_check` database, all tables, triggers and demo data.
   (Command line alternative: `mysql -u root -p < database/ayuda_check.sql`)
4. If your MySQL `root` user has a password, set it in `config/config.php` under `db`.
5. Open **http://localhost/ayuda-check/** and sign in with a demo account (see
   `docs/TESTING.md`).
6. Sign in as the **Barangay Captain** and open **Organization Settings** to set the
   barangay name, municipality, province and service coverage (the demo data
   already has one filled in).

### Upgrading an existing v1 installation (keeps all records)
1. **Back up first:** phpMyAdmin > `ayuda_check` > Export > Go.
2. Replace the program files with the new `ayuda-check` folder. Keep your
   `storage/uploads/` folder and your `config/config.php` database settings.
3. phpMyAdmin > select the `ayuda_check` database > **Import** >
   `database/upgrade_v2.sql` > **Go**. Run it **once**.
   (Command line: `mysql -u root -p ayuda_check < database/upgrade_v2.sql`)
4. Sign in as the Captain and fill in **Organization Settings**.
5. Also import `database/upgrade_v3.sql` once (document detail checks). It only adds one column
   and can safely be run again. Until it is imported, the program form says the detail checks are off.

The upgrade only adds columns and tables; it never drops a table or deletes a row.
Existing programs get `residency_requirement = 'none'`, so applications already
submitted or queued are checked and verified exactly as before. Until the upgrade
is imported, every page shows "Database upgrade needed" instead of an error.

**PHP extensions used:** `pdo_mysql`, `fileinfo`, `mbstring`, `zlib`, all enabled by
default in XAMPP. If uploads fail with a `finfo` error, enable `extension=fileinfo`
in `php.ini` and restart Apache.

**OCR:** with internet access it works out of the box. For an offline demo, run the
one-time setup in `tools/README-OCR.md`.

**Go live (remove the demo programs and residents):** back up, then import
`database/remove_demo_data.sql`. It keeps the Captain and Secretary accounts,
Organization Settings and the activity log, and restarts numbering at Queue No. 1.
Empty `storage/uploads/` afterwards (keep its `index.html`).

**Reset the demo:** import `database/ayuda_check.sql` again (it drops and recreates
every table, so never do this on real data) and empty `storage/uploads/`.

---

## 2. How the approved workflow is implemented

```
Secretary encodes program ─► submits for approval ─► Captain approves & publishes (or returns with remarks)
                                                                   │
Resident: select program ─► personal information ─► upload documents ─► PaddleOCR.js scan ─► submit
                                                                   │
              Automated validation (criteria + documents + residency + OCR text)
                     ┌───────────── < 100% ─────────────┐        = 100% (exactly)
             Needs correction (stays out of the queue)    │        │
             correct & resubmit within the period ────────┘        ▼
                                              FCFS queue (timestamp = FIRST time 100% was reached)
                                                                   │
                         Secretary verifies the head of the queue only (no bypass, no reordering)
                         and records residency as Verified / Not verified (when the program requires it)
                                     Endorsed ─► Approved (while slots remain) or Waitlisted
                                     Not endorsed ─► Not approved
                                                                   │
                     Captain views final beneficiary lists, results and reports (view only)
```

### Programs
* Encoded by the Secretary: title, category, amount, optional beneficiary slots,
  application period, description, assistance details, eligibility criteria,
  a **residency requirement** (none, address in coverage, or address + residency
  document) and required documents (with OCR keywords, a "name must match" flag and
  a "residency proof" flag).
* Status flow: `draft` → `pending_approval` → `published`, or `returned` with the
  Captain's remarks. Every decision is kept in `program_reviews`.
* Only **published** programs are visible to residents. Pending, returned and draft
  programs return 404 on resident pages.
* Pending and published programs are locked from editing.

### Automated validation (includes/validator.php)
Each application is checked against **every criterion and every required document**:

| Check | What it looks at |
|---|---|
| Residency (per program) | Declared barangay, municipality and province must be inside the service coverage (Organization Settings). In document mode the residency-proof document's OCR text must also show the barangay and municipality. |
| Barangay criterion (v1 programs) | Form value, and the barangay must appear in the OCR text of an uploaded document |
| Age | Computed from the date of birth; a birthdate printed on a document must agree |
| Monthly income | Form value; an income amount printed on a document must agree (±10%) |
| Other fields | Household size, civil status, gender, sector, employment status (form values) |
| Each document | Uploaded? OCR completed? ≥ 20 characters? Recognition confidence ≥ 80%? Document-type keyword found? Applicant's name on the document (see *Name matching* below)? Required details such as school year, semester or issue date (see *Document details* below)? |

Result statuses: **Verified by automated checks**, **Missing requirement**,
**Unreadable document**, **Information mismatch**, **Needs correction**,
**Requirement not met**. OCR matching tolerates small recognition errors
(e.g. `MOL0BOLO`, `DELACRUZ`).

### Name matching (includes/name_match.php)
For every document marked "name must match", the applicant's first, middle and last
name (from the application) are compared with the names in the OCR text. Both sides are
normalized first: uppercase, accents folded (Ñ = N), commas, periods and extra spaces
ignored, spacing in surnames ignored (DELA CRUZ = DELACRUZ = DE LA CRUZ). Each part is
then compared **in its role**, never as a sorted bag of words. Recognized formats:

| Format on the document | Example (applicant JOHN CLARK ARNAIZ) |
|---|---|
| Natural order | `JOHN CLARK ARNAIZ`, `This is to certify that JOHN CLARK ARNAIZ, of legal age` |
| Surname first, with comma (IDs, COR, lists) | `ARNAIZ, JOHN CLARK` |
| Surname first, no comma | `ARNAIZ JOHN CLARK` |
| Labelled ID fields (same line or a few lines below) | `Last Name: ARNAIZ` / `Given Names: JOHN` / `Middle Name: CLARK` (also *Apelyido / Mga Pangalan / Gitnang Apelyido*). Stray lines that OCR reads from the security print between a label and its value are skipped, and labels read without spaces (`LastName`, `MgaPangalan`) still count. |
| Name split into two OCR lines | `JOHN CLARK` / `T. ARNAIZ` (adjacent lines are read together) |
| Words glued by the OCR | `ARNAIZ, JOHN CLARKTAPIL`, `JOHNCLARK` (split only when the word divides exactly into the applicant's own name words, so `JOHNSON` is never read as `JOHN`) |
| ID labels unreadable | `ARNAIZ` / `JOHN CLARK` / `TAPIL` each on its own line, close together: at most a **possible match** |

| Result | When | Effect |
|---|---|---|
| **Match** | Same name after normalization, in any format above | Document check passes |
| **Possible match** | Middle initial (`JOHN C. ARNAIZ`), middle name not shown, an OCR slip (`J0HN`), an abbreviation (`MA.` = MARIA), a suffix difference (Jr.), names in an unusual order | Document check passes **and is flagged**. The Secretary sees the application name beside the document line and must tick "I compared these names with the original documents" before endorsing. |
| **Mismatch** | Different first or last name, a different full middle name (`JOHN PAUL ARNAIZ`), or the name is not on the document | The document needs correction (re-upload or fix the name), like any unmet requirement |

Name matching never approves or rejects anyone on its own. A possible match is stored
as a passed check whose remarks start with "Possible name match", so no database change
was needed. The original OCR text is stored unchanged; the line where the name was found
is highlighted in the scanner and in the Secretary's document review. Run
`php tools/name_match_test.php` to see 68 example cases.

### Document details (includes/doc_details.php)
Besides the name, the Secretary can list **details each required document must show**
(Programs > Encode > Required documents > *Add detail to check*). They are read from the
same OCR text. The scanner and the document review show one **Extracted text** list per
document: a row for the Name, the Address (on the residency proof), then each detail, with
the value read and ✓ (matches), ⚠ (unreadable, the Secretary checks it) or ✕ (wrong, with what is needed).

| Detail | Example setting | What OCR looks for |
|---|---|---|
| School year | `2025-2026` | `SY 2025-2026`, `S.Y. 2025-26`, `School Year 2025–2026`, `A.Y.`, `Taong Panuruan` |
| Semester | `2nd Semester` | `2nd Semester`, `Second Sem.`, `Semester: II`, `1st Term`, `Summer`, `Unang Semestre` |
| Issued within (days) | `180` (6 months) | `Issued this 15th day of November, 2026`, `Given this …`, `Date Issued: 11/15/2026`, `ika-15 ng Nobyembre` |
| Not expired | — | `Valid Until`, `Expiration Date` |
| Must show text | `BSIT, BS Information Technology` (label `Course`) | Any one of the phrases (OCR slips tolerated) |

Quick add fills in common rules: Certificate of Registration and Certificate of Enrollment
(current school year), Certificate of Indigency and Barangay Clearance (issued within 180 days).
Residents see the rules under each document (*Must show: SY 2025-2026 · 2nd Semester*).

| Result | When | Effect |
|---|---|---|
| **Match** | The detail is on the document and is what the program needs | Document check passes |
| **Confirm** | The detail could not be read (blurred, handwritten, cut off) | Document check passes **and is flagged**; the Secretary confirms it on the original before endorsing (same box as possible names) |
| **Mismatch** | Found but different: an old school year, another semester, issued too long ago, expired, or the required text is missing | The document needs correction |

Dates are compared with the day the check runs. OCR cannot tell whether a printed date was
edited, so the Secretary's review of the original stays the deciding step. Run
`php tools/doc_details_test.php` to see 39 example cases.

**Compliance %** = checks verified ÷ total checks. Entry into the queue uses an
**integer comparison (passed === total)**, so only exactly 100% qualifies (90%, 99.9% and
so on never do). Every validation run is stored separately (`run_no`) for audit.

### FCFS queue (includes/workflow.php)
* Queue entry happens inside a database transaction that locks a counter row,
  so concurrent submissions get unique, ordered queue numbers.
* `queued_at` = `compliant_at` = the moment the application **first** reached 100%.
  A trigger prevents `compliant_at` from ever changing once set.
* `UNIQUE(application_id)` prevents duplicate entries; triggers block any `UPDATE` or
  `DELETE` on `fcfs_queue`, even from phpMyAdmin.
* Applications in the queue are locked: documents cannot be replaced.

### Human verification
* Only the application at the head of the queue can be opened or verified. Attempts to
  verify another one are blocked and written to the activity log.
* The Secretary reviews the original files beside the OCR text, records a decision
  (endorse or not endorse), remarks, an optional recommendation, and confirms
  that all documents were reviewed.
* For programs with a residency requirement, the decision popup shows the declared
  address, the coverage result and the address lines OCR found on the residency
  document. The Secretary inspects the original and records **Verified** or
  **Not verified** with a note. **Endorse is only possible when residency is
  Verified**; OCR never verifies residency by itself. The record is stored in
  `residency_verifications` in the same transaction as the decision.
* The decision is saved in two clicks: the first shows exactly what will be recorded.
* Verification and residency records are append-only (triggers block edits and deletes).

### Final results and slots (design decision)
The proposal says the Captain must not select beneficiaries. So the final result
follows automatically from the Secretary's endorsement:
**endorsed → Approved** while the program still has beneficiary slots (or has no
limit), **otherwise Waitlisted**. **Not endorsed → Not approved.** Because
verification follows the queue, slots are filled strictly in FCFS order.

### Captain
Approves or returns programs; views approved and published programs, final beneficiary
lists, application results and reports; manages **Organization Settings**. There is no
page or endpoint that lets the Captain change validation results, queue positions or
verification records (all such requests return 403).

### Organization Settings (Captain only)
Each barangay runs its own installation and database. The identity is stored in the
single-row table `organization_settings`, never in the code: organization name,
municipality or city, province, service coverage (barangays served, one per line),
office address, phone, email and the accepted residency documents (offered as
quick-add buttons when encoding programs). Every saved change is written to
`activity_logs` (`organization_updated`) with before and after values, and the last
changes are listed on the page. The name appears in the sidebar, dashboards, report
headers, PDFs and CSV exports. Settings are not part of the application workflow.

### Application period
When a program's end date passes, applications still in `draft` or `needs_correction`
are closed automatically as **Closed – incomplete**.

---

## 3. OCR design (PaddleOCR.js)

* Official SDK `@paddleocr/paddleocr-js` 0.4.2, `lang: "en"`, `PP-OCRv5` mobile models,
  ONNX Runtime Web (WebAssembly). It runs in the resident's browser, as in the proposal.
* Each line's recognition `score` is sent to the server. **The server computes the
  document confidence itself** (character-weighted average of line scores) and binds
  the result to the uploaded file's **SHA-256**. A result for any other file is rejected.
* PDFs: the first pages are rendered with PDF.js and then scanned.
* **Scanning progress is real**. Each of the 7 stages advances on an actual event.
  A percentage is shown **only** when the work can be measured (upload bytes, model
  download bytes); otherwise the ring shows the stage number (for example `4/7`).

| Stage | Driven by |
|---|---|
| 1 Uploading | XHR upload byte progress (shows %) |
| 2 Preparing | Model download byte progress the first time (shows %), then image/PDF decoding |
| 3 Scanning | Image quality analysis (brightness, contrast, sharpness) and SHA-256 check |
| 4 Extracting Text | The PaddleOCR.js `predict()` call (no percentage: it cannot be measured) |
| 5 Checking Information | Confidence computed; result saved to the server |
| 6 Validating Requirements | Server-side requirement validation (pre-check) |
| 7 Completed | Result and extracted text shown |

If the engine cannot load or OCR fails, the failing stage turns red, nothing is marked
verified, and the resident can **Retry Scan** or **Replace File**.

**Why OCR is only assistive:** browser-side OCR results could in principle be tampered
with by a technical user. That is exactly why the approved workflow keeps the
Secretary's human verification of the original files as the deciding step.

---

## 4. Security
* Passwords hashed with `password_hash()` (bcrypt) and rehashed automatically when needed.
* PDO prepared statements everywhere (emulation off); typed parameter binding.
* CSRF tokens on every form and API call; SameSite, HttpOnly session cookies;
  session ID regenerated at login; 30-minute idle timeout; session bound to the browser.
* Login throttling (5 failures per 15 minutes per username, plus a per-IP limit).
* Role checks on every page and endpoint (403 page plus an access log entry).
* Uploads: size limit, MIME detection with `finfo`, image dimension and PDF signature
  checks, random file names, stored under `storage/` (denied by `.htaccess`) and served
  only through `file.php` after an ownership/role check.
* Output escaping with `htmlspecialchars`, security headers, and CSV formula-injection
  protection.
* Transactions with row locks for queue entry, verification and program approval.
* Activity log (`activity_logs`) of logins, validation runs, queue entries,
  verifications, bypass attempts, exports, organization changes and more.

---

## 5. Database
`database/ayuda_check.sql`. The nine ERD entities and their relationships are
preserved (`users`, `programs`, `eligibility_criteria`, `required_documents`,
`applications`, `application_documents`, `validation_results`, `fcfs_queue`,
`verifications`). Columns were added only where the workflow needs them.
Supporting tables: `program_reviews` (approval history), `notifications`,
`activity_logs`, `login_attempts`, `counters` (locked queue sequence),
`organization_settings` (one row) and `residency_verifications` (append-only).
`database/upgrade_v2.sql` upgrades a v1 database without deleting anything.

---

## 6. Project structure
```
ayuda-check/
├─ index.php, login.php, register.php, forgot-password.php, logout.php
├─ profile.php, notifications.php, reports.php, report-export.php
├─ application-view.php        read-only record for Secretary/Captain
├─ file.php                    access-controlled document download
├─ api/                        upload.php, save-ocr.php, precheck.php (JSON)
├─ resident/                   dashboard, programs, program, apply (wizard), application, tracking, history
├─ secretary/                  dashboard, programs, program-form, program-view, approval-status,
│                              applications, validation, queue, verify, endorsements, records, residents
├─ captain/                    dashboard, approvals, review, approved, published, beneficiaries, results,
│                              organization (Organization Settings)
├─ includes/                   bootstrap, db, auth, organization, validator, name_match, doc_details, workflow, reports, pdf, layout, partials …
├─ assets/css/app.css          design system
├─ assets/js/                  app.js (UI + charts), ocr-scanner.js (PaddleOCR.js scanner), program-form.js
├─ config/config.php           settings (DB, thresholds, OCR sources)
├─ database/ayuda_check.sql    complete importable database (fresh install)
├─ database/upgrade_v2.sql     additive upgrade for an existing v1 database
├─ database/upgrade_v3.sql     adds document detail checks (school year, semester, issue date)
├─ database/remove_demo_data.sql  removes demo programs and residents before going live
├─ storage/                    uploads and logs (not web-accessible)
├─ tools/                      optional offline OCR setup, name_match_test.php and doc_details_test.php (self-tests)
└─ docs/                       TESTING.md and sample documents
```

## 7. Configuration
`config/config.php`: database credentials, upload limit (5 MB), validation thresholds
(80% confidence, 10% income tolerance, 0.80 fuzzy match), and OCR sources.
Machine-specific overrides can go in `config/config.local.php`. The barangay identity
is **not** in the config file: it lives in Organization Settings.

---

## 8. Version 2 changes

**Design.** One token-based stylesheet (`assets/css/app.css`) with the official
palette (#064E3B, #075C45, #0B7653, #16865D, #22966B) and the gradient
`135deg #064E3B → #087A55 → #22966B`. Light mode (#F5F7F6 background, white cards)
and dark mode (#101A16 background, #14211B sidebar, #192720 cards). The toggle is in
the top bar and on the login page; the choice is saved in the browser and a cookie,
so pages load in the right theme without a flash.

**Login.** Split layout with an animated green panel, entrance and focus animations,
password visibility toggle, loading state, inline errors without a reload, and a
smooth exit to the role's dashboard. The authentication logic itself is unchanged.

**Menus.**
Resident: Dashboard, Assistance Programs, My Applications, Notifications, Profile.
Secretary: Dashboard, Programs, Applications, FCFS Queue, Verification, Reports, Settings.
Captain: Dashboard, Program Approvals, Programs, Beneficiary Lists, Reports,
Organization Settings, Profile. Earlier pages were kept and are reached through tabs
at the top of each section (for example Programs > Encode / Approval status), so no
feature was removed.

**Popups and drawers.** Program details, program review, application records and
beneficiary details open in a popup or side drawer from the list (`data-remote`);
the full pages still work when opened directly.

**Dashboards.** Every number, bar and gauge is a live database query (no static
statistics). Bars and gauges animate once on load and respect reduced-motion settings.

**Residency verification.** See sections 2 and Organization Settings above.
