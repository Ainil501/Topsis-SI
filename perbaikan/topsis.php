<?php
require_once 'koneksi.php';
require_once 'proses_topsis.php';

$kuota = $_SESSION['kuota_pekerja'] ?? null;

$ambil_kriteria = ambilKriteriaTopsis($conn);
$kriteria = $ambil_kriteria['ok'] ? $ambil_kriteria['data'] : [];
$id_kriteria_hasil = empty($kriteria) ? 0 : (int) $kriteria[0]['id_kriteria'];

// Ambil pekerja terdaftar (status = 1)
$ambil_pkj = ambilPekerjaTerdaftar($conn, $kriteria);
$data_pekerja = $ambil_pkj['ok'] ? $ambil_pkj['data'] : [];

$data_hasil = [];
$pesan_topsis = '';
$topsis_sukses = false;

if (isset($_POST['hitung_topsis'])) {
    $hasil_topsis = hitungTopsis($conn);
    $topsis_sukses = $hasil_topsis['ok'];
    $pesan_topsis = $hasil_topsis['pesan'];

    if (!empty($hasil_topsis['pekerja_terdaftar'])) {
        $data_pekerja = $hasil_topsis['pekerja_terdaftar'];
    }
    if (!empty($hasil_topsis['kriteria'])) {
        $kriteria = $hasil_topsis['kriteria'];
        $id_kriteria_hasil = (int) $hasil_topsis['id_kriteria'];
    }
}

// Ambil hasil terakhir yang dihitung menggunakan kriteria aktif.
if ($id_kriteria_hasil > 0) {
    $stmt_hasil = mysqli_prepare(
        $conn,
        'SELECT n.id_pekerja, p.nama_pekerja, n.preferensi, n.ranking
         FROM tabel_nilai n
         JOIN tabel_pekerja p ON n.id_pekerja = p.id_pekerja
         WHERE n.id_kriteria = ? AND p.status = 1
         ORDER BY n.ranking ASC'
    );
    if ($stmt_hasil) {
        mysqli_stmt_bind_param($stmt_hasil, 'i', $id_kriteria_hasil);
        mysqli_stmt_execute($stmt_hasil);
        $res_hasil = mysqli_stmt_get_result($stmt_hasil);
        if ($res_hasil) {
            while ($row_hasil = mysqli_fetch_assoc($res_hasil)) {
                $data_hasil[] = $row_hasil;
            }
        }
        mysqli_stmt_close($stmt_hasil);
    } elseif ($pesan_topsis === '') {
        $pesan_topsis = 'Gagal mengambil hasil TOPSIS: ' . mysqli_error($conn);
    }
}
$jumlah_hasil = count($data_hasil);
if ($kuota !== null) {
    $data_hasil = array_slice($data_hasil, 0, $kuota);
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Topsis</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, Helvetica, sans-serif;
            background-color: #f4f6f9;
            color: #333333;
        }

        .container {
            max-width: 1100px;
            margin: 0 auto;
            padding: 16px;
        }

        .section-box {
            margin-bottom: 24px;
        }

        .container h2 {
            margin-top: 0;
            margin-bottom: 12px;
            font-size: 20px;
            line-height: 24px;
            color: #333333;
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
            background-color: #ffffff;
        }

        .container table {
            width: 100%;
            border-collapse: collapse;
        }

        .container th,
        .container td {
            border: 1px solid #dddddd;
            padding: 9px 10px;
        }

        .container th {
            background-color: #333333;
            color: #ffffff;
            text-align: left;
        }

        .text-center {
            text-align: center;
        }

        .kosong {
            text-align: center;
            padding: 20px;
            color: #333333;
            font-style: italic;
        }

        .baris-bawah {
            display: flex;
            gap: 24px;
            align-items: flex-start;
        }

        .kolom-hasil {
            flex: 2;
        }

        .kolom-aksi {
            flex: 1;
            padding-top: 36px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .form-bobot {
            margin-bottom: 10px;
        }

        .form-bobot label {
            display: block;
            font-size: 14px;
            margin-bottom: 6px;
            font-weight: bold;
        }

        .form-bobot select {
            width: 100%;
            padding: 9px 10px;
            font-size: 14px;
            border: 1px solid #cccccc;
            background-color: #ffffff;
        }

        .btn {
            display: block;
            width: 100%;
            padding: 12px 16px;
            font-size: 16px;
            font-weight: bold;
            text-align: center;
            text-decoration: none;
            border: none;
            cursor: pointer;
        }

        .btn-hitung {
            background-color: #04AA6D;
            color: #ffffff;
        }

        .btn-hitung:hover {
            opacity: 0.9;
        }

        .btn-detail {
            background-color: #333333;
            color: #ffffff;
        }

        .btn-detail:hover {
            opacity: 0.9;
        }

        .alert {
            padding: 10px 12px;
            margin-bottom: 14px;
            border-radius: 4px;
            font-size: 14px;
        }

        .alert-ok {
            background-color: #d1e7dd;
            color: #0f5132;
        }

        .alert-err {
            background-color: #f8d7da;
            color: #842029;
        }

        @media (max-width: 768px) {
            .baris-bawah {
                flex-direction: column;
            }

            .kolom-hasil,
            .kolom-aksi {
                width: 100%;
            }

            .kolom-aksi {
                padding-top: 0;
            }
        }
    </style>
</head>

<body>
    <?php include 'header.php'; ?>

    <div class="container">

        <?php if ($pesan_topsis !== ''): ?>
            <div class="alert <?= $topsis_sukses ? 'alert-ok' : 'alert-err' ?>">
                <?= htmlspecialchars($pesan_topsis) ?>
            </div>
        <?php endif; ?>

        <!-- BAGIAN ATAS: TABEL PEKERJA -->
        <div class="section-box">
            <h2>Tabel Pekerja Terdaftar</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 50px;">No</th>
                            <th>Nama Pekerja</th>
                            <?php foreach ($kriteria as $info): ?>
                                <th class="text-center"><?= htmlspecialchars($info['nama_kriteria']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($data_pekerja)): ?>
                            <tr>
                                <td colspan="<?= 2 + count($kriteria) ?>" class="kosong">Belum ada pekerja berstatus terdaftar (status = 1)</td>
                            </tr>
                        <?php else: ?>
                            <?php $no = 1; ?>
                            <?php for ($i = 0; $i < count($data_pekerja); $i++): ?>
                                <?php $p = $data_pekerja[$i]; ?>
                                <tr>
                                    <td class="text-center"><?= $no++; ?></td>
                                    <td><?= htmlspecialchars($p['nama_pekerja']); ?></td>
                                    <?php foreach ($kriteria as $info): ?>
                                        <td class="text-center"><?= htmlspecialchars((string) ($p[$info['kolom']] ?? '')) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endfor; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="section-box">
            <h2>Kriteria Perhitungan</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Kriteria</th>
                            <th class="text-center">Bobot</th>
                            <th class="text-center">Jenis</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($kriteria)): ?>
                            <tr>
                                <td colspan="4" class="kosong">
                                    <?= htmlspecialchars($ambil_kriteria['pesan']) ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($kriteria as $info): ?>
                                <tr>
                                    <td><?= htmlspecialchars($info['kode']) ?></td>
                                    <td><?= htmlspecialchars($info['nama_kriteria']) ?></td>
                                    <td class="text-center"><?= htmlspecialchars((string) $info['bobot']) ?></td>
                                    <td class="text-center"><?= htmlspecialchars($info['jenis']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- BAGIAN BAWAH: TABEL HASIL (KIRI) & TOMBOL AKSI (KANAN) -->
        <div class="section-box baris-bawah">

            <!-- KIRI: Tabel Hasil -->
            <div class="kolom-hasil">
                <h2>
                    Hasil Perhitungan TOPSIS
                    <?php if ($kuota !== null): ?>
                        (Top <?= (int) $kuota ?> dari <?= $jumlah_hasil ?> pekerja)
                    <?php endif; ?>
                </h2>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 50px;">Rank</th>
                                <th>Nama</th>
                                <th class="text-center">Preferensi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($data_hasil)): ?>
                                <tr>
                                    <td colspan="3" class="kosong">No Available</td>
                                </tr>
                            <?php else: ?>
                                <?php for ($i = 0; $i < count($data_hasil); $i++): ?>
                                    <?php $h = $data_hasil[$i]; ?>
                                    <tr>
                                        <td class="text-center"><?= (int) $h['ranking']; ?></td>
                                        <td><?= htmlspecialchars($h['nama_pekerja']); ?></td>
                                        <td class="text-center"><?= number_format((float) $h['preferensi'], 6, '.', ''); ?></td>
                                    </tr>
                                <?php endfor; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- KANAN: Tombol Hitung & Tombol Detail -->
            <div class="kolom-aksi">
                <form method="POST" action="topsis.php">
                    <button type="submit" name="hitung_topsis" class="btn btn-hitung">
                        Hitung
                    </button>
                </form>

                <a href="detail.php?id_kriteria=<?= urlencode((string) $id_kriteria_hasil); ?>" class="btn btn-detail">
                    Detail
                </a>
            </div>

        </div>

    </div>

</body>

</html>