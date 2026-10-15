<?php

return [

    /*
    |--------------------------------------------------------------------------
    | JAM KERJA RESMI DIVISI IT (dikonfirmasi user 15 Okt 2026)
    |--------------------------------------------------------------------------
    | Senin - Jumat, 09:00 - 17:00, kecuali hari libur nasional (tanggal merah).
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
    | Dipakai agar tiket tidak menggantung tanpa batas. Prioritas (low/medium/
    | high/critical) hanya menentukan perlu-segera atau tidak, bukan durasi.
    */
    'stale_warning_hours' => 8,   // > 1 hari kerja
    'stale_danger_hours' => 24,   // > 3 hari kerja

    /*
    |--------------------------------------------------------------------------
    | HARI LIBUR NASIONAL (tanggal merah)
    |--------------------------------------------------------------------------
    | ⚠️ MASIH KOSONG — sengaja tidak diisi karena daftar tanggal merah ditetapkan
    | pemerintah dan tidak boleh dikarang. Isi dengan format 'YYYY-MM-DD'.
    | Selama kosong: Sabtu & Minggu sudah otomatis dianggap libur, tapi tanggal
    | merah pada hari kerja BELUM dikecualikan (SLA ikut menghitungnya).
    */
    'holidays' => [
        // '2026-01-01',
    ],
];
