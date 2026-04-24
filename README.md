# VD Duitku - LearnPress

Plugin WordPress untuk menambahkan gateway pembayaran Duitku pada LearnPress. Gateway ini **bergantung pada Velocity Addon (Duitku)** untuk pembuatan invoice dan callback.

**Fitur utama**
- Menambahkan metode pembayaran `Duitku` di LearnPress.
- Membuat invoice Duitku via `Velocity_Addons_Duitku::createInvoice()`.
- Menampilkan popup pembayaran (Duitku Pop) di halaman checkout.
- Menambahkan tombol **Pay Now** di detail order profil user (status `pending`).
- Menangani callback Duitku melalui hook `velocity_duitku_callback` untuk menyelesaikan order.

**Dependensi**
- LearnPress aktif.
- Velocity Addon dengan kelas `Velocity_Addons_Duitku` aktif.

Jika salah satu dependensi tidak aktif, plugin akan menampilkan admin notice.

## Instalasi
1. Upload folder plugin `vd-learnpress-duitku` ke `wp-content/plugins/`.
2. Aktifkan plugin **VD Duitku - LP** di menu Plugins.
3. Pastikan **LearnPress** dan **Velocity Addon (Duitku)** sudah aktif.

## Konfigurasi
1. Buka **LearnPress > Settings > Payments**.
2. Pilih metode **Duitku**.
3. Centang **Enable** dan isi:
   - **Title** (judul metode pembayaran di checkout).
   - **Description** (deskripsi metode pembayaran di checkout).

**Catatan**
- Pengaturan API Duitku (merchant key, mode sandbox/production, callback URL, return URL, dsb) **mengikuti pengaturan di Velocity Addon**, bukan di plugin ini.
- Script Duitku Pop yang digunakan:
  - Production: `https://app-prod.duitku.com/lib/js/duitku.js`
  - Sandbox: `https://app-sandbox.duitku.com/lib/js/duitku.js`

## Alur Pembayaran
1. User memilih metode **Duitku** di checkout LearnPress.
2. Gateway membuat invoice melalui `Velocity_Addons_Duitku::createInvoice()`.
3. Plugin menyimpan reference & payment URL ke meta order.
4. Checkout berhasil dibuat tanpa redirect; popup Duitku dibuka otomatis.
5. Callback dari Duitku memicu hook `velocity_duitku_callback` (dari Velocity Addon).
6. Jika `resultCode` = `00`, order ditandai **completed**.

## Data yang Disimpan
Plugin menyimpan meta order berikut:
- `_duitku_reference`
- `_duitku_payment_url`
- `_duitku_callback_reference`
- `_duitku_callback_payment_code`
- `_duitku_callback_amount`
- `_duitku_callback_result_code`

## Tombol "Pay Now" di Profil
Di halaman **Profile > Orders > Detail Order**, jika:
- Order milik user aktif, dan
- Metode pembayaran `duitku`, dan
- Status `pending`,

maka tombol **Pay Now** akan muncul. Tombol ini membuka popup Duitku berdasarkan `_duitku_reference`.

## Catatan Teknis
- Script popup di-load hanya pada halaman **checkout** dan **detail order profile**.
- Saat invoice dibuat, plugin mengubah timestamp order menjadi **waktu saat ini +7 jam**.
- Jika callback diterima dengan `resultCode` selain `00`, order tetap `pending` dan catatan order ditambahkan.

## Troubleshooting
- **Gateway tidak muncul**: pastikan LearnPress dan Velocity Addon aktif.
- **Popup tidak muncul**: pastikan metode pembayaran yang dipilih adalah **Duitku** dan tidak ada error pemuatan script.
- **Order tidak otomatis completed**: cek apakah callback dari Velocity Addon memicu hook `velocity_duitku_callback` dan `resultCode` bernilai `00`.

## Struktur Folder Singkat
- `vd-learnpress-duitku.php` � bootstrap plugin.
- `includes/gateways/class-lp-gateway-duitku.php` � implementasi gateway LearnPress.
- `public/js/vd-duitku-popup.js` � kontrol popup Duitku Pop.
- `includes/class-vd-learnpress-duitku.php` � hook utama plugin + callback handler.

## Dukungan
Jika butuh penyesuaian tambahan atau integrasi lanjutan, beri detail lingkungan WordPress dan versi LearnPress/Velocity Addon yang digunakan.