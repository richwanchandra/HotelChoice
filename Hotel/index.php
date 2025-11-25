<?php
require 'config.php';

// === Koneksi Database ===
$conn = new mysqli('localhost', 'root', '', 'decision');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ========================================================
// 1. AMBIL DATA HOTEL UNTUK TAMPILAN
// ========================================================
$sql = "SELECT * FROM hotels_analysis ORDER BY id ASC";
$resHotels = $conn->query($sql);

$hotelsSAW = [];
if ($resHotels && $resHotels->num_rows > 0) {
    while ($row = $resHotels->fetch_assoc()) {
        $hotelsSAW[] = $row;
    }
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Sistem Rekomendasi Hotel Jakarta</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="style.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<!-- ===== Hero Section (FITUR AWAL) ===== -->
<section class="hero-section text-white text-center py-5" id="home" style="background:--primary: #8B4513; --secondary: #D2691E;">
  <div class="container">
    <h1 class="fw-bold mb-4">Sistem Rekomendasi Hotel Jakarta</h1>
    <p class="lead mb-4">5 Metode Untuk menentukan pilihan</p>
    <a href="login.php" class="btn btn-light btn-lg px-4 py-2 fw-bold">
        Lihat Metode <i class="fas fa-arrow-right ms-2"></i>
    </a>
  </div>
</section>

<!-- ===== Daftar Hotel ===== -->
<section class="container my-5" id="hotel-list">
  <h2 class="section-title text-center">Daftar Hotel di Jakarta</h2>
  <div class="row g-4">
    <?php foreach ($hotelsSAW as $hotel): ?>
      <div class="col-md-6 col-lg-4">
        <div class="hotel-card shadow-sm rounded">
          <img src="<?= htmlspecialchars($hotel['image_1']) ?>" class="w-100 rounded-top" style="height:220px; object-fit:cover;">
          <div class="card-body p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <h5 class="card-title"><?= htmlspecialchars($hotel['name']) ?></h5>
              <span class="hotel-rating"><i class="fas fa-star text-warning"></i> <?= number_format($hotel['rating'], 1) ?></span>
            </div>
            <p class="text-muted small mb-2"><i class="fas fa-map-marker-alt me-1"></i> <?= htmlspecialchars($hotel['address']) ?></p>
            <p class="card-text mb-3 small"><?= htmlspecialchars($hotel['description']) ?></p>
            <div class="d-flex flex-wrap gap-2">
              <span class="badge bg-primary">Rp <?= htmlspecialchars($hotel['harga']) ?>rb</span>
              <span class="badge bg-success"><?= htmlspecialchars($hotel['fasilitas']) ?>/10</span>
              <span class="badge bg-info"><?= htmlspecialchars($hotel['jarak']) ?> km</span>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section> <br  id="hitung-list">

<?php include 'includes/footer.php'?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
