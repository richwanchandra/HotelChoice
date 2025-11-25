<?php
session_start(); // aktifkan session

// cek apakah user sudah login
if (!isset($_SESSION['user_id'])) {
    // kalau belum login, kembalikan ke halaman login
    header('Location: login.php');
    exit();
}

// === Koneksi Database ===
// Pastikan koneksi dan database 'decision' sudah benar
$conn = new mysqli('localhost', 'root', '', 'decision');
if ($conn->connect_error) {
    // Menggunakan data dummy jika koneksi gagal (hanya untuk memastikan script berjalan tanpa DB)
    $is_db_connected = false;
    $hotelsWP = [
        ['id' => 1, 'name' => 'Hotel A', 'address' => 'Jakarta Barat 1', 'description' => 'Dekat pusat belanja.', 'image' => 'https://via.placeholder.com/400x220?text=Hotel+A', 'harga' => 600, 'fasilitas' => 9, 'jarak' => 2.5, 'rating' => 4.5, 'pelayanan' => 8.0, 'area' => 'Slipi'],
        ['id' => 2, 'name' => 'Hotel B', 'address' => 'Jakarta Barat 2', 'description' => 'Fasilitas mewah, harga terjangkau.', 'image' => 'https://via.placeholder.com/400x220?text=Hotel+B', 'harga' => 450, 'fasilitas' => 7, 'jarak' => 5.0, 'rating' => 4.8, 'pelayanan' => 9.5, 'area' => 'Grogol'],
        ['id' => 3, 'name' => 'Hotel C', 'address' => 'Jakarta Barat 3', 'description' => 'Paling dekat dengan stasiun.', 'image' => 'https://via.placeholder.com/400x220?text=Hotel+C', 'harga' => 800, 'fasilitas' => 8, 'jarak' => 1.2, 'rating' => 4.2, 'pelayanan' => 7.5, 'area' => 'Kota Tua'],
        ['id' => 4, 'name' => 'Hotel D', 'address' => 'Jakarta Barat 4', 'description' => 'Rating tertinggi.', 'image' => 'https://via.placeholder.com/400x220?text=Hotel+D', 'harga' => 550, 'fasilitas' => 6, 'jarak' => 3.0, 'rating' => 4.9, 'pelayanan' => 8.5, 'area' => 'Kebon Jeruk'],
        ['id' => 5, 'name' => 'Hotel E', 'address' => 'Jakarta Barat 5', 'description' => 'Pelayanan ramah.', 'image' => 'https://via.placeholder.com/400x220?text=Hotel+E', 'harga' => 700, 'fasilitas' => 9, 'jarak' => 4.5, 'rating' => 4.6, 'pelayanan' => 9.0, 'area' => 'Meruya'],
    ];
} else {
    $is_db_connected = true;
    $hotelsWP = [];
}


// Kriteria yang digunakan
$criteria = ['harga','fasilitas','jarak','rating','pelayanan'];

// Tentukan tipe kriteria: 'cost' (nilai lebih rendah lebih baik) atau 'benefit' (nilai lebih tinggi lebih baik)
$criteriaTypes = [
    'harga'     => 'cost',
    'fasilitas' => 'benefit',
    'jarak'     => 'cost',
    'rating'    => 'benefit',
    'pelayanan' => 'benefit'
];

// Skala Saaty (nilai perbandingan)
$saatyScale = [
    1 => 'Sama penting', 
    2 => 'Agak lebih penting', 
    3 => 'Cukup lebih penting', 
    4 => 'Lebih penting', 
    5 => 'Sangat lebih penting'
];

$pairwiseInput = []; // Input perbandingan berpasangan dari user
$weightsAHP = [];    // Bobot kriteria hasil perhitungan AHP
$hotelsWP = [];      // Data hotel untuk perhitungan WP

// ========================================================
// 0. FUNGSI AHP UNTUK MENGHITUNG BOBOT KRITERIA
// ========================================================

/**
 * Menghitung Bobot Kriteria (Prioritas Vektor) dari Matriks Perbandingan Berpasangan
 *
 * @param array $matrix Matriks perbandingan berpasangan.
 * @return array Bobot kriteria.
 */
function calculateAHPWeights(array $matrix): array {
    if (empty($matrix)) return [];

    $weights = [];
    $criteriaNames = array_keys($matrix);
    $criteriaCount = count($criteriaNames);
    $criteriaSums = array_fill_keys($criteriaNames, 0);

    // Langkah 1: Hitung Jumlah Kolom
    foreach ($criteriaNames as $c1) {
        foreach ($criteriaNames as $c2) {
            $criteriaSums[$c2] += $matrix[$c1][$c2];
        }
    }

    // Langkah 2: Normalisasi Matriks
    $normalizedMatrix = $matrix;
    foreach ($criteriaNames as $c1) { 
        foreach ($criteriaNames as $c2) { 
            $normalizedMatrix[$c1][$c2] = $matrix[$c1][$c2] / $criteriaSums[$c2];
        }
    }

    // Langkah 3: Hitung Rata-rata Baris (Prioritas Vektor/Bobot)
    foreach ($criteriaNames as $c1) { 
        $rowSum = 0;
        foreach ($criteriaNames as $c2) { 
            $rowSum += $normalizedMatrix[$c1][$c2];
        }
        $weights[$c1] = $rowSum / $criteriaCount;
    }

    return $weights;
}

// ========================================================
// 0B. FUNGSI WP UNTUK MENGHITUNG SKOR
// ========================================================

/**
 * Menghitung skor akhir (V) untuk setiap alternatif menggunakan metode WP.
 * Rumus: Vi = PROD (Xij^Wj)
 *
 * @param array $hotels Data alternatif hotel.
 * @param array $weights Bobot kriteria (dari AHP).
 * @param array $criteriaTypes Tipe kriteria ('cost' atau 'benefit').
 * @return array Data hotel dengan skor WP.
 */
function calculateWPScore(array $hotels, array $weights, array $criteriaTypes): array {
    if (empty($hotels) || empty($weights)) return [];

    $hotelsWithScore = $hotels;

    foreach ($hotelsWithScore as &$hotel) {
        $productValue = 1.0;
        foreach ($weights as $c => $weight) {
            $value = (float)$hotel[$c];
            $w = $weight;

            // WP: Bobot kriteria Cost menjadi negatif
            if ($criteriaTypes[$c] === 'cost') {
                $w = -$weight;
            }
            
            // Hitung: Xij^Wj
            if ($value > 0) {
                $hotel['wp_w_exp'][$c] = $w; // Simpan eksponen untuk tampilan
                $productValue *= pow($value, $w);
            } else {
                 $hotel['wp_w_exp'][$c] = 0;
            }
        }
        $hotel['wp_score'] = $productValue;
    }
    unset($hotel);
    
    // Normalisasi Skor Akhir (V') - Wajib untuk WP
    $totalProduct = array_sum(array_column($hotelsWithScore, 'wp_score'));
    if ($totalProduct > 0) {
        foreach ($hotelsWithScore as &$hotel) {
            $hotel['wp_score_normalized'] = $hotel['wp_score'] / $totalProduct;
        }
    }
    unset($hotel);

    return $hotelsWithScore;
}


// ========================================================
// 1. AMBIL INPUT DAN PROSES BOBOT AHP
// ========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pairwise_ahp'])) {
    $pairwiseInput = $_POST['pairwise_ahp'];

    // 1.1. Inisialisasi Matriks Perbandingan Berpasangan
    $matrix = array_fill_keys($criteria, array_fill_keys($criteria, 0.0));
    $criteriaCount = count($criteria);

    // Isi Diagonal Matriks dengan 1
    foreach ($criteria as $c) {
        $matrix[$c][$c] = 1.0;
    }

    // Isi Matriks dari Input User
    for ($i = 0; $i < $criteriaCount; $i++) {
        for ($j = $i + 1; $j < $criteriaCount; $j++) {
            $c1 = $criteria[$i];
            $c2 = $criteria[$j];
            $key = $c1 . '_' . $c2;

            $value = (int)($pairwiseInput[$key] ?? 1); 
            
            // Pengisian Matriks AHP
            $matrix[$c1][$c2] = (float)$value;
            $matrix[$c2][$c1] = 1.0 / $value;
        }
    }
    
    // 1.2. Hitung Bobot AHP
    $weightsAHP = calculateAHPWeights($matrix);
} else {
    // Bobot Default jika tidak ada input
    $weightsAHP = [
        'harga'     => 0.25,
        'fasilitas' => 0.20,
        'jarak'     => 0.15,
        'rating'    => 0.30,
        'pelayanan' => 0.10
    ];
}

// ========================================================
// 2. AMBIL DATA HOTEL UNTUK PROSES RANKING WP
// ========================================================

if ($is_db_connected) {
    $sql = "SELECT * FROM hotels ORDER BY id ASC";
    $resHotels = $conn->query($sql);

    if ($resHotels && $resHotels->num_rows > 0) {
        while ($row = $resHotels->fetch_assoc()) {
            $hotelsWP[] = $row;
        }
    }
}
// Jika koneksi gagal, $hotelsWP sudah diisi dengan data dummy di awal.

// ========================================================
// 3. METODE RANKING WEIGHTED PRODUCT (WP)
// ========================================================

if (!empty($hotelsWP)) {
    // Hitung Skor WP
    $hotelsWP = calculateWPScore($hotelsWP, $weightsAHP, $criteriaTypes);

    // Urutkan hotel berdasarkan skor WP yang sudah dinormalisasi dari tertinggi ke terendah
    usort($hotelsWP, fn($a, $b) => ($b['wp_score_normalized'] ?? 0) <=> ($a['wp_score_normalized'] ?? 0));
}

// ========================================================
// 4. TAMPILAN
// ========================================================
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Sistem Rekomendasi Hotel Jakarta Barat - AHP-WP</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="style.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<!-- ===== Hero Section (FITUR AWAL) ===== -->
<section class="hero-section text-white text-center py-5" id="home" style="background:--primary: #8B4513; --secondary: #D2691E;">
  <div class="container">
    <h3 class="fw-bold mb-4">Metode kombinasi Weighted Product (WP) & Analytic Hierarchy Process (AHP)​</h3>
  </div>
</section>

<section class="container my-5" >
    <h2 class="section-title text-center">Atur Prioritas Kriteria Anda (AHP)</h2>
    <p class="text-center text-muted">Bandingkan kriteria mana yang lebih penting menggunakan skala 1 (Sama Penting) – 5 (Sangat Lebih Penting).</p>
    <div class="row g-3 justify-content-center">
        <form method="post" class="row g-3 justify-content-center">
            <?php 
            $criteriaCount = count($criteria);
            for ($i = 0; $i < $criteriaCount; $i++): 
                for ($j = $i + 1; $j < $criteriaCount; $j++): 
                    $c1 = $criteria[$i];
                    $c2 = $criteria[$j];
                    $key = $c1 . '_' . $c2;
                    $defaultValue = isset($pairwiseInput[$key]) ? (int)$pairwiseInput[$key] : 1;
            ?>
                <div class="col-md-6">
                    <label class="form-label fw-bold"><?= ucfirst($c1) ?> VS <?= ucfirst($c2) ?></label>
                    <div class="input-group">
                        <span class="input-group-text"><?= ucfirst($c1) ?></span>
                        <select class="form-select text-center"
                                name="pairwise_ahp[<?= $key ?>]">
                            <?php foreach ($saatyScale as $value => $label): ?>
                                <option value="<?= $value ?>" <?= ($defaultValue === $value) ? 'selected' : '' ?>>
                                    <?= $value ?> (<?= $label ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="input-group-text">lebih penting dari <?= ucfirst($c2) ?></span>
                    </div>
                </div>
            <?php 
                endfor; 
            endfor; 
            ?>
            <div class="col-12 text-center">
            <button type="submit" 
                class="btn"  
                style="background-color:#8B4513; color:#ffffff; border-color:#D2691E;">
                Hitung WP & AHP
            </button>    
            </div>
        </form>
    </div>
</section>

<section class="container my-5">
    <h2 class="section-title text-center">Bobot Kriteria Hasil AHP</h2>
    <div class="table-responsive mb-4">
        <table class="table table-striped table-bordered text-center align-middle bg-white shadow-sm">
            <thead class="table-dark">
                <tr>
                    <th>Kriteria</th>
                    <?php foreach ($criteria as $c): ?>
                        <th><?= ucfirst($c) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Bobot AHP ($W$)</td>
                    <?php $totalWeight = array_sum($weightsAHP); foreach ($weightsAHP as $w): ?>
                        <td class="fw-bold"><?= number_format($w, 4) ?></td>
                    <?php endforeach; ?>
                </tr>
                 <tr>
                    <td>Tipe Kriteria</td>
                    <?php foreach ($criteria as $c): ?>
                        <td class="fw-bold text-<?= $criteriaTypes[$c] === 'benefit' ? 'success' : 'danger' ?>"><?= ucfirst($criteriaTypes[$c]) ?></td>
                    <?php endforeach; ?>
                </tr>
            </tbody>
             <tfoot>
                <tr>
                    <td>Total Bobot</td>
                    <td colspan="<?= count($criteria) ?>" class="fw-bold text-success"><?= number_format($totalWeight, 4) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<br id="wp-detail"><br>
---

<section class="container my-5">
    <h2 class="section-title text-center">Detail Perhitungan Normalisasi & Ranking (AHP-WP)</h2>
    <p class="text-center text-muted mb-4">Setiap nilai kriteria ($x$) dipangkatkan dengan bobot AHP (eksponen Cost negatif) dan dikalikan ($V_i = \prod X_{ij}^{W_j}$), kemudian dinormalisasi ($V'$).</p>

    <div class="table-responsive mb-4">
        <table class="table table-striped table-bordered text-center align-middle bg-white shadow-sm">
            <thead class="table-dark">
                <tr>
                    <th rowspan="2" class="align-middle">Alternatif (Hotel)</th>
                    <?php foreach ($criteria as $c): ?>
                        <th colspan="2"><?= ucfirst($c) ?></th>
                    <?php endforeach; ?>
                    <th rowspan="2" class="align-middle">Skor Akhir ($V$)</th>
                    <th rowspan="2" class="align-middle">Skor Ternormalisasi ($V'$)</th>
                </tr>
                <tr>
                    <?php foreach ($criteria as $c): ?>
                        <th>Nilai ($x$)</th>
                        <th>Bobot Eksponen ($W'$)</th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($hotelsWP as $hotel): ?>
                <tr>
                    <td class="text-start"><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
                    <?php
                    foreach ($criteria as $c) {
                        // Tampilkan Nilai Kriteria Asli
                        echo '<td>' . number_format($hotel[$c], 1) . '</td>';
                        // Tampilkan Bobot Eksponen
                        $w_exp = $hotel['wp_w_exp'][$c] ?? 0;
                        echo '<td>' . number_format($w_exp, 4) . '</td>';
                    }
                    ?>
                    <td class="fw-bold"><?= number_format($hotel['wp_score'] ?? 0, 6) ?></td>
                    <td class="fw-bold text-success"><?= number_format($hotel['wp_score_normalized'] ?? 0, 6) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="container my-5">
    <h2 class="section-title text-center">Hasil Rekomendasi AHP-WP (Ranking)</h2>
    <p class="text-center text-muted mb-4">Ranking hotel terbaik berdasarkan bobot kriteria AHP dan metode **Weighted Product (WP)**.</p>
    <div class="table-responsive mb-4">
        <table class="table table-striped table-bordered text-center bg-white shadow-sm">
            <thead class="table-success">
                <tr>
                    <th>Ranking</th>
                    <th>Nama Hotel</th>
                    <th>Nilai Akhir ($V'$)</th>
                </tr>
            </thead>
            <tbody>
            <?php $rank = 1; foreach ($hotelsWP as $hotel): ?>
                <tr class="<?= $rank === 1 ? 'table-warning fw-bold' : '' ?>">
                    <td><span class="badge bg-success fs-6"><?= $rank ?></span></td>
                    <td><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
                    <td class="fw-bold"><?= number_format($hotel['wp_score_normalized'] ?? 0, 6) ?></td>
                </tr>
            <?php $rank++; endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="container my-5">
    <h2 class="section-title text-center"><i class="fas fa-medal me-2"></i> Peringkat Teratas Hotel (AHP-WP)</h2>
    <p class="text-center text-muted mb-4">Visualisasi peringkat hotel berdasarkan hasil metode AHP-WP</p>
    <div class="row g-4">
        <?php foreach (array_slice($hotelsWP, 0, 3) as $index => $hotel): // Tampilkan 3 teratas WP
            if ($index === 0) {
                $rankClass = 'bg-warning text-dark';
                $icon = '<i class="fas fa-trophy"></i>';
            } elseif ($index === 1) {
                $rankClass = 'bg-secondary text-white';
                $icon = '<i class="fas fa-medal"></i>';
            } else {
                $rankClass = 'bg-danger text-white'; 
                $icon = '<i class="fas fa-award"></i>';
            }
        ?>
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-2 <?= $index === 0 ? 'border-warning' : ($index === 1 ? 'border-secondary' : 'border-danger') ?>">
                <div class="position-relative">
                    <img src="<?= htmlspecialchars($hotel['image'] ?? 'https://via.placeholder.com/400x220?text=Rank+Image') ?>"
                                 class="card-img-top"
                                 alt="<?= htmlspecialchars($hotel['name']) ?>"
                                 style="height:220px; object-fit:cover;">
                    <span class="position-absolute top-0 start-0 m-2 px-3 py-1 rounded-pill fw-bold <?= $rankClass ?>">
                        <?= $icon ?> Rank <?= $index + 1 ?> (WP)
                    </span>
                </div>
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title"><?= htmlspecialchars($hotel['name']) ?></h5>
                    <p class="card-text text-muted mb-2"><?= htmlspecialchars($hotel['address'] ?? 'Lokasi') ?></p>
                    <p class="mb-1"><strong>Nilai WP:</strong> <span class="fw-bold text-success"><?= number_format($hotel['wp_score_normalized'], 5) ?></span></p>
                    <hr class="my-2">
                    <div class="mt-auto">
                        <p class="mb-1"><i class="fas fa-star text-warning"></i> <strong>Rating:</strong> <?= number_format($hotel['rating'], 1) ?></p>
                        <p class="mb-1"><i class="fas fa-money-bill-wave text-success"></i> <strong>Harga:</strong> Rp <?= number_format($hotel['harga'], 0, ',', '.') ?>rb/malam</p>
                        <p class="mb-1"><i class="fas fa-road text-info"></i> <strong>Jarak:</strong> <?= number_format($hotel['jarak'], 1) ?> km</p>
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