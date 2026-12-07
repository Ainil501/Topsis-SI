<?php
require_once 'koneksi.php';
require_once 'proses_topsis.php';

/* ================= CREATE ================= */
if (isset($_POST['tambah'])) {
    $kode = strtoupper(trim($_POST['kode'] ?? ''));
    $namaKriteria = trim($_POST['nama_kriteria'] ?? '');
    $jenis = strtolower(trim($_POST['jenis'] ?? ''));
    $bobot = filter_var($_POST['bobot'] ?? null, FILTER_VALIDATE_INT);

    if (!preg_match('/^C[0-9]{1,4}$/', $kode)) {
        header('Location: kriteria.php?msg=' . urlencode('Kode kriteria harus berformat C1, C2, dan seterusnya.'));
        exit;
    }
    if ($namaKriteria === '' || !in_array($jenis, ['benefit', 'cost'], true) || $bobot === false || $bobot < 0) {
        header('Location: kriteria.php?msg=' . urlencode('Nama, bobot, dan jenis kriteria tidak valid.'));
        exit;
    }

    $stmt = mysqli_prepare($conn, 'SELECT id_kriteria FROM tabel_kriteria WHERE kode = ?');
    mysqli_stmt_bind_param($stmt, 's', $kode);
    mysqli_stmt_execute($stmt);
    $duplikat = mysqli_stmt_get_result($stmt);
    $sudahAda = mysqli_num_rows($duplikat) > 0;
    mysqli_stmt_close($stmt);
    if ($sudahAda) {
        header('Location: kriteria.php?msg=' . urlencode('Kode kriteria sudah digunakan.'));
        exit;
    }

    $cekKolom = kolomDatabaseAda($conn, 'tabel_pekerja', $kode);
    if (!$cekKolom['ok']) {
        die('Gagal memeriksa kolom nilai: ' . htmlspecialchars($cekKolom['pesan']));
    }
    $struktur = pastikanKolomKriteria($conn, $kode);
    if (!$struktur['ok']) {
        die(htmlspecialchars($struktur['pesan']));
    }

    if ($cekKolom['ada']) {
        if (!mysqli_query($conn, 'UPDATE tabel_pekerja SET `' . $kode . '` = NULL')) {
            die('Gagal mengosongkan nilai kriteria lama: ' . mysqli_error($conn));
        }
    }

    $stmt = mysqli_prepare($conn,
        'INSERT INTO tabel_kriteria (kode, nama_kriteria, bobot, jenis)
         VALUES (?, ?, ?, ?)');
    mysqli_stmt_bind_param($stmt, 'ssis', $kode, $namaKriteria, $bobot, $jenis);
    if (!mysqli_stmt_execute($stmt)) {
        die('Gagal menambahkan kriteria: ' . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . mysqli_error($conn));
    }
    header('Location: kriteria.php?msg=' . urlencode('Data berhasil ditambahkan'));
    exit;
}

/* ================= UPDATE ================= */
if (isset($_POST['edit'])) {
    $namaKriteria = trim($_POST['nama_kriteria'] ?? '');
    $jenis = strtolower(trim($_POST['jenis'] ?? ''));
    $bobot = filter_var($_POST['bobot'] ?? null, FILTER_VALIDATE_INT);
    $idKriteria = filter_var($_POST['id_kriteria'] ?? null, FILTER_VALIDATE_INT);
    if ($namaKriteria === '' || !in_array($jenis, ['benefit', 'cost'], true) || $bobot === false || $bobot < 0 || $idKriteria === false) {
        header('Location: kriteria.php?msg=' . urlencode('Nama, bobot, dan jenis kriteria tidak valid.'));
        exit;
    }

    $stmt = mysqli_prepare($conn,
        'UPDATE tabel_kriteria
         SET nama_kriteria=?, bobot=?, jenis=?
         WHERE id_kriteria=?');
    mysqli_stmt_bind_param($stmt, 'sisi', $namaKriteria, $bobot, $jenis, $idKriteria);
    if (!mysqli_stmt_execute($stmt)) {
        die('Gagal mengubah kriteria: ' . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . mysqli_error($conn));
    }
    header('Location: kriteria.php?msg=' . urlencode('Data berhasil diubah'));
    exit;
}

/* ================= DELETE ================= */
if (isset($_POST['hapus'])) {
    $id = filter_var($_POST['hapus'], FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        header('Location: kriteria.php?msg=' . urlencode('Kriteria tidak valid.'));
        exit;
    }

    $stmt = mysqli_prepare($conn, 'SELECT kode FROM tabel_kriteria WHERE id_kriteria=?');
    if (!$stmt) {
        die('Gagal mencari kriteria: ' . htmlspecialchars(mysqli_error($conn)));
    }
    mysqli_stmt_bind_param($stmt, 'i', $id);
    if (!mysqli_stmt_execute($stmt)) {
        die('Gagal mencari kriteria: ' . htmlspecialchars(mysqli_stmt_error($stmt)));
    }
    $kriteria = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$kriteria) {
        header('Location: kriteria.php?msg=' . urlencode('Kriteria tidak ditemukan.'));
        exit;
    }

    $kode = strtoupper(trim($kriteria['kode']));
    if (!preg_match('/^C[0-9]{1,4}$/', $kode)) {
        die('Kode kriteria pada database tidak valid.');
    }
    if (!mysqli_query($conn, 'DELETE FROM tabel_nilai')) {
        die('Gagal menghapus hasil TOPSIS lama: ' . htmlspecialchars(mysqli_error($conn)));
    }

    foreach ([
        ['tabel_pekerja', $kode],
        ['tabel_nilai', 'r_' . $kode],
        ['tabel_nilai', 'y_' . $kode],
    ] as $kolom) {
        list($tabel, $namaKolom) = $kolom;
        $cekKolom = kolomDatabaseAda($conn, $tabel, $namaKolom);
        if (!$cekKolom['ok']) {
            die('Gagal memeriksa kolom kriteria: ' . htmlspecialchars($cekKolom['pesan']));
        }
        if ($cekKolom['ada'] && !mysqli_query($conn, 'ALTER TABLE `' . $tabel . '` DROP COLUMN `' . $namaKolom . '`')) {
            die('Gagal menghapus kolom ' . htmlspecialchars($namaKolom) . ': ' . htmlspecialchars(mysqli_error($conn)));
        }
    }

    $stmt = mysqli_prepare($conn, 'DELETE FROM tabel_kriteria WHERE id_kriteria=?');
    if (!$stmt) {
        die('Gagal menyiapkan penghapusan kriteria: ' . htmlspecialchars(mysqli_error($conn)));
    }
    mysqli_stmt_bind_param($stmt, 'i', $id);
    if (!mysqli_stmt_execute($stmt)) {
        $pesan = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        die('Gagal menghapus kriteria: ' . htmlspecialchars($pesan));
    }
    mysqli_stmt_close($stmt);
    header('Location: kriteria.php?msg=' . urlencode('Data berhasil dihapus'));
    exit;
}

/* ================= DATA UNTUK TAMPILAN ================= */
$result = mysqli_query($conn, 'SELECT * FROM tabel_kriteria ORDER BY kode ASC');
$rows = [];
while ($r = mysqli_fetch_assoc($result)) {
    $rows[] = $r;
}

// Mode edit: isi form dengan data kriteria yang dipilih
$edit = null;
if (isset($_GET['edit'])) {
    $stmt = mysqli_prepare($conn, 'SELECT * FROM tabel_kriteria WHERE id_kriteria=?');
    mysqli_stmt_bind_param($stmt, 'i', $_GET['edit']);
    mysqli_stmt_execute($stmt);
    $edit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kriteria</title>
    <style>
        table { width: 100%; border-collapse: collapse; min-width: 700px; }
        th, td { border: 1px solid #ddd; padding: 11px 12px; text-align: center; font-size: 14px; }
        th { background-color: #e9ecef; font-weight: bold; }
        .form-box { background:#f8f9fa; border:1px solid #ddd; padding:14px; margin:12px 0; max-width:900px; }
        .form-box input[type=text], .form-box input[type=number], .form-box select { padding:6px; margin:4px 6px 4px 0; width:130px; }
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
    <h2>Tabel Kriteria</h2>

    <?php if (isset($_GET['msg'])): ?>
        <div class="pesan"><?= htmlspecialchars($_GET['msg']) ?></div>
    <?php endif; ?>

    <!-- FORM TAMBAH / EDIT -->
    <div class="form-box">
        <strong><?= $edit ? 'Edit Kriteria' : 'Tambah Kriteria' ?></strong><br>
        <form method="post">
            <?php if ($edit): ?>
                <input type="hidden" name="id_kriteria" value="<?= htmlspecialchars($edit['id_kriteria']) ?>">
                <input type="text" name="kode" value="<?= htmlspecialchars($edit['kode']) ?>" <?php if ($edit): ?>disabled<?php endif; ?>>
            <?php else: ?>
                <input type="text" name="kode" placeholder="Kode (contoh: C6)" pattern="C[0-9]{1,4}" required>
            <?php endif; ?>
            <input type="text" name="nama_kriteria" placeholder="Nama Kriteria" maxlength="25" required
                value="<?= $edit ? htmlspecialchars($edit['nama_kriteria']) : '' ?>">
            <input type="number" name="bobot" placeholder="Bobot" required value="<?= $edit['bobot'] ?? '' ?>">
            <select name="jenis" required>
                <option value="benefit" <?= $edit && strtolower($edit['jenis']) === 'benefit' ? 'selected' : '' ?>>Benefit</option>
                <option value="cost" <?= $edit && strtolower($edit['jenis']) === 'cost' ? 'selected' : '' ?>>Cost</option>
            </select>
            <button class="btn btn-primary" type="submit" name="<?= $edit ? 'edit' : 'tambah' ?>">
                <?= $edit ? 'Simpan Perubahan' : 'Tambah' ?>
            </button>
            <?php if ($edit): ?>
                <a class="btn" href="kriteria.php">Batal</a>
            <?php endif; ?>
        </form>
        <small>Kode digunakan sebagai kolom nilai dan tidak dapat diubah setelah kriteria dibuat.</small>
    </div>


    <div class="scroll">
    <table>
        <tr>
            <th>No</th>
            <th>Kode</th>
            <th>Nama Kriteria</th>
            <th>Bobot</th>
            <th>Jenis</th>
            <th>Aksi</th>
        </tr>
        <?php $no = 1;
        foreach ($rows as $r): ?>
        <tr>
            <td><?= $no++ ?></td>
            <td><?= htmlspecialchars($r['kode']) ?></td>
            <td><?= htmlspecialchars($r['nama_kriteria']) ?></td>
            <td><?= $r['bobot'] ?></td>
            <td><?= $r['jenis'] ?></td>
            <td>
                <a class="btn" href="kriteria.php?edit=<?= urlencode($r['id_kriteria']) ?>">Edit</a>
                <form method="post" style="display:inline" onsubmit="return confirm('Hapus kriteria ini?')">
                    <button class="btn btn-danger" type="submit" name="hapus"
                            value="<?= htmlspecialchars($r['id_kriteria']) ?>">Hapus</button>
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