<?php
/**
 * Script Pembangkit Dokumen Word (.docx)
 * Proyek: Air Cargo & Intermodal Terminal Management System
 */

if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/../config/database.php';
    jsonResponse([
        'success' => false,
        'message' => 'Endpoint generator dokumen hanya dapat dijalankan dari CLI server.'
    ], 403);
}

require_once __DIR__ . '/DocxGenerator.php';

$outputFile = dirname(__DIR__) . '/Rangkuman_Materi_dan_Alur_Air_Cargo.docx';

$doc = new DocxGenerator($outputFile);

// COVER / HEADER
$doc->addTitle(
    'LAPORAN KOMPREHENSIF ARSITEKTUR SISTEM, INTEGRASI PERANGKAT LUNAK & ALUR OPERASIONAL END-TO-END TERMINAL KARGO UDARA MODERN',
    'Studi Implementasi Data Handshake Tanpa Re-entry, Standar GS1-SSCC, Sistem Keamanan AVSEC Terpadu, dan Kriteria Muat Pesawat Udara',
    [
        'Proyek' => 'Air Cargo & Intermodal Terminal Management System',
        'Institusi Akademik' => 'Institut Transportasi dan Logistik (ITL) Trisakti, Jakarta',
        'Dosen Pengampu' => 'Dr. Tigor Franky, MT & Tim Dosen Teknologi & Perangkat Lunak Logistik',
        'Konsultan Logistik' => 'PT Aerospace Consultant Logistik Indonesia',
        'Disusun Oleh' => 'Tim Pengembang Sistem & Analis Rantai Pasok',
        'Klasifikasi Dokumen' => 'Spesifikasi Teknis & Panduan Operasional Resmi (Official Standard)',
        'Versi Dokumen' => 'Versi 2.4 - Full Production Release (Tahun Akademik 2026/2027)'
    ]
);

// RINGKASAN EKSEKUTIF
$doc->addHeading1('RINGKASAN EKSEKUTIF');
$doc->addParagraph(
    'Terminal kargo udara modern merupakan simpul kritis dalam rantai pasok global yang menuntut integrasi tanpa celah antara pergerakan fisik barang (physical flow), pertukaran informasi digital secara waktu-nyata (information flow), dan akurasi finansial (financial flow). Dokumen ini menyajikan kajian komprehensif mengenai arsitektur sistem, spesifikasi perangkat keras dan lunak, serta standarisasi alur operasional end-to-end pada Proyek Air Cargo & Intermodal Terminal.',
    'Latar Belakang:'
);
$doc->addParagraph(
    'Kajian ini dirancang dengan memadukan seluruh kurikulum perkuliahan dari dosen pembina Dr. Tigor Franky, MT—meliputi Pengenalan Teknologi Logistik 4.0, Standarisasi Identifikasi Otomatis AIDC GS1 SSCC, Fitur Perangkat Lunak Logistik Terdistribusi (WMS, WCS, TMS, YMS), dan Paradigma Integrasi Data Handshake "Zero Re-entry Data"—dengan kebutuhan implementasi lapangan yang dirumuskan oleh Business Analyst, Hardware Engineer, dan Software Developer PT Aerospace Consultant.',
    'Koneksi Kurikulum & Industri:'
);
$doc->addCallout(
    'PRINSIP UTAMA OPERASIONAL: ZERO RE-ENTRY DATA & CYBER-PHYSICAL SYNCHRONIZATION',
    'Setiap entitas kargo yang memasuki fasilitas terminal diidentifikasi secara unik menggunakan standar global GS1-SSCC 18 digit sejak kedatangan truk di pintu gerbang landside. Seluruh data identitas, manifest barang, parameter keamanan, dan penimbangan berat dipertukarkan antar subsistem (TMS -> CMS -> AVSEC -> Scale -> Flight Loading) secara otomatis melalui JSON Web API Handshake tanpa adanya intervensi pengetikan manual ulang oleh operator.',
    'info'
);

// BAGIAN I
$doc->addHeading1('BAGIAN I: LANDASAN TEORI AKADEMIK & STANDAR INDUSTRI LOGISTIK');
$doc->addParagraph(
    'Pengembangan sistem Air Cargo & Intermodal Terminal didasarkan pada empat pilar materi perkuliahan utama yang diberikan oleh dosen pengampu:',
    'Pengantar Teori:'
);

$doc->addHeading2('1.1. Teknologi dan Perangkat Lunak Logistik (Pertemuan 1)');
$doc->addBullet(
    'Aliran Fisik (perpindahan bahan baku/kargo dari origin ke destination), Aliran Informasi (pertukaran data status, manifest, koordinat, dan dokumen kepabeanan), serta Aliran Finansial (pembayaran freight, bea cukai, handling charges, dan faktur elektronik). Keberhasilan logistik modern diukur dari seberapa cepat aliran informasi mendahului dan memandu aliran fisik.',
    'Tiga Aliran Kunci Rantai Pasok:'
);
$doc->addBullet(
    'Penerapan Cyber-Physical Systems (CPS), Internet of Things (IoT), otomatisasi pergudangan, dan komputasi awan. Seluruh aset fisik (truk, palet, timbangan, mesin X-Ray) memiliki representasi digital (digital twin) yang saling berkomunikasi secara otonom.',
    'Paradigma Logistik 4.0:'
);
$doc->addBullet(
    'Lapisan terendah berupa sensor, pembaca barcode omnidirectional, load cell digital, RFID tag, dan PLC penggerak motor konveyor.',
    'Layer 1 - Infrastructure & Edge Layer:'
);
$doc->addBullet(
    'Sistem eksekusi real-time berupa Warehouse Control System (WCS), Warehouse Execution System (WES), dan driver mesin inspeksi AVSEC yang memandu routing fisik barang.',
    'Layer 2 - Execution Layer:'
);
$doc->addBullet(
    'Perangkat lunak operasional mencakup Cargo Management System (CMS), Warehouse Management System (WMS), dan Yard/Truck Appointment System (TAS/TMS).',
    'Layer 3 - Management Layer:'
);
$doc->addBullet(
    'Enterprise Resource Planning (ERP), Big Data Analytics, Flight Weight & Balance System, dan sistem pelaporan Business Intelligence untuk pengambilan keputusan strategis.',
    'Layer 4 - Strategic & Analytics Layer:'
);

$doc->addHeading2('1.2. Standar Identifikasi Global AIDC & GS1 (SSCC dan e-Labeling)');
$doc->addParagraph(
    'Automatic Identification and Data Capture (AIDC) berbasis GS1 merupakan bahasa universal rantai pasok global yang diadopsi secara mutlak dalam sistem kargo udara internasional (IATA Cargo-XML).',
    'Standar Identifikasi:'
);
$doc->addBullet(
    'Struktur nomor identifikasi 18 digit unik global yang menempel pada setiap unit logistik (koli/palet/karton). Terdiri dari: Application Identifier (00), 1 digit Extension Digit (tipe kemasan logistik), 7-9 digit GS1 Company Prefix (identitas resmi shipper terdaftar di GS1), 6-8 digit Serial Reference (nomor seri yang ditentukan pengirim), dan 1 digit Check Digit (algoritma Modulo-10).',
    'SSCC (Serial Shipping Container Code):'
);
$doc->addBullet(
    'Checksum digit ke-18 dihitung dengan mengalikan digit ganjil dengan faktor 3 dan digit genap dengan faktor 1, menjumlahkannya, lalu mencari selisih menuju kelipatan 10 terdekat. Menjamin zero error scanning di tunnel scanner konveyor berkecepatan 2.5 m/s.',
    'Algoritma Modulo-10 IATA/GS1:'
);
$doc->addBullet(
    'Penggunaan barcode symbology GS1-128 dan 2D DataMatrix yang menggabungkan AI (01) GTIN - Global Trade Item Number, AI (10) Batch/Lot Number, AI (17) Expiration Date, dan AI (00) SSCC dalam satu label kemasan terintegrasi.',
    'Multi-Application Identifiers (AI):'
);
$doc->addBullet(
    'Proses penerimaan kargo di mana pemindaian tunggal pada barcode SSCC secara instan mengaitkan kargo fisik dengan Advance Shipping Notice (ASN) dan master e-AWB di sistem CMS. Konsep ini memangkas dwell time bongkar muat kargo di terminal hingga 80% dan sepenuhnya mengeliminasi human error saat entri data.',
    'One-Scan Receiving:'
);

$doc->addHeading2('1.3. Fitur Perangkat Lunak Logistik & Arsitektur Enterprise (Logistics Software Features)');
$doc->addBullet(
    'Fitur Inbound ASN Matching, Directed Putaway, Real-Time Bin & Location Tracking, dan Cross-Docking Logic.',
    'Warehouse Management System (WMS):'
);
$doc->addBullet(
    'Logika PLC pengalihan konveyor (diverter gate control), pengurutan paket berkecepatan tinggi (high-speed sorter allocation), dan deteksi kemacetan lintasan konveyor.',
    'Warehouse Control System (WCS) & Execution System (WES):'
);
$doc->addBullet(
    'Modul reservasi slot kedatangan armada berbasis alokasi jendela waktu (time window scheduling), verifikasi plat nomor truk, status muatan, dan manajemen antrean dermaga unloading.',
    'Transportation & Yard Management System (TMS / YMS):'
);
$doc->addBullet(
    'SOP otomatis penanganan deviasi: No-Read barcode (pengalihan ke manual camera assist lane), Conveyor Jamming (otomatis cut-off upstream conveyor), Suspect Threat (divert ke ruang karantina berkunci ganda), dan Over-Weight (penahanan penerbitan izin muat pesawat).',
    'Exception Handling Framework:'
);
$doc->addBullet(
    'Setiap modul sistem wajib memiliki 4 pilar spesifikasi fungsional: Input Parameter, Core Business Logic / Processing Rules, Output Artifacts, dan Exception/Fallback Procedure.',
    'Empat Pilar Functional Specification Document (FSD):'
);

$doc->addHeading2('1.4. Konsep Integrasi Data & Handshake Protokol (Dr. Tigor Franky, MT)');
$doc->addParagraph(
    'Dalam perkuliahan Dr. Tigor Franky, MT ditekankan bahwa penyebab utama inefisiensi, biaya tinggi, dan keterlambatan kargo di bandara adalah fenomena "Silo Information" di mana operator pergudangan, maskapai, dan otoritas keamanan mengetik ulang dokumen yang sama secara berulang-ulang.',
    'Doktrin Integrasi:'
);
$doc->addBullet(
    'Prinsip arsitektur di mana data muatan yang telah diinput di sistem shipper/TMS tidak boleh diketik ulang satu karakter pun di terminal kargo. Seluruh entitas downstream memanfaatkan data hulu melalui jembatan API.',
    'Filosofi Zero Re-entry Data:'
);
$doc->addBullet(
    'Mekanisme sinkronisasi antar sistem di mana sistem pengirim mengirimkan payload transaksi terenkripsi, sistem penerima memverifikasi integritas checksum, mencatat state, dan mengembalikan status konfirmasi balik (acknowledgement handshake) secara atomik.',
    'End-to-End Data Handshake:'
);
$doc->addBullet(
    'Komunikasi antar modul menggunakan protokol RESTful JSON over HTTPS, event-driven webhook notifications, dan Idempotency Key untuk mencegah duplikasi pemrosesan kargo.',
    'Standarisasi Protokol Komunikasi:'
);

// BAGIAN II
$doc->addHeading1('BAGIAN II: ARSITEKTUR PROYEK AIR CARGO & INTERMODAL TERMINAL');
$doc->addParagraph(
    'Proyek ini dikembangkan melalui kolaborasi multi-disiplin antara Business Analyst (analisis domain & regulasi IATA/ICAO), Hardware Specialist (seleksi dan kalibrasi sensor industri), serta Software Developer (arsitektur database, API, dan visualisasi 3D).',
    'Arsitektur Terpadu:'
);

$doc->addHeading2('2.1. Matriks Sinergi Business Analyst vs Software Developer');
$doc->addTable(
    ['Aspek / Domain', 'Peran Business Analyst (BA)', 'Peran Software Developer (Dev)'],
    [
        ['Analisis Kebutuhan', 'Menerjemahkan regulasi IATA Annex 17 & CSD menjadi User Stories operasional bandara.', 'Mendesain arsitektur database relasional & endpoint API JSON berkinerja tinggi.'],
        ['Aliran Kargo', 'Menyusun Business Process Model & Notation (BPMN) 7 tahap kargo dari truk ke pesawat.', 'Mengimplementasikan finite state machine di backend PHP-MySQL dan UI dashboard.'],
        ['Keamanan AVSEC', 'Menetapkan matriks eskalasi status ancaman (Clear vs Suspect Quarantine Vault vs Return).', 'Mengembangkan simulasi telemetri X-Ray & logic diverter switch otomatis.'],
        ['Kriteria Muatan', 'Menentukan batas toleransi timbangan (±5%), limit kontainer ULD, dan CoG pesawat.', 'Membangun validasi numerik di level API database dan kalkulator Weight & Balance.']
    ],
    [2300, 3530, 3530]
);

$doc->addHeading2('2.2. Spesifikasi Perangkat Keras (Hardware) & Abstraksi Aliran Data JSON');
$doc->addParagraph(
    'Dalam lingkungan simulasi dan produksi terminal kargo modern, seluruh perangkat keras industri dihubungkan ke Edge Controller (PLC/Industrial PC) yang mengubah sinyal fisik sensor menjadi paket data digital standar (JSON payload). Pendekatan ini memungkinkan software backend mengendalikan operasional secara terpusat tanpa bergantung pada merk fisik perangkat keras.',
    'Konsep Abstraksi Hardware:'
);
$doc->addTable(
    ['Nama Perangkat Fisik', 'Spesifikasi Teknis Industri', 'Representasi Aliran Data JSON'],
    [
        ['High-Speed Tunnel Scanner', 'Omnidirectional Laser + Image Sorter, kecepatan linier konveyor 2.5 m/s, 100% bacaan GS1-128 & SSCC.', 'Stream JSON: scanner_id, sscc, timestamp, scan_confidence, dimensions_lwh.'],
        ['Dual-View X-Ray Inspection', 'Generator ganda 320 kV, penetrasi baja 60 mm, algoritma AI deteksi bahan organik pekat & logam berbahaya.', 'Stream JSON: inspection_id, density_index, threat_level, organic_score, csd_status.'],
        ['Smart Heavy-Duty Floor Scale', 'Kapasitas 15.000 kg, resolusi ±1 kg, 4 unit digital shear beam load cells, kalibrasi OIML R76.', 'Stream JSON: scale_id, gross_weight, tare_weight, net_weight, tolerance_delta.']
    ],
    [2400, 3480, 3480]
);

// BAGIAN III
$doc->addHeading1('BAGIAN III: ALUR OPERASIONAL LENGKAP END-TO-END (7 TAHAP DARI TRUK HINGGA PESAWAT)');
$doc->addParagraph(
    'Berikut merupakan alur operasional komprehensif dari saat armada truk pengirim tiba di perimeter terminal kargo hingga kargo dinyatakan laik terbang dan dimuat ke dalam kompartemen pesawat udara:',
    'Urutan Operasional:'
);

// TAHAP 1
$doc->addHeading2('Tahap 1: Kedatangan Truk di Gate Landside (TMS / TAS Check-in & Slot Allocation)');
$doc->addParagraph(
    'Setiap truk pengangkut kargo yang tiba di gerbang terminal landside wajib memiliki nomor reservasi slot dermaga (Dock Appointment) yang telah diterbitkan sebelumnya oleh sistem TMS/TAS. Pengemudi melakukan tap-in kartu identitas atau sistem ANPR (Automatic Number Plate Recognition) memindai plat nomor truk secara otomatis.',
    'Prosedur Kerja:'
);
$doc->addBullet(
    'Sistem memeriksa kecocokan nomor plat truk (misal: Truk 1 B 8888 KGO), nama pengemudi, perusahaan ekspedisi, dan masa berlaku slot waktu kedatangan (Time Window).',
    'Validasi Jadwal Kedatangan:'
);
$doc->addBullet(
    'Setelah valid, sistem TMS mencatat timestamp check-in, membuka gerbang otomatis (barrier gate), dan mengarahkan armada menuju dermaga bongkar muat yang ditunjuk (Unloading Bay D-02). Status di TMS beralih menjadi DOCKED.',
    'Alokasi Dermaga (Dock Allocation):'
);
$doc->addCodeBlock(
    'Contoh Payload JSON: TMS Gate Check-in Telemetry',
    "{\n  \"event\": \"TRUCK_GATE_CHECKIN\",\n  \"trip_id\": \"TRIP-20261017-001\",\n  \"truck_id\": \"TRK-001\",\n  \"license_plate\": \"B 8888 KGO\",\n  \"driver_name\": \"Budi Santoso\",\n  \"carrier\": \"PT Lintas Nusantara Logistik\",\n  \"allocated_dock\": \"DOCK-02\",\n  \"booking_slot\": \"2026-10-17 08:30:00\",\n  \"checkin_time\": \"2026-10-17 08:28:14\",\n  \"status\": \"DOCKED\"\n}"
);

// TAHAP 2
$doc->addHeading2('Tahap 2: Ingest & Dynamic JSON Payload Generation per Truk di CMS');
$doc->addParagraph(
    'Setiap truk yang tiba membawa muatan kargo fisik yang berbeda-beda baik dari segi identitas pengirim, nomor AWB, jenis komoditas, jumlah koli, berat manifes, hingga perlakuan khusus. Sistem CMS secara dinamis meng-generate payload JSON spesifik yang merefleksikan isi muatan unik dari masing-masing truk yang sedang bersandar di dermaga.',
    'Prinsip Isolasi Muatan Truk:'
);
$doc->addBullet(
    'Truk 1 (B 8888 KGO) membawa kargo suku cadang mesin telekomunikasi (Electronic Parts) dengan nomor AWB 126-65772643, berat manifes 842.5 kg, volume 2.1 m³, rute CGK ke SIN (Singapore), memerlukan penanganan General Cargo kering.',
    'Karakteristik Muatan Truk 1:'
);
$doc->addBullet(
    'Truk 2 (B 9999 KGO) membawa kargo farmasi vaksin Covid (Pharmaceutical Goods) dengan nomor AWB 126-78912345, berat manifes 450.0 kg, volume 1.2 m³, rute CGK ke NRT (Tokyo Narita), memerlukan kontrol suhu dingin (Cool Room 2-8°C).',
    'Karakteristik Muatan Truk 2:'
);
$doc->addCodeBlock(
    'Contoh Payload JSON: Ingest Muatan Truk 1 di CMS (Kargo ID: CGO-20261017-195)',
    "{\n  \"cargo_id\": \"CGO-20261017-195\",\n  \"truck_plate\": \"B 8888 KGO\",\n  \"dock_id\": \"DOCK-02\",\n  \"awb_number\": \"126-65772643\",\n  \"sscc\": \"3899123450002641477\",\n  \"commodity\": \"TELECOM ELECTRONICS & SPAREPARTS\",\n  \"pieces\": 12,\n  \"manifest_weight_kg\": 842.50,\n  \"manifest_volume_cbm\": 2.10,\n  \"origin\": \"CGK\",\n  \"destination\": \"SIN\",\n  \"flight_number\": \"GA-820\",\n  \"special_handling\": \"VALUABLE_CARGO / DRY\"\n}"
);

// TAHAP 3
$doc->addHeading2('Tahap 3: Registrasi, Pemindaian Tunnel Barcode & e-AWB Handshake di CMS');
$doc->addParagraph(
    'Kargo diturunkan dari bak truk menggunakan forklift atau roller bed konveyor inbound. Saat kargo meluncur di atas konveyor utama, kargo melewati Tunnel Scanner berkecepatan tinggi.',
    'Prosedur Registrasi:'
);
$doc->addBullet(
    'Scanner membaca label barcode GS1-128 / SSCC 18 digit secara otomatis tanpa henti.',
    'Otomasi Pemindaian:'
);
$doc->addBullet(
    'Sistem CMS secara instan melakukan query handshake ke database e-AWB (IATA Cargo-XML) maskapai penerbangan. Sistem memvalidasi apakah nomor AWB valid, belum kedaluwarsa, dan status pemesanan ruang kargo pada penerbangan GA-820 terkonfirmasi.',
    'Verifikasi e-AWB:'
);
$doc->addBullet(
    'Setelah lolos pencocokan identitas, status kargo di database secara resmi diperbarui menjadi REGISTERED dan kargo diizinkan melaju menuju gerbang zona steril pemeriksaan keamanan.',
    'Pembaruan Status:'
);

// TAHAP 4
$doc->addHeading2('Tahap 4: Pemeriksaan Keamanan AVSEC (Dual-View X-Ray Simulator JSON)');
$doc->addParagraph(
    'Sesuai mandat regulasi penerbangan sipil internasional (ICAO Annex 17 dan KM 211 Kementerian Perhubungan RI), setiap kargo udara wajib melalui pemeriksaan keamanan 100% sebelum diizinkan memasuki sisi udara (airside). Perangkat keras X-Ray Dual-View berkapasitas 320 kV disimulasikan melalui pertukaran data stream JSON yang menghasilkan analisis densitas, komposisi atom Z-effective, dan level deteksi ancaman.',
    'Landasan Hukum Keamanan:'
);
$doc->addParagraph(
    'Pada tahap ini, sistem mengeksekusi percabangan status keamanan (Security Branching Logic) yang terbagi menjadi dua kondisi tegas:',
    'Percabangan Status Keamanan:'
);

$doc->addCallout(
    'PERCABANGAN A: KARGO LOLOS X-RAY (STATUS: CLEARED)',
    'Apabila nilai indeks densitas dan hasil pemindaian AI berada di bawah ambang batas bahaya (threat_level = CLEAR), kargo dinyatakan aman. Sistem CMS secara otomatis menerbitkan sertifikat elektronik CSD (Cargo Security Declaration) IATA lengkap dengan stempel digital agen AVSEC bersertifikat. Pintu diverter konveyor terbuka lurus, dan kargo langsung dialirkan menuju zona penimbangan (Smart Weighing Area).',
    'success'
);

$doc->addCodeBlock(
    'Contoh Payload JSON: Hasil AVSEC Lolos (CLEARED)',
    "{\n  \"inspection_id\": \"SEC-20261017-091\",\n  \"cargo_id\": \"CGO-20261017-195\",\n  \"machine_id\": \"XRAY-DUAL-01\",\n  \"operator_id\": \"AVSEC-7702\",\n  \"scan_timestamp\": \"2026-10-17 08:42:10\",\n  \"density_index\": 14.20,\n  \"organic_score\": 0.08,\n  \"threat_detected\": false,\n  \"threat_level\": \"CLEAR\",\n  \"security_status\": \"CLEARED\",\n  \"csd_issued\": true,\n  \"csd_certificate\": \"CSD-ID-GA-20261017-88912\",\n  \"next_routing\": \"CONVEYOR_TO_SMART_SCALE\"\n}"
);

$doc->addCallout(
    'PERCABANGAN B: KARGO TIDAK LOLOS X-RAY (STATUS: SUSPECT -> QUARANTINE VAULT)',
    'Apabila sensor X-Ray mendeteksi anomali bahan organik pekat menyerupai bahan peledak (explosives), senjata tajam, cairan mudah terbakar tak terdokumentasi, atau densitas logam yang tidak dapat ditembus (black alarm), status kargo langsung divonis SUSPECT. Konveyor diverter WCS secara otomatis berputar 90 derajat, membelokkan kargo masuk ke RUANG KHUSUS KARANTINA (Quarantine Security Vault) yang dilengkapi pintu isolasi biometrik berkunci ganda.',
    'danger'
);

$doc->addParagraph(
    'Di dalam Ruang Khusus Karantina (Quarantine Security Vault), kargo diisolasi dan diberikan perlakuan khusus (Special Security Treatment) oleh Tim Penjinak Bahan Peledak & Investigasi AVSEC dengan 2 opsi penanganan:',
    'SOP Ruang Khusus Karantina:'
);
$doc->addBullet(
    'Petugas AVSEC melakukan pembukaan kemasan fisik secara steril disaksikan oleh perwakilan agen pengirim, kemudian melakukan pengusapan sampel partikel menggunakan alat Explosive Trace Detector (ETD). Jika hasil pengujian ETD membuktikan bahwa kargo murni komponen elektronik yang aman dan bebas dari zat terlarang, berita acara pemeriksaan manual diterbitkan, status kargo diubah dari SUSPECT menjadi CLEARED, dan kargo dialirkan kembali ke konveyor penimbangan.',
    'Opsi 1: Pemeriksaan Fisik Sekunder (Secondary Physical Inspection / ETD):'
);
$doc->addBullet(
    'Jika kargo terbukti melanggar regulasi keselamatan penerbangan (Dangerous Goods Ilegal), terkontaminasi bahan terlarang, atau pemilik barang menolak prosedur pembongkaran, kargo resmi DITOLAK UNTUK DIANGKUT PESAWAT. Sistem menerbitkan Surat Berita Acara Penolakan Kargo Udara (Cargo Rejection Manifest). Kargo kemudian disegel dengan segel keamanan tamper-evident dan dikawal secara ketat oleh petugas keamanan kembali ke bak truk pengirim semula (RETURNED_TO_TRUCK) yang menunggu di area dermaga penolakan untuk segera dikeluarkan dari area bandara.',
    'Opsi 2: Penolakan Resmi & Pengembalian ke Truk Semula (RETURNED_TO_TRUCK):'
);

$doc->addCodeBlock(
    'Contoh Payload JSON: Hasil AVSEC Gagal & Retur ke Truk Semula (RETURNED_TO_TRUCK)',
    "{\n  \"inspection_id\": \"SEC-20261017-099\",\n  \"cargo_id\": \"CGO-20261017-999\",\n  \"machine_id\": \"XRAY-DUAL-01\",\n  \"operator_id\": \"AVSEC-7702\",\n  \"density_index\": 88.50,\n  \"organic_score\": 0.94,\n  \"threat_detected\": true,\n  \"threat_level\": \"CRITICAL_ORGANIC_ANOMALY\",\n  \"security_status\": \"SUSPECT\",\n  \"quarantine_room\": \"VAULT_ROOM_B3\",\n  \"special_treatment\": \"SECONDARY_ETD_FAIL\",\n  \"final_action\": \"RETURNED_TO_TRUCK\",\n  \"rejection_manifest\": \"REJ-GA-20261017-044\",\n  \"returned_to_plate\": \"B 8888 KGO\",\n  \"escort_officer\": \"SEC-OFFICER-09\"\n}"
);

// TAHAP 5
$doc->addHeading2('Tahap 5: Penimbangan Digital (Smart Scale Simulator JSON) & Kriteria Muat Pesawat');
$doc->addParagraph(
    'Kargo yang telah mengantongi status CLEARED dan sertifikat CSD dari AVSEC dialirkan ke platform timbangan industri Smart Floor Scale. Hardware timbangan dihubungkan ke sensor load cell digital yang mentransmisikan data berat aktual ke dalam format JSON secara presisi.',
    'Prosedur Penimbangan:'
);
$doc->addParagraph(
    'Agar kargo dapat dinyatakan LAIK DIMUAT KE PESAWAT UDARA (Airworthy Loading Clearance), kargo wajib memenuhi TIGA KRITERIA / PARAMETER MUTLAK berikut:',
    'Kriteria Kelayakan Muat Pesawat:'
);

$doc->addBullet(
    'Sesuai regulasi standar IATA TACT (The Air Cargo Tariff), selisih antara berat kotor aktual hasil timbangan digital dengan berat yang tertera pada dokumen e-AWB tidak boleh melampaui batas toleransi ±5%. Jika berat aktual lebih berat atau lebih ringan > 5%, timbangan otomatis memicu alarm DISCREPANCY. Kargo ditahan sementara di buffer zone untuk re-kalkulasi biaya freight dan penerbitan amandemen AWB sebelum diizinkan masuk ke tahap grouping.',
    'Kriteria 1: Parameter Toleransi Berat e-AWB (Maksimal ±5%):'
);
$doc->addBullet(
    'Kargo udara tidak dimuat lepas ke dalam kabin pesawat, melainkan dimasukkan ke dalam wadah standar ULD (Unit Load Device), seperti kontainer tipe LD3 / AKE. Beban kotor maksimal satu kontainer AKE tidak boleh melebihi 1.588 kg (sudah termasuk berat kosong tare ULD sekitar 80 kg). Selain itu, batasan beban per meter persegi lantai pesawat (Floor Load Limitation) maksimal 976 kg/m² wajib dipatuhi agar tidak merusak struktur rangka lantai kompartemen pesawat.',
    'Kriteria 2: Batas Maksimal Muatan per Kontainer ULD (Contoh Kontainer AKE/LD3 = 1.588 kg):'
);
$doc->addBullet(
    'Total keseluruhan kargo yang dimuat tidak boleh melampaui kapasitas angkut struktural maksimum pesawat (Maximum Structural Payload). Sebagai contoh, pesawat kargo Boeing 737-800 Freighter (B737-800F) memiliki batas payload maksimum sebesar 18.500 kg. Distribusi beban kargo antar kompartemen kargo depan (Forward Cargo Hold) dan kompartemen belakang (Aft Cargo Hold) wajib seimbang guna memastikan titik berat pesawat (Center of Gravity / CoG) berada dalam rentang aman Mean Aerodynamic Chord (misal: 28.4% MAC) demi stabilitas aerodinamika saat lepas landas dan mengudara.',
    'Kriteria 3: Batas Muatan Pesawat & Center of Gravity (Payload Limit & Weight & Balance):'
);

$doc->addCodeBlock(
    'Contoh Payload JSON: Smart Scale Telemetry & Validasi Kriteria Muat',
    "{\n  \"scale_id\": \"SCALE-AIRSIDE-01\",\n  \"cargo_id\": \"CGO-20261017-195\",\n  \"awb_number\": \"126-65772643\",\n  \"manifest_weight_kg\": 842.50,\n  \"actual_gross_weight_kg\": 845.20,\n  \"tare_weight_kg\": 5.00,\n  \"net_weight_kg\": 840.20,\n  \"weight_delta_kg\": 2.70,\n  \"tolerance_percentage\": 0.32,\n  \"tolerance_status\": \"PASS_WITHIN_5_PERCENT\",\n  \"uld_type_allocated\": \"AKE_LD3\",\n  \"uld_max_limit_kg\": 1588.00,\n  \"aircraft_type\": \"B737-800F\",\n  \"aircraft_max_payload_kg\": 18500.00,\n  \"flight_target_cog\": \"28.4% MAC\",\n  \"weight_check_status\": \"PASSED\"\n}"
);

// TAHAP 6
$doc->addHeading2('Tahap 6: Build-Up Kargo ke dalam Kontainer ULD (Unit Load Device)');
$doc->addParagraph(
    'Kargo yang telah memenuhi ketiga kriteria penimbangan dialirkan menuju ULD Make-Up Area di sisi apron terminal. Di area ini, kargo disusun ke dalam kontainer ULD yang telah ditentukan oleh software Weight & Balance:',
    'Prosedur Build-Up:'
);
$doc->addBullet(
    'Setiap koli kargo dipindai barcode SSCC-nya dan secara digital dikaitkan (linked) dengan nomor seri identifikasi ULD (misal: ULD ID AKE84922GA).',
    'Asosiasi Digital ULD:'
);
$doc->addBullet(
    'Kargo disusun dengan prinsip berat terberat di bagian bawah dan barang ringan di atas. Jaring pengaman (cargo net) dan kunci pintu kontainer dipasang sesuai regulasi IATA ULD Technical Manual.',
    'Penyusunan Kontur & Netting:'
);
$doc->addBullet(
    'Setelah proses packing selesai, kontainer ULD ditimbang sekali lagi pada platform ULD Scale untuk memverifikasi berat total gabungan (Gross ULD Weight) sebelum ditarik ke apron.',
    'Penerbitan ULD Tag:'
);

// TAHAP 7
$doc->addHeading2('Tahap 7: Loading ke Pesawat & Penerbitan Electronic Loadsheet');
$doc->addParagraph(
    'Tahap akhir dari siklus operasional adalah pemindahan fisik kontainer ULD dari terminal menuju lambung pesawat udara:',
    'Pemuatan Pesawat & Final Handshake:'
);
$doc->addBullet(
    'Tug Dolly menarik rangkaian kontainer ULD menuju area parkir pesawat (Aircraft Stand B-04). Petugas apron memindai barcode ULD menggunakan terminal genggam (Handheld Terminal) di sisi tangga kargo pesawat (Main Deck Cargo Loader / Belly Cargo Loader).',
    'Ramp Transfer & Ramp Scan:'
);
$doc->addBullet(
    'Kontainer ULD dimasukkan ke dalam kompartemen kargo sesuai alokasi posisi yang ditentukan (misal Posisi Bay 12 Forward). Kunci pengaman lantai pesawat (floor latch locks) diaktifkan untuk mengunci posisi ULD selama penerbangan.',
    'Pemuatan Kompartemen (Position Lock):'
);
$doc->addBullet(
    'Sistem CMS mengirimkan data final muatan ke Flight Operations System untuk menerbitkan dokumen resmi Electronic Loadsheet & Trim Sheet (LOUT). Dokumen ini berisi kalkulasi final berat lepas landas (Take-off Weight / TOW), Zero Fuel Weight (ZFW), dan posisi Center of Gravity (CoG). Loadsheet ditandatangani secara elektronik oleh Loadmaster dan dikirim langsung ke Electronic Flight Bag (EFB) kokpit pilot melalui tautan data ACARS. Pesawat kargo GA-820 resmi berstatus READY FOR PUSHBACK.',
    'Penerbitan Electronic Loadsheet (LOUT):'
);

$doc->addCodeBlock(
    'Contoh Payload JSON: Flight Loading & Electronic Loadsheet Handshake',
    "{\n  \"flight_id\": \"FLT-GA820-20261017\",\n  \"flight_number\": \"GA-820\",\n  \"aircraft_registration\": \"PK-GAA (B737-800F)\",\n  \"route\": \"CGK-SIN\",\n  \"std\": \"2026-10-17 10:15:00\",\n  \"uld_loaded\": [\n    {\"uld_id\": \"AKE84922GA\", \"position\": \"BAY-12\", \"weight_kg\": 1245.00, \"cargo_ids\": [\"CGO-20261017-195\"]}\n  ],\n  \"total_cargo_weight_kg\": 14210.00,\n  \"dry_operating_weight_kg\": 41500.00,\n  \"zero_fuel_weight_kg\": 55710.00,\n  \"takeoff_fuel_kg\": 7800.00,\n  \"takeoff_weight_kg\": 63510.00,\n  \"max_takeoff_weight_kg\": 79015.00,\n  \"center_of_gravity\": \"28.4% MAC\",\n  \"trim_setting\": \"5.2 UP\",\n  \"loadsheet_status\": \"DIGITALLY_SIGNED_BY_CAPTAIN\",\n  \"flight_status\": \"READY_FOR_DEPARTURE\"\n}"
);

// BAGIAN IV
$doc->addHeading1('BAGIAN IV: SKEMA BASIS DATA & STATE MACHINE (AIR_CARGO_DB)');
$doc->addParagraph(
    'Untuk mendukung kelancaran aliran informasi tanpa redundansi, arsitektur basis data relasional air_cargo_db dirancang secara presisi dengan normalisasi tingkat ketiga (3NF) dan integritas referensial yang ketat.',
    'Arsitektur Data:'
);

$doc->addTable(
    ['Nama Entitas Tabel', 'Primary Key', 'Foreign Key / Relasi', 'Deskripsi Fungsi Operasional'],
    [
        ['truck_trips', 'trip_id', 'carrier_id, dock_id', 'Mencatat jadwal kedatangan armada truk, nomor plat, nama driver, dan status dock di TMS.'],
        ['cargo_shipments', 'id (CGO-XXX)', 'awb_number, sscc, trip_id', 'Menyimpan master data kargo, manifes, status tahapan (state machine), dan riwayat ULD.'],
        ['security_checks', 'id (SEC-XXX)', 'cargo_id, operator_id', 'Merekam hasil pemindaian X-Ray, densitas, status CLEARED, SUSPECT, atau RETURNED_TO_TRUCK.'],
        ['weight_checks', 'id (WGT-XXX)', 'cargo_id, scale_id', 'Merekam hasil penimbangan aktual, selisih toleransi (±5%), dan validasi kriteria muat pesawat.'],
        ['audit_logs', 'id (LOG-XXX)', 'cargo_id, user_id', 'Mencatat log audit transaksi keamanan yang tidak dapat dimanipulasi (tamper-evident log).']
    ],
    [2200, 1800, 2200, 3160]
);

$doc->addParagraph(
    'Aliran siklus hidup kargo (Cargo Lifecycle State Machine) diimplementasikan secara deterministik melalui kolom status ENUM pada tabel cargo_shipments:',
    'State Machine Kargo:'
);
$doc->addBullet(
    'Kargo terdaftar di sistem CMS berdasarkan hasil pembacaan barcode SSCC saat pembongkaran dari truk.',
    '1. REGISTERED:'
);
$doc->addBullet(
    'Kargo sedang melalui lorong mesin pemindai Dual-View X-Ray atau berada di ruang karantina.',
    '2. IN_SECURITY / SUSPECT:'
);
$doc->addBullet(
    'Kargo dinyatakan gagal lolos inspeksi keamanan, ditolak untuk dimuat ke pesawat, dan dikembalikan ke truk semula.',
    '3. RETURNED_TO_TRUCK:'
);
$doc->addBullet(
    'Kargo lolos 100% inspeksi keamanan dan mengantongi sertifikat CSD dari AVSEC.',
    '4. SECURITY_CLEARED:'
);
$doc->addBullet(
    'Kargo telah ditimbang dan diverifikasi memenuhi 3 kriteria muat pesawat (toleransi berat ±5% dan batas beban ULD).',
    '5. WEIGHED:'
);
$doc->addBullet(
    'Kargo telah disusun, diikat, dan dikunci ke dalam kontainer ULD laik terbang.',
    '6. STAGED / ULD_BUILT:'
);
$doc->addBullet(
    'Kontainer ULD telah dimuat ke dalam kompartemen pesawat, dan Electronic Loadsheet telah ditandatangani pilot.',
    '7. LOADED_TO_AIRCRAFT:'
);

// BAGIAN V
$doc->addHeading1('BAGIAN V: KESIMPULAN & REKOMENDASI KONSULTAN');
$doc->addParagraph(
    'Berdasarkan perancangan dan implementasi sistem Air Cargo & Intermodal Terminal ini, dapat ditarik beberapa kesimpulan strategis:',
    'Kesimpulan:'
);
$doc->addBullet(
    'Penerapan standar GS1-SSCC 18 digit yang dipadukan dengan arsitektur RESTful JSON Web API berhasil mewujudkan prinsip Zero Re-entry Data secara mutlak. Data kargo mengalir secara otomatis dari TMS hingga ke kokpit pesawat tanpa intervensi pengetikan ulang.',
    '1. Efisiensi Aliran Informasi:'
);
$doc->addBullet(
    'Mekanisme isolasi ruang khusus karantina (Quarantine Security Vault) yang dilengkapi opsi perlakuan khusus (Secondary ETD) dan opsi pengembalian ke truk asal (RETURNED_TO_TRUCK) memberikan kepatuhan 100% terhadap standar keselamatan penerbangan ICAO Annex 17 tanpa mengganggu aliran kargo lain yang aman.',
    '2. Keamanan Tingkat Tinggi (AVSEC):'
);
$doc->addBullet(
    'Validasi tiga parameter penimbangan (toleransi berat e-AWB ±5%, batas beban kontainer ULD 1.588 kg, dan batas muatan serta Center of Gravity pesawat) menjamin kepatuhan keselamatan aerodinamika pesawat terbang sesuai manual IATA Airport Handling Manual (AHM).',
    '3. Keselamatan Penerbangan (Flight Safety):'
);

$doc->addHeading2('Rekomendasi Pengembangan Lanjutan (Future Roadmap)');
$doc->addBullet(
    'Mengintegrasikan model kecerdasan buatan berbasis Computer Vision untuk mendeteksi kerusakan kemasan fisik kargo secara real-time pada saat kargo melintasi tunnel scanner.',
    '1. Computer Vision Cargo Inspection:'
);
$doc->addBullet(
    'Penerapan teknologi Smart Contract berbasis Distributed Ledger Technology (DLT) untuk mencatat sertifikat CSD dan perpindahan tanggung jawab kargo antara Shipper, Terminal Operator, dan Airline guna menjamin transparansi legal anti-sengketa.',
    '2. Blockchain Cargo Security Trail:'
);

// SIMPAN DOKUMEN
$doc->save();

echo json_encode([
    'success' => true,
    'message' => 'Dokumen DOCX berhasil dibuat secara lengkap.',
    'file_path' => $outputFile,
    'file_size' => filesize($outputFile),
    'generated_at' => date('Y-m-d H:i:s')
], JSON_PRETTY_PRINT);
