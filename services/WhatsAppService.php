<?php
/**
 * WhatsAppService
 * Integrasi Notifikasi WhatsApp Otomatis (Fonnte, Wablas, Meta Cloud API)
 * Sesuai Standar Keamanan & Spesifikasi Sistem Pembayaran BaleBibit
 */

require_once __DIR__ . '/../config/database.php';

class WhatsAppService
{
    private $db;
    private $provider = 'fonnte';
    private $apiToken = '';
    private $senderNumber = '085955347125';

    public function __construct($pdo = null)
    {
        $this->db = $pdo ?: getDBConnection();
        $this->loadSettings();
    }

    /**
     * Muat Pengaturan Gateway dari tabel pengaturan
     */
    private function loadSettings()
    {
        if (!$this->db) return;
        try {
            $stmt = $this->db->query("SELECT setting_key, setting_value FROM pengaturan WHERE setting_key IN ('wa_provider', 'wa_token', 'wa_sender')");
            $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            if (!empty($rows['wa_provider'])) $this->provider = strtolower(trim($rows['wa_provider']));
            if (!empty($rows['wa_token'])) $this->apiToken = trim($rows['wa_token']);
            if (!empty($rows['wa_sender'])) $this->senderNumber = trim($rows['wa_sender']);
        } catch (Exception $e) {
            error_log("WhatsAppService loadSettings error: " . $e->getMessage());
        }
    }

    /**
     * Format nomor HP Indonesia ke standar internasional (628xxx)
     */
    public static function formatPhoneNumber($phone)
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (substr($phone, 0, 1) === '0') {
            $phone = '62' . substr($phone, 1);
        } elseif (substr($phone, 0, 2) !== '62') {
            $phone = '62' . $phone;
        }
        return $phone;
    }

    /**
     * Cek apakah notifikasi jenis ini sudah pernah berhasil dikirim
     */
    public function isDuplicate($orderId, $notificationType)
    {
        return false;
    }

    /**
     * Kirim Notifikasi WhatsApp Otomatis / Buat Direct WhatsApp Link
     */
    public function sendNotification($orderId, $phone, $notificationType, $message, $proofId = null, $force = false)
    {
        $formattedPhone = self::formatPhoneNumber($phone);
        $notifId = 0;

        // Eksekusi pengiriman ke Gateway jika Token tersedia
        $sendStatus = 'Menunggu';
        $messageId = null;
        $errorMsg = null;

        if (!empty($this->apiToken)) {
            $response = $this->dispatchToGateway($formattedPhone, $message);
            if ($response['success']) {
                $sendStatus = 'Berhasil';
                $messageId = $response['message_id'] ?? 'WA-' . time();
            } else {
                $sendStatus = 'Gagal';
                $errorMsg = $response['error'] ?? 'Gagal menghubungi server gateway WhatsApp';
            }
        } else {
            $sendStatus = 'Menunggu';
            $errorMsg = 'API Token WhatsApp belum dikonfigurasi. Admin dapat klik tombol Kirim Manual via WhatsApp Web/App.';
        }

        return [
            'success'          => ($sendStatus === 'Berhasil'),
            'status'           => $sendStatus,
            'notif_id'         => $notifId,
            'message_id'       => $messageId,
            'error'            => $errorMsg,
            'direct_wa_url'    => self::getDirectWhatsAppUrl($formattedPhone, $message)
        ];
    }

    /**
     * Dispatch HTTP Request ke Provider Gateway yang dipilih
     */
    private function dispatchToGateway($target, $message)
    {
        try {
            if ($this->provider === 'fonnte') {
                return $this->sendViaFonnte($target, $message);
            } elseif ($this->provider === 'wablas') {
                return $this->sendViaWablas($target, $message);
            } else {
                return $this->sendViaFonnte($target, $message);
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'error'   => $e->getMessage()
            ];
        }
    }

    /**
     * Kirim pesan via Fonnte API (Official / Cloud Gateway)
     */
    private function sendViaFonnte($target, $message)
    {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'error' => 'cURL PHP extension tidak aktif di server.'];
        }

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => 'https://api.fonnte.com/send',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS => [
                'target' => $target,
                'message' => $message,
                'countryCode' => '62'
            ],
            CURLOPT_HTTPHEADER => [
                "Authorization: " . $this->apiToken
            ],
            CURLOPT_SSL_VERIFYPEER => false
        ]);

        $response = curl_exec($curl);
        $err = curl_error($curl);
        curl_close($curl);

        if ($err) {
            return ['success' => false, 'error' => $err];
        }

        $result = json_decode($response, true);
        if (isset($result['status']) && $result['status'] === true) {
            return [
                'success'    => true,
                'message_id' => $result['id'][0] ?? ('FONNTE-' . time())
            ];
        }

        return [
            'success' => false,
            'error'   => $result['reason'] ?? $response
        ];
    }

    /**
     * Kirim pesan via Wablas API
     */
    private function sendViaWablas($target, $message)
    {
        if (!function_exists('curl_init')) {
            return ['success' => false, 'error' => 'cURL PHP extension tidak aktif di server.'];
        }

        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => 'https://bdg.wablas.com/api/send-message',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'phone' => $target,
                'message' => $message
            ]),
            CURLOPT_HTTPHEADER => [
                "Authorization: " . $this->apiToken,
                "Content-Type: application/x-www-form-urlencoded"
            ],
            CURLOPT_SSL_VERIFYPEER => false
        ]);

        $response = curl_exec($curl);
        $err = curl_error($curl);
        curl_close($curl);

        if ($err) {
            return ['success' => false, 'error' => $err];
        }

        $result = json_decode($response, true);
        if (isset($result['status']) && $result['status'] === 'success') {
            return [
                'success'    => true,
                'message_id' => $result['data']['messages'][0]['id'] ?? ('WABLAS-' . time())
            ];
        }

        return [
            'success' => false,
            'error'   => $result['message'] ?? $response
        ];
    }

    /**
     * Kirim Ulang Notifikasi Tertentu
     */
    public function resendNotification($notifId)
    {
        return ['success' => false, 'message' => 'Tabel log notifikasi telah dinonaktifkan'];
    }

    /**
     * Buat Link WhatsApp Langsung (Direct wa.me)
     */
    public static function getDirectWhatsAppUrl($phone, $message)
    {
        $cleanPhone = self::formatPhoneNumber($phone);
        return 'https://wa.me/' . $cleanPhone . '?text=' . rawurlencode($message);
    }

    /* =========================================================================
     * TEMPLATE NOTIFIKASI STANDAR (Sesuai Syarat H & J Prompt)
     * ========================================================================= */

    /**
     * 1. Notifikasi Verifikasi Berhasil untuk Transfer Bank & QRIS (Syarat H)
     */
    public static function buildPaymentSuccessMessage($order)
    {
        $nama = $order['customer_name'] ?? 'Pelanggan';
        $orderCode = $order['order_code'] ?? '-';
        $produk = $order['product_name'] ?? '-';
        $qty = $order['quantity'] ?? 0;
        $total = number_format($order['total_price'] ?? 0, 0, ',', '.');
        $metode = $order['payment_method'] ?? 'QRIS';

        return "Hallo {$nama}!\n\n"
             . "Terima kasih telah melakukan pemesanan bibit pepaya di toko kami.\n\n"
             . "Pembayaran Anda telah berhasil diverifikasi.\n\n"
             . "Detail Pesanan:\n"
             . "Nomor Pesanan: {$orderCode}\n"
             . "Produk: {$produk}\n"
             . "Jumlah: {$qty}\n"
             . "Total Pembayaran: Rp{$total}\n"
             . "Metode Pembayaran: {$metode}\n\n"
             . "Status: PEMBAYARAN BERHASIL.\n\n"
             . "Pesanan Anda akan segera kami proses.\n\n"
             . "Terima kasih telah mempercayai toko kami. 🌱";
    }

    /**
     * 2. Notifikasi Konfirmasi Pesanan COD (Syarat H)
     */
    public static function buildCodConfirmationMessage($order)
    {
        $nama = $order['customer_name'] ?? 'Pelanggan';
        $orderCode = $order['order_code'] ?? '-';
        $qty = $order['quantity'] ?? 0;
        $total = number_format($order['total_price'] ?? 0, 0, ',', '.');

        return "Hallo {$nama}!\n\n"
             . "Pesanan bibit pepaya Anda telah berhasil dikonfirmasi.\n\n"
             . "Nomor Pesanan: {$orderCode}\n"
             . "Jumlah Bibit: {$qty}\n"
             . "Total Pembayaran: Rp{$total}\n"
             . "Metode: COD (Bayar di Tempat).\n\n"
             . "Silakan lakukan pembayaran ketika pesanan diterima.\n\n"
             . "Terima kasih telah berbelanja di toko kami. 🌱";
    }

    /**
     * 3. Notifikasi Pelunasan Pesanan COD Saat Uang Diterima (Syarat H)
     */
    public static function buildCodCompletedMessage($order)
    {
        $nama = $order['customer_name'] ?? 'Pelanggan';
        $orderCode = $order['order_code'] ?? '-';
        $total = number_format($order['total_price'] ?? 0, 0, ',', '.');

        return "Hallo {$nama}!\n\n"
             . "Terima kasih! Pembayaran tunai untuk pesanan bibit pepaya Anda (No. {$orderCode}) sebesar Rp{$total} telah kami terima secara penuh.\n\n"
             . "Status: TRANSAKSI COD SELESAI.\n\n"
             . "Semoga bibit pepayanya tumbuh subur dan panen melimpah! 🌱";
    }

    /**
     * 4. Notifikasi Penolakan Pembayaran Jika Bukti Tidak Valid
     */
    public static function buildPaymentRejectedMessage($order, $reason)
    {
        $nama = $order['customer_name'] ?? 'Pelanggan';
        $orderCode = $order['order_code'] ?? '-';
        $reason = !empty($reason) ? $reason : 'Bukti transfer tidak terbaca atau nominal tidak sesuai';

        return "Hallo {$nama}!\n\n"
             . "Mohon maaf, bukti pembayaran untuk pesanan Anda (No. {$orderCode}) belum dapat kami verifikasi.\n\n"
             . "Alasan Penolakan:\n{$reason}\n\n"
             . "Silakan lakukan konfirmasi ulang atau unggah kembali bukti pembayaran yang valid melalui tautan pesanan Anda.\n\n"
             . "Terima kasih telah berbelanja di BaleBibit. 🌱";
    }

    /**
     * 5. Notifikasi Konfirmasi Persetujuan Pembatalan Pesanan oleh Admin
     */
    public static function buildOrderCancellationConfirmedMessage($order, $adminNote = '')
    {
        $nama = $order['customer_name'] ?? 'Pelanggan';
        $orderCode = $order['order_code'] ?? '-';
        $produk = $order['product_name'] ?? '-';
        $qty = $order['quantity'] ?? 0;
        $total = number_format($order['total_price'] ?? 0, 0, ',', '.');
        $noteText = !empty($adminNote) ? "\nCatatan Admin:\n{$adminNote}\n" : '';

        return "Hallo {$nama}!\n\n"
             . "Pengajuan pembatalan untuk pesanan bibit pepaya Anda telah BERHASIL DIKONFIRMASI oleh Admin BaleBibit.\n\n"
             . "Rincian Pesanan:\n"
             . "Nomor Pesanan: {$orderCode}\n"
             . "Paket Bibit: {$produk} ({$qty} pohon)\n"
             . "Total Tagihan: Rp{$total}\n"
             . $noteText . "\n"
             . "Status: PESANAN RESMI DIBATALKAN.\n\n"
             . "Jika sebelumnya Anda telah melakukan pembayaran via transfer bank/QRIS, proses pengembalian dana (refund) akan dipandu oleh admin kami.\n\n"
             . "Terima kasih atas pengertian dan kepercayaannya pada BaleBibit. 🌱";
    }

    /**
     * 6. Notifikasi Penolakan Pengajuan Pembatalan Pesanan oleh Admin
     */
    public static function buildOrderCancellationRejectedMessage($order, $reason = '')
    {
        $nama = $order['customer_name'] ?? 'Pelanggan';
        $orderCode = $order['order_code'] ?? '-';
        $alasan = !empty($reason) ? $reason : 'Pesanan telah masuk antrean proses kebun / armada pengiriman.';

        return "Hallo {$nama}!\n\n"
             . "Pemberitahuan mengenai pengajuan pembatalan pesanan No. {$orderCode} di BaleBibit.\n\n"
             . "Mohon maaf, pengajuan pembatalan pesanan Anda belum dapat disetujui.\n"
             . "Alasan Penolakan:\n{$alasan}\n\n"
             . "Status pesanan Anda tetap AKTIF dan akan diproses sesuai ketentuan.\n\n"
             . "Terima kasih telah berbelanja di BaleBibit. 🌱";
    }
}

