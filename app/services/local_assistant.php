<?php
/**
 * Mesin jawaban lokal deterministik.
 * Pertanyaan yang dikenali di sini dijawab dari database/rule tanpa API key.
 */
require_once __DIR__ . '/store_ai_context.php';

function localAiResult(string $answer, string $intent): array {
    return [
        'answer' => trim($answer),
        'intent' => $intent,
        'source' => 'local',
        'provider' => 'local',
        'model' => 'D-Stokin Local Engine',
    ];
}

function localAiHas(string $text, array $needles): bool {
    foreach ($needles as $needle) {
        if (str_contains($text, $needle)) return true;
    }
    return false;
}

function localAiFormatItems(array $items, callable $formatter, int $limit = 10): string {
    if (!$items) return '';
    $lines = [];
    foreach (array_slice($items, 0, $limit) as $index => $item) {
        $lines[] = ($index + 1) . '. ' . $formatter($item);
    }
    return implode("\n", $lines);
}

function localAiFindRelevantProducts(array $context): array {
    $relevant = $context['barang_relevan_dengan_pertanyaan'] ?? [];
    if (is_array($relevant) && $relevant) return $relevant;
    return [];
}

function localAiProductStockAnswer(array $context): ?array {
    $products = localAiFindRelevantProducts($context);
    if (!$products) return null;

    $answer = localAiFormatItems($products, function (array $item): string {
        $line = ($item['nama'] ?? 'Barang') . ': stok ' . (int)($item['stok'] ?? 0) . ' unit';
        if (isset($item['keluar_30_hari'])) $line .= ', keluar 30 hari ' . (int)$item['keluar_30_hari'] . ' unit';
        if (array_key_exists('estimasi_hari_stok_tersisa', $item) && $item['estimasi_hari_stok_tersisa'] !== null) {
            $line .= ', estimasi cukup ' . $item['estimasi_hari_stok_tersisa'] . ' hari';
        }
        return $line . '.';
    }, 8);

    return localAiResult("Berikut stok barang yang paling sesuai dengan pertanyaan Anda:\n" . $answer, 'specific_product_stock');
}

function localAiBusinessTypeRecommendations(string $text, array $context): ?array {
    $catalogs = [
        'fotokopi' => [
            'aliases' => ['fotocopy', 'fotokopi', 'copy center', 'percetakan'],
            'items' => ['Kertas HVS A4 dan F4', 'Tinta printer dan toner', 'Pulpen, pensil, penghapus, dan penggaris', 'Map plastik, map kertas, dan amplop', 'Buku tulis dan kertas folio', 'Isi staples dan stapler', 'Plastik laminating', 'Flashdisk dan kabel data dasar', 'Kertas foto dan kertas stiker', 'Jasa jilid, laminasi, scan, dan cetak dokumen'],
        ],
        'sembako' => [
            'aliases' => ['sembako', 'kelontong', 'warung harian'],
            'items' => ['Beras', 'Minyak goreng', 'Gula', 'Telur', 'Tepung', 'Mi instan', 'Kopi dan teh', 'Susu', 'Bumbu dapur kemasan', 'Air mineral'],
        ],
        'minuman' => [
            'aliases' => ['minuman', 'booth minuman', 'kedai minuman', 'kopi', 'coffee shop'],
            'items' => ['Bahan baku minuman utama', 'Gula dan pemanis', 'Susu dan creamer', 'Cup berbagai ukuran', 'Tutup cup dan sedotan', 'Es batu', 'Sirup dan topping', 'Tisu', 'Kantong bawa', 'Produk bundling makanan ringan'],
        ],
        'kuliner' => [
            'aliases' => ['kuliner', 'makanan', 'restoran', 'warung makan', 'catering'],
            'items' => ['Bahan baku menu terlaris', 'Bumbu utama', 'Minyak goreng', 'Kemasan makanan', 'Sendok dan garpu sekali pakai', 'Tisu', 'Minuman pendamping', 'Saus dan sambal', 'Label kemasan', 'Produk paket atau bundling'],
        ],
        'laundry' => [
            'aliases' => ['laundry', 'cuci pakaian'],
            'items' => ['Deterjen', 'Pelembut dan pewangi', 'Pemutih sesuai jenis kain', 'Plastik laundry', 'Hanger', 'Tag pakaian', 'Lakban dan label', 'Pembersih mesin', 'Sarung tangan', 'Layanan tambahan setrika atau express'],
        ],
        'bengkel' => [
            'aliases' => ['bengkel', 'otomotif', 'servis motor', 'servis mobil'],
            'items' => ['Oli mesin', 'Busi', 'Kampas rem', 'Filter udara', 'Lampu kendaraan', 'Aki dan cairan aki', 'Ban dalam atau tubeless repair', 'Rantai dan gear', 'Cairan pembersih', 'Aksesori fast moving sesuai kendaraan pelanggan'],
        ],
        'fashion' => [
            'aliases' => ['fashion', 'pakaian', 'baju', 'butik'],
            'items' => ['Produk ukuran paling laku', 'Warna netral', 'Produk basic', 'Aksesori pelengkap', 'Kemasan dan shopping bag', 'Hanger', 'Label ukuran', 'Produk bundling', 'Produk musiman terbatas', 'Stok pengganti untuk best seller'],
        ],
        'perabotan' => [
            'aliases' => ['perabotan', 'furniture', 'mebel', 'home living', 'alat rumah tangga', 'perlengkapan rumah'],
            'items' => [
                'Kursi plastik dan kursi lipat',
                'Meja lipat dan meja serbaguna ukuran kecil',
                'Rak plastik atau rak besi serbaguna',
                'Lemari plastik dan kabinet penyimpanan',
                'Kotak penyimpanan berbagai ukuran',
                'Hanger, gantungan dinding, dan organizer',
                'Peralatan dapur dasar seperti wadah, baskom, dan tempat bumbu',
                'Keset, sapu, pel, dan perlengkapan kebersihan rumah',
                'Bantal, guling, sarung bantal, dan alas tidur dasar',
                'Produk pelengkap seperti taplak meja, tirai sederhana, dan keranjang laundry',
            ],
        ],
        'olahraga' => [
            'aliases' => ['olahraga', 'sport', 'sports', 'toko olahraga', 'fitness'],
            'items' => ['Bola sepak dan futsal', 'Bola voli dan bola basket', 'Raket badminton', 'Shuttlecock', 'Kaos kaki olahraga', 'Botol minum', 'Matras olahraga', 'Resistance band', 'Skipping rope', 'Aksesori pendukung seperti pompa bola dan grip raket'],
        ],
        'elektronik' => [
            'aliases' => ['elektronik', 'aksesoris hp', 'aksesori hp', 'gadget'],
            'items' => ['Kabel data tipe populer', 'Charger dan adaptor', 'Earphone', 'Power bank', 'Stop kontak dan terminal listrik', 'Lampu LED', 'Baterai', 'Holder ponsel', 'Mouse dan keyboard dasar', 'Kartu memori dan flashdisk'],
        ],
    ];

    $matched = null;
    foreach ($catalogs as $name => $catalog) {
        if (localAiHas($text, $catalog['aliases'])) {
            $matched = ['name' => $name, 'items' => $catalog['items']];
            break;
        }
    }
    if ($matched === null) return null;

    $existingNames = [];
    foreach (($context['daftar_barang_ringkas'] ?? []) as $item) {
        $existingNames[] = aiNormalizeText((string)($item['nama'] ?? ''));
    }

    $lines = [];
    foreach ($matched['items'] as $index => $item) {
        $normalized = aiNormalizeText($item);
        $alreadyExists = false;
        foreach ($existingNames as $existing) {
            $tokens = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($tokens as $token) {
                if (aiStringLength($token) >= 5 && str_contains($existing, $token)) {
                    $alreadyExists = true;
                    break 2;
                }
            }
        }
        $lines[] = ($index + 1) . '. ' . $item . ($alreadyExists ? ' (sudah ada barang sejenis di inventaris)' : '');
    }

    $storeName = $context['toko']['nama'] ?? 'toko Anda';
    $hasInventory = (int)($context['ringkasan']['jumlah_jenis_barang'] ?? 0) > 0;
    if ($hasInventory) {
        $answer = "Rekomendasi kategori barang untuk {$storeName} yang bergerak di bidang {$matched['name']}:\n" . implode("\n", $lines);
        $answer .= "\n\nDaftar ini merupakan rekomendasi kategori umum. Untuk menentukan jumlah restock yang akurat, tetap gunakan data barang keluar, stok saat ini, lead time pemasok, dan modal yang tersedia.";
    } else {
        $answer = "Inventaris {$storeName} masih kosong, jadi saya belum dapat menghitung restock berbasis penjualan atau pergerakan stok. Namun, berdasarkan jenis usaha {$matched['name']} yang Anda sebutkan, berikut rekomendasi stok awal: \n" . implode("\n", $lines);
        $answer .= "\n\nMulai dari jumlah kecil untuk 5 kategori prioritas, lalu tambah stok berdasarkan permintaan nyata. Jangan membeli semua kategori dalam jumlah besar sebelum ada data penjualan.";
    }
    return localAiResult($answer, 'business_type_recommendation');
}

function localAiKnowledgeBase(string $text): ?array {
    if (localAiHas($text, ['apa itu safety stock', 'pengertian safety stock', 'stok pengaman'])) {
        return localAiResult(
            "Safety stock adalah stok cadangan untuk menghadapi lonjakan permintaan atau keterlambatan pemasok. Rumus sederhana:\nSafety stock = rata-rata pemakaian harian × jumlah hari cadangan.\nContoh: pemakaian 5 unit per hari dan cadangan 3 hari, maka safety stock = 15 unit.",
            'kb_safety_stock'
        );
    }

    if (localAiHas($text, ['reorder point', 'titik pemesanan ulang', 'kapan harus restock'])) {
        return localAiResult(
            "Reorder point adalah batas stok saat pemesanan ulang harus dilakukan. Rumus sederhana:\nReorder point = (rata-rata pemakaian harian × lead time pemasok) + safety stock.\nContoh: pemakaian 4 unit per hari, lead time 5 hari, safety stock 10 unit. Reorder point = 30 unit.",
            'kb_reorder_point'
        );
    }

    if (localAiHas($text, ['apa itu dead stock', 'stok mati', 'barang tidak laku'])) {
        return localAiResult(
            "Dead stock adalah barang yang lama tidak bergerak dan sulit terjual. Tindakan yang dapat dilakukan:\n1. Hentikan pembelian sementara.\n2. Buat diskon atau bundling.\n3. Pindahkan ke kanal penjualan lain.\n4. Tawarkan kepada pelanggan lama.\n5. Evaluasi pemasok, ukuran pembelian, dan alasan barang tidak bergerak.",
            'kb_dead_stock'
        );
    }

    if (localAiHas($text, ['cara menghitung hpp', 'apa itu hpp', 'harga pokok penjualan'])) {
        return localAiResult(
            "HPP menunjukkan biaya pokok barang yang terjual. Rumus umum perdagangan:\nHPP = persediaan awal + pembelian bersih - persediaan akhir.\nUntuk satu produk, masukkan harga beli, ongkir, biaya kemasan, dan biaya langsung lain per unit. Jangan memasukkan laba ke dalam HPP.",
            'kb_hpp'
        );
    }

    if (localAiHas($text, ['cara menghitung margin', 'hitung margin', 'rumus margin'])) {
        return localAiResult(
            "Rumus margin laba kotor:\nMargin (%) = (harga jual - HPP) ÷ harga jual × 100%.\nContoh: harga jual Rp20.000 dan HPP Rp15.000. Margin = 25%. Margin berbeda dari markup karena markup membagi laba dengan HPP.",
            'kb_margin'
        );
    }

    if (localAiHas($text, ['apa itu bep', 'cara menghitung bep', 'break even point', 'titik impas'])) {
        return localAiResult(
            "BEP adalah titik ketika total pendapatan sama dengan total biaya. Rumus unit sederhana:\nBEP unit = biaya tetap ÷ (harga jual per unit - biaya variabel per unit).\nGunakan data biaya yang benar agar hasil tidak menyesatkan.",
            'kb_bep'
        );
    }

    if (localAiHas($text, ['cara menentukan harga jual', 'menentukan harga jual', 'harga jual yang tepat'])) {
        return localAiResult(
            "Cara dasar menentukan harga jual:\n1. Hitung HPP per unit.\n2. Tentukan margin target.\n3. Tambahkan biaya operasional dan risiko stok.\n4. Bandingkan dengan harga pasar.\n5. Uji harga pada volume kecil.\nRumus berbasis margin: harga jual = HPP ÷ (1 - margin target). Contoh HPP Rp15.000 dan target margin 25%, harga jual = Rp20.000.",
            'kb_pricing'
        );
    }

    if (localAiHas($text, ['tips promosi', 'cara promosi', 'strategi promosi sederhana'])) {
        return localAiResult(
            "Promosi UMKM yang dapat dijalankan tanpa analisis AI eksternal:\n1. Tawarkan bundling produk yang saling melengkapi.\n2. Berikan promo pada jam atau hari sepi.\n3. Hubungi kembali pelanggan lama melalui kanal yang mereka izinkan.\n4. Tampilkan produk terlaris dan stok baru di status WhatsApp atau media sosial.\n5. Catat hasil setiap promo agar diskon tidak mengurangi laba tanpa meningkatkan volume.",
            'kb_promotion'
        );
    }

    return null;
}

function tryLocalAssistant(array $context, string $message, array $history = []): ?array {
    $text = aiNormalizeText($message);
    if ($text === '') return null;

    if (preg_match('/^(halo|hai|hi|selamat pagi|selamat siang|selamat sore|selamat malam)[.!? ]*$/u', $text)) {
        $name = $context['toko']['nama'] ?? 'toko ini';
        return localAiResult("Halo. Saya siap membantu membaca data {$name}. Pertanyaan umum seperti ringkasan stok, stok rendah, barang habis, barang cepat bergerak, dan prioritas restock dapat dijawab langsung tanpa API eksternal.", 'greeting');
    }

    if (localAiHas($text, ['bisa bantu apa', 'fitur apa', 'contoh pertanyaan', 'cara menggunakan', 'bantuan'])) {
        return localAiResult(
            "Pertanyaan yang dapat dijawab langsung tanpa API eksternal:\n1. Ringkas kondisi stok toko.\n2. Barang apa yang stoknya rendah atau habis?\n3. Barang apa yang paling cepat bergerak?\n4. Barang apa yang perlu direstock?\n5. Berapa barang masuk atau keluar hari ini, 7 hari, atau 30 hari?\n6. Berapa stok barang tertentu?\n7. Apa itu safety stock, reorder point, HPP, margin, BEP, dan dead stock?\n8. Rekomendasi produk dasar untuk usaha fotokopi, sembako, minuman, kuliner, laundry, bengkel, atau fashion.\nPertanyaan analisis yang lebih bebas akan diteruskan ke provider AI jika AI_API_KEY tersedia.",
            'help'
        );
    }

    $businessRecommendation = localAiBusinessTypeRecommendations($text, $context);
    if ($businessRecommendation !== null && localAiHas($text, ['rekomendasi', 'cocok', 'jual', 'produk', 'barang'])) {
        return $businessRecommendation;
    }

    $knowledge = localAiKnowledgeBase($text);
    if ($knowledge !== null) return $knowledge;

    $summary = $context['ringkasan'] ?? [];
    $storeName = $context['toko']['nama'] ?? 'toko ini';

    if (localAiHas($text, ['ringkasan stok', 'ringkas kondisi', 'kondisi stok', 'overview stok', 'situasi stok', 'status stok', 'ringkasan toko'])) {
        $answer = "Ringkasan {$storeName}:\n"
            . '1. Jenis barang: ' . (int)($summary['jumlah_jenis_barang'] ?? 0) . ".\n"
            . '2. Total unit stok: ' . (int)($summary['total_unit_stok'] ?? 0) . ".\n"
            . '3. Barang stok di bawah 10 unit: ' . (int)($summary['barang_stok_rendah_di_bawah_10'] ?? 0) . ".\n"
            . '4. Barang habis: ' . (int)($summary['barang_habis'] ?? 0) . ".\n"
            . '5. Barang masuk hari ini: ' . (int)($summary['unit_masuk_hari_ini'] ?? 0) . " unit.\n"
            . '6. Barang keluar hari ini: ' . (int)($summary['unit_keluar_hari_ini'] ?? 0) . ' unit.';
        return localAiResult($answer, 'stock_summary');
    }

    if (localAiHas($text, ['berapa jenis barang', 'jumlah jenis barang', 'berapa produk', 'jumlah produk'])) {
        return localAiResult('Saat ini ada ' . (int)($summary['jumlah_jenis_barang'] ?? 0) . ' jenis barang pada ' . $storeName . '.', 'product_count');
    }

    if (localAiHas($text, ['total stok', 'jumlah seluruh stok', 'berapa unit stok', 'total unit'])) {
        return localAiResult('Total stok saat ini adalah ' . (int)($summary['total_unit_stok'] ?? 0) . ' unit dari ' . (int)($summary['jumlah_jenis_barang'] ?? 0) . ' jenis barang.', 'total_stock');
    }

    if (localAiHas($text, ['stok barang', 'stok produk', 'berapa stok', 'persediaan barang', 'persediaan produk'])) {
        $specific = localAiProductStockAnswer($context);
        if ($specific !== null) return $specific;
    }

    if (localAiHas($text, ['barang habis', 'stok habis', 'habis stok', 'out of stock', 'yang habis', 'apa yang habis'])) {
        $items = array_values(array_filter($context['prioritas_stok_rendah'] ?? [], fn(array $item): bool => (int)($item['stok'] ?? 0) <= 0));
        if (!$items) return localAiResult('Tidak ada barang dengan stok 0 atau kurang pada snapshot saat ini.', 'out_of_stock');
        $list = localAiFormatItems($items, fn(array $item): string => ($item['nama'] ?? 'Barang') . ' (' . ($item['kategori'] ?? 'Tanpa kategori') . ')', 15);
        return localAiResult("Barang yang habis:\n" . $list . "\nSegera periksa kebutuhan pelanggan dan lead time pemasok sebelum restock.", 'out_of_stock');
    }

    if (localAiHas($text, ['stok rendah', 'stok menipis', 'hampir habis', 'stok sedikit', 'low stock'])) {
        $items = array_values(array_filter($context['prioritas_stok_rendah'] ?? [], fn(array $item): bool => (int)($item['stok'] ?? 0) < 10));
        if (!$items) return localAiResult('Tidak ada barang dengan stok di bawah 10 unit pada snapshot saat ini.', 'low_stock');
        $list = localAiFormatItems($items, function (array $item): string {
            $text = ($item['nama'] ?? 'Barang') . ': ' . (int)($item['stok'] ?? 0) . ' unit';
            if (($item['estimasi_hari_stok_tersisa'] ?? null) !== null) $text .= ', estimasi ' . $item['estimasi_hari_stok_tersisa'] . ' hari';
            return $text . '.';
        }, 15);
        return localAiResult("Barang dengan stok di bawah 10 unit:\n" . $list, 'low_stock');
    }

    if (localAiHas($text, ['cepat bergerak', 'paling laku', 'paling banyak keluar', 'fast moving', 'barang terlaris'])) {
        $items = $context['barang_paling_cepat_bergerak_30_hari'] ?? [];
        if (!$items) return localAiResult('Belum ada data barang keluar selama 30 hari yang cukup untuk menentukan barang cepat bergerak.', 'fast_moving');
        $list = localAiFormatItems($items, function (array $item): string {
            return ($item['nama'] ?? 'Barang') . ': keluar ' . (int)($item['keluar_30_hari'] ?? 0) . ' unit dalam 30 hari, stok sekarang ' . (int)($item['stok'] ?? 0) . ' unit.';
        }, 10);
        return localAiResult("Barang paling cepat bergerak berdasarkan barang keluar 30 hari:\n" . $list . "\nCatatan: barang keluar tidak selalu sama dengan penjualan jika ada pemakaian internal atau penyesuaian stok.", 'fast_moving');
    }

    if (localAiHas($text, ['perlu direstock', 'prioritas restock', 'harus restock', 'rekomendasi restock', 'restock apa'])) {
        $items = $context['prioritas_saran_restock'] ?? [];
        if (!$items) return localAiResult('Belum ada barang yang mendapat rekomendasi restock bulanan berdasarkan pergerakan 30 hari.', 'restock_priority');
        $list = localAiFormatItems($items, function (array $item): string {
            $reason = 'stok ' . (int)($item['stok'] ?? 0) . ' unit, keluar 30 hari ' . (int)($item['keluar_30_hari'] ?? 0) . ' unit';
            return ($item['nama'] ?? 'Barang') . ': saran tambah sekitar ' . (int)($item['saran_restock_30_hari_buffer_20_persen'] ?? 0) . ' unit karena ' . $reason . '.';
        }, 10);
        return localAiResult("Prioritas restock untuk kebutuhan satu bulan:\n" . $list . "\nAngka tersebut merupakan estimasi. Sesuaikan lagi dengan lead time pemasok, modal, kapasitas penyimpanan, dan permintaan aktual.", 'restock_priority');
    }

    $period = 0;
    if (localAiHas($text, ['hari ini', 'today'])) $period = 1;
    elseif (localAiHas($text, ['7 hari', 'seminggu', 'minggu ini'])) $period = 7;
    elseif (localAiHas($text, ['30 hari', 'sebulan', 'bulan ini'])) $period = 30;

    if (localAiHas($text, ['barang masuk', 'stok masuk', 'unit masuk'])) {
        $key = $period === 1 ? 'unit_masuk_hari_ini' : ($period === 7 ? 'unit_masuk_7_hari' : 'unit_masuk_30_hari');
        $label = $period === 1 ? 'hari ini' : ($period === 7 ? '7 hari terakhir' : '30 hari terakhir');
        return localAiResult('Total barang masuk ' . $label . ' adalah ' . (int)($summary[$key] ?? 0) . ' unit.', 'incoming_units');
    }

    if (localAiHas($text, ['barang keluar', 'stok keluar', 'unit keluar'])) {
        $key = $period === 1 ? 'unit_keluar_hari_ini' : ($period === 7 ? 'unit_keluar_7_hari' : 'unit_keluar_30_hari');
        $label = $period === 1 ? 'hari ini' : ($period === 7 ? '7 hari terakhir' : '30 hari terakhir');
        return localAiResult('Total barang keluar ' . $label . ' adalah ' . (int)($summary[$key] ?? 0) . ' unit.', 'outgoing_units');
    }

    if (localAiHas($text, ['transaksi terbaru', 'barang masuk terbaru', 'barang keluar terbaru', 'aktivitas terbaru'])) {
        $recent = $context['transaksi_terbaru'] ?? [];
        $incoming = localAiFormatItems($recent['barang_masuk'] ?? [], fn(array $item): string => ($item['tanggal'] ?? '-') . ' - ' . ($item['barang'] ?? 'Barang') . ': +' . (int)($item['jumlah'] ?? 0) . ' unit', 6);
        $outgoing = localAiFormatItems($recent['barang_keluar'] ?? [], fn(array $item): string => ($item['tanggal'] ?? '-') . ' - ' . ($item['barang'] ?? 'Barang') . ': -' . (int)($item['jumlah'] ?? 0) . ' unit', 6);
        $answer = "Transaksi terbaru:\nBarang masuk:\n" . ($incoming ?: 'Belum ada data.') . "\n\nBarang keluar:\n" . ($outgoing ?: 'Belum ada data.');
        return localAiResult($answer, 'recent_transactions');
    }

    if (localAiHas($text, ['rekomendasi operasional', 'rekomendasi toko', 'apa yang harus dilakukan', 'saran untuk toko'])) {
        $recommendations = [];
        if ((int)($summary['barang_habis'] ?? 0) > 0) $recommendations[] = 'Tinjau barang habis dan pesan ulang hanya yang memiliki permintaan nyata.';
        if ((int)($summary['barang_stok_rendah_di_bawah_10'] ?? 0) > 0) $recommendations[] = 'Prioritaskan pengecekan barang dengan stok di bawah 10 unit.';
        if (($context['prioritas_saran_restock'] ?? [])) $recommendations[] = 'Gunakan daftar prioritas restock sebagai titik awal, lalu sesuaikan dengan lead time dan modal.';
        if (($context['barang_paling_cepat_bergerak_30_hari'] ?? [])) $recommendations[] = 'Jaga ketersediaan barang cepat bergerak dan hindari kehabisan pada jam ramai.';
        if ((int)($summary['unit_keluar_30_hari'] ?? 0) === 0) $recommendations[] = 'Periksa pencatatan barang keluar karena belum ada pergerakan 30 hari atau datanya belum lengkap.';
        $recommendations[] = 'Lakukan stok opname berkala untuk mencocokkan stok sistem dengan stok fisik.';
        $recommendations[] = 'Catat harga beli, harga jual, dan biaya operasional agar analisis margin dapat dilakukan dengan benar.';
        $recommendations = array_slice(array_values(array_unique($recommendations)), 0, 5);
        $list = [];
        foreach ($recommendations as $index => $recommendation) $list[] = ($index + 1) . '. ' . $recommendation;
        return localAiResult("Rekomendasi operasional berdasarkan snapshot saat ini:\n" . implode("\n", $list), 'operational_recommendation');
    }

    return null;
}

function localAiShouldReplaceExternalAnswer(?array $localResult, string $externalAnswer, array $context): bool {
    if ($localResult === null || ($localResult['intent'] ?? '') !== 'business_type_recommendation') {
        return false;
    }

    $inventoryEmpty = (int)($context['ringkasan']['jumlah_jenis_barang'] ?? 0) === 0;
    if (!$inventoryEmpty) return false;

    $text = aiNormalizeText($externalAnswer);
    $refusalPhrases = [
        'tidak dapat memberikan rekomendasi',
        'tidak bisa memberikan rekomendasi',
        'belum dapat memberikan rekomendasi',
        'tidak dapat menentukan barang',
        'belum dapat menentukan barang',
        'tambahkan data barang',
        'masukkan data barang',
        'karena tidak ada data',
        'data belum tersedia',
    ];

    foreach ($refusalPhrases as $phrase) {
        if (str_contains($text, $phrase)) return true;
    }

    return false;
}

function localAssistantUnavailableMessage(): array {
    return localAiResult(
        "Pertanyaan ini belum memiliki jawaban lokal khusus dan AI eksternal sedang tidak tersedia atau belum dikonfigurasi. Anda tetap dapat menanyakan:\n1. Ringkasan stok.\n2. Stok rendah atau barang habis.\n3. Barang cepat bergerak.\n4. Prioritas restock.\n5. Barang masuk atau keluar.\n6. Stok barang tertentu.\n7. Safety stock, reorder point, HPP, margin, BEP, dead stock, harga jual, atau promosi dasar.",
        'local_fallback'
    );
}
