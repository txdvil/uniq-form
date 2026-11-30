<?php
/**
 * @var HTML
 */
if (! defined('ABSPATH')) {
    exit;
}
$form = new Forms;
$tingkat = ['tk' => 'TK', 'sd' => 'SD', 'smp' => 'SMP', 'sma' => 'SMA'];
$status = ['alumni' => 'Alumni', 'non_alumni' => 'Non Alumni'];
$tk = ['td' => 'TD', 'nr' => 'NR', 'k-1' => 'K-1', 'k-2' => 'K-2'];
$sd = ['1' => 1, '2' => 2, '3' => 3, '4' => 4, '5' => 5, '6' => 6];
$smp = ['7' => 7, '8' => 8, '9' => 9];
$sma = ['10' => 10, '11' => 11, '12' => 12];
$jurusan = ['mia' => 'MIA', 'iis' => 'IIS'];
$flag = ['ya' => 'Ya', 'tidak' => 'Tidak'];
$jenis_kelamin = ['laki laki' => 'Laki - Laki', 'perempuan' => 'Perempuan'];
$bank = ['-1' => '-Pilih Bank-', 'danamon' => 'Danamon', 'bca' => 'BCA', 'mandiri' => 'Mandiri'];
$type = ['regular' => 'Regular Christian Class (RCC)'];
$paket = ['paket' => 'Paket Siap Masuk SD', 'non-paket' => 'Non Paket'];

?>
<div class="uniqForm">
<div class="uniqform__Wrapper">
	<div class="validation"></div>
<form action="" method="POST" id="form_register">
	<div class="form-body">
				<div class="pxa_form__Wrapper">
				<?php $form->select('Jenjang Tujuan', 'jenjang_tujuan', 'jenjang_tujuan', $tingkat, 'jenjang_tujuan', ['placehoder' => 'Jenjang yang dituju'], true); ?>
				</div>
				<div class="pxa_form__Wrapper">
				<?php $form->select('TK', 'tk', 'tk', $tk, 'tk', ['placehoder' => 'TK'], true); ?>				
				<?php $form->select('SD', 'sd', 'sd', $sd, 'sd', ['placehoder' => 'SD'], true); ?>								
				<?php $form->select('SMP', 'smp', 'smp', $smp, 'smp', ['placehoder' => 'SMP'], true); ?>
				<?php $form->select('SMA', 'sma', 'sma', $sma, 'sma', ['placehoder' => 'SMA'], true); ?>				
				<?php $form->select('Jenis Kelas', 'type', 'type', $type, 'type', ['placehoder' => 'Jenis Kelas', 'label' => 'none']); ?>				
				<?php $form->select('Paket', 'paket', 'paket', $paket, 'paket', ['placehoder' => 'Paket', 'label' => 'none']); ?>				

				</div>				
				<div class="pxa_form__Wrapper">
				<?php $form->text('Nama Lengkap', 'nama', 'nama', 'text', null, null, ['placeholder' => 'Masukkan Nama Lengkap Calon Siswa '], true); ?>		
				</div>
				<div class="pxa_form__Wrapper">
					<?php $form->select('Jenis Kelamin', 'jenis_kelamin', 'jenis_kelamin', $jenis_kelamin, 'jenis_kelamin', ['placehoder' => ''], true); ?>		
				</div>	
				<div class="pxa_form__Wrapper">
				<?php $form->text('Sekolah Asal', 'sekolah', 'sekolah', 'text', null, null, ['placeholder' => 'Sekolah Asal']); ?>		
				</div>				
				<div class="pxa_form__Wrapper">
				<?php $form->text('NIK/KTP', 'nik', 'nik', 'text', null, null, ['placeholder' => 'Masukkan NIK/KTP'], true); ?>		
				<div class="tooltip">
					<span class="information">i</span>
					<p>NIK Anak lihat di Kartu Keluarga</p>
				</div>
				</div>
				<div class="pxa_form__Wrapper" id="peserta_ujian">
				<?php $form->text('Nomor Perserta Ujian', 'ujian', 'ujian', 'text', null, null, ['placeholder' => 'Nomor Peserta Ujian']); ?>						
				</div>
				<div class="pxa_form__Wrapper">
				<?php $form->text('Alamat', 'alamat', 'alamat', 'textarea', null, null, ['placeholder' => 'Masukkan Alamat Anda'], true); ?>
				</div>
				<div class="pxa_form__Wrapper">
				<?php $form->text('Tempat Lahir', 'tempat_lahir', 'tempat_lahir', 'text', null, null, ['placeholder' => 'Tempat Lahir '], true); ?>
				</div>	
				<div class="pxa_form__Wrapper">
				<?php $form->text('Tanggal Lahir', 'tanggal_lahir', 'tanggal_lahir', 'tel', null, null, ['placeholder' => 'EX:2006-05-22'], true); ?>
				<div class="tooltip">
					<span class="information">i</span>
					<p class="d-none">Usia masuk SD minimal genap 6 tahun per 1 Juli <?= date('Y') ?></p>
				</div>											
				</div>			
				<div class="pxa_form__Wrapper">
				<?php $form->select('Status Pendaftar', 'status_pendaftar', 'status_pendaftar', $status, 'status_pendaftar', ['placehoder' => 'Status Pendaftar'], true); ?>
				</div>	
				<div class="pxa_form__Wrapper">
				<?php $form->text('Anak ke Berapa dari Berapa Bersaudara', 'anak_ke', 'anak_ke', 'text', null, null, ['placeholder' => 'Anak ke Berapa dari Berapa Bersaudara?'], true); ?>
				</div>	
				<div class="pxa_form__Wrapper">
				<?php $form->radio('Status Bersaudara dengan siswa SKKK', 'status_bersaudara', 'status_bersaudara', $flag, 'status_bersaudara', ['placehoder' => 'Status Bersaudara'], true); ?>
				</div>
				<div class="pxa_form__Wrapper" id="status_kandung">
					<label for="">Nama saudara Kandung</label>
					<input type="text" name="saudara" class="saudara" id="saudara1">
				</div>
				<div class="pxa_form__Wrapper">
				<?php $form->radio('Status bersaudara mendaftar bersamaan', 'status_bersama', 'status_bersama', $flag, 'status_bersama', ['placehoder' => 'Status Bersaudara'], true); ?>
				</div>				
							
				<div class="pxa_form__Wrapper">
				<?php $form->text('Email Orang Tua', 'email', 'email', 'email', null, null, ['placeholder' => 'EX:starsius@gmail.com'], true); ?>
				<div class="tooltip">
					<span class="information">i</span>
					<p>Masukkan email yang valid , untuk mendapatkan notifikasi</p>	
				</div>	
							
				</div>				
				<div class="pxa_form__Wrapper">					
				<?php $form->text('Nama Ayah', 'ayah', 'ayah', 'text', null, null, ['placeholder' => 'ex:Santo'], true); ?>			
				<?php $form->text('Nama Ibu', 'ibu', 'ibu', 'text', null, null, ['placeholder' => 'ex:Yarni'], true); ?>				
				</div>
				<div class="pxa_form__Wrapper">
				<?php $form->text('No WA orang tua', 'contact', 'contact', 'text', null, null, ['placeholder' => 'EX:0829729928'], true); ?>				
				</div>
				<div class="pxa_form__Wrapper">
				<?php $form->text('NISN', 'nisn', 'nisn', 'text', null, null, ['placeholder' => 'NISN']); ?>				
				</div>
				<div class="pxa_form__Wrapper">
				<?php $form->text('Agama', 'agama', 'agama', 'text', null, null, ['placeholder' => 'Agama'], true); ?>				
				</div>
				<div class="pxa_form__Wrapper">
					<?php $form->select('Bank', 'bank', 'bank', $bank, 'bank', ['placehoder' => ''], true); ?>		
				</div>	
				<div class="pxa_form__Wrapper">
				<?php $form->text('Bukti Pembayaran', 'bukti', 'bukti', 'file', null, null, ['accept' => '.jpg,.jpeg,.png,.webp'], true); ?>	
				<div class="tooltip">
					<span class="information">i</span>
					<p>Notes: Maksimal Upload File 500Kb</p>
				</div>	
				</div>	
	</div>
	<div class="form_footer">
				<div class="pxa_form__Wrapper">
				<?php $form->button('Register', 'register', 'register', 'submit'); ?>
				</div>
			</div>
			<?php wp_nonce_field('register_form', 'nc_register') ?>
</form>
</div>
</div>