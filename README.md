# UNIQ Form by PXA

Plugin WordPress formulir PMB SKKK Jayapura: shortcode `[uniq-form]` (pendaftaran) dan `[uniq-confirm]` (konfirmasi pembayaran). Data disimpan ke Google Sheet, nomor formulir + VA dari tabel `wp_formulir`, notifikasi WhatsApp via API resmi (Qiscus / Meta / Qontak). Panduan pemakaian ada di [PANDUAN.md](PANDUAN.md).

## Merilis update

1. Ubah kode.
2. Naikkan versi di **dua tempat** di `uniq-form.php` (harus sama):
   - header `* Version:      1.5.1`
   - `define('UNIQ_FORM_VERSION', '1.5.1');`
3. Commit & push ke `main`.

GitHub Actions (`.github/workflows/release.yml`) otomatis membuat rilis `v1.5.1` dengan aset `uniq-form.zip`. Situs WordPress mengecek rilis terbaru tiap ±6 jam (atau klik **Cek update** di halaman Plugins) dan menampilkan update seperti plugin biasa. Aktifkan **Enable auto-updates** di halaman Plugins agar terpasang otomatis.

Push tanpa menaikkan versi tidak membuat rilis.

## Jangan di-commit
Kredensial (`credential.json`, token, secret key) dan folder `images/` (bukti transfer). Semua kredensial disimpan di pengaturan WordPress, bukan di kode.
