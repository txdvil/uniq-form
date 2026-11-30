# UNIQ Form 1.5.2 — Panduan

## Pasang / update dari versi 1.3

1. **Backup dulu** database dan folder `wp-content/plugins/uniq-form/` (terutama folder `images/`, isinya bukti transfer lama).
2. Pasang versinya. Pilih salah satu:
   - **Lewat FTP/File Manager (disarankan):** timpa file plugin lama dengan isi zip ini. Folder `images/` dan `credential.json` lama tetap ada, dan plugin otomatis memindahkan isi `credential.json` ke database.
   - **Lewat Plugins → Add New → Upload:** WordPress menghapus folder lama, jadi **pindahkan dulu folder `images/`** ke tempat aman, dan siapkan isi `credential.json` untuk ditempel ulang.
3. Buka **Register Form → Setting API**. Pastikan "Kredensial Service Account" sudah terisi. Kalau belum, tempel isi file JSON service account lalu Simpan.
4. Hapus `credential.json` dan `drive.json` dari folder plugin (akan muncul peringatan kuning selama file itu masih ada).
5. Buka **Register Form → WhatsApp**, isi token Fonnte (sementara) atau langsung atur API resmi.
6. Kalau folder `images/` lama dipindah di langkah 2, kembalikan ke `wp-content/plugins/uniq-form/images/` supaya tautan bukti lama di Google Sheet tetap jalan.

Bukti transfer **baru** disimpan di `wp-content/uploads/uniq-form/` dengan nama acak.

## Update otomatis dari GitHub (mulai 1.5.0)

Versi 1.5.0 dipasang **sekali secara manual** (FTP/File Manager, timpa folder lama). Setelah itu update berikutnya muncul sendiri di **Dashboard → Updates** / halaman **Plugins**, diambil dari rilis di github.com/txdvil/uniq-form.
- Klik **Enable auto-updates** pada baris UNIQ Form di halaman Plugins agar update terpasang otomatis.
- Link **Cek update** di baris plugin memaksa pengecekan saat itu juga.
- Folder `images/` (bukti transfer lama) otomatis diamankan dan dikembalikan saat update.

## Mengganti WhatsApp ke API resmi

Semua provider resmi wajib memakai **template pesan yang sudah disetujui**. Buat template kategori *Utility* dengan 4 variabel berurutan:

```
Halo, terima kasih Orang Tua/Wali {{1}} telah mendaftar PMB SKKK Jayapura.
No. Formulir: {{2}}
Bank: {{3}}
No. Virtual Account: {{4}}
```

### Opsi Utama: Qiscus Omnichannel
1. Di dashboard Qiscus, buat template di atas (kategori Utility, bahasa Indonesia) lalu ajukan. Tunggu sampai *Approved*.
2. Catat:
   - **App ID** dan **Secret Key** (menu Settings),
   - **Channel ID** WhatsApp (menu Integration → WhatsApp),
   - **Namespace**, **nama template**, dan **kode bahasa** (menu **Outbound → WhatsApp Broadcast Template** → pilih template).
3. Di plugin: **Register Form → WhatsApp** → provider "Qiscus Omnichannel". Pilih server **Indonesia** (kecuali akun Anda di data center Malaysia), lalu isi semua kolom. Namespace **wajib** diisi.
4. Simpan, lalu klik **Cek Template Qiscus**. Plugin mencocokkan pengaturan dengan template asli di Qiscus (Channel ID, namespace, bahasa, jumlah variabel, header, tombol). Perbaiki yang bertanda ✘.
5. Setelah cocok, **Kirim Tes** ke nomor Anda sendiri.
6. Pastikan **kredit Qiscus** mencukupi; tanpa kredit pesan template tidak terkirim.

Catatan: status "Berhasil" di Riwayat berarti pesan **diterima Qiscus** (tercatat `id wamid...`). Kegagalan setelah itu (nomor tidak ber-WhatsApp, kredit habis, dll.) tidak muncul di plugin, tetapi di dashboard Qiscus / webhook. Jika tes "Berhasil" tetapi pesan tidak sampai, cek di sana.

Detail teknis (sesuai dokumentasi Qiscus):
`POST https://omnichannel.qiscus.com/whatsapp/v1/{App ID}/{Channel ID}/messages` dengan header `Qiscus-App-Id`, `Qiscus-Secret-Key`, dan body template berisi `namespace`, `name`, `language {policy: deterministic, code}`, serta komponen `body` dengan 4 parameter teks. Nomor dikirim berformat `62...` tanpa `+`.

### Opsi A: Meta WhatsApp Cloud API (langsung)
1. Buat Meta Business Account dan selesaikan verifikasi bisnis sekolah.
2. Di developers.facebook.com buat App (tipe Business), tambahkan produk **WhatsApp**, lalu daftarkan nomor pengirim. Nomor ini **tidak boleh** sedang dipakai di aplikasi WhatsApp/WA Business di HP.
3. Buat template di WhatsApp Manager dan tunggu statusnya *Approved*.
4. Buat **System User** (Business Settings → Users → System Users), beri akses ke App dan WhatsApp Account, lalu generate token dengan izin `whatsapp_business_messaging` dan `whatsapp_business_management`. Pilih masa berlaku *Never*.
5. Tambahkan metode pembayaran di WhatsApp Manager (pesan template ditagih per pesan).
6. Di plugin: provider "Meta", isi Phone Number ID, Access Token, nama template, dan bahasa (`id`). Simpan, lalu **Kirim Tes**.

### Opsi B: Mekari Qontak
1. Template dibuat dan diajukan dari dashboard Qontak.
2. Di plugin: provider "Qontak", isi Access Token (atau username/password + client ID/secret), Template ID, dan Channel Integration ID. Simpan, lalu **Kirim Tes**.

Hasil setiap pengiriman (berhasil atau gagal beserta alasannya) tercatat di bagian **Riwayat Pengiriman** di halaman WhatsApp.

## Opsional: kredensial Google di luar folder web
Taruh file JSON di luar `public_html`, lalu tambahkan baris ini ke `wp-config.php`:
```php
define('UNIQ_GOOGLE_CREDENTIALS', '/home/akun/private/service-account.json');
```

## Server Nginx
File `.htaccess` hanya berlaku di Apache/LiteSpeed. Di Nginx, blokir `*.json`, `*.lock`, dan folder `vendor/` di dalam folder plugin lewat konfigurasi server.
