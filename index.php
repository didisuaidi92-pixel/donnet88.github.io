<?php
/**
 * MAIN ROUTER & SECURITY CORE
 * File: index.php
 */

session_start();

// =============================================================
// [BARU] FITUR AUTO LOGIN (REMEMBER ME)
// =============================================================
// Jika User BELUM Login (Session kosong) TAPI punya Cookie 'remember_token'
if (!isset($_SESSION['user']) && isset($_COOKIE['remember_token'])) {
    
    // Pastikan path ke Model User benar
    require_once __DIR__ . '/app/models/User.php';
    $autoLoginModel = new User();
    
    // Cari user pemilik token tersebut di database
    $foundUser = $autoLoginModel->findByToken($_COOKIE['remember_token']);
    
    if ($foundUser) {
        // Token Valid! Buat Session secara otomatis
        $_SESSION['user'] = [
            'id' => $foundUser['id'],
            'nama' => $foundUser['nama'],
            'username' => $foundUser['username'],
            'role' => $foundUser['role'] ?? 'admin'
        ];
        
        // Opsional: Perbarui waktu expire cookie agar diperpanjang 30 hari lagi
        setcookie('remember_token', $_COOKIE['remember_token'], time() + (86400 * 30), "/", "", false, true);

    } else {
        // Token tidak valid/kadaluarsa/password berubah -> Hapus cookie browser
        setcookie('remember_token', '', time() - 3600, "/");
        unset($_COOKIE['remember_token']);
    }
}
// =============================================================

// Load Helper (Fungsi Global & Cek Hak Akses/RBAC)
require_once 'app/helpers.php'; 

// =============================================================
// 1. MIDDLEWARE: CEK LISENSI (PRIORITAS TERTINGGI)
// =============================================================
require_once 'app/models/License.php';
$licenseModel = new License();
$page = $_GET['page'] ?? 'dashboard';

// Halaman yang boleh diakses saat aplikasi terkunci (belum aktivasi)
$license_pages = ['license_activate', 'license_process'];

// Jika lisensi TIDAK valid DAN user tidak sedang di halaman aktivasi
if (!$licenseModel->isActive() && !in_array($page, $license_pages)) {
    // Cek apakah expired atau belum aktivasi
    if ($licenseModel->isExpired()) {
        $info = $licenseModel->getInfo();
        header("Location: index.php?page=license_activate&msg=expired&date=" . $info['expired_date']);
    } else {
        header('Location: index.php?page=license_activate');
    }
    exit;
}

// =============================================================
// 2. ROUTING KHUSUS API / AJAX (TANPA LAYOUT)
// =============================================================
// Routing ini diletakkan di sini agar request AJAX tidak 
// terganggu oleh redirect login atau loading layout dashboard.

if ($page == 'api_cek_tagihan') {
    require_once 'app/controllers/CekTagihanController.php';
    (new CekTagihanController())->search();
    exit; // Stop script agar tidak memuat HTML lain
}

// =============================================================
// 3. LOAD SETTINGS GLOBAL
// =============================================================
require_once 'app/models/Settings.php';
$settingsModel = new Settings();
$appConfig = $settingsModel->get(); 

// =============================================================
// 4. MIDDLEWARE: CEK LOGIN (AUTHENTICATION)
// =============================================================
// Daftar halaman yang boleh diakses TANPA Login
$public_pages = [
    'login', 
    'auth_verify', 
    'setup_admin', 
    'license_activate', 
    'license_process',
    'cek_tagihan',      // Halaman Cek Tagihan Publik
    'api_cek_tagihan'   // API Cek Tagihan
];

if (!isset($_SESSION['user']) && !in_array($page, $public_pages)) {
    header('Location: index.php?page=login');
    exit;
}

// =============================================================
// 5. MIDDLEWARE: CEK HAK AKSES (AUTHORIZATION / RBAC)
// =============================================================
// Jika user login & mencoba akses halaman private, cek apakah punya izin?
if (isset($_SESSION['user']) && !in_array($page, $public_pages)) {
    
    // Pengecekan menggunakan Helper hasAccess() dari app/helpers.php
    // Jika halaman mikrotik_error, kita biarkan lolos agar user tau kenapa error
    if (!hasAccess($page) && $page !== 'mikrotik_error') {
        die("
            <div style='display:flex; height:100vh; justify-content:center; align-items:center; flex-direction:column; font-family:sans-serif; background:#f3f4f6;'>
                <div style='text-align:center; background:white; padding:40px; border-radius:20px; box-shadow:0 10px 25px rgba(0,0,0,0.1); max-width:90%;'>
                    <h1 style='color:#ef4444; font-size:40px; margin:0;'>403</h1>
                    <h2 style='color:#1f2937; margin-top:10px;'>Akses Ditolak!</h2>
                    <p style='color:#6b7280; margin:15px 0;'>Role Anda (<b>".ucfirst($_SESSION['user']['role'])."</b>) tidak memiliki izin untuk membuka halaman ini.</p>
                    <a href='index.php?page=dashboard' style='display:inline-block; padding:12px 25px; background:#2563eb; color:white; text-decoration:none; border-radius:10px; font-weight:bold;'>Kembali ke Dashboard</a>
                </div>
            </div>
        ");
    }
}

// =============================================================
// 6. ROUTING CONTROLLER UTAMA
// =============================================================

switch ($page) {
    
    // --- LISENSI & AUTH ---
    case 'license_activate':
        require_once 'app/controllers/LicenseController.php'; (new LicenseController())->form(); break;
    case 'license_process':
        require_once 'app/controllers/LicenseController.php'; (new LicenseController())->activate(); break;
    case 'update_license':
        require_once 'app/controllers/SettingsController.php';
        (new SettingsController())->updateLicense();
        break;
    case 'login':
        require_once 'app/controllers/AuthController.php'; (new AuthController())->login(); break;
    case 'auth_verify':
        require_once 'app/controllers/AuthController.php'; (new AuthController())->verify(); break;
    case 'logout':
        require_once 'app/controllers/AuthController.php'; (new AuthController())->logout(); break;
    case 'setup_admin':
        require_once 'app/controllers/AuthController.php'; (new AuthController())->setupAdmin(); break;

    // --- HALAMAN PUBLIK ---
    case 'cek_tagihan':
        require_once 'app/controllers/CekTagihanController.php'; (new CekTagihanController())->index(); break;

    // --- DASHBOARD ---
    case 'dashboard':
        require_once 'app/controllers/DashboardController.php'; (new DashboardController())->index(); break;

    // --- PAKET ---
    case 'paket':
        require_once 'app/controllers/PaketController.php'; (new PaketController())->index(); break;
    case 'paket_store':
        require_once 'app/controllers/PaketController.php'; (new PaketController())->store(); break;
    case 'paket_update':
        require_once 'app/controllers/PaketController.php'; (new PaketController())->update(); break;
    case 'paket_delete':
        require_once 'app/controllers/PaketController.php'; (new PaketController())->delete(); break;
    case 'paket_print':
        require_once 'app/controllers/PaketController.php'; (new PaketController())->printView(); break;
        
    // --- PELANGGAN ---
    case 'pelanggan':
        require_once 'app/controllers/PelangganController.php'; (new PelangganController())->index(); break;
    case 'pelanggan_create':
        require_once 'app/controllers/PelangganController.php'; (new PelangganController())->create(); break;
    case 'pelanggan_edit':
        require_once 'app/controllers/PelangganController.php'; (new PelangganController())->edit(); break;
    case 'pelanggan_store':
        require_once 'app/controllers/PelangganController.php'; (new PelangganController())->store(); break;
    case 'pelanggan_update':
        require_once 'app/controllers/PelangganController.php'; (new PelangganController())->update(); break;
    case 'pelanggan_delete':
        require_once 'app/controllers/PelangganController.php'; (new PelangganController())->delete(); break;
    case 'pelanggan_detail':
        require_once 'app/controllers/PelangganController.php'; (new PelangganController())->detail(); break;

    // --- TAGIHAN ---
    case 'tagihan':
        require_once 'app/controllers/TagihanController.php'; (new TagihanController())->index(); break;
    case 'tagihan_generate':
        require_once 'app/controllers/TagihanController.php'; (new TagihanController())->generate(); break;
    case 'tagihan_bayar':
        require_once 'app/controllers/TagihanController.php'; (new TagihanController())->bayar(); break;
    case 'tagihan_delete':
        require_once 'app/controllers/TagihanController.php'; (new TagihanController())->delete(); break;
    case 'tagihan_print':
        require_once 'app/controllers/TagihanController.php'; (new TagihanController())->print(); break;

    // --- LAPORAN ---
    case 'laporan':
        require_once 'app/controllers/LaporanController.php'; (new LaporanController())->index(); break;
    case 'laporan_print':
        require_once 'app/controllers/LaporanController.php'; (new LaporanController())->print(); break;

    // --- MIKROTIK ---
    case 'mikrotik':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->index(); break;
    case 'mikrotik_secret':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->secret(); break;
    case 'mikrotik_active':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->active(); break;
    case 'mikrotik_profile':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->profile(); break;
    case 'mikrotik_store':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->store(); break;
    case 'mikrotik_update':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->update(); break;
    case 'mikrotik_toggle':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->toggle(); break;
    case 'mikrotik_delete':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->delete(); break;
    case 'mikrotik_kill':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->kill(); break;
    case 'mikrotik_profile_store':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->profile_store(); break;
    case 'mikrotik_profile_update':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->profile_update(); break;
    case 'mikrotik_profile_delete':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->profile_delete(); break;
    case 'mikrotik_error':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->error_page(); break;
    case 'mikrotik_offline':
        require_once 'app/controllers/MikrotikController.php'; (new MikrotikController())->offline(); break;

    // --- USERS ---
    case 'users':
        require_once 'app/controllers/UserController.php'; (new UserController())->index(); break;
    case 'user_create':
        require_once 'app/controllers/UserController.php'; (new UserController())->create(); break;
    case 'user_store':
        require_once 'app/controllers/UserController.php'; (new UserController())->store(); break;
    case 'user_edit':
        require_once 'app/controllers/UserController.php'; (new UserController())->edit(); break;
    case 'user_update':
        require_once 'app/controllers/UserController.php'; (new UserController())->update(); break;
    case 'user_delete':
        require_once 'app/controllers/UserController.php'; (new UserController())->delete(); break;

    // --- SETTINGS ---
    case 'settings':
        require_once 'app/controllers/SettingsController.php'; (new SettingsController())->index(); break;
    case 'settings_update':
        require_once 'app/controllers/SettingsController.php'; (new SettingsController())->update(); break;

    // --- MANAJEMEN ROLE (RBAC) ---
    case 'roles':
        require_once 'app/controllers/RoleController.php'; (new RoleController())->index(); break;
    case 'role_create':
        require_once 'app/controllers/RoleController.php'; (new RoleController())->create(); break;
    case 'role_store':
        require_once 'app/controllers/RoleController.php'; (new RoleController())->store(); break;
    case 'role_edit':
        require_once 'app/controllers/RoleController.php'; (new RoleController())->edit(); break;
    case 'role_update':
        require_once 'app/controllers/RoleController.php'; (new RoleController())->update(); break;
    case 'role_delete':
        require_once 'app/controllers/RoleController.php'; (new RoleController())->delete(); break;
    
    // --- LOG AKTIVITAS ---
    case 'logs':
        require_once 'app/controllers/LogController.php'; 
        (new LogController())->index(); 
        break;
    case 'logs_clear':
        require_once 'app/controllers/LogController.php'; 
        (new LogController())->clear(); 
        break;
    
    // --- DEFAULT ---
    default:
        // Smart Redirect
        if(isset($_SESSION['user'])) {
            header('Location: index.php?page=dashboard');
        } else {
            header('Location: index.php?page=login');
        }
        break;
}