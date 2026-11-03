<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FORM PEMBERIAN PERANGKAT IT - {{ $checkout->asset->asset_tag }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #111;
            margin: 0;
            padding: 0;
            background: #fff;
            line-height: 1.45;
        }

        .container {
            max-width: 190mm;
            margin: 0 auto;
        }

        /* ---------- header ---------- */
        .header {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #000;
            margin-bottom: 10px;
        }

        .header td {
            vertical-align: middle;
            padding: 0 0 8px;
        }

        .logo-img {
            height: 50px;
            width: auto;
        }

        .doc-title {
            text-align: center;
            font-size: 15px;
            font-weight: bold;
            letter-spacing: .5px;
            text-transform: uppercase;
        }

        .doc-sub {
            text-align: center;
            font-size: 10px;
            color: #444;
        }

        /* ---------- identitas ---------- */
        .identity {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 10px;
        }

        .identity td {
            padding: 1.5px 0;
            vertical-align: top;
            font-size: 11px;
        }

        .identity .num {
            width: 14px;
        }

        .identity .label {
            width: 110px;
        }

        .identity .colon {
            width: 10px;
        }

        /* ---------- tabel kondisi ---------- */
        .check-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        .check-table th,
        .check-table td {
            border: 1px solid #000;
            padding: 4px 6px;
            font-size: 10.5px;
            text-align: center;
        }

        .check-table th {
            font-weight: bold;
        }

        .check-table .text-left {
            text-align: left;
        }

        /* ---------- pihak ---------- */
        .party {
            width: 100%;
            border-collapse: collapse;
            margin: 8px 0 2px;
        }

        .party td {
            padding: 1.5px 0;
            font-size: 11px;
            vertical-align: top;
        }

        .party .label {
            width: 90px;
        }

        .party .colon {
            width: 10px;
        }

        .party-note {
            font-style: italic;
            font-size: 10.5px;
            margin: 0 0 8px;
        }

        /* ---------- klausul ---------- */
        .clauses {
            margin: 10px 0 0;
            text-align: justify;
            font-size: 10.5px;
        }

        .clauses p {
            margin: 0 0 4px;
            padding-left: 18px;
            text-indent: -18px;
        }

        /* ---------- tanda tangan ---------- */
        .sig {
            width: 100%;
            border-collapse: collapse;
            margin-top: 18px;
        }

        .sig td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 0;
            font-size: 10.5px;
        }

        .sig .space {
            height: 62px;
        }

        .sig .name {
            font-weight: bold;
        }

        .sig .position {
            font-size: 10px;
            margin-top: 2px;
            color: #333;
        }

        .no-print {
            text-align: right;
            margin-bottom: 10px;
        }

        .btn-print {
            background: #166534;
            color: #fff;
            border: 0;
            padding: 7px 16px;
            font-size: 11px;
            font-weight: bold;
            border-radius: 4px;
            cursor: pointer;
        }

        @media print {
            .no-print {
                display: none;
            }

            body {
                -webkit-print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>
    @php
        $asset = $checkout->asset;
        $categoryName = strtolower((string) $asset?->assetModel?->category?->name);
        $isLaptop = str_contains($categoryName, 'laptop');
        $title = $isLaptop ? 'FORM PEMBERIAN LAPTOP' : 'FORM PEMBERIAN PERANGKAT IT';

        $date = $checkout->checked_out_at ? \Carbon\Carbon::parse($checkout->checked_out_at) : \Carbon\Carbon::now();
        $days = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => "Jum'at", 'Saturday' => 'Sabtu',
        ];
        $months = [
            'January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April',
            'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus',
            'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember',
        ];
        $dayName = $days[$date->format('l')] ?? $date->format('l');
        $monthName = $months[$date->format('F')] ?? $date->format('F');

        // Pihak Pertama = pengawas pekerjaan / staf IT yang menyerahkan
        $officer = $checkout->checkedOutByUser;
        $officerName = $officer?->name ?? 'IT Staff';
        $officerPosition = $officer?->position ?: 'Staff IT';

        // Pihak Kedua = pengguna
        $userName = $checkout->primary_user ?: '-';
        if ($checkout->secondary_user) {
            $userName .= ' / ' . $checkout->secondary_user;
        }
        $userPosition = $checkout->holder_position;
        $userDepartment = trim((string) ($checkout->department ?: ($asset?->department ?? ''))) ?: '-';
    @endphp

    <div class="container">
        <div class="no-print">
            <button onclick="window.print()" class="btn-print">🖨️ CETAK / DOWNLOAD FORM PEMBERIAN (PDF)</button>
        </div>

        <table class="header">
            <tr>
                <td style="width: 22%;">
                    <img src="{{ asset('images/logo.png') }}" alt="Logo" class="logo-img">
                </td>
                <td style="width: 78%;">
                    <div class="doc-title">{{ $title }}</div>
                </td>
            </tr>
        </table>

        <table class="identity">
            <tr>
                <td class="num">1</td>
                <td class="label">ID Inventaris</td>
                <td class="colon">:</td>
                <td><strong>{{ $asset?->asset_tag ?? '-' }}</strong></td>
            </tr>
            <tr>
                <td class="num">2</td>
                <td class="label">Type {{ $isLaptop ? 'Laptop' : 'Perangkat' }}</td>
                <td class="colon">:</td>
                <td>{{ $asset?->assetModel?->name ?? '-' }}
                    {{ $asset?->assetModel?->manufacturer ? '(' . $asset->assetModel->manufacturer . ')' : '' }}</td>
            </tr>
            <tr>
                <td class="num">3</td>
                <td class="label">Serial Number</td>
                <td class="colon">:</td>
                <td>{{ $asset?->serial ?? '-' }}</td>
            </tr>
        </table>

        <table class="check-table">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 6%;">No</th>
                    <th rowspan="2" style="width: 30%;">Komponen</th>
                    <th colspan="2">Kondisi</th>
                    <th rowspan="2" style="width: 38%;">Keterangan</th>
                </tr>
                <tr>
                    <th style="width: 12%;">Baik</th>
                    <th style="width: 12%;">Rusak</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>1</td>
                    <td class="text-left">Layar</td>
                    <td>&#10003;</td>
                    <td>-</td>
                    <td class="text-left">Normal</td>
                </tr>
                <tr>
                    <td>2</td>
                    <td class="text-left">Keyboard</td>
                    <td>&#10003;</td>
                    <td>-</td>
                    <td class="text-left">Normal</td>
                </tr>
                <tr>
                    <td>3</td>
                    <td class="text-left">RAM</td>
                    <td>&#10003;</td>
                    <td>-</td>
                    <td class="text-left">{{ $asset?->ram ? $asset->ram . ' GB' : '-' }}</td>
                </tr>
                <tr>
                    <td>4</td>
                    <td class="text-left">SSD</td>
                    <td>&#10003;</td>
                    <td>-</td>
                    <td class="text-left">
                        SSD: {{ $asset?->storage_ssd ?: '-' }} | HDD: {{ $asset?->storage_hdd ?: '-' }}
                    </td>
                </tr>
                <tr>
                    <td>5</td>
                    <td class="text-left">Trackpad</td>
                    <td>&#10003;</td>
                    <td>-</td>
                    <td class="text-left">Normal</td>
                </tr>
                <tr>
                    <td>6</td>
                    <td class="text-left">Baterai</td>
                    <td>&#10003;</td>
                    <td>-</td>
                    <td class="text-left">Berfungsi baik</td>
                </tr>
                <tr>
                    <td>7</td>
                    <td class="text-left">Hardware</td>
                    <td>&#10003;</td>
                    <td>-</td>
                    <td class="text-left">{{ $asset?->processor ?? 'Normal' }}</td>
                </tr>
                <tr>
                    <td>8</td>
                    <td class="text-left">Charger / Adaptor</td>
                    <td>&#10003;</td>
                    <td>-</td>
                    <td class="text-left">Lengkap dengan kabel power</td>
                </tr>
            </tbody>
        </table>

        <p style="margin: 0 0 10px; font-size: 11px;">
            Pada hari ini {{ $dayName }}, tanggal {{ $date->format('d') }}, bulan {{ $monthName }},
            tahun {{ $date->format('Y') }}, yang bertandatangan di bawah ini:
        </p>

        <table class="party">
            <tr>
                <td class="label">Nama</td>
                <td class="colon">:</td>
                <td><strong>{{ $officerName }}</strong></td>
            </tr>
            <tr>
                <td class="label">Jabatan</td>
                <td class="colon">:</td>
                <td>{{ $officerPosition }}</td>
            </tr>
            <tr>
                <td class="label">Departemen</td>
                <td class="colon">:</td>
                <td>Information &amp; Technology</td>
            </tr>
        </table>
        <p class="party-note">Selanjutnya disebut <strong>Pihak Pertama</strong></p>

        <table class="party">
            <tr>
                <td class="label">Nama</td>
                <td class="colon">:</td>
                <td><strong>{{ $userName }}</strong></td>
            </tr>
            <tr>
                <td class="label">Jabatan</td>
                <td class="colon">:</td>
                <td>{{ $userPosition }}</td>
            </tr>
            <tr>
                <td class="label">Departemen</td>
                <td class="colon">:</td>
                <td>{{ $userDepartment }}</td>
            </tr>
        </table>
        <p class="party-note">Selanjutnya disebut <strong>Pihak Kedua</strong></p>

        <div class="clauses">
            <p>1. PIHAK PERTAMA telah menyerahkan 1 (satu) unit perangkat beserta aksesorisnya kepada PIHAK KEDUA
                dan PIHAK KEDUA telah menerima perangkat tersebut dalam keadaan baik dengan spesifikasi seperti
                tersebut di atas.</p>
            <p>2. Perangkat diserahkan kepada PIHAK KEDUA untuk dipergunakan sebagai fasilitas kerja guna mendukung
                operasional PIHAK KEDUA di lingkungan PT Gondowangi Tradisional Kosmetika.</p>
            <p>3. Dalam hal terjadi kerusakan yang diakibatkan oleh kelalaian PIHAK KEDUA, maka kerusakan tersebut
                sepenuhnya menjadi tanggung jawab PIHAK KEDUA, dan PIHAK KEDUA harus melaporkan kepada PIHAK PERTAMA.
                Nilai kerugian akan disampaikan setelah diperhitungkan oleh PIHAK PERTAMA.</p>
            <p>4. Dalam hal terjadi kehilangan unit, maka kelalaian tersebut sepenuhnya menjadi tanggung jawab
                PIHAK KEDUA dan nilai kerugian disampaikan oleh PIHAK PERTAMA setelah diperhitungkan dan dituangkan
                dalam berita acara yang telah disepakati.</p>
        </div>

        <table class="sig">
            <tr>
                <td>Dibuat,</td>
                <td>Diterima,</td>
                <td>Menyetujui,</td>
            </tr>
            <tr>
                <td colspan="3" class="space"></td>
            </tr>
            <tr>
                <td>
                    <div class="name">( {{ $officerName }} )</div>
                    <div class="position">{{ $officer?->position ?: 'Staff IT' }}</div>
                </td>
                <td>
                    <div class="name">( {{ $checkout->primary_user ?? 'Pengguna Unit' }} )</div>
                    <div class="position">{{ $checkout->holder_position }}</div>
                </td>
                <td>
                    <div class="name">( {{ $asset?->approver_name ?? ($checkout->approver_name ?? 'SETYADI CANDRAWINATA') }} )</div>
                    <div class="position">Atasan / SPV</div>
                </td>
            </tr>
        </table>
    </div>
</body>

</html>
