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
// Pastikan koneksi dan database 'decision' sudah benar
$conn = new mysqli('localhost', 'root', '', 'decision');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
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

$pairwiseInput = []; // Input perbandingan berpasangan dari user (misalnya, [harga_fasilitas] => 3)
$weightsAHP = []; // Bobot kriteria hasil perhitungan AHP
$hotelsAHP = []; // Data hotel untuk perhitungan AHP

// ========================================================
// 0. FUNGSI AHP UNTUK MENGHITUNG BOBOT KRITERIA
// ========================================================

/**
 * Menghitung Bobot Kriteria (Prioritas Vektor) dari Matriks Perbandingan Berpasangan
 * Menggunakan metode rata-rata kolom yang dinormalisasi.
 *
 * @param array $matrix Matriks perbandingan berpasangan.
 * @return array Bobot kriteria.
 */
function calculateAHPWeights(array $matrix): array {
    if (empty($matrix)) return [];

    $weights = [];
    $criteriaCount = count($matrix);
    $criteriaNames = array_keys($matrix);
    $criteriaSums = array_fill_keys($criteriaNames, 0);

    // Langkah 1: Hitung Jumlah Kolom (Sum per column)
    foreach ($criteriaNames as $c1) {
        foreach ($criteriaNames as $c2) {
            $criteriaSums[$c2] += $matrix[$c1][$c2];
        }
    }

    // Langkah 2: Normalisasi Matriks (Divide each element by its column sum)
    $normalizedMatrix = $matrix;
    foreach ($criteriaNames as $c1) { // row
        foreach ($criteriaNames as $c2) { // column
            $normalizedMatrix[$c1][$c2] /= $criteriaSums[$c2];
        }
    }

    // Langkah 3: Hitung Rata-rata Baris (Priority Vector/Weight)
    foreach ($criteriaNames as $c1) { // row
        $rowSum = 0;
        foreach ($criteriaNames as $c2) { // column
            $rowSum += $normalizedMatrix[$c1][$c2];
        }
        // Bobot adalah rata-rata baris
        $weights[$c1] = $rowSum / $criteriaCount;
    }

    return $weights;
}


// ========================================================
// 1. AMBIL INPUT DAN PROSES BOBOT AHP
// ========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pairwise_ahp'])) {
    $pairwiseInput = $_POST['pairwise_ahp'];

    // 1.1. Inisialisasi Matriks Perbandingan Berpasangan (Pairwise Comparison Matrix)
    $matrix = array_fill_keys($criteria, array_fill_keys($criteria, 0.0));
    $criteriaCount = count($criteria);

    // Isi Diagonal Matriks dengan 1 (kriteria dibandingkan dengan dirinya sendiri)
    foreach ($criteria as $c) {
        $matrix[$c][$c] = 1.0;
    }

    // Isi Matriks dari Input User
    for ($i = 0; $i < $criteriaCount; $i++) {
        for ($j = $i + 1; $j < $criteriaCount; $j++) {
            $c1 = $criteria[$i];
            $c2 = $criteria[$j];
            $key = $c1 . '_' . $c2;

            $value = (int)($pairwiseInput[$key] ?? 1); // Ambil nilai perbandingan user
            
            // Pengisian Matriks AHP
            // Jika c1 lebih penting dari c2 (c1 > c2), maka M[c1, c2] = value, dan M[c2, c1] = 1/value
            $matrix[$c1][$c2] = (float)$value;
            $matrix[$c2][$c1] = 1.0 / $value;
        }
    }
    
    // 1.2. Hitung Bobot AHP
    $weightsAHP = calculateAHPWeights($matrix);
} else {
    // Bobot Default jika tidak ada input (SAW-like, bukan AHP sejati)
    $weightsAHP = [
        'harga'     => 0.25,
        'fasilitas' => 0.20,
        'jarak'     => 0.15,
        'rating'    => 0.30,
        'pelayanan' => 0.10
    ];
}

// ========================================================
// 2. AMBIL DATA HOTEL UNTUK PROSES AHP/SAW RANKING
// ========================================================
$sql = "SELECT * FROM hotels ORDER BY id ASC";
$resHotels = $conn->query($sql);

if ($resHotels && $resHotels->num_rows > 0) {
    while ($row = $resHotels->fetch_assoc()) {
        $hotelsAHP[] = $row;
    }
}

// ========================================================
// 3. METODE RANKING SAW/TOPSIS-LIKE (Menggunakan Bobot AHP)
// ========================================================

if (!empty($hotelsAHP)) {
    // 3.1. Normalisasi Matriks Keputusan (Rij)
    $minMaxValues = [];
    foreach ($criteria as $c) {
        $values = array_column($hotelsAHP, $c);
        $minMaxValues[$c] = [
            'min' => min($values),
            'max' => max($values)
        ];
    }

    foreach ($hotelsAHP as &$hotel) {
        $finalScore = 0;
        foreach ($criteria as $c) {
            $value = (float)$hotel[$c];
            $min = $minMaxValues[$c]['min'];
            $max = $minMaxValues[$c]['max'];
            $weight = $weightsAHP[$c] ?? 0;

            // Normalisasi Matriks Keputusan (Rij)
            if ($criteriaTypes[$c] === 'benefit') {
                // Benefit: R = x / Max(x)
                $normalizedValue = ($max > 0) ? $value / $max : 0;
            } else { // 'cost'
                // Cost: R = Min(x) / x
                $normalizedValue = ($value > 0) ? $min / $value : 0;
            }
            
            $hotel['normalized'][$c] = $normalizedValue;

            // Hitung Skor Akhir (V): Sum(Wi * Rij)
            $finalScore += ($weight * $normalizedValue);
        }
        $hotel['score'] = $finalScore;
    }
    unset($hotel); // Hapus referensi terakhir

    // 3.2. Urutkan hotel berdasarkan skor akhir (V) dari tertinggi ke terendah
    usort($hotelsAHP, fn($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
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
<title>Sistem Rekomendasi Hotel Jakarta Barat - AHP/SAW</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="style.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<!-- ===== Hero Section (FITUR AWAL) ===== -->
<section class="hero-section text-white text-center py-5" id="home" style="background:--primary: #8B4513; --secondary: #D2691E;">
  <div class="container">
    <h3 class="fw-bold mb-4">Metode Analytic Hierarchy Process (AHP)</h3>
  </div>
</section>

<section class="container my-5" >
    <h2 class="section-title text-center">Atur Prioritas Kriteria Anda (AHP)</h2>
    <p class="text-center text-muted">Bandingkan kriteria mana yang lebih penting menggunakan skala 1 (Sama Penting) – 5 (Sangat Lebih Penting). Matriks Perbandingan Berpasangan akan dibuat dari input ini.</p>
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
                        <span class="input-group-text">dari <?= ucfirst($c2) ?></span>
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
                Hitung SAW
            </button>    
            </div>
            
        </form>
    </div>
</section>

---

<section class="container my-5">
    <h2 class="section-title text-center">Bobot Kriteria Hasil AHP</h2>
    <div class="table-responsive mb-4">
        <table class="table table-striped table-bordered text-center align-middle">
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
                    <?php foreach ($weightsAHP as $w): ?>
                        <td class="fw-bold"><?= number_format($w, 4) ?></td>
                    <?php endforeach; ?>
                </tr>
            </tbody>
        </table>
    </div>
</section>

<section class="container my-5">
    <h2 class="section-title text-center">Detail Perhitungan Normalisasi & Ranking</h2>
    <p class="text-center text-muted mb-4">Setiap nilai kriteria ($x$) dinormalisasi ($R_{ij}$), kemudian dikalikan dengan bobot AHP ($W_j$) dan dijumlahkan ($V_i = \sum W_j R_{ij}$).</p>

    <div class="table-responsive mb-4">
        <table class="table table-striped table-bordered text-center align-middle">
            <thead class="table-dark">
                <tr>
                    <th rowspan="2" class="align-middle">Alternatif (Hotel)</th>
                    <?php foreach ($criteria as $c): ?>
                        <th colspan="2"><?= ucfirst($c) ?></th>
                    <?php endforeach; ?>
                    <th rowspan="2" class="align-middle">Skor Akhir ($V$)</th>
                </tr>
                <tr>
                    <?php foreach ($criteria as $c): ?>
                        <th>Nilai ($x$)</th>
                        <th>Normalisasi ($R$)</th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($hotelsAHP as $hotel): ?>
                <tr>
                    <td class="text-start"><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
                    <?php
                    foreach ($criteria as $c) {
                        // Tampilkan Nilai Kriteria Asli
                        echo '<td>' . number_format($hotel[$c], 1) . '</td>';
                        // Tampilkan Nilai Normalisasi
                        echo '<td>' . number_format($hotel['normalized'][$c] ?? 0, 4) . '</td>';
                    }
                    ?>
                    <td class="fw-bold"><?= number_format($hotel['score'] ?? 0, 6) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="container my-5">
    <h2 class="section-title text-center">Hasil Rekomendasi AHP (Ranking)</h2>
    <p class="text-center text-muted mb-4">Ranking hotel terbaik berdasarkan bobot kriteria AHP Anda.</p>
    <div class="table-responsive mb-4">
        <table class="table table-striped table-bordered text-center">
            <thead class="table-info">
                <tr>
                    <th>Ranking</th>
                    <th>Nama Hotel</th>
                    <th>Nilai Akhir ($V$)</th>
                </tr>
            </thead>
            <tbody>
            <?php $rank = 1; foreach ($hotelsAHP as $hotel): ?>
                <tr>
                    <td><span class="badge bg-primary fs-6"><?= $rank ?></span></td>
                    <td><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
                    <td class="fw-bold"><?= number_format($hotel['score'] ?? 0, 6) ?></td>
                </tr>
            <?php $rank++; endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="container my-5">
    <h2 class="section-title text-center"><i class="fas fa-medal me-2"></i> Peringkat Teratas Hotel</h2>
    <p class="text-center text-muted mb-4">Visualisasi peringkat hotel berdasarkan hasil metode AHP</p>
    <div class="row g-4">
        <?php foreach (array_slice($hotelsAHP, 0, 3) as $index => $hotel): // Tampilkan 3 teratas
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
                    <img src="<?= htmlspecialchars($hotel['image'] ?? 'default.jpg') ?>"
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
                    <p class="mb-1"><strong>Nilai AHP:</strong> <span class="fw-bold text-primary"><?= number_format($hotel['score'], 5) ?></span></p>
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