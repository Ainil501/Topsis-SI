<?php
require_once 'koneksi.php';
require_once 'proses_topsis.php';

$kuotaInput = $_GET['kuota'] ?? '';
if (is_string($kuotaInput) && ctype_digit($kuotaInput) && (int) $kuotaInput > 0) {
    $_SESSION['kuota_pekerja'] = (int) $kuotaInput;
}
$kuota = $_SESSION['kuota_pekerja'] ?? null;
$hasilKriteria = ambilKriteriaTopsis($conn);
$kriteria = $hasilKriteria['ok'] ? $hasilKriteria['data'] : [];

function ambilNilaiKriteriaForm($kriteria)
{
    $nilai = [];
    foreach ($kriteria as $info) {
        $raw = $_POST['nilai'][$info['kode']] ?? '';
        $angka = filter_var($raw, FILTER_VALIDATE_INT);
        if ($angka === false || $raw === '') {
            return false;
        }
        $nilai[$info['kode']] = (int) $angka;
    }

    return $nilai;
}

function kolomNilaiKriteriaSql($kriteria)
{
    return array_map(function ($info) {
        return '`' . $info['kolom'] . '`';
    }, $kriteria);
}

$pesan = '';

/* ================= CREATE ================= */
if (isset($_POST['tambah'])) {
    $id = 'P' . strtoupper(substr(uniqid(), -8));  // ID unik
    $nilai = ambilNilaiKriteriaForm($kriteria);
    if ($nilai === false) {
        header('Location: index.php?msg=' . urlencode('Isi nilai angka untuk semua kriteria aktif.'));
        exit;
    }

    $kolom = array_merge(['`id_pekerja`', '`nama_pekerja`'], kolomNilaiKriteriaSql($kriteria));
    $params = array_merge([$id, $_POST['nama']], array_values($nilai));
    $sql = 'INSERT INTO tabel_pekerja (' . implode(', ', $kolom) . ')
            VALUES (' . implode(', ', array_fill(0, count($kolom), '?')) . ')';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt || !mysqli_stmt_execute($stmt, $params)) {
        $pesanGagal = $stmt ? mysqli_stmt_error($stmt) : mysqli_error($conn);
        die('Gagal menambahkan pekerja: ' . htmlspecialchars($pesanGagal));
    }
    mysqli_stmt_close($stmt);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . mysqli_error($conn));
    }
    header('Location: index.php?msg=' . urlencode('Data berhasil ditambahkan'));
    exit;
}

/* ================= UPDATE ================= */
if (isset($_POST['edit'])) {
    $nilai = ambilNilaiKriteriaForm($kriteria);
    if ($nilai === false) {
        header('Location: index.php?msg=' . urlencode('Isi nilai angka untuk semua kriteria aktif.'));
        exit;
    }

    $setKriteria = array_map(function ($kolom) {
        return $kolom . ' = ?';
    }, kolomNilaiKriteriaSql($kriteria));
    $set = array_merge(['`nama_pekerja` = ?'], $setKriteria);
    $params = array_merge([$_POST['nama']], array_values($nilai), [$_POST['id']]);
    $sql = 'UPDATE tabel_pekerja SET ' . implode(', ', $set) . ' WHERE id_pekerja = ?';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt || !mysqli_stmt_execute($stmt, $params)) {
        $pesanGagal = $stmt ? mysqli_stmt_error($stmt) : mysqli_error($conn);
        die('Gagal mengubah pekerja: ' . htmlspecialchars($pesanGagal));
    }
    mysqli_stmt_close($stmt);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . mysqli_error($conn));
    }
    header('Location: index.php?msg=' . urlencode('Data berhasil diubah'));
    exit;
}

/* ================= DELETE ================= */
if (isset($_POST['hapus'])) {
    $stmt = mysqli_prepare($conn, 'DELETE FROM tabel_pekerja WHERE id_pekerja=?');
    mysqli_stmt_bind_param($stmt, 's', $_POST['hapus']);
    mysqli_stmt_execute($stmt);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . mysqli_error($conn));
    }
    header('Location: index.php?msg=' . urlencode('Data berhasil dihapus'));
    exit;
}

/* ================= TOGGLE STATUS (1 pekerja) ================= */
if (isset($_POST['status'])) {
    $aksi = isset($_POST['aksi']) ? 1 : 0;
    $stmt = mysqli_prepare($conn, 'UPDATE tabel_pekerja SET status = ? WHERE id_pekerja = ?');
    mysqli_stmt_bind_param($stmt, 'is', $aksi, $_POST['status']);
    mysqli_stmt_execute($stmt);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . mysqli_error($conn));
    }
    header('Location: index.php');
    exit;
}

/* ================= SELECT ALL / BATAL SEMUA ================= */
if (isset($_POST['semua'])) {
    $val = $_POST['semua'] === '1' ? 1 : 0;
    $stmt = mysqli_prepare($conn, 'UPDATE tabel_pekerja SET status = ?');
    mysqli_stmt_bind_param($stmt, 'i', $val);
    mysqli_stmt_execute($stmt);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . mysqli_error($conn));
    }
    header('Location: index.php');
    exit;
}

/* ================= TAMBAH OTOMATIS DARI JSON ================= */
if (isset($_POST['import'])) {
    $file = __DIR__ . '/data_pekerja.json';
    if (!file_exists($file)) {
        header('Location: index.php?msg=' . urlencode('File data_pekerja.json tidak ditemukan'));
        exit;
    }
    $data = json_decode(file_get_contents($file), true);
    if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
        header('Location: index.php?msg=' . urlencode('Format data_pekerja.json tidak valid.'));
        exit;
    }

    $dataImport = [];
    $urutanKolomJson = null;
    $nomorBaris = 0;
    foreach ($data as $d) {
        $nomorBaris++;
        if (!is_array($d) || !isset($d['id_pekerja'], $d['nama_pekerja'])) {
            header('Location: index.php?msg=' . urlencode('Data pekerja pada urutan ' . $nomorBaris . ' tidak memiliki ID atau nama.'));
            exit;
        }

        $kolomJson = [];
        $nilai = [];
        foreach ($d as $kolom => $nilaiKolom) {
            if ($kolom === 'id_pekerja' || $kolom === 'nama_pekerja') {
                continue;
            }
            $kolomJson[] = $kolom;
            if ($nilaiKolom !== null && filter_var($nilaiKolom, FILTER_VALIDATE_INT) === false) {
                header('Location: index.php?msg=' . urlencode('Nilai kriteria pada urutan ' . $nomorBaris . ' harus berupa bilangan bulat.'));
                exit;
            }
            $nilai[] = $nilaiKolom === null ? null : (int) $nilaiKolom;
        }

        if (count($nilai) !== count($kriteria)) {
            header('Location: index.php?msg=' . urlencode('Jumlah nilai pada data_pekerja.json harus sama dengan jumlah kriteria aktif.'));
            exit;
        }
        if ($urutanKolomJson !== null && $kolomJson !== $urutanKolomJson) {
            header('Location: index.php?msg=' . urlencode('Urutan kolom nilai harus sama pada setiap data pekerja di JSON.'));
            exit;
        }
        $urutanKolomJson = $kolomJson;
        $dataImport[] = [
            'id_pekerja' => $d['id_pekerja'],
            'nama_pekerja' => $d['nama_pekerja'],
            'nilai' => $nilai,
        ];
    }

    // Ambil semua ID yang sudah ada (1 query, lebih cepat daripada cek satu-satu)
    $ada = [];
    $q = mysqli_query($conn, 'SELECT id_pekerja FROM tabel_pekerja');
    while ($row = mysqli_fetch_assoc($q)) {
        $ada[$row['id_pekerja']] = true;
    }

    $kolom = array_merge(['`id_pekerja`', '`nama_pekerja`'], kolomNilaiKriteriaSql($kriteria));
    $sql = 'INSERT INTO tabel_pekerja (' . implode(', ', $kolom) . ')
            VALUES (' . implode(', ', array_fill(0, count($kolom), '?')) . ')';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        die('Gagal menyiapkan import pekerja: ' . mysqli_error($conn));
    }

    $setKriteria = array_map(function ($kolom) {
        return $kolom . ' = COALESCE(' . $kolom . ', ?)';
    }, kolomNilaiKriteriaSql($kriteria));
    $sqlUpdate = 'UPDATE tabel_pekerja SET ' . implode(', ', $setKriteria) . ' WHERE id_pekerja = ?';
    $stmtUpdate = mysqli_prepare($conn, $sqlUpdate);
    if (!$stmtUpdate) {
        die('Gagal menyiapkan pembaruan data impor: ' . mysqli_error($conn));
    }

    $masuk = 0;
    $diperbarui = 0;
    $skip = 0;
    mysqli_begin_transaction($conn);
    foreach ($dataImport as $d) {
        $params = [$d['id_pekerja'], $d['nama_pekerja']];
        $nilai = $d['nilai'];

        if (isset($ada[$d['id_pekerja']])) {
            $berhasil = mysqli_stmt_execute($stmtUpdate, array_merge($nilai, [$d['id_pekerja']]));
            if (!$berhasil) {
                mysqli_rollback($conn);
                die('Gagal memperbarui pekerja yang sudah ada: ' . mysqli_stmt_error($stmtUpdate));
            }
            if (mysqli_stmt_affected_rows($stmtUpdate) > 0) {
                $diperbarui++;
            } else {
                $skip++;
            }
            continue;
        }

        $params = array_merge($params, $nilai);
        if (!mysqli_stmt_execute($stmt, $params)) {
            mysqli_rollback($conn);
            die('Gagal mengimpor pekerja: ' . mysqli_stmt_error($stmt));
        }
        $masuk++;
    }
    mysqli_commit($conn);
    mysqli_stmt_close($stmt);
    mysqli_stmt_close($stmtUpdate);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . mysqli_error($conn));
    }

    header('Location: index.php?msg=' . urlencode("Import selesai: $masuk ditambahkan, $diperbarui diperbarui, $skip dilewati (data sudah terisi)"));
    exit;
}

/* ================= DATA UNTUK TAMPILAN ================= */
$result = mysqli_query($conn, 'SELECT * FROM tabel_pekerja ORDER BY nama_pekerja');
$total = 0;
$terdaftar = 0;
$rows = [];
while ($r = mysqli_fetch_assoc($result)) {
    $rows[] = $r;
    $total++;
    if ($r['status'])
        $terdaftar++;
}
$semuaTerdaftar = ($total > 0 && $terdaftar == $total);

// Mode edit: isi form dengan data pekerja yang dipilih
$edit = null;
if (isset($_GET['edit'])) {
    $stmt = mysqli_prepare($conn, 'SELECT * FROM tabel_pekerja WHERE id_pekerja=?');
    mysqli_stmt_bind_param($stmt, 's', $_GET['edit']);
    mysqli_stmt_execute($stmt);
    $edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home</title>
    <style>
        table { width: 100%; border-collapse: collapse; min-width: 700px; }
        th, td { border: 1px solid #ddd; padding: 11px 12px; text-align: center; font-size: 14px; }
        th { background-color: #e9ecef; font-weight: bold; }
        .form-box { background:#f8f9fa; border:1px solid #ddd; padding:14px; margin:12px 0; max-width:900px; }
        .form-box input[type=text], .form-box input[type=number] { padding:6px; margin:4px 6px 4px 0; width:130px; }
        .form-box input[name=nama] { width:200px; }
        .btn { padding:6px 12px; border:1px solid #888; background:#fff; cursor:pointer; text-decoration:none; color:#000; font-size:13px; }
        .btn-danger { background:#dc3545; color:#fff; border-color:#dc3545; }
        .btn-primary { background:#0d6efd; color:#fff; border-color:#0d6efd; }
        .pesan { background:#d1e7dd; padding:10px; margin:10px 0; max-width:900px; }
        .toolbar { display:flex; gap:8px; flex-wrap:wrap; margin:10px 0; }
        .toolbar form { margin:0; }
        .scroll { overflow-x:auto; padding-right:16px; }
    </style>
</head>
<body>
<?php include 'header.php'; ?>

<div style="padding-left:16px">
    <h2>Tabel Pekerja</h2>

    <?php if (isset($_GET['msg'])): ?>
        <div class="pesan"><?= htmlspecialchars($_GET['msg']) ?></div>
    <?php endif; ?>

    <!-- FORM TAMBAH / EDIT -->
    <div class="form-box">
        <strong><?= $edit ? 'Edit Pekerja' : 'Tambah Pekerja' ?></strong><br>
        <form method="post">
            <?php if ($edit): ?>
                <input type="hidden" name="id" value="<?= htmlspecialchars($edit['id_pekerja']) ?>">
            <?php endif; ?>
            <input type="text"   name="nama"       placeholder="Nama"       required value="<?= $edit ? htmlspecialchars($edit['nama_pekerja']) : '' ?>">
            <?php foreach ($kriteria as $info): ?>
                <input type="number" name="nilai[<?= htmlspecialchars($info['kode']) ?>]"
                    placeholder="<?= htmlspecialchars($info['nama_kriteria']) ?>" required
                    value="<?= $edit ? htmlspecialchars((string) ($edit[$info['kolom']] ?? '')) : '' ?>">
            <?php endforeach; ?>
            <button class="btn btn-primary" type="submit" name="<?= $edit ? 'edit' : 'tambah' ?>">
                <?= $edit ? 'Simpan Perubahan' : 'Tambah' ?>
            </button>
            <?php if ($edit): ?>
                <a class="btn" href="index.php">Batal</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- TOOLBAR -->
    <div class="toolbar">
        <form method="post" onsubmit="return confirm('Import semua data dari data_pekerja.json? Data yang sudah ada akan dilewati.')">
            <button class="btn" type="submit" name="import" value="1">Tambah Otomatis (dari JSON)</button>
        </form>
        <span style="align-self:center">Terdaftar: <?= $terdaftar ?> / <?= $total ?></span>
        <span style="align-self:center">Kuota pekerja: <?= $kuota !== null ? (int) $kuota : 'Belum ditetapkan' ?></span>
        <form method="get" style="margin-left:auto">
            <input type="number" name="kuota" min="1" step="1" placeholder="Kuota pekerja" required
                value="<?= $kuota !== null ? (int) $kuota : '' ?>">
            <button class="btn-primary" type="submit" name="hitung" value="1">Tetapkan</button>
        </form>
    </div>

    <div class="scroll">
    <table>
        <tr>
            <th>No</th>
            <th>Nama</th>
            <?php foreach ($kriteria as $info): ?>
                <th><?= htmlspecialchars($info['nama_kriteria']) ?></th>
            <?php endforeach; ?>
            <th>
                Status daftar<br>
                <!-- CHECKBOX SELECT ALL -->
                <form method="post" style="margin:0">
                    <input type="hidden" name="semua" value="<?= $semuaTerdaftar ? 0 : 1 ?>">
                    <input type="checkbox" title="Daftarkan / batalkan semua"
                           onchange="this.form.submit()" <?= $semuaTerdaftar ? 'checked' : '' ?>>
                </form>
            </th>
            <th>Aksi</th>
        </tr>
        <?php $no = 1;
        foreach ($rows as $r): ?>
        <tr>
            <td><?= $no++ ?></td>
            <td><?= htmlspecialchars($r['nama_pekerja']) ?></td>
            <?php foreach ($kriteria as $info): ?>
                <td><?= htmlspecialchars((string) ($r[$info['kolom']] ?? '')) ?></td>
            <?php endforeach; ?>
            <td>
                <form method="post">
                    <input type="hidden" name="status" value="<?= htmlspecialchars($r['id_pekerja']) ?>">
                    <input type="checkbox" name="aksi" onchange="this.form.submit()"
                        <?= $r['status'] ? 'checked' : '' ?>>
                </form>
            </td>
            <td>
                <a class="btn" href="index.php?edit=<?= urlencode($r['id_pekerja']) ?>">Edit</a>
                <form method="post" style="display:inline" onsubmit="return confirm('Hapus pekerja ini?')">
                    <button class="btn btn-danger" type="submit" name="hapus"
                            value="<?= htmlspecialchars($r['id_pekerja']) ?>">Hapus</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
    </div>
</div>

<script>
// Simpan posisi scroll sebelum checkbox mengirim form
document.addEventListener('change', function (e) {
    if (e.target.type === 'checkbox') {
        sessionStorage.setItem('scrollY', window.scrollY);
    }
}, true);

// Kembalikan posisi scroll setelah halaman dimuat ulang
window.addEventListener('load', function () {
    var y = sessionStorage.getItem('scrollY');
    if (y !== null) {
        window.scrollTo(0, parseInt(y, 10));
        sessionStorage.removeItem('scrollY');
    }
});
</script>
</body>
</html>
