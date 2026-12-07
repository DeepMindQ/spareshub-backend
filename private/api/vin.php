<?php
/* Fixit Drive — v9 OEM VIN / chassis decoder (BETA).
   POST /api/vin/decode  {vin}
   Response:
     ok, vin, wmi, brand, year (when the position-10 year code decodes),
     confidence ('model' when a vin_patterns code row matched, else 'brand'),
     candidates: the brand's models produced in the decoded year (or all of
     the brand's models when the year is unknown), parts_ready per candidate,
     beta: true

   Data: vin_patterns (seeded from private/vin_db.php — WMI assignments per
   the public SAE/Wikipedia WMI list; year codes are the standard ISO 3779
   position-10 cycle). Model-level VDS codes have no verifiable public
   dataset, so model resolution is a one-tap confirmation — the storefront
   activates exact-fit parts for the chosen model. */
declare(strict_types=1);

function api_vin_decode(): void {
    require_method('POST');
    $in = json_in();
    $vin = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($in['vin'] ?? '')));
    if (strlen($vin) < 6) fail('vin_too_short', 422, ['hint' => 'enter the full chassis number from the RC (usually 17 characters)']);
    if (strlen($vin) > 17) fail('vin_too_long', 422);

    $pdo = db();

    /* 1) brand from the WMI prefix (verified patterns, longest prefix wins) */
    $st = $pdo->prepare('SELECT * FROM vin_patterns WHERE ? LIKE CONCAT(wmi, "%") ORDER BY LENGTH(wmi) DESC, sort ASC');
    $st->execute([$vin]);
    $rows = $st->fetchAll();
    if (!$rows) fail('vin_unknown_make', 422, [
        'hint' => 'this chassis prefix is not in our beta decoder yet — pick your car manually',
        'beta' => true]);

    /* prefer a row whose model-code matches the VDS (positions 4-9) */
    $match = null; $codeMatch = null;
    foreach ($rows as $r) {
        if (!empty($r['code']) && preg_match('/' . str_replace('/', '\/', (string)$r['code']) . '/', substr($vin, 3, 6))) { $codeMatch = $r; break; }
    }
    $match = $codeMatch ?? $rows[0];
    $brand = (string)$match['brand'];

    /* 2) year from the standard position-10 code (17-char VINs) */
    $year = null;
    $yearCodes = (require SH_PRV . '/vin_db.php')['year_codes'];
    if (strlen($vin) === 17 && isset($yearCodes[$vin[9]])) $year = $yearCodes[$vin[9]];
    if ($year !== null && $match['year_from'] !== null && $year < (int)$match['year_from']) $year = null;  /* pattern disagrees */

    /* 3) model candidates from the car DB (filtered by year when known) */
    $cand = [];
    if ($codeMatch) {
        $cand[] = ['model' => (string)$codeMatch['model'], 'year_from' => (int)$codeMatch['year_from'], 'year_to' => (int)$codeMatch['year_to']];
    } else {
        $stM = $pdo->prepare('SELECT name, year_from, year_to, fuels FROM car_models WHERE brand = ? ORDER BY name');
        $stM->execute([$brand]);
        foreach ($stM->fetchAll() as $m) {
            if ($year !== null && ((int)$m['year_from'] > $year || (int)$m['year_to'] < $year)) continue;
            $cand[] = ['model' => (string)$m['name'], 'year_from' => (int)$m['year_from'], 'year_to' => (int)$m['year_to']];
        }
        if (!$cand) {     /* year filter emptied it (odd year) — show all models */
            $stM->execute([$brand]);
            foreach ($stM->fetchAll() as $m) $cand[] = ['model' => (string)$m['name'], 'year_from' => (int)$m['year_from'], 'year_to' => (int)$m['year_to']];
        }
    }

    /* 4) parts coverage per candidate (fitment-matched, active listings) */
    $stCnt = $pdo->prepare('SELECT COUNT(DISTINCT f.part_id) FROM fitment f JOIN parts p ON p.id = f.part_id AND p.is_active = 1
                            WHERE f.brand = ? AND f.model = ?');
    foreach ($cand as &$c) {
        $stCnt->execute([$brand, $c['model']]);
        $c['parts_ready'] = (int)$stCnt->fetchColumn();
        $fuels = $pdo->prepare('SELECT fuels FROM car_models WHERE brand = ? AND name = ?');
        $fuels->execute([$brand, $c['model']]);
        $c['fuels'] = json_decode((string)$fuels->fetchColumn(), true) ?: [];
    }
    unset($c);
    usort($cand, fn($a, $b) => $b['parts_ready'] <=> $a['parts_ready']);

    ok_out([
        'ok' => true, 'beta' => true,
        'vin' => $vin, 'wmi' => substr($vin, 0, 3), 'brand' => $brand, 'year' => $year,
        'confidence' => $codeMatch ? 'model' : 'brand',
        'candidates' => array_slice($cand, 0, 40),
        'total_candidates' => count($cand),
        'src' => $match['src'] ?? 'WMI list',
    ]);
}

/* GET /api/vin/patterns — public peek at the decoder table (admin/debug helper) */
function api_vin_patterns(): void {
    require_method('GET');
    $rows = db()->query('SELECT wmi, brand, model, year_from, year_to, src FROM vin_patterns ORDER BY wmi, sort')->fetchAll();
    ok_out(['patterns' => $rows, 'count' => count($rows), 'beta' => true]);
}
