<?php
/* Fixit Drive — OEM VIN / chassis decoder seed data (v9, BETA).
   Source of truth for the vin_patterns table (seeded by seed.php; rows are
   additive, admin-extensible, never deleted by re-seeding).

   WMI assignments verified against the public World Manufacturer Identifier
   list (Wikipedia "Vehicle identification number" WMI table; SAE-assigned):
     MA1 Mahindra & Mahindra        MA3 Maruti Suzuki India
     MA6 General Motors India       MA7 Hindustan Motors (incl. Mitsubishi/
                                    Isuzu models made by HM)
     MAH Fiat India Automobiles     MAJ Ford India
     MAK Honda Cars India           MAL Hyundai Motor India
     MAN Eicher Polaris Multix      MAT Tata Motors
     MBJ Toyota Kirloskar Motor     MBV Premier Automobiles
     MCA FCA India (Jeep)           MCB General Motors India
     MC1 Force Motors               MDH Nissan Motor India
     MEE Renault India              MEX Skoda Auto Volkswagen India (2015-)
     MZ7 MG Motor India             MZB Kia India
     M3G Isuzu Motors India

   Model-level VDS codes (chassis positions 4-9) have no publicly verifiable
   master list, so the beta decoder resolves BRAND + YEAR (standard SAE
   year-code at position 10) and offers the brand's models produced in that
   year as one-tap candidates. The `code` column is ready for verified
   model-code rows when they are sourced (decode prefers an exact code match).

   Year codes (ISO 3779 / SAE J1979 position-10 cycle, I/O/Q skipped):
     A=2010 B=2011 C=2012 D=2013 E=2014 F=2015 G=2016 H=2017 J=2018
     K=2019 L=2020 M=2021 N=2022 P=2023 R=2024 S=2025 T=2026 */
return [
    'year_codes' => [
        'A' => 2010, 'B' => 2011, 'C' => 2012, 'D' => 2013, 'E' => 2014,
        'F' => 2015, 'G' => 2016, 'H' => 2017, 'J' => 2018, 'K' => 2019,
        'L' => 2020, 'M' => 2021, 'N' => 2022, 'P' => 2023, 'R' => 2024,
        'S' => 2025, 'T' => 2026,
        /* earlier cycle: 2000-2009 */
        'Y' => 2000, '1' => 2001, '2' => 2002, '3' => 2003, '4' => 2004,
        '5' => 2005, '6' => 2006, '7' => 2007, '8' => 2008, '9' => 2009,
    ],
    'patterns' => [
        /* wmi, brand (must exist in car_brands), model (null = brand-only) */
        ['wmi' => 'MA3', 'brand' => 'Maruti Suzuki', 'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MAT', 'brand' => 'Tata',          'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MA1', 'brand' => 'Mahindra',      'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MAL', 'brand' => 'Hyundai',       'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MZB', 'brand' => 'Kia',           'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MBJ', 'brand' => 'Toyota',        'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MAK', 'brand' => 'Honda',         'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MEE', 'brand' => 'Renault',       'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MZ7', 'brand' => 'MG',            'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MEX', 'brand' => 'Volkswagen',    'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MEX', 'brand' => 'Skoda',         'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MDH', 'brand' => 'Nissan',        'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MDH', 'brand' => 'Datsun',        'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MCA', 'brand' => 'Jeep',          'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MCA', 'brand' => 'Citroën',       'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MAJ', 'brand' => 'Ford',          'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MAH', 'brand' => 'Fiat',          'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MA6', 'brand' => 'Chevrolet',     'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MCB', 'brand' => 'Chevrolet',     'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MA7', 'brand' => 'Fiat',          'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MC1', 'brand' => 'Mahindra',      'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'M3G', 'brand' => 'Mahindra',      'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MBV', 'brand' => 'Fiat',          'src' => 'WMI list (SAE/Wikipedia)'],
        ['wmi' => 'MA6', 'brand' => 'Ford',          'src' => 'WMI list (SAE/Wikipedia)'],
    ],
];
