<?php
require_once 'koneksi.php';
require_once 'proses_topsis.php';

$ambilKriteria = ambilKriteriaTopsis($conn);
$kriteria = $ambilKriteria['ok'] ? $ambilKriteria['data'] : [];
$kuota = $_SESSION['kuota_pekerja'] ?? null;
$namaBenefit = [];
$namaCost = [];
foreach ($kriteria as $info) {
    if ($info['jenis'] === 'benefit') {
        $namaBenefit[] = $info['nama_kriteria'];
    } else {
        $namaCost[] = $info['nama_kriteria'];
    }
}
$idKriteria = isset($_GET['id_kriteria'])
    ? (int) $_GET['id_kriteria']
    : (empty($kriteria) ? 0 : (int) $kriteria[0]['id_kriteria']);

$data = [];
$idealPos = [];
$idealNeg = [];
$pesan = '';

if (!$ambilKriteria['ok']) {
    $pesan = $ambilKriteria['pesan'];
} elseif ($idKriteria <= 0) {
    $pesan = 'Kriteria hasil perhitungan tidak ditemukan.';
} else {
    $stmt = mysqli_prepare(
        $conn,
        'SELECT n.*, p.nama_pekerja
         FROM tabel_nilai n
         JOIN tabel_pekerja p ON n.id_pekerja = p.id_pekerja
         WHERE n.id_kriteria = ?
         ORDER BY n.ranking ASC'
    );

    if (!$stmt) {
        die('Query gagal: ' . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($stmt, 'i', $idKriteria);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        die('Gagal mengambil data: ' . mysqli_error($conn));
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $data[] = $row;
    }

    if (count($data) == 0) {
        $pesan = 'Data hasil perhitungan tidak ditemukan!';
    } else {
        foreach ($data as &$item) {
            $item['ranking_tampil'] = (int) $item['ranking'];
        }
        unset($item);

        foreach ($kriteria as $info) {
            $kolom = 'y_' . $info['kolom'];
            $nilai = array_column($data, $kolom);

            if ($info['jenis'] === 'benefit') {
                $idealPos[$info['kolom']] = max($nilai);
                $idealNeg[$info['kolom']] = min($nilai);
            } else {
                $idealPos[$info['kolom']] = min($nilai);
                $idealNeg[$info['kolom']] = max($nilai);
            }
        }
    }

    mysqli_stmt_close($stmt);
}

// Format angka
function formatAngka($nilai)
{
    return number_format((float) $nilai, 6, '.', '');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detail Perhitungan TOPSIS</title>

    <!-- MathJax untuk merender rumus matematika -->
    <script>
        window.MathJax = {
            tex: {
                inlineMath: [['$', '$'], ['\\(', '\\)']],
                displayMath: [['$$', '$$'], ['\\[', '\\]']]
            }
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/tex-mml-chtml.js" async></script>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background-color: #f4f6f9;
            color: #333;
        }

        .container {
            width: 95%;
            max-width: 1400px;
            margin: 25px auto;
            padding-bottom: 30px;
        }

        h2 {
            margin-bottom: 20px;
        }

        h3 {
            margin-top: 28px;
            margin-bottom: 12px;
            font-size: 19px;
        }

        /* Layout tabel di kiri & rumus + kode di kanan */
        .step-row {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            align-items: flex-start;
            margin-bottom: 25px;
        }

        .table-wrapper {
            flex: 1 1 620px;
            min-width: 0;
            overflow-x: auto;
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 2px 7px rgba(0,0,0,0.08);
        }

        .rumus-box {
            flex: 0 0 430px;
            max-width: 100%;
            background-color: #ffffff;
            border-left: 4px solid #198754;
            border-radius: 8px;
            padding: 16px 18px;
            box-shadow: 0 2px 7px rgba(0,0,0,0.08);
            font-size: 14px;
            line-height: 1.55;
        }

        .rumus-box .rumus-judul {
            font-weight: bold;
            margin-bottom: 10px;
            color: #198754;
            font-size: 15px;
        }

        .rumus-box p {
            margin: 8px 0;
        }

        .kode-label {
            margin-top: 12px;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: bold;
            color: #555;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        .kode-program {
            margin: 0;
            padding: 10px 12px;
            background-color: #1e242b;
            color: #e6edf3;
            border-radius: 6px;
            font-family: Consolas, Monaco, monospace;
            font-size: 12px;
            line-height: 1.45;
            overflow-x: auto;
            white-space: pre;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        th, td {
            border: 1px solid #ddd;
            padding: 11px 12px;
            text-align: center;
            font-size: 14px;
        }

        th {
            background-color: #e9ecef;
            font-weight: bold;
        }

        tbody tr:nth-child(even) {
            background-color: #f8f9fa;
        }

        .ranking {
            font-weight: bold;
            color: #198754;
        }

        tbody tr.diterima {
            background-color: #d1e7dd;
            font-weight: bold;
        }


        .pesan {
            background-color: #f8d7da;
            color: #842029;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .btn-kembali {
            display: inline-block;
            background-color: #333;
            color: white;
            text-decoration: none;
            padding: 11px 20px;
            border-radius: 5px;
            margin-top: 10px;
        }

        .btn-kembali:hover {
            background-color: #555;
        }

        @media (max-width: 1100px) {
            .rumus-box {
                flex: 1 1 100%;
            }
        }

        @media (max-width: 600px) {
            .container {
                width: 94%;
            }

            h2 {
                font-size: 21px;
            }
        }
    </style>
</head>

<body>

<?php include 'header.php'; ?>

<div class="container">

    <h2>Detail Perhitungan TOPSIS</h2>

    <p>Kriteria dan bobot diambil dari pengaturan aktif pada halaman Kriteria.</p>
    <?php if ($kuota !== null): ?>
        <p>Kuota penerimaan: <strong><?= (int) $kuota ?></strong>. Baris berwarna hijau menandai pekerja yang masuk kuota.</p>
    <?php endif; ?>

    <?php if ($pesan !== ''): ?>

        <div class="pesan">
            <?= htmlspecialchars($pesan) ?>
        </div>

    <?php else: ?>

        <!-- Tabel Normalisasi -->
        <h3>Tabel Normalisasi</h3>

        <div class="step-row">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Pekerja</th>

                            <?php foreach ($kriteria as $info): ?>
                                <th><?= htmlspecialchars($info['nama_kriteria']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($data as $i => $row): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>

                                <td>
                                    <?= htmlspecialchars($row['nama_pekerja']) ?>
                                </td>

                                <?php foreach ($kriteria as $info): ?>
                                    <td>
                                        <?= formatAngka($row['r_' . $info['kolom']]) ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <aside class="rumus-box">
                <div class="rumus-judul">Rumus Normalisasi Matriks ($R$)</div>
                <p>Matriks keputusan ternormalisasi $r_{ij}$ dihitung dengan membagi nilai alternatif terhadap akar jumlah kuadrat:</p>
                $$r_{ij} = \frac{x_{ij}}{\sqrt{\sum_{i=1}^{m} x_{ij}^{2}}}$$
                <div class="kode-label">Versi Program</div>
                <pre class="kode-program">$pembagi[$k] = sqrt($jumlah_kuadrat);
if ($pembagi[$k] == 0.0) {
    $baris_r[$k] = 0.0;
} else {
    $baris_r[$k] = $nilai / $pembagi[$k];
}</pre>
            </aside>
        </div>

        <!-- Tabel Normalisasi Terbobot -->
        <h3>Tabel Normalisasi Terbobot</h3>

        <div class="step-row">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Pekerja</th>

                            <?php foreach ($kriteria as $info): ?>
                                <th><?= htmlspecialchars($info['nama_kriteria']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($data as $i => $row): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>

                                <td>
                                    <?= htmlspecialchars($row['nama_pekerja']) ?>
                                </td>

                                <?php foreach ($kriteria as $info): ?>
                                    <td>
                                        <?= formatAngka($row['y_' . $info['kolom']]) ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <aside class="rumus-box">
                <div class="rumus-judul">Rumus Normalisasi Terbobot ($Y$)</div>
                <p>Setiap elemen matriks ternormalisasi $r_{ij}$ dikalikan bobot kriteria $w_j$:</p>
                $$y_{ij} = w_j \cdot r_{ij}$$
                <div class="kode-label">Versi Program</div>
                <pre class="kode-program">$baris_y[$k] = $w[$k] * $matriks_r[$i][$k];</pre>
            </aside>
        </div>

        <!-- Tabel Solusi Ideal -->
        <h3>Tabel Solusi Ideal Positif dan Negatif</h3>

        <div class="step-row">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Solusi Ideal</th>

                            <?php foreach ($kriteria as $info): ?>
                                <th><?= htmlspecialchars($info['nama_kriteria']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>

                    <tbody>
                        <tr>
                            <th>A+</th>

                            <?php foreach ($kriteria as $info): ?>
                                <td>
                                    <?= formatAngka($idealPos[$info['kolom']]) ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>

                        <tr>
                            <th>A-</th>

                            <?php foreach ($kriteria as $info): ?>
                                <td>
                                    <?= formatAngka($idealNeg[$info['kolom']]) ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    </tbody>
                </table>
            </div>

            <aside class="rumus-box">
                <div class="rumus-judul">Rumus Solusi Ideal ($A^+$ &amp; $A^-$)</div>
                <?php if (!empty($namaBenefit)): ?>
                    <p><strong>Benefit</strong> (<?= htmlspecialchars(implode(', ', $namaBenefit)) ?>):</p>
                    $$y_j^+ = \max_i y_{ij}, \quad y_j^- = \min_i y_{ij}$$
                <?php endif; ?>
                <?php if (!empty($namaCost)): ?>
                    <p><strong>Cost</strong> (<?= htmlspecialchars(implode(', ', $namaCost)) ?>):</p>
                    $$y_j^+ = \min_i y_{ij}, \quad y_j^- = \max_i y_{ij}$$
                <?php endif; ?>
                <div class="kode-label">Versi Program</div>
                <pre class="kode-program">if ($info['tipe'] === 'benefit') {
    $ideal_pos[$k] = max($kol_y);
    $ideal_neg[$k] = min($kol_y);
} else {
    $ideal_pos[$k] = min($kol_y);
    $ideal_neg[$k] = max($kol_y);
}</pre>
            </aside>
        </div>

        <!-- Tabel Jarak Solusi -->
        <h3>Tabel Jarak Solusi</h3>

        <div class="step-row">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Pekerja</th>
                            <th>Jarak Positif (D+)</th>
                            <th>Jarak Negatif (D-)</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($data as $i => $row): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>

                                <td>
                                    <?= htmlspecialchars($row['nama_pekerja']) ?>
                                </td>

                                <td>
                                    <?= formatAngka($row['d_positif']) ?>
                                </td>

                                <td>
                                    <?= formatAngka($row['d_negatif']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <aside class="rumus-box">
                <div class="rumus-judul">Rumus Jarak Ideal ($D_i^+$ &amp; $D_i^-$)</div>
                <p>Jarak Euclidean ke solusi ideal positif ($D_i^+$) dan negatif ($D_i^-$):</p>
                $$D_i^+ = \sqrt{\sum_{j=1}^{n} (y_{ij} - y_j^+)^2}$$
                $$D_i^- = \sqrt{\sum_{j=1}^{n} (y_{ij} - y_j^-)^2}$$
                <div class="kode-label">Versi Program</div>
                <pre class="kode-program">$selisih_pos = $matriks_y[$i][$k] - $ideal_pos[$k];
$selisih_neg = $matriks_y[$i][$k] - $ideal_neg[$k];
$sum_d_pos += ($selisih_pos * $selisih_pos);
$sum_d_neg += ($selisih_neg * $selisih_neg);
$d_pos = sqrt($sum_d_pos);
$d_neg = sqrt($sum_d_neg);</pre>
            </aside>
        </div>

        <!-- Tabel Preferensi dan Perangkingan -->
        <h3>Tabel Preferensi dan Perangkingan</h3>

        <div class="step-row">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Pekerja</th>
                            <th>Nilai Preferensi</th>
                            <th>Ranking</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php
                        foreach ($data as $i => $row) {
                            if ($kuota !== null && $row['ranking_tampil'] <= $kuota) {
                                echo '<tr class="diterima">';
                                echo '<td>' . ($i + 1) . '</td>';
                                echo '<td>' . htmlspecialchars($row['nama_pekerja']) . '</td>';
                                echo '<td>' . formatAngka($row['preferensi']) . '</td>';
                                echo '<td class="ranking">' . (int) $row['ranking_tampil'] . '</td>';
                                echo '</tr>';
                            } else {
                                echo '<tr>';
                                echo '<td>' . ($i + 1) . '</td>';
                                echo '<td>' . htmlspecialchars($row['nama_pekerja']) . '</td>';
                                echo '<td>' . formatAngka($row['preferensi']) . '</td>';
                                echo '<td class="ranking">' . (int) $row['ranking_tampil'] . '</td>';
                                echo '</tr>';
                            }
                        }
                        ?>
                    </tbody>
                </table>
            </div>

            <aside class="rumus-box">
                <div class="rumus-judul">Rumus Nilai Preferensi ($V_i$)</div>
                <p>Nilai preferensi akhir dihitung sebagai berikut (peringkat 1 adalah nilai $V_i$ terbesar):</p>
                $$V_i = \frac{D_i^-}{D_i^- + D_i^+}$$
                <div class="kode-label">Versi Program</div>
                <pre class="kode-program">$penyebut = $d_pos + $d_neg;
if ($penyebut == 0.0) {
    $preferensi = 0.0;
} else {
    $preferensi = $d_neg / $penyebut;
}</pre>
            </aside>
        </div>

    <?php endif; ?>

    <a href="topsis.php" class="btn-kembali">Kembali</a>

</div>

</body>
</html>
