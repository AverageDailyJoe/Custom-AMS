<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FORM PENGEMBALIAN PERANGKAT IT - {{ $checkout->asset->asset_tag }}</title>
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
        $title = $isLaptop ? 'FORM PENGEMBALIAN LAPTOP' : 'FORM PENGEMBALIAN PERANGKAT IT';

        $date = $checkout->checked_in_at ? \Carbon\Carbon::parse($checkout->checked_in_at) : \Carbon\Carbon::now();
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

        // Pihak Pertama = pengawas pekerjaan / staf IT yang menerima pengembalian
        $officer = $checkout->checkedInByUser ?? $checkout->checkedOutByUser;
        $officerName = $officer?->name ?? 'IT Staff';
        $officerPosition = $officer?->position ?: 'Staff IT';

        // Pihak Kedua = pengguna yang mengembalikan
        $userName = $checkout->primary_user ?: '-';
        if ($checkout->secondary_user) {
            $userName .= ' / ' . $checkout->secondary_user;
        }
        $userPosition = $checkout->holder_position;
        $userDepartment = trim((string) ($checkout->department ?: ($asset?->department ?? ''))) ?: '-';

        $chk = is_array($checkout->component_checklist) ? $checkout->component_checklist : [];

        // Baris tabel kondisi: [no, label, key, keterangan default]
        $rows = [
            [1, 'Layar', 'layar', 'Normal'],
            [2, 'Keyboard', 'keyboard', 'Normal'],
            [3, 'RAM', 'ram', $asset?->ram ? $asset->ram . ' GB' : '-'],
            [4, 'SSD', 'ssd', 'SSD: ' . ($asset?->storage_ssd ?: '-') . ' | HDD: ' . ($asset?->storage_hdd ?: '-')],
            [5, 'Trackpad', 'trackpad', 'Normal'],
            [6, 'Baterai', 'baterai', 'Berfungsi baik'],
            [7, 'Hardware', 'hardware', $asset?->processor ?? 'Normal'],
            [8, 'Charger / Adaptor', 'charger', 'Lengkap dengan kabel power'],
        ];
    @endphp

    <div class="container">
        <div class="no-print">
            <button onclick="window.print()" class="btn-print">🖨️ CETAK / DOWNLOAD FORM PENGEMBALIAN (PDF)</button>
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
                @foreach ($rows as [$no, $label, $key, $defaultNote])
                    @php $status = $chk[$key . '_status'] ?? 'baik'; @endphp
                    <tr>
                        <td>{{ $no }}</td>
                        <td class="text-left">{{ $label }}</td>
                        <td>{{ $status === 'baik' ? '✓' : '-' }}</td>
                        <td>{{ $status === 'rusak' ? '✓' : '-' }}</td>
                        <td class="text-left">{{ $chk[$key . '_notes'] ?? $defaultNote }}</td>
                    </tr>
                @endforeach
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
            <p>1. PIHAK KEDUA telah mengembalikan 1 (satu) unit perangkat beserta charger/aksesorisnya kepada
                PIHAK PERTAMA.</p>
            <p>2. Pengembalian dilakukan setelah masa penggunaan fasilitas perangkat di PT Gondowangi Tradisional
                Kosmetika selesai dan telah diperiksa oleh PIHAK PERTAMA.</p>
            <p>3. Apabila ditemukan kerusakan atau kehilangan, PIHAK KEDUA bersedia bertanggung jawab sesuai ketentuan
                yang berlaku dan dituangkan dalam berita acara.</p>
            <p>4. PIHAK KEDUA menyatakan bahwa seluruh data pribadi telah dibersihkan/di-backup dan data perusahaan
                pada perangkat telah diserahterimakan sepenuhnya kepada PIHAK PERTAMA.</p>
        </div>

        <table class="sig">
            <tr>
                <td>Dibuat,</td>
                <td>Pengguna</td>
                <td>Mengetahui,</td>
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
