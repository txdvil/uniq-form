<?php
if (! defined('ABSPATH') || ! current_user_can('manage_options')) {
    exit;
}

$email = (string) get_option('emailku', '');
$idSheet = (string) get_option('idSheet', '');
$sheet = (string) get_option('sheet', '');
$sa = json_decode((string) get_option('uniq_google_sa', ''), true);
$fromConstant = defined('UNIQ_GOOGLE_CREDENTIALS');
?>
<div class="wrap">
	<h1>Setting API</h1>
	<?php settings_errors(); ?>

	<form action="options.php" method="POST">
		<?php settings_fields('form_api'); ?>

		<h2>Google Sheet</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="idSheet">Sheet ID</label></th>
				<td><input type="text" id="idSheet" name="idSheet" class="regular-text" value="<?php echo esc_attr($idSheet); ?>">
				<p class="description">Bagian di antara <code>/d/</code> dan <code>/edit</code> pada URL Google Sheet.</p></td>
			</tr>
			<tr>
				<th scope="row"><label for="sheet">Nama Sheet (tab)</label></th>
				<td><input type="text" id="sheet" name="sheet" class="regular-text" value="<?php echo esc_attr($sheet); ?>" placeholder="Formulir4"></td>
			</tr>
			<tr>
				<th scope="row"><label for="uniq_google_sa">Kredensial Service Account</label></th>
				<td>
					<?php if ($fromConstant) { ?>
						<p><strong>Dipakai dari wp-config.php</strong> (<code>UNIQ_GOOGLE_CREDENTIALS</code>).</p>
					<?php } elseif (is_array($sa) && ! empty($sa['client_email'])) { ?>
						<p>Tersimpan: <code><?php echo esc_html($sa['client_email']); ?></code></p>
						<label><input type="checkbox" name="uniq_google_sa_clear" value="1"> Hapus kredensial tersimpan</label>
					<?php } else { ?>
						<p style="color:#b32d2e"><strong>Belum ada kredensial.</strong></p>
					<?php } ?>
					<textarea id="uniq_google_sa" name="uniq_google_sa" class="large-text code" rows="5" placeholder="Tempel isi file JSON service account di sini. Kosongkan untuk tetap memakai yang tersimpan."></textarea>
					<p class="description">Isi JSON disimpan di database, bukan di folder plugin. Spreadsheet harus di-share ke email service account di atas sebagai Editor.</p>
				</td>
			</tr>
		</table>

		<h2>Email</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="emailku">Email admin (CC)</label></th>
				<td><input type="email" id="emailku" name="emailku" class="regular-text" value="<?php echo esc_attr($email); ?>">
				<p class="description">Salinan email pendaftaran juga dikirim ke alamat ini.</p></td>
			</tr>
		</table>

		<p>Pengaturan notifikasi WhatsApp ada di menu <a href="<?php echo esc_url(admin_url('admin.php?page=uniq_whatsapp')); ?>">WhatsApp</a>.</p>

		<?php submit_button(); ?>
	</form>
</div>
