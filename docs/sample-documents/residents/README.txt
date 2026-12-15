AYUDA-CHECK sample requirements (TEST DOCUMENTS ONLY)
======================================================
These files are fictional test documents for the demo residents. They are
watermarked "NOT A VALID ID / NOT A VALID DOCUMENT", have no official seals,
and every ID number starts with TEST-. Do not use them for anything else.

How to use
1. Sign in as the resident (password Resident@2026 for all).
2. Assistance Programs > Emergency Cash Assistance Program 2026 > Apply Now.
3. Enter the income shown below, then upload:
     Valid ID                  -> <name>_national_id.jpg
     Certificate of Indigency  -> <name>_certificate_of_indigency.jpg
     Proof of Residency        -> <name>_certificate_of_residency.jpg

Resident  Birthdate     Income   Expected result
juan      1992-05-14    8000     100%, enters the FCFS queue
maria     1988-11-02    6500     100%
pedro     1979-01-23    8000     100%
ana       1995-07-30    7000     100%
jose      1960-09-12    8000     100% (also has a Senior Citizen ID for the senior program)
liza      2009-04-18    4000     83.33%: age rule not met (she is 17), as intended

should-fail/ (use in place of the normal file)
  pedro_certificate_of_indigency_WRONG_INCOME.jpg  -> income mismatch (14,500 vs 8,000)
  OTHER_PERSON_certificate_of_residency.jpg        -> name not found (use as Juan's residency proof)
  ana_certificate_of_residency_OTHER_ADDRESS.jpg   -> residency mismatch (Poblacion, Asturias)
  ana_national_id_BLURRY.jpg                       -> unreadable document

name-check/ (name matching demo, use in place of the normal file)
  juan_certificate_of_indigency_SURNAME_FIRST.jpg   -> MATCH ("DELA CRUZ, JUAN SANTOS")
  juan_certificate_of_residency_MIDDLE_INITIAL.jpg  -> POSSIBLE MATCH ("JUAN S. DELA CRUZ"):
                                                       still 100%, the Secretary confirms the name
  pedro_national_id_DIFFERENT_MIDDLE_NAME.jpg       -> MISMATCH (middle name PAUL, not ALONZO)

Checked with real OCR (Tesseract): every ID and certificate read above the 80%
confidence minimum, every name matched, and all results matched the tables above.
