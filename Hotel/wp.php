<?php
session_start(); // aktifkan session

// cek apakah user sudah login
if (!isset($_SESSION['user_id'])) {
    // kalau belum login, kembalikan ke halaman login
    header('Location: login.php');
    exit();
}
require 'config.php';

// === Koneksi Database ===
$conn = new mysqli('localhost', 'root', '', 'decision');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ========================================================
// 0. FORM INPUT BOBOT (SKALA 1-5)
// ========================================================
$criteria = ['harga','fasilitas','jarak','rating','pelayanan'];
$userWeights = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bobot_wp'])) {
    // Ambil input 1–5 dan normalisasi agar total = 1
    $raw = array_map('intval', $_POST['bobot_wp']);
    $total = array_sum($raw) ?: 1;
    foreach ($criteria as $c) {
        $userWeights[$c] = $raw[$c] / $total;
    }
}

// ========================================================
// 1. AMBIL DATA HOTEL UNTUK PROSES WP
// ========================================================
$sql = "SELECT * FROM hotels ORDER BY id ASC";
$resHotels = $conn->query($sql);

$hotelsWP = [];
if ($resHotels && $resHotels->num_rows > 0) {
    while ($row = $resHotels->fetch_assoc()) {
        $hotelsWP[] = $row;
    }
}

// ========================================================
// 2. METODE WP (WEIGHTED PRODUCT)
// ========================================================
// Gunakan bobot dari user jika ada, kalau tidak, gunakan default
$weightsWP = !empty($userWeights) ? $userWeights : [
    'harga'     => 0.25,
    'fasilitas' => 0.20,
    'jarak'     => 0.15,
    'rating'    => 0.30,
    'pelayanan' => 0.10
];

// Tentukan tipe kriteria: 'cost' (nilai lebih rendah lebih baik) atau 'benefit' (nilai lebih tinggi lebih baik)
$criteriaTypes = [
    'harga'     => 'cost',
    'fasilitas' => 'benefit',
    'jarak'     => 'cost',
    'rating'    => 'benefit',
    'pelayanan' => 'benefit'
];

if (!empty($hotelsWP)) {
    // Langkah 1: Hitung Vektor S untuk setiap alternatif
    $total_s_score = 0;
    foreach ($hotelsWP as &$hotel) {
        $s_score = 1;
        foreach ($criteria as $c) {
            $value = $hotel[$c];
            $weight = $weightsWP[$c];
            // Jika kriteria adalah 'cost', bobotnya menjadi negatif
            $exponent = ($criteriaTypes[$c] === 'cost') ? -$weight : $weight;
            $s_score *= pow($value, $exponent);
        }
        $hotel['s_score'] = $s_score;
        $total_s_score += $s_score;
    }
    unset($hotel); // Hapus referensi terakhir

    // Langkah 2: Hitung Vektor V (nilai akhir) untuk setiap alternatif
    if ($total_s_score > 0) {
        foreach ($hotelsWP as &$hotel) {
            $hotel['score'] = $hotel['s_score'] / $total_s_score;
        }
        unset($hotel);
    }

    // Langkah 3: Urutkan hotel berdasarkan skor akhir (Vektor V) dari tertinggi ke terendah
    usort($hotelsWP, fn($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Sistem Rekomendasi Hotel Jakarta Barat - WP</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="style.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<!-- ===== Hero Section (FITUR AWAL) ===== -->
<section class="hero-section text-white text-center py-5" id="home" style="background:--primary: #8B4513; --secondary: #D2691E;">
  <div class="container">
    <h3 class="fw-bold mb-4">Weighted Product (WP)​</h3>
  </div>
</section>

<section class="container my-5" >
    <h2 class="section-title text-center">Atur Prioritas Kriteria Anda</h2>
    <p class="text-center text-muted">Masukkan angka 1 (Tidak Penting) – 5 (Sangat Penting)</p>
    <form method="post" class="row g-3 justify-content-center">
        <?php foreach ($criteria as $c): ?>
            <div class="col-md-2">
                <label class="form-label"><?= ucfirst($c) ?></label>
                <input type="number" class="form-control text-center"
                       name="bobot_wp[<?= $c ?>]"
                       value="<?= isset($_POST['bobot_wp'][$c]) ? (int)$_POST['bobot_wp'][$c] : 3 ?>"
                       min="1" max="5" required>
            </div>
        <?php endforeach; ?>
            <div class="col-12 text-center">
            <button type="submit" 
                class="btn"  
                style="background-color:#8B4513; color:#ffffff; border-color:#D2691E;">
                Hitung WP
            </button>    
            </div>
    </form>
</section>

<section class="container my-5">
    <h2 class="section-title text-center">Detail Perhitungan Vektor S (Weighted Product)</h2>
    <p class="text-center text-muted mb-4">Setiap nilai kriteria ($x$) dipangkatkan dengan bobotnya ($w$*), di mana bobot negatif digunakan untuk kriteria **Cost** (Harga dan Jarak).</p>

    <div class="table-responsive mb-4">
        <table class="table table-striped table-bordered text-center align-middle">
            <thead class="table-dark">
                <tr>
                    <th rowspan="2" class="align-middle">Alternatif (Hotel)</th>
                    <?php foreach ($criteria as $c): ?>
                        <th colspan="2"><?= ucfirst($c) ?></th>
                    <?php endforeach; ?>
                    <th rowspan="2" class="align-middle">Vektor S (Π)</th>
                </tr>
                <tr>
                    <?php foreach ($criteria as $c): ?>
                        <th>Nilai ($x$)</th>
                        <th>Eksponen ($w$*)</th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($hotelsWP as $hotel): ?>
                <tr>
                    <td class="text-start"><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
                    <?php
                    $s_product = 1;
                    foreach ($criteria as $c) {
                        $value = $hotel[$c];
                        $weight = $weightsWP[$c];
                        $is_cost = ($criteriaTypes[$c] === 'cost');
                        $exponent = $is_cost ? -$weight : $weight;
                        $s_product *= pow($value, $exponent);

                        // Tampilkan Nilai Kriteria Asli
                        echo '<td>' . number_format($value, 1) . '</td>';
                        // Tampilkan Eksponen yang digunakan
                        echo '<td>' . number_format($exponent, 4) . '</td>';
                    }
                    ?>
                    <td class="fw-bold"><?= number_format($hotel['s_score'] ?? 0, 6) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <td colspan="11" class="text-center">
                        <?php
                        // Tampilkan Bobot Kriteria
                        echo '<strong>Bobot Kriteria Awal (w):</strong> ';
                        foreach ($weightsWP as $c => $w) {
                            echo ucfirst($c) . ' = ' . number_format($w, 4) . ' | ';
                        }
                        echo 'Total Vektor S (ΣS) = ' . number_format($total_s_score, 6);
                        ?>
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<section class="container my-5">
    <h2 class="section-title text-center">Hasil Rekomendasi Weighted Product (WP)</h2>
    <p class="text-center text-muted mb-4">Ranking hotel terbaik berdasarkan preferensi kriteria Anda</p>
    <div class="table-responsive mb-4">
        <table class="table table-striped table-bordered text-center">
            <thead class="table-info">
                <tr>
                    <th>Ranking</th>
                    <th>Nama Hotel</th>
                    <th>Nilai Vektor S</th>
                    <th>Nilai Akhir (Vektor V)</th>
                </tr>
            </thead>
            <tbody>
            <?php $rank = 1; foreach ($hotelsWP as $hotel): ?>
                <tr>
                    <td><span class="badge bg-primary fs-6"><?= $rank ?></span></td>
                    <td><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
                    <td><?= number_format($hotel['s_score'] ?? 0, 6) ?></td>
                    <td class="fw-bold"><?= number_format($hotel['score'] ?? 0, 6) ?></td>
                </tr>
            <?php $rank++; endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="container my-5">
    <h2 class="section-title text-center"><i class="fas fa-medal me-2"></i> Peringkat Teratas Hotel</h2>
    <p class="text-center text-muted mb-4">Visualisasi peringkat hotel berdasarkan hasil metode Weighted Product</p>
    <div class="row g-4">
        <?php foreach (array_slice($hotelsWP, 0, 3) as $index => $hotel): // Tampilkan 3 teratas
            if ($index === 0) {
                $rankClass = 'bg-warning text-dark';
                $icon = '<i class="fas fa-trophy"></i>';
            } elseif ($index === 1) {
                $rankClass = 'bg-secondary text-white';
                $icon = '<i class="fas fa-medal"></i>';
            } else {
                $rankClass = 'bg-danger text-white'; // Menggunakan warna perunggu/merah untuk peringkat 3
                $icon = '<i class="fas fa-award"></i>';
            }
        ?>
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-2 <?= $index === 0 ? 'border-warning' : ($index === 1 ? 'border-secondary' : 'border-danger') ?>">
                <div class="position-relative">
                    <img src="<?= htmlspecialchars($hotel['image']) ?>"
                         class="card-img-top"
                         alt="<?= htmlspecialchars($hotel['name']) ?>"
                         style="height:220px; object-fit:cover;">
                    <span class="position-absolute top-0 start-0 m-2 px-3 py-1 rounded-pill fw-bold <?= $rankClass ?>">
                        <?= $icon ?> Rank <?= $index + 1 ?>
                    </span>
                </div>
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title"><?= htmlspecialchars($hotel['name']) ?></h5>
                    <p class="card-text text-muted mb-2"><?= htmlspecialchars($hotel['area'] ?? 'Jakarta Barat') ?></p>
                    <p class="mb-1"><strong>Nilai WP:</strong> <span class="fw-bold text-primary"><?= number_format($hotel['score'], 5) ?></span></p>
                    <hr class="my-2">
                    <div class="mt-auto">
                        <p class="mb-1"><i class="fas fa-star text-warning"></i> <strong>Rating:</strong> <?= number_format($hotel['rating'], 1) ?></p>
                        <p class="mb-1"><i class="fas fa-money-bill-wave text-success"></i> <strong>Harga:</strong> Rp <?= htmlspecialchars($hotel['harga']) ?>rb/malam</p>
                        <p class="mb-1"><i class="fas fa-road text-info"></i> <strong>Jarak:</strong> <?= htmlspecialchars($hotel['jarak']) ?> km</p>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>