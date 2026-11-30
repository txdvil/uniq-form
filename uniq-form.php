<?php
/**
 * WP Plugin to manage Form 18.16
 *
 * @author    wira.project <liemukhim91@gmail.com>
 * @copyright 2025 wira.project
 * @license   GPL v2 or later
 *
 * Plugin Name:  UNIQ Form by PXA
 * Description:  Form pendaftaran siswa: simpan ke Google Sheet, kirim email & notifikasi WhatsApp (API resmi).
 * Version:      1.5.1
 * Update URI:   https://github.com/txdvil/uniq-form
 * Author:       wira
 * Author URI:   https://wiraprojects.blogspot.com
 * Text Domain:  uniq
 * Network:      true
 * Requires PHP: 7.4
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 */
if (! defined('ABSPATH')) {
    exit;
}

define('UNIQ_FORM_VERSION', '1.5.1');
define('UNIQ_FORM_FILE', __FILE__);
define('UNIQ_FORM_PATH', plugin_dir_path(__FILE__));
define('UNIQ_FORM_URL', plugin_dir_url(__FILE__));

if (file_exists(UNIQ_FORM_PATH.'vendor/autoload.php')) {
    require_once UNIQ_FORM_PATH.'vendor/autoload.php';
}

require_once UNIQ_FORM_PATH.'func.php';
require_once UNIQ_FORM_PATH.'framework/Services/GSheetServices.php';
require_once UNIQ_FORM_PATH.'framework/Services/WhatsAppService.php';
require_once UNIQ_FORM_PATH.'framework/Services/GitHubUpdater.php';

if (is_admin() || wp_doing_cron()) {
    new UniqGitHubUpdater(UNIQ_FORM_FILE, UNIQ_FORM_VERSION);
}

class uniqForm
{
    const NONCE_FRONT = 'register_form';

    const NONCE_ADMIN = 'uniq_admin';

    // Batas ukuran bukti pembayaran di server (byte). Sebaiknya >= batas di JS.
    const MAX_BUKTI_BYTES = 5242880; // 5 MB

    // Rate limit per IP untuk endpoint publik
    const RATE_LIMIT = 20;

    const RATE_WINDOW = 60; // detik

    const JENJANG = ['tk', 'sd', 'smp', 'sma'];

    const STATUSES = ['available', 'taken'];

    const DB_VERSION_OPTION = 'uniq_form_db_version';

    public $email;

    /** @var GSheet|null */
    private $gsheet;

    public $pages;

    public $subpages;

    public function __construct()
    {
        $this->email = get_option('emailku');

        register_activation_hook(UNIQ_FORM_FILE, [$this, 'activate']);
        add_action('plugins_loaded', [$this, 'maybe_upgrade']);

        add_shortcode('uniq-form', [$this, 'forms']);
        add_shortcode('uniq-confirm', [$this, 'confirm']);

        add_action('wp_enqueue_scripts', [$this, 'register_style']);
        add_action('admin_enqueue_scripts', [$this, 'register_admin_style']);

        // publik (pakai nonce + rate limit)
        add_action('wp_ajax_register_now', [$this, 'register_now']);
        add_action('wp_ajax_nopriv_register_now', [$this, 'register_now']);
        add_action('wp_ajax_confirm_now', [$this, 'confirm_now']);
        add_action('wp_ajax_nopriv_confirm_now', [$this, 'confirm_now']);

        // khusus admin (sengaja TIDAK ada versi nopriv)
        add_action('wp_ajax_update_status', [$this, 'update_status']);

        // aksi admin lewat admin-post.php (bisa kirim file / redirect)
        add_action('admin_post_uniq_export', [$this, 'export_excel']);
        add_action('admin_post_uniq_wa_test', [$this, 'wa_test']);
        add_action('admin_post_uniq_wa_check_template', [$this, 'wa_check_template']);

        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'settings']);
        add_action('admin_notices', [$this, 'admin_notices']);

        $this->pages = [
            [
                'page_title' => 'Register Form',
                'menu_title' => 'Register Form',
                'capability' => 'manage_options',
                'menu_slug' => 'view_register',
                'callback' => [$this, 'view_register'],
                'icon_url' => 'dashicons-store',
                'position' => 110,
            ],
        ];

        $this->subpages = [
            [
                'parent_slug' => 'view_register',
                'page_title' => 'Setting API',
                'menu_title' => 'Setting API',
                'capability' => 'manage_options',
                'menu_slug' => 'register_setting_api',
                'callback' => [$this, 'setting_api_page'],
            ],
            [
                'parent_slug' => 'view_register',
                'page_title' => 'WhatsApp',
                'menu_title' => 'WhatsApp',
                'capability' => 'manage_options',
                'menu_slug' => 'uniq_whatsapp',
                'callback' => [$this, 'whatsapp_page'],
            ],
            [
                'parent_slug' => 'view_register',
                'page_title' => 'Import Excel',
                'menu_title' => 'Import Excel',
                'capability' => 'manage_options',
                'menu_slug' => 'import_excel',
                'callback' => [$this, 'import_excel_page'],
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Instalasi & upgrade
    // ------------------------------------------------------------------
    public function activate()
    {
        $this->prepareTable();
        $this->migrate_legacy();
        update_option(self::DB_VERSION_OPTION, UNIQ_FORM_VERSION);
    }

    /**
     * Dulu CREATE TABLE dijalankan di setiap request. Sekarang hanya
     * saat aktivasi / versi plugin berubah.
     */
    public function maybe_upgrade()
    {
        if (get_option(self::DB_VERSION_OPTION) !== UNIQ_FORM_VERSION) {
            $this->activate();
        }
    }

    /**
     * Pindahkan pengaturan dari versi lama (<= 1.3).
     */
    private function migrate_legacy()
    {
        // 1. credential.json di folder plugin -> option (lalu file boleh dihapus)
        $legacy = UNIQ_FORM_PATH.'credential.json';
        if (! get_option('uniq_google_sa') && is_readable($legacy)) {
            $json = file_get_contents($legacy);
            $data = json_decode($json, true);
            if (is_array($data) && isset($data['private_key'])) {
                update_option('uniq_google_sa', $json, false);
            }
        }

        // 2. pengaturan WA lama -> option uniq_wa
        if (get_option(UniqWhatsApp::OPTION) === false) {
            $wa = UniqWhatsApp::defaults();
            // versi lama mengirim lewat Fonnte dengan isi pesan dari "Message Template"
            $wa['provider'] = 'fonnte';
            $wa['fonnte_message'] = (string) get_option('messageku', '');
            $wa['qontak_template_id'] = (string) get_option('qontak_message_id', '');
            $wa['qontak_channel_id'] = (string) get_option('qontak_channel_id', '');
            add_option(UniqWhatsApp::OPTION, $wa, '', false);
        }
    }

    private function prepareTable()
    {
        global $wpdb;
        // no_va untuk danamon, no_va2 untuk bca, no_va3 untuk mandiri
        $sql = 'CREATE TABLE IF NOT EXISTS '.$wpdb->prefix."formulir (
            form_id INT AUTO_INCREMENT PRIMARY KEY,
            no_form VARCHAR(255) NOT NULL,
            nik VARCHAR(255) NULL,
            no_va VARCHAR(255) NOT NULL,
            no_va2 VARCHAR(255) NOT NULL,
            no_va3 VARCHAR(255) NOT NULL,
            category VARCHAR(10) NOT NULL,
            bukti_transfer VARCHAR(255) NULL,
            status VARCHAR(255) NOT NULL DEFAULT 'available',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ".$wpdb->get_charset_collate();

        $wpdb->query($sql);
    }

    // ------------------------------------------------------------------
    // Pengaturan
    // ------------------------------------------------------------------
    public function settings()
    {
        $text = ['sanitize_callback' => 'sanitize_text_field'];

        register_setting('form_api', 'emailku', ['sanitize_callback' => 'sanitize_email']);
        register_setting('form_api', 'idSheet', $text);
        register_setting('form_api', 'sheet', $text);
        register_setting('form_api', 'uniq_google_sa', ['sanitize_callback' => [$this, 'sanitize_google_sa']]);

        register_setting('uniq_wa_group', UniqWhatsApp::OPTION, ['sanitize_callback' => ['UniqWhatsApp', 'sanitize']]);
    }

    /**
     * JSON service account. Kosong = pertahankan yang lama.
     */
    public function sanitize_google_sa($value)
    {
        $old = get_option('uniq_google_sa', '');
        $value = trim((string) wp_unslash($value));

        if (! empty($_POST['uniq_google_sa_clear'])) {
            return '';
        }
        if ($value === '') {
            return $old;
        }

        $data = json_decode($value, true);
        if (! is_array($data) || empty($data['private_key']) || empty($data['client_email'])) {
            add_settings_error('uniq_google_sa', 'invalid', 'JSON service account tidak valid, kredensial lama tetap dipakai.');

            return $old;
        }

        return $value;
    }

    public function admin_notices()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $link = function ($slug, $label) {
            return '<a href="'.esc_url(admin_url('admin.php?page='.$slug)).'">'.esc_html($label).'</a>';
        };

        if (! GSheet::is_configured()) {
            echo '<div class="notice notice-error"><p><strong>UNIQ Form:</strong> Google Sheet belum lengkap diatur, pendaftaran tidak akan bisa disimpan. Buka '.$link('register_setting_api', 'Setting API').'.</p></div>';
        }

        foreach (['credential.json', 'drive.json'] as $f) {
            if (file_exists(UNIQ_FORM_PATH.$f)) {
                echo '<div class="notice notice-warning"><p><strong>UNIQ Form:</strong> File <code>'.esc_html($f).'</code> masih ada di folder plugin dan bisa diunduh publik. Isinya sudah dipindah ke database, hapus file ini lewat FTP/File Manager.</p></div>';
            }
        }

        if (UniqWhatsApp::settings()['provider'] === 'fonnte') {
            echo '<div class="notice notice-warning"><p><strong>UNIQ Form:</strong> Notifikasi WA masih memakai Fonnte (tidak resmi). Ganti ke API resmi di '.$link('uniq_whatsapp', 'halaman WhatsApp').'.</p></div>';
        }
    }

    // ------------------------------------------------------------------
    // Halaman admin
    // ------------------------------------------------------------------
    public function view_register()
    {
        require_once UNIQ_FORM_PATH.'admin/view_register.php';
    }

    public function import_excel_page()
    {
        require_once UNIQ_FORM_PATH.'admin/import.php';
    }

    public function setting_api_page()
    {
        require_once UNIQ_FORM_PATH.'admin/setting_api_page.php';
    }

    public function whatsapp_page()
    {
        require_once UNIQ_FORM_PATH.'admin/whatsapp_page.php';
    }

    public function add_admin_menu()
    {
        foreach ($this->pages as $page) {
            add_menu_page($page['page_title'], $page['menu_title'], $page['capability'], $page['menu_slug'], $page['callback'], $page['icon_url'], $page['position']);
        }
        foreach ($this->subpages as $page) {
            add_submenu_page($page['parent_slug'], $page['page_title'], $page['menu_title'], $page['capability'], $page['menu_slug'], $page['callback']);
        }
    }

    // ------------------------------------------------------------------
    // Shortcode & aset
    // ------------------------------------------------------------------
    public function confirm()
    {
        ob_start();
        require UNIQ_FORM_PATH.'templates/confirm.php';

        return ob_get_clean();
    }

    public function forms()
    {
        ob_start();
        require UNIQ_FORM_PATH.'templates/forms.php';

        return ob_get_clean();
    }

    public function register_admin_style($hook)
    {
        if (strpos((string) $hook, 'view_register') === false && strpos((string) $hook, 'uniq_') === false
            && strpos((string) $hook, 'register_setting_api') === false && strpos((string) $hook, 'import_excel') === false) {
            return;
        }

        wp_enqueue_style('adminku', UNIQ_FORM_URL.'adminku.css', [], UNIQ_FORM_VERSION);
        wp_enqueue_script('adminku', UNIQ_FORM_URL.'adminku.js', ['jquery'], UNIQ_FORM_VERSION, true);
        wp_localize_script('adminku', 'adminAjax', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE_ADMIN),
        ]);
    }

    public function register_style()
    {
        wp_enqueue_style('uniqForm', UNIQ_FORM_URL.'uniqForm.css', [], UNIQ_FORM_VERSION, 'all');
        wp_enqueue_style('j-ui', UNIQ_FORM_URL.'css/jquery-ui.css', [], '1.12.1', 'all');
        wp_enqueue_script('j-ui', UNIQ_FORM_URL.'js/jquery-ui.js', ['jquery'], '1.12.1', true);
        wp_enqueue_script('uniqForm', UNIQ_FORM_URL.'uniqForm.js', ['jquery', 'j-ui'], UNIQ_FORM_VERSION, true);
        wp_localize_script('uniqForm', 'myAjax', [
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE_FRONT),
        ]);
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------
    private function gsheet()
    {
        if (! $this->gsheet) {
            $this->gsheet = new GSheet(get_option('idSheet', ''), get_option('sheet', ''));
        }

        return $this->gsheet;
    }

    private function fail($err, $field = '', $status = 400)
    {
        wp_send_json_error(['err' => $err, 'field' => $field], $status);
    }

    /**
     * Nonce + rate limit untuk endpoint publik.
     */
    private function verify_public_request()
    {
        if (! check_ajax_referer(self::NONCE_FRONT, 'security', false)) {
            $this->fail('Sesi form kedaluwarsa, silakan muat ulang halaman lalu coba lagi.', '', 403);
        }

        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
        $key = 'uniq_rl_'.md5($ip);
        $hits = (int) get_transient($key);
        if ($hits >= (int) apply_filters('uniq_form_rate_limit', self::RATE_LIMIT)) {
            $this->fail('Terlalu banyak percobaan, silakan tunggu sebentar lalu coba lagi.', '', 429);
        }
        set_transient($key, $hits + 1, self::RATE_WINDOW);
    }

    private function verify_admin_request()
    {
        if (! current_user_can('manage_options')) {
            $this->fail('Anda tidak memiliki izin.', '', 403);
        }
        if (! check_ajax_referer(self::NONCE_ADMIN, 'nonce', false)) {
            $this->fail('Sesi habis, silakan muat ulang halaman.', '', 403);
        }
    }

    /**
     * Cegah formula injection di Google Sheets / Excel:
     * nilai yang diawali = + - @ dianggap rumus.
     */
    private function neutralize($value)
    {
        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }

    private function clean_text($value)
    {
        return $this->neutralize(sanitize_text_field((string) $value));
    }

    private function clean_digits($value)
    {
        return preg_replace('/\D+/', '', (string) $value);
    }

    /**
     * Validasi bukti pembayaran (data URL base64).
     * Mengembalikan [pesanError|null, dataUrlAman|null].
     * Tipe file ditentukan dari ISI file, bukan dari klaim klien.
     */
    private function validate_bukti($dataUrl)
    {
        $dataUrl = is_string($dataUrl) ? $dataUrl : '';
        $pos = strpos($dataUrl, ',');

        if ($pos === false || strncmp($dataUrl, 'data:', 5) !== 0 || strpos(substr($dataUrl, 0, $pos), ';base64') === false) {
            return ['Format bukti pembayaran tidak valid', null];
        }

        $b64 = substr($dataUrl, $pos + 1);
        if (strlen($b64) > (self::MAX_BUKTI_BYTES * 4 / 3) + 8) {
            return ['Ukuran bukti pembayaran terlalu besar', null];
        }

        $bin = base64_decode($b64, true);
        if ($bin === false || $bin === '') {
            return ['Format bukti pembayaran tidak valid', null];
        }
        if (strlen($bin) > self::MAX_BUKTI_BYTES) {
            return ['Ukuran bukti pembayaran terlalu besar', null];
        }

        $info = @getimagesizefromstring($bin);
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (! $info || ! in_array($info['mime'], $allowed, true)) {
            return ['Bukti pembayaran harus berupa gambar JPG, PNG, atau WEBP', null];
        }

        return [null, 'data:'.$info['mime'].';base64,'.base64_encode($bin)];
    }

    /**
     * Ambil kolom pertama dari tiap baris Google Sheet sebagai string.
     */
    private function first_column($rows)
    {
        $out = [];
        foreach ((array) $rows as $row) {
            $out[] = trim((string) (is_array($row) ? reset($row) : $row));
        }

        return $out;
    }

    public function getExist($column, $value)
    {
        global $wpdb;

        // nama kolom tidak bisa di-prepare, jadi whitelist
        $allowed = ['no_form', 'nik', 'no_va', 'no_va2', 'no_va3'];
        if (! in_array($column, $allowed, true)) {
            return false;
        }

        return (bool) $wpdb->get_row($wpdb->prepare(
            'SELECT form_id FROM '.$wpdb->prefix.'formulir WHERE `'.$column.'` = %s LIMIT 1',
            $value
        ));
    }

    public function getExistVA($value)
    {
        global $wpdb;

        return (bool) $wpdb->get_row($wpdb->prepare(
            'SELECT form_id FROM '.$wpdb->prefix.'formulir WHERE no_va = %s OR no_va2 = %s OR no_va3 = %s LIMIT 1',
            $value,
            $value,
            $value
        ));
    }

    public function getFormulir($jenjang)
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM '.$wpdb->prefix."formulir WHERE category = %s AND status <> 'taken' ORDER BY no_form LIMIT 1",
            $jenjang
        ));
    }

    /**
     * Ambil & kunci satu nomor formulir. UPDATE bersyarat memastikan dua
     * pendaftar yang submit bersamaan tidak mendapat nomor yang sama.
     */
    private function reserveFormulir($jenjang, $nik)
    {
        global $wpdb;

        for ($i = 0; $i < 5; $i++) {
            $row = $this->getFormulir($jenjang);
            if (! $row) {
                return null;
            }
            $ok = $wpdb->query($wpdb->prepare(
                'UPDATE '.$wpdb->prefix."formulir SET status = 'taken', nik = %s WHERE form_id = %d AND status <> 'taken'",
                $nik,
                $row->form_id
            ));
            if ($ok === 1) {
                return $row;
            }
        }

        return null;
    }

    private function releaseFormulir($formId)
    {
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix.'formulir',
            ['status' => 'available', 'nik' => null, 'bukti_transfer' => null],
            ['form_id' => (int) $formId],
            ['%s', '%s', '%s'],
            ['%d']
        );
    }

    public function send_mail($to, $subject, $message)
    {
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        $recipients = array_filter([$to, $this->email]);

        return (bool) wp_mail($recipients, $subject, $message, $headers);
    }

    // ------------------------------------------------------------------
    // Endpoint publik
    // ------------------------------------------------------------------
    public function register_now()
    {
        $this->verify_public_request();
        $in = wp_unslash($_POST);

        $get = function ($key) use ($in) {
            return (isset($in[$key]) && is_scalar($in[$key])) ? (string) $in[$key] : '';
        };

        // --- jenjang & bank ---
        $jenjang = sanitize_key($get('jenjang'));
        if (! in_array($jenjang, self::JENJANG, true)) {
            $this->fail('Jenjang tidak valid', '#jenjang_tujuan');
        }
        $banking = sanitize_key($get('banking'));
        if (! in_array($banking, ['danamon', 'bca', 'mandiri'], true)) {
            $this->fail('Bank tidak valid', '#bank');
        }

        // --- sanitasi semua field; hanya key yang dikenal yang diteruskan ---
        $clean = ['jenjang' => $jenjang, 'banking' => $banking];

        $textFields = [
            'tk', 'sd', 'smp', 'sma', 'type', 'paket', 'jenis_kelamin', 'nama', 'sekolah',
            'tempat_lahir', 'status_pendaftar', 'status_saudara', 'saudara', 'bersama',
            'ayah', 'ibu', 'agama', 'ujian',
        ];
        foreach ($textFields as $key) {
            $clean[$key] = $this->clean_text($get($key));
        }
        $clean['alamat'] = $this->neutralize(sanitize_textarea_field($get('alamat')));
        foreach (['nik', 'contact', 'nisn', 'anak_ke'] as $key) {
            $clean[$key] = $this->clean_digits($get($key));
        }
        $clean['email'] = sanitize_email($get('email'));

        // --- validasi di server (validasi JS bisa dilewati) ---
        if (! preg_match('/^\d{16}$/', $clean['nik'])) {
            $this->fail('NIK/KTP harus 16 digit angka', '#nik');
        }
        if ($clean['nama'] === '') {
            $this->fail('Nama Lengkap wajib diisi', '#nama');
        }
        if (! is_email($clean['email'])) {
            $this->fail('Format email tidak valid', '#email');
        }
        if (strlen($clean['contact']) < 9) {
            $this->fail('No WA Orang tua tidak valid', '#contact');
        }
        $date = DateTime::createFromFormat('Y-m-d', $get('tanggal_lahir'));
        if (! $date || $date->format('Y-m-d') !== $get('tanggal_lahir')) {
            $this->fail('Format Tanggal Lahir tidak valid', '#tanggal_lahir');
        }
        $clean['tanggal_lahir'] = $date->format('Y-m-d');

        [$imgErr, $img] = $this->validate_bukti($get('img'));
        if ($imgErr) {
            $this->fail($imgErr, '#bukti');
        }

        if (! GSheet::is_configured()) {
            error_log('[uniq-form] Pendaftaran ditolak: Google Sheet belum diatur.');
            $this->fail('Pendaftaran sedang tidak tersedia, silakan hubungi sekolah.', '#register', 503);
        }

        // --- cek NIK di Sheet sebelum mengambil nomor formulir ---
        try {
            $nikArr = $this->first_column($this->gsheet()->getDataNIK());
        } catch (Exception $e) {
            error_log('[uniq-form] Gagal membaca Google Sheet: '.$e->getMessage());
            $this->fail('Gagal terhubung ke server pendaftaran, silakan coba lagi.', '#register', 502);
        }
        if (in_array($clean['nik'], $nikArr, true)) {
            $this->fail('Maaf NIK/KTP Anda telah didaftarkan sebelumnya', '#nik', 409);
        }

        // --- nomor yang sudah terpakai di Sheet ---
        try {
            $formArr = $this->first_column($this->gsheet()->getDataForm());
            $vaArr = $this->first_column($this->gsheet()->getDataVA());
        } catch (Exception $e) {
            error_log('[uniq-form] Gagal membaca Google Sheet: '.$e->getMessage());
            $this->fail('Gagal terhubung ke server pendaftaran, silakan coba lagi.', '#register', 502);
        }

        // --- ambil & kunci formulir yang tersedia ---
        $data = null;
        for ($try = 0; $try < 5; $try++) {
            $row = $this->reserveFormulir($jenjang, $clean['nik']);
            if (! $row) {
                break;
            }
            $vaRow = ($banking === 'bca') ? $row->no_va2 : (($banking === 'mandiri') ? $row->no_va3 : $row->no_va);

            if (in_array((string) $row->no_form, $formArr, true) || in_array((string) $vaRow, $vaArr, true)) {
                // sudah ada di Sheet tapi belum "taken" di DB: biarkan taken, ambil nomor berikutnya
                global $wpdb;
                $wpdb->update($wpdb->prefix.'formulir', ['nik' => null], ['form_id' => (int) $row->form_id], ['%s'], ['%d']);
                error_log('[uniq-form] No formulir '.$row->no_form.' sudah ada di Sheet, ditandai taken.');

                continue;
            }

            $data = $row;
            $va = (string) $vaRow;
            break;
        }
        if (! $data) {
            $this->fail('Maaf, formulir untuk jenjang ini sudah habis', '#jenjang_tujuan', 409);
        }
        $formulir = (string) $data->no_form;

        // --- simpan ---
        $buktiUrl = $this->gsheet()->uploadtolocal($img, $formulir);
        if (! $buktiUrl) {
            $this->releaseFormulir($data->form_id);
            $this->fail('Gagal menyimpan bukti pembayaran, silakan coba lagi.', '#bukti', 500);
        }

        if (! $this->gsheet()->registerToSheet($formulir, $va, $clean, $buktiUrl)) {
            $this->releaseFormulir($data->form_id);
            $this->fail('Gagal menyimpan data, silakan coba lagi.', '#register', 500);
        }

        // --- notifikasi (gagal kirim tidak membatalkan pendaftaran) ---
        $this->send_mail(
            $clean['email'],
            'No Formulir PPDB #'.$formulir,
            $this->build_registration_email($clean['nama'], $formulir, $banking, $va)
        );
        UniqWhatsApp::send_registration($clean['contact'], $clean['nama'], $formulir, $banking, $va);

        wp_send_json_success([
            'formulir' => $formulir,
            'va' => $va,
            'message' => 'Terima kasih telah melakukan pendaftaran, Nomor formulir Anda '
                .esc_html($formulir).', Bank: '.esc_html(strtoupper($banking))
                .' dengan No Virtual Account berikut: '.esc_html($va),
        ], 200);
    }

    /**
     * Isi email pendaftaran.
     */
    private function build_registration_email($nama, $formulir, $banking, $va)
    {
        $periode = date('Y').'/'.((int) date('Y') + 1);

        $messages = '<style>h1{font-size:30px} h2{font-size:24px}</style>';
        $messages .= '<div class="user_register_web">';
        $messages .= '<h1>Terima kasih Orang Tua/Wali '.esc_html($nama).' sudah berpartisipasi dalam PMB SKKK Jayapura Tahun Pelajaran '.esc_html($periode).'</h1>';
        $messages .= '<p>No. formulir :<strong>'.esc_html($formulir).'</strong></p><br>';
        $messages .= '<p>Nama Bank :<strong>'.esc_html(strtoupper($banking)).'</strong></p><br>';
        $messages .= '<p>No. Virtual Account :<strong>'.esc_html($va).'</strong></p><br>';
        $messages .= '</div>';
        $messages .= '<div class="pesan">Jika ada pertanyaan, silakan mengunjungi halaman PPDB di link berikut:  <a href="https://kalamkudusjayapura.sch.id/pmb">https://kalamkudusjayapura.sch.id/pmb</a></div>';
        $messages .= '<div style="margin-bottom:35px"></div>';
        $messages .= 'Salam,<br> Sekolah Kristen Kalam Kudus Jayapura<br><br>';
        $messages .= '------Ini adalah pesan otomatis, mohon agar tidak membalas------';

        return $messages;
    }

    public function confirm_now()
    {
        $this->verify_public_request();
        $in = wp_unslash($_POST);

        $form = (isset($in['form']) && is_scalar($in['form'])) ? sanitize_text_field((string) $in['form']) : '';
        if ($form === '') {
            $this->fail('Masukkan No Formulir Anda', '#form');
        }

        [$imgErr, $img] = $this->validate_bukti(isset($in['img']) ? $in['img'] : '');
        if ($imgErr) {
            $this->fail($imgErr, '#bukti');
        }

        try {
            $formArr = $this->first_column($this->gsheet()->getDataForm());
        } catch (Exception $e) {
            error_log('[uniq-form] Gagal membaca Google Sheet: '.$e->getMessage());
            $this->fail('Gagal terhubung ke server, silakan coba lagi.', '#form', 502);
        }
        if (! in_array($form, $formArr, true)) {
            $this->fail('No Formulir tidak ditemukan', '#form', 404);
        }
        if ($this->checkBukti($form)) {
            $this->fail('Anda Sudah Konfirmasi Sebelumnya', '#form', 409);
        }

        if (! $this->gsheet()->uploadtolocal($img, $form)) {
            $this->fail('Gagal menyimpan bukti pembayaran, silakan coba lagi.', '#bukti', 500);
        }
        wp_send_json_success(['message' => 'Terima kasih Atas Konfirmasi Anda'], 200);
    }

    public function checkBukti($no)
    {
        global $wpdb;

        $data = $wpdb->get_row($wpdb->prepare(
            'SELECT form_id FROM '.$wpdb->prefix.'formulir WHERE no_form = %s AND bukti_transfer IS NOT NULL LIMIT 1',
            $no
        ));

        return $data ? $data : false;
    }

    // ------------------------------------------------------------------
    // Endpoint admin
    // ------------------------------------------------------------------
    public function update_status()
    {
        $this->verify_admin_request();
        global $wpdb;

        $id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';

        if ($id === '' || ! in_array($status, self::STATUSES, true)) {
            $this->fail('Data tidak valid.');
        }

        $data = $wpdb->update(
            $wpdb->prefix.'formulir',
            ['status' => $status],
            ['no_form' => $id],
            ['%s'],
            ['%s']
        );

        if ($data === false) {
            $this->fail('Gagal menyimpan ke database.', '', 500);
        }

        wp_send_json_success(['message' => 'Sukses ubah status #'.$id.' menjadi '.ucfirst($status)], 200);
    }

    /**
     * Export Excel langsung diunduh (tidak lagi disimpan sebagai file publik
     * di folder wp-admin).
     */
    public function export_excel()
    {
        if (! current_user_can('manage_options')) {
            wp_die('Anda tidak memiliki izin.', 403);
        }
        check_admin_referer('uniq_export');

        global $wpdb;
        $search = isset($_POST['no_form']) ? sanitize_text_field(wp_unslash($_POST['no_form'])) : '';
        $table = $wpdb->prefix.'formulir';

        if ($search !== '') {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE no_form LIKE %s ORDER BY form_id",
                '%'.$wpdb->esc_like($search).'%'
            ));
        } else {
            $rows = $wpdb->get_results("SELECT * FROM $table ORDER BY form_id");
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['No.', 'No Formulir', 'NIK', 'NO VA DANAMON', 'NO VA BCA', 'NO VA MANDIRI', 'Kategori', 'Status'], null, 'A1');

        $r = 2;
        foreach ($rows as $i => $row) {
            $sheet->setCellValue('A'.$r, $i + 1);
            // simpan sebagai teks supaya NIK/VA panjang tidak jadi 1.23E+15
            foreach (['B' => $row->no_form, 'C' => (string) $row->nik, 'D' => $row->no_va, 'E' => $row->no_va2, 'F' => $row->no_va3] as $col => $val) {
                $sheet->setCellValueExplicit($col.$r, (string) $val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $sheet->setCellValue('G'.$r, $row->category);
            $sheet->setCellValue('H'.$r, $row->status);
            $r++;
        }
        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'data_ppdb_'.wp_date('Ymd_His').'.xlsx';
        nocache_headers();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$filename.'"');

        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        exit;
    }

    /**
     * Tombol "Kirim tes" di halaman WhatsApp.
     */
    public function wa_test()
    {
        if (! current_user_can('manage_options')) {
            wp_die('Anda tidak memiliki izin.', 403);
        }
        check_admin_referer('uniq_wa_test');

        $phone = isset($_POST['test_phone']) ? sanitize_text_field(wp_unslash($_POST['test_phone'])) : '';
        $result = UniqWhatsApp::send_registration($phone, 'Tes Pendaftar', 'TES-0001', 'bca', '1234567890');

        $back = add_query_arg([
            'page' => 'uniq_whatsapp',
            'wa_test' => $result['ok'] ? 'ok' : 'fail',
        ], admin_url('admin.php'));

        wp_safe_redirect($back);
        exit;
    }

    /**
     * Cocokkan pengaturan Qiscus dengan template asli di Qiscus.
     */
    public function wa_check_template()
    {
        if (! current_user_can('manage_options')) {
            wp_die('Anda tidak memiliki izin.', 403);
        }
        check_admin_referer('uniq_wa_check_template');

        set_transient('uniq_wa_check_'.get_current_user_id(), UniqWhatsApp::qiscus_check_template(), 10 * MINUTE_IN_SECONDS);

        wp_safe_redirect(add_query_arg(['page' => 'uniq_whatsapp', 'wa_check' => 1], admin_url('admin.php')));
        exit;
    }
}

$uniqform = new uniqForm;
