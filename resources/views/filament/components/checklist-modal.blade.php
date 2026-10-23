@php
    // Daftar komponen yang dicek saat pengembalian. Kunci mengikuti field di
    // form checkout/checkin: <komponen>_status dan <komponen>_notes.
    $components = [
        'layar' => 'Layar / Display',
        'keyboard' => 'Keyboard',
        'ram' => 'RAM / Memory',
        'ssd' => 'SSD / Storage',
        'trackpad' => 'Trackpad / Mouse',
        'baterai' => 'Baterai',
        'hardware' => 'Hardware & CPU',
        'charger' => 'Charger / Power Brick',
    ];

    $checklist = is_array($checklist) ? $checklist : [];
@endphp

<div class="space-y-3 text-sm">
    @if (empty($checklist))
        <p class="text-gray-500">
            Belum ada data pengecekan kondisi fisik untuk transaksi ini.
        </p>
    @else
        <table class="w-full border-collapse">
            <thead>
                <tr class="text-left text-xs uppercase text-gray-500">
                    <th class="border-b px-2 py-1">Komponen</th>
                    <th class="border-b px-2 py-1 w-24">Kondisi</th>
                    <th class="border-b px-2 py-1">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($components as $key => $label)
                    @php
                        $status = $checklist[$key . '_status'] ?? null;
                        $note = $checklist[$key . '_notes'] ?? null;
                    @endphp

                    @if ($status || $note)
                        <tr>
                            <td class="border-b px-2 py-1">{{ $label }}</td>
                            <td class="border-b px-2 py-1">
                                @if ($status === 'baik')
                                    <span class="text-success-600 font-medium">Baik</span>
                                @elseif ($status === 'rusak')
                                    <span class="text-danger-600 font-medium">Rusak</span>
                                @else
                                    {{ $status ?: '-' }}
                                @endif
                            </td>
                            <td class="border-b px-2 py-1">{{ $note ?: '-' }}</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    @endif
</div>
