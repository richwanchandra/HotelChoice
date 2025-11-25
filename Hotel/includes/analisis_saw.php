<?php
// Ambil data hotel dari $hotels (hasil query di index.php)
// Cari min/max untuk tiap kriteria
$harga_min = min(array_column($hotels, 'harga'));         // COST
$fasilitas_max = max(array_column($hotels, 'fasilitas')); // BENEFIT
$jarak_min = min(array_column($hotels, 'jarak'));         // COST
$rating_max = max(array_column($hotels, 'rating'));       // BENEFIT
$pelayanan_max = max(array_column($hotels, 'pelayanan')); // BENEFIT
?>

<!-- includes/analisis_saw.php -->
<section class="container mb-5" id="analisis-saw">
    <div class="analysis-section">
        <h2 class="section-title">Analisis SAW (Simple Additive Weighting)</h2>
        <p class="text-center text-muted mb-4">
            Metode SAW untuk menentukan rekomendasi hotel terbaik di Jakarta Barat
        </p>
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="card-title"><i class="fas fa-info-circle text-primary me-2"></i>Metode SAW</h5>
                        <div class="small">
                            <p>
                                <strong>Simple Additive Weighting (SAW)</strong> adalah metode penjumlahan terbobot yang mencari penjumlahan terbobot dari rating kinerja pada setiap alternatif pada semua atribut.
                            </p>
                            <p class="mb-2"><strong>Rumus Normalisasi:</strong></p>
                            <div class="bg-light p-3 rounded mb-3 text-danger">
                                <code>r_ij = x_ij / max(x_ij) [untuk benefit]</code><br />
                                <code>r_ij = min(x_ij) / x_ij [untuk cost]</code>
                            </div>
                            <p class="mb-2"><strong>Rumus Akhir:</strong></p>
                            <div class="bg-light p-3 rounded mb-2 text-danger">
                                <code>V_i = Σ (w_j * r_ij)</code>
                            </div>
                            <p class="mb-0">
                                Dimana:<br />
                                - V_i = nilai akhir alternatif i<br />
                                - w_j = bobot kriteria j<br />
                                - r_ij = nilai ternormalisasi
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <h5 class="card-title"><i class="fas fa-list text-primary me-2"></i>Kriteria Penilaian</h5>
                        <div class="small">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Kriteria</th>
                                        <th>Jenis</th>
                                        <th>Bobot</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>Harga Kamar (C1)</td>
                                        <td>Cost</td>
                                        <td>0.25</td>
                                    </tr>
                                    <tr>
                                        <td>Fasilitas (C2)</td>
                                        <td>Benefit</td>
                                        <td>0.20</td>
                                    </tr>
                                    <tr>
                                        <td>Jarak ke Pusat Kota (C3)</td>
                                        <td>Cost</td>
                                        <td>0.15</td>
                                    </tr>
                                    <tr>
                                        <td>Rating (C4)</td>
                                        <td>Benefit</td>
                                        <td>0.30</td>
                                    </tr>
                                    <tr>
                                        <td>Pelayanan (C5)</td>
                                        <td>Benefit</td>
                                        <td>0.10</td>
                                    </tr>
                                </tbody>
                            </table>
                            <p class="mb-0 mt-2"><strong>Total Bobot: 1.00</strong></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="container mb-5" id="analisis-saw">
    <div class="analysis-section">
        <!-- ... Penjelasan Analisis SAW ... -->

        <h4 class="mb-3">Data Hotel dan Kriteria</h4>

        <div class="table-responsive mb-4">
            <table class="table table-striped table-bordered">
                <thead class="table-primary">
                    <tr>
                        <th>Alternatif</th>
                        <th>Lokasi</th>
                        <th>Harga Kamar (C1)<br>(ribu rupiah)</th>
                        <th>Fasilitas (C2)<br>(skala 1-10)</th>
                        <th>Jarak (C3)<br>(km)</th>
                        <th>Rating (C4)<br>(bintang)</th>
                        <th>Pelayanan (C5)<br>(skala 1-10)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hotels as $hotel): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
                        <td><?= htmlspecialchars($hotel['area']) ?></td>
                        <td><?= $hotel['harga'] ?></td>
                        <td><?= $hotel['fasilitas'] ?></td>
                        <td><?= $hotel['jarak'] ?></td>
                        <td><?= $hotel['rating'] ?></td>
                        <td><?= $hotel['pelayanan'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h4 class="mb-3">Matriks Ternormalisasi</h4>
        <div class="table-responsive mb-4">
            <table class="table table-striped table-bordered normalized-matrix">
                <thead class="table-primary">
                    <tr>
                        <th>Alternatif</th>
                        <th>Harga Kamar (C1)</th>
                        <th>Fasilitas (C2)</th>
                        <th>Jarak (C3)</th>
                        <th>Rating (C4)</th>
                        <th>Pelayanan (C5)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hotels as $hotel): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($hotel['name']) ?></strong></td>
                        <td><?= number_format($harga_min / $hotel['harga'], 4) ?></td>
                        <td><?= number_format($hotel['fasilitas'] / $fasilitas_max, 4) ?></td>
                        <td><?= number_format($jarak_min / $hotel['jarak'], 4) ?></td>
                        <td><?= number_format($hotel['rating'] / $rating_max, 4) ?></td>
                        <td><?= number_format($hotel['pelayanan'] / $pelayanan_max, 4) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>


