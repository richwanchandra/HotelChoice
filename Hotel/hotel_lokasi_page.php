<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}
require 'config.php';

$conn = new mysqli('localhost', 'root', '', 'decision');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Ambil data hotel dengan area
$sql = "SELECT * FROM hotels_analysis ORDER BY area, name ASC";
$result = $conn->query($sql);
$hotels = [];
$areas = [];

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $hotels[] = $row;
        if (!in_array($row['area'], $areas)) {
            $areas[] = $row['area'];
        }
    }
}
sort($areas);

// Hitung jumlah hotel per area
$areaCount = [];
foreach ($areas as $area) {
    $areaCount[$area] = count(array_filter($hotels, fn($h) => $h['area'] === $area));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lokasi Hotel - Jakarta Barat</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
    :root {
        --zona-tinggi: #22c55e;
        --zona-sedang: #f59e0b;
        --zona-rendah: #ef4444;
    }
    
    #map {
        height: 500px;
        border-radius: 12px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    }
    
    .area-card {
        transition: all 0.3s ease;
        cursor: pointer;
        border-left: 4px solid transparent;
    }
    
    .area-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 20px rgba(0,0,0,0.15);
        border-left-color: var(--primary);
    }
    
    .zona-badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 600;
    }
    
    .zona-tinggi { background: var(--zona-tinggi); color: white; }
    .zona-sedang { background: var(--zona-sedang); color: white; }
    .zona-rendah { background: var(--zona-rendah); color: white; }
    
    .filter-chip {
        display: inline-block;
        padding: 8px 16px;
        margin: 4px;
        background: #f3f4f6;
        border-radius: 20px;
        cursor: pointer;
        transition: all 0.2s;
    }
    
    .filter-chip:hover, .filter-chip.active {
        background: var(--primary);
        color: white;
    }
    
    .hotel-marker {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.3);
    }
    
    .stats-card {
        background: linear-gradient(135deg, var(--primary), var(--secondary));
        color: white;
        border-radius: 12px;
        padding: 20px;
    }
</style>
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<section class="hero-section text-white text-center py-5" style="background: linear-gradient(135deg, #8B4513, #D2691E);">
    <div class="container">
        <h1 class="fw-bold mb-3"><i class="fas fa-map-marked-alt me-2"></i>Peta Lokasi Hotel</h1>
        <p class="lead mb-0">Temukan hotel terbaik berdasarkan zona dan area di Jakarta Barat</p>
    </div>
</section>

<section class="container my-5">
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="input-group shadow-sm">
                <span class="input-group-text bg-white border-0">
                    <i class="fas fa-search text-muted"></i>
                </span>
                <input type="text" id="searchInput" class="form-control border-0" 
                       placeholder="Cari hotel, area, atau fasilitas...">
            </div>
        </div>
        <div class="col-md-4">
            <select id="sortSelect" class="form-select shadow-sm">
                <option value="name">Nama Hotel (A-Z)</option>
                <option value="rating">Rating Tertinggi</option>
                <option value="price_low">Harga Terendah</option>
                <option value="price_high">Harga Tertinggi</option>
                <option value="distance">Jarak Terdekat</option>
            </select>
        </div>
    </div>


    <div class="row mb-5">
        <div class="col-lg-8 mb-4">
            <div id="map"></div>
        </div>
        <div class="col-lg-4">
            <div class="stats-card mb-3">
                <h5 class="fw-bold mb-3"><i class="fas fa-chart-bar me-2"></i>Statistik Hotel</h5>
                <div class="row text-center">
                    <div class="col-6 mb-3">
                        <h2 class="fw-bold mb-0"><?= count($hotels) ?></h2>
                        <small>Total Hotel</small>
                    </div>
                    <div class="col-6 mb-3">
                        <h2 class="fw-bold mb-0"><?= count($areas) ?></h2>
                        <small>Area</small>
                    </div>
                </div>
            </div>
            
            <div class="card shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">Legenda Zona</h6>
                    <div class="d-flex align-items-center mb-2">
                        <span class="zona-badge zona-tinggi me-2">Tinggi</span>
                        <small class="text-muted">Rating ≥ 4.7 & Fasilitas 9+</small>
                    </div>
                    <div class="d-flex align-items-center mb-2">
                        <span class="zona-badge zona-sedang me-2">Sedang</span>
                        <small class="text-muted">Rating 4.4-4.6 & Fasilitas 8+</small>
                    </div>
                    <div class="d-flex align-items-center">
                        <span class="zona-badge zona-rendah me-2">Rendah</span>
                        <small class="text-muted">Rating < 4.4 atau Fasilitas < 8</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <h3 class="fw-bold mb-4 text-center">Daftar Hotel Berdasarkan Lokasi</h3>
    <div id="hotelList" class="row g-4">
        <?php foreach ($hotels as $hotel): 
            $zona = 'rendah';
            if ($hotel['rating'] >= 4.7 && $hotel['fasilitas'] >= 9) {
                $zona = 'tinggi';
            } elseif ($hotel['rating'] >= 4.4 && $hotel['fasilitas'] >= 8) {
                $zona = 'sedang';
            }
        ?>
        <div class="col-md-6 col-lg-4 hotel-item" 
             data-name="<?= strtolower(htmlspecialchars($hotel['name'])) ?>"
             data-area="<?= htmlspecialchars($hotel['area']) ?>"
             data-rating="<?= $hotel['rating'] ?>"
             data-price="<?= $hotel['harga'] ?>"
             data-distance="<?= $hotel['jarak'] ?>">
            <div class="card area-card h-100 shadow-sm">
                <div class="position-relative">
                    <img src="<?= htmlspecialchars($hotel['image_1']) ?>" 
                         class="card-img-top" 
                         style="height: 200px; object-fit: cover;"
                         alt="<?= htmlspecialchars($hotel['name']) ?>">
                    <span class="position-absolute top-0 end-0 m-2 zona-badge zona-<?= $zona ?>">
                        <?= ucfirst($zona) ?>
                    </span>
                </div>
                <div class="card-body">
                    <h5 class="card-title"><?= htmlspecialchars($hotel['name']) ?></h5>
                    <p class="text-muted mb-2">
                        <i class="fas fa-map-marker-alt me-1"></i> 
                        <?= htmlspecialchars($hotel['area']) ?>
                    </p>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span>
                            <i class="fas fa-star text-warning"></i> 
                            <strong><?= number_format($hotel['rating'], 1) ?></strong>
                        </span>
                        <span class="badge bg-primary">
                            <i class="fas fa-concierge-bell me-1"></i> 
                            <?= $hotel['fasilitas'] ?>/10
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-success fw-bold">
                            Rp <?= number_format($hotel['harga'], 0, ',', '.') ?>rb
                        </span>
                        <span class="text-muted small">
                            <i class="fas fa-road"></i> <?= $hotel['jarak'] ?> km
                        </span>
                    </div>
                </div>
                <div class="card-footer bg-white border-0">
                    <a href="detail.php?id=<?= $hotel['id'] ?>" class="btn btn-sm w-100" 
                       style="background: var(--primary); color: white;">
                        <i class="fas fa-info-circle me-1"></i> Detail Hotel
                    </a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// Inisialisasi peta
const map = L.map('map').setView([-6.2, 106.8], 11);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap contributors'
}).addTo(map);

// Data hotel
const hotels = <?= json_encode($hotels) ?>;

// Tambahkan marker untuk setiap hotel
hotels.forEach(hotel => {
    let zona = 'rendah';
    let color = '#ef4444';

    // --- LOGIKA ZONASI (TIDAK BERUBAH) ---
    // (Gunakan rating dan fasilitas untuk menentukan warna marker)
    if (hotel.rating >= 4.7 && hotel.fasilitas >= 9) {
        zona = 'tinggi';
        color = '#22c55e';
    } else if (hotel.rating >= 4.4 && hotel.fasilitas >= 8) {
        zona = 'sedang';
        color = '#f59e0b';
    }
    
    // --- PERBAIKAN PENTING DI SINI ---
    // Gunakan hotel.latitude dan hotel.longitude
    // Pastikan data DB sudah dikonversi ke tipe Float/Number jika perlu
    
    const marker = L.circleMarker([hotel.latitude, hotel.longitude], {
        radius: 8,
        fillColor: color,
        color: '#fff',
        weight: 2,
        opacity: 1,
        fillOpacity: 0.8
    }).addTo(map);
    
    // --- POPUP (Ditambahkan data harga dan zona yang sesuai) ---
    marker.bindPopup(`
        <strong>${hotel.name}</strong><br>
        <small>${hotel.area} | Zona: ${zona.toUpperCase()}</small><br>
        <i class="fas fa-star text-warning"></i> ${hotel.rating} Rating<br>
        Rp ${hotel.harga}rb/malam
    `);
});



// Search
document.getElementById('searchInput').addEventListener('input', function(e) {
    const search = e.target.value.toLowerCase();
    document.querySelectorAll('.hotel-item').forEach(item => {
        const name = item.dataset.name;
        const area = item.dataset.area.toLowerCase();
        if (name.includes(search) || area.includes(search)) {
            item.style.display = 'block';
        } else {
            item.style.display = 'none';
        }
    });
});

// Sort
document.getElementById('sortSelect').addEventListener('change', function(e) {
    const sortBy = e.target.value;
    const container = document.getElementById('hotelList');
    const items = Array.from(document.querySelectorAll('.hotel-item'));
    
    items.sort((a, b) => {
        switch(sortBy) {
            case 'rating':
                return parseFloat(b.dataset.rating) - parseFloat(a.dataset.rating);
            case 'price_low':
                return parseFloat(a.dataset.price) - parseFloat(b.dataset.price);
            case 'price_high':
                return parseFloat(b.dataset.price) - parseFloat(a.dataset.price);
            case 'distance':
                return parseFloat(a.dataset.distance) - parseFloat(b.dataset.distance);
            default:
                return a.dataset.name.localeCompare(b.dataset.name);
        }
    });
    
    items.forEach(item => container.appendChild(item));
});
</script>
</body>
</html>