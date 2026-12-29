/**
 * BaleBibit Interactive Logic
 * Modern Vanilla JavaScript with Backend API Integration
 */

document.addEventListener('DOMContentLoaded', () => {

    /* --- 1. Sticky Header & ScrollSpy Active Nav Link --- */
    const header = document.getElementById('mainHeader') || document.querySelector('.header');
    const navLinks = document.querySelectorAll('.nav-menu .nav-link');
    const sections = document.querySelectorAll('section[id], footer[id]');

    function handleScroll() {
        const scrollY = window.scrollY;

        if (header) {
            if (scrollY > 40) {
                header.classList.add('scrolled');
            } else {
                header.classList.remove('scrolled');
            }
        }

        // ScrollSpy highlight active menu item
        let currentSectionId = 'home';
        const offset = (header ? header.offsetHeight : 80) + 120;

        sections.forEach(sec => {
            const top = sec.offsetTop - offset;
            if (scrollY >= top) {
                currentSectionId = sec.getAttribute('id');
            }
        });

        navLinks.forEach(link => {
            link.classList.remove('active');
            if (link.getAttribute('href') === '#' + currentSectionId) {
                link.classList.add('active');
            }
        });
    }

    window.addEventListener('scroll', handleScroll, { passive: true });
    handleScroll();

    /* --- 2. Mobile / Tablet Menu Toggle & Overlay --- */
    const mobileToggle = document.getElementById('mobileToggle');
    const navMenu = document.querySelector('.nav-menu');
    const menuOverlay = document.getElementById('menuOverlay');

    function toggleMenu(forceClose = false) {
        if (!navMenu || !menuOverlay) return;
        const shouldOpen = forceClose ? false : !navMenu.classList.contains('active');

        navMenu.classList.toggle('active', shouldOpen);
        menuOverlay.classList.toggle('active', shouldOpen);
        document.body.style.overflow = shouldOpen ? 'hidden' : '';

        if (mobileToggle) {
            mobileToggle.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
            const icon = mobileToggle.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-bars', !shouldOpen);
                icon.classList.toggle('fa-times', shouldOpen);
            }
        }
    }

    if (mobileToggle) mobileToggle.addEventListener('click', () => toggleMenu());
    if (menuOverlay) menuOverlay.addEventListener('click', () => toggleMenu(true));

    /* --- 3. Smooth Scroll Navigation --- */
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            const href = this.getAttribute('href');
            if (href === '#' || href === '') return;

            const target = document.querySelector(href);
            if (target) {
                e.preventDefault();
                if (navMenu && navMenu.classList.contains('active')) {
                    toggleMenu(true);
                }

                const headerHeight = header ? header.offsetHeight : 0;
                const targetPosition = target.getBoundingClientRect().top + window.pageYOffset - headerHeight;
                window.scrollTo({
                    top: targetPosition,
                    behavior: 'smooth'
                });
            }
        });
    });

    /* --- 4. Scroll to Top Button --- */
    const scrollTopBtn = document.getElementById('scrollTop');
    if (scrollTopBtn) {
        window.addEventListener('scroll', () => {
            if (window.scrollY > 300) {
                scrollTopBtn.classList.add('visible');
            } else {
                scrollTopBtn.classList.remove('visible');
            }
        });

        scrollTopBtn.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    /* --- 5. Scroll Reveal Animation --- */
    const revealItems = document.querySelectorAll('[data-reveal]');
    if ('IntersectionObserver' in window) {
        const revealObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('revealed');
                    revealObserver.unobserve(entry.target);
                }
            });
        }, { threshold: 0.15 });

        revealItems.forEach(item => revealObserver.observe(item));
    } else {
        revealItems.forEach(item => item.classList.add('revealed'));
    }

    /* --- 6. Order Calculation & Live Inventory Management --- */
    const productSelect = document.getElementById('productSelect');
    const orderQtyInput = document.getElementById('orderQty');
    const displayTotalEl = document.getElementById('displayTotal');
    const bonusInfoEl = document.getElementById('bonusInfo');
    const stockNotificationBox = document.getElementById('stockNotificationBox');
    const stockWarningMessage = document.getElementById('stockWarningMessage');
    const submitBtn = document.getElementById('submitBtn');
    const submitBtnText = document.getElementById('submitBtnText');
    const stockBadgeHeader = document.getElementById('stockBadgeHeader');

    // Helper: Show Stock Confirmation/Alert Modal
    window.showStockAlert = function(title, message, isError = false) {
        const modalEl = document.getElementById('stockAlertModal');
        if (!modalEl) {
            alert(message);
            return;
        }

        const titleEl = document.getElementById('stockModalTitle');
        const msgEl = document.getElementById('stockModalMessage');
        const iconEl = document.getElementById('stockModalIcon');

        if (titleEl) titleEl.innerText = title;
        if (msgEl) msgEl.innerText = message;

        if (iconEl) {
            if (isError) {
                iconEl.innerHTML = `
                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 70px; height: 70px; background: #fdedec; color: #c0392b;">
                        <i class="fas fa-times-circle fs-1"></i>
                    </div>`;
            } else {
                iconEl.innerHTML = `
                    <div class="rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 70px; height: 70px; background: #fef9e7; color: #b7791f;">
                        <i class="fas fa-exclamation-triangle fs-1"></i>
                    </div>`;
            }
        }

        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            bsModal.show();
        } else {
            alert(message);
        }
    };

    // Live Stock Checker & UI Synchronizer (Tanpa Menghilangkan Tampilan Produk)
    window.fetchLiveStock = async function() {
        try {
            const res = await fetch('api/stock.php?t=' + Date.now());
            const result = await res.json();
            if (result.success && Array.isArray(result.data)) {
                result.data.forEach(prod => {
                    const stock = parseInt(prod.stock, 10) || 0;

                    // 1. Update Product Cards on Landing Page
                    const card = document.getElementById(`product-card-${prod.id}`);
                    if (card) {
                        card.setAttribute('data-stock', stock);
                        const isFeatured = card.getAttribute('data-featured') === '1';
                        const imgContainer = card.querySelector('.product-image');
                        const indicator = card.querySelector('.stock-indicator');
                        const actionWrap = card.querySelector('.product-action');

                        // Update Card Class & Image Ribbon
                        if (stock <= 0) {
                            card.classList.add('card-out-of-stock');
                            if (imgContainer && !imgContainer.querySelector('.stock-ribbon-empty')) {
                                const ribbon = document.createElement('span');
                                ribbon.className = 'stock-ribbon-empty';
                                ribbon.innerHTML = '<i class="fas fa-times-circle me-1"></i> STOK HABIS';
                                imgContainer.appendChild(ribbon);
                            }
                        } else {
                            card.classList.remove('card-out-of-stock');
                            const existingRibbon = imgContainer ? imgContainer.querySelector('.stock-ribbon-empty') : null;
                            if (existingRibbon) existingRibbon.remove();
                        }

                        // Update Stock Indicator Badge
                        if (indicator) {
                            if (stock > 5) {
                                indicator.innerHTML = `<div class="stock-status-badge stock-available"><i class="fas fa-check-circle me-1"></i> Stok Tersedia: <strong>${stock}</strong> pohon</div>`;
                            } else if (stock >= 1 && stock <= 5) {
                                indicator.innerHTML = `<div class="stock-status-badge stock-low animate-pulse"><i class="fas fa-exclamation-triangle me-1"></i> STOK MENIPIS: Sisa <strong>${stock}</strong> unit!</div>`;
                            } else {
                                indicator.innerHTML = `<div class="stock-status-badge stock-empty"><i class="fas fa-times-circle me-1"></i> STOK HABIS</div><small class="text-danger d-block mt-1 fst-italic">Mohon maaf, stok bibit pepaya saat ini telah habis.</small>`;
                            }
                        }

                        // Update Action Button (Selalu tampil: berubah jadi "Stok Habis" jika 0)
                        if (actionWrap) {
                            if (stock <= 0) {
                                actionWrap.innerHTML = `
                                    <button type="button" class="btn btn-block btn-out-of-stock" aria-disabled="true"
                                            onclick="showStockAlert('Stok Habis', 'Maaf, produk sedang tidak tersedia karena stok habis.', true)">
                                        <i class="fas fa-ban me-1"></i> Stok Habis
                                    </button>`;
                            } else {
                                const btnClass = isFeatured ? 'btn-primary' : 'btn-secondary';
                                const safeName = prod.name.replace(/'/g, "\\'");
                                actionWrap.innerHTML = `
                                    <a href="#order" class="btn btn-block ${btnClass}" onclick="selectProduct('${safeName}')">
                                        <i class="fas fa-paper-plane me-1"></i> Pesan Sekarang
                                    </a>`;
                            }
                        }
                    }

                    // 2. Update Pricing Table Stock Status
                    const pricingCell = document.getElementById(`pricing-stock-${prod.id}`);
                    if (pricingCell) {
                        if (stock > 5) {
                            pricingCell.innerHTML = `<span class="badge bg-success-subtle text-success border border-success">Tersedia (${stock})</span>`;
                        } else if (stock >= 1 && stock <= 5) {
                            pricingCell.innerHTML = `<span class="badge bg-warning-subtle text-warning-emphasis border border-warning">Stok Menipis (${stock})</span>`;
                        } else {
                            pricingCell.innerHTML = `<span class="badge bg-danger-subtle text-danger border border-danger">Stok Habis</span>`;
                        }
                    }

                    // 3. Update Dropdown Options in Order Form (Tetap terlihat walau habis)
                    if (productSelect) {
                        for (let opt of productSelect.options) {
                            if (opt.getAttribute('data-id') == prod.id || opt.value === prod.name) {
                                opt.setAttribute('data-stock', stock);
                                opt.disabled = false;
                                if (stock <= 0) {
                                    opt.text = `${prod.name} (Rp ${prod.price.toLocaleString('id-ID')}/pohon) - [STOK HABIS]`;
                                } else if (stock <= 5) {
                                    opt.text = `${prod.name} (Rp ${prod.price.toLocaleString('id-ID')}/pohon) - [STOK MENIPIS: ${stock}]`;
                                } else {
                                    opt.text = `${prod.name} (Rp ${prod.price.toLocaleString('id-ID')}/pohon) - [Stok: ${stock}]`;
                                }
                            }
                        }
                    }
                });

                // Re-evaluate current selected product in form
                handleStockChange();
            }
        } catch (err) {
            console.warn("Live stock sync error:", err);
        }
    };

    // Sinkronkan stok otomatis saat tab kembali aktif atau tiap 15 detik
    window.addEventListener('focus', () => {
        fetchLiveStock();
        if (typeof window.syncCustomerActiveAddress === 'function') {
            window.syncCustomerActiveAddress();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            fetchLiveStock();
            if (typeof window.syncCustomerActiveAddress === 'function') {
                window.syncCustomerActiveAddress();
            }
        }
    });
    setInterval(fetchLiveStock, 15000);

    window.savePendingOrderToStorage = function (extraData = {}) {
        const orderData = {
            name: document.getElementById('name')?.value.trim() || '',
            address: document.getElementById('address')?.value.trim() || '',
            phone: document.getElementById('phone')?.value.trim() || '',
            notes: document.getElementById('orderNotes')?.value.trim() || '',
            product: productSelect ? productSelect.value : '',
            quantity: orderQtyInput ? orderQtyInput.value : '',
            payment: document.getElementById('paymentMethodInput')?.value || 'QRIS',
            ...extraData
        };
        try {
            localStorage.setItem('bb_pending_order', JSON.stringify(orderData));
        } catch (e) {
            console.warn("Storage error", e);
        }
    };

    window.handleRequireLoginOrder = function (productName = '') {
        const extra = productName ? { product: productName } : {};
        window.savePendingOrderToStorage(extra);
        alert("Silakan login terlebih dahulu untuk melanjutkan pemesanan.");
        window.location.href = "login.php?role=customer&redirect=home&msg=" + encodeURIComponent("Silakan login terlebih dahulu untuk melanjutkan pemesanan.");
    };

    window.handleRequireAddressOrder = function () {
        showStockAlert(
            "Alamat Pengiriman Belum Dilengkapi",
            "Pelanggan baru harus melengkapi data alamat pengiriman pada akun terlebih dahulu sebelum dapat membuat pesanan bibit.",
            false
        );
        setTimeout(() => {
            window.location.href = "customer/address.php";
        }, 1500);
    };

    window.selectProduct = function (productName) {
        // Syarat 3: Jika pelanggan menekan tombol Beli atau Pesan tetapi belum login, arahkan ke login
        if (typeof window.isCustomerLoggedIn !== 'undefined' && !window.isCustomerLoggedIn) {
            window.handleRequireLoginOrder(productName);
            return;
        }

        // Syarat: Pelanggan harus melengkapi alamat di akun sebelum membuat pesanan
        if (typeof window.hasCustomerAddress !== 'undefined' && !window.hasCustomerAddress) {
            window.handleRequireAddressOrder();
            return;
        }

        if (!productSelect) return;
        
        let found = false;
        for (let i = 0; i < productSelect.options.length; i++) {
            const opt = productSelect.options[i];
            if (opt.value === productName || opt.text.includes(productName)) {
                const st = parseInt(opt.getAttribute('data-stock'), 10) || 0;
                if (st <= 0) {
                    showStockAlert("Stok Habis", "Maaf, produk sedang tidak tersedia karena stok habis.", true);
                    return;
                }
                productSelect.selectedIndex = i;
                found = true;
                break;
            }
        }

        if (found) {
            handleStockChange();
            calculateTotal();
            if (orderQtyInput && !orderQtyInput.disabled) {
                setTimeout(() => orderQtyInput.focus(), 400);
            }
        }
    };

    function handleStockChange() {
        if (!productSelect) return;
        const selectedOpt = productSelect.options[productSelect.selectedIndex];
        if (!selectedOpt || !selectedOpt.value) {
            if (stockNotificationBox) stockNotificationBox.style.display = 'none';
            if (stockBadgeHeader) stockBadgeHeader.innerText = 'Pilih paket';
            return;
        }

        const stock = parseInt(selectedOpt.getAttribute('data-stock'), 10) || 0;

        if (stock <= 0) {
            // STOK HABIS (0)
            if (stockNotificationBox) {
                stockNotificationBox.style.display = 'block';
                stockNotificationBox.className = 'p-2 mb-3 rounded-2 small bg-danger-subtle text-danger border border-danger';
                stockNotificationBox.innerHTML = '<i class="fas fa-times-circle me-1"></i> <strong>STOK HABIS:</strong> Mohon maaf, stok bibit pepaya saat ini telah habis.';
            }
            if (stockBadgeHeader) {
                stockBadgeHeader.className = 'badge bg-danger';
                stockBadgeHeader.innerText = 'Stok Habis';
            }
            if (orderQtyInput) {
                orderQtyInput.disabled = true;
                orderQtyInput.value = '';
            }
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-50');
            }
            if (submitBtnText) submitBtnText.innerText = 'Stok Habis';
        } else if (stock >= 1 && stock <= 5) {
            // STOK MENIPIS (1-5)
            if (stockNotificationBox) {
                stockNotificationBox.style.display = 'block';
                stockNotificationBox.className = 'p-2 mb-3 rounded-2 small bg-warning-subtle text-warning-emphasis border border-warning';
                stockNotificationBox.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> <strong>STOK MENIPIS:</strong> Perhatian! Stok bibit pepaya hanya tersisa <strong>${stock}</strong> unit. Segera pesan sebelum kehabisan!`;
            }
            if (stockBadgeHeader) {
                stockBadgeHeader.className = 'badge bg-warning text-dark';
                stockBadgeHeader.innerText = `Sisa ${stock} pohon`;
            }
            if (orderQtyInput) {
                orderQtyInput.disabled = false;
                orderQtyInput.max = stock;
            }
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-50');
            }
            if (typeof updateSubmitButtonText === 'function') updateSubmitButtonText();
        } else {
            // STOK TERSEDIA (> 5)
            if (stockNotificationBox) {
                stockNotificationBox.style.display = 'block';
                stockNotificationBox.className = 'p-2 mb-3 rounded-2 small bg-success-subtle text-success border border-success';
                stockNotificationBox.innerHTML = `<i class="fas fa-check-circle me-1"></i> <strong>Stok Tersedia:</strong> Siap kirim (${stock} pohon tersedia di kebun).`;
            }
            if (stockBadgeHeader) {
                stockBadgeHeader.className = 'badge bg-success';
                stockBadgeHeader.innerText = `Tersedia: ${stock}`;
            }
            if (orderQtyInput) {
                orderQtyInput.disabled = false;
                orderQtyInput.removeAttribute('max');
            }
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-50');
            }
            if (typeof updateSubmitButtonText === 'function') updateSubmitButtonText();
        }

        validateQuantityStock();
    }

    function validateQuantityStock() {
        if (!productSelect || !orderQtyInput) return true;
        const selectedOpt = productSelect.options[productSelect.selectedIndex];
        if (!selectedOpt || !selectedOpt.value) return true;

        const stock = parseInt(selectedOpt.getAttribute('data-stock'), 10) || 0;
        let qty = parseInt(orderQtyInput.value, 10);

        if (stock <= 0) {
            if (stockWarningMessage) {
                stockWarningMessage.style.display = 'block';
                stockWarningMessage.className = 'text-danger small fw-semibold mt-1';
                stockWarningMessage.innerHTML = '<i class="fas fa-times-circle me-1"></i> Mohon maaf, stok bibit pepaya saat ini telah habis.';
            }
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-50');
            }
            return false;
        }

        if (isNaN(qty) || qty < 10) {
            if (stockWarningMessage) {
                stockWarningMessage.style.display = 'block';
                stockWarningMessage.className = 'text-danger small fw-semibold mt-1';
                stockWarningMessage.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> Minimal pemesanan adalah 10 bibit pepaya.';
            }
            orderQtyInput.classList.add('is-invalid');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-50');
            }
            return false;
        }

        orderQtyInput.classList.remove('is-invalid');

        if (qty > stock) {
            if (stockWarningMessage) {
                stockWarningMessage.style.display = 'block';
                stockWarningMessage.className = 'text-danger small fw-semibold mt-1';
                stockWarningMessage.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> Jumlah pembelian melebihi stok tersedia. Stok saat ini hanya ${stock} unit.`;
            }
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-50');
            }
            return false;
        } else {
            if (stockWarningMessage) stockWarningMessage.style.display = 'none';
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-50');
            }
            return true;
        }
    }

    window.calculateTotal = function () {
        if (!productSelect || !orderQtyInput) return;

        const selectedOption = productSelect.options[productSelect.selectedIndex];
        let price = 0;
        if (selectedOption && selectedOption.getAttribute('data-price')) {
            price = parseInt(selectedOption.getAttribute('data-price'), 10);
        }

        let qty = parseInt(orderQtyInput.value, 10);
        if (isNaN(qty) || qty < 0) qty = 0;

        // Validasi Aturan COD Minimal 30 Bibit (Syarat D)
        if (typeof updateCodAvailability === 'function') {
            updateCodAvailability(qty);
        }

        const subtotal = price * qty;
        const shippingCost = (window.currentShippingData && !window.currentShippingData.is_contact_admin)
            ? (parseInt(window.currentShippingData.shipping_cost, 10) || 0)
            : 0;
        const grandTotal = subtotal + shippingCost;

        const unitPriceEl = document.getElementById('summaryUnitPrice');
        if (unitPriceEl) unitPriceEl.innerText = `Rp ${price.toLocaleString('id-ID')} / pohon`;

        const summaryQtyEl = document.getElementById('summaryQuantity');
        if (summaryQtyEl) summaryQtyEl.innerText = `${qty} pohon`;

        const subtotalEl = document.getElementById('displaySubtotal');
        if (subtotalEl) subtotalEl.innerText = `Rp ${subtotal.toLocaleString('id-ID')}`;

        const shipCostEl = document.getElementById('displayShippingCost');
        if (shipCostEl) {
            shipCostEl.innerText = (window.currentShippingData && window.currentShippingData.formatted_cost)
                ? window.currentShippingData.formatted_cost
                : `Rp ${shippingCost.toLocaleString('id-ID')}`;
        }

        if (displayTotalEl) {
            displayTotalEl.innerText = "Rp " + grandTotal.toLocaleString('id-ID');
        }

        validateQuantityStock();

        // Self-Healing: Jika jumlah bibit sudah sah (>= 10) namun data ongkir masih berstatus "Isi jumlah bibit",
        // seketika minta server hitung ulang ongkir secara akurat.
        if (qty >= 10 && window.currentShippingData && window.currentShippingData.requires_qty) {
            if (shipCostEl) {
                shipCostEl.innerHTML = '<span class="spinner-border spinner-border-sm text-success me-1" style="width: 0.85rem; height: 0.85rem;"></span> Menghitung...';
            }
            if (typeof window.recalculateShippingForQty === 'function') {
                window.recalculateShippingForQty(qty, true);
            }
        }
    };

    // State data kalkulasi ongkos kirim otomatis
    window.currentShippingData = {
        distance_km: 0,
        formatted_distance: '0 km',
        shipping_cost: 0,
        formatted_cost: 'Rp 0',
        is_contact_admin: false,
        tier_label: ''
    };

    let shippingDebounceTimer = null;
    let shippingRequestSeq = 0;
    window.fetchShippingCalculation = async function (address, lat = null, lng = null, explicitQty = null) {
        // Ambil koordinat jika belum disediakan
        if (lat === null || lng === null || isNaN(lat) || isNaN(lng)) {
            const latInput = document.getElementById('orderLat');
            const lngInput = document.getElementById('orderLng');
            if (latInput && latInput.value) lat = parseFloat(latInput.value);
            if (lngInput && lngInput.value) lng = parseFloat(lngInput.value);
        }

        const box = document.getElementById('shippingCostBox');
        const badge = document.getElementById('shippingTierBadge');

        if ((!address || address.trim().length < 3) && (lat === null || isNaN(lat))) {
            if (box) box.style.display = 'none';
            window.currentShippingData = {
                distance_km: 0,
                formatted_distance: '0 km',
                shipping_cost: 0,
                formatted_cost: 'Rp 0',
                is_contact_admin: false,
                tier_label: ''
            };
            calculateTotal();
            return;
        }

        if (box) box.style.display = 'block';
        if (badge) {
            badge.className = 'badge bg-secondary';
            badge.innerText = 'Menghitung Jarak & Ongkir...';
        }

        // Cegah race condition: hanya respons permintaan TERAKHIR yang dipakai
        const requestSeq = ++shippingRequestSeq;
        let qtyVal = 0;
        if (explicitQty !== null && !isNaN(explicitQty) && explicitQty !== '') {
            qtyVal = parseInt(explicitQty, 10);
        } else {
            const currentQtyInput = document.getElementById('orderQty') || orderQtyInput;
            qtyVal = currentQtyInput ? (parseInt(currentQtyInput.value, 10) || 0) : 0;
        }

        try {
            const params = new URLSearchParams({ address: address || '', qty: String(qtyVal) });
            if (lat !== null && !isNaN(lat) && lng !== null && !isNaN(lng)) {
                params.set('lat', String(lat));
                params.set('lng', String(lng));
            }

            const res = await fetch(`api/shipping_cost.php?${params.toString()}`);
            const d = await res.json();
            if (requestSeq !== shippingRequestSeq) return; // respons usang, abaikan

            if (d.success) {
                window.currentShippingData = d;
                if (badge) {
                    badge.className = d.requires_qty
                        ? 'badge bg-secondary'
                        : (d.is_contact_admin ? 'badge bg-warning text-dark' : 'badge bg-success');
                    badge.innerText = d.tier_label || '-';
                }
                const distEl = document.getElementById('shippingDistanceText');
                if (distEl) distEl.innerText = d.formatted_distance;
                const durEl = document.getElementById('shippingDurationText');
                if (durEl) durEl.innerText = d.duration;
                const costEl = document.getElementById('shippingCostText');
                if (costEl) costEl.innerText = d.formatted_cost;
                const noticeEl = document.getElementById('shippingNotice');
                if (noticeEl) {
                    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                    let html = '';
                    if (!d.route_found) {
                        html = `<i class="fas fa-map-marker-alt text-danger me-1"></i> ${esc(d.formula)}`;
                    } else if (d.requires_qty) {
                        html = `<i class="fas fa-seedling text-success me-1"></i> Isi jumlah bibit — ongkir dihitung dari jumlah bibit × jarak.`;
                    } else if (d.is_contact_admin) {
                        html = `<i class="fas fa-info-circle text-warning me-1"></i> ${esc(d.formula)}. Ongkir dikonfirmasi admin ke WhatsApp Anda.`;
                    } else {
                        html = `<i class="fas fa-calculator text-success me-1"></i> Rumus: <strong>${esc(d.formula)}</strong>`;
                    }
                    html += `<br><span class="text-muted"><i class="fas fa-route me-1"></i> Dari Kebun Dames Damai via ${esc(d.provider)}</span>`;
                    noticeEl.innerHTML = html;
                }

                const sumDist = document.getElementById('summaryDistanceText');
                if (sumDist) sumDist.innerText = `Jarak ${d.formatted_distance}`;
                const sumCost = document.getElementById('displayShippingCost');
                if (sumCost) sumCost.innerText = d.formatted_cost;
            }
        } catch (e) {
            console.warn("Shipping cost calculation error:", e);
        }

        // Hitung total akhir pembayaran setelah data ongkir server diterima
        const selOpt = productSelect ? productSelect.options[productSelect.selectedIndex] : null;
        let pr = 0;
        if (selOpt && selOpt.getAttribute('data-price')) {
            pr = parseInt(selOpt.getAttribute('data-price'), 10) || 0;
        }
        const activeQ = parseInt(document.getElementById('orderQty')?.value || 0, 10);
        const sub = pr * activeQ;
        const shp = (window.currentShippingData && !window.currentShippingData.is_contact_admin)
            ? (parseInt(window.currentShippingData.shipping_cost, 10) || 0)
            : 0;
        if (displayTotalEl) {
            displayTotalEl.innerText = "Rp " + (sub + shp).toLocaleString('id-ID');
        }
    };

    // Hitung ulang ongkir saat jumlah bibit berubah (debounce agar tidak membanjiri server)
    let qtyShippingDebounceTimer = null;
    window.recalculateShippingForQty = function (customQty = null, immediate = false) {
        clearTimeout(qtyShippingDebounceTimer);
        const doCalculate = () => {
            const addrEl = document.getElementById('address');
            const latV = document.getElementById('orderLat')?.value;
            const lngV = document.getElementById('orderLng')?.value;
            const addrV = addrEl ? addrEl.value.trim() : '';
            const qtyVal = (customQty !== null && !isNaN(customQty)) 
                ? parseInt(customQty, 10) 
                : (parseInt(document.getElementById('orderQty')?.value || 0, 10) || 0);

            if (addrV.length >= 3 || (latV && lngV)) {
                window.fetchShippingCalculation(
                    addrV, 
                    latV ? parseFloat(latV) : null, 
                    lngV ? parseFloat(lngV) : null, 
                    qtyVal
                );
            }
        };

        if (immediate) {
            doCalculate();
        } else {
            qtyShippingDebounceTimer = setTimeout(doCalculate, 250);
        }
    };

    // Fungsi Penggantian Alamat Terdaftar (Shopee Style)
    window.selectSavedAddress = function (addr) {
        if (!addr) return;

        if (document.getElementById('name') && addr.recipient_name) {
            document.getElementById('name').value = addr.recipient_name;
        }
        if (document.getElementById('phone') && addr.whatsapp) {
            document.getElementById('phone').value = addr.whatsapp;
        }
        if (document.getElementById('address') && addr.full_address_string) {
            document.getElementById('address').value = addr.full_address_string;
        }
        if (document.getElementById('orderLat')) {
            document.getElementById('orderLat').value = addr.latitude || '';
        }
        if (document.getElementById('orderLng')) {
            document.getElementById('orderLng').value = addr.longitude || '';
        }
        if (document.getElementById('selectedAddressId')) {
            document.getElementById('selectedAddressId').value = addr.id || '';
        }

        // Perbarui Card Alamat di UI
        const nameEl = document.getElementById('dispRecipientName');
        if (nameEl) nameEl.innerText = addr.recipient_name || '';
        const phoneEl = document.getElementById('dispRecipientPhone');
        if (phoneEl) phoneEl.innerHTML = `<i class="fab fa-whatsapp text-success me-1"></i>${addr.whatsapp || ''}`;
        const fullEl = document.getElementById('dispFullAddress');
        if (fullEl) fullEl.innerText = addr.full_address_string || '';

        const gpsBadge = document.getElementById('dispGpsBadge');
        if (gpsBadge) {
            if (addr.latitude && addr.longitude) {
                gpsBadge.className = 'badge bg-light text-dark border font-monospace';
                gpsBadge.innerHTML = `<i class="fas fa-crosshairs text-danger me-1"></i> Pin Peta: ${parseFloat(addr.latitude).toFixed(5)}, ${parseFloat(addr.longitude).toFixed(5)}`;
            } else {
                gpsBadge.className = 'badge bg-warning-subtle text-warning border';
                gpsBadge.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> Belum ada pin koordinat`;
            }
        }

        // Tutup modal jika ada
        const modalEl = document.getElementById('changeAddressModal');
        if (modalEl && window.bootstrap && window.bootstrap.Modal) {
            const modalInstance = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            if (modalInstance) modalInstance.hide();
        }

        // Langsung hitung ulang ongkos kirim berdasarkan alamat dan koordinat baru
        window.fetchShippingCalculation(addr.full_address_string || '', addr.latitude, addr.longitude);
    };

    window.selectSavedAddressByIndex = function (idx) {
        if (window.savedCustomerAddresses && window.savedCustomerAddresses[idx]) {
            window.selectSavedAddress(window.savedCustomerAddresses[idx]);
        }
    };

    // Fungsi Sinkronisasi Alamat & Koordinat GPS dari Akun Pelanggan Aktif
    window.syncCustomerActiveAddress = async function (showNotice = false) {
        if (typeof window.isCustomerLoggedIn !== 'undefined' && !window.isCustomerLoggedIn) return;
        try {
            const res = await fetch('api/customer_address.php');
            const d = await res.json();
            if (d && d.success && d.address) {
                const a = d.address;
                const addrEl = document.getElementById('address');
                const latEl = document.getElementById('orderLat');
                const lngEl = document.getElementById('orderLng');
                const addrIdEl = document.getElementById('selectedAddressId');

                if (addrEl && a.full_address) addrEl.value = a.full_address;
                if (latEl && a.latitude) latEl.value = a.latitude;
                if (lngEl && a.longitude) lngEl.value = a.longitude;
                if (addrIdEl && a.id) addrIdEl.value = a.id;

                const nameEl = document.getElementById('dispRecipientName');
                if (nameEl && a.recipient_name) nameEl.innerText = a.recipient_name;
                const phoneEl = document.getElementById('dispRecipientPhone');
                if (phoneEl && a.whatsapp) phoneEl.innerHTML = `<i class="fab fa-whatsapp text-success me-1"></i>${a.whatsapp}`;
                const fullEl = document.getElementById('dispFullAddress');
                if (fullEl && a.full_address) fullEl.innerText = a.full_address;

                const gpsBadge = document.getElementById('dispGpsBadge');
                if (gpsBadge) {
                    if (a.latitude && a.longitude) {
                        gpsBadge.className = 'badge bg-light text-dark border font-monospace';
                        gpsBadge.innerHTML = `<i class="fas fa-crosshairs text-danger me-1"></i> Pin Peta: ${parseFloat(a.latitude).toFixed(5)}, ${parseFloat(a.longitude).toFixed(5)}`;
                    }
                }

                // Hitung ulang ongkir dengan koordinat baru & kuantitas aktif
                const latVal = a.latitude ? parseFloat(a.latitude) : null;
                const lngVal = a.longitude ? parseFloat(a.longitude) : null;
                const curActiveQty = parseInt(document.getElementById('orderQty')?.value || (orderQtyInput ? orderQtyInput.value : 0), 10) || 0;
                await window.fetchShippingCalculation(a.full_address || addrEl?.value.trim() || '', latVal, lngVal, curActiveQty);

                if (showNotice) {
                    showStockAlert("Alamat Disinkronkan", "Data alamat dan titik koordinat GPS telah berhasil diperbarui dari akun Anda.");
                }
            }
        } catch (e) {
            console.warn("Sync customer address error:", e);
        }
    };

    const addressInput = document.getElementById('address');
    if (addressInput) {
        addressInput.addEventListener('input', () => {
            clearTimeout(shippingDebounceTimer);
            shippingDebounceTimer = setTimeout(() => {
                const latInput = document.getElementById('orderLat');
                const lngInput = document.getElementById('orderLng');
                let manualLat = null;
                let manualLng = null;
                if (latInput && latInput.value) manualLat = parseFloat(latInput.value);
                if (lngInput && lngInput.value) manualLng = parseFloat(lngInput.value);
                const curQ = parseInt(document.getElementById('orderQty')?.value || 0, 10);
                window.fetchShippingCalculation(addressInput.value.trim(), manualLat, manualLng, curQ);
            }, 500);
        });

        // Hitung otomatis saat inisialisasi awal jika alamat sudah terisi dari profil
        const initLat = document.getElementById('orderLat')?.value;
        const initLng = document.getElementById('orderLng')?.value;
        const initQty = parseInt(document.getElementById('orderQty')?.value || 0, 10);
        if (addressInput.value.trim().length >= 3 || (initLat && initLng)) {
            window.fetchShippingCalculation(
                addressInput.value.trim(),
                initLat ? parseFloat(initLat) : null,
                initLng ? parseFloat(initLng) : null,
                initQty
            );
        }
    }

    if (productSelect && orderQtyInput) {
        productSelect.addEventListener('change', () => {
            handleStockChange();
            calculateTotal();
            const curQ = parseInt(orderQtyInput.value, 10) || 0;
            if (curQ >= 10) {
                window.recalculateShippingForQty(curQ, true);
            }
        });

        const handleQtyChange = () => {
            validateQuantityStock();
            calculateTotal();
            window.recalculateShippingForQty();
        };

        orderQtyInput.addEventListener('input', handleQtyChange);
        orderQtyInput.addEventListener('change', handleQtyChange);
        orderQtyInput.addEventListener('blur', handleQtyChange);

        handleStockChange();
        calculateTotal();

        // Syarat 3: Pulihkan data pesanan tertunda jika pelanggan baru selesai login
        function restorePendingOrder() {
            try {
                const saved = localStorage.getItem('bb_pending_order');
                if (!saved) return;
                const data = JSON.parse(saved);
                if (!data) return;

                if (typeof window.isCustomerLoggedIn !== 'undefined' && window.isCustomerLoggedIn) {
                    let restoredCount = 0;

                    if (data.product && productSelect) {
                        for (let i = 0; i < productSelect.options.length; i++) {
                            const opt = productSelect.options[i];
                            if (opt.value === data.product || opt.text.includes(data.product)) {
                                productSelect.selectedIndex = i;
                                restoredCount++;
                                break;
                            }
                        }
                    }
                    if (data.quantity && orderQtyInput) {
                        orderQtyInput.value = data.quantity;
                        restoredCount++;
                    }
                    if (data.name && document.getElementById('name') && !document.getElementById('name').value) {
                        document.getElementById('name').value = data.name;
                        restoredCount++;
                    }
                    if (data.phone && document.getElementById('phone') && !document.getElementById('phone').value) {
                        document.getElementById('phone').value = data.phone;
                        restoredCount++;
                    }
                    // HANYA pulihkan alamat jika alamat di form saat ini benar-benar kosong
                    if (data.address && data.address.trim().length > 0 && document.getElementById('address') && !document.getElementById('address').value.trim()) {
                        document.getElementById('address').value = data.address;
                        restoredCount++;
                    }
                    if (data.notes && document.getElementById('orderNotes') && !document.getElementById('orderNotes').value) {
                        document.getElementById('orderNotes').value = data.notes;
                    }
                    if (data.payment && window.selectPaymentMethod) {
                        window.selectPaymentMethod(data.payment);
                    }

                    handleStockChange();
                    calculateTotal();

                    // Bersihkan pending order setelah dipulihkan
                    localStorage.removeItem('bb_pending_order');

                    // Hitung ongkir untuk alamat yang aktif
                    const activeAddr = document.getElementById('address')?.value.trim();
                    const activeLat = document.getElementById('orderLat')?.value;
                    const activeLng = document.getElementById('orderLng')?.value;
                    if (activeAddr && (activeAddr.length >= 3 || (activeLat && activeLng))) {
                        const restoredQty = parseInt(orderQtyInput?.value || 0, 10);
                        window.fetchShippingCalculation(
                            activeAddr,
                            activeLat ? parseFloat(activeLat) : null,
                            activeLng ? parseFloat(activeLng) : null,
                            restoredQty
                        );
                    }

                    // Scroll halus ke form pemesanan
                    const orderSec = document.getElementById('order');
                    if (orderSec && restoredCount > 0) {
                        setTimeout(() => {
                            orderSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }, 300);
                    }
                }
            } catch (e) {
                console.warn("Restore pending order error:", e);
            }
        }
        restorePendingOrder();
    }

    /* --- Sistem Pembayaran: QRIS & COD Terintegrasi Ongkos Kirim Otomatis --- */
    window.currentActiveOrderCode = '';

    window.updateSubmitButtonText = function () {
        const payment = document.getElementById('paymentMethodInput')?.value || 'QRIS';
        const submitBtnText = document.getElementById('submitBtnText');
        const submitBtnIcon = document.getElementById('submitBtnIcon');
        if (!submitBtnText) return;

        if (payment === 'COD') {
            submitBtnText.innerText = 'Konfirmasi Pesanan COD (Bayar di Tempat)';
            if (submitBtnIcon) submitBtnIcon.className = 'fas fa-truck-fast fs-5';
        } else {
            submitBtnText.innerText = 'Lanjut ke Pembayaran QRIS Manual';
            if (submitBtnIcon) submitBtnIcon.className = 'fas fa-qrcode fs-5';
        }
    };

    window.updateCodAvailability = function (qty) {
        const optCodCard = document.getElementById('optCodCard');
        const radioCod = document.getElementById('radioCod');
        const codBadge = document.getElementById('codBadge');
        const codNoticeAlert = document.getElementById('codNoticeAlert');
        const currentMethod = document.getElementById('paymentMethodInput')?.value || 'QRIS';

        if (!optCodCard || !radioCod) return;

        if (qty >= 30) {
            optCodCard.classList.remove('disabled-cod');
            optCodCard.classList.add('cursor-pointer');
            radioCod.disabled = false;
            if (codBadge) {
                codBadge.className = 'badge bg-success-subtle text-success border border-success';
                codBadge.innerText = 'Tersedia';
            }
            if (codNoticeAlert) {
                codNoticeAlert.className = 'mt-2 p-2 bg-success-subtle text-success border border-success rounded-2 small';
                codNoticeAlert.innerHTML = '<i class="fas fa-check-circle me-1"></i> Memenuhi syarat pembelian COD (Minimal 30 bibit).';
            }
        } else {
            optCodCard.classList.add('disabled-cod');
            optCodCard.classList.remove('cursor-pointer');
            radioCod.disabled = true;
            if (codBadge) {
                codBadge.className = 'badge bg-secondary-subtle text-secondary border';
                codBadge.innerText = 'Min. 30 Bibit';
            }
            if (codNoticeAlert) {
                codNoticeAlert.className = 'mt-2 p-2 bg-warning-subtle text-warning-emphasis border border-warning rounded-2 small';
                codNoticeAlert.innerHTML = '<i class="fas fa-info-circle me-1"></i> Pembayaran COD tersedia untuk pembelian minimal 30 bibit.';
            }
            if (currentMethod === 'COD') {
                selectPaymentMethod('QRIS');
            }
        }
    };

    window.selectPaymentMethod = function (method) {
        const orderQtyInput = document.getElementById('orderQty');
        const qty = parseInt(orderQtyInput?.value || 0, 10);

        // Proteksi Frontend COD Minimal 30 bibit (Syarat D.1)
        if (method === 'COD' && qty < 30) {
            alert('Pembayaran COD (Bayar di Tempat) hanya tersedia untuk pembelian minimal 30 bibit pepaya.');
            return;
        }

        const input = document.getElementById('paymentMethodInput');
        if (input) input.value = method;

        document.querySelectorAll('.payment-option-card').forEach(card => card.classList.remove('active'));

        const radioQris = document.getElementById('radioQris');
        const radioCod = document.getElementById('radioCod');

        if (method === 'COD') {
            document.getElementById('optCodCard')?.classList.add('active');
            if (radioCod) radioCod.checked = true;
        } else {
            document.getElementById('optQrisCard')?.classList.add('active');
            if (radioQris) radioQris.checked = true;
        }

        updateSubmitButtonText();
    };

    window.copyToClipboard = function (text, btnElement) {
        if (!text) return;
        const doSuccess = () => {
            if (!btnElement) return;
            const originalHtml = btnElement.innerHTML;
            btnElement.innerHTML = '<i class="fas fa-check me-1"></i> Tersalin!';
            btnElement.classList.replace('btn-outline-success', 'btn-success');
            setTimeout(() => {
                btnElement.innerHTML = originalHtml;
                btnElement.classList.replace('btn-success', 'btn-outline-success');
            }, 2000);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(doSuccess).catch(() => fallbackCopy(text, doSuccess));
        } else {
            fallbackCopy(text, doSuccess);
        }
    };

    function fallbackCopy(text, cb) {
        const textArea = document.createElement("textarea");
        textArea.value = text;
        textArea.style.position = "fixed";
        textArea.style.left = "-999999px";
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        try {
            document.execCommand('copy');
            if (cb) cb();
        } catch (err) {
            console.error('Fallback copy error:', err);
        }
        document.body.removeChild(textArea);
    }

    // Pratinjau Gambar Bukti Pembayaran
    ['bankProofFile', 'qrisProofFile'].forEach(inputId => {
        const el = document.getElementById(inputId);
        if (!el) return;
        el.addEventListener('change', function () {
            const previewId = (inputId === 'bankProofFile') ? 'bankProofPreview' : 'qrisProofPreview';
            const previewDiv = document.getElementById(previewId);
            if (!previewDiv) return;
            if (this.files && this.files[0]) {
                const file = this.files[0];
                if (file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        previewDiv.style.display = 'block';
                        previewDiv.innerHTML = `<img src="${e.target.result}" alt="Preview" class="img-thumbnail rounded shadow-sm" style="max-height: 140px;">`;
                    };
                    reader.readAsDataURL(file);
                } else {
                    previewDiv.style.display = 'block';
                    previewDiv.innerHTML = `<span class="badge bg-secondary p-2"><i class="fas fa-file-pdf me-1"></i> ${file.name}</span>`;
                }
            }
        });
    });

    // Kirim Bukti Pembayaran via AJAX ke api/payment_proof.php
    window.submitPaymentProof = async function (fileInputId, paymentMethod) {
        const fileInput = document.getElementById(fileInputId);
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
            alert('Silakan pilih file bukti transfer / bukti transaksi terlebih dahulu.');
            return;
        }

        const file = fileInput.files[0];
        if (file.size > 5 * 1024 * 1024) {
            alert('Ukuran file maksimal adalah 5 MB.');
            return;
        }

        const statusEl = document.getElementById('qrisProofStatus');
        const uploadBtn = document.getElementById('uploadQrisProofBtn');

        if (statusEl) {
            statusEl.style.display = 'block';
            statusEl.className = 'mt-2 small text-primary';
            statusEl.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Mengunggah berkas bukti pembayaran...';
        }
        if (uploadBtn) uploadBtn.disabled = true;

        const formData = new FormData();
        formData.append('order_code', window.currentActiveOrderCode);
        formData.append('payment_method', paymentMethod);
        formData.append('proof_file', file);

        try {
            const response = await fetch('api/payment_proof.php', {
                method: 'POST',
                body: formData
            });
            const result = await response.json();

            if (response.ok && result.success) {
                if (typeof window.clearQrisExpiryTimer === 'function') {
                    window.clearQrisExpiryTimer();
                }
                const expiryBox = document.getElementById('qrisExpiryBox');
                if (expiryBox) {
                    expiryBox.style.display = 'block';
                    expiryBox.innerHTML = '<div class="alert alert-success p-2 small mb-0 fw-semibold text-center"><i class="fas fa-check-circle me-1"></i> Bukti transaksi QRIS berhasil dikirim tepat waktu! Status pembayaran kini Menunggu Verifikasi.</div>';
                }
                if (statusEl) {
                    statusEl.className = 'mt-2 p-2 bg-success-subtle text-success border border-success rounded small';
                    statusEl.innerHTML = '<i class="fas fa-check-circle me-1"></i> ' + result.message;
                }
                if (uploadBtn) {
                    uploadBtn.className = 'btn btn-secondary btn-sm w-100 fw-bold disabled';
                    uploadBtn.innerHTML = '<i class="fas fa-check me-1"></i> Bukti Berhasil Dikirim (Menunggu Verifikasi)';
                }
            } else {
                if (result && result.is_expired) {
                    if (typeof window.clearQrisExpiryTimer === 'function') {
                        window.clearQrisExpiryTimer();
                    }
                    const countdownEl = document.getElementById('qrisExpiryCountdown');
                    if (countdownEl) {
                        countdownEl.innerText = '00:00 (Habis)';
                        countdownEl.className = 'badge bg-danger font-monospace fs-6 px-2 py-1';
                    }
                    const expiredAlert = document.getElementById('qrisExpiredAlert');
                    if (expiredAlert) expiredAlert.style.display = 'block';
                    if (uploadBtn) {
                        uploadBtn.disabled = true;
                        uploadBtn.className = 'btn btn-danger btn-sm w-100 fw-bold disabled';
                        uploadBtn.innerHTML = '<i class="fas fa-lock me-1"></i> Waktu Habis - Pesanan Batal';
                    }
                } else if (uploadBtn) {
                    uploadBtn.disabled = false;
                }
                if (statusEl) {
                    statusEl.className = 'mt-2 p-2 bg-danger-subtle text-danger border border-danger rounded small';
                    statusEl.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> ' + (result.message || 'Gagal mengunggah bukti.');
                }
            }
        } catch (err) {
            if (statusEl) {
                statusEl.className = 'mt-2 p-2 bg-danger-subtle text-danger border border-danger rounded small';
                statusEl.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> Kesalahan jaringan saat mengunggah bukti.';
            }
            if (uploadBtn) uploadBtn.disabled = false;
        }
    };

    /* --- 7. Order Submission with Strict Inventory & Payment Routing --- */
    const orderForm = document.getElementById('orderForm');
    if (orderForm) {
        orderForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            // Syarat 3: Jika pelanggan menekan tombol Beli atau Pesan tetapi belum login, arahkan ke login
            if (typeof window.isCustomerLoggedIn !== 'undefined' && !window.isCustomerLoggedIn) {
                window.handleRequireLoginOrder();
                return;
            }

            // Syarat: Pelanggan harus melengkapi alamat di akun sebelum membuat pesanan
            if (typeof window.hasCustomerAddress !== 'undefined' && !window.hasCustomerAddress) {
                window.handleRequireAddressOrder();
                return;
            }

            const name = document.getElementById('name').value.trim();
            const address = document.getElementById('address').value.trim();
            const phone = document.getElementById('phone').value.trim();
            const payment = document.getElementById('paymentMethodInput')?.value || 'QRIS';
            const product = productSelect.value;
            const selectedOption = productSelect.options[productSelect.selectedIndex];
            const productId = selectedOption ? selectedOption.getAttribute('data-id') : 0;
            const currentStock = selectedOption ? parseInt(selectedOption.getAttribute('data-stock'), 10) : 0;
            const qty = parseInt(orderQtyInput.value, 10);

            if (!product || product === "") {
                showStockAlert("Peringatan", "Silakan pilih paket bibit terlebih dahulu.");
                return;
            }

            // Validasi Aturan Ketat COD (Syarat D.1 & D.10)
            if (payment === 'COD' && qty < 30) {
                showStockAlert("Ketentuan COD", "Pembayaran COD (Bayar di Tempat) hanya tersedia untuk pembelian minimal 30 bibit pepaya.");
                return;
            }

            // Validasi Pra-Pembelian: Cek Stok 0
            if (currentStock <= 0) {
                showStockAlert("Stok Habis", "Maaf, produk sedang tidak tersedia karena stok habis.", true);
                return;
            }

            // Validasi Pra-Pembelian: Cek Kelebihan Jumlah
            if (qty > currentStock) {
                showStockAlert("Stok Tidak Cukup", `Jumlah pembelian melebihi stok tersedia. Stok saat ini hanya ${currentStock} unit.`, true);
                return;
            }

            if (!qty || qty < 10) {
                showStockAlert("Minimal Pemesanan", "Mohon maaf, minimal pemesanan bibit pepaya adalah 10 bibit. Silakan tambahkan jumlah pesanan Anda minimal 10 bibit untuk melanjutkan ke pembayaran.", false);
                if (orderQtyInput) {
                    orderQtyInput.focus();
                    orderQtyInput.classList.add('is-invalid');
                }
                return;
            }

            const price = parseInt(selectedOption.getAttribute('data-price'), 10) || 2000;
            const subtotal = price * qty;
            const distanceKm = window.currentShippingData?.distance_km || 0;
            const formattedDist = window.currentShippingData?.formatted_distance || '0 km';
            const shippingCost = (window.currentShippingData && !window.currentShippingData.is_contact_admin) 
                ? (parseInt(window.currentShippingData.shipping_cost, 10) || 0) 
                : 0;
            const grandTotal = subtotal + shippingCost;
            const bonusQty = 0;

            // Tampilkan status loading pada tombol submit
            if (submitBtn) {
                submitBtn.disabled = true;
                if (submitBtnText) submitBtnText.innerText = 'Memproses Pesanan & Memverifikasi Stok...';
            }

            // Simpan ke database via Backend API PHP dengan Locking Stok
            let orderCode = 'BB-' + Date.now();
            let isOrderSuccess = false;
            let finalTotal = grandTotal;
            let finalShippingCost = shippingCost;
            let finalDistanceKm = distanceKm;
            window.lastOrderShippingContactAdmin = !!(window.currentShippingData && window.currentShippingData.is_contact_admin);

            try {
                const orderLatVal = document.getElementById('orderLat')?.value || '';
                const orderLngVal = document.getElementById('orderLng')?.value || '';
                const addressIdVal = document.getElementById('selectedAddressId')?.value || '';

                const response = await fetch('api/order.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        name: name,
                        address: address,
                        phone: phone,
                        product: product,
                        product_id: productId,
                        quantity: qty,
                        payment: payment,
                        notes: document.getElementById('orderNotes')?.value || '',
                        latitude: orderLatVal,
                        longitude: orderLngVal,
                        address_id: addressIdVal
                    })
                });
                const result = await response.json();

                if (!response.ok || !result.success) {
                    // Penanganan Validasi Login Sisi Server (Syarat 3 & 6)
                    if (response.status === 401 || result.require_login) {
                        if (submitBtn) submitBtn.disabled = false;
                        updateSubmitButtonText();
                        window.handleRequireLoginOrder();
                        return;
                    }

                    // Penanganan Validasi Wajib Isi Alamat Akun Terlebih Dahulu
                    if (result.require_address) {
                        if (submitBtn) submitBtn.disabled = false;
                        updateSubmitButtonText();
                        showStockAlert("Alamat Belum Dilengkapi", result.message || "Silakan lengkapi alamat di akun Anda terlebih dahulu sebelum membuat pesanan.", false);
                        setTimeout(() => {
                            window.location.href = 'customer/address.php';
                        }, 1500);
                        return;
                    }

                    // Penanganan Kegagalan Stok / Aturan COD / Minimal Pemesanan dari Backend
                    if (result.stock_status === 'under_minimum') {
                        showStockAlert("Minimal Pemesanan", result.message || "Mohon maaf, minimal pemesanan bibit pepaya adalah 10 bibit.", false);
                    } else if (result.stock_status === 'habis') {
                        showStockAlert("Stok Habis", "Mohon maaf, stok bibit pepaya saat ini telah habis.", true);
                    } else if (result.stock_status === 'kurang') {
                        showStockAlert("Stok Tidak Mencukupi", result.message, true);
                    } else {
                        showStockAlert("Gagal Memproses", result.message || "Gagal membuat pesanan.");
                    }
                    if (submitBtn) submitBtn.disabled = false;
                    updateSubmitButtonText();
                    fetchLiveStock();
                    return;
                }

                if (result.success && result.order_code) {
                    // Server adalah sumber kebenaran harga (jumlah bibit x jarak dihitung ulang di backend)
                    orderCode = result.order_code;
                    finalTotal = (typeof result.total_price === 'number') ? result.total_price : grandTotal;
                    finalShippingCost = (typeof result.shipping_cost === 'number') ? result.shipping_cost : shippingCost;
                    finalDistanceKm = (result.distance_km !== undefined && result.distance_km !== null) ? result.distance_km : distanceKm;
                    if (result.is_contact_admin) finalShippingCost = 0;
                    window.lastOrderShippingContactAdmin = !!result.is_contact_admin;
                    isOrderSuccess = true;
                }
            } catch (err) {
                console.warn("Backend order sync error, continuing to local fallback:", err);
                isOrderSuccess = true;
            }

            if (submitBtn) {
                submitBtn.disabled = false;
                updateSubmitButtonText();
            }

            // Simpan kode pesanan aktif untuk form upload bukti
            window.currentActiveOrderCode = orderCode;

            // Update Stok Tampilan Secara Real-time tanpa reload
            fetchLiveStock();

            // Bangun pesan konfirmasi WhatsApp sesuai metode pembayaran yang dipilih (QRIS & COD)
            let message = '';
            let waBtnText = 'Konfirmasi ke WhatsApp Admin';

            if (payment === 'COD') {
                message = `Halo BaleBibit, saya telah memesan bibit pepaya dengan metode *COD (Bayar di Tempat)*.%0A%0A`;
                message += `*Data Pemesan:*%0A`;
                message += `• Kode Pesanan: *${orderCode}*%0A`;
                message += `• Nama: ${name}%0A`;
                message += `• No. HP: ${phone}%0A`;
                message += `• Alamat Pengiriman: ${address}%0A%0A`;
                message += `*Rincian Tagihan:*%0A`;
                message += `• Paket: ${product}%0A`;
                message += `• Jumlah: ${qty} pohon%0A`;
                message += `• Subtotal Produk: Rp ${subtotal.toLocaleString('id-ID')}%0A`;
                message += `• Jarak Pengiriman: ${finalDistanceKm} km%0A`;
                message += `• Ongkos Kirim: ${finalShippingCost > 0 ? 'Rp ' + finalShippingCost.toLocaleString('id-ID') : 'Konfirmasi Admin'}%0A`;
                message += `• *Total Pembayaran COD: Rp ${finalTotal.toLocaleString('id-ID')}*%0A`;
                message += `• Metode: COD (Bayar di Tempat - Syarat Min. 30 Bibit Terpenuhi)%0A%0A`;
                message += `Mohon konfirmasi pesanan dan informasi jadwal pengirimannya. Terima kasih! 🌱`;
                waBtnText = 'Hubungi WA Admin untuk Jadwal Kirim';
            } else {
                // QRIS Manual (GoPay Merchant)
                message = `Halo BaleBibit, saya telah melakukan pemesanan via *QRIS Manual*.%0A%0A`;
                message += `*Data Pemesan:*%0A`;
                message += `• Kode Pesanan: *${orderCode}*%0A`;
                message += `• Nama: ${name}%0A`;
                message += `• No. HP: ${phone}%0A`;
                message += `• Alamat Pengiriman: ${address}%0A%0A`;
                message += `*Rincian Tagihan:*%0A`;
                message += `• Paket: ${product}%0A`;
                message += `• Jumlah: ${qty} pohon%0A`;
                message += `• Subtotal Produk: Rp ${subtotal.toLocaleString('id-ID')}%0A`;
                message += `• Jarak Pengiriman: ${finalDistanceKm} km%0A`;
                message += `• Ongkos Kirim: ${finalShippingCost > 0 ? 'Rp ' + finalShippingCost.toLocaleString('id-ID') : 'Konfirmasi Admin'}%0A`;
                message += `• *Total Pembayaran QRIS: Rp ${finalTotal.toLocaleString('id-ID')}*%0A`;
                message += `• Metode: QRIS (GoPay Merchant - MUHAMMAD JAMALULLAIL)%0A%0A`;
                message += `Berikut saya lampirkan bukti transaksi pembayarannya. Mohon segera diverifikasi. Terima kasih! 🌱`;
                waBtnText = 'Konfirmasi ke WA & Kirim Bukti QRIS';
            }

            const waLink = `https://wa.me/6285955347125?text=${message}`;

            // Tampilkan Unified Payment Modal
            const paymentModal = document.getElementById('paymentModal');
            if (paymentModal) {
                document.getElementById('paymentOrderCode').innerText = orderCode;
                document.getElementById('paymentProductName').innerText = product;
                document.getElementById('paymentQtyBonus').innerText = `${qty} pohon`;
                
                const pSubtotalEl = document.getElementById('paymentSubtotal');
                if (pSubtotalEl) pSubtotalEl.innerText = "Rp " + subtotal.toLocaleString('id-ID');
                
                const pDistEl = document.getElementById('paymentDistanceText');
                if (pDistEl) pDistEl.innerText = `${finalDistanceKm} km`;

                const pShipEl = document.getElementById('paymentShippingCostText');
                if (pShipEl) pShipEl.innerText = window.lastOrderShippingContactAdmin
                    ? 'Konfirmasi Admin'
                    : "Rp " + Number(finalShippingCost || 0).toLocaleString('id-ID');

                document.getElementById('paymentTotalAmount').innerText = "Rp " + finalTotal.toLocaleString('id-ID');
                
                const methodBadge = document.getElementById('paymentMethodBadge');
                if (methodBadge) methodBadge.innerText = payment;

                // Toggle View Sesuai Metode (Hanya QRIS & COD)
                const viewBank = document.getElementById('viewTransferBank');
                const viewQris = document.getElementById('viewQris');
                const viewCod = document.getElementById('viewCod');
                const modalTitle = document.getElementById('paymentModalTitle');
                const modalSubtitle = document.getElementById('paymentModalSubtitle');

                if (viewBank) viewBank.style.display = 'none';
                if (viewQris) viewQris.style.display = (payment === 'QRIS') ? 'block' : 'none';
                if (viewCod) {
                    viewCod.style.display = (payment === 'COD') ? 'block' : 'none';
                    const codTotalText = document.getElementById('codTotalText');
                    if (codTotalText) codTotalText.innerText = "Rp " + finalTotal.toLocaleString('id-ID');
                }

                if (payment === 'COD') {
                    if (modalTitle) modalTitle.innerText = 'Pesanan COD Dikonfirmasi';
                    if (modalSubtitle) modalSubtitle.innerText = 'Bibit siap disiapkan. Pembayaran sebesar Rp ' + finalTotal.toLocaleString('id-ID') + ' dilakukan secara tunai saat pengiriman.';
                } else {
                    if (modalTitle) modalTitle.innerText = 'Pembayaran via QRIS';
                    if (modalSubtitle) modalSubtitle.innerText = 'Scan kode QRIS di bawah lalu bayar tepat Rp ' + finalTotal.toLocaleString('id-ID') + ' dan unggah bukti transaksi Anda.';
                }

                const confirmWaBtn = document.getElementById('paymentConfirmWaBtn');
                const waBtnTextEl = document.getElementById('paymentWaBtnText');
                if (confirmWaBtn) confirmWaBtn.href = waLink;
                if (waBtnTextEl) waBtnTextEl.innerText = waBtnText;

                paymentModal.style.display = 'block';
                paymentModal.classList.add('show');
                document.body.style.overflow = 'hidden';

                // Jalankan timer batas waktu pembatalan 10 menit (600 detik)
                startPaymentCancelTimer(600, orderCode);

                // Jika metode pembayaran QRIS, jalankan batas waktu 5 menit (300 detik) otomatis batal
                if (payment === 'QRIS' && typeof window.startQrisExpiryTimer === 'function') {
                    window.startQrisExpiryTimer(300, orderCode);
                }
            } else {
                window.open(waLink, '_blank');
            }

            orderForm.reset();
            calculateTotal();
            handleStockChange();
        });
    }

    // Inisialisasi pengecekan stok live saat halaman pertama kali dimuat
    fetchLiveStock();

    /* --- Payment Modal Close Handlers --- */
    const paymentModal = document.getElementById('paymentModal');
    const closePaymentModalBtn = document.getElementById('closePaymentModalBtn');
    const closePaymentBtn = document.getElementById('closePaymentBtn');

    function closePaymentModal() {
        if (!paymentModal) return;
        paymentModal.style.display = 'none';
        paymentModal.classList.remove('show');
        document.body.style.overflow = '';
    }

    if (closePaymentModalBtn) closePaymentModalBtn.addEventListener('click', closePaymentModal);
    if (closePaymentBtn) closePaymentBtn.addEventListener('click', closePaymentModal);
    window.addEventListener('click', (e) => {
        if (e.target === paymentModal) closePaymentModal();
    });

    /* --- Fitur Pembatalan Pesanan 10 Menit di Modal Pembayaran --- */
    let paymentCancelTimerInterval = null;

    function startPaymentCancelTimer(seconds, code) {
        if (paymentCancelTimerInterval) clearInterval(paymentCancelTimerInterval);
        
        const countdownEl = document.getElementById('paymentCancelCountdown');
        const cancelBtn = document.getElementById('btnCancelOrderInModal');
        const cancelBox = document.getElementById('paymentCancelBox');
        const expiredNote = document.getElementById('paymentCancelExpiredNote');

        if (!countdownEl || !cancelBtn) return;
        if (cancelBox) cancelBox.style.display = 'block';
        if (expiredNote) expiredNote.style.display = 'none';
        cancelBtn.disabled = false;
        cancelBtn.style.display = 'inline-block';

        let remaining = parseInt(seconds, 10) || 600; // 10 menit = 600 detik

        function updateDisplay() {
            const m = Math.floor(remaining / 60);
            const s = remaining % 60;
            countdownEl.innerText = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        }

        updateDisplay();

        paymentCancelTimerInterval = setInterval(() => {
            remaining--;
            if (remaining <= 0) {
                clearInterval(paymentCancelTimerInterval);
                countdownEl.innerText = '00:00';
                cancelBtn.disabled = true;
                cancelBtn.style.display = 'none';
                if (expiredNote) expiredNote.style.display = 'block';
            } else {
                updateDisplay();
            }
        }, 1000);
    }

    /* --- Fitur Batas Waktu Pembayaran QRIS 5 Menit Otomatis Batal --- */
    let qrisExpiryTimerInterval = null;

    window.clearQrisExpiryTimer = function() {
        if (qrisExpiryTimerInterval) {
            clearInterval(qrisExpiryTimerInterval);
            qrisExpiryTimerInterval = null;
        }
    };

    window.startQrisExpiryTimer = function(seconds, code) {
        window.clearQrisExpiryTimer();

        const countdownEl = document.getElementById('qrisExpiryCountdown');
        const expiryBox = document.getElementById('qrisExpiryBox');
        const expiredAlert = document.getElementById('qrisExpiredAlert');
        const uploadBtn = document.getElementById('uploadQrisProofBtn');
        const proofInput = document.getElementById('qrisProofFile');

        if (!countdownEl) return;
        if (expiryBox) expiryBox.style.display = 'block';
        if (expiredAlert) expiredAlert.style.display = 'none';
        if (uploadBtn) {
            uploadBtn.disabled = false;
            uploadBtn.classList.remove('disabled');
            uploadBtn.innerHTML = '<i class="fas fa-upload me-1"></i> Kirim Bukti Pembayaran QRIS';
        }
        if (proofInput) proofInput.disabled = false;

        let remaining = parseInt(seconds, 10) || 300; // 5 menit = 300 detik

        function updateQrisDisplay() {
            const m = Math.floor(remaining / 60);
            const s = remaining % 60;
            countdownEl.innerText = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        }

        updateQrisDisplay();

        qrisExpiryTimerInterval = setInterval(async () => {
            remaining--;
            if (remaining <= 0) {
                window.clearQrisExpiryTimer();
                countdownEl.innerText = '00:00 (Batal Otomatis)';
                countdownEl.className = 'badge bg-danger font-monospace fs-6 px-2 py-1';
                if (expiredAlert) expiredAlert.style.display = 'block';
                if (uploadBtn) {
                    uploadBtn.disabled = true;
                    uploadBtn.className = 'btn btn-danger btn-sm w-100 fw-bold disabled';
                    uploadBtn.innerHTML = '<i class="fas fa-times-circle me-1"></i> Waktu Habis - Pesanan Batal Otomatis';
                }
                if (proofInput) proofInput.disabled = true;

                // Kirim sinyal auto-cancel ke server
                const targetCode = code || window.currentActiveOrderCode || '';
                if (targetCode) {
                    try {
                        await fetch('api/check_qris_timeout.php?code=' + encodeURIComponent(targetCode));
                    } catch (e) {}
                }

                const headerBadge = document.getElementById('paymentHeaderBadge');
                if (headerBadge) {
                    headerBadge.className = 'badge bg-danger-subtle text-danger border border-danger px-3 py-2 rounded-pill fw-semibold mb-2';
                    headerBadge.innerHTML = '<i class="fas fa-times-circle me-1"></i> Pesanan Batal Otomatis (Waktu QRIS Habis)';
                }
            } else {
                updateQrisDisplay();
            }
        }, 1000);
    };

    window.cancelActiveOrderFromModal = async function() {
        const orderCode = window.currentActiveOrderCode || document.getElementById('paymentOrderCode')?.innerText?.trim();
        if (!orderCode || orderCode === '-') {
            alert('Nomor pesanan tidak valid.');
            return;
        }

        const confirmCancel = confirm(`Apakah Anda yakin ingin membatalkan pesanan #${orderCode}?\n\nPembatalan hanya dapat dilakukan dalam waktu 10 menit sejak pesanan dibuat.`);
        if (!confirmCancel) return;

        const reason = prompt('Alasan pembatalan (opsional):', 'Ingin mengubah data pesanan');
        if (reason === null) return;

        const btn = document.getElementById('btnCancelOrderInModal');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Memproses pembatalan...';
        }

        try {
            const res = await fetch('api/cancel_order.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_code: orderCode, reason: reason })
            });
            const data = await res.json();

            if (data.success) {
                if (paymentCancelTimerInterval) clearInterval(paymentCancelTimerInterval);

                const badge = document.getElementById('paymentHeaderBadge');
                const title = document.getElementById('paymentModalTitle');
                const subtitle = document.getElementById('paymentModalSubtitle');
                const viewQris = document.getElementById('viewQris');
                const viewCod = document.getElementById('viewCod');
                const waBtn = document.getElementById('paymentConfirmWaBtn');
                const cancelBox = document.getElementById('paymentCancelBox');

                if (viewQris) viewQris.style.display = 'none';
                if (viewCod) viewCod.style.display = 'none';
                if (waBtn) waBtn.style.display = 'none';

                if (data.order_status === 'Menunggu Konfirmasi Pembatalan') {
                    if (badge) {
                        badge.className = 'badge bg-warning text-dark border border-warning px-3 py-2 rounded-pill fw-semibold mb-2';
                        badge.innerHTML = '<i class="fas fa-hourglass-half me-1"></i> Menunggu Konfirmasi Pembatalan';
                    }
                    if (title) title.innerText = 'Pengajuan Pembatalan Terkirim';
                    if (subtitle) subtitle.innerText = `Pengajuan pembatalan pesanan #${orderCode} sedang menunggu persetujuan Admin BaleBibit.`;
                    if (cancelBox) {
                        cancelBox.className = 'alert alert-warning p-3 rounded-3 mb-3 text-center border border-warning';
                        cancelBox.innerHTML = `<strong><i class="fas fa-hourglass-half me-1 text-warning"></i> Pengajuan pembatalan Anda telah dikirim ke Admin.</strong><br><small class="text-secondary">Mohon menunggu proses konfirmasi dari admin toko kami.</small>`;
                    }
                    alert(data.message || `Pengajuan pembatalan pesanan #${orderCode} berhasil dikirim dan menunggu konfirmasi admin.`);
                } else {
                    if (badge) {
                        badge.className = 'badge bg-danger text-white border border-danger px-3 py-2 rounded-pill fw-semibold mb-2';
                        badge.innerHTML = '<i class="fas fa-times-circle me-1"></i> Pesanan Telah Dibatalkan';
                    }
                    if (title) title.innerText = 'Pesanan Berhasil Dibatalkan';
                    if (subtitle) subtitle.innerText = `Pesanan #${orderCode} telah dibatalkan atas permintaan Anda.`;
                    if (cancelBox) {
                        cancelBox.className = 'alert alert-danger p-3 rounded-3 mb-3 text-center';
                        cancelBox.innerHTML = `<strong><i class="fas fa-info-circle me-1"></i> Pesanan ini telah resmi dibatalkan.</strong><br><small class="text-secondary">Anda dapat melakukan pemesanan baru kapan saja.</small>`;
                    }
                    alert(data.message || `Pesanan #${orderCode} berhasil dibatalkan.`);
                }
                fetchLiveStock();
            } else {
                alert(data.message || 'Gagal membatalkan pesanan.');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-times-circle me-1"></i> Batalkan Pesanan Ini';
                }
            }
        } catch (err) {
            console.error(err);
            alert('Terjadi kesalahan koneksi saat membatalkan pesanan.');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-times-circle me-1"></i> Batalkan Pesanan Ini';
            }
        }
    };

    /* --- 8. Reviews & Ratings System --- */
    const reviewsModal = document.getElementById('reviewsModal');
    const openReviewsModalBtn = document.getElementById('openReviewsModalBtn');
    const closeReviewsModalBtn = document.querySelector('.close-reviews-modal');
    const reviewFormContainer = document.getElementById('reviewFormContainer');
    const toggleReviewFormBtn = document.getElementById('toggleReviewFormBtn');
    const reviewForm = document.getElementById('reviewForm');
    const reviewsGrid = document.getElementById('reviewsGrid');
    const reviewPhotoInput = document.getElementById('reviewPhoto');
    const photoPreview = document.getElementById('photoPreview');

    if (openReviewsModalBtn && reviewsModal) {
        openReviewsModalBtn.addEventListener('click', () => {
            reviewsModal.classList.add('show');
            document.body.style.overflow = 'hidden';
            loadReviews();
        });
    }

    if (closeReviewsModalBtn && reviewsModal) {
        closeReviewsModalBtn.addEventListener('click', () => {
            reviewsModal.classList.remove('show');
            document.body.style.overflow = '';
        });
    }

    if (toggleReviewFormBtn && reviewFormContainer) {
        toggleReviewFormBtn.addEventListener('click', () => {
            if (reviewFormContainer.style.display === 'none') {
                reviewFormContainer.style.display = 'block';
                toggleReviewFormBtn.innerHTML = '<i class="fas fa-times me-1"></i> Tutup Formulir';
                reviewFormContainer.scrollIntoView({ behavior: 'smooth' });
            } else {
                reviewFormContainer.style.display = 'none';
                toggleReviewFormBtn.innerHTML = '<i class="fas fa-star me-1"></i> Tulis Ulasan';
            }
        });
    }

    if (reviewPhotoInput && photoPreview) {
        reviewPhotoInput.addEventListener('change', function () {
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    photoPreview.innerHTML = `<img src="${e.target.result}" alt="Preview" style="width: 50px; height: 50px; object-fit: cover; border-radius: 6px; border: 1px solid #ccc;">`;
                };
                reader.readAsDataURL(file);
            } else {
                photoPreview.innerHTML = '';
            }
        });
    }

    async function loadReviews() {
        if (!reviewsGrid) return;
        reviewsGrid.innerHTML = '<p class="text-center w-100 py-3 text-muted">Memuat ulasan pelanggan...</p>';

        let reviews = [];
        try {
            const res = await fetch('api/review.php');
            const json = await res.json();
            if (json.success && Array.isArray(json.data)) {
                reviews = json.data;
            }
        } catch (e) {
            console.warn("Gagal memuat ulasan dari server, memuat dari cadangan:", e);
        }

        // Gabungkan juga ulasan lokal jika ada
        const localReviews = JSON.parse(localStorage.getItem('balebibit_reviews')) || [];
        const combined = [...localReviews, ...reviews];

        // Deduplikasi berdasarkan id atau nama+komentar
        const seen = new Set();
        const uniqueReviews = [];
        for (const item of combined) {
            const key = item.id || (item.customer_name || item.name) + (item.comment);
            if (!seen.has(key)) {
                seen.add(key);
                uniqueReviews.push(item);
            }
        }

        reviewsGrid.innerHTML = '';
        if (uniqueReviews.length === 0) {
            reviewsGrid.innerHTML = '<p class="text-center w-100 text-muted">Belum ada ulasan. Jadilah yang pertama memberikan ulasan!</p>';
            return;
        }

        uniqueReviews.forEach(r => {
            const name = r.customer_name || r.name || 'Pelanggan';
            const role = r.customer_role || r.role || 'Pembeli Terverifikasi';
            const product = r.product_name || r.product || '';
            const rating = parseInt(r.rating, 10) || 5;
            const comment = r.comment || '';
            const photo = r.photo_path || r.photo || null;
            const dateStr = r.created_at || r.date || new Date().toISOString();

            const starsHtml = Array(5).fill(0).map((_, i) =>
                `<i class="fas fa-star" style="color: ${i < rating ? '#FFD700' : '#e0e0e0'};"></i>`
            ).join('');

            const dateObj = new Date(dateStr);
            const formattedDate = !isNaN(dateObj) ? dateObj.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '';

            const card = document.createElement('div');
            card.className = 'review-card';
            card.innerHTML = `
                <div class="review-header">
                    <div class="reviewer-profile">
                        <img src="https://placehold.co/60x60/27ae60/ffffff?text=${encodeURIComponent(name.charAt(0))}" class="reviewer-img" alt="${name}">
                        <div class="reviewer-info">
                            <h4 style="color: var(--dark); margin-bottom: 2px;">${name}</h4>
                            <span style="color: var(--gray); font-size: 0.75rem;">${role} • ${formattedDate}</span>
                            ${product ? `<div style="font-size: 0.8rem; color: var(--primary); font-weight: 500; margin-top: 2px;">Paket: ${product}</div>` : ''}
                        </div>
                    </div>
                </div>
                <div class="review-star-row mt-2">
                    ${starsHtml}
                </div>
                <div class="review-body mt-2">
                    <p style="color: var(--dark); margin: 0;">"${comment}"</p>
                    ${photo ? `<img src="${photo}" class="review-photo mt-2" loading="lazy" style="max-width: 90px; border-radius: 6px; cursor: pointer;" alt="Foto Ulasan">` : ''}
                </div>
            `;
            reviewsGrid.appendChild(card);
        });
    }

    if (reviewForm) {
        reviewForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            const ratingChecked = document.querySelector('input[name="rating"]:checked');
            if (!ratingChecked) {
                alert("Mohon pilih rating bintang terlebih dahulu.");
                return;
            }

            const formData = new FormData(reviewForm);

            try {
                const res = await fetch('api/review.php', {
                    method: 'POST',
                    body: formData
                });
                const result = await res.json();

                if (result.success) {
                    alert(result.message || "Terima kasih! Ulasan Anda berhasil dikirim.");
                    if (result.review) {
                        const localReviews = JSON.parse(localStorage.getItem('balebibit_reviews')) || [];
                        localReviews.unshift(result.review);
                        localStorage.setItem('balebibit_reviews', JSON.stringify(localReviews));
                    }
                } else {
                    alert(result.message || "Gagal mengirim ulasan.");
                }
            } catch (err) {
                console.warn("Backend review submission error, falling back to local storage:", err);
                // Fallback Simpan lokal
                const name = document.getElementById('reviewName').value;
                const comment = document.getElementById('reviewComment').value;
                const product = document.getElementById('reviewProduct').value;
                const localReviews = JSON.parse(localStorage.getItem('balebibit_reviews')) || [];
                localReviews.unshift({
                    id: Date.now(),
                    customer_name: name,
                    customer_role: 'Pembeli Terverifikasi',
                    product_name: product,
                    rating: parseInt(ratingChecked.value, 10),
                    comment: comment,
                    created_at: new Date().toISOString()
                });
                localStorage.setItem('balebibit_reviews', JSON.stringify(localReviews));
                alert("Ulasan Anda disimpan.");
            }

            reviewForm.reset();
            if (photoPreview) photoPreview.innerHTML = '';
            if (reviewFormContainer) reviewFormContainer.style.display = 'none';
            if (toggleReviewFormBtn) toggleReviewFormBtn.innerHTML = '<i class="fas fa-star me-1"></i> Tulis Ulasan';
            loadReviews();
        });
    }

    /* --- 10. Lightbox Logic --- */
    const lightboxModal = document.getElementById('lightboxModal');
    const lightboxImage = document.getElementById('lightboxImage');
    const closeLightboxBtn = document.querySelector('.close-lightbox');

    function openLightbox(src) {
        if (!lightboxModal || !lightboxImage) return;
        lightboxImage.src = src;
        lightboxModal.style.display = "block";
        document.body.style.overflow = "hidden";
    }

    function closeLightbox() {
        if (!lightboxModal || !lightboxImage) return;
        lightboxModal.style.display = "none";
        document.body.style.overflow = "";
        setTimeout(() => { lightboxImage.src = ""; }, 200);
    }

    if (closeLightboxBtn) closeLightboxBtn.addEventListener('click', closeLightbox);
    if (lightboxModal) {
        lightboxModal.addEventListener('click', (e) => {
            if (e.target === lightboxModal) closeLightbox();
        });
    }

    // Event delegation untuk gambar galeri & review photo
    document.addEventListener('click', (e) => {
        if (e.target.classList.contains('review-photo')) {
            if (e.target.src) openLightbox(e.target.src);
            return;
        }
        const galleryItem = e.target.closest('.gallery-item');
        if (galleryItem) {
            const img = galleryItem.querySelector('img');
            if (img && img.src) openLightbox(img.src);
        }
    });

    // Close reviews modal on outside click
    window.addEventListener('click', (e) => {
        if (e.target === reviewsModal) {
            reviewsModal.classList.remove('show');
            document.body.style.overflow = '';
        }
    });

    // Inisialisasi awal ulasan
    loadReviews();
});

