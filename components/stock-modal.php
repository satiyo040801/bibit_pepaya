<!-- Stock Alert / Confirmation Modal Component -->
<div class="modal fade" id="stockAlertModal" tabindex="-1" aria-labelledby="stockModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 text-center p-4">
            <div id="stockModalIcon" class="mb-3">
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 70px; height: 70px; background: #fff3cd; color: #856404;">
                    <i class="fas fa-exclamation-triangle fs-2"></i>
                </div>
            </div>
            <h4 class="fw-bold mb-2" id="stockModalTitle" style="color: var(--dark);">Pemberitahuan Stok</h4>
            <p class="text-secondary mb-4" id="stockModalMessage">Pesan informasi stok bibit pepaya.</p>
            
            <div class="d-flex justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary px-4 rounded-pill" data-bs-dismiss="modal">Tutup</button>
                <a href="#produk" class="btn btn-primary px-4 rounded-pill" data-bs-dismiss="modal" id="stockModalActionBtn">
                    Pilih Paket Lain
                </a>
            </div>
        </div>
    </div>
</div>

