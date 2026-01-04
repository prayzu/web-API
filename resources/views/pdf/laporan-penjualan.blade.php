<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: sans-serif; font-size: 12px; }
        h2 { text-align: center; }
        table { width:100%; border-collapse: collapse; margin-top:10px; }
        th, td { border:1px solid #000; padding:5px; text-align:center; }
        th { background:#eee; }
    </style>
</head>
<body>

<h2>LAPORAN PENJUALAN DISTROZONE</h2>

<p>
    Periode: <b>{{ $start }}</b> s/d <b>{{ $end }}</b><br>
    Tipe: <b>{{ $tipe }}</b>
</p>

@if(isset($data['offline']))
<h4>Penjualan Offline</h4>
<table>
    <tr>
        <th>No</th>
        <th>ID</th>
        <th>Tanggal</th>
        <th>Kasir</th>
        <th>Total (Rp)</th>
    </tr>
    @foreach($data['offline']['transaksi'] as $i => $trx)
    <tr>
        <td>{{ $i+1 }}</td>
        <td>{{ $trx->id_transaksi }}</td>
        <td>{{ $trx->tgl_transaksi }}</td>
        <td>{{ $trx->karyawan->nama ?? '-' }}</td>
        <td>{{ number_format($trx->total_harga,0,',','.') }}</td>
    </tr>
    @endforeach
</table>
@endif

@if(isset($data['online']))
<h4>Penjualan Online</h4>
<table>
    <tr>
        <th>No</th>
        <th>ID</th>
        <th>Tanggal</th>
        <th>Customer</th>
        <th>Total (Rp)</th>
    </tr>
    @foreach($data['online']['transaksi'] as $i => $trx)
    <tr>
        <td>{{ $i+1 }}</td>
        <td>{{ $trx->id_pesanan }}</td>
        <td>{{ $trx->tgl_pesanan }}</td>
        <td>{{ $trx->customer->nama ?? '-' }}</td>
        <td>{{ number_format($trx->total_bayar,0,',','.') }}</td>
    </tr>
    @endforeach
</table>
@endif

<h4>Ringkasan</h4>
<p>
    Total Transaksi: <b>{{ $summary['total_transaksi'] }}</b><br>
    Total Penjualan: <b>Rp {{ number_format($summary['total_penjualan'],0,',','.') }}</b><br>
    Total Laba: <b>Rp {{ number_format($summary['total_laba'],0,',','.') }}</b>
</p>

</body>
</html>
