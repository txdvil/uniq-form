<?php
/**
 * Akses Google Sheet + penyimpanan bukti pembayaran.
 */
if (! defined('ABSPATH')) {
    exit;
}

class GSheet
{
    public $sheetID;

    public $sheet;

    /** @var Google_Service_Sheets|null */
    private $services;

    public function __construct($sheetID, $sheet)
    {
        $this->sheetID = (string) $sheetID;
        $this->sheet = (string) $sheet;
    }

    /**
     * Kredensial service account, urutan prioritas:
     *  1. konstanta UNIQ_GOOGLE_CREDENTIALS di wp-config.php (path file JSON di luar public_html)
     *  2. isi JSON yang ditempel di halaman Setting API (option uniq_google_sa)
     */
    public static function auth_config()
    {
        if (defined('UNIQ_GOOGLE_CREDENTIALS') && is_readable(UNIQ_GOOGLE_CREDENTIALS)) {
            return UNIQ_GOOGLE_CREDENTIALS;
        }

        $json = get_option('uniq_google_sa', '');
        $data = $json ? json_decode($json, true) : null;

        return (is_array($data) && isset($data['private_key'])) ? $data : null;
    }

    public static function is_configured()
    {
        return self::auth_config() !== null && get_option('idSheet') && get_option('sheet');
    }

    private function service()
    {
        if ($this->services) {
            return $this->services;
        }

        $auth = self::auth_config();
        if (! $auth) {
            throw new Exception('Kredensial Google belum diatur di halaman Setting API.');
        }
        if ($this->sheetID === '' || $this->sheet === '') {
            throw new Exception('SheetID / nama Sheet belum diatur di halaman Setting API.');
        }

        $client = new Google_Client;
        $client->setApplicationName('Register Form');
        $client->setScopes(Google_Service_Sheets::SPREADSHEETS);
        $client->setAuthConfig($auth);

        $this->services = new Google_Service_Sheets($client);

        return $this->services;
    }

    /**
     * Nama sheet dikutip supaya nama yang ada spasinya tetap jalan.
     */
    private function range($cells)
    {
        return "'".str_replace("'", "''", $this->sheet)."'!".$cells;
    }

    public function registerToSheet($formulir, $va, $data, $bukti)
    {
        $jenjang = $data['jenjang'];
        $tipe = in_array($jenjang, ['tk', 'sd', 'smp', 'sma'], true) ? $data[$jenjang] : '';
        $kelas = strtoupper($jenjang).'/'.strtoupper($tipe);

        // urutan kolom SAMA dengan versi lama (A..Z)
        $values = [
            $formulir,
            $va,
            $kelas,
            $data['jenis_kelamin'],
            $data['nama'],
            $data['nik'],
            $data['sekolah'],
            $data['alamat'],
            $data['tempat_lahir'],
            $data['tanggal_lahir'],
            $data['status_pendaftar'],
            ucfirst($data['status_saudara']),
            ucfirst($data['bersama']),
            ($data['saudara'] ? $data['saudara'] : '-'),
            ($data['email'] ? $data['email'] : '-'),
            $data['ayah'],
            $data['ibu'],
            $data['contact'],
            current_time('mysql'),
            $bukti,
            $data['agama'],
            $data['nisn'],
            $data['anak_ke'],
            ($data['ujian'] ? $data['ujian'] : '-'),
            $data['type'],
            $data['paket'],
        ];
        $values = array_map('strval', $values);

        try {
            $this->service()->spreadsheets_values->append(
                $this->sheetID,
                $this->range('A2:Z2'),
                new Google_Service_Sheets_ValueRange(['values' => [$values]]),
                ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS']
            );

            return true;
        } catch (Exception $e) {
            error_log('[uniq-form] Gagal menulis ke Google Sheet: '.$e->getMessage());

            return false;
        }
    }

    private function column($cells)
    {
        $response = $this->service()->spreadsheets_values->get($this->sheetID, $this->range($cells));

        return $response->getValues() ?: [];
    }

    public function getDataNIK()
    {
        return $this->column('F2:F');
    }

    public function getDataForm()
    {
        return $this->column('A2:A');
    }

    public function getDataVA()
    {
        return $this->column('B2:B');
    }

    /**
     * Folder bukti pembayaran: wp-content/uploads/uniq-form/
     * (dulu di folder plugin -> ikut terhapus saat plugin di-update,
     *  dan nama file mudah ditebak dari nomor formulir).
     */
    public static function upload_dir()
    {
        $up = wp_upload_dir();
        $dir = trailingslashit($up['basedir']).'uniq-form/';
        $url = trailingslashit($up['baseurl']).'uniq-form/';

        if (! is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        if (! file_exists($dir.'index.php')) {
            @file_put_contents($dir.'index.php', "<?php // Silence is golden.\n");
        }
        if (! file_exists($dir.'.htaccess')) {
            // tidak boleh ada skrip yang dijalankan & tidak boleh listing folder
            @file_put_contents($dir.'.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh)$\">\n  Require all denied\n</FilesMatch>\n");
        }

        return [$dir, $url];
    }

    /**
     * Simpan bukti pembayaran. $media = data URL yang SUDAH divalidasi
     * (uniqForm::validate_bukti), jadi mime sudah pasti jpeg/png/webp.
     *
     * @return string|false URL file
     */
    public function uploadtolocal($media, $name)
    {
        global $wpdb;

        if (! preg_match('#^data:image/(jpeg|png|webp);base64,#', $media, $m)) {
            return false;
        }
        $bin = base64_decode(substr($media, strpos($media, ',') + 1), true);
        if ($bin === false) {
            return false;
        }

        [$dir, $url] = self::upload_dir();
        $ext = ($m[1] === 'jpeg') ? 'jpg' : $m[1];
        $safeName = sanitize_file_name((string) $name);
        // nama acak supaya bukti orang lain tidak bisa ditebak
        $file = $safeName.'-'.wp_generate_password(16, false, false).'.'.$ext;

        if (! file_put_contents($dir.$file, $bin)) {
            error_log('[uniq-form] Gagal menyimpan bukti ke '.$dir);

            return false;
        }

        $fileUrl = $url.$file;
        $wpdb->update(
            $wpdb->prefix.'formulir',
            ['bukti_transfer' => $fileUrl],
            ['no_form' => (string) $name],
            ['%s'],
            ['%s']
        );

        return $fileUrl;
    }
}
