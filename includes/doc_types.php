<?php
/**
 * Wrong-document detection.
 *
 * Knows the distinctive wording of common Philippine documents so the system
 * can tell when the uploaded file is a different document from the one the
 * requirement asks for (e.g. a Certificate of Registration uploaded where a
 * National ID is required), even if generic keywords such as "Republic of the
 * Philippines" appear on both.
 *
 * Detection only flags: the applicant is told what the file looks like and
 * what to upload instead. Unknown/custom requirement names are not judged.
 */
declare(strict_types=1);

const WRONG_DOC_PREFIX = 'Wrong document';

/** key => [label, family, distinctive phrases, name aliases (normalized)] */
function doc_type_catalog(): array
{
    return [
        'national_id' => ['National ID', 'id',
            ['philsys', 'philippine identification', 'national id', 'pambansang pagkakakilanlan', 'phil sys'],
            ['NATIONAL ID', 'PHILSYS ID', 'PHILIPPINE NATIONAL ID', 'PHILID']],
        'gov_id' => ['Government-issued ID', 'id',
            ['drivers license', 'driver s license', 'land transportation office', 'passport', 'umid', 'unified multi purpose',
             'voters id', 'voter s id', 'postal id', 'professional regulation commission', 'prc license', 'sss id', 'tin id', 'philhealth id'],
            ['VALID ID', 'VALID IDS', 'GOVERNMENT ID', 'GOVERNMENT ISSUED ID', 'ID', 'PRIMARY ID', 'ID CARD']],
        'senior_id' => ['Senior Citizen ID', 'id',
            ['senior citizen id', 'osca', 'office for senior citizens', 'office of the senior citizens'],
            ['SENIOR CITIZEN ID', 'SENIOR ID', 'OSCA ID']],
        'pwd_id' => ['PWD ID', 'id',
            ['person with disability', 'persons with disability', 'pwd id', 'pdao'],
            ['PWD ID', 'PERSON WITH DISABILITY ID', 'DISABILITY ID']],
        'solo_parent_id' => ['Solo Parent ID', 'id',
            ['solo parent id', 'solo parent identification'],
            ['SOLO PARENT ID']],
        'registration' => ['Certificate of Registration (COR)', 'school',
            ['certificate of registration', 'registration form', 'certificate of matriculation', 'assessment of fees', 'subjects enrolled'],
            ['CERTIFICATE OF REGISTRATION', 'COR']],
        'enrollment' => ['Certificate of Enrollment', 'school',
            ['certificate of enrollment', 'certificate of enrolment', 'enrollment form', 'enrolment form', 'school enrollment'],
            ['CERTIFICATE OF ENROLLMENT', 'CERTIFICATE OF ENROLMENT', 'SCHOOL ENROLLMENT FORM', 'ENROLLMENT FORM', 'PROOF OF ENROLLMENT']],
        'residency' => ['Certificate of Residency', 'residency',
            ['certificate of residency', 'is a bonafide resident', 'bona fide resident', 'is a resident of', 'residing at'],
            ['CERTIFICATE OF RESIDENCY', 'PROOF OF RESIDENCY', 'BARANGAY CERTIFICATE OF RESIDENCY', 'RESIDENCY']],
        'indigency' => ['Certificate of Indigency', 'indigency',
            ['certificate of indigency', 'is indigent', 'belongs to an indigent', 'indigent family'],
            ['CERTIFICATE OF INDIGENCY', 'INDIGENCY', 'BARANGAY CERTIFICATE OF INDIGENCY']],
        'clearance' => ['Barangay Clearance', 'clearance',
            ['barangay clearance', 'clearance certificate'],
            ['BARANGAY CLEARANCE', 'CLEARANCE']],
    ];
}

/** Catalog key a requirement name stands for, or null when it is a custom document. */
function doc_type_for_requirement(string $name): ?string
{
    $n = norm_text($name);
    foreach (doc_type_catalog() as $key => [, , , $aliases]) {
        if (in_array($n, $aliases, true)) {
            return $key;
        }
    }
    return null;
}

/** Types whose distinctive wording appears in the OCR text, best match first. @return array<string,int> */
function detect_doc_types(string $norm, float $threshold = 0.85): array
{
    $hits = [];
    foreach (doc_type_catalog() as $key => [, , $phrases]) {
        $n = 0;
        foreach ($phrases as $p) {
            if (Validator::fuzzyFind($norm, norm_text($p), $threshold)['found']) {
                $n++;
            }
        }
        if ($n > 0) {
            $hits[$key] = $n;
        }
    }
    arsort($hits);
    return $hits;
}

/** Can a detected type satisfy this requirement? "Valid ID" accepts any ID in the ID family. */
function doc_type_satisfies(string $requiredKey, string $detectedKey): bool
{
    if ($requiredKey === $detectedKey) {
        return true;
    }
    $cat = doc_type_catalog();
    return $requiredKey === 'gov_id' && $cat[$detectedKey][1] === 'id';
}

/**
 * Compare the uploaded text with the requirement.
 * @return array{wrong: bool, looks_like: ?string, message: ?string}
 */
function wrong_document_check(string $requiredName, string $norm, float $threshold = 0.85): array
{
    $ok = ['wrong' => false, 'looks_like' => null, 'message' => null];
    $req = doc_type_for_requirement($requiredName);
    if ($req === null) {
        return $ok;
    }
    $hits = detect_doc_types($norm, $threshold);
    if (!$hits) {
        return $ok;                       // nothing recognizable: fall back to keyword check
    }
    foreach (array_keys($hits) as $k) {
        if (doc_type_satisfies($req, $k)) {
            return $ok;                   // the right kind of document is present
        }
    }
    $cat = doc_type_catalog();
    $found = $cat[array_key_first($hits)][0];
    return [
        'wrong' => true,
        'looks_like' => $found,
        'message' => WRONG_DOC_PREFIX . ': the file you uploaded looks like a ' . $found . ', but this requirement is ' . $requiredName
            . '. Please upload your ' . $requiredName . ' instead.',
    ];
}
