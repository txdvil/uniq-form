<?php
/**
 * Pengiriman notifikasi WhatsApp.
 *
 * Provider:
 *  - meta    : WhatsApp Cloud API resmi dari Meta (graph.facebook.com)
 *  - qiscus  : Qiscus Omnichannel (BSP resmi WhatsApp)
 *              Dok: https://documentation.qiscus.com/omnichannel-chat/whatsapp-business-api
 *  - qontak  : Mekari Qontak (BSP resmi WhatsApp)
 *  - fonnte  : Fonnte (TIDAK resmi, hanya untuk masa transisi)
 *
 * Semua pengaturan disimpan di option `uniq_wa` (lihat UniqWhatsApp::defaults()).
 * Variabel template berurutan:
 *   {{1}} = nama, {{2}} = no formulir, {{3}} = bank, {{4}} = no VA
 */
if (! defined('ABSPATH')) {
    exit;
}

class UniqWhatsApp
{
    const OPTION = 'uniq_wa';

    const LOG_OPTION = 'uniq_wa_log';

    const LOG_MAX = 50;

    /** Field rahasia: kalau dikosongkan saat simpan, nilai lama dipertahankan. */
    const SECRET_FIELDS = ['qiscus_secret_key', 'meta_token', 'qontak_token', 'qontak_password', 'qontak_client_secret', 'fonnte_token'];

    public static function defaults()
    {
        return [
            'provider' => 'none',
            // Qiscus Omnichannel
            'qiscus_base_url' => 'https://omnichannel.qiscus.com',
            'qiscus_app_id' => '',
            'qiscus_secret_key' => '',
            'qiscus_channel_id' => '',
            'qiscus_template' => '',
            'qiscus_namespace' => '',
            'qiscus_language' => 'id',
            // Meta Cloud API
            'meta_api_version' => 'v23.0',
            'meta_phone_number_id' => '',
            'meta_token' => '',
            'meta_template' => '',
            'meta_language' => 'id',
            // Qontak
            'qontak_token' => '',
            'qontak_username' => '',
            'qontak_password' => '',
            'qontak_client_id' => '',
            'qontak_client_secret' => '',
            'qontak_template_id' => '',
            'qontak_channel_id' => '',
            'qontak_language' => 'id',
            'qontak_to_name' => 'PMB SKKK Jayapura',
            // Fonnte (tidak resmi)
            'fonnte_token' => '',
            'fonnte_message' => '',
        ];
    }

    public static function providers()
    {
        return [
            'none' => 'Nonaktif (tidak kirim WA)',
            'qiscus' => 'Qiscus Omnichannel (resmi / BSP)',
            'meta' => 'Meta WhatsApp Cloud API (resmi)',
            'qontak' => 'Mekari Qontak (resmi / BSP)',
            'fonnte' => 'Fonnte (tidak resmi, sementara)',
        ];
    }

    /**
     * Server API Qiscus per data center (sesuai dokumentasi resmi).
     */
    public static function qiscus_servers()
    {
        return [
            'https://omnichannel.qiscus.com' => 'Indonesia (omnichannel.qiscus.com)',
            'https://omnichannel-my.qiscus.com' => 'Malaysia (omnichannel-my.qiscus.com)',
        ];
    }

    public static function settings()
    {
        $saved = get_option(self::OPTION, []);
        $s = array_merge(self::defaults(), is_array($saved) ? $saved : []);

        // 1.4.0 menyimpan alamat lama (multichannel.qiscus.com) yang tidak ada di dokumentasi
        if (! array_key_exists($s['qiscus_base_url'], self::qiscus_servers())) {
            $s['qiscus_base_url'] = self::defaults()['qiscus_base_url'];
        }

        return $s;
    }

    /**
     * sanitize_callback untuk register_setting('uniq_wa_group', 'uniq_wa').
     */
    public static function sanitize($input)
    {
        $old = self::settings();
        $input = is_array($input) ? $input : [];
        $out = [];

        foreach (self::defaults() as $key => $default) {
            $val = isset($input[$key]) ? (string) $input[$key] : '';

            if (in_array($key, self::SECRET_FIELDS, true)) {
                $val = trim($val);
                $out[$key] = ($val === '') ? $old[$key] : $val;
                if (! empty($input[$key.'_clear'])) {
                    $out[$key] = '';
                }

                continue;
            }

            $out[$key] = ($key === 'fonnte_message') ? sanitize_textarea_field($val) : sanitize_text_field($val);
        }

        if (! array_key_exists($out['provider'], self::providers())) {
            $out['provider'] = 'none';
        }
        if (! array_key_exists($out['qiscus_base_url'], self::qiscus_servers())) {
            $out['qiscus_base_url'] = self::defaults()['qiscus_base_url'];
        }
        $out['qiscus_template'] = trim($out['qiscus_template']);
        $out['qiscus_namespace'] = trim($out['qiscus_namespace']);
        $out['qiscus_language'] = trim($out['qiscus_language']);
        if (! preg_match('/^v\d+\.\d+$/', $out['meta_api_version'])) {
            $out['meta_api_version'] = self::defaults()['meta_api_version'];
        }

        // token Qontak hasil login lama tidak berlaku lagi kalau kredensial berubah
        delete_transient('uniq_qontak_token');

        return $out;
    }

    /**
     * 08xx / +62xx / 62xx / 8xx  ->  62xx (hanya angka).
     */
    public static function normalize_phone($phone)
    {
        $phone = preg_replace('/\D+/', '', (string) $phone);
        if ($phone === '') {
            return '';
        }
        if (strpos($phone, '0') === 0) {
            $phone = '62'.substr($phone, 1);
        } elseif (strpos($phone, '8') === 0) {
            $phone = '62'.$phone;
        }

        return $phone;
    }

    /**
     * Kirim notifikasi pendaftaran.
     *
     * @return array ['ok' => bool, 'message' => string]
     */
    public static function send_registration($phone, $nama, $formulir, $bank, $va)
    {
        $s = self::settings();
        $phone = self::normalize_phone($phone);
        $vars = [
            self::clean_param($nama),
            self::clean_param($formulir),
            self::clean_param(strtoupper((string) $bank)),
            self::clean_param($va),
        ];

        if ($s['provider'] === 'none') {
            return ['ok' => false, 'message' => 'Pengiriman WA nonaktif'];
        }
        if (strlen($phone) < 9) {
            $result = ['ok' => false, 'message' => 'Nomor WA tidak valid'];
        } else {
            switch ($s['provider']) {
                case 'qiscus':
                    $result = self::send_qiscus($s, $phone, $vars);
                    break;
                case 'meta':
                    $result = self::send_meta($s, $phone, $vars);
                    break;
                case 'qontak':
                    $result = self::send_qontak($s, $phone, $vars);
                    break;
                case 'fonnte':
                    $result = self::send_fonnte($s, $phone, $vars);
                    break;
                default:
                    $result = ['ok' => false, 'message' => 'Provider tidak dikenal'];
            }
        }

        self::log($s['provider'], $phone, $formulir, $result);

        return $result;
    }

    /**
     * Parameter template WA tidak boleh berisi baris baru/tab
     * atau lebih dari 4 spasi berurutan.
     */
    private static function clean_param($value)
    {
        $value = preg_replace('/\s+/', ' ', (string) $value);
        $value = trim($value);

        return $value === '' ? '-' : $value;
    }

    // ------------------------------------------------------------------
    // Qiscus Omnichannel - kirim template WhatsApp
    // POST {server}/whatsapp/v1/{app_id}/{channel_id}/messages
    // Header: Qiscus-App-Id, Qiscus-Secret-Key, Content-Type: application/json
    // Body  : {to, type:"template", template:{namespace, name,
    //          language:{policy:"deterministic", code}, components:[body]}}
    // Sukses: {"contacts":[{"input","wa_id"}],"messages":[{"id":"wamid..."}]}
    // Catatan: respons sukses hanya berarti DITERIMA Qiscus. Gagal kirim
    // (mis. kredit habis, nomor tidak ber-WA) dilaporkan lewat webhook.
    // ------------------------------------------------------------------
    private static function send_qiscus($s, $phone, $vars)
    {
        $labels = [
            'qiscus_app_id' => 'App ID',
            'qiscus_secret_key' => 'Secret Key',
            'qiscus_channel_id' => 'Channel ID',
            'qiscus_template' => 'Nama Template',
            'qiscus_namespace' => 'Namespace Template',
            'qiscus_language' => 'Kode Bahasa',
        ];
        foreach ($labels as $req => $label) {
            if ($s[$req] === '') {
                return ['ok' => false, 'message' => 'Pengaturan Qiscus belum lengkap: '.$label];
            }
        }

        $template = [
            'namespace' => $s['qiscus_namespace'],
            'name' => $s['qiscus_template'],
            'language' => ['policy' => 'deterministic', 'code' => $s['qiscus_language']],
            'components' => [
                [
                    'type' => 'body',
                    'parameters' => array_map(function ($text) {
                        return ['type' => 'text', 'text' => $text];
                    }, $vars),
                ],
            ],
        ];

        $url = sprintf(
            '%s/whatsapp/v1/%s/%s/messages',
            $s['qiscus_base_url'],
            rawurlencode($s['qiscus_app_id']),
            rawurlencode($s['qiscus_channel_id'])
        );

        $body = wp_json_encode([
            'to' => ltrim($phone, '+'), // kode negara tanpa "+", contoh 62812...
            'type' => 'template',
            'template' => $template,
        ]);

        $res = wp_remote_post($url, [
            'timeout' => 20,
            'headers' => [
                'Qiscus-App-Id' => $s['qiscus_app_id'],
                'Qiscus-Secret-Key' => $s['qiscus_secret_key'],
                'Content-Type' => 'application/json',
            ],
            'body' => $body,
        ]);

        if (is_wp_error($res)) {
            return ['ok' => false, 'message' => 'Koneksi ke Qiscus gagal: '.$res->get_error_message()];
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $raw = (string) wp_remote_retrieve_body($res);

        // simpan permintaan & respons terakhir (Secret Key TIDAK disimpan) untuk dikirim ke support Qiscus
        update_option('uniq_wa_last_qiscus', [
            'time' => current_time('mysql'),
            'url' => $url,
            'request' => $body,
            'http' => $code,
            'response' => mb_substr($raw, 0, 2000),
        ], false);
        $json = json_decode($raw, true);
        $json = is_array($json) ? $json : [];

        if ($code >= 200 && $code < 300 && empty($json['errors']) && empty($json['error'])) {
            if (! empty($json['messages'][0]['id'])) {
                $waId = ! empty($json['contacts'][0]['wa_id']) ? ', wa_id '.$json['contacts'][0]['wa_id'] : '';

                return ['ok' => true, 'message' => 'Diterima Qiscus (id '.$json['messages'][0]['id'].$waId.')'];
            }

            return ['ok' => true, 'message' => 'Diterima Qiscus (HTTP '.$code.', tanpa message id)'];
        }

        return ['ok' => false, 'message' => 'HTTP '.$code.' - '.self::qiscus_error($code, $json, $raw)];
    }

    /**
     * Ambil pesan error yang bisa dibaca dari berbagai bentuk respons Qiscus.
     */
    private static function qiscus_error($code, $json, $raw)
    {
        $msg = '';
        if (! empty($json['errors'][0]) && is_array($json['errors'][0])) {
            $e = $json['errors'][0];
            $parts = [];
            foreach (['code', 'title', 'message', 'details'] as $k) {
                if (isset($e[$k]) && is_scalar($e[$k]) && $e[$k] !== '') {
                    $parts[] = (string) $e[$k];
                }
            }
            if (isset($e['error_data']['details']) && is_string($e['error_data']['details'])) {
                $parts[] = $e['error_data']['details'];
            }
            $msg = implode(' - ', array_unique($parts));
        } elseif (isset($json['errors']['message']) && is_string($json['errors']['message'])) {
            $msg = $json['errors']['message'];
        } elseif (! empty($json['errors']) && is_string($json['errors'])) {
            $msg = $json['errors'];
        } elseif (isset($json['error']['message'])) {
            $msg = (string) $json['error']['message'];
        } elseif (isset($json['error']) && is_string($json['error'])) {
            $msg = $json['error'];
        } elseif (isset($json['message'])) {
            $msg = is_string($json['message']) ? $json['message'] : wp_json_encode($json['message']);
        } else {
            $msg = mb_substr(trim(wp_strip_all_tags($raw)), 0, 200);
        }

        $hint = [
            401 => 'cek App ID / Secret Key',
            403 => 'cek App ID / Secret Key / Channel ID',
            404 => 'cek Channel ID dan server (Indonesia/Malaysia)',
            500 => 'Qiscus tidak menyebut penyebabnya; biasanya template/namespace/bahasa/jumlah variabel atau Channel ID tidak cocok. Klik "Cek Template Qiscus"',
        ];
        if (isset($hint[$code])) {
            $msg = trim($msg.' ('.$hint[$code].')');
        }

        return $msg === '' ? 'respons kosong' : $msg;
    }

    // ------------------------------------------------------------------
    // Meta WhatsApp Cloud API
    // ------------------------------------------------------------------
    private static function send_meta($s, $phone, $vars)
    {
        foreach (['meta_phone_number_id', 'meta_token', 'meta_template'] as $req) {
            if ($s[$req] === '') {
                return ['ok' => false, 'message' => 'Pengaturan Meta belum lengkap ('.$req.')'];
            }
        }

        $params = array_map(function ($text) {
            return ['type' => 'text', 'text' => $text];
        }, $vars);

        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'template',
            'template' => [
                'name' => $s['meta_template'],
                'language' => ['code' => $s['meta_language'] ?: 'id'],
                'components' => [
                    ['type' => 'body', 'parameters' => $params],
                ],
            ],
        ];

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            rawurlencode($s['meta_api_version']),
            rawurlencode($s['meta_phone_number_id'])
        );

        $res = wp_remote_post($url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer '.$s['meta_token'],
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($body),
        ]);

        if (is_wp_error($res)) {
            return ['ok' => false, 'message' => $res->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($res);
        $json = json_decode(wp_remote_retrieve_body($res), true);

        if ($code >= 200 && $code < 300 && ! empty($json['messages'][0]['id'])) {
            return ['ok' => true, 'message' => 'Terkirim (id '.$json['messages'][0]['id'].')'];
        }

        $err = isset($json['error']['message']) ? $json['error']['message'] : 'HTTP '.$code;
        if (isset($json['error']['error_data']['details'])) {
            $err .= ' - '.$json['error']['error_data']['details'];
        }

        return ['ok' => false, 'message' => $err];
    }

    // ------------------------------------------------------------------
    // Mekari Qontak
    // ------------------------------------------------------------------
    private static function qontak_token($s)
    {
        if ($s['qontak_token'] !== '') {
            return $s['qontak_token'];
        }

        $cached = get_transient('uniq_qontak_token');
        if ($cached) {
            return $cached;
        }

        foreach (['qontak_username', 'qontak_password', 'qontak_client_id', 'qontak_client_secret'] as $req) {
            if ($s[$req] === '') {
                return new WP_Error('qontak', 'Isi Access Token Qontak, atau lengkapi username/password/client ID/client secret');
            }
        }

        $res = wp_remote_post('https://service-chat.qontak.com/api/open/v1/oauth/token', [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json'],
            'body' => [
                'username' => $s['qontak_username'],
                'password' => $s['qontak_password'],
                'grant_type' => 'password',
                'client_id' => $s['qontak_client_id'],
                'client_secret' => $s['qontak_client_secret'],
            ],
        ]);
        if (is_wp_error($res)) {
            return $res;
        }

        $json = json_decode(wp_remote_retrieve_body($res), true);
        if (empty($json['access_token'])) {
            return new WP_Error('qontak', 'Login Qontak gagal (HTTP '.wp_remote_retrieve_response_code($res).')');
        }

        $ttl = isset($json['expires_in']) ? max(60, (int) $json['expires_in'] - 300) : DAY_IN_SECONDS;
        set_transient('uniq_qontak_token', $json['access_token'], $ttl);

        return $json['access_token'];
    }

    private static function send_qontak($s, $phone, $vars)
    {
        foreach (['qontak_template_id', 'qontak_channel_id'] as $req) {
            if ($s[$req] === '') {
                return ['ok' => false, 'message' => 'Pengaturan Qontak belum lengkap ('.$req.')'];
            }
        }

        $token = self::qontak_token($s);
        if (is_wp_error($token)) {
            return ['ok' => false, 'message' => $token->get_error_message()];
        }

        $names = ['parent', 'no_formulir', 'nama_bank', 'no_va'];
        $body = [];
        foreach ($vars as $i => $text) {
            $body[] = ['key' => (string) ($i + 1), 'value_text' => $text, 'value' => $names[$i]];
        }

        $payload = [
            'to_name' => $s['qontak_to_name'] ?: 'PMB',
            'to_number' => $phone,
            'message_template_id' => $s['qontak_template_id'],
            'channel_integration_id' => $s['qontak_channel_id'],
            'language' => ['code' => $s['qontak_language'] ?: 'id'],
            'parameters' => ['body' => $body, 'buttons' => []],
        ];

        $res = wp_remote_post('https://service-chat.qontak.com/api/open/v1/broadcasts/whatsapp/direct', [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
        ]);

        if (is_wp_error($res)) {
            return ['ok' => false, 'message' => $res->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($res);
        $json = json_decode(wp_remote_retrieve_body($res), true);

        if ($code === 401) {
            delete_transient('uniq_qontak_token');
        }
        if ($code >= 200 && $code < 300 && (! isset($json['status']) || $json['status'] === 'success')) {
            return ['ok' => true, 'message' => 'Terkirim'];
        }

        $err = 'HTTP '.$code;
        if (isset($json['error']['messages'])) {
            $err .= ' - '.implode('; ', (array) $json['error']['messages']);
        } elseif (isset($json['error']['message'])) {
            $err .= ' - '.$json['error']['message'];
        }

        return ['ok' => false, 'message' => $err];
    }

    // ------------------------------------------------------------------
    // Fonnte (tidak resmi)
    // ------------------------------------------------------------------
    private static function send_fonnte($s, $phone, $vars)
    {
        if ($s['fonnte_token'] === '' || $s['fonnte_message'] === '') {
            return ['ok' => false, 'message' => 'Token atau isi pesan Fonnte belum diisi'];
        }

        // Fonnte: target "nomor|var1|var2|..." diisi ke {name},{var1},{var2},{var3}
        // urutan lama: nama | formulir | bank | va
        $res = wp_remote_post('https://api.fonnte.com/send', [
            'timeout' => 15,
            'headers' => ['Authorization' => $s['fonnte_token']],
            'body' => [
                'target' => $phone.'|'.implode('|', str_replace('|', '/', $vars)),
                'message' => $s['fonnte_message'],
                'delay' => '10',
            ],
        ]);

        if (is_wp_error($res)) {
            return ['ok' => false, 'message' => $res->get_error_message()];
        }

        $json = json_decode(wp_remote_retrieve_body($res), true);
        if (! empty($json['status'])) {
            return ['ok' => true, 'message' => 'Terkirim'];
        }

        return ['ok' => false, 'message' => isset($json['reason']) ? (string) $json['reason'] : 'Gagal'];
    }

    // ------------------------------------------------------------------
    // Log
    // ------------------------------------------------------------------
    /**
     * Bandingkan pengaturan plugin dengan template asli di Qiscus.
     * API: GET {server}/api/v3/admin/hsm?name=..&page=1&limit=5
     *
     * @return array ['ok' => bool, 'items' => [[level, text], ...]]
     *               level: ok | warn | error | info
     */
    public static function qiscus_check_template()
    {
        $s = self::settings();
        $items = [];
        $add = function ($level, $text) use (&$items) {
            $items[] = [$level, $text];
        };

        foreach (['qiscus_app_id' => 'App ID', 'qiscus_secret_key' => 'Secret Key', 'qiscus_template' => 'Nama Template'] as $k => $label) {
            if ($s[$k] === '') {
                $add('error', $label.' belum diisi.');

                return ['ok' => false, 'items' => $items];
            }
        }

        $url = add_query_arg([
            'name' => rawurlencode($s['qiscus_template']),
            'page' => 1,
            'limit' => 5,
        ], $s['qiscus_base_url'].'/api/v3/admin/hsm');

        $res = wp_remote_get($url, [
            'timeout' => 20,
            'headers' => [
                'Qiscus-App-Id' => $s['qiscus_app_id'],
                'Qiscus-Secret-Key' => $s['qiscus_secret_key'],
            ],
        ]);
        if (is_wp_error($res)) {
            $add('error', 'Koneksi ke Qiscus gagal: '.$res->get_error_message());

            return ['ok' => false, 'items' => $items];
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $raw = (string) wp_remote_retrieve_body($res);
        $json = json_decode($raw, true);
        $json = is_array($json) ? $json : [];

        if ($code === 401 || $code === 403) {
            $add('error', 'App ID / Secret Key ditolak Qiscus (HTTP '.$code.'). Cek ulang di menu Settings Qiscus, dan pastikan server (Indonesia/Malaysia) benar.');

            return ['ok' => false, 'items' => $items];
        }
        if ($code < 200 || $code >= 300) {
            $add('error', 'Daftar template tidak bisa diambil: HTTP '.$code.' - '.self::qiscus_error($code, $json, $raw));

            return ['ok' => false, 'items' => $items];
        }
        $add('ok', 'App ID & Secret Key diterima Qiscus.');

        $templates = isset($json['data']['hsm_templates']) && is_array($json['data']['hsm_templates']) ? $json['data']['hsm_templates'] : [];
        $tpl = null;
        $nearby = [];
        foreach ($templates as $t) {
            $name = isset($t['name']) ? (string) $t['name'] : '';
            $nearby[] = $name;
            if ($name === $s['qiscus_template']) {
                $tpl = $t;
                break;
            }
        }
        if (! $tpl) {
            foreach ($templates as $t) {
                if (strcasecmp((string) ($t['name'] ?? ''), $s['qiscus_template']) === 0) {
                    $add('error', 'Nama template beda huruf besar/kecil. Di Qiscus: "'.$t['name'].'", di plugin: "'.$s['qiscus_template'].'".');

                    return ['ok' => false, 'items' => $items];
                }
            }
            $add('error', 'Template "'.$s['qiscus_template'].'" tidak ditemukan di Qiscus.'.($nearby ? ' Yang mirip: '.implode(', ', array_filter($nearby)).'.' : ''));

            return ['ok' => false, 'items' => $items];
        }
        $add('ok', 'Template "'.$tpl['name'].'" ditemukan'.(isset($tpl['category']) ? ' (kategori '.$tpl['category'].')' : '').'.');

        $ok = true;

        // channel
        $tplChannel = isset($tpl['channel_id']) ? (string) $tpl['channel_id'] : '';
        if ($tplChannel !== '' && $tplChannel !== (string) $s['qiscus_channel_id']) {
            $ok = false;
            $add('error', 'Channel ID tidak cocok. Template ini milik channel '.$tplChannel.(! empty($tpl['channel_name']) ? ' ('.$tpl['channel_name'].')' : '').', sedangkan plugin memakai "'.$s['qiscus_channel_id'].'".');
        } elseif ($tplChannel !== '') {
            $add('ok', 'Channel ID cocok ('.$tplChannel.').');
        }

        // namespace
        $tplNs = isset($tpl['namespace']) ? (string) $tpl['namespace'] : '';
        if ($tplNs !== '' && $tplNs !== $s['qiscus_namespace']) {
            $ok = false;
            $add('error', 'Namespace tidak cocok. Di Qiscus: '.$tplNs.' (di plugin: "'.$s['qiscus_namespace'].'").');
        } elseif ($tplNs !== '') {
            $add('ok', 'Namespace cocok.');
        }

        // bahasa
        $details = isset($tpl['hsm_details']) && is_array($tpl['hsm_details']) ? $tpl['hsm_details'] : [];
        $detail = null;
        $langs = [];
        foreach ($details as $d) {
            $langs[] = (string) ($d['language'] ?? '');
            if ((string) ($d['language'] ?? '') === $s['qiscus_language']) {
                $detail = $d;
            }
        }
        if (! $detail) {
            $add('error', 'Bahasa "'.$s['qiscus_language'].'" tidak ada di template ini. Bahasa yang tersedia: '.(implode(', ', array_filter($langs)) ?: '-').'.');

            return ['ok' => false, 'items' => $items];
        }
        $add('ok', 'Bahasa "'.$s['qiscus_language'].'" tersedia.');

        // status persetujuan (nilai mentah dari Qiscus)
        if (isset($detail['approval_status'])) {
            $st = is_scalar($detail['approval_status']) ? (string) $detail['approval_status'] : wp_json_encode($detail['approval_status']);
            // Qiscus mengisi "NONE" bila tidak ada alasan penolakan
            $rr = trim((string) ($detail['rejection_reason'] ?? ''));
            $hasReason = $rr !== '' && ! in_array(strtoupper($rr), ['NONE', 'NULL', '-', 'N/A'], true);
            if ($hasReason) {
                $ok = false;
                $add('error', 'Template ditolak (status '.$st.'): '.$rr);
            } elseif ($st === '1') {
                $add('ok', 'Template berstatus Approved (status 1).');
            } else {
                $add('info', 'Status persetujuan di Qiscus: '.$st.'. Pastikan template berstatus Approved di dashboard.');
            }
        }

        // jumlah variabel body
        if (isset($detail['number_of_arguments'])) {
            $n = (int) $detail['number_of_arguments'];
            if ($n !== 4) {
                $ok = false;
                $add('error', 'Template punya '.$n.' variabel, plugin mengirim 4 ({{1}} nama, {{2}} no formulir, {{3}} bank, {{4}} no VA). Buat template dengan tepat 4 variabel di isi pesan.');
            } else {
                $add('ok', 'Jumlah variabel cocok (4).');
            }
        }

        // header
        $hType = strtolower((string) ($detail['header_type'] ?? ''));
        $hContent = (string) ($detail['header_content'] ?? '');
        if ($hType !== '' || $hContent !== '') {
            $add('info', 'Header template: '.($hType ?: '-').($hContent !== '' ? ' "'.$hContent.'"' : ''));
        }
        if (in_array($hType, ['image', 'document', 'video'], true)) {
            $ok = false;
            $add('error', 'Template memakai header '.$hType.'. Plugin belum mengirim header media. Pakai template tanpa header atau header teks biasa.');
        } elseif ($hType === 'text' && strpos($hContent, '{{') !== false) {
            $ok = false;
            $add('error', 'Header template berisi variabel ('.$hContent.'). Plugin hanya mengisi variabel di isi pesan. Pakai header teks tanpa variabel.');
        }

        // tombol URL dinamis
        $buttons = isset($detail['buttons']) && is_array($detail['buttons']) ? $detail['buttons'] : [];
        foreach ($buttons as $i => $b) {
            $bJson = is_array($b) ? wp_json_encode($b) : (string) $b;
            if (strpos($bJson, '{{') !== false) {
                $ok = false;
                $add('error', 'Tombol #'.($i + 1).' berisi variabel ('.$bJson.'). Plugin belum mengisi variabel tombol. Pakai URL statis tanpa {{1}}.');
            } else {
                $add('info', 'Tombol #'.($i + 1).': '.$bJson);
            }
        }

        if (! empty($detail['content'])) {
            $add('info', 'Isi template: '.$detail['content']);
        }

        if ($ok) {
            $add('ok', 'Pengaturan plugin cocok dengan template. Jika Kirim Tes tetap HTTP 500, cek saldo/kredit Qiscus dan status nomor pengirim, lalu hubungi support Qiscus dengan waktu pengiriman dari Riwayat.');
        }

        return ['ok' => $ok, 'items' => $items];
    }

    private static function log($provider, $phone, $formulir, $result)
    {
        $log = get_option(self::LOG_OPTION, []);
        $log = is_array($log) ? $log : [];

        array_unshift($log, [
            'time' => current_time('mysql'),
            'provider' => $provider,
            // simpan sebagian saja, cukup untuk melacak
            'phone' => strlen($phone) > 6 ? substr($phone, 0, 5).str_repeat('*', strlen($phone) - 8).substr($phone, -3) : $phone,
            'formulir' => (string) $formulir,
            'ok' => ! empty($result['ok']),
            'message' => mb_substr((string) $result['message'], 0, 300),
        ]);

        update_option(self::LOG_OPTION, array_slice($log, 0, self::LOG_MAX), false);
    }

    public static function get_log()
    {
        $log = get_option(self::LOG_OPTION, []);

        return is_array($log) ? $log : [];
    }
}
