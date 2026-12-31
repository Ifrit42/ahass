<?php
/** Daftar item Form Inspeksi Final Inspector (sesuai desain). 5 bagian, 17 item. */

const FI_SECTIONS = [
    [
        'no' => '01', 'title' => 'Kesesuaian Administrasi & Pekerjaan (Berdasarkan PKB)', 'intro' => null,
        'items' => [
            ['1.1', 'Kelengkapan Item Pengerjaan', 'Mencocokkan daftar jasa pada lembar PKB (Perintah Kerja Bengkel) dengan kondisi aktual motor untuk memastikan tidak ada poin servis atau penyetelan yang terlewat oleh mekanik.'],
            ['1.2', 'Kesesuaian Penggantian Suku Cadang', 'Memverifikasi bahwa seluruh sparepart baru sesuai nota sudah terpasang dengan benar di motor.'],
            ['1.3', 'Penyelesaian Keluhan Konsumen (Customer Voice)', 'Mengecek ulang secara spesifik masalah utama yang dikeluhkan konsumen saat awal datang (misalnya: bunyi di area CVT, tarikan berat, atau rem berdecit) sudah benar benar hilang.'],
            ['1.4', 'Penanganan Sparepart Bekas', 'Memastikan suku cadang bekas sudah dimasukkan ke dalam plastik dan diletakkan di motor (jika konsumen meminta untuk dibawa pulang).'],
        ],
    ],
    [
        'no' => '02', 'title' => 'Pemeriksaan Statis & Kekencangan Komponen (Area Pit / Meja Kerja)', 'intro' => null,
        'items' => [
            ['2.1', 'Kekencangan Baut Vital', 'Memeriksa ulang torsi kekencangan baut pembuangan oli (drain plug), baut as roda depan/belakang, baut kaliper rem, mur standar tengah/samping, dan baut penutup CVT.'],
            ['2.2', 'Ketinggian & Kebocoran Cairan', 'Mengecek level oli mesin melalui dipstick, level oli gardan, cairan pendingin (coolant pada radiator), serta memastikan tidak ada rembesan oli atau BBM di area mesin dan selang.'],
            ['2.3', 'Penyetelan Sistem Kemudi & Suspensi', 'Memastikan setang kemudi tidak terasa berat, oblak (kocak), atau miring, serta mengecek fungsi redaman shockbreaker depan dan belakang.'],
            ['2.4', 'Penyetelan Rantai / CVT', 'Mengecek jarak main bebas (free play) rantai roda pada motor bebek/sport, atau memastikan suara putaran mesin dan CVT halus saat stasioner pada motor matic.'],
            ['2.5', 'Tekanan Angin Ban', 'Memastikan tekanan angin ban depan dan belakang sudah disesuaikan dengan standar pabrikan.'],
        ],
    ],
    [
        'no' => '03', 'title' => 'Pemeriksaan Fungsi Kelistrikan & Instrumen', 'intro' => null,
        'items' => [
            ['3.1', 'Sistem Penerangan', 'Menyala atau tidaknya lampu utama (jarak dekat & jauh), lampu senja, lampu sein kanan/kiri, lampu rem (saat tuas depan maupun belakang ditekan), dan lampu pelat nomor.'],
            ['3.2', 'Panel Indikator & Klakson', 'Memastikan tidak ada indikator kerusakan (MIL / Check Engine) yang berkedip di speedometer, indikator bensin dan kecepatan berfungsi normal, electric starter responsif, serta bunyi klakson nyaring.'],
        ],
    ],
    [
        'no' => '04', 'title' => 'Uji Jalan (Test Ride Dinamis)',
        'intro' => 'Final Inspector wajib melakukan test ride singkat di area pengujian bengkel untuk mengevaluasi performa nyata:',
        'items' => [
            ['4.1', 'Performa Mesin & Akselerasi', 'Mengecek putaran stasioner (idle), respons bukaan gas dari putaran bawah ke atas, perpindahan gigi transmisi (untuk motor manual), dan memastikan tidak ada gejala tersendat (brebet) atau getaran berlebih.'],
            ['4.2', 'Efektivitas Pengereman', 'Menguji daya cengkeram rem depan dan belakang, memastikan tuas/pedal rem tidak terlalu dalam atau macet, serta mengecek fungsi Combi Brake System (CBS) atau ABS.'],
            ['4.3', 'Kestabilan & Pengendalian', 'Merasakan keseimbangan motor saat melaju lurus maupun berbelok ringan, serta mendengarkan ada tidaknya bunyi abnormal dari area roda, bodi, atau mesin.'],
        ],
    ],
    [
        'no' => '05', 'title' => 'Kebersihan Unit & Kesiapan Serah Terima', 'intro' => null,
        'items' => [
            ['5.1', 'Kebersihan Fisik Motor', 'Memastikan tidak ada bekas noda oli, gemuk (grease), atau sidik jari mekanik yang tertinggal pada bodi, jok, handgrip, maupun pijakan kaki.'],
            ['5.2', 'Reset Indikator Servis', 'Melakukan reset lampu indikator Oil Change atau V Belt pada panel speedometer digital (pada tipe motor tertentu) agar hitungan kilometer servis berikutnya kembali ke nol.'],
            ['5.3', 'Validasi Tanda Tangan PKB', 'Memberikan paraf/tanda tangan pada kolom Final Inspector di lembar PKB sebagai bukti resmi bahwa unit telah lolos uji kualitas dan siap diserahkan ke bagian kasir/SA untuk proses serah terima ke konsumen.'],
        ],
    ],
];

/** Semua kode item, mis. ['1.1','1.2',...] */
function fi_all_codes(): array
{
    $codes = [];
    foreach (FI_SECTIONS as $sec) foreach ($sec['items'] as $it) $codes[] = $it[0];
    return $codes;
}