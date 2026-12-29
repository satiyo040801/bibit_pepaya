<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
/**
 * BaleBibit - Main Application Entry Point
 * Architecture: Modular Component-Based PHP & MySQL
 * Stack: HTML5, CSS3, Bootstrap 5, Modern Vanilla JS, PHP 8+, MySQL/MariaDB
 */

require_once __DIR__ . '/config/database.php';

// 1. Header (HTML head, fonts, Bootstrap 5 CSS, style.css)
require_once __DIR__ . '/components/header.php';

// 2. Header & Navigation Bar
require_once __DIR__ . '/components/navbar.php';

// 3. Hero Banner Section
require_once __DIR__ . '/components/hero.php';

// 4. Products Catalog (Dynamic from MySQL / Fallback)
require_once __DIR__ . '/components/products.php';

// 5. Seedling Specifications & Quality
require_once __DIR__ . '/components/details.php';

// 6. Pricing Table & Special Promo
require_once __DIR__ . '/components/pricing.php';

// 7. Benefits of Papaya
require_once __DIR__ . '/components/benefits.php';

// 8. Planting Procedure & Fertilizer Guide
require_once __DIR__ . '/components/procedure.php';

// 9. Testimonials & Harvest Gallery
require_once __DIR__ . '/components/testimonials.php';

// 10. Order Form with Real-time Calculation
require_once __DIR__ . '/components/order-form.php';

// 11. Interactive Modals (Stock Alert, Payment [Bank/QRIS/COD], Reviews, Image Lightbox)
require_once __DIR__ . '/components/stock-modal.php';
require_once __DIR__ . '/components/payment-modal.php';
require_once __DIR__ . '/components/reviews-modal.php';
require_once __DIR__ . '/components/lightbox.php';

// 12. Footer, Floating WhatsApp, Bootstrap JS, & Custom Scripts
require_once __DIR__ . '/components/footer.php';

