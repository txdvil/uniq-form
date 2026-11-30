// Ubah status formulir (halaman Register Form)
jQuery(function ($) {
	$('.status').on('change', function () {
		const $sel = $(this);
		const id = $sel.data('id');
		const status = $sel.val();

		if (!window.confirm(`Apakah Anda ingin mengubah status #${id} menjadi ${status}?`)) {
			$sel.val($sel.data('current')); // batal -> kembalikan pilihan
			return;
		}

		$sel.prop('disabled', true);
		$.ajax({
			type: 'post',
			dataType: 'json',
			url: adminAjax.ajaxurl,
			data: { action: 'update_status', nonce: adminAjax.nonce, id, status },
			success: function (response) {
				alert(response.data.message);
				location.reload();
			},
			error: function (xhr) {
				let msg = 'Terjadi kesalahan';
				try { msg = JSON.parse(xhr.responseText).data.err || msg; } catch (e) {}
				alert(msg);
				$sel.val($sel.data('current')).prop('disabled', false);
			}
		});
	});

	// Import Excel: tombol aktif hanya kalau mode "hapus semua" sudah dicentang konfirmasinya
	$('input[name="import_mode"]').on('change', function () {
		$('#uniq_confirm_wipe_wrap').toggle($(this).val() === 'replace');
	});

	// Halaman WhatsApp: tampilkan field sesuai provider
	const $provider = $('#uniq_wa_provider');
	function toggleProvider() {
		$('.uniq-wa-provider').hide();
		$('.uniq-wa-provider[data-provider="' + $provider.val() + '"]').show();
	}
	if ($provider.length) {
		$provider.on('change', toggleProvider);
		toggleProvider();
	}
});
