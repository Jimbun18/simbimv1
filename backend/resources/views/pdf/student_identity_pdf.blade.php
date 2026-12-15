<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Identitas Murid</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 18mm 20mm;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10.5pt;
            color: #000000;
            line-height: 1.42;
            margin: 0;
            padding: 0;
        }
        .page {
            width: 100%;
        }
        .page-break {
            page-break-after: always;
        }
        .title {
            text-align: center;
            font-size: 13pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            margin-bottom: 22px;
        }
        table.info-table {
            width: 100%;
            border-collapse: collapse;
        }
        table.info-table td {
            padding: 2.2px 0;
            vertical-align: top;
        }
        .col-no {
            width: 24px;
        }
        .col-label {
            width: 205px;
        }
        .col-sublabel {
            padding-left: 16px;
        }
        .col-colon {
            width: 14px;
            text-align: center;
        }
        .col-value {
            word-break: break-word;
        }
        table.footer-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 34px;
        }
        table.footer-table td {
            vertical-align: top;
        }
        .photo-cell {
            width: 62%;
            padding-left: 65px;
        }
        .photo-box {
            width: 30mm;
            height: 40mm;
            border: 1px solid #000000;
            text-align: center;
            line-height: 40mm;
            font-weight: bold;
            font-size: 10.5pt;
        }
        .sign-cell {
            width: 38%;
            text-align: left;
        }
        .sign-space {
            height: 62px;
        }
    </style>
</head>
<body>
@foreach($rows as $row)
    <div class="page {{ !$loop->last ? 'page-break' : '' }}">
        <div class="title">IDENTITAS MURID</div>

        <table class="info-table">
            <tr>
                <td class="col-no">1.</td>
                <td class="col-label">Nama Murid</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['nama_lengkap'] }}</td>
            </tr>
            <tr>
                <td class="col-no">2.</td>
                <td class="col-label">NIS</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['nis'] }}</td>
            </tr>
            <tr>
                <td class="col-no">3.</td>
                <td class="col-label">NISN</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['nisn'] }}</td>
            </tr>
            <tr>
                <td class="col-no">4.</td>
                <td class="col-label">Tempat, Tanggal Lahir</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['ttl'] }}</td>
            </tr>
            <tr>
                <td class="col-no">5.</td>
                <td class="col-label">Jenis Kelamin</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['jenis_kelamin'] }}</td>
            </tr>
            <tr>
                <td class="col-no">6.</td>
                <td class="col-label">Agama</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['agama'] }}</td>
            </tr>
            <tr>
                <td class="col-no">7.</td>
                <td class="col-label">Pendidikan Sebelumnya</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['pendidikan_sebelumnya'] }}</td>
            </tr>
            <tr>
                <td class="col-no">8.</td>
                <td class="col-label">Alamat Murid</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['alamat_murid'] }}</td>
            </tr>
            <tr>
                <td class="col-no">9.</td>
                <td class="col-label">Diterima Tanggal</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['diterima_tanggal'] }}</td>
            </tr>
            <tr>
                <td class="col-no">10.</td>
                <td class="col-label">Nama Orang Tua</td>
                <td class="col-colon">:</td>
                <td class="col-value"></td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">a. Ayah</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['nama_ayah'] }}</td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">b. Ibu</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['nama_ibu'] }}</td>
            </tr>
            <tr>
                <td class="col-no">11.</td>
                <td class="col-label">Pekerjaan Orang Tua</td>
                <td class="col-colon">:</td>
                <td class="col-value"></td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">a. Ayah</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['pekerjaan_ayah'] }}</td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">b. Ibu</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['pekerjaan_ibu'] }}</td>
            </tr>
            <tr>
                <td class="col-no">12.</td>
                <td class="col-label">Alamat Orang Tua</td>
                <td class="col-colon">:</td>
                <td class="col-value"></td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">Jalan</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['ortu_jalan'] }}</td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">Kelurahan/Desa</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['ortu_kelurahan'] }}</td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">Kecamatan</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['ortu_kecamatan'] }}</td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">Kabupaten/Kota</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['ortu_kab_kota'] }}</td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">Provinsi</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['ortu_provinsi'] }}</td>
            </tr>
            <tr>
                <td class="col-no">13.</td>
                <td class="col-label">Wali Peserta Didik</td>
                <td class="col-colon">:</td>
                <td class="col-value"></td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">a. Nama</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['wali_nama'] }}</td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">b. Pekerjaan</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['wali_pekerjaan'] }}</td>
            </tr>
            <tr>
                <td class="col-no"></td>
                <td class="col-label col-sublabel">c. Alamat</td>
                <td class="col-colon">:</td>
                <td class="col-value">{{ $row['wali_alamat'] }}</td>
            </tr>
        </table>

        <table class="footer-table">
            <tr>
                <td class="photo-cell">
                    <div class="photo-box">Foto 3x4</div>
                </td>
                <td class="sign-cell">
                    <div>{{ $tanggalRapor }}</div>
                    <div>Kepala Sekolah</div>
                    <div class="sign-space"></div>
                    <div>{{ $kepalaSekolahNama }}</div>
                </td>
            </tr>
        </table>
    </div>
@endforeach
</body>
</html>
