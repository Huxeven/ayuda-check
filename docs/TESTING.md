# AYUDA-CHECK testing guide

## Demo accounts

| Role | Username | Password |
|---|---|---|
| Barangay Captain | `captain` | `Captain@2026` |
| Barangay Secretary | `secretary` | `Secretary@2026` |
| Resident (34, Molobolo) | `juan` | `Resident@2026` |
| Resident (38) | `maria` | `Resident@2026` |
| Resident (47) | `pedro` | `Resident@2026` |
| Resident (31) | `ana` | `Resident@2026` |
| Resident (66, widowed) | `jose` | `Resident@2026` |
| Resident (17, for the age test) | `liza` | `Resident@2026` |

New residents can also register at `register.php`. Change all passwords before any real use.

## Seeded programs (dates are relative to the day you import the SQL)

| Program | Status | Notes |
|---|---|---|
| Emergency Cash Assistance Program 2026 | Published, open | ₱3,000, 50 slots. Age ≥ 18, income < ₱10,000. **Residency: address + residency document.** Valid ID, Certificate of Indigency, Proof of Residency (marked as residency proof) |
| Livelihood Support Grant | Published, open | ₱5,000, **2 slots** (to show waitlisting). Employment: Unemployed or Self-employed. **Residency: address in coverage.** Valid ID, Proof of Residency |
| Senior Citizen Cash Aid | Pending approval | For the Captain's approval demo |
| Back-to-School Assistance | Draft | For the Secretary's editing demo |
| PWD Cash Aid | Returned | Shows the Captain's return remarks |

Organization Settings are seeded as Barangay Molobolo, Tuburan, Cebu with coverage
"Molobolo". No applications are seeded. Every application, OCR result, queue entry and verification
comes from actually using the system.

## Sample documents (`docs/sample-documents/`)
Clearly watermarked test images for the seeded residents. Each person's name, birthdate,
barangay and income match their account.

| File | Use it to test |
|---|---|
| `juan_*.jpg`, `maria_*.jpg`, `pedro_*.jpg`, `jose_*.jpg` | Valid ID, Certificate of Indigency and Proof of Residency that should pass |
| `pedro_certificate_of_indigency_WRONG_INCOME.jpg` | Information mismatch (₱14,500 on the document vs ₱8,000 entered) |
| `OTHER_PERSON_certificate_of_residency.jpg` | Name mismatch (issued to someone else) |
| `ana_valid_id_BLURRY_unreadable.jpg` | Unreadable document / low recognition confidence |

**Complete sets for every demo resident** are in `docs/sample-documents/residents/`
(one folder per resident: a sample national ID, Certificate of Indigency and Certificate of
Residency, plus a `should-fail/` folder). Its `README.txt` lists the income to enter and the
expected result for each person. These IDs are test designs marked NOT A VALID ID.

When filling in personal information, enter the income shown on that person's certificate
(₱8,000 for Juan, Pedro and Jose; ₱6,500 for Maria).

## Test scenarios

### 1. Program approval and publication
1. `secretary`: **Programs** > **Encode**. Add criteria, pick a **Residency** option and add documents (quick-add chips;
   tick **Residency proof** on the residency document), then **Submit for Approval**.
   Submitting without any required document, or with "Address + residency document" but no document ticked as
   residency proof, keeps it as a draft and lists what is missing.
2. `juan`: the program is not listed under **Assistance Programs** (unapproved programs are never shown).
3. `captain`: **Program approval** → **Review** → **Return to Secretary** (remarks are required).
4. `secretary`: open it from **Approval status**, edit, and submit again.
5. `captain`: **Approve and publish**. Residents get a notification and can now apply.

### 2. 100% compliant application
1. `juan`: **Assistance Programs** → Emergency Cash Assistance → **Apply Now** → fill in the
   form (income 8000, household 5, employment Unemployed). The address shows
   **Within service coverage** as you type → **Save and Continue**.
2. Upload `juan_valid_id.jpg`, `juan_certificate_of_indigency.jpg` and `juan_proof_of_residency.jpg`.
   Watch the scanner: Uploading (with %), Preparing (model download % the first time), Scanning,
   Extracting Text (stage counter, no fake %), Checking Information, Validating Requirements, Completed.
   The extracted text is shown at the end.
3. The pre-check reaches **100%**. Click **Submit Application** → **Submit**.
4. Result: **In FCFS queue** with a queue number, plus the time 100% was first reached.

### 3. Below 100% (information mismatch)
`pedro`: apply the same way but upload `pedro_certificate_of_indigency_WRONG_INCOME.jpg`.
Monthly income is flagged **Information mismatch** ("₱14,500.00 on Certificate of Indigency vs
₱8,000.00 entered"). Compliance is 83.3% (5 of 6), so it stays out of the queue as **Needs correction**.

### 4. Correct and resubmit (FCFS timestamp)
1. Let `maria` submit a complete application after Pedro (she becomes the next queue number).
2. `pedro`: **My Applications** → open it → **Upload Document** → replace the certificate with
   `pedro_certificate_of_indigency.jpg` → **Resubmit**.
3. Pedro now enters the queue **after Maria**, because his time is when he first reached 100%,
   not when he first submitted.

### 5. Unreadable document and failed OCR
* `ana`: upload `ana_valid_id_BLURRY_unreadable.jpg`. It is flagged **Unreadable document**
  (low recognition confidence, or no text) with a tip such as "The photo looks blurry".
* Disconnect the internet (with no offline copy installed) and upload a file. The scanner
  stops at **Preparing** with "PaddleOCR.js could not be loaded". Nothing is marked
  verified, and **Retry Scan** works once you reconnect (or **Replace File**).
* Upload `OTHER_PERSON_certificate_of_residency.jpg` as Proof of Residency. It is flagged
  **Information mismatch**: the applicant's name was not found.
* `liza` (17 years old): **Age 18 years old and above** fails as **Requirement not met**.

### 6. FCFS order and no bypass
1. `secretary`: **FCFS queue**. Only No. 1 has a **Verify** button; the others show **Locked**.
2. Change the address bar to `secretary/verify.php?id=<another application id>`. You get
   "Queue No. N is locked".
3. Verify No. 1: **Review** each document beside its OCR text, then **Record Decision**. In the popup,
   check the residency evidence and choose **Verified** (Endorse is disabled while residency is
   Not verified), choose Endorse, write remarks, tick "I reviewed every document", click
   **Save Decision**, then **Confirm Endorse**. The next applicant unlocks.

### 7. Beneficiary slots (waitlist)
Have `juan`, `maria` and `jose` complete the **Livelihood Support Grant** (2 slots). Endorse all three
in order: the first two are **Approved**, the third is **Waitlisted**.

### 8. Duplicate prevention
* Applying again to a program you already applied to opens your existing application.
* **Submit** cannot run twice: buttons lock on click, and the server only accepts submissions
  for drafts or applications that need correction.
* In phpMyAdmin, try `UPDATE fcfs_queue SET queue_no = 99 …` or
  `UPDATE verifications SET decision = 'not_endorsed' …`. Triggers reject both.

### 9. Unauthorized access
While signed in as a resident, open `secretary/queue.php` or `captain/dashboard.php` → **403 Access denied**.
As captain, open `secretary/verify.php` → 403. As resident `maria`, open Juan's
`resident/application.php?id=…` → 404. The attempts appear in `activity_logs`.

### 10. Organization Settings and residency
1. `secretary` or `juan`: open `captain/organization.php` → **403**.
2. `captain`: **Organization Settings**. Add `Kabangkalan` on a new line under Barangays served and
   **Save Settings**. The change appears under Change history with the old and new values
   (also in `activity_logs`, action `organization_updated`).
3. `ana`: apply to the Livelihood Support Grant with barangay **Poblacion**. The badge says
   **Outside service coverage**; after submitting, *Residency within service coverage* is
   **Requirement not met** and she stays out of the queue. Change the barangay to Kabangkalan and
   resubmit: she enters the queue.
4. Emergency Cash Assistance (document mode): upload a residency document for another barangay →
   **Information mismatch**. The Secretary still decides residency during verification.
5. Reports, PDFs and CSVs show the organization name from the settings.

### 10b. Name matching (MATCH / POSSIBLE MATCH / MISMATCH)
Use the files in `docs/sample-documents/residents/name-check/`:
1. `juan`: apply to the Emergency Cash Assistance Program. Upload
   `juan_certificate_of_indigency_SURNAME_FIRST.jpg` ("DELA CRUZ, JUAN SANTOS") → the scanner's
   **Name check** says **Match (surname first, with comma)**.
2. Upload `juan_certificate_of_residency_MIDDLE_INITIAL.jpg` ("JUAN S. DELA CRUZ") as Proof of Residency →
   **Possible match**: middle initial "S" instead of "SANTOS". The document still passes, so Juan can
   reach 100% and enter the queue.
3. `secretary`: **Verification**. The Residency document shows **Name: Possible match**; **Review** shows
   the application name beside the document line. In **Record Decision**, the **Names to confirm**
   box must be ticked before **Endorse** can be saved. **Not endorse** does not need it.
4. `pedro`: upload `pedro_national_id_DIFFERENT_MIDDLE_NAME.jpg` (middle name PAUL) as Valid ID →
   **Mismatch**: middle name is "PAUL", not "ALONZO". The application stays at *Needs correction*.
5. Command line: `C:\xampp\php\php.exe tools\name_match_test.php` prints 68 example cases.

### 10c. Document details (school year, semester, issue date)
Existing database: import `database/upgrade_v3.sql` once first (fresh installs already have it).
1. `secretary`: encode a program and add **Certificate of Registration** from Quick add. It comes with
   **School year** set to the current one. Click **Add detail to check** and add **Semester** = `2nd Semester`
   and **Must show text** = `BSIT` with the label `Course`. Set the school year to `2025-2026`. Submit;
   `captain` approves. Residents see *Must show: SY 2025-2026 · 2nd Semester · Course: "BSIT"*.
2. A resident applies and uploads a COR for **2nd Semester SY 2025-2026** → the scanner's **Extracted text**
   list shows Name, School year, Semester and Course with a green check each. Under *Full text read (OCR)*,
   the name line is highlighted in green and the school year and semester line in blue.
3. Encode a second program the same way but with school year `2026-2027` and `1st Semester`.
   The same COR → the School year and Semester rows turn red with ✕ and *Needs SY 2026-2027* /
   *Needs 1st Semester*. The application stays at *Needs correction*.
4. **Issued within (days)** = `30` on a document with no readable date → the **Date issued** row says
   **Unreadable** with ⚠, and the document passes with **Details: Confirm**. In **Verification** it is listed under **Details to confirm**, and the box must be
   ticked before **Endorse** can be saved.
5. Command line: `C:\xampp\php\php.exe tools\doc_details_test.php` prints 39 example cases.

### 11. Light and dark mode
Click the sun/moon button in the top bar (or on the login page). Reload or sign out: the choice is kept.

### 12. Reports
`secretary` or `captain` → **Reports**. Pick a report type, program and period, then **Generate
report**, **Print**, **Export PDF** or **Export CSV**. Compare the totals with the
Application management page: they come from the same records.

---

## Automated test results (run during development)

The system was tested end to end against the real PHP code, on PHP 8.3 with a
SQLite copy of the schema (converted automatically from `ayuda_check.sql`, because no
MySQL server was available in the build environment):

Version 2 results:

* **111 of 111 workflow checks passed**. The 74 v1 checks still pass
  unchanged in meaning (program approval, 100% rule, 5 of 6 = 83.33%, mismatch,
  first-compliance timestamp, unreadable and failed OCR, SHA-256 binding, duplicates,
  triggers, 20+ access checks, CSRF, fake uploads, strict FCFS and bypass block, immutable
  verifications, slots and waitlist, reports, PDF/CSV, period expiry). New checks cover
  Organization Settings (Captain only, validation, audit log with before/after values, no
  audit entry when nothing changed, identity on reports), residency (outside coverage,
  coverage changes, missing/mismatched/matching residency document, coverage not configured),
  verification (residency result required, Endorse blocked unless Verified, Not verified
  recorded with Not endorse, record immutable, OCR evidence stored), program encoding with
  residency options, profile address fields, the saved theme and the login JSON responses.
* **47 of 47 upgrade checks passed**. Real data was created with the
  v1 code (approved, queued and needs-correction applications), then `upgrade_v2.sql` was run:
  every row of every table was kept, queue and verification rows are identical, old programs
  default to no residency check, and the v2 code verified the old queued application exactly
  as before. Before the upgrade, the new files show "Database upgrade needed" and write nothing.
* **23 of 23 browser checks passed** in headless Chrome: AJAX login error and success, password
  toggle, theme toggle remembered after reload, live coverage badge, all 7 scanner stages by name,
  no percentage during text extraction, extracted text shown, engine failure with Retry Scan and
  Replace File, residency gate and two-step confirmation in the decision popup, Organization
  Settings preview, drawer details, and no JavaScript errors.
* A page sweep of 52 pages and popups for all three roles returned no PHP errors.

Document details results:

* **39 of 39 detail cases passed** (`tools/doc_details_test.php`): SY / S.Y. / School Year / A.Y. /
  Taong Panuruan, 2025-26 short form and OCR slips (2O26); 1st / 2nd / First / Second / Sem. / Semester II /
  Summer / Unang Semestre; issue dates such as "Given this 15th day of November, 2026", "Date Issued: 11/20/2026",
  the date on the next line and "ika-10 ng Nobyembre, 2026"; birth dates never taken as issue dates;
  expiry dates on licenses; required text with OCR tolerance; and form input cleaning.
* The detail editor was clicked through in headless Chrome (add, change type, remove, presets, the
  6-detail limit, phone layout), and the posted fields were validated by the server code.

Name matching results:

* **68 of 68 name cases passed** (`tools/name_match_test.php`): case, commas, periods and extra
  spaces; surname-first with and without a comma; labelled ID fields in English and Filipino,
  including PhilSys IDs with stray security-print lines between a label and its value and labels
  read without spaces; names split across two OCR lines; unreadable ID labels; words glued together by the OCR; Jr./Sr. on labelled IDs and before the comma;
  middle initials; COR formats; DELA CRUZ spacing; MA. = MARIA; Jr./Sr.; Ñ; OCR slips; and
  different people with similar names.
* **23 of 23 workflow checks passed**: a possible match still reaches 100% and the queue, is stored
  as a flagged passed check (no database change), keeps the original OCR text, and must be
  confirmed by the Secretary before endorsing; a mismatch needs correction; a surname-first
  re-upload fixes it; the confirmation is written to the activity log.
* With real OCR (Tesseract) on the sample documents: every national ID and certificate matched,
  the middle-initial certificate was a possible match, and the different-middle-name ID was a mismatch.
* The original 111 workflow checks and 30 browser checks still pass.

**Limitation:** the build environment had no internet, so the PaddleOCR.js model itself
could not be downloaded there. In the browser tests, the PaddleOCR.js module was replaced by
a test double at the network layer; upload, hashing, image analysis, saving, server
validation and rendering all ran for real. **Run scenario 2 on your machine with internet
(or after the offline setup) to confirm real OCR before the defense.**
