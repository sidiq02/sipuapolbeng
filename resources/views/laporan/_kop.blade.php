@php
    use App\Support\Format;
    $thn = $tahunAnggaran ?? $tahun?->tahun ?? 'Semua';
@endphp
<div class="kop kop-resmi">
    <div class="kop-instansi">
        <div class="instansi-nama">{{ config('app.name', 'SIPUA') }}</div>
        <div class="instansi-sub">SISTEM INFORMASI PENGAJUAN USULAN ANGGARAN</div>
        <div class="instansi-alamat">Kementerian Pendidikan Tinggi, Sains, dan Teknologi &bull; Dokumen Resmi Instansi</div>
    </div>
    <div class="kop-divider"></div>

    <div class="kop-judul">
        <h1>{{ mb_strtoupper($judul, 'UTF-8') }}</h1>
        <div class="kop-subjudul">Tahun Anggaran {{ $thn }}</div>
    </div>

    <table class="kop-meta">
        <tbody>
            @foreach ($filterLabel as $k => $v)
                <tr>
                    <td class="meta-label">{{ $k }}</td>
                    <td class="meta-sep">:</td>
                    <td class="meta-val"><strong>{{ $v }}</strong></td>
                </tr>
            @endforeach
            @if (!isset($filterLabel['Tahun anggaran']) && !isset($filterLabel['Tahun Anggaran']))
                <tr>
                    <td class="meta-label">Tahun anggaran</td>
                    <td class="meta-sep">:</td>
                    <td class="meta-val"><strong>{{ $thn }}</strong></td>
                </tr>
            @endif
            <tr>
                <td class="meta-label">Tanggal dibuat</td>
                <td class="meta-sep">:</td>
                <td class="meta-val">{{ Format::tanggal($dicetak, true) }} WIB oleh {{ $dicetakOleh }}</td>
            </tr>
        </tbody>
    </table>
</div>
