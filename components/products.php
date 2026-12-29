<?php
/**
 * Product Section Component with Real-time Stock Display
 * Produk dengan stok habis tetap ditampilkan pada landing page dengan keterangan "STOK HABIS".
 */

$fallbackProducts = [
    [
        'id' => 1,
        'name' => 'Pilihan Hemat',
        'category' => 'Bibit Pepaya California',
        'price' => 2000,
        'stock' => 250,
        'unit' => '/ pohon',
        'badge' => 'Terlaris',
        'is_featured' => 0,
        'features' => ['Bibit pepaya california', 'Tanam Mandiri', 'Bibit siap tanam'],
        'image_url' => 'https://placehold.co/600x400/27ae60/ffffff?text=Pilihan+Hemat'
    ],
    [
        'id' => 2,
        'name' => 'Pilihan Reguler + (jasa Tanam)',
        'category' => 'Bibit Pepaya California',
        'price' => 3000,
        'stock' => 4,
        'unit' => '/ pohon',
        'badge' => 'Rekomendasi',
        'is_featured' => 1,
        'features' => ['Bibit pepaya california', '<strong>Termasuk Jasa Tanam</strong>', 'Bibit siap tanam'],
        'image_url' => 'https://placehold.co/600x400/f39c12/ffffff?text=Pilihan+Reguler'
    ],
    [
        'id' => 3,
        'name' => 'Paket Super California Jumbo',
        'category' => 'Bibit Pepaya California',
        'price' => 5000,
        'stock' => 0,
        'unit' => '/ pohon',
        'badge' => 'Edisi Khusus',
        'is_featured' => 0,
        'features' => ['Bibit indukan super', 'Garansi tumbuh 100%', 'Termasuk pupuk awal'],
        'image_url' => 'https://placehold.co/600x400/e74c3c/ffffff?text=Super+Jumbo'
    ]
];

$products = $fallbackProducts;

// Ambil seluruh produk dari MySQL tanpa menyembunyikan produk yang stoknya habis (stock = 0)
$db = getDBConnection();
if ($db) {
    try {
        $stmt = $db->query("SELECT * FROM produk ORDER BY id ASC");
        $dbProducts = $stmt->fetchAll();
        // Gunakan data database (tetap sinkron dengan Dashboard Admin)
        $products = array_map(function($p) {
            if (is_string($p['features'])) {
                $decoded = json_decode($p['features'], true);
                $p['features'] = is_array($decoded) ? $decoded : explode("\n", $p['features']);
            }
            return $p;
        }, $dbProducts);
    } catch (Exception $e) {
        // Fallback hanya jika query/tabel bermasalah
        $products = $fallbackProducts;
    }
}
?>

<!-- Product Section Component -->
<section id="produk" class="section products">
    <div class="container">
        <div class="section-header text-center" data-reveal>
            <h2>Pilihan Bibit Terbaik</h2>
            <p>Kualitas unggul siap tanam. Informasi ketersediaan stok diperbarui secara real-time dari kebun kami.</p>
        </div>

        <div class="product-grid" id="productGrid" data-reveal data-stagger>
            <?php if (empty($products)): ?>
                <div class="text-center p-5 bg-white rounded-3 shadow-sm border" style="grid-column: 1 / -1;">
                    <i class="fas fa-seedling fs-1 text-muted mb-3"></i>
                    <h4 class="fw-bold text-secondary">Belum Ada Katalog Produk</h4>
                    <p class="text-muted mb-0">Silakan tambahkan produk bibit melalui Dashboard Admin.</p>
                </div>
            <?php else: ?>
                <?php foreach ($products as $product): ?>
                    <?php 
                        $stock = intval($product['stock'] ?? 0);
                        $featuredClass = !empty($product['is_featured']) ? 'featured' : ''; 
                        $btnClass = !empty($product['is_featured']) ? 'btn-primary' : 'btn-secondary';
                        $isOutOfStock = ($stock <= 0);
                        $isLowStock = ($stock >= 1 && $stock <= 5);
                        $imgSrc = $product['image_url'] ?? 'https://placehold.co/600x400/27ae60/ffffff?text=Bibit';
                    ?>
                    <div class="product-card <?= $featuredClass ?> <?= $isOutOfStock ? 'card-out-of-stock' : '' ?>" 
                         id="product-card-<?= $product['id'] ?>" 
                         data-product-id="<?= $product['id'] ?>" 
                         data-product-name="<?= htmlspecialchars($product['name']) ?>"
                         data-featured="<?= !empty($product['is_featured']) ? '1' : '0' ?>"
                         data-stock="<?= $stock ?>">
                        
                        <div class="product-image">
                            <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($product['name']) ?>" loading="lazy">
                            
                            <!-- Ribbon STOK HABIS tetap tampil jelas di gambar jika stok 0 -->
                            <?php if ($isOutOfStock): ?>
                                <span class="stock-ribbon-empty">
                                    <i class="fas fa-times-circle me-1"></i> STOK HABIS
                                </span>
                            <?php endif; ?>

                            <?php if (!empty($product['badge'])): ?>
                                <span class="badge"><?= htmlspecialchars($product['badge']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="product-info">
                            <h3><?= htmlspecialchars($product['name']) ?></h3>
                            <p class="price">Rp <?= number_format($product['price'], 0, ',', '.') ?> <span class="unit"><?= htmlspecialchars($product['unit'] ?? '/ pohon') ?></span></p>

                            <!-- Indikator Manajemen Stok Otomatis -->
                            <div class="stock-indicator mb-3">
                                <?php if ($stock > 5): ?>
                                    <div class="stock-status-badge stock-available">
                                        <i class="fas fa-check-circle me-1"></i> Stok Tersedia: <strong><?= $stock ?></strong> pohon
                                    </div>
                                <?php elseif ($isLowStock): ?>
                                    <div class="stock-status-badge stock-low animate-pulse">
                                        <i class="fas fa-exclamation-triangle me-1"></i> STOK MENIPIS: Sisa <strong><?= $stock ?></strong> unit!
                                    </div>
                                <?php else: ?>
                                    <div class="stock-status-badge stock-empty">
                                        <i class="fas fa-times-circle me-1"></i> STOK HABIS
                                    </div>
                                    <small class="text-danger d-block mt-1 fst-italic">Mohon maaf, stok bibit pepaya saat ini telah habis.</small>
                                <?php endif; ?>
                            </div>

                            <ul class="product-features">
                                <?php foreach ($product['features'] as $feat): ?>
                                    <li><i class="fas fa-check"></i> <?= $feat ?></li>
                                <?php endforeach; ?>
                            </ul>

                            <!-- Tombol Pembelian (Tidak Dihilangkan Saat Habis, Berubah Menjadi "Stok Habis") -->
                            <div class="product-action">
                                <?php if ($isOutOfStock): ?>
                                    <button type="button" class="btn btn-block btn-out-of-stock" aria-disabled="true"
                                            onclick="showStockAlert('Stok Habis', 'Maaf, produk sedang tidak tersedia karena stok habis.', true)">
                                        <i class="fas fa-ban me-1"></i> Stok Habis
                                    </button>
                                <?php else: ?>
                                    <a href="#order" class="btn btn-block <?= $btnClass ?>" onclick="selectProduct('<?= htmlspecialchars($product['name'], ENT_QUOTES) ?>')">
                                        <i class="fas fa-paper-plane me-1"></i> Pesan Sekarang
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</section>
