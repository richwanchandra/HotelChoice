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
// 0. FORM INPUT BOBOT SAW (SKALA 1-5)
// ========================================================
$criteria = ['harga','fasilitas','jarak','rating','pelayanan'];
$userWeights = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bobot_saw'])) {
    // Ambil input 1–5 dan normalisasi agar total = 1
    $raw = array_map('intval', $_POST['bobot_saw']);
    $total = array_sum($raw) ?: 1;
    foreach ($criteria as $c) {
        $userWeights[$c] = $raw[$c] / $total;
    }
}

// ========================================================
// 1. AMBIL DATA HOTEL UNTUK PROSES SAW
// ========================================================
$sql = "SELECT * FROM hotels ORDER BY id ASC";
$resHotels = $conn->query($sql);

$hotelsSAW = [];
if ($resHotels && $resHotels->num_rows > 0) {
    while ($row = $resHotels->fetch_assoc()) {
        $hotelsSAW[] = $row;
    }
}

// ========================================================
// 2. METODE SAW
// ========================================================
// Gunakan bobot dari user jika ada, kalau tidak default
$weightsSAW = !empty($userWeights) ? $userWeights : [
    'harga'=>0.25,'fasilitas'=>0.20,'jarak'=>0.15,'rating'=>0.30,'pelayanan'=>0.10
];

if (!empty($hotelsSAW)) {
    $harga_min     = min(array_column($hotelsSAW, 'harga'));
    $fasilitas_max = max(array_column($hotelsSAW, 'fasilitas'));
    $jarak_min     = min(array_column($hotelsSAW, 'jarak'));
    $rating_max    = max(array_column($hotelsSAW, 'rating'));
    $pelayanan_max = max(array_column($hotelsSAW, 'pelayanan'));

    foreach ($hotelsSAW as &$hotel) {
        $hotel['normalized'] = [
            'harga'     => $harga_min / $hotel['harga'],
            'fasilitas' => $hotel['fasilitas'] / $fasilitas_max,
            'jarak'     => $jarak_min / $hotel['jarak'],
            'rating'    => $hotel['rating'] / $rating_max,
            'pelayanan' => $hotel['pelayanan'] / $pelayanan_max,
        ];

        $hotel['score'] =
            $weightsSAW['harga']     * $hotel['normalized']['harga'] +
            $weightsSAW['fasilitas'] * $hotel['normalized']['fasilitas'] +
            $weightsSAW['jarak']     * $hotel['normalized']['jarak'] +
            $weightsSAW['rating']    * $hotel['normalized']['rating'] +
            $weightsSAW['pelayanan'] * $hotel['normalized']['pelayanan'];
    }
    unset($hotel);

    usort($hotelsSAW, fn($a, $b) => $b['score'] <=> $a['score']);
}

// ========================================================
// 3. METODE AHP OTOMATIS DARI BOBOT SAW
// ========================================================
$n = count($criteria);
$pairwise = [];
for ($i=0;$i<$n;$i++) {
    for ($j=0;$j<$n;$j++) {
        $pairwise[$i][$j] = ($i === $j)
            ? 1
            : round($weightsSAW[$criteria[$i]] / $weightsSAW[$criteria[$j]], 4);
    }
}
function geo_mean($row){
    $prod = 1;
    foreach($row as $v) $prod *= $v;
    return pow($prod, 1/count($row));
}
$gm = array_map('geo_mean', $pairwise);
$sum_gm = array_sum($gm);
$weightsAHP = [];
foreach ($criteria as $i => $c) {
    $weightsAHP[$c] = $gm[$i] / $sum_gm;
    $cEsc = $conn->real_escape_string($c);
    $vNum = (float)$weightsAHP[$c];
    $conn->query("INSERT INTO ahp_weights (kriteria,bobot)
                  VALUES ('{$cEsc}',{$vNum})
                  ON DUPLICATE KEY UPDATE bobot={$vNum}");
}

// Skor AHP hotel = Σ (bobot AHP × normalisasi SAW)
foreach ($hotelsSAW as &$hotel) {
    $scoreAHP = 0;
    foreach ($criteria as $c) {
        $scoreAHP += ($weightsAHP[$c] ?? 0) * ($hotel['normalized'][$c] ?? 0);
    }
    $hotel['score_ahp'] = $scoreAHP;
    $conn->query("INSERT INTO ahp_results (hotel_id, skor_ahp)
                  VALUES ({$hotel['id']}, {$scoreAHP})
                  ON DUPLICATE KEY UPDATE skor_ahp={$scoreAHP}");
}
unset($hotel);

$hotelsAHP = $hotelsSAW;
usort($hotelsAHP, fn($a,$b) => $b['score_ahp'] <=> $a['score_ahp']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Sistem Rekomendasi Hotel Jakarta Barat - SAW & AHP</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="style.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<!-- ===== Hero Section (FITUR AWAL) ===== -->
<section class="hero-section text-white text-center py-5" id="home" style="background:--primary: #8B4513; --secondary: #D2691E;">
  <div class="container">
    <h3 class="fw-bold mb-4">Metode kombinasi Simple Additive Weighting (SAW) & Analytic Hierarchy Process (AHP)</h3>
  </div>
</section>


<!-- ===== Form Bobot SAW User ===== -->
<section class="container my-5" >
    <h2 class="section-title text-center">Atur Prioritas Kriteria</h2>
  <form method="post" class="row g-3 justify-content-center">
    <?php foreach ($criteria as $c): ?>
      <div class="col-md-2">
        <label class="form-label"><?= ucfirst($c) ?></label>
        <input type="number" class="form-control text-center"
               name="bobot_saw[<?= $c ?>]"
               value="<?= isset($_POST['bobot_saw'][$c]) ? (int)$_POST['bobot_saw'][$c] : 3 ?>"
               min="1" max="5" required>
      </div>
    <?php endforeach; ?>
    <div class="col-12 text-center">
        <button type="submit" 
        class="btn"  
        style="background-color:#8B4513; color:#ffffff; border-color:#D2691E;">
        Hitung
    </button>
    </div>
  </form>
</section>

<!-- ===== Analisis SAW ===== -->
<section class="container my-5">
  <h2 class="section-title text-center">Hasil Rekomendasi SAW</h2>
  <p class="text-center text-muted mb-4">Ranking hotel terbaik berdasarkan Simple Additive Weighting</p>
  <div class="table-responsive mb-4">
    <table class="table table-striped table-bordered text-center">
      <thead>
        <tr>
          <th style="background-color:#D2691E; color:#ffffff;">Alternatif</th>
          <th style="background-color:#D2691E; color:#ffffff;">Harga</th>
          <th style="background-color:#D2691E; color:#ffffff;">Fasilitas</th>
          <th style="background-color:#D2691E; color:#ffffff;">Jarak</th>
          <th style="background-color:#D2691E; color:#ffffff;">Rating</th>
          <th style="background-color:#D2691E; color:#ffffff;">Pelayanan</th>
          <th style="background-color:#D2691E; color:#ffffff;">Total Nilai</th>
          <th style="background-color:#D2691E; color:#ffffff;">Ranking</th>
        </tr>
      </thead>
      <tbody>
      <?php $rank=1; foreach ($hotelsSAW as $hotel): ?>
        <tr>
          <td><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
          <td><?= number_format($weightsSAW['harga'] * $hotel['normalized']['harga'], 4) ?></td>
          <td><?= number_format($weightsSAW['fasilitas'] * $hotel['normalized']['fasilitas'], 4) ?></td>
          <td><?= number_format($weightsSAW['jarak'] * $hotel['normalized']['jarak'], 4) ?></td>
          <td><?= number_format($weightsSAW['rating'] * $hotel['normalized']['rating'], 4) ?></td>
          <td><?= number_format($weightsSAW['pelayanan'] * $hotel['normalized']['pelayanan'], 4) ?></td>
          <td class="fw-bold"><?= number_format($hotel['score'], 4) ?></td>
          <td><span class="badge bg-primary"><?= $rank ?></span></td>
        </tr>
      <?php $rank++; endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- ===== Analisis AHP ===== -->
<section class="container my-5">
  <h2 class="section-title text-center">Analisis AHP (berdasarkan bobot SAW / input user)</h2>
  <p class="text-center text-muted mb-4">Matriks pairwise otomatis dihitung dari rasio bobot SAW</p>
  <div class="table-responsive mb-4">
    <table class="table table-bordered text-center">
      <thead class="table-light">
        <tr><th>Kriteria</th>
          <?php foreach($criteria as $c) echo "<th>".ucfirst($c)."</th>"; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach($criteria as $i=>$ci): ?>
        <tr>
          <td><strong><?= ucfirst($ci) ?></strong></td>
          <?php foreach($criteria as $j=>$cj): ?>
            <td><?= number_format($pairwise[$i][$j],4) ?></td>
          <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- Ranking Hotel AHP versi Card -->
  <h4 class="mt-4"><i class="fas fa-medal me-2"></i> Ranking Hotel (AHP)</h4>
  <p class="text-muted mb-4">Peringkat hotel berdasarkan hasil Analytic Hierarchy Process</p>
  <div class="row g-4">
    <?php foreach ($hotelsAHP as $index => $hotel):
        if ($index === 0)      $rankClass = 'bg-warning text-dark';
        elseif ($index === 1) $rankClass = 'bg-secondary';
        elseif ($index === 2) $rankClass = 'bg-danger';
        else                  $rankClass = 'bg-light text-dark';
    ?>
      <div class="col-md-6 col-lg-4">
        <div class="card h-100 shadow-sm">
          <div class="position-relative">
            <img src="<?= htmlspecialchars($hotel['image']) ?>"
                 class="card-img-top"
                 alt="<?= htmlspecialchars($hotel['name']) ?>"
                 style="height:220px; object-fit:cover;">
            <span class="position-absolute top-0 start-0 m-2 px-3 py-1 rounded <?= $rankClass ?>">
              <?= $index + 1 ?>
            </span>
          </div>
          <div class="card-body d-flex flex-column">
            <h5 class="card-title"><?= htmlspecialchars($hotel['name']) ?></h5>
            <p class="card-text text-muted mb-1"><?= htmlspecialchars($hotel['area'] ?? 'Jakarta Barat') ?></p>
            <p class="mb-1"><strong>Nilai AHP:</strong> <?= number_format($hotel['score_ahp'], 4) ?></p>
            <p class="mb-1"><strong>Rating:</strong> <i class="fas fa-star text-warning"></i> <?= number_format($hotel['rating'], 1) ?></p>
            <p class="mb-1"><strong>Harga:</strong> Rp <?= htmlspecialchars($hotel['harga']) ?>rb/malam</p>
            <p class="mb-1"><strong>Jarak:</strong> <?= htmlspecialchars($hotel['jarak']) ?> km</p>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php include 'includes/footer.php'?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
