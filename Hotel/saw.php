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

$rawWeights = [];
$weightsSAW = [];

// Jika user submit form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bobot_saw'])) {
    $rawWeights = array_map('intval', $_POST['bobot_saw']);
    foreach ($criteria as $c) {
        $weightsSAW[$c] = $rawWeights[$c]; // langsung pakai bobot user
    }
} else {
    // default bobot sama rata
    foreach ($criteria as $c) {
        $weightsSAW[$c] = 1;
        $rawWeights[$c] = 3;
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
        // pastikan numeric
        foreach ($criteria as $c) {
            $row[$c] = floatval($row[$c]);
        }
        $hotelsSAW[] = $row;
    }
}

// ========================================================
// 2. METODE SAW
// ========================================================
if (!empty($hotelsSAW)) {
    // cari min/max
    $max = $min = [];
    foreach($criteria as $c) {
        $kolom = array_column($hotelsSAW, $c);
        $max[$c] = max($kolom);
        $min[$c] = min($kolom);
    }

    foreach ($hotelsSAW as &$hotel) {
        $score = 0;
        $hotel['normalized'] = [];
        foreach ($criteria as $c) {
            if ($c == 'harga' || $c == 'jarak') {
                // cost -> min/value
                $r = $hotel[$c] > 0 ? $min[$c] / $hotel[$c] : 0;
            } else {
                // benefit -> value/max
                $r = $max[$c] > 0 ? $hotel[$c] / $max[$c] : 0;
            }
            $hotel['normalized'][$c] = $r;
            $score += $weightsSAW[$c] * $r;
        }
        $hotel['score'] = $score;
    }
    unset($hotel);

    // urutkan berdasarkan skor
    usort($hotelsSAW, fn($a, $b) => $b['score'] <=> $a['score']);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Sistem Rekomendasi Hotel Jakarta Barat - SAW</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="style.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<!-- ===== Hero Section (FITUR AWAL) ===== -->
<section class="hero-section text-white text-center py-5" id="home" style="background:--primary: #8B4513; --secondary: #D2691E;">
  <div class="container">
    <h3 class="fw-bold mb-4">Metode Simple Additive Weighting (SAW)</h3>
  </div>
</section>

<!-- Form Bobot -->
<section class="container my-5">
  <h2 class="section-title text-center">Atur Prioritas Kriteria</h2>
  <form method="post" class="row g-3 justify-content-center">
    <?php foreach ($criteria as $c): ?>
      <div class="col-md-2">
        <label class="form-label"><?= ucfirst($c) ?></label>
        <input type="number" class="form-control text-center"
               name="bobot_saw[<?= $c ?>]"
               value="<?= (int)$rawWeights[$c] ?>"
               min="1" max="5" required>
      </div>
    <?php endforeach; ?>
    <div class="col-12 text-center">
    <button type="submit" 
        class="btn"  
        style="background-color:#8B4513; color:#ffffff; border-color:#D2691E;">
        Hitung SAW
    </button>
    </div>
  </form>
</section><br>

<!-- Hasil Tabel -->
<section class="container my-5">
<h2 class="section-title text-center">Hasil Rekomendasi SAW (Detail Perhitungan)</h2>
  <div class="table-responsive">
    <table class="table table-bordered text-center">
        <thead>
        <tr>
            <th style="background-color:#D2691E; color:#ffffff;">Rank</th>
            <th style="background-color:#D2691E; color:#ffffff;">Hotel</th>
            <?php foreach($criteria as $c): ?>
            <th style="background-color:#D2691E; color:#ffffff;"><?= ucfirst($c) ?></th>
            <?php endforeach; ?>
            <th style="background-color:#D2691E; color:#ffffff;">Total</th>
        </tr>
        </thead>
      <tbody>
        <?php $rank=1; foreach($hotelsSAW as $hotel): ?>
        <tr>
          <td><?= $rank ?></td>
          <td><?= htmlspecialchars($hotel['name']) ?></td>
          <?php foreach($criteria as $c): ?>
            <td><?= number_format($weightsSAW[$c] * $hotel['normalized'][$c],4) ?></td>
          <?php endforeach; ?>
          <td class="fw-bold"><?= number_format($hotel['score'],4) ?></td>
        </tr>
        <?php $rank++; endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Hasil Card -->
<section class="container my-5">
  <h2 class="text-center mb-4">Rekomendasi Hotel (Ranking)</h2>
  <div class="row g-4">
    <?php foreach ($hotelsSAW as $index => $hotel): 
        if ($index === 0)      $badgeClass = 'bg-warning text-dark';
        elseif ($index === 1) $badgeClass = 'bg-secondary';
        elseif ($index === 2) $badgeClass = 'bg-danger';
        else                  $badgeClass = 'bg-light text-dark';
    ?>
      <div class="col-md-4">
        <div class="card h-100 shadow-sm">
          <?php if (!empty($hotel['image'])): ?>
            <img src="<?= htmlspecialchars($hotel['image']) ?>" 
                 class="w-100 rounded-top" 
                 style="height:220px; object-fit:cover;">
                 
              <span class="position-absolute top-0 start-0 m-2 px-3 py-1 rounded <?= $badgeClass ?>">
                <?= $index + 1 ?>
              </span>
          <?php endif; ?>
          <div class="card-body position-relative">
            <h5 class="card-title">
              <?= htmlspecialchars($hotel['name']) ?>
            </h5>
            <p class="card-text"><small class="text-muted"><?= htmlspecialchars($hotel['address'] ?? '') ?></small></p>
            <p class="card-text"><?= htmlspecialchars(substr($hotel['description'] ?? '',0,120)) ?>...</p>
          </div>
          <div class="card-footer">
            <strong>Skor Total: <?= number_format($hotel['score'],4) ?></strong>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php include 'includes/footer.php'?>
</body>
</html>

