<?php
if (! defined('ABSPATH') || ! current_user_can('manage_options')) {
    exit;
}

$s = UniqWhatsApp::settings();
$opt = UniqWhatsApp::OPTION;
$log = UniqWhatsApp::get_log();

$field = function ($key, $label, $desc = '', $type = 'text') use ($s, $opt) {
    $name = $opt.'['.$key.']';
    $isSecret = in_array($key, UniqWhatsApp::SECRET_FIELDS, true);
    echo '<tr><th scope="row"><label for="'.esc_attr($key).'">'.esc_html($label).'</label></th><td>';
    if ($isSecret) {
        $has = $s[$key] !== '';
        echo '<input type="password" autocomplete="new-password" id="'.esc_attr($key).'" name="'.esc_attr($name).'" class="regular-text" value="" placeholder="'.esc_attr($has ? '•••••••• (tersimpan, kosongkan jika tidak diubah)' : '').'">';
        if ($has) {
            echo ' <label><input type="checkbox" name="'.esc_attr($opt.'['.$key.'_clear]').'" value="1"> hapus</label>';
        }
    } elseif ($type === 'textarea') {
        echo '<textarea id="'.esc_attr($key).'" name="'.esc_attr($name).'" class="large-text" rows="6">'.esc_textarea($s[$key]).'</textarea>';
    } else {
        echo '<input type="text" id="'.esc_attr($key).'" name="'.esc_attr($name).'" class="regular-text" value="'.esc_attr($s[$key]).'">';
    }
    if ($desc) {
        echo '<p class="description">'.wp_kses_post($desc).'</p>';
    }
    echo '</td></tr>';
};
?>
<div class="wrap">
	<h1>Notifikasi WhatsApp</h1>
	<?php settings_errors(); ?>

	<?php if (isset($_GET['wa_test'])) {
	    $last = $log ? $log[0] : null; ?>
		<div class="notice notice-<?php echo $_GET['wa_test'] === 'ok' ? 'success' : 'error'; ?>">
			<p><strong>Tes kirim <?php echo $_GET['wa_test'] === 'ok' ? 'berhasil' : 'gagal'; ?>:</strong>
			<?php echo $last ? esc_html($last['message']) : ''; ?></p>
		</div>
	<?php } ?>

	<p>Pesan dikirim otomatis dari server setelah pendaftaran berhasil disimpan, ke nomor <em>No WA Orang Tua</em>.
	API resmi WhatsApp mewajibkan <strong>template pesan yang sudah disetujui</strong>, dengan 4 variabel berurutan:</p>
	<p><code>{{1}}</code> nama calon siswa &nbsp; <code>{{2}}</code> no formulir &nbsp; <code>{{3}}</code> nama bank &nbsp; <code>{{4}}</code> no virtual account</p>

	<form action="options.php" method="POST">
		<?php settings_fields('uniq_wa_group'); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="uniq_wa_provider">Provider</label></th>
				<td>
					<select id="uniq_wa_provider" name="<?php echo esc_attr($opt); ?>[provider]">
						<?php foreach (UniqWhatsApp::providers() as $val => $label) { ?>
							<option value="<?php echo esc_attr($val); ?>" <?php selected($s['provider'], $val); ?>><?php echo esc_html($label); ?></option>
						<?php } ?>
					</select>
				</td>
			</tr>
		</table>

		<div class="uniq-wa-provider" data-provider="qiscus">
			<h2>Qiscus Omnichannel</h2>
			<p>Di dashboard Qiscus: <strong>Settings</strong> (App ID &amp; Secret Key), <strong>Integration &rarr; WhatsApp</strong> (Channel ID), dan <strong>Outbound &rarr; WhatsApp Broadcast Template</strong> &rarr; pilih template yang sudah <em>Approved</em> (Namespace, Nama Template, Bahasa).</p>
			<p class="description">"Berhasil" di riwayat berarti pesan <strong>diterima Qiscus</strong>. Jika pesan tetap tidak sampai (kredit habis, nomor tidak ber-WhatsApp, dsb.), alasannya dikirim Qiscus lewat webhook/terlihat di dashboard Qiscus.</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="qiscus_base_url">Server (data center)</label></th>
					<td>
						<select id="qiscus_base_url" name="<?php echo esc_attr($opt); ?>[qiscus_base_url]">
							<?php foreach (UniqWhatsApp::qiscus_servers() as $val => $label) { ?>
								<option value="<?php echo esc_attr($val); ?>" <?php selected($s['qiscus_base_url'], $val); ?>><?php echo esc_html($label); ?></option>
							<?php } ?>
						</select>
						<p class="description">Pilih sesuai lokasi akun Qiscus. Akun Indonesia memakai server Indonesia.</p>
					</td>
				</tr>
				<?php
$field('qiscus_app_id', 'App ID');
$field('qiscus_secret_key', 'Secret Key');
$field('qiscus_channel_id', 'Channel ID', 'ID channel WhatsApp di Qiscus (angka).');
$field('qiscus_namespace', 'Namespace Template', '<strong>Wajib.</strong> Salin dari detail template di Outbound &rarr; WhatsApp Broadcast Template.');
$field('qiscus_template', 'Nama Template', 'Nama persis template yang sudah Approved, contoh <code>pmb_pendaftaran</code>.');
$field('qiscus_language', 'Kode Bahasa Template', 'Harus sama dengan bahasa template, misalnya <code>id</code> (Indonesia) atau <code>en</code>.');
?>
			</table>
		</div>

		<div class="uniq-wa-provider" data-provider="meta">
			<h2>Meta WhatsApp Cloud API</h2>
			<p>Ambil data di <a href="https://business.facebook.com/" target="_blank" rel="noopener">Meta Business Suite</a> &rarr; WhatsApp Manager, dan <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Meta for Developers</a> &rarr; aplikasi Anda &rarr; WhatsApp &rarr; API Setup.</p>
			<table class="form-table" role="presentation">
				<?php
                $field('meta_phone_number_id', 'Phone Number ID', 'Angka ID nomor pengirim (bukan nomor WA-nya).');
$field('meta_token', 'Access Token', 'Gunakan token <strong>permanen</strong> dari System User (Business Settings &rarr; System Users), bukan token sementara 24 jam.');
$field('meta_template', 'Nama Template', 'Nama template yang sudah berstatus <em>Approved</em>, contoh: <code>pmb_pendaftaran</code>.');
$field('meta_language', 'Kode Bahasa Template', 'Harus sama persis dengan bahasa template, misalnya <code>id</code>.');
$field('meta_api_version', 'Versi Graph API', 'Contoh <code>v23.0</code>. Biarkan bawaan kecuali ada alasan khusus.');
?>
			</table>
		</div>

		<div class="uniq-wa-provider" data-provider="qontak">
			<h2>Mekari Qontak</h2>
			<p>Isi <strong>Access Token</strong> dari dashboard Qontak (Settings &rarr; API), atau kosongkan lalu isi username/password + client ID/secret untuk login otomatis.</p>
			<table class="form-table" role="presentation">
				<?php
$field('qontak_token', 'Access Token');
$field('qontak_username', 'Username (email)');
$field('qontak_password', 'Password');
$field('qontak_client_id', 'Client ID');
$field('qontak_client_secret', 'Client Secret');
$field('qontak_template_id', 'Message Template ID', 'ID template WhatsApp yang sudah disetujui di Qontak.');
$field('qontak_channel_id', 'Channel Integration ID');
$field('qontak_language', 'Kode Bahasa', 'Biasanya <code>id</code>.');
$field('qontak_to_name', 'Nama penerima (label)', 'Label kontak di Qontak, misalnya "PMB SKKK Jayapura".');
?>
			</table>
		</div>

		<div class="uniq-wa-provider" data-provider="fonnte">
			<h2>Fonnte (tidak resmi)</h2>
			<p style="color:#b32d2e">Fonnte memakai WhatsApp biasa, bukan API resmi, jadi nomornya bisa diblokir WhatsApp. Pakai hanya selama transisi.</p>
			<table class="form-table" role="presentation">
				<?php
$field('fonnte_token', 'Token Fonnte');
$field('fonnte_message', 'Isi Pesan', 'Variabel: <code>{name}</code> nama, <code>{var1}</code> no formulir, <code>{var2}</code> bank, <code>{var3}</code> no VA.', 'textarea');
?>
			</table>
		</div>

		<?php submit_button(); ?>
	</form>

	<hr>
	<h2>Cek Template Qiscus</h2>
	<p>Mengambil data template dari Qiscus lalu mencocokkannya dengan pengaturan yang <strong>sudah disimpan</strong> (kredensial, Channel ID, namespace, bahasa, jumlah variabel, header, tombol). Tidak mengirim pesan.</p>
	<?php
    $check = isset($_GET['wa_check']) ? get_transient('uniq_wa_check_'.get_current_user_id()) : false;
if (is_array($check)) {
    delete_transient('uniq_wa_check_'.get_current_user_id());
    $icons = ['ok' => ['&#10004;', '#008a20'], 'error' => ['&#10008;', '#b32d2e'], 'warn' => ['!', '#996800'], 'info' => ['&#8505;', '#2271b1']]; ?>
		<div class="notice notice-<?php echo $check['ok'] ? 'success' : 'error'; ?> inline" style="padding:8px 12px">
			<p><strong><?php echo $check['ok'] ? 'Template cocok dengan pengaturan.' : 'Ada yang tidak cocok:'; ?></strong></p>
			<ul style="margin-left:0">
			<?php foreach ($check['items'] as $it) {
			    $ic = isset($icons[$it[0]]) ? $icons[$it[0]] : $icons['info']; ?>
				<li><span style="color:<?php echo esc_attr($ic[1]); ?>;font-weight:bold;display:inline-block;width:1.4em"><?php echo $ic[0]; ?></span><?php echo esc_html($it[1]); ?></li>
			<?php } ?>
			</ul>
		</div>
	<?php
} ?>
	<form method="POST" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
		<input type="hidden" name="action" value="uniq_wa_check_template">
		<?php wp_nonce_field('uniq_wa_check_template'); ?>
		<input type="submit" class="button" value="Cek Template Qiscus">
	</form>

	<h2>Kirim Tes</h2>
	<p>Mengirim pesan dengan data contoh (formulir <code>TES-0001</code>, BCA, VA <code>1234567890</code>) memakai pengaturan yang <strong>sudah disimpan</strong>.</p>
	<form method="POST" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
		<input type="hidden" name="action" value="uniq_wa_test">
		<?php wp_nonce_field('uniq_wa_test'); ?>
		<input type="text" name="test_phone" placeholder="08xxxxxxxxxx" required>
		<input type="submit" class="button" value="Kirim Tes">
	</form>

	<?php $lastQ = get_option('uniq_wa_last_qiscus');
if (is_array($lastQ)) {
    $pretty = json_decode($lastQ['request'], true);
    $pretty = $pretty ? wp_json_encode($pretty, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $lastQ['request']; ?>
		<details style="margin:1em 0">
			<summary><strong>Permintaan terakhir ke Qiscus</strong> (<?php echo esc_html($lastQ['time'].' — HTTP '.$lastQ['http']); ?>) — salin ini jika menghubungi support Qiscus</summary>
<textarea readonly class="large-text code" rows="18" onclick="this.select()"><?php echo esc_textarea("Waktu: {$lastQ['time']} (WIT)\nPOST {$lastQ['url']}\nHeader: Qiscus-App-Id, Qiscus-Secret-Key (disembunyikan), Content-Type: application/json\n\nBody:\n{$pretty}\n\nRespons HTTP {$lastQ['http']}:\n{$lastQ['response']}"); ?></textarea>
		</details>
	<?php
} ?>

	<h2>Riwayat Pengiriman (<?php echo esc_html(count($log)); ?> terakhir)</h2>
	<table class="widefat striped">
		<thead><tr><th>Waktu</th><th>Provider</th><th>Nomor</th><th>Formulir</th><th>Status</th><th>Keterangan</th></tr></thead>
		<tbody>
		<?php if (! $log) { ?>
			<tr><td colspan="6">Belum ada pengiriman.</td></tr>
		<?php } ?>
		<?php foreach ($log as $row) { ?>
			<tr>
				<td><?php echo esc_html($row['time']); ?></td>
				<td><?php echo esc_html($row['provider']); ?></td>
				<td><?php echo esc_html($row['phone']); ?></td>
				<td><?php echo esc_html($row['formulir']); ?></td>
				<td><?php echo $row['ok'] ? '<span style="color:#008a20">Berhasil</span>' : '<span style="color:#b32d2e">Gagal</span>'; ?></td>
				<td><?php echo esc_html($row['message']); ?></td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
</div>
