<?php
if (! defined('ABSPATH') || ! current_user_can('manage_options')) {
    exit;
}

global $wpdb;
$table = $wpdb->prefix.'formulir';
$search = isset($_GET['no_form']) ? sanitize_text_field(wp_unslash($_GET['no_form'])) : '';

if ($search !== '') {
    $data = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE no_form LIKE %s ORDER BY form_id",
        '%'.$wpdb->esc_like($search).'%'
    ));
} else {
    $data = $wpdb->get_results("SELECT * FROM $table ORDER BY form_id");
}

$total = count($data);
$taken = count(array_filter($data, function ($r) {
    return $r->status === 'taken';
}));
?>
<div class="form_table">
	<div class="form_table_wrapper wrap">
		<h1>Register Form</h1>
		<p><?php echo esc_html($total); ?> formulir &middot; <?php echo esc_html($taken); ?> terpakai &middot; <?php echo esc_html($total - $taken); ?> tersedia</p>

		<div class="filtering">
			<form method="GET" class="form_container">
				<input type="hidden" name="page" value="view_register">
				<input type="text" name="no_form" class="formku" placeholder="No Formulir" value="<?php echo esc_attr($search); ?>">
				<input type="submit" value="Cari">
			</form>
			<form method="POST" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="form_container">
				<input type="hidden" name="action" value="uniq_export">
				<input type="hidden" name="no_form" value="<?php echo esc_attr($search); ?>">
				<?php wp_nonce_field('uniq_export'); ?>
				<input type="submit" class="excel" value="Export Excel">
			</form>
		</div>

		<div class="body_table">
			<table class="table">
				<thead>
					<tr>
						<th>No Formulir</th>
						<th>No VA Danamon</th>
						<th>No VA BCA</th>
						<th>No VA Mandiri</th>
						<th>NIK</th>
						<th>Category</th>
						<th>Bukti</th>
						<th>Status</th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ($data as $form) { ?>
					<tr>
						<td><?php echo esc_html($form->no_form); ?></td>
						<td><?php echo esc_html($form->no_va); ?></td>
						<td><?php echo esc_html($form->no_va2); ?></td>
						<td><?php echo esc_html($form->no_va3); ?></td>
						<td><?php echo esc_html((string) $form->nik); ?></td>
						<td><?php echo esc_html($form->category); ?></td>
						<td>
							<?php if ($form->bukti_transfer) { ?>
								<a href="<?php echo esc_url($form->bukti_transfer); ?>" target="_blank" rel="noopener"><img width="100" src="<?php echo esc_url($form->bukti_transfer); ?>" alt=""></a>
							<?php } else { ?>-<?php } ?>
						</td>
						<td>
							<select data-id="<?php echo esc_attr($form->no_form); ?>" data-current="<?php echo esc_attr($form->status); ?>" name="status" class="status">
								<option value="taken" <?php selected($form->status, 'taken'); ?>>Taken</option>
								<option value="available" <?php selected($form->status, 'available'); ?>>Available</option>
							</select>
						</td>
					</tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
