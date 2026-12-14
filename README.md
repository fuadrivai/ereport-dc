
# Aplikasi Raport Kurikulum 2013

### Demo Aplikasi
- Alamat: http://infosa-media.net/nilai
- Level Administrator, username: admin, password: super90

### Petunjuk Install
1. Download aplikasi
2. Buat database, import dari folder `__db`
3. Jika nama database berubah, ubah settingan di `application/config/database.php`
4. Jika nama folder berubah, atau folder nilai tidak berada di bawah folder `www/htdocs`, ubah settingan `base_url`, di `application/config/config.php`
5. Akses aplikasi dengan alamat `http://localhost/nilai` atau jika dihosting `http://nama-domain.sch.id/nilai`

### Stakeholder survey
- Draft tersimpan sementara di `sessionStorage` tab browser, terpisah menurut akun, siswa, dan survei. Draft bukan respons terkirim dan tidak berpindah perangkat; jika penyimpanan diblokir, isi survei hingga selesai tanpa refresh.
- Jawaban RADIO dengan alasan disimpan sebagai JSON di kolom `stakeholder_survey_answers.answer` yang sudah ada; jawaban RADIO lama berupa ID tetap dapat dibaca. Snapshot respons menyimpan tampilan jawaban pada saat konfirmasi.

### Excel nilai pengetahuan
- Daftar KD mengikuti mata pelajaran, tingkat, dan semester, termasuk KD yang dibuat guru lain. Jika daftar KD berubah atau file lama ditolak, unduh ulang Excel sebelum mengisi dan mengunggah nilai.
