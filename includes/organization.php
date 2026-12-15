<?php
/**
 * Organization identity and service coverage (Organization Settings).
 * Each barangay runs its own AYUDA-CHECK installation and database, so this
 * is a single row. Nothing in the code assumes a particular barangay.
 */
declare(strict_types=1);

function org_defaults(): array
{
    return [
        'setting_id' => 1, 'org_name' => '', 'municipality' => '', 'province' => '', 'service_coverage' => '',
        'office_address' => '', 'contact_phone' => '', 'contact_email' => '', 'accepted_residency_documents' => '',
        'updated_by' => null, 'updated_at' => null,
    ];
}

/** Settings row; falls back to empty values if the v2 upgrade was not imported yet. */
function org(bool $refresh = false): array
{
    static $o = null;
    if ($o !== null && !$refresh) {
        return $o;
    }
    try {
        $row = q_one('SELECT * FROM organization_settings WHERE setting_id = 1');
        $GLOBALS['ORG_TABLE_MISSING'] = false;
    } catch (PDOException $e) {
        if (!is_missing_schema_error($e)) {
            throw $e; // e.g. MySQL is not running: reported by the normal error page
        }
        $row = null;
        $GLOBALS['ORG_TABLE_MISSING'] = true;
    }
    return $o = array_merge(org_defaults(), $row ?: []);
}

/** True for "table/column does not exist" errors (v2 upgrade not imported yet). */
function is_missing_schema_error(Throwable $e): bool
{
    return (bool)preg_match('/42S02|42S22|Base table or view not found|Unknown column|no such table|no such column|has no column/i', $e->getMessage());
}

function org_table_missing(): bool
{
    org();
    return (bool)($GLOBALS['ORG_TABLE_MISSING'] ?? false);
}

/** "Barangay Molobolo" or the app name until the Captain configures it */
function org_name(): string
{
    $n = trim((string)org()['org_name']);
    return $n !== '' ? $n : 'AYUDA-CHECK';
}

function org_location(): string
{
    return implode(', ', array_filter([trim((string)org()['municipality']), trim((string)org()['province'])]));
}

function org_full(): string
{
    return implode(', ', array_filter([trim((string)org()['org_name']), org_location()])) ?: 'AYUDA-CHECK';
}

/** Identity line for report headers ("" until configured, so headers never repeat the app name). */
function org_report_line(): string
{
    return implode(', ', array_filter([trim((string)org()['org_name']), org_location()]));
}

function org_configured(): bool
{
    $o = org();
    return trim((string)$o['org_name']) !== '' && trim((string)$o['municipality']) !== ''
        && trim((string)$o['province']) !== '' && org_coverage() !== [];
}

/** Split a list stored one-per-line (also accepts commas/semicolons for coverage). */
function split_list(?string $s, bool $commas = false): array
{
    $s = str_replace(['\\n', "\r"], ["\n", ''], (string)$s);
    $parts = preg_split($commas ? '/[\n,;]+/' : '/\n+/', $s) ?: [];
    return array_values(array_unique(array_filter(array_map('trim', $parts), fn($x) => $x !== '')));
}

/** Barangay names inside the organization's official service coverage */
function org_coverage(): array
{
    return split_list(org()['service_coverage'], true);
}

function org_residency_documents(): array
{
    return split_list(org()['accepted_residency_documents']);
}

/** Normalize a place name: drop "Barangay", "Brgy.", "City of", etc. */
function place_norm(?string $s): string
{
    $n = norm_text((string)$s);
    $n = preg_replace('/^(BARANGAY|BRGY|BGY|MUNICIPALITY OF|CITY OF|PROVINCE OF)\s+/', '', $n) ?? $n;
    $n = preg_replace('/\s+(CITY|MUNICIPALITY|PROVINCE)$/', '', $n) ?? $n;
    return trim($n);
}

/**
 * Is a declared address inside the service coverage?
 * @return bool|null null when coverage is not configured or the address is incomplete
 */
function address_in_coverage(?string $barangay, ?string $municipality, ?string $province): ?bool
{
    if (!org_configured() || trim((string)$barangay) === '' || trim((string)$municipality) === '' || trim((string)$province) === '') {
        return null;
    }
    $o = org();
    $inBrgy = in_array(place_norm($barangay), array_map('place_norm', org_coverage()), true);
    return $inBrgy && place_norm($municipality) === place_norm($o['municipality']) && place_norm($province) === place_norm($o['province']);
}

function coverage_text(): string
{
    $c = org_coverage();
    return (count($c) > 1 ? implode(', ', array_slice($c, 0, -1)) . ' or ' . end($c) : ($c[0] ?? '—')) . ', ' . org_location();
}

function residency_modes(): array
{
    return [
        'none' => ['No residency check', 'Residency is not part of this program.'],
        'coverage' => ['Address in coverage', 'Declared address must be inside the service coverage.'],
        'document' => ['Address + residency document', 'Declared address must be inside the coverage and appear on the residency document.'],
    ];
}

function declared_address(array $a): string
{
    return implode(', ', array_filter([trim((string)($a['address'] ?? '')), trim((string)($a['barangay'] ?? '')), trim((string)($a['municipality'] ?? '')), trim((string)($a['province'] ?? ''))]));
}

/** Latest residency verification for a resident (for the profile). */
function latest_residency_for_user(int $userId): ?array
{
    try {
        return q_one(
            'SELECT r.*, a.reference_no FROM residency_verifications r JOIN applications a ON a.application_id = r.application_id
              WHERE a.resident_id = ? ORDER BY r.verified_at DESC LIMIT 1',
            [$userId]
        );
    } catch (Throwable) {
        return null;
    }
}
