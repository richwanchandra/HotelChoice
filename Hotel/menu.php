<?php
session_start();
require 'config.php';

// === Koneksi Database ===
$conn = new mysqli('localhost', 'root', '', 'decision');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ========================================================
// 1. AMBIL DATA HOTEL UNTUK TAMPILAN
// ========================================================
$user = "SELECT * FROM users ORDER BY id ASC";




?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Sistem Rekomendasi Hotel Jakarta Barat</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link rel="stylesheet" href="style.css" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<!-- ===== Hero Section (FITUR AWAL) ===== -->
<section class="hero-section text-white text-center py-5" id="home" style="background:--primary: #8B4513; --secondary: #D2691E;">
  <div class="container">
    <?php if (isset($_SESSION['user_id'])): ?>
       <h1>Selamat Datang "<?= htmlspecialchars($_SESSION['username']) ?>" </h1>
    <?php endif; ?>
  </div>
</section>


<!-- PILIHAN METODE -->
<h2 class="section-title text-center mb-4">Pilih Metode untuk mencari rekomendasi hotel</h2>
<section class="container my-5 d-flex justify-content-center flex-wrap gap-3">

  <a href="saw.php" 
     class="card text-center shadow-sm" 
     style="width: 150px; text-decoration:none; border-radius:12px; overflow:hidden;">
    <div style="background:#8B4513; color:white; padding:20px;">
      <i class="bi bi-bar-chart-fill" style="font-size:32px;"></i>
    </div>
    <div class="p-2" style="color:#333; font-weight:bold;">SAW</div>
  </a>

  <a href="wp.php" 
     class="card text-center shadow-sm" 
     style="width: 150px; text-decoration:none; border-radius:12px; overflow:hidden;">
    <div style="background:#D2691E; color:white; padding:20px;">
      <i class="bi bi-graph-up" style="font-size:32px;"></i>
    </div>
    <div class="p-2" style="color:#333; font-weight:bold;">WP</div>
  </a>

  <a href="ahp.php" 
     class="card text-center shadow-sm" 
     style="width: 150px; text-decoration:none; border-radius:12px; overflow:hidden;">
    <div style="background:#228B22; color:white; padding:20px;">
      <i class="bi bi-diagram-3-fill" style="font-size:32px;"></i>
    </div>
    <div class="p-2" style="color:#333; font-weight:bold;">AHP</div>
  </a>

  <a href="sawXahp.php" 
     class="card text-center shadow-sm" 
     style="width: 150px; text-decoration:none; border-radius:12px; overflow:hidden;">
    <div style="background:#4682B4; color:white; padding:20px;">
      <i class="bi bi-sliders" style="font-size:32px;"></i>
    </div>
    <div class="p-2" style="color:#333; font-weight:bold;">AHP + SAW</div>
  </a>

  <a href="ahpXwp.php" 
     class="card text-center shadow-sm" 
     style="width: 150px; text-decoration:none; border-radius:12px; overflow:hidden;">
    <div style="background:#6A5ACD; color:white; padding:20px;">
      <i class="bi bi-diagram-3" style="font-size:32px;"></i>
    </div>
    <div class="p-2" style="color:#333; font-weight:bold;">AHP + WP</div>
  </a>

</section><br>


<?php include 'includes/footer.php'?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
