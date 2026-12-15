<?php
/**
 * Eligibility criteria vocabulary: which application fields can be checked
 * and with which operators. The Secretary picks from these when encoding a
 * program; the validator evaluates them against each application.
 */
declare(strict_types=1);

function criteria_fields(): array
{
    return [
        'barangay' => [
            'label' => 'Residency (barangay)', 'type' => 'text',
            'hint'  => 'Compared with the barangay entered on the form and found on the uploaded documents.',
        ],
        'age' => [
            'label' => 'Age', 'type' => 'number', 'unit' => 'years old',
            'hint'  => 'Computed from the date of birth on the day of validation.',
        ],
        'monthly_income' => [
            'label' => 'Monthly household income', 'type' => 'money',
            'hint'  => 'Compared with the declared income and any income amount OCR finds on the documents.',
        ],
        'household_size' => [
            'label' => 'Household size', 'type' => 'number', 'unit' => 'members',
            'hint'  => 'Number of household members declared on the form.',
        ],
        'civil_status' => [
            'label' => 'Civil status', 'type' => 'select',
            'options' => ['Single', 'Married', 'Widowed', 'Separated', 'Solo Parent'],
        ],
        'gender' => [
            'label' => 'Gender', 'type' => 'select',
            'options' => ['Male', 'Female'],
        ],
        'sector' => [
            'label' => 'Sector', 'type' => 'select',
            'options' => ['None', 'Senior Citizen', 'Person with Disability (PWD)', 'Solo Parent', '4Ps Beneficiary', 'Indigenous People', 'Farmer or Fisherfolk'],
        ],
        'employment_status' => [
            'label' => 'Employment status', 'type' => 'select',
            'options' => ['Employed', 'Self-employed', 'Unemployed', 'Retired', 'Student'],
        ],
    ];
}

function criteria_operators(): array
{
    return [
        'equals'       => 'equals',
        'not_equals'   => 'is not',
        'at_least'     => 'at least',
        'at_most'      => 'at most',
        'greater_than' => 'greater than',
        'less_than'    => 'less than',
        'one_of'       => 'is one of',
    ];
}

/** Operators allowed for a field type. */
function operators_for_type(string $type): array
{
    return in_array($type, ['number', 'money'], true)
        ? ['at_least', 'at_most', 'greater_than', 'less_than', 'equals']
        : ['equals', 'not_equals', 'one_of'];
}

function criterion_field_label(string $field): string
{
    return criteria_fields()[$field]['label'] ?? ucfirst(str_replace('_', ' ', $field));
}

function criterion_value_text(string $field, string $value): string
{
    $type = criteria_fields()[$field]['type'] ?? 'text';
    if ($type === 'money' && is_numeric($value)) {
        return money($value);
    }
    if ($type === 'number' && is_numeric($value)) {
        return number_format((float)$value, 0);
    }
    return $value;
}

/** Plain-language sentence used on program pages, e.g. "Age 18 years old and above". */
function criterion_sentence(array $c): string
{
    $f = $c['field_name'];
    $op = $c['operator'];
    $v = (string)$c['required_value'];
    $vt = criterion_value_text($f, $v);
    if ($f === 'barangay' && $op === 'equals') {
        return 'Resident of Barangay ' . $v;
    }
    if ($f === 'age') {
        return match ($op) {
            'at_least'     => "Age {$vt} years old and above",
            'at_most'      => "Age {$vt} years old and below",
            'greater_than' => "Older than {$vt} years",
            'less_than'    => "Younger than {$vt} years",
            default        => 'Age ' . (criteria_operators()[$op] ?? $op) . " {$vt}",
        };
    }
    if ($f === 'monthly_income') {
        return match ($op) {
            'less_than'    => "Monthly household income below {$vt}",
            'at_most'      => "Monthly household income of {$vt} or less",
            default        => 'Monthly household income ' . (criteria_operators()[$op] ?? $op) . " {$vt}",
        };
    }
    return criterion_field_label($f) . ' ' . (criteria_operators()[$op] ?? $op) . ' ' . $vt;
}

/** Short "required" text for validation tables, e.g. "At least 18". */
function criterion_expected_text(array $c): string
{
    $op = criteria_operators()[$c['operator']] ?? $c['operator'];
    return ucfirst($op) . ' ' . criterion_value_text($c['field_name'], (string)$c['required_value']);
}

/**
 * Compare an applicant value with a criterion.
 * @return bool|null  null when the applicant value is missing
 */
function criterion_compare(string $field, string $operator, mixed $actual, string $required): ?bool
{
    if ($actual === null || $actual === '') {
        return null;
    }
    $type = criteria_fields()[$field]['type'] ?? 'text';
    if (in_array($type, ['number', 'money'], true)) {
        if (!is_numeric($actual) || !is_numeric($required)) {
            return false;
        }
        $a = (float)$actual;
        $r = (float)$required;
        return match ($operator) {
            'at_least'     => $a >= $r,
            'at_most'      => $a <= $r,
            'greater_than' => $a > $r,
            'less_than'    => $a < $r,
            'equals'       => abs($a - $r) < 0.005,
            default        => false,
        };
    }
    $a = norm_text((string)$actual);
    $options = array_values(array_filter(array_map(fn($x) => norm_text($x), explode(',', $required)), fn($x) => $x !== ''));
    return match ($operator) {
        'equals'     => $a === norm_text($required),
        'not_equals' => $a !== norm_text($required),
        'one_of'     => in_array($a, $options, true),
        default      => false,
    };
}

/** Uppercase, strip accents and punctuation, collapse spaces. */
function norm_text(string $s): string
{
    static $map = [
        'ñ' => 'n', 'Ñ' => 'N', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'Á' => 'A', 'À' => 'A',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'É' => 'E', 'í' => 'i', 'Í' => 'I', 'ó' => 'o', 'ò' => 'o',
        'ô' => 'o', 'Ó' => 'O', 'ú' => 'u', 'ü' => 'u', 'Ú' => 'U', '₱' => 'P',
    ];
    $s = strtr($s, $map);
    $s = mb_strtoupper($s);
    $s = preg_replace('/[^A-Z0-9]+/', ' ', $s) ?? '';
    return trim(preg_replace('/\s+/', ' ', $s) ?? '');
}

/** Map an application row to the value checked by a criterion field. */
function applicant_value(array $app, string $field, ?string $onDate = null): mixed
{
    return match ($field) {
        'age'            => age_on($app['birthdate'] ?? null, $onDate),
        'monthly_income' => ($app['monthly_income'] ?? null) === null ? null : (float)$app['monthly_income'],
        'household_size' => ($app['household_size'] ?? null) === null ? null : (int)$app['household_size'],
        default          => $app[$field] ?? null,
    };
}
