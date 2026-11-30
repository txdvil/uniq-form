<?php
if (! defined('ABSPATH')) {
    exit;
}
	/**
	 * @package template form
	 * @var HTML
	 */
	$form = new Forms;
 ?>
<div class="uniqForm">
<div class="uniqform__Wrapper">
	<div class="validation"></div>
<form action="" method="POST" id="form_confirm" enctype="multipart/form-data">
	<div class="form-body">
				<div class="pxa_form__Wrapper">
				<?php $form->text('No Formulir','form','form','text',null,null,['placeholder'=>'Masukkan No Formulir Calon Siswa '],true);  ?>		
				</div>
				<div class="pxa_form__Wrapper">
				<?php $form->text('Bukti Pembayaran','bukti','bukti','file',null,null,['accept'=>'.jpg,.jpeg,.png,.webp'],true);  ?>	
				<p>Notes: Maksimal Upload File 500KB</p>
				</div>	
	</div>
	<div class="form_footer">
				<div class="pxa_form__Wrapper">
				<?php $form->button('Konfirmasi','konfirmasi','konfirmasi','submit');?>				
				</div>
			</div>
			<?php wp_nonce_field('register_form', 'nc_register') ?>
</form>
</div>
</div>