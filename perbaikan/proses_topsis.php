<?php
require_once 'koneksi.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function kolomDatabaseAda($conn, $tabel, $kolom)
{
    $stmt = mysqli_prepare(
        $conn,
        'SELECT COUNT(*) AS jumlah
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    if (!$stmt) {
        return ['ok' => false, 'ada' => false, 'pesan' => mysqli_error($conn)];
    }

    mysqli_stmt_bind_param($stmt, 'ss', $tabel, $kolom);
    if (!mysqli_stmt_execute($stmt)) {
        $pesan = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        return ['ok' => false, 'ada' => false, 'pesan' => $pesan];
    }

    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return ['ok' => true, 'ada' => (int) $row['jumlah'] > 0, 'pesan' => ''];
}

function pastikanKolomKriteria($conn, $kode)
{
    $kode = strtoupper(trim($kode));
    if (!preg_match('/^C[0-9]{1,4}$/', $kode)) {
        return ['ok' => false, 'pesan' => 'Kode kriteria harus berformat C1, C2, dan seterusnya.'];
    }

    $kolom = [
        ['tabel_pekerja', $kode, 'INT NULL DEFAULT NULL'],
        ['tabel_nilai', 'r_' . $kode, 'DECIMAL(10,6) NULL DEFAULT NULL'],
        ['tabel_nilai', 'y_' . $kode, 'DECIMAL(10,6) NULL DEFAULT NULL'],
    ];

    foreach ($kolom as $definisi) {
        list($tabel, $namaKolom, $tipe) = $definisi;
        $cek = kolomDatabaseAda($conn, $tabel, $namaKolom);
        if (!$cek['ok']) {
            return ['ok' => false, 'pesan' => 'Gagal memeriksa struktur tabel: ' . $cek['pesan']];
        }

        if (!$cek['ada']) {
            $sql = 'ALTER TABLE `' . $tabel . '` ADD COLUMN `' . $namaKolom . '` ' . $tipe;
            if (!mysqli_query($conn, $sql)) {
                return ['ok' => false, 'pesan' => 'Gagal membuat kolom ' . $namaKolom . ': ' . mysqli_error($conn)];
            }
        }
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tabel_pekerja' AND COLUMN_NAME = ?"
    );
    if (!$stmt) {
        return ['ok' => false, 'pesan' => 'Gagal memeriksa kolom pekerja: ' . mysqli_error($conn)];
    }
    mysqli_stmt_bind_param($stmt, 's', $kode);
    if (!mysqli_stmt_execute($stmt)) {
        $pesan = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        return ['ok' => false, 'pesan' => 'Gagal memeriksa kolom pekerja: ' . $pesan];
    }
    $infoKolom = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($infoKolom && $infoKolom['IS_NULLABLE'] === 'NO') {
        if (!mysqli_query($conn, 'ALTER TABLE `tabel_pekerja` MODIFY COLUMN `' . $kode . '` INT NULL DEFAULT NULL')) {
            return ['ok' => false, 'pesan' => 'Gagal mengizinkan nilai kosong pada ' . $kode . ': ' . mysqli_error($conn)];
        }
    }

    return ['ok' => true, 'pesan' => ''];
}

function ambilKriteriaTopsis($conn)
{
    $result = mysqli_query(
        $conn,
        'SELECT id_kriteria, kode, nama_kriteria, bobot, jenis
         FROM tabel_kriteria
         ORDER BY id_kriteria ASC'
    );
    if (!$result) {
        return ['ok' => false, 'pesan' => 'Gagal mengambil kriteria: ' . mysqli_error($conn), 'data' => []];
    }

    $kriteria = [];
    $kodeTerpakai = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $kode = strtoupper(trim($row['kode']));
        if (!preg_match('/^C[0-9]{1,4}$/', $kode)) {
            return ['ok' => false, 'pesan' => "Kode '{$row['kode']}' harus berformat C1, C2, dan seterusnya.", 'data' => []];
        }
        if (isset($kodeTerpakai[$kode])) {
            return ['ok' => false, 'pesan' => "Kode kriteria '$kode' digunakan lebih dari satu kali.", 'data' => []];
        }

        $struktur = pastikanKolomKriteria($conn, $kode);
        if (!$struktur['ok']) {
            return ['ok' => false, 'pesan' => $struktur['pesan'], 'data' => []];
        }

        $jenis = strtolower(trim($row['jenis']));
        if (!in_array($jenis, ['benefit', 'cost'], true)) {
            return ['ok' => false, 'pesan' => "Jenis kriteria '{$row['nama_kriteria']}' harus benefit atau cost.", 'data' => []];
        }

        $bobot = (float) $row['bobot'];
        if ($bobot < 0) {
            return ['ok' => false, 'pesan' => "Bobot kriteria '{$row['nama_kriteria']}' tidak boleh negatif.", 'data' => []];
        }

        $row['kode'] = $kode;
        $row['kolom'] = $kode;
        $row['jenis'] = $jenis;
        $row['bobot'] = $bobot;
        $kriteria[] = $row;
        $kodeTerpakai[$kode] = true;
    }

    if (empty($kriteria)) {
        return ['ok' => false, 'pesan' => 'Tambahkan minimal satu kriteria sebelum menghitung TOPSIS.', 'data' => []];
    }
    if (array_sum(array_column($kriteria, 'bobot')) <= 0) {
        return ['ok' => false, 'pesan' => 'Jumlah bobot kriteria harus lebih dari nol.', 'data' => []];
    }

    return ['ok' => true, 'pesan' => '', 'data' => $kriteria];
}

function ambilPekerjaTerdaftar($conn, $kriteria = null, $wajibLengkap = false)
{
    if ($kriteria === null) {
        $hasilKriteria = ambilKriteriaTopsis($conn);
        if (!$hasilKriteria['ok']) {
            return ['ok' => false, 'pesan' => $hasilKriteria['pesan'], 'data' => []];
        }
        $kriteria = $hasilKriteria['data'];
    }

    $kolomKriteria = [];
    foreach ($kriteria as $info) {
        $kode = strtoupper(trim($info['kode']));
        if (!preg_match('/^C[0-9]{1,4}$/', $kode)) {
            return ['ok' => false, 'pesan' => "Kode kriteria '$kode' tidak valid.", 'data' => []];
        }
        $kolomKriteria[] = '`' . $kode . '`';
    }

    $kolomSql = empty($kolomKriteria) ? '' : ', ' . implode(', ', $kolomKriteria);
    $res = mysqli_query(
        $conn,
        'SELECT id_pekerja, nama_pekerja' . $kolomSql . '
         FROM tabel_pekerja
         WHERE status = 1
         ORDER BY nama_pekerja ASC'
    );
    if (!$res) {
        return ['ok' => false, 'pesan' => 'Gagal mengambil data pekerja: ' . mysqli_error($conn), 'data' => []];
    }

    $daftar = [];
    while ($row = mysqli_fetch_assoc($res)) {
        if ($wajibLengkap) {
            foreach ($kriteria as $info) {
                if ($row[$info['kolom']] === null || $row[$info['kolom']] === '') {
                    return [
                        'ok' => false,
                        'pesan' => "Nilai {$info['nama_kriteria']} untuk {$row['nama_pekerja']} belum diisi di beranda.",
                        'data' => $daftar,
                    ];
                }
            }
        }
        $daftar[] = $row;
    }

    return ['ok' => true, 'pesan' => '', 'data' => $daftar];
}

function hitungTopsis($conn)
{
    $hasilReturn = [
        'ok' => false,
        'pesan' => '',
        'id_kriteria' => null,
        'kriteria' => [],
        'pekerja_terdaftar' => [],
        'data_hasil' => [],
    ];

    $ambilKriteria = ambilKriteriaTopsis($conn);
    if (!$ambilKriteria['ok']) {
        $hasilReturn['pesan'] = $ambilKriteria['pesan'];
        return $hasilReturn;
    }
    $kriteria = $ambilKriteria['data'];
    $hasilReturn['kriteria'] = $kriteria;
    $hasilReturn['id_kriteria'] = (int) $kriteria[0]['id_kriteria'];

    $ambilPekerja = ambilPekerjaTerdaftar($conn, $kriteria, true);
    if (!$ambilPekerja['ok']) {
        $hasilReturn['pesan'] = $ambilPekerja['pesan'];
        return $hasilReturn;
    }

    $alternatif = $ambilPekerja['data'];
    $hasilReturn['pekerja_terdaftar'] = $alternatif;
    if (empty($alternatif)) {
        $hasilReturn['pesan'] = 'Tidak ada pekerja berstatus terdaftar (status = 1) untuk dihitung.';
        return $hasilReturn;
    }

    $pembagi = [];
    foreach ($kriteria as $info) {
        $jumlahKuadrat = 0.0;
        foreach ($alternatif as $pekerja) {
            $nilai = (float) $pekerja[$info['kolom']];
            $jumlahKuadrat += $nilai * $nilai;
        }
        $pembagi[$info['kolom']] = sqrt($jumlahKuadrat);
    }

    $matriksR = [];
    $matriksY = [];
    foreach ($alternatif as $i => $pekerja) {
        foreach ($kriteria as $info) {
            $kolom = $info['kolom'];
            $nilai = (float) $pekerja[$kolom];
            $matriksR[$i][$kolom] = $pembagi[$kolom] == 0.0 ? 0.0 : $nilai / $pembagi[$kolom];
            $matriksY[$i][$kolom] = $info['bobot'] * $matriksR[$i][$kolom];
        }
    }

    $idealPositif = [];
    $idealNegatif = [];
    foreach ($kriteria as $info) {
        $kolom = $info['kolom'];
        $nilaiKolom = array_column($matriksY, $kolom);
        if ($info['jenis'] === 'benefit') {
            $idealPositif[$kolom] = max($nilaiKolom);
            $idealNegatif[$kolom] = min($nilaiKolom);
        } else {
            $idealPositif[$kolom] = min($nilaiKolom);
            $idealNegatif[$kolom] = max($nilaiKolom);
        }
    }

    $perhitungan = [];
    foreach ($alternatif as $i => $pekerja) {
        $jumlahPositif = 0.0;
        $jumlahNegatif = 0.0;
        foreach ($kriteria as $info) {
            $kolom = $info['kolom'];
            $selisihPositif = $matriksY[$i][$kolom] - $idealPositif[$kolom];
            $selisihNegatif = $matriksY[$i][$kolom] - $idealNegatif[$kolom];
            $jumlahPositif += $selisihPositif * $selisihPositif;
            $jumlahNegatif += $selisihNegatif * $selisihNegatif;
        }

        $jarakPositif = sqrt($jumlahPositif);
        $jarakNegatif = sqrt($jumlahNegatif);
        $penyebut = $jarakPositif + $jarakNegatif;
        $perhitungan[] = [
            'id_pekerja' => $pekerja['id_pekerja'],
            'nama_pekerja' => $pekerja['nama_pekerja'],
            'r' => $matriksR[$i],
            'y' => $matriksY[$i],
            'd_positif' => $jarakPositif,
            'd_negatif' => $jarakNegatif,
            'preferensi' => $penyebut == 0.0 ? 0.0 : $jarakNegatif / $penyebut,
        ];
    }

    usort($perhitungan, function ($a, $b) {
        $urutanPreferensi = $b['preferensi'] <=> $a['preferensi'];
        if ($urutanPreferensi !== 0) {
            return $urutanPreferensi;
        }

        return strcmp((string) $a['id_pekerja'], (string) $b['id_pekerja']);
    });
    foreach ($perhitungan as $i => &$item) {
        $item['ranking'] = $i + 1;
    }
    unset($item);

    $kolomHasil = ['id_nilai', 'id_kriteria', 'id_pekerja'];
    foreach ($kriteria as $info) {
        $kolomHasil[] = 'r_' . $info['kolom'];
    }
    foreach ($kriteria as $info) {
        $kolomHasil[] = 'y_' . $info['kolom'];
    }
    $kolomHasil = array_merge($kolomHasil, ['d_positif', 'd_negatif', 'preferensi', 'ranking']);
    $kolomSql = implode(', ', array_map(function ($kolom) {
        return '`' . $kolom . '`';
    }, $kolomHasil));
    $placeholder = implode(', ', array_fill(0, count($kolomHasil), '?'));
    $stmt = mysqli_prepare($conn, 'INSERT INTO tabel_nilai (' . $kolomSql . ') VALUES (' . $placeholder . ')');
    if (!$stmt) {
        $hasilReturn['pesan'] = 'Gagal menyiapkan penyimpanan hasil TOPSIS: ' . mysqli_error($conn);
        return $hasilReturn;
    }

    mysqli_begin_transaction($conn);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        mysqli_rollback($conn);
        mysqli_stmt_close($stmt);
        $hasilReturn['pesan'] = 'Gagal menghapus hasil perhitungan lama: ' . mysqli_error($conn);
        return $hasilReturn;
    }

    foreach ($perhitungan as $item) {
        $nilai = [
            'NIL-' . $item['id_pekerja'],
            $hasilReturn['id_kriteria'],
            $item['id_pekerja'],
        ];
        foreach ($kriteria as $info) {
            $nilai[] = $item['r'][$info['kolom']];
        }
        foreach ($kriteria as $info) {
            $nilai[] = $item['y'][$info['kolom']];
        }
        $nilai[] = $item['d_positif'];
        $nilai[] = $item['d_negatif'];
        $nilai[] = $item['preferensi'];
        $nilai[] = $item['ranking'];

        if (!mysqli_stmt_execute($stmt, $nilai)) {
            mysqli_rollback($conn);
            $hasilReturn['pesan'] = 'Gagal menyimpan hasil TOPSIS: ' . mysqli_stmt_error($stmt);
            mysqli_stmt_close($stmt);
            return $hasilReturn;
        }
    }

    if (!mysqli_commit($conn)) {
        mysqli_rollback($conn);
        mysqli_stmt_close($stmt);
        $hasilReturn['pesan'] = 'Gagal menyelesaikan penyimpanan hasil TOPSIS: ' . mysqli_error($conn);
        return $hasilReturn;
    }

    mysqli_stmt_close($stmt);
    $hasilReturn['ok'] = true;
    $hasilReturn['pesan'] = 'Perhitungan TOPSIS berhasil menggunakan kriteria aktif.';
    $hasilReturn['data_hasil'] = $perhitungan;
    return $hasilReturn;
}

if (basename($_SERVER['PHP_SELF']) === 'proses_topsis.php' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $hasil = hitungTopsis($conn);
    if ($hasil['ok']) {
        header('Location: detail.php?id_kriteria=' . urlencode((string) $hasil['id_kriteria']));
        exit;
    }

    echo htmlspecialchars($hasil['pesan']);
    exit;
}
?>
