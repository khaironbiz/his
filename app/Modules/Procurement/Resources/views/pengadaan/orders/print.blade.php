<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $order->orderTypeLabel() }} — {{ $order->po_number }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; color: #0f172a; margin: 28px; font-size: 12px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 16px; }
        .title { font-size: 16px; font-weight: 700; text-transform: uppercase; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 48px; text-align: center; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 16px;">
        <button onclick="window.print()" style="padding: 6px 14px; background: #0284c7; color: #fff; border: 0; border-radius: 6px; cursor: pointer;">Cetak Dokumen</button>
    </div>

    <div class="header">
        <div>
            <div class="title">{{ $order->orderTypeLabel() }}</div>
            <div>No. Dokumen: <strong>{{ $order->po_number }}</strong></div>
        </div>
        <div style="text-align: right;">
            <div>Tanggal: {{ $order->order_date?->format('d/m/Y') ?? $order->created_at?->format('d/m/Y') }}</div>
            <div>TOP: {{ (int) ($order->payment_term_days ?? 30) }} Hari</div>
        </div>
    </div>

    <div class="meta">
        <div>
            <strong>Kepada Yth. Pemasok (PBF):</strong><br>
            {{ $order->vendor?->name }} ({{ $order->vendor?->code }})<br>
            Izin PBF: {{ $order->vendor?->pbf_license_number ?: '-' }}<br>
            Alamat: {{ $order->vendor?->address ?: '-' }} {{ $order->vendor?->city }}
        </div>
        <div>
            <strong>Tujuan Pengiriman:</strong><br>
            {{ $order->warehouse?->name ?? 'Gudang Farmasi Pusat' }}<br>
            Referensi PR: {{ $order->purchaseRequisition?->pr_number ?? '-' }}<br>
            Estimasi Kirim: {{ $order->expected_delivery_date?->format('d/m/Y') ?? '-' }}
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>SKU</th>
                <th>Nama Barang & Manufacturer</th>
                <th class="num">Qty</th>
                <th class="num">Harga Satuan</th>
                <th class="num">Diskon</th>
                <th class="num">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $idx => $line)
                @php $sub = max(0, ($line->qty * $line->unit_price) - $line->discount + $line->tax_ppn); @endphp
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>{{ $line->item?->sku }}</td>
                    <td>
                        {{ $line->item?->name }}
                        @if ($line->item?->manufacturer)
                            <br><small>Manufacturer: {{ $line->item->manufacturer->name }}</small>
                        @endif
                    </td>
                    <td class="num">{{ number_format((float) $line->qty, 0, ',', '.') }} {{ $line->item?->base_uom }}</td>
                    <td class="num">Rp {{ number_format((float) $line->unit_price, 0, ',', '.') }}</td>
                    <td class="num">Rp {{ number_format((float) $line->discount, 0, ',', '.') }}</td>
                    <td class="num">Rp {{ number_format($sub, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="6" class="num">TOTAL NILAI PESANAN</th>
                <th class="num">Rp {{ number_format((float) $order->total_amount, 0, ',', '.') }}</th>
            </tr>
        </tfoot>
    </table>

    <div class="sign">
        <div>
            <div>Mengetahui,</div>
            <div>Penanggung Jawab Pengadaan</div>
            <div style="margin-top: 56px;">( ........................................ )</div>
        </div>
        <div>
            <div>Penerima Pesanan (PBF),</div>
            <div>{{ $order->vendor?->name }}</div>
            <div style="margin-top: 56px;">( ........................................ )</div>
        </div>
    </div>
</body>
</html>
