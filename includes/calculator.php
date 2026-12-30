<?php
declare(strict_types=1);

/**
 * Pure PHP BudgetCalculator (SRS F16-F18 & Implementation Plan p. 9).
 * Uses exact integer minor units (cents) and performs zero database writes.
 */

function to_minor_units(string|int|float $decimal): int
{
    $str = trim((string)$decimal);
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $str)) {
        throw new InvalidArgumentException('Invalid monetary amount: ' . $str);
    }
    $parts = explode('.', $str);
    $major = (int)$parts[0];
    $minor = isset($parts[1]) ? (int)str_pad($parts[1], 2, '0', STR_PAD_RIGHT) : 0;
    return ($major * 100) + $minor;
}

function from_minor_units(int $minorUnits): string
{
    $major = intdiv($minorUnits, 100);
    $minor = abs($minorUnits % 100);
    return sprintf('%d.%02d', $major, $minor);
}

/**
 * Calculate an authoritative server-side estimate.
 *
 * @param PDO   $pdo
 * @param int   $packageId
 * @param int   $guests
 * @param array $selectedServiceIds Raw array of selected optional service IDs
 * @param bool  $lockForUpdate      True when called inside CreateBooking DB transaction
 * @return array{ok:bool, errors:array, package:?array, included:array, optional:array, total_minor:int, total_decimal:string, digest:string}
 */
function calculate_budget(PDO $pdo, int $packageId, int $guests, array $selectedServiceIds, bool $lockForUpdate = false): array
{
    $errors = [];
    $lockSql = $lockForUpdate ? ' FOR UPDATE' : '';

    // 1. Load package & event type in consistent lock order
    $stmt = $pdo->prepare(
        'SELECT p.*, et.name AS event_type_name, et.slug AS event_type_slug, et.is_active AS event_type_active
         FROM packages p
         INNER JOIN event_types et ON et.id = p.event_type_id
         WHERE p.id = ?' . $lockSql
    );
    $stmt->execute([$packageId]);
    $package = $stmt->fetch();

    if (!$package || (int)$package['is_active'] !== 1 || (int)$package['event_type_active'] !== 1) {
        return [
            'ok' => false,
            'errors' => ['This package is no longer active. Please choose an available package from the catalogue.'],
            'package' => null,
            'included' => [],
            'optional' => [],
            'total_minor' => 0,
            'total_decimal' => '0.00',
            'digest' => '',
        ];
    }

    // 2. Validate guest count (1 .. max_guests)
    $maxGuests = (int)$package['max_guests'];
    if ($guests < 1 || $guests > $maxGuests) {
        $errors[] = sprintf('Guest count must be a whole number between 1 and %d for %s.', $maxGuests, $package['name']);
    }

    // 3. Load linked package_service & services
    $srvStmt = $pdo->prepare(
        'SELECT s.id, s.name, s.description, s.unit, s.price, s.is_active, ps.mode
         FROM package_service ps
         INNER JOIN services s ON s.id = ps.service_id
         WHERE ps.package_id = ?
         ORDER BY ps.mode ASC, s.id ASC' . $lockSql
    );
    $srvStmt->execute([$packageId]);
    $linkedServices = $srvStmt->fetchAll();

    $includedServices = [];
    $allowedOptional  = [];
    $includedIds      = [];

    foreach ($linkedServices as $srv) {
        if ($srv['mode'] === 'included') {
            $includedServices[] = $srv;
            $includedIds[(int)$srv['id']] = true;
        } elseif ((int)$srv['is_active'] === 1) {
            $allowedOptional[(int)$srv['id']] = $srv;
        }
    }

    // 4. Validate selected optional IDs (no duplicates, no included items, must be active optional)
    $seen = [];
    $chosenOptionalLines = [];
    foreach ($selectedServiceIds as $rawId) {
        if ($rawId === '' || $rawId === null) {
            continue;
        }
        if (!ctype_digit((string)$rawId)) {
            $errors[] = 'An invalid optional service selection was submitted.';
            continue;
        }
        $sid = (int)$rawId;
        if (isset($seen[$sid])) {
            $errors[] = 'Each optional service can only be selected once.';
            continue;
        }
        $seen[$sid] = true;

        if (isset($includedIds[$sid])) {
            $errors[] = 'Included package services cannot be added as paid extras.';
            continue;
        }
        if (!isset($allowedOptional[$sid])) {
            $errors[] = 'One or more selected optional services are unavailable for this package.';
            continue;
        }

        $srv = $allowedOptional[$sid];
        $qty = ($srv['unit'] === 'per_guest') ? max(1, $guests) : 1;
        $unitMinor = to_minor_units($srv['price']);
        $lineMinor = $unitMinor * $qty;

        $chosenOptionalLines[] = [
            'service_id'   => $sid,
            'service_name' => $srv['name'],
            'mode'         => 'optional',
            'unit'         => $srv['unit'],
            'unit_price'   => from_minor_units($unitMinor),
            'quantity'     => $qty,
            'line_minor'   => $lineMinor,
            'line_total'   => from_minor_units($lineMinor),
        ];
    }

    // 5. Sum total in minor units
    $baseMinor  = to_minor_units($package['base_price']);
    $totalMinor = $baseMinor;
    foreach ($chosenOptionalLines as $line) {
        $totalMinor += $line['line_minor'];
    }

    // Guard DECIMAL(12,2) max (9,999,999,999.99 => 999999999999 minor units)
    if ($totalMinor > 999999999999) {
        $errors[] = 'The estimated total exceeds the maximum supported booking amount.';
    }

    // Build included snapshot lines (saved at 0.00)
    $includedLines = [];
    foreach ($includedServices as $srv) {
        $includedLines[] = [
            'service_id'   => (int)$srv['id'],
            'service_name' => $srv['name'],
            'mode'         => 'included',
            'unit'         => $srv['unit'],
            'unit_price'   => '0.00',
            'quantity'     => 1,
            'line_minor'   => 0,
            'line_total'   => '0.00',
        ];
    }

    // Create deterministic digest of package, rates, quantities, and total
    $digestPayload = json_encode([
        'package_id'   => (int)$package['id'],
        'package_name' => $package['name'],
        'base_price'   => from_minor_units($baseMinor),
        'guests'       => $guests,
        'included'     => array_map(fn($i) => [$i['service_id'], $i['service_name']], $includedLines),
        'optional'     => array_map(fn($o) => [$o['service_id'], $o['service_name'], $o['unit'], $o['unit_price'], $o['quantity'], $o['line_total']], $chosenOptionalLines),
        'total'        => from_minor_units($totalMinor),
    ]);
    $digest = hash('sha256', (string)$digestPayload);

    return [
        'ok'            => count($errors) === 0,
        'errors'        => $errors,
        'package'       => $package,
        'included'      => $includedLines,
        'optional'      => $chosenOptionalLines,
        'allowed_extras'=> array_values($allowedOptional),
        'total_minor'   => $totalMinor,
        'total_decimal' => from_minor_units($totalMinor),
        'digest'        => $digest,
    ];
}
