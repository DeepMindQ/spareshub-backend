<?php
/* Fixit Drive — v9 large catalogue generator + complete Indian car DB.
   Called by seed.php (mode: catalog). Deterministic: same input -> same
   catalogue. Owns ONLY its generated id range (P1001..P11200) — dealer
   listings, curated demo parts (P01..P127) and all commerce data survive
   a regeneration.

   Generates 10,200 parts (10,327 total with the curated set): every part
   gets a photograph (category image pool), a ₹ price band, stock, OEM/OES
   references, warranty and fitment matched to specific Indian car models
   from the refreshed car DB. */
declare(strict_types=1);

/* ---------- component name templates per category ---------- */
function catalog_templates(): array {
    return [
'filters' => ['Engine Oil Filter', 'Air Filter Element', 'Cabin AC Filter', 'Fuel Filter', 'Diesel Filter Assembly', 'Oil Filter Housing Seal', 'Air Filter Box', 'Crankcase Breather Filter', 'Transmission Strainer', 'Brake Vacuum Filter', 'Secondary Air Filter', 'EV Cabin Filter (HEPA)', 'Oil Filter Kit', 'Air Intake Filter', 'Petrol Filter Inline'],
'brakes' => ['Front Brake Pad Set', 'Rear Brake Pad Set', 'Front Brake Disc Rotor', 'Rear Brake Drum', 'Brake Caliper', 'Brake Master Cylinder', 'Brake Wheel Cylinder', 'Brake Booster', 'Brake Hose', 'Brake Shoe Set', 'Handbrake Cable', 'Brake Fluid Reservoir', 'ABS Wheel Speed Sensor', 'Brake Pad Wear Sensor', 'Brake Caliper Pin Kit'],
'clutch' => ['Clutch Plate Set', 'Clutch Pressure Plate', 'Clutch Release Bearing', 'Clutch Master Cylinder', 'Clutch Slave Cylinder', 'Flywheel Assembly', 'Clutch Cable', 'Dual Mass Flywheel', 'Clutch Fork', 'Gearbox Mount', 'Propeller Shaft', 'CV Joint', 'Drive Shaft Boot Kit', 'Differential Mount', 'Gear Shift Cable'],
'engine' => ['Timing Belt Kit', 'Timing Chain Kit', 'Water Pump', 'Oil Pump', 'Cylinder Head Gasket', 'Valve Cover Gasket', 'Crankshaft Pulley', 'Camshaft', 'Piston Ring Set', 'Engine Mount', 'Turbocharger', 'Intercooler', 'Engine Valve Set', 'Timing Belt Tensioner', 'Crankshaft Sensor Wheel', 'Balance Shaft', 'Head Bolt Set', 'Intake Manifold Gasket'],
'cooling' => ['Radiator', 'Radiator Fan', 'Radiator Cap', 'Coolant Reservoir', 'Thermostat Housing', 'Water Outlet Pipe', 'AC Compressor', 'AC Condenser', 'AC Expansion Valve', 'Blower Motor', 'Heater Core', 'AC Filter Drier', 'Cooling Fan Relay', 'Radiator Hose', 'Evaporator Core'],
'electrical' => ['Alternator', 'Starter Motor', 'Ignition Coil', 'Spark Plug Set', 'Spark Plug Wire Set', 'Distributor Cap', 'Engine Wiring Harness', 'Fuse Box', 'Window Regulator Motor', 'Wiper Motor', 'Central Locking Module', 'ECU Relay', 'Headlight Switch', 'Battery Terminal', 'Voltage Regulator', 'Ignition Switch', 'Power Window Switch'],
'sensors' => ['Crank Position Sensor', 'Camshaft Sensor', 'MAP Sensor', 'MAF Sensor', 'Oxygen Sensor (O2)', 'ABS Sensor', 'Wheel Speed Sensor', 'Coolant Temp Sensor', 'Intake Air Temp Sensor', 'Throttle Position Sensor', 'Parking Sensor', 'Tyre Pressure Sensor', 'Fuel Level Sensor', 'Knock Sensor', 'Steering Angle Sensor', 'Rain Sensor', 'Reverse Camera Module'],
'lamps' => ['Headlamp Assembly', 'Tail Lamp Assembly', 'Fog Lamp', 'LED DRL Strip', 'Indicator Lamp', 'Number Plate Lamp', 'Interior Roof Lamp', 'Boot Lamp', 'Third Brake Light', 'Headlamp Bulb (H4)', 'LED Headlight Kit', 'Projector Lens', 'Tail Lamp LED Board', 'Side Repeater Lamp', 'Reverse Lamp'],
'body' => ['Front Bumper', 'Rear Bumper', 'Bonnet', 'Front Fender', 'Door Shell', 'Radiator Grille', 'Tail Gate', 'Roof Rails', 'Window Regulator', 'Door Handle', 'Door Hinge', 'Bonnet Hinge', 'Wheel Arch Cladding', 'Body Moulding', 'Windshield Molding', 'Bumper Bracket', 'Front Splash Guard', 'Tail Gate Strut'],
'mirrors' => ['ORVM (Electric)', 'ORVM (Manual)', 'ORVM Glass', 'IRVM', 'Side Mirror Cover', 'Mirror Indicator Lamp', 'Windshield Glass', 'Rear Glass', 'Side Window Glass', 'Mirror Motor', 'Blind Spot Mirror', 'Folding Mirror Module'],
'suspension' => ['Front Shock Absorber', 'Rear Shock Absorber', 'Coil Spring', 'Lower Control Arm', 'Upper Control Arm', 'Ball Joint', 'Stabilizer Bar', 'Stabilizer Link', 'Bush Kit', 'Strut Mount', 'Wheel Hub Bearing', 'Trailing Arm', 'Torsion Beam', 'Shock Absorber Mount Kit', 'Control Arm Bush'],
'steering' => ['Steering Rack', 'Steering Column', 'Tie Rod End', 'Rack End', 'Steering Boot Kit', 'Power Steering Pump', 'Steering Wheel', 'EPS Motor', 'Steering Knuckle', 'Intermediate Shaft', 'Steering Gear Mount', 'Tie Rod Assembly'],
'tyres' => ['Tyre 165/70 R14', 'Tyre 175/65 R15', 'Tyre 185/65 R15', 'Tyre 195/55 R16', 'Tyre 205/60 R16', 'Tyre 215/60 R17', 'Steel Rim 14"', 'Alloy Wheel 15"', 'Alloy Wheel 16"', 'Wheel Balancing Weight Kit', 'Tubeless Valve Set', 'Tyre Repair Kit', 'Wheel Cap Set', 'Alloy Wheel Nut Set'],
'batteries' => ['Battery 35Ah', 'Battery 45Ah', 'Battery 50Ah', 'Battery 60Ah', 'Battery 70Ah', 'Battery 80Ah AGM', 'EV Auxiliary Battery 12V', 'Battery Hold Down Clamp', 'Battery Terminal Protector', 'Battery Jump Start Cable'],
'accessories' => ['Floor Mat Set', 'Seat Cover Set', 'Dashboard Camera', 'Touchscreen Infotainment', 'Reverse Parking Sensor Kit', 'Car Cover', 'Roof Box', 'Bull Bar', 'Mud Flap Set', 'Sun Shade', 'Steering Cover', 'Boot Organiser', 'Dash Cam Hardwire Kit', 'Wireless Charger Pad', 'Android Infotainment Unit', 'Body Kit', 'Roof Carrier', 'Door Visor', 'Chrome Trim Kit', 'Head Lamp Condenser Kit'],
'lubricants' => ['Engine Oil 5W30 (3.5L)', 'Engine Oil 10W40 (3L)', 'Engine Oil 15W40 (4L)', 'Diesel Engine Oil (5L)', 'Brake Fluid DOT3', 'Brake Fluid DOT4', 'Coolant Premix (1L)', 'Coolant Concentrate (3L)', 'Transmission Oil (1L)', 'Power Steering Fluid', 'Gear Oil 80W-90', 'Grease Cartridge', 'Fuel System Cleaner', 'Engine Flush', 'Silicone Spray', 'Chain Lubricant', 'EV Thermal Fluid (Coolant)', 'CNG Kit Lubricant'],
'ev' => ['EV Traction Motor', 'On-Board Charger (OBC)', 'EV Battery Pack Module', 'DC-DC Converter', 'EV Charging Cable (Type 2)', 'EV Charging Port', 'Battery Management Unit', 'EV Coolant Pump', 'Regenerative Braking Module', 'EV Contactor', 'High Voltage Harness', 'EV Battery Heater'],
'interior' => ['Dashboard Trim', 'AC Vent Louvre', 'Gear Knob', 'Steering Mounted Controls', 'Seat Belt Set', 'Seat Belt Buckle', 'Door Trim Panel', 'Roof Headliner', 'Sun Visor', 'Cabin Lamp Lens', 'Pedal Pad Set', 'Boot Carpet', 'Infotainment Bezel', 'Handbrake Boot', 'Floor Console', 'Door Pocket Trim'],
    ];
}

/* ---------- per-category properties ---------- */
function catalog_cat_props(): array {
    return [
'filters' => ['brands' => ['Bosch', 'MANN-FILTER', 'Mahle', 'Sakura', 'Purolator', 'Denso'], 'oem_prefix' => ['16510', '13780', '88250'], 'price' => [180, 2400], 'wty' => ['6 months', '12 months'], 'weight' => ['180 g', '450 g', '900 g'], 'conds' => ['OEM', 'OES', 'REFA'], 'universal' => 0.25],
'brakes' => ['brands' => ['Bosch', 'Brembo', 'Gabriel', 'TVS', 'Rane', 'Ferodo', 'Akebono'], 'oem_prefix' => ['55110', '45201', '43512'], 'price' => [420, 9500], 'wty' => ['6 months', '12 months', '2 years'], 'weight' => ['800 g', '2.4 kg', '6.5 kg'], 'conds' => ['OEM', 'OES', 'REFA'], 'universal' => 0.05],
'clutch' => ['brands' => ['Exedy', 'Valeo', 'LuK', 'Schaeffler', 'Sachs'], 'oem_prefix' => ['30100', '22030', '82221'], 'price' => [900, 18500], 'wty' => ['12 months', '2 years'], 'weight' => ['1.8 kg', '4.2 kg', '9 kg'], 'conds' => ['OEM', 'OES', 'REFA'], 'universal' => 0.02],
'engine' => ['brands' => ['Bosch', 'SKF', 'Mahle', 'Gates', 'Tenneco', 'Nap', 'Freddy Tremareggi'], 'oem_prefix' => ['13540', '12251', '16100'], 'price' => [350, 42000], 'wty' => ['6 months', '12 months'], 'weight' => ['500 g', '2 kg', '8.5 kg'], 'conds' => ['OEM', 'OES'], 'universal' => 0.05],
'cooling' => ['brands' => ['Valeo', 'Denso', 'Behr', 'Tata Toyo', 'Modine'], 'oem_prefix' => ['16400', '88320', '88310'], 'price' => [650, 16000], 'wty' => ['6 months', '12 months'], 'weight' => ['1.2 kg', '3.5 kg', '7 kg'], 'conds' => ['OEM', 'OES', 'REFA'], 'universal' => 0.03],
'electrical' => ['brands' => ['Bosch', 'Denso', 'Valeo', 'Minda', 'Lucas TVS', 'NGK', 'Exide'], 'oem_prefix' => ['27060', '31100', '90919'], 'price' => [120, 14500], 'wty' => ['6 months', '12 months', '2 years'], 'weight' => ['90 g', '700 g', '4.8 kg'], 'conds' => ['OEM', 'OES', 'REFA'], 'universal' => 0.10],
'sensors' => ['brands' => ['Bosch', 'Denso', 'NTK', 'Continental', 'Minda'], 'oem_prefix' => ['89465', '89661', '94986'], 'price' => [280, 7500], 'wty' => ['6 months', '12 months'], 'weight' => ['60 g', '150 g'], 'conds' => ['OEM', 'OES'], 'universal' => 0.15],
'lamps' => ['brands' => ['Bosch', 'Hella', 'Osram', 'Philips', 'Lumax', 'Uno Minda'], 'oem_prefix' => ['81150', '81561', '90981'], 'price' => [190, 12500], 'wty' => ['6 months', '12 months'], 'weight' => ['250 g', '1.6 kg', '3.2 kg'], 'conds' => ['OEM', 'OES', 'REFA'], 'universal' => 0.05],
'body' => ['brands' => ['Genuine OEM', 'NKS', 'RKC', 'Taiho', 'Sharp'], 'oem_prefix' => ['52119', '71110', '67652'], 'price' => [450, 15500], 'wty' => ['No warranty', '6 months'], 'weight' => ['900 g', '2.5 kg', '5.5 kg'], 'conds' => ['OEM', 'OES', 'REFB'], 'universal' => 0.0, 'bulky' => 1],
'mirrors' => ['brands' => ['Genuine OEM', 'Lumax', 'Uno Minda', 'Murakami'], 'oem_prefix' => ['87940', '87910'], 'price' => [280, 8500], 'wty' => ['6 months'], 'weight' => ['200 g', '800 g'], 'conds' => ['OEM', 'OES', 'REFA'], 'universal' => 0.05],
'suspension' => ['brands' => ['KYB', 'Monroe', 'Gabriel', 'Sachs', 'Bilstein', 'SKF'], 'oem_prefix' => ['48510', '54612', '48631'], 'price' => [520, 12800], 'wty' => ['6 months', '12 months', '2 years'], 'weight' => ['1.1 kg', '3.4 kg', '6 kg'], 'conds' => ['OEM', 'OES', 'REFA'], 'universal' => 0.02],
'steering' => ['brands' => ['SKF', 'Mando', 'ZF', 'Rane', 'Sonceboz'], 'oem_prefix' => ['45503', '44250'], 'price' => [340, 18500], 'wty' => ['6 months', '12 months'], 'weight' => ['400 g', '2.2 kg', '7 kg'], 'conds' => ['OEM', 'OES'], 'universal' => 0.02],
'tyres' => ['brands' => ['MRF', 'CEAT', 'Apollo', 'Bridgestone', 'Michelin', 'JK Tyre', 'Goodyear'], 'oem_prefix' => ['44510'], 'price' => [2650, 11500], 'wty' => ['2 years', '5 years'], 'weight' => ['6.5 kg', '8 kg', '11 kg'], 'conds' => ['OES'], 'universal' => 0.85, 'bulky' => 1],
'batteries' => ['brands' => ['Exide', 'Amaron', 'SF Sonic', 'Okaya', 'Livguard'], 'oem_prefix' => ['28800'], 'price' => [3200, 16500], 'wty' => ['2 years', '3 years', '5 years'], 'weight' => ['8 kg', '12 kg', '18 kg'], 'conds' => ['OES'], 'universal' => 0.95, 'bulky' => 1, 'hazmat' => 1],
'accessories' => ['brands' => ['Auto Pearl', 'Crave', 'Motocorp', 'Woodview', 'Zeven', 'Kozdiko'], 'oem_prefix' => ['ACC10', 'ACC45'], 'price' => [220, 12500], 'wty' => ['6 months', 'No warranty'], 'weight' => ['300 g', '1.5 kg', '5 kg'], 'conds' => ['OES', 'RPR'], 'universal' => 0.9],
'lubricants' => ['brands' => ['Castrol', 'Mobil', 'Shell', 'Valvoline', 'Servo', 'Gulf'], 'oem_prefix' => ['FLD05', 'FLD08'], 'price' => [130, 2650], 'wty' => ['No warranty'], 'weight' => ['350 g', '1 kg', '4.5 kg'], 'conds' => ['OES'], 'universal' => 0.9],
'ev' => ['brands' => ['Bosch', 'Denso', 'Continental', 'Delta', 'Sungrow'], 'oem_prefix' => ['EV100', 'EV220'], 'price' => [2800, 85000], 'wty' => ['2 years', '3 years'], 'weight' => ['1.5 kg', '6 kg', '14 kg'], 'conds' => ['OEM', 'OES'], 'universal' => 0.05],
'interior' => ['brands' => ['Genuine OEM', 'Auto Pearl', 'Woodview', 'Dolphy'], 'oem_prefix' => ['77110', '83211'], 'price' => [160, 6500], 'wty' => ['6 months', 'No warranty'], 'weight' => ['150 g', '800 g', '2.5 kg'], 'conds' => ['OEM', 'OES', 'REFB'], 'universal' => 0.35],
    ];
}

function catalog_seed_run(PDO $pdo, string $driver): void {
    $t0 = microtime(true);
    $carDb = require __DIR__ . '/car_db_in.php';
    echo "[C1] car DB source: " . count($carDb) . " brands\n";

    /* ---- refresh car_brands + car_models (upsert, never delete) ---- */
    $pdo->beginTransaction();
    $stB = $pdo->prepare('INSERT INTO car_brands (name) VALUES (?)');
    foreach (array_keys($carDb) as $brand) {
        try { $stB->execute([$brand]); } catch (Throwable $e) { /* exists */ }
    }
    /* load existing (brand,name) -> id for updating */
    $existing = [];
    foreach ($pdo->query('SELECT id, brand, name FROM car_models') as $r) $existing[$r['brand'] . '|' . $r['name']] = (int)$r['id'];
    $stI = $pdo->prepare('INSERT INTO car_models (brand, name, year_from, year_to, fuels, variants) VALUES (?,?,?,?,?,?)');
    $stU = $pdo->prepare('UPDATE car_models SET year_from = ?, year_to = ?, fuels = ?, variants = ? WHERE id = ?');
    $nModels = 0; $nUpdated = 0;
    foreach ($carDb as $brand => $models) {
        foreach ($models as $m) {
            [$name, $from, $to, $fuelCode, $variants] = $m;
            $fuels = car_db_in_fuels($fuelCode);
            $key = $brand . '|' . $name;
            if (isset($existing[$key])) { $stU->execute([$from, $to, json_encode($fuels), json_encode($variants), $existing[$key]]); $nUpdated++; }
            else { $stI->execute([$brand, $name, $from, $to, json_encode($fuels), json_encode($variants)]); $nModels++; }
        }
    }
    $pdo->commit();
    echo "[C2] car models: $nModels new + $nUpdated refreshed\n";

    /* ---- model index for fitment + EV-only index ---- */
    $models = [];            /* [brand, name, from, to] */
    $evModels = [];
    foreach ($pdo->query('SELECT brand, name, year_from, year_to, fuels FROM car_models') as $r) {
        $models[] = [$r['brand'], $r['name'], (int)$r['year_from'], (int)$r['year_to']];
        if (strpos((string)$r['fuels'], 'Electric') !== false) $evModels[] = [$r['brand'], $r['name'], (int)$r['year_from'], (int)$r['year_to']];
    }
    $byBrand = [];
    foreach ($models as $m) $byBrand[$m[0]][] = $m;

    /* ---- sellers available for offers ---- */
    $sellers = [];
    foreach ($pdo->query('SELECT id FROM sellers ORDER BY id') as $s) $sellers[] = (string)$s['id'];
    if (count($sellers) < 3) { echo "ERROR: run 'php seed.php demo' first (need sellers)\n"; return; }

    /* ---- category templates + curated image pools ---- */
    $templates = catalog_templates();
    $props = catalog_cat_props();
    $cats = array_keys($templates);
    /* image pool per category from the curated parts (photos on disk) */
    $imgPool = [];
    $stPool = $pdo->query("SELECT cat, img FROM parts WHERE id LIKE 'P__' AND is_active = 1");
    foreach ($stPool->fetchAll() as $r) $imgPool[$r['cat']][] = $r['img'];
    foreach ($cats as $c) if (empty($imgPool[$c])) $imgPool[$c] = ['P01'];

    /* ---- delete ONLY the generated range, then regenerate ---- */
    $GEN_FIRST = 1001; $GEN_COUNT = 10200;
    $pdo->beginTransaction();
    $del = $pdo->prepare('DELETE FROM parts WHERE id = ?');   /* offers + fitment cascade */
    for ($i = 0; $i < $GEN_COUNT; $i++) { $del->execute(['P' . ($GEN_FIRST + $i)]); }
    $pdo->commit();
    echo "[C3] previous generated range cleared (P$GEN_FIRST..P" . ($GEN_FIRST + $GEN_COUNT - 1) . ")\n";

    /* ---- generate ---- */
    $stP = $pdo->prepare('INSERT INTO parts (id, name, brand, oem, oes, cat, price, mrp, rating, rc, conds, warranty, origin, weight, descr, img, deal, sponsored, bulky, hazmat, hsn) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stO = $pdo->prepare('INSERT INTO offers (part_id, seller_id, cond, price, stock, eta, wty, preorder) VALUES (?,?,?,?,?,?,?,?)');
    $stF = $pdo->prepare('INSERT IGNORE INTO fitment (part_id, brand, model) VALUES (?,?,?)');
    if ($driver !== 'mysql') $stF = $pdo->prepare('INSERT OR IGNORE INTO fitment (part_id, brand, model) VALUES (?,?,?)');

    $positions = ['', 'Front Left', 'Front Right', 'Rear Left', 'Rear Right', 'Front', 'Rear', 'Left', 'Right', 'Upper', 'Lower'];
    $specs = ['OEM Spec', 'Heavy Duty', 'Premium Grade', 'OE Match', 'Export Quality', 'Gen-2 Design', 'Bharat Stage VI', 'High Performance', 'Standard', 'Improved Seal'];
    $origins = ['India', 'India', 'India', 'Japan', 'Germany', 'Thailand', 'China'];
    $hsnByCat = ['filters' => '842123', 'brakes' => '870830', 'clutch' => '870836', 'engine' => '840999', 'cooling' => '870891', 'electrical' => '851150', 'sensors' => '902750', 'lamps' => '851220', 'body' => '870810', 'mirrors' => '870829', 'suspension' => '870880', 'steering' => '870899', 'tyres' => '401110', 'batteries' => '850720', 'accessories' => '870899', 'lubricants' => '271019', 'ev' => '850760', 'interior' => '870899'];
    $seenNames = [];
    $nParts = 0; $nOffers = 0; $nFits = 0; $nUniversal = 0;
    $chunk = 0;
    $pdo->beginTransaction();

    for ($i = 0; $i < $GEN_COUNT; $i++) {
        mt_srand(1000003 + $i);                       /* deterministic per part */
        $id = 'P' . ($GEN_FIRST + $i);
        $cat = $cats[$i % count($cats)];
        $tpl = $templates[$cat];
        $pr = $props[$cat];

        /* name: component [+ position] + spec, deduped */
        $comp = $tpl[mt_rand(0, count($tpl) - 1)];
        $pos = $positions[mt_rand(0, count($positions) - 1)];
        $spec = $specs[mt_rand(0, count($specs) - 1)];
        $name = trim(($pos !== '' && mt_rand(0, 3) > 0 ? $pos . ' ' : '') . $comp);
        if (isset($seenNames[$name])) { $seenNames[$name]++; $name .= ' — ' . $spec . ' ' . chr(64 + min(26, $seenNames[$name])); }
        else $seenNames[$name] = 1;
        if (mb_strlen($name) > 200) $name = mb_substr($name, 0, 200);

        $pBrand = $pr['brands'][mt_rand(0, count($pr['brands']) - 1)];
        $oem = $pr['oem_prefix'][mt_rand(0, count($pr['oem_prefix']) - 1)] . '-' . strtoupper(substr(md5('oem' . $i), 0, 2)) . mt_rand(1000, 9999) . substr('ABCDEFGHJKLMNPRSTUVWXYZ', mt_rand(0, 21), 1);
        $oes = [];
        $oes[] = strtoupper(substr(md5('oes1' . $i), 0, 3)) . '-' . mt_rand(100, 999);
        if (mt_rand(0, 1)) $oes[] = strtoupper(substr(md5('oes2' . $i), 0, 4)) . '-' . mt_rand(10, 99);

        /* price in the category band, MRP above it */
        $price = round($pr['price'][0] + mt_rand() / mt_getrandmax() * ($pr['price'][1] - $pr['price'][0]), 0);
        $mrp = round($price * (1.15 + mt_rand() / mt_getrandmax() * 0.5), 0);
        $rating = round(3.9 + mt_rand() / mt_getrandmax() * 1.1, 1);
        $rc = mt_rand(4, 940);
        $conds = $pr['conds'];
        if (in_array('REFA', $conds, true) && mt_rand(0, 4) === 0) $conds = array_merge(['REFA'], $conds);
        $warranty = $pr['wty'][mt_rand(0, count($pr['wty']) - 1)];
        $origin = $origins[mt_rand(0, count($origins) - 1)];
        $weight = $pr['weight'][mt_rand(0, count($pr['weight']) - 1)];
        $img = $imgPool[$cat][mt_rand(0, count($imgPool[$cat]) - 1)];
        $deal = mt_rand(1, 100) <= 8 ? mt_rand(5, 35) : null;
        $sponsored = mt_rand(1, 100) <= 5 ? 1 : 0;
        $bulky = !empty($pr['bulky']) ? (mt_rand(0, 9) < 8 ? 1 : 0) : 0;
        $hazmat = !empty($pr['hazmat']) ? 1 : 0;

        /* fitment: universal, EV-only, or a model family (one brand) */
        $fits = [];
        $uniRoll = mt_rand() / mt_getrandmax();
        if ($cat === 'ev' && count($evModels) >= 2) {
            $k = mt_rand(2, min(8, count($evModels)));
            $idx = array_rand($evModels, $k);
            if (!is_array($idx)) $idx = [$idx];
            foreach ($idx as $ix) $fits[] = $evModels[$ix];
        } elseif ($uniRoll < (float)$pr['universal']) {
            $fits = []; $nUniversal++;
        } else {
            $brand = $models[mt_rand(0, count($models) - 1)][0];
            $pool = $byBrand[$brand] ?? [];
            if (count($pool) < 2) $pool = $models;
            $k = mt_rand(2, min(10, count($pool)));
            $idx = array_rand($pool, $k);
            if (!is_array($idx)) $idx = [$idx];
            foreach ($idx as $ix) $fits[] = $pool[$ix];
        }
        /* a few parts span two brands (shared platform) */
        if (count($fits) && mt_rand(0, 9) === 0 && $cat !== 'ev') {
            $pool2 = $models;
            for ($j = 0; $j < 2; $j++) $fits[] = $pool2[mt_rand(0, count($pool2) - 1)];
        }

        /* description: one concrete sentence */
        $fitTxt = $fits ? ($fits[0][0] . ' ' . $fits[0][1] . ' and ' . (count($fits) - 1) . ' more models') : 'most Indian cars';
        $descr = $pBrand . ' ' . strtolower($comp) . ' for ' . $fitTxt . '. ' . ($origin === 'India' ? 'Made in India' : 'Imported (' . $origin . ')') . ' — ' . $warranty . ' warranty, ' . strtolower($spec) . '.';
        if (mb_strlen($descr) > 240) $descr = mb_substr($descr, 0, 237) . '...';

        $stP->execute([$id, $name, $pBrand, $oem, json_encode($oes), $cat, $price, $mrp, $rating, $rc,
                       json_encode(array_values(array_unique($conds))), $warranty, $origin, $weight, $descr, $img,
                       $deal, $sponsored, $bulky, $hazmat, $hsnByCat[$cat]]);
        $nParts++;

        /* offers: 1-4 sellers on distinct conds */
        $nOff = mt_rand(1, 4);
        $sellerIdx = (array_slice($sellers, 0, 15));
        shuffle($sellerIdx);
        $usedCond = [];
        foreach (array_slice($sellerIdx, 0, $nOff) as $s) {
            $condPool = array_values(array_diff($conds, $usedCond));
            if (!$condPool) break;
            $cond = $condPool[mt_rand(0, count($condPool) - 1)];
            $usedCond[] = $cond;
            $offPrice = round($price * (0.88 + mt_rand() / mt_getrandmax() * 0.24), 0);
            $stock = mt_rand(0, 60);
            if ($stock < 3) $stock = mt_rand(0, 1) === 0 ? 0 : $stock;
            $stO->execute([$id, $s, $cond, max(49, $offPrice), $stock, mt_rand(1, 7), $warranty, $stock === 0 && mt_rand(0, 4) === 0 ? 1 : 0]);
            $nOffers++;
        }

        foreach ($fits as $f) { $stF->execute([$id, $f[0], $f[1]]); $nFits++; }

        if (++$chunk % 1000 === 0) { $pdo->commit(); $pdo->beginTransaction(); }
    }
    $pdo->commit();
    $dt = round(microtime(true) - $t0, 1);
    echo "[C4] generated parts: $nParts (universal-fit: $nUniversal), offers: $nOffers, fitment rows: $nFits  ({$dt}s)\n";
    echo "[C5] total parts in catalogue now: " . (int)$pdo->query('SELECT COUNT(*) FROM parts')->fetchColumn() . "\n";
}
