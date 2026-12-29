<!-- Reviews Modal Component -->
<div id="reviewsModal" class="modal">
    <div class="modal-content">
        <span class="close-modal close-reviews-modal">&times;</span>

        <div class="text-center mb-3">
            <h2 class="fw-bold mb-1" style="color: var(--primary);">Ulasan Pelanggan</h2>
            <p class="text-muted small mb-0">Pengalaman nyata dari mitra tani BaleBibit.</p>
        </div>

        <div class="review-actions text-center mb-4">
            <button id="toggleReviewFormBtn" class="btn btn-secondary">
                <i class="fas fa-star"></i> Tulis Ulasan
            </button>
        </div>

        <!-- Review Form Container -->
        <div id="reviewFormContainer" class="review-form-container" style="display: none;">
            <form id="reviewForm" class="review-form" enctype="multipart/form-data">
                <h3 class="fw-bold fs-4 mb-3">Berikan Penilaian Anda</h3>

                <div class="form-group mb-3">
                    <label class="d-block mb-1">Rating Bintang:</label>
                    <div class="star-rating">
                        <input type="radio" id="star5" name="rating" value="5" /><label for="star5" title="5 stars"><i class="fas fa-star"></i></label>
                        <input type="radio" id="star4" name="rating" value="4" /><label for="star4" title="4 stars"><i class="fas fa-star"></i></label>
                        <input type="radio" id="star3" name="rating" value="3" /><label for="star3" title="3 stars"><i class="fas fa-star"></i></label>
                        <input type="radio" id="star2" name="rating" value="2" /><label for="star2" title="2 stars"><i class="fas fa-star"></i></label>
                        <input type="radio" id="star1" name="rating" value="1" /><label for="star1" title="1 star"><i class="fas fa-star"></i></label>
                    </div>
                </div>

                <div class="form-group mb-3">
                    <label for="reviewProduct" class="form-label">Jenis Paket:</label>
                    <select id="reviewProduct" name="product" class="form-select" required
                        oninvalid="this.setCustomValidity('Silakan pilih paket bibit')"
                        oninput="this.setCustomValidity('')">
                        <option value="" disabled selected>Pilih Paket...</option>
                        <?php if (!empty($products)): ?>
                            <?php foreach ($products as $p): ?>
                                <option value="<?= htmlspecialchars($p['name']) ?>">
                                    <?= htmlspecialchars($p['name']) ?> (Rp <?= number_format($p['price'], 0, ',', '.') ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="Pilihan Hemat">Pilihan Hemat (Rp 2.000)</option>
                            <option value="Pilihan Reguler">Pilihan Reguler (Rp 3.000)</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="form-group mb-3">
                    <label for="reviewName" class="form-label">Nama Anda</label>
                    <input type="text" id="reviewName" name="name" class="form-control" required placeholder="Nama Lengkap"
                        oninvalid="this.setCustomValidity('Silakan isi nama Anda')"
                        oninput="this.setCustomValidity('')">
                </div>

                <div class="form-group mb-3">
                    <label for="reviewComment" class="form-label">Ulasan</label>
                    <textarea id="reviewComment" name="comment" class="form-control" rows="3" required
                        placeholder="Ceritakan pengalaman Anda panen bibit kami..."
                        oninvalid="this.setCustomValidity('Silakan isi ulasan Anda')"
                        oninput="this.setCustomValidity('')"></textarea>
                </div>

                <div class="form-group mb-4">
                    <label for="reviewPhoto" class="form-label">Foto Hasil Panen (Opsional)</label>
                    <input type="file" id="reviewPhoto" name="photo" class="form-control" accept="image/*">
                    <div id="photoPreview" class="photo-preview mt-2"></div>
                </div>

                <button type="submit" class="btn btn-primary btn-block w-100" id="submitReviewBtn">
                    Kirim Ulasan
                </button>
            </form>
        </div>

        <!-- Reviews Grid -->
        <div id="reviewsGrid" class="reviews-grid">
            <!-- Dynamic items injected via JS/API -->
        </div>
    </div>
</div>

