<?php
/** Offline carrier boundary for t153 and t63. Values remain the courier's English names; the courier lists a governorate
 * only where it collects (dropOffAvailability). */
return [
    ['cityCode' => 'EG-01', 'cityName' => 'Cairo', 'cityOtherName' => 'القاهرة', 'dropOffAvailability' => true, 'districts' => [
        ['zoneName' => 'Cairo', 'zoneOtherName' => 'القاهرة', 'districtName' => 'Nasr City', 'districtOtherName' => 'مدينة نصر'],
        ['zoneName' => 'Cairo', 'zoneOtherName' => 'القاهرة', 'districtName' => 'Long district', 'districtOtherName' => 'حي طويل الاسم بجوار الحديقة المركزية في التجمع الخامس بالقاهرة الجديدة'],
    ]],
    // A governorate the courier collects from with no districts listed: its city is typed (the browser script's free-text case).
    ['cityCode' => 'EG-02', 'cityName' => 'Alexandria', 'cityOtherName' => 'الإسكندرية', 'dropOffAvailability' => true, 'districts' => []],
    ['cityCode' => 'EG-12', 'cityName' => 'Giza', 'cityOtherName' => 'الجيزة', 'dropOffAvailability' => true, 'districts' => [
        ['zoneName' => 'Sheikh Zayed', 'zoneOtherName' => 'الشيخ زايد', 'districtName' => 'District 2', 'districtOtherName' => 'الحي الثاني'],
    ]],
];
