<!-- Pricing Section Component -->
<section id="harga" class="section pricing">
    <div class="container">
        <div class="section-header text-center" data-reveal>
            <h2>Daftar Harga & Paket</h2>
            <p>Bibit pepaya berkualitas unggul siap tanam dengan harga terjangkau.</p>
        </div>

        <div class="pricing-table-wrapper" data-reveal>
            <table class="pricing-table">
                <thead>
                    <tr>
                        <th>Jenis Pilihan</th>
                        <th>Harga Satuan</th>
                        <th>Paket 100 Pohon</th>
                        <th>Status Stok</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($products)): ?>
                        <?php foreach ($products as $p): ?>
                            <?php 
                                $pStock = intval($p['stock'] ?? 0);
                                $pkg100 = intval($p['price']) * 100;
                            ?>
                            <tr>
                                <td data-label="Jenis Pilihan"><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                                <td data-label="Harga Satuan">Rp <?= number_format($p['price'], 0, ',', '.') ?></td>
                                <td data-label="Paket 100 Pohon">
                                    Rp <?= number_format($pkg100, 0, ',', '.') ?>
                                </td>
                                <td data-label="Status Stok" id="pricing-stock-<?= $p['id'] ?>">
                                    <?php if ($pStock > 5): ?>
                                        <span class="badge bg-success-subtle text-success border border-success">Tersedia (<?= $pStock ?>)</span>
                                    <?php elseif ($pStock >= 1 && $pStock <= 5): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning">Stok Menipis (<?= $pStock ?>)</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger">Stok Habis</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Keterangan">
                                    <?= htmlspecialchars(implode(', ', array_map('strip_tags', array_slice($p['features'] ?? [], 0, 2)))) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-3">Belum ada paket harga tersedia.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <div class="promo-box">
                <i class="fas fa-truck-fast"></i>
                <span><strong>PROMO SPESIAL:</strong> Gratis Ongkir untuk wilayah <u>Dames Damai dan Sekitarnya</u></span>
            </div>
        </div>
    </div>
</section>
