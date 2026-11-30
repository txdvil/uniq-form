var $ = jQuery;
$(document).ready(function (e) {

	var prefixError = 'Oops!! ';
	const MAX_FILE_KB = 500;
	const LEVELS = ['tk', 'sd', 'smp', 'sma'];

	// ---------- helpers ----------
	const hideError = () => $('.validation').hide().find('.error').remove();

	function showError(msg, field, delay = 3000) {
		const $v = $('.validation');
		$v.find('.error').remove();
		$v.show().append(`<span class="error">${prefixError + msg}</span>`);
		const $f = field ? $(field) : $();
		if ($f.length) {
			window.scrollTo(0, $f.offset().top - 100);
			$f.addClass('err').focus();
		}
		setTimeout(hideError, delay);
	}

	function showSuccess(message) {
		const back = $('input[name="_wp_http_referer"]').val() || window.location.pathname;
		const $wrap = $('<div class="success_wrap"></div>')
			.append($('<span></span>').text(message))
			.append($('<a class="btn">CLOSE</a>').attr('href', back));
		$('.validation').show().append($('<div class="success"></div>').append($wrap));
	}

	// responseText bisa bukan JSON (mis. error 500 berupa HTML)
	function parseError(xhr) {
		try {
			return JSON.parse(xhr.responseText).data || {};
		} catch (e) {
			return {};
		}
	}

	const v = (sel) => $(sel).val();
	const empty = (sel) => !v(sel);
	const active = (sel) => $(sel).hasClass('active');

	const tooBig = (file) => file.size / 1024 > MAX_FILE_KB;
	const fileLimitMsg = `Maksimal upload file ${MAX_FILE_KB}KB`;

	// register
	$("#tanggal_lahir").datepicker({
		dateFormat: 'yy-mm-dd',
		changeMonth: true,
		changeYear: true
	});

	$('#tk,#sd,#smp,#sma,#jurusan').parent().hide();
	$('#status_kandung, #peserta_ujian, #type, #paket').hide();

	const jenjang = $('#jenjang_tujuan');

	jenjang.on('change', function () {
		const level = $(this).val();

		$('#paket').val('').hide();
		$('#type option[value="gcc"]').remove();
		$('#type').hide();

		LEVELS.forEach((l) => {
			const $el = $('#' + l);
			if (l === level) {
				$el.addClass('active').parent().show();
			} else {
				$el.removeClass('active').val('').parent().hide();
			}
		});

		const $jurusan = $('#jurusan');
		if (level === 'sma') {
			$jurusan.addClass('active').parent().show();
		} else {
			$jurusan.removeClass('active').val('').parent().hide();
		}

		$('#peserta_ujian').toggle(level === 'smp' || level === 'sma');
		hideError();

	})

	$('#tk,#sd,#smp,#sma').on('change', function () {
		$('#type').show();
		const level = jenjang.val();
		const kelas = $(this).val();
		const gcc = ['tk', 'smp', 'sma'].includes(level)
			|| (level === 'sd' && ['1', '2', '3', '4'].includes(kelas));

		$('#type option[value="gcc"]').remove();
		if (gcc) $('#type').append(new Option('Global Christian Class (GCC)', 'gcc'));
	});

	$('#type').on('change', function () {
		if (jenjang.val() === 'tk') $('#paket').show();
	});





	$('input[name="status_bersaudara"]').on('change', function () {
		$('#status_kandung').toggle($(this).val() === 'ya');
	});

	$('#nik,#contact').on('input', function () {
		let value = $(this).val().replace(/[^0-9]/g, "");
		$(this).val(value)
	})

	// preview bukti pembayaran
	$('#bukti').on('change', function () {
		const $input = $(this);
		const file = $input.prop('files')[0];
		$('#bukti + img').remove();
		if (!file) return; // user batal pilih file

		const reader = new FileReader();
		reader.onload = (e) => {
			$input.after(`<img id="img_bukti" width="100px" height="auto" src="${e.target.result}" alt=""/>`);
		};
		reader.readAsDataURL(file);
	});


	let register = $('#form_register ');
	register.on('submit', function (e) {

		e.preventDefault();
		e.stopPropagation();

		let btn = $('#register ');
		const statusSaudara = $('input[name="status_bersaudara"]:checked');
		const bersama = $('input[name="status_bersama"]:checked');
		const saudara = $('input.saudara');
		const banking = $('#bank');
		const files = $('#bukti').prop('files')[0];
		const img = $('#img_bukti').attr('src');

		// urutan = prioritas pesan error
		const rules = [
			[empty('#jenjang_tujuan'), 'Jenjang Tujuan wajib diisi', '#jenjang_tujuan'],
			[active('#tk') && empty('#tk'), 'TK wajib diisi', '#tk'],
			[active('#sd') && empty('#sd'), 'SD wajib diisi', '#sd'],
			[active('#smp') && empty('#smp'), 'SMP wajib diisi', '#smp'],
			[active('#sma') && empty('#sma'), 'SMA wajib diisi', '#sma'],
			[empty('#type'), 'Jenis Kelas wajib diisi', '#type'],
			[active('#tk') && empty('#paket'), 'Paket wajib diisi', '#paket'],
			[empty('#nama'), 'Nama Lengkap wajib diisi', '#nama'],
			[empty('#jenis_kelamin'), 'Jenis Kelamin wajib diisi', '#jenis_kelamin'],
			[empty('#nik'), 'NIK/KTP wajib diisi', '#nik'],
			[empty('#alamat'), 'Alamat wajib diisi', '#alamat'],
			[empty('#tempat_lahir'), 'Tempat Lahir wajib diisi', '#tempat_lahir'],
			[empty('#tanggal_lahir'), 'Tanggal Lahir wajib diisi', '#tanggal_lahir'],
			[empty('#status_pendaftar'), 'Status Pendaftar wajib diisi', '#status_pendaftar'],
			[empty('#anak_ke'), 'Anak ke wajib diisi', '#anak_ke'],
			// radio tidak punya id, jadi selector pakai name
			[!statusSaudara.length, 'Status Bersaudara dengan siswa SKKK wajib diisi', 'input[name="status_bersaudara"]:first'],
			[statusSaudara.val() === 'ya' && !saudara.first().val(), 'Saudara wajib diisi', 'input.saudara:first'],
			[!bersama.length, 'Status bersaudara mendaftar bersamaan wajib diisi', 'input[name="status_bersama"]:first'],
			[empty('#email'), 'Email wajib diisi', '#email'],
			[empty('#ayah'), 'Nama ayah wajib diisi', '#ayah'],
			[empty('#ibu'), 'Nama ibu wajib diisi', '#ibu'],
			[empty('#contact'), 'No WA Orang tua wajib diisi', '#contact'],
			[empty('#agama'), 'Agama wajib diisi', '#agama'],
			[!banking.val() || banking.val() === '-1', 'Masukkan Bank', '#bank'],
			[!files, 'Masukkan bukti pembayaran', '#bukti'],
			[files && tooBig(files), fileLimitMsg, '#bukti'],
		];

		const failed = rules.find((r) => r[0]);
		if (failed) {
			showError(failed[1], failed[2], 1000);
			return;
		}

		$('input,select').removeClass('err');
		hideError();

		// konfirmasi DULU, baru tombol di-disable (sebelumnya tombol macet kalau user klik "Cancel")
		if (!confirm('Apakah data yang Anda isi sudah sesuai?')) return;

		btn.prop('disabled', true).val('Please wait...');
		const resetBtn = () => btn.prop('disabled', false).val('Register');


		$.ajax({
			type: 'post',
			dataType: 'json',
			url: myAjax.ajaxurl,
			data: {
				action: 'register_now',
				security: myAjax.nonce,
				nik: v('#nik'),
				jenjang: jenjang.val(),
				tk: v('#tk'),
				sd: v('#sd'),
				smp: v('#smp'),
				sma: v('#sma'),
				type: $('#type').find(':selected').text(),
				paket: $('#paket').find(':selected').text(),
				jenis_kelamin: v('#jenis_kelamin'),
				nama: v('#nama'),
				sekolah: v('#sekolah'),
				alamat: v('#alamat'),
				tempat_lahir: v('#tempat_lahir'),
				tanggal_lahir: v('#tanggal_lahir'),
				status_pendaftar: $('#status_pendaftar').find(':selected').text(),
				status_saudara: statusSaudara.val(),
				saudara: saudara.val(),
				bersama: bersama.val(),
				email: v('#email'),
				ayah: v('#ayah'),
				ibu: v('#ibu'),
				contact: v('#contact'),
				nisn: v('#nisn'),
				agama: v('#agama'),
				anak_ke: v('#anak_ke'),
				ujian: v('#ujian'),
				banking: banking.val(),
				img
			},
			success: function (response) {
				const d = response.data || {};
				if (d.message) {
					// notifikasi WA sekarang dikirim dari server (register_now)
					showSuccess(d.message);
				} else {
					resetBtn();
				}
			},
			error: function (xhr) {
				const d = parseError(xhr);
				showError(d.err || 'Terjadi kesalahan, silakan coba lagi.', d.field);
				setTimeout(resetBtn, 3000);
			}
		});
	});


	// ---------- form konfirmasi pembayaran ----------
	$('#form_confirm').on('submit', function (e) {
		e.preventDefault();

		const form = $('#form');
		const files = $('#bukti').prop('files')[0];
		const img = $('#img_bukti').attr('src');

		if (!form.val()) return showError('Masukkan No Formulir Anda', '#form');
		if (!files) return showError('Masukkan bukti pembayaran', '#bukti');
		if (tooBig(files)) return showError(fileLimitMsg, '#bukti');

		$.ajax({
			type: 'post',
			dataType: 'json',
			url: myAjax.ajaxurl,
			data: { action: 'confirm_now', security: myAjax.nonce, form: form.val(), img },
			success: function (response) {
				if (response.data && response.data.message) showSuccess(response.data.message);
			},
			error: function (xhr) {

				showError(parseError(xhr).err || 'Terjadi kesalahan, silakan coba lagi.');
			}
		});
	});

	function getAge(lahir) {
		let date = new Date();
		let today = new Date(`${date.getFullYear()}-07-01`);
		let born = new Date(lahir);
		let year = 0;
		if (today.getMonth() < born.getMonth()) {
			console.log('n')
			year = 1;
		} else if ((today.getMonth() == born.getMonth()) && today.getDate() < born.getDate()) {
			console.log('y')
			year = 1;
		}
		let age = today.getFullYear() - born.getFullYear() - year;
		if (age < 0) {
			age = 0;
		}
		return age;
	}

})