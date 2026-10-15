<?php

return [

    /*
    |--------------------------------------------------------------------------
    | JAM KERJA RESMI DIVISI IT (dikonfirmasi user 15 Okt 2026)
    |--------------------------------------------------------------------------
    | Senin - Jumat, 09:00 - 17:00, kecuali hari libur (lihat daftar di bawah).
    | Tidak ada kebijakan IT 24/7. Sabtu/Minggu/libur tidak dihitung.
    | 1 = Senin ... 7 = Minggu (ISO-8601)
    */
    'work_days' => [1, 2, 3, 4, 5],
    'work_start' => '09:00',
    'work_end' => '17:00',

    /*
    |--------------------------------------------------------------------------
    | SLA RESMI — SATU-SATUNYA (PROTAP E0008)
    |--------------------------------------------------------------------------
    | "Konfirmasi laporan < 30 menit" — dihitung dalam JAM KERJA.
    | Laporan masuk di luar jam kerja (mis. 07:30) mulai dihitung pada jam kerja
    | berikutnya (09:00). Status Critical pun mengikuti jam kerja (bukan 24/7).
    */
    'response_sla_minutes' => 30,

    /*
    |--------------------------------------------------------------------------
    | AMBANG "TIKET MENGGANTUNG" (jam kerja) — alarm internal, BUKAN SLA resmi
    |--------------------------------------------------------------------------
    | Prioritas (low/medium/high/critical) hanya menentukan perlu-segera atau
    | tidak, bukan durasi penyelesaian.
    */
    'stale_warning_hours' => 8,   // > 1 hari kerja
    'stale_danger_hours' => 24,   // > 3 hari kerja

    /*
    |--------------------------------------------------------------------------
    | HARI LIBUR (dipakai mesin jam kerja)
    |--------------------------------------------------------------------------
    | Sumber 2026: daftar hari libur nasional + cuti bersama 2026 (Bank of China)
    | Sumber 2027: Hukumonline.com (hari libur nasional + cuti bersama 2027)
    |
    | Format: 'YYYY-MM-DD'. Tanggal yang jatuh pada Sabtu/Minggu boleh tetap
    | dicantumkan (tidak berpengaruh, sudah libur).
    | Cuti bersama DIIKUTKAN karena kantor mengikuti kalender pemerintah —
    | kalau tidak ingin dihitung, cukup hapus blok "CUTI BERSAMA".
    */
    'holidays' => [

        // ===================== LIBUR NASIONAL 2026 =====================
        '2026-01-01', // Kamis - Tahun Baru 2026 Masehi
        '2026-01-16', // Jumat - Isra Mikraj Nabi Muhammad SAW
        '2026-02-17', // Selasa - Tahun Baru Imlek 2577 Kongzili
        '2026-03-19', // Kamis - Hari Suci Nyepi (Tahun Baru Saka 1948)
        '2026-03-21', // Sabtu - Idulfitri 1447 Hijriah
        '2026-03-22', // Minggu - Idulfitri 1447 Hijriah
        '2026-04-03', // Jumat - Wafat Yesus Kristus
        '2026-04-05', // Minggu - Kebangkitan Yesus Kristus (Paskah)
        '2026-05-01', // Jumat - Hari Buruh Internasional
        '2026-05-14', // Kamis - Kenaikan Yesus Kristus
        '2026-05-27', // Rabu - Iduladha 1447 Hijriah
        '2026-05-31', // Minggu - Hari Raya Waisak 2570 BE
        '2026-06-01', // Senin - Hari Lahir Pancasila
        '2026-06-16', // Selasa - Tahun Baru Islam 1448 Hijriah
        '2026-08-17', // Senin - Proklamasi Kemerdekaan RI
        '2026-08-25', // Selasa - Maulid Nabi Muhammad SAW
        '2026-12-25', // Jumat - Kelahiran Yesus Kristus

        // ===================== CUTI BERSAMA 2026 =====================
        '2026-02-16', // Senin - Cuti bersama Tahun Baru Imlek
        '2026-03-18', // Rabu - Cuti bersama Hari Suci Nyepi
        '2026-03-20', // Jumat - Cuti bersama Idulfitri
        '2026-03-23', // Senin - Cuti bersama Idulfitri
        '2026-03-24', // Selasa - Cuti bersama Idulfitri
        '2026-05-15', // Jumat - Cuti bersama Kenaikan Yesus Kristus
        '2026-05-28', // Kamis - Cuti bersama Iduladha
        '2026-12-24', // Kamis - Cuti bersama Natal

        // ===================== LIBUR NASIONAL 2027 =====================
        '2027-01-01', // Jumat - Tahun Baru 2027 Masehi
        '2027-01-05', // Selasa - Isra Mikraj Nabi Muhammad SAW 1448 Hijriah
        '2027-02-06', // Sabtu - Tahun Baru Imlek 2578 Kongzili
        '2027-03-08', // Senin - Hari Suci Nyepi (Tahun Baru Saka 1949)
        '2027-03-10', // Rabu - Idulfitri 1448 Hijriah
        '2027-03-11', // Kamis - Idulfitri 1448 Hijriah
        '2027-03-26', // Jumat - Wafat Yesus Kristus
        '2027-03-28', // Minggu - Kebangkitan Yesus Kristus (Paskah)
        '2027-05-01', // Sabtu - Hari Buruh Internasional
        '2027-05-06', // Kamis - Kenaikan Yesus Kristus
        '2027-05-17', // Senin - Iduladha 1448 Hijriah
        '2027-05-20', // Kamis - Hari Raya Waisak 2571 BE
        '2027-06-01', // Selasa - Hari Lahir Pancasila
        '2027-06-06', // Minggu - 1 Muharam Tahun Baru Islam 1449 Hijriah
        '2027-08-15', // Minggu - Maulid Nabi Muhammad SAW
        '2027-08-17', // Selasa - Proklamasi Kemerdekaan RI
        '2027-12-25', // Sabtu - Kelahiran Yesus Kristus
        '2027-12-26', // Minggu - Isra Mikraj Nabi Muhammad SAW 1449 Hijriah

        // ===================== CUTI BERSAMA 2027 =====================
        '2027-02-05', // Jumat - Cuti bersama Tahun Baru Imlek
        '2027-03-09', // Selasa - Cuti bersama Idulfitri
        '2027-03-12', // Jumat - Cuti bersama Idulfitri
        '2027-03-15', // Senin - Cuti bersama Idulfitri
        '2027-03-25', // Kamis - Cuti bersama Wafat Yesus Kristus
        '2027-05-18', // Selasa - Cuti bersama Iduladha
        '2027-05-19', // Rabu - Cuti bersama Waisak
        '2027-12-24', // Jumat - Cuti bersama Natal
    ],
];
