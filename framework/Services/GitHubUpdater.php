<?php
/**
 * Update otomatis dari GitHub Releases (repo publik).
 *
 * Cara kerja:
 *  - Cek https://api.github.com/repos/{repo}/releases/latest (cache 6 jam).
 *  - Kalau tag rilis (mis. v1.5.1) > versi terpasang, WordPress menampilkan
 *    update biasa di Dashboard → Updates / Plugins, dan ikut auto-update
 *    bila diaktifkan.
 *  - Paket yang diunduh: aset rilis `uniq-form.zip` (dibuat GitHub Actions,
 *    sudah berisi vendor/). Jika aset tidak ada, update tidak ditawarkan.
 *  - Folder `images/` (bukti transfer versi lama yang tersimpan di dalam folder
 *    plugin) diamankan sebelum update lalu dikembalikan setelahnya.
 */
if (! defined('ABSPATH')) {
    exit;
}

class UniqGitHubUpdater
{
    const REPO = 'txdvil/uniq-form';

    const ASSET = 'uniq-form.zip';

    const CACHE_KEY = 'uniq_form_gh_release';

    const CACHE_TTL = 21600; // 6 jam

    /** Folder di dalam plugin yang tidak boleh hilang saat update. */
    const KEEP_DIRS = ['images'];

    private $file;

    private $basename;

    private $slug;

    private $version;

    public function __construct($file, $version)
    {
        $this->file = $file;
        $this->basename = plugin_basename($file);
        $this->slug = dirname($this->basename);
        $this->version = $version;

        add_filter('pre_set_site_transient_update_plugins', [$this, 'check_update']);
        add_filter('plugins_api', [$this, 'plugin_info'], 20, 3);
        add_filter('upgrader_pre_install', [$this, 'backup_dirs'], 10, 2);
        add_filter('upgrader_source_selection', [$this, 'fix_source_dir'], 10, 4);
        add_filter('upgrader_post_install', [$this, 'restore_dirs'], 10, 3);
        add_action('upgrader_process_complete', [$this, 'clear_cache'], 10, 0);
        add_filter('plugin_action_links_'.$this->basename, [$this, 'action_links']);
        add_action('admin_post_uniq_check_update', [$this, 'force_check']);
    }

    // ------------------------------------------------------------------
    // Data rilis
    // ------------------------------------------------------------------
    private function get_release($force = false)
    {
        $cached = get_site_transient(self::CACHE_KEY);
        if (! $force && is_array($cached)) {
            return $cached;
        }

        $res = wp_remote_get('https://api.github.com/repos/'.self::REPO.'/releases/latest', [
            'timeout' => 10,
            'headers' => [
                'Accept' => 'application/vnd.github+json',
                'User-Agent' => 'uniq-form-updater',
            ],
        ]);

        $release = ['version' => '', 'package' => '', 'url' => '', 'body' => '', 'date' => ''];

        if (! is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) {
            $json = json_decode(wp_remote_retrieve_body($res), true);
            if (is_array($json) && empty($json['draft']) && empty($json['prerelease']) && ! empty($json['tag_name'])) {
                $release['version'] = ltrim($json['tag_name'], 'vV');
                $release['url'] = isset($json['html_url']) ? $json['html_url'] : '';
                $release['body'] = isset($json['body']) ? (string) $json['body'] : '';
                $release['date'] = isset($json['published_at']) ? $json['published_at'] : '';
                foreach ((array) ($json['assets'] ?? []) as $asset) {
                    if (($asset['name'] ?? '') === self::ASSET && ! empty($asset['browser_download_url'])) {
                        $release['package'] = $asset['browser_download_url'];
                    }
                }
            }
            set_site_transient(self::CACHE_KEY, $release, self::CACHE_TTL);
        } else {
            // gagal (mis. limit API GitHub): coba lagi 1 jam lagi
            set_site_transient(self::CACHE_KEY, $release, HOUR_IN_SECONDS);
        }

        return $release;
    }

    private function has_update($release)
    {
        return $release['version'] !== ''
            && $release['package'] !== ''
            && version_compare($release['version'], $this->version, '>');
    }

    // ------------------------------------------------------------------
    // Hook WordPress
    // ------------------------------------------------------------------
    public function check_update($transient)
    {
        if (! is_object($transient)) {
            return $transient;
        }

        $release = $this->get_release();
        $item = (object) [
            'id' => 'github.com/'.self::REPO,
            'slug' => $this->slug,
            'plugin' => $this->basename,
            'new_version' => $release['version'] ?: $this->version,
            'url' => 'https://github.com/'.self::REPO,
            'package' => $release['package'],
            'requires_php' => '7.4',
        ];

        if ($this->has_update($release)) {
            $transient->response[$this->basename] = $item;
        } else {
            $item->new_version = $this->version;
            $transient->no_update[$this->basename] = $item;
            unset($transient->response[$this->basename]);
        }

        return $transient;
    }

    public function plugin_info($result, $action, $args)
    {
        if ($action !== 'plugin_information' || empty($args->slug) || $args->slug !== $this->slug) {
            return $result;
        }

        $release = $this->get_release();

        return (object) [
            'name' => 'UNIQ Form by PXA',
            'slug' => $this->slug,
            'version' => $release['version'] ?: $this->version,
            'author' => 'wira',
            'homepage' => 'https://github.com/'.self::REPO,
            'download_link' => $release['package'],
            'requires_php' => '7.4',
            'last_updated' => $release['date'],
            'sections' => [
                'changelog' => $release['body'] !== ''
                    ? wpautop(esc_html($release['body']))
                    : '<p>Lihat <a href="'.esc_url($release['url']).'">catatan rilis di GitHub</a>.</p>',
            ],
        ];
    }

    private function is_this_plugin($hook_extra)
    {
        return isset($hook_extra['plugin']) && $hook_extra['plugin'] === $this->basename;
    }

    private function backup_root()
    {
        $up = wp_upload_dir(null, false);

        return trailingslashit($up['basedir']).'uniq-form-update-backup';
    }

    /** Salin folder yang harus dipertahankan ke uploads sebelum folder plugin dihapus. */
    public function backup_dirs($response, $hook_extra)
    {
        if (is_wp_error($response) || ! $this->is_this_plugin($hook_extra)) {
            return $response;
        }

        $pluginDir = WP_PLUGIN_DIR.'/'.$this->slug;
        foreach (self::KEEP_DIRS as $dir) {
            $src = $pluginDir.'/'.$dir;
            if (! is_dir($src)) {
                continue;
            }
            $dst = $this->backup_root().'/'.$dir;
            wp_mkdir_p($dst);
            // cadangan bukti transfer tidak boleh diakses publik
            @file_put_contents($this->backup_root().'/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($this->backup_root().'/index.php', "<?php // Silence\n");
            if (! $this->copy_dir($src, $dst)) {
                return new WP_Error('uniq_backup', 'Update dibatalkan: folder '.$dir.'/ gagal diamankan. Periksa izin tulis folder uploads.');
            }
        }

        return $response;
    }

    /** Pastikan nama folder hasil ekstrak = slug plugin (uniq-form). */
    public function fix_source_dir($source, $remote_source, $upgrader, $hook_extra = [])
    {
        global $wp_filesystem;

        if (! $this->is_this_plugin($hook_extra) || is_wp_error($source)) {
            return $source;
        }

        $wanted = trailingslashit($remote_source).$this->slug.'/';
        if (untrailingslashit($source) === untrailingslashit($wanted)) {
            return $source;
        }
        if ($wp_filesystem && $wp_filesystem->move(untrailingslashit($source), untrailingslashit($wanted), true)) {
            return $wanted;
        }

        return $source;
    }

    /** Kembalikan folder yang diamankan ke folder plugin yang baru. */
    public function restore_dirs($response, $hook_extra, $result)
    {
        if (! $this->is_this_plugin($hook_extra)) {
            return $response;
        }

        $dest = ! empty($result['destination']) ? untrailingslashit($result['destination']) : WP_PLUGIN_DIR.'/'.$this->slug;
        foreach (self::KEEP_DIRS as $dir) {
            $src = $this->backup_root().'/'.$dir;
            if (! is_dir($src)) {
                continue;
            }
            wp_mkdir_p($dest.'/'.$dir);
            if ($this->copy_dir($src, $dest.'/'.$dir)) {
                $this->delete_dir($src);
            }
            // kalau gagal, cadangan tetap ada di uploads/uniq-form-update-backup/
        }

        return $response;
    }

    public function clear_cache()
    {
        delete_site_transient(self::CACHE_KEY);
    }

    public function action_links($links)
    {
        if (current_user_can('update_plugins')) {
            $url = wp_nonce_url(admin_url('admin-post.php?action=uniq_check_update'), 'uniq_check_update');
            $links[] = '<a href="'.esc_url($url).'">Cek update</a>';
        }

        return $links;
    }

    public function force_check()
    {
        if (! current_user_can('update_plugins')) {
            wp_die('Tidak diizinkan', 403);
        }
        check_admin_referer('uniq_check_update');
        $this->get_release(true);
        delete_site_transient('update_plugins');
        wp_update_plugins();
        wp_safe_redirect(self_admin_url('plugins.php'));
        exit;
    }

    // ------------------------------------------------------------------
    // Util file
    // ------------------------------------------------------------------
    private function copy_dir($src, $dst)
    {
        $ok = true;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $target = $dst.'/'.substr($item->getPathname(), strlen($src) + 1);
            if ($item->isDir()) {
                $ok = wp_mkdir_p($target) && $ok;
            } elseif (! file_exists($target) || filesize($target) !== $item->getSize()) {
                $ok = @copy($item->getPathname(), $target) && $ok;
            }
        }

        return $ok;
    }

    private function delete_dir($dir)
    {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
