<?php
/**
 * API Data Wilayah Administratif Indonesia (Tabel Tunggal `wilayah`)
 * BaleBibit Application
 * Mendukung cascading dropdown Provinsi -> Kabupaten/Kota -> Kecamatan -> Desa/Kelurahan -> Kode Pos
 * Serta fitur pencarian cepat alamat ala Shopee.
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
}

require_once __DIR__ . '/../config/database.php';

$db = getDBConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal.']);
    exit;
}

$action = trim($_GET['action'] ?? '');

try {
    switch ($action) {
        // 1. Ambil Semua Provinsi di Indonesia (tingkat = 1)
        case 'provinsi':
        case 'provinces':
            $stmt = $db->query("
                SELECT kode AS id, nama, nama AS name
                FROM wilayah
                WHERE tingkat = 1
                ORDER BY nama ASC
            ");
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // 2. Ambil Kabupaten/Kota berdasarkan Provinsi terpilih (tingkat = 2)
        case 'kabupaten_kota':
        case 'kabupaten':
        case 'regencies':
            $provinceId = trim($_GET['provinsi_id'] ?? ($_GET['province_id'] ?? ''));
            if ($provinceId === '') {
                echo json_encode(['success' => true, 'data' => []]);
                exit;
            }
            $stmt = $db->prepare("
                SELECT kode AS id, parent_kode AS provinsi_id, parent_kode AS province_id, nama, nama AS name
                FROM wilayah
                WHERE tingkat = 2 AND parent_kode = :pid
                ORDER BY nama ASC
            ");
            $stmt->execute([':pid' => $provinceId]);
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // 3. Ambil Kecamatan berdasarkan Kabupaten/Kota terpilih (tingkat = 3)
        case 'kecamatan':
        case 'districts':
            $regencyId = trim($_GET['kabupaten_kota_id'] ?? ($_GET['regency_id'] ?? ''));
            if ($regencyId === '') {
                echo json_encode(['success' => true, 'data' => []]);
                exit;
            }
            $stmt = $db->prepare("
                SELECT kode AS id, parent_kode AS kabupaten_kota_id, parent_kode AS regency_id, nama, nama AS name
                FROM wilayah
                WHERE tingkat = 3 AND parent_kode = :rid
                ORDER BY nama ASC
            ");
            $stmt->execute([':rid' => $regencyId]);
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // 4. Ambil Desa/Kelurahan & Kode Pos berdasarkan Kecamatan terpilih (tingkat = 4)
        case 'desa_kelurahan':
        case 'desa':
        case 'villages':
            $districtId = trim($_GET['kecamatan_id'] ?? ($_GET['district_id'] ?? ''));
            if ($districtId === '') {
                echo json_encode(['success' => true, 'data' => []]);
                exit;
            }
            $stmt = $db->prepare("
                SELECT kode AS id, parent_kode AS kecamatan_id, parent_kode AS district_id,
                       nama, nama AS name, kode_pos, kode_pos AS postal_code
                FROM wilayah
                WHERE tingkat = 4 AND parent_kode = :did
                ORDER BY nama ASC
            ");
            $stmt->execute([':did' => $districtId]);
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        // 5. Detail lengkap rantai wilayah berdasarkan village_id / desa_id
        case 'detail':
        case 'details':
            $villageId = trim($_GET['desa_id'] ?? ($_GET['village_id'] ?? ''));
            if ($villageId === '') {
                echo json_encode(['success' => false, 'message' => 'ID Desa tidak valid.']);
                exit;
            }
            $stmt = $db->prepare("
                SELECT
                    v.kode AS village_id, v.nama AS village_name, v.nama AS desa_name,
                    v.kode_pos AS postal_code, v.kode_pos AS kode_pos,
                    d.kode AS district_id, d.nama AS district_name, d.nama AS kecamatan_name,
                    r.kode AS regency_id, r.nama AS regency_name, r.nama AS kabupaten_kota_name,
                    p.kode AS province_id, p.nama AS province_name, p.nama AS provinsi_name
                FROM wilayah v
                JOIN wilayah d ON v.parent_kode = d.kode AND d.tingkat = 3
                JOIN wilayah r ON d.parent_kode = r.kode AND r.tingkat = 2
                JOIN wilayah p ON r.parent_kode = p.kode AND p.tingkat = 1
                WHERE v.kode = :vid AND v.tingkat = 4
                LIMIT 1
            ");
            $stmt->execute([':vid' => $villageId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                echo json_encode(['success' => true, 'data' => $row]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Data wilayah tidak ditemukan.']);
            }
            break;

        // 6. Pencarian Cepat Wilayah (Auto-Complete Search ala Shopee)
        case 'cari':
        case 'search':
            $q = trim($_GET['q'] ?? '');
            if (strlen($q) < 2) {
                echo json_encode(['success' => true, 'data' => []]);
                exit;
            }
            $searchTerm = '%' . $q . '%';
            $stmt = $db->prepare("
                SELECT
                    v.kode AS village_id, v.nama AS village_name, v.nama AS desa_name,
                    v.kode_pos AS postal_code, v.kode_pos AS kode_pos,
                    d.kode AS district_id, d.nama AS district_name, d.nama AS kecamatan_name,
                    r.kode AS regency_id, r.nama AS regency_name, r.nama AS kabupaten_kota_name,
                    p.kode AS province_id, p.nama AS province_name, p.nama AS provinsi_name
                FROM wilayah v
                JOIN wilayah d ON v.parent_kode = d.kode AND d.tingkat = 3
                JOIN wilayah r ON d.parent_kode = r.kode AND r.tingkat = 2
                JOIN wilayah p ON r.parent_kode = p.kode AND p.tingkat = 1
                WHERE v.tingkat = 4
                  AND (v.nama LIKE :q1 OR d.nama LIKE :q2 OR r.nama LIKE :q3 OR v.kode_pos LIKE :q4)
                ORDER BY
                    CASE
                        WHEN v.nama LIKE :q_exact THEN 1
                        WHEN d.nama LIKE :q_exact THEN 2
                        WHEN r.nama LIKE :q_exact THEN 3
                        ELSE 4
                    END,
                    v.nama ASC
                LIMIT 25
            ");
            $stmt->execute([
                ':q1'      => $searchTerm,
                ':q2'      => $searchTerm,
                ':q3'      => $searchTerm,
                ':q4'      => $searchTerm,
                ':q_exact' => $q . '%',
            ]);
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Action tidak valid.']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan query: ' . $e->getMessage()]);
}
