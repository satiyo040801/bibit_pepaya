        </div> <!-- End customer-content-area -->

        <footer class="bg-white py-3 px-4 border-top text-center text-muted small mt-auto">
            <span>&copy; <?= date('Y'); ?> BaleBibit. Portal Akun & Pelacakan Pesanan Pelanggan.</span>
        </footer>
    </div> <!-- End customer-main-wrapper -->

    <!-- Modal Konfirmasi Pembatalan Pesanan Pelanggan (Maks. 10 Menit) -->
    <div class="modal fade" id="modalCancelOrder" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger text-white py-3">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-exclamation-triangle me-2"></i> Batalkan Pesanan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="d-flex align-items-center justify-content-between p-3 bg-danger-subtle rounded-3 border border-danger mb-3">
                        <div>
                            <small class="text-danger fw-semibold d-block">Sisa Waktu Pembatalan Mandiri:</small>
                            <span class="fs-4 fw-bold font-monospace text-danger" id="modalCancelRemainingText">--:--</span>
                        </div>
                        <i class="fas fa-stopwatch text-danger fs-1"></i>
                    </div>

                    <p class="small text-secondary mb-3">
                        Apakah Anda yakin ingin membatalkan pesanan <strong id="modalCancelOrderCodeText" class="text-dark">#BB-...</strong>?
                        <br><span class="text-danger" style="font-size: 0.75rem;">* Pesanan hanya dapat dibatalkan dalam waktu maksimal 10 menit sejak dibuat. Tindakan ini tidak dapat dibatalkan kembali.</span>
                    </p>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Pilih Alasan Pembatalan:</label>
                        <select id="modalCancelReasonSelect" class="form-select form-select-sm" onchange="toggleCustomReason(this.value)">
                            <option value="Ingin mengubah jumlah bibit / paket">Ingin mengubah jumlah bibit / paket</option>
                            <option value="Ingin mengubah alamat pengiriman">Ingin mengubah alamat pengiriman</option>
                            <option value="Ingin mengganti metode pembayaran">Ingin mengganti metode pembayaran</option>
                            <option value="Salah memesan produk">Salah memesan produk</option>
                            <option value="Lainnya">Alasan lainnya...</option>
                        </select>
                    </div>

                    <div class="mb-2" id="customReasonWrapper" style="display: none;">
                        <label class="form-label small fw-semibold">Tuliskan Alasan Anda:</label>
                        <textarea id="modalCancelCustomReason" class="form-control form-control-sm" rows="2" placeholder="Tuliskan keterangan singkat..."></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Kembali</button>
                    <button type="button" class="btn btn-danger btn-sm fw-bold" id="btnConfirmCancelOrder" onclick="executeOrderCancellation()">
                        <i class="fas fa-times-circle me-1"></i> Ya, Batalkan Pesanan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Unggah Bukti Pembayaran (Customer Portal) -->
    <div class="modal fade" id="modalUploadPaymentProof" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-success text-white py-3">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-file-invoice-dollar me-2"></i> Unggah Bukti Transaksi
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                        <span class="text-muted small">Nomor Pesanan:</span>
                        <span class="fs-6 fw-bold font-monospace text-dark" id="modalUploadOrderCodeText">#BB-...</span>
                    </div>

                    <div id="modalUploadQrisNotice" class="alert alert-warning py-2 px-3 small rounded mb-3" style="display: none;">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold"><i class="fas fa-stopwatch me-1"></i> Batas Waktu QRIS:</span>
                            <span class="badge bg-warning text-dark font-monospace fs-6" id="modalUploadTimerDisplay">--:--</span>
                        </div>
                        <div style="font-size: 0.72rem;" class="mt-1 text-muted">
                            Pesanan akan <strong>batal sendiri secara otomatis</strong> jika bukti belum dikirimkan dalam batas waktu 5 menit.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Pilih File Bukti Pembayaran <span class="text-danger">*</span></label>
                        <input type="file" id="modalUploadProofFile" class="form-control form-control-sm" accept="image/*,application/pdf">
                        <div class="form-text small" style="font-size: 0.72rem;">Format: Tangkapan Layar (Screenshot) JPG, PNG, WEBP, atau PDF (Maks. 5 MB)</div>
                    </div>

                    <div id="modalUploadProofPreview" class="text-center my-2" style="display: none;">
                        <img src="" alt="Pratinjau Bukti" class="img-thumbnail" style="max-height: 140px;">
                    </div>

                    <div id="modalUploadStatusAlert" class="mt-2 small" style="display: none;"></div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-success btn-sm fw-bold" id="btnSubmitModalProof" onclick="executeProofUpload()">
                        <i class="fas fa-upload me-1"></i> Kirim Bukti Pembayaran
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle mobile sidebar
        const customerSidebarToggle = document.getElementById('customerSidebarToggle');
        const customerSidebar = document.getElementById('customerSidebar');
        const customerSidebarOverlay = document.getElementById('customerSidebarOverlay');

        if (customerSidebarToggle && customerSidebar && customerSidebarOverlay) {
            customerSidebarToggle.addEventListener('click', () => {
                customerSidebar.classList.toggle('show');
                customerSidebarOverlay.classList.toggle('show');
            });

            customerSidebarOverlay.addEventListener('click', () => {
                customerSidebar.classList.remove('show');
                customerSidebarOverlay.classList.remove('show');
            });
        }

        // --- Logika Timer Pembatalan Pesanan 10 Menit Global di Seluruh Halaman Pelanggan ---
        let activeCancelOrderCode = '';
        let activeCancelTimerSec = 0;
        let activeCancelModalInterval = null;

        function toggleCustomReason(val) {
            const w = document.getElementById('customReasonWrapper');
            if (w) w.style.display = (val === 'Lainnya') ? 'block' : 'none';
        }

        window.openCancelOrderModal = function(orderCode, remainingSec) {
            activeCancelOrderCode = orderCode;
            activeCancelTimerSec = parseInt(remainingSec, 10) || 0;

            const codeText = document.getElementById('modalCancelOrderCodeText');
            if (codeText) codeText.innerText = '#' + orderCode;

            const timeText = document.getElementById('modalCancelRemainingText');
            const btnConfirm = document.getElementById('btnConfirmCancelOrder');

            if (btnConfirm) {
                btnConfirm.disabled = (activeCancelTimerSec <= 0);
                btnConfirm.innerHTML = '<i class="fas fa-times-circle me-1"></i> Ya, Batalkan Pesanan';
            }

            function updateModalTimer() {
                if (activeCancelTimerSec <= 0) {
                    if (timeText) timeText.innerText = '00:00 (Habis)';
                    if (btnConfirm) btnConfirm.disabled = true;
                    if (activeCancelModalInterval) clearInterval(activeCancelModalInterval);
                } else {
                    const m = Math.floor(activeCancelTimerSec / 60);
                    const s = activeCancelTimerSec % 60;
                    if (timeText) timeText.innerText = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
                }
            }

            updateModalTimer();
            if (activeCancelModalInterval) clearInterval(activeCancelModalInterval);
            activeCancelModalInterval = setInterval(() => {
                activeCancelTimerSec--;
                updateModalTimer();
            }, 1000);

            const modalEl = document.getElementById('modalCancelOrder');
            if (modalEl) {
                const modal = new bootstrap.Modal(modalEl);
                modal.show();
            }
        };

        window.executeOrderCancellation = async function() {
            if (!activeCancelOrderCode) return;
            if (activeCancelTimerSec <= 0) {
                alert('Batas waktu pembatalan 10 menit telah berakhir. Pesanan tidak dapat dibatalkan.');
                return;
            }

            const reasonSelect = document.getElementById('modalCancelReasonSelect')?.value || '';
            const customReason = document.getElementById('modalCancelCustomReason')?.value?.trim() || '';
            const finalReason = (reasonSelect === 'Lainnya' && customReason) ? customReason : reasonSelect;

            const btnConfirm = document.getElementById('btnConfirmCancelOrder');
            if (btnConfirm) {
                btnConfirm.disabled = true;
                btnConfirm.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Membatalkan...';
            }

            try {
                const res = await fetch('../api/cancel_order.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        order_code: activeCancelOrderCode,
                        reason: finalReason
                    })
                });

                const data = await res.json();
                if (data.success) {
                    alert(data.message || 'Pesanan berhasil dibatalkan.');
                    location.reload();
                } else {
                    alert(data.message || 'Gagal membatalkan pesanan.');
                    if (btnConfirm) {
                        btnConfirm.disabled = false;
                        btnConfirm.innerHTML = '<i class="fas fa-times-circle me-1"></i> Ya, Batalkan Pesanan';
                    }
                }
            } catch (err) {
                console.error(err);
                alert('Terjadi kesalahan koneksi saat membatalkan pesanan.');
                if (btnConfirm) {
                    btnConfirm.disabled = false;
                    btnConfirm.innerHTML = '<i class="fas fa-times-circle me-1"></i> Ya, Batalkan Pesanan';
                }
            }
        };

        // --- Logika Unggah Bukti Pembayaran Modal di Customer Portal ---
        let activeUploadProofCode = '';
        let activeUploadTimerInterval = null;

        window.openUploadProofModal = function(orderCode, remainingSec) {
            activeUploadProofCode = orderCode;
            const codeEl = document.getElementById('modalUploadOrderCodeText');
            if (codeEl) codeEl.innerText = '#' + orderCode;

            const fileIn = document.getElementById('modalUploadProofFile');
            if (fileIn) fileIn.value = '';
            const prev = document.getElementById('modalUploadProofPreview');
            if (prev) { prev.style.display = 'none'; prev.innerHTML = ''; }
            const st = document.getElementById('modalUploadStatusAlert');
            if (st) { st.style.display = 'none'; st.innerHTML = ''; }

            const notice = document.getElementById('modalUploadQrisNotice');
            const timerTxt = document.getElementById('modalUploadTimerDisplay');
            const submitBtn = document.getElementById('btnSubmitModalProof');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-upload me-1"></i> Kirim Bukti Pembayaran';
            }

            if (activeUploadTimerInterval) clearInterval(activeUploadTimerInterval);

            if (typeof remainingSec !== 'undefined' && remainingSec !== null && remainingSec > 0) {
                let sec = parseInt(remainingSec, 10);
                if (notice) notice.style.display = 'block';

                function updateNoticeTimer() {
                    if (sec <= 0) {
                        if (timerTxt) timerTxt.innerText = '00:00 (Habis)';
                        if (submitBtn) {
                            submitBtn.disabled = true;
                            submitBtn.innerHTML = '<i class="fas fa-lock me-1"></i> Waktu Habis (Pesanan Batal)';
                        }
                        if (activeUploadTimerInterval) clearInterval(activeUploadTimerInterval);
                    } else {
                        const m = Math.floor(sec / 60);
                        const s = sec % 60;
                        if (timerTxt) timerTxt.innerText = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
                    }
                }

                updateNoticeTimer();
                activeUploadTimerInterval = setInterval(() => {
                    sec--;
                    updateNoticeTimer();
                }, 1000);
            } else if (notice) {
                notice.style.display = 'none';
            }

            const modalEl = document.getElementById('modalUploadPaymentProof');
            if (modalEl) {
                const modal = new bootstrap.Modal(modalEl);
                modal.show();
            }
        };

        const modalFileIn = document.getElementById('modalUploadProofFile');
        if (modalFileIn) {
            modalFileIn.addEventListener('change', function() {
                const prev = document.getElementById('modalUploadProofPreview');
                if (!prev) return;
                if (this.files && this.files[0]) {
                    const f = this.files[0];
                    if (f.type.startsWith('image/')) {
                        const r = new FileReader();
                        r.onload = (e) => {
                            prev.style.display = 'block';
                            prev.innerHTML = `<img src="${e.target.result}" alt="Pratinjau" class="img-thumbnail" style="max-height: 140px;">`;
                        };
                        r.readAsDataURL(f);
                    } else {
                        prev.style.display = 'block';
                        prev.innerHTML = `<span class="badge bg-secondary p-2"><i class="fas fa-file-pdf me-1"></i> ${f.name}</span>`;
                    }
                }
            });
        }

        window.executeProofUpload = async function() {
            if (!activeUploadProofCode) return;
            const fileIn = document.getElementById('modalUploadProofFile');
            if (!fileIn || !fileIn.files || fileIn.files.length === 0) {
                alert('Silakan pilih berkas bukti pembayaran terlebih dahulu.');
                return;
            }

            const file = fileIn.files[0];
            if (file.size > 5 * 1024 * 1024) {
                alert('Ukuran berkas maksimal adalah 5 MB.');
                return;
            }

            const btn = document.getElementById('btnSubmitModalProof');
            const statusBox = document.getElementById('modalUploadStatusAlert');

            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengunggah bukti...';
            }
            if (statusBox) {
                statusBox.style.display = 'block';
                statusBox.className = 'mt-2 p-2 bg-primary-subtle text-primary border border-primary rounded small';
                statusBox.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengunggah berkas bukti pembayaran...';
            }

            const fd = new FormData();
            fd.append('order_code', activeUploadProofCode);
            fd.append('proof_file', file);

            try {
                const res = await fetch('../api/payment_proof.php', {
                    method: 'POST',
                    body: fd
                });
                const result = await res.json();

                if (res.ok && result.success) {
                    if (statusBox) {
                        statusBox.className = 'mt-2 p-2 bg-success-subtle text-success border border-success rounded small';
                        statusBox.innerHTML = '<i class="fas fa-check-circle me-1"></i> ' + result.message;
                    }
                    setTimeout(() => location.reload(), 1300);
                } else {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-upload me-1"></i> Kirim Bukti Pembayaran';
                    }
                    if (statusBox) {
                        statusBox.className = 'mt-2 p-2 bg-danger-subtle text-danger border border-danger rounded small';
                        statusBox.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> ' + (result.message || 'Gagal mengunggah bukti.');
                    }
                    if (result && result.is_expired) {
                        setTimeout(() => location.reload(), 2000);
                    }
                }
            } catch (err) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-upload me-1"></i> Kirim Bukti Pembayaran';
                }
                if (statusBox) {
                    statusBox.className = 'mt-2 p-2 bg-danger-subtle text-danger border border-danger rounded small';
                    statusBox.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> Terjadi kesalahan jaringan saat mengunggah.';
                }
            }
        };

        // Live countdown untuk tombol/kartu di halaman riwayat dan detail pesanan
        document.addEventListener('DOMContentLoaded', () => {
            const timerElements = document.querySelectorAll('.cancel-live-timer');
            if (timerElements.length > 0) {
                setInterval(() => {
                    timerElements.forEach(el => {
                        let sec = parseInt(el.getAttribute('data-remaining'), 10);
                        if (isNaN(sec)) return;

                        if (sec > 0) {
                            sec--;
                            el.setAttribute('data-remaining', sec);
                            const m = Math.floor(sec / 60);
                            const s = sec % 60;
                            const formatted = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
                            
                            const textSpan = el.querySelector('.timer-text') || el;
                            if (textSpan) textSpan.innerText = formatted;
                        } else {
                            // Waktu habis: sembunyikan atau ubah tombol
                            el.setAttribute('data-remaining', 0);
                            const wrapper = el.closest('.cancel-wrapper');
                            if (wrapper) {
                                wrapper.innerHTML = '<small class="text-muted d-block" style="font-size: 0.72rem;"><i class="fas fa-clock me-1"></i> Waktu batal habis</small>';
                            } else {
                                el.disabled = true;
                                el.innerHTML = '<i class="fas fa-clock me-1"></i> Waktu Batal Habis';
                            }
                        }
                    });
                }, 1000);
            }

            // Live countdown untuk batas waktu pembayaran QRIS (5 menit otomatis batal)
            const qrisTimers = document.querySelectorAll('.qris-live-timer');
            if (qrisTimers.length > 0) {
                setInterval(() => {
                    qrisTimers.forEach(el => {
                        let sec = parseInt(el.getAttribute('data-remaining'), 10);
                        if (isNaN(sec)) return;

                        if (sec > 0) {
                            sec--;
                            el.setAttribute('data-remaining', sec);
                            const m = Math.floor(sec / 60);
                            const s = sec % 60;
                            const formatted = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
                            
                            const textSpan = el.querySelector('.timer-text') || el;
                            if (textSpan) textSpan.innerText = formatted;
                        } else {
                            el.setAttribute('data-remaining', 0);
                            const textSpan = el.querySelector('.timer-text') || el;
                            if (textSpan) textSpan.innerText = '00:00 (Habis)';

                            const orderCode = el.getAttribute('data-order-code');
                            if (orderCode && !el.dataset.expiredTriggered) {
                                el.dataset.expiredTriggered = '1';
                                fetch('../api/check_qris_timeout.php?code=' + encodeURIComponent(orderCode))
                                    .then(() => setTimeout(() => location.reload(), 1500))
                                    .catch(() => {});
                            }
                        }
                    });
                }, 1000);
            }
        });
    </script>
</body>
</html>
