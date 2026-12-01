<?php

return [

    /*
    | Identitas perusahaan pada kop PDF Surat Jalan.
    | Default mengikuti kop form fisik "Form Surat Jalan Keluar" (bisa di-override lewat .env).
    */
    'company' => [
        'tagline' => env('SJ_COMPANY_TAGLINE', '"To the infinite development and harmony of the technology and human being"'),
        'name'    => env('SJ_COMPANY_NAME', 'PT. METALART ASTRA INDONESIA'),
        'address' => env('SJ_COMPANY_ADDRESS', "Kawasan Industri KIIC, Jl. Harapan III Lot-JJ2A, Desa Sirnabaya,\nKecamatan Teluk Jambe Timur, Karawang 41631 Jawa Barat"),
        'phone'   => env('SJ_COMPANY_PHONE', '(021) 2936 9960, (0267) 7863 9862, Fax : (021) 2936 9965'),
        // path relatif dari folder public/
        'logo'    => env('SJ_COMPANY_LOGO', 'assets/img/surat-jalan/logo-metalart.png'),
        // Gambar kop utuh (tagline + logo + nama + alamat) dari template "Template surat jalan rev".
        'kop_image' => env('SJ_KOP_IMAGE', 'assets/img/surat-jalan/kop-metalart.png'),
    ],

    // Judul & kode dokumen pada template cetak: "Surat Jalan Keluar (P-S06-31/F1)".
    'title'     => 'Surat Jalan Keluar',
    'form_code' => env('SJ_FORM_CODE', 'P-S06-31/F1'),

    'default_location' => 'Karawang',

    // Format nomor: {No Urut}/{KODE_DEPT}/{KODE_PERUSAHAAN}/{Bulan Romawi}/{Tahun}
    // Contoh: 001/QA/MAI/XI/2026 — no urut per departemen, mulai lagi dari 001 setiap bulan baru.
    'company_code'  => env('SJ_COMPANY_CODE', 'MAI'),
    'number_digits' => 3,

    // Kode m_departement yang dipakai untuk menyaring pilihan signer slot Pemeriksa (HRD/GA).
    'pemeriksa_departement_code' => env('SJ_PEMERIKSA_DEPT', 'HR'),

    // Role (m_role.code) yang boleh melihat SEMUA Surat Jalan (selain pembuat & signer).
    'viewer_roles' => ['ADM'],

    'kepada_tipe' => [
        'SUPPLIER'      => 'Supplier',
        'CUSTOMER'      => 'Customer',
        'VENDOR_REPAIR' => 'Vendor Repair',
        'LAINNYA'       => 'Lainnya',
    ],

    // Kategori / tujuan pengeluaran barang (sesuai checklist form fisik).
    'kategori' => [
        'DIBUANG'         => 'Dibuang (Scrap / Disposal)',
        'TUKAR_GULING'    => 'Tukar Guling',
        'DIPERBAIKI'      => 'Diperbaiki / Direpair',
        'SAMPLE_SUPPLIER' => 'Sample ke Supplier',
        'SAMPLE_CUSTOMER' => 'Sample ke Customer',
        'LAIN_LAIN'       => 'Lain-lain',
    ],

    // Slot tanda tangan DIGITAL (urutan = urutan approval sequential), sesuai template rev:
    // User -> Atasan User -> HR GA. Kode lama (DISERAHKAN, ...) dipertahankan agar data lama tetap valid.
    'slots' => [
        1 => ['code' => 'DISERAHKAN', 'label' => 'User',        'role' => 'Pemohon'],
        2 => ['code' => 'MENGETAHUI', 'label' => 'Atasan User', 'role' => 'Dept. Head'],
        3 => ['code' => 'PEMERIKSA',  'label' => 'HR GA',       'role' => 'Member HR-GA'],
        // Slot lama: hanya untuk Surat Jalan yang dibuat sebelum template rev (tidak dibuat lagi).
        4 => ['code' => 'DITERIMA',   'label' => 'Diterima',    'role' => 'Penerima'],
    ],

    // Step yang dibuat untuk Surat Jalan baru.
    'digital_steps' => [1, 2, 3],

    // Kotak tanda tangan pada lembar (kiri -> kanan): 3 digital + 2 manual (tanda tangan basah di kertas).
    'slot_layout'  => [1, 2, 3],
    'manual_boxes' => ['Vendor (ttd manual)', 'Security (ttd manual)'],

    // "Status Barang" dihitung otomatis dari kategori: Dikembalikan bila salah satu kategori ini dipilih.
    'returnable_kategori' => ['DIPERBAIKI', 'TUKAR_GULING'],

    'satuan' => ['PCS', 'SET', 'UNIT', 'KG', 'BOX', 'LOT', 'ROLL', 'LEMBAR', 'METER', 'LITER', 'DUS', 'PALLET'],
];
