<?php
if (! defined('ABSPATH') || ! current_user_can('manage_options')) {
    exit;
}

global $wpdb;
$table_name = $wpdb->prefix.'formulir';
$notice = '';
$notice_type = 'success';

if (isset($_POST['uniq_import'])) {
    check_admin_referer('uniq_import');

    $mode = (isset($_POST['import_mode']) && $_POST['import_mode'] === 'replace') ? 'replace' : 'append';
    $file = isset($_FILES['import_excel']) ? $_FILES['import_excel'] : null;
    $ext = $file ? strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)) : '';

    if (! $file || $file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'])) {
        $notice = 'File belum dipilih atau gagal diunggah.';
        $notice_type = 'error';
    } elseif (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
        $notice = 'File harus .xlsx, .xls, atau .csv.';
        $notice_type = 'error';
    } elseif ($mode === 'replace' && empty($_POST['confirm_wipe'])) {
        $notice = 'Centang konfirmasi dulu untuk mode "Hapus semua lalu impor".';
        $notice_type = 'error';
    } else {
        try {
            $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name'])->getActiveSheet()->toArray();
            array_shift($rows); // header

            $wpdb->query('START TRANSACTION');
            if ($mode === 'replace') {
                $wpdb->query("DELETE FROM $table_name");
            }

            $added = 0;
            $skipped = 0;
            foreach ($rows as $row) {
                // kolom: [0]No, [1]No Formulir, [2]NIK, [3]VA Danamon, [4]VA BCA, [5]VA Mandiri, [6]Kategori
                $no_form = trim((string) ($row[1] ?? ''));
                $category = strtolower(trim((string) ($row[6] ?? '')));

                if ($no_form === '' || ! in_array($category, uniqForm::JENJANG, true)) {
                    $skipped++;

                    continue;
                }
                if ($mode === 'append' && $wpdb->get_var($wpdb->prepare("SELECT form_id FROM $table_name WHERE no_form = %s", $no_form))) {
                    $skipped++;

                    continue;
                }

                $ok = $wpdb->insert($table_name, [
                    'no_form' => $no_form,
                    'no_va' => trim((string) ($row[3] ?? '')),
                    'no_va2' => trim((string) ($row[4] ?? '')),
                    'no_va3' => trim((string) ($row[5] ?? '')),
                    'category' => $category,
                    'status' => 'available',
                ]);
                if ($ok === false) {
                    throw new Exception($wpdb->last_error ?: 'Gagal insert '.$no_form);
                }
                $added++;
            }

            $wpdb->query('COMMIT');
            $notice = sprintf('Impor selesai: %d baris ditambahkan, %d baris dilewati (kosong, kategori salah, atau sudah ada).', $added, $skipped);
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            $notice = 'Impor gagal, tidak ada data yang diubah: '.$e->getMessage();
            $notice_type = 'error';
        }
    }
}
?>
<div class="form_table">
	<div class="form_table_wrapper wrap">
		<h1>Import Excel</h1>

		<?php if ($notice) { ?>
			<div class="notice notice-<?php echo esc_attr($notice_type); ?>"><p><?php echo esc_html($notice); ?></p></div>
		<?php } ?>

		<p>Format kolom: <code>No | No Formulir | NIK | VA Danamon | VA BCA | VA Mandiri | Kategori (tk/sd/smp/sma)</code>. Baris pertama dianggap judul.</p>

		<form method="POST" enctype="multipart/form-data">
			<?php wp_nonce_field('uniq_import'); ?>
			<p><input type="file" name="import_excel" accept=".xlsx,.xls,.csv" required></p>
			<p>
				<label><input type="radio" name="import_mode" value="append" checked> Tambahkan (nomor formulir yang sudah ada dilewati)</label><br>
				<label><input type="radio" name="import_mode" value="replace"> Hapus semua lalu impor (status "taken" ikut hilang!)</label>
			</p>
			<p id="uniq_confirm_wipe_wrap" style="display:none">
				<label><input type="checkbox" name="confirm_wipe" value="1"> Saya yakin ingin menghapus seluruh data formulir yang ada.</label>
			</p>
			<p><input type="submit" name="uniq_import" class="button button-primary" value="Import"></p>
		</form>
	</div>
</div>
