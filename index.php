<?php
// --- LOGIKA UTAMA (PHP) ---
$query = isset($_GET['query']) ? trim($_GET['query']) : '';
$results = [];
$is_searching = !empty($query); 

$filename = "dataset_fashion_preprocessing.csv";
$data = [];

// 1. Proses Loading dan Parsing Dataset CSV ke Memori
if (file_exists($filename)) {
    if (($handle = fopen($filename, "r")) !== FALSE) {
        $header = fgetcsv($handle);
        while (($row = fgetcsv($handle)) !== FALSE) {
            if (count($row) == count($header)) {
                $data[] = array_combine($header, $row);
            }
        }
        fclose($handle);
    }
}

$total_docs = count($data);
$document_frequencies = [];

// 2. Tahap Pra-Kalkulasi Document Frequency (DF) Global untuk TF-IDF
if ($total_docs > 0) {
    foreach ($data as $item) {
        $text = $item['deskripsi_sesudah'] ?? '';
        // Preprocessing standard untuk menghitung DF
        $clean = preg_replace('/[^\w\s]/', '', strtolower(trim($text)));
        $words = array_unique(array_filter(preg_split('/\s+/', $clean)));
        
        foreach ($words as $word) {
            if (!isset($document_frequencies[$word])) {
                $document_frequencies[$word] = 0;
            }
            $document_frequencies[$word]++;
        }
    }
}

/**
 * Fungsi Perhitungan Cosine Similarity Berbasis Pembobotan TF-IDF
 */
function calculate_cosine_tfidf($query, $doc_text, $df_table, $N) {
    // Tahap Preprocessing: Case Folding & Punctuation Removal
    $clean_q = preg_replace('/[^\w\s]/', '', strtolower(trim($query)));
    $clean_d = preg_replace('/[^\w\s]/', '', strtolower(trim($doc_text)));
    
    $words_q = array_filter(preg_split('/\s+/', $clean_q));
    $words_d = array_filter(preg_split('/\s+/', $clean_d));
    
    if (empty($words_q) || empty($words_d)) return 0;
    
    // Tahap Term Frequency (TF)
    $tf_q = array_count_values($words_q);
    $tf_d = array_count_values($words_d);
    $all_words = array_unique(array_merge($words_q, $words_d));
    
    $dot_product = 0;
    $query_norm = 0;
    $doc_norm = 0;
    
    // Perhitungan Pembobotan TF-IDF, Dot Product, dan Vector Magnitude
    foreach ($all_words as $word) {
        // Ambil nilai DF global, jika kata baru (hanya di query) beri nilai 0
        $df = $df_table[$word] ?? 0;
        
        // Rumus Smooth IDF untuk menghindari Division by Zero
        $idf = log(($N + 1) / ($df + 1)) + 1;
        
        // Hitung Bobot TF-IDF untuk masing-masing token di Query dan Dokumen
        $w_q = ($tf_q[$word] ?? 0) * $idf;
        $w_d = ($tf_d[$word] ?? 0) * $idf;
        
        $dot_product += $w_q * $w_d;
        $query_norm += $w_q * $w_q;
        $doc_norm += $w_d * $w_d;
    }
    
    if ($query_norm == 0 || $doc_norm == 0) return 0;
    
    // Kalkulasi Nilai Cosine Similarity dalam Skala Persentase (0% - 100%)
    return ($dot_product / (sqrt($query_norm) * sqrt($doc_norm))) * 100;
}

// Array URL gambar representasi produk fashion untuk kebutuhan visualisasi antarmuka
$fashion_images = [
    "https://images.unsplash.com/photo-1523381210434-271e8be1f52b?w=400&q=80",
    "https://images.unsplash.com/photo-1542272604-787c3835535d?w=400&q=80",
    "https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=400&q=80",
    "https://images.unsplash.com/photo-1539109136881-3be0616acf4b?w=400&q=80",
    "https://images.unsplash.com/photo-1434389677669-e08b4cac3105?w=400&q=80"
];

// PROSES PENCARIAN & REKOMENDASI ACTIVE QUERY
if ($is_searching && $total_docs > 0) {
    foreach ($data as $index => $item) {
        $score = calculate_cosine_tfidf($query, $item['deskripsi_sesudah'] ?? '', $document_frequencies, $total_docs);
        if ($score > 0) { 
            $results[] = [
                'nama_produk' => $item['nama_produk'] ?? 'Produk Tanpa Nama',
                'kategori'    => $item['kategori'] ?? 'Kategori Umum',
                'score'       => round($score, 2),
                'image'       => $fashion_images[$index % count($fashion_images)]
            ];
        }
    }
    // Mengurutkan hasil rekomendasi berdasarkan nilai kemiripan tertinggi (Descending)
    usort($results, fn($a, $b) => $b['score'] <=> $a['score']);
    $results = array_slice($results, 0, 5); // Membatasi output Top-5 Rekomendasi

// KONDISI DEFAULT (Menampilkan Item Populer di Halaman Utama)
} else {
    $default_items = array_slice($data, 0, 5); 
    foreach ($default_items as $index => $item) {
        $results[] = [
            'nama_produk' => $item['nama_produk'] ?? 'Produk Unggulan',
            'kategori'    => $item['kategori'] ?? 'Koleksi Terbaru',
            'score'       => null, 
            'image'       => $fashion_images[$index % count($fashion_images)]
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DailyWear - Fashion Recommendation System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="./style.css">
    <style>
        .card-image-box {
            width: 100%;
            height: 180px;
            overflow: hidden;
            border-top-left-radius: 8px;
            border-top-right-radius: 8px;
        }
        .card-image-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s;
        }
        .card:hover .card-image-box img {
            transform: scale(1.05);
        }
        .btn-clear {
            background-color: #7f8c8d;
            color: #ffffff !important;
            padding: 10px 16px;
            border: none;
            border-radius: 50px;
            text-decoration: none;
            margin-left: 8px;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s ease;
        }
        .btn-clear:hover {
            background-color: #6c757d;
        }
        .btn-detail-fix {
            display: block;
            background-color: #007bc4;
            color: #ffffff !important; 
            text-align: center;
            padding: 12px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            border-bottom-left-radius: 8px;
            border-bottom-right-radius: 8px;
            transition: background 0.2s;
        }
        .btn-detail-fix:hover {
            background-color: #0066a3;
        }
    </style>
</head>
<body>

<nav class="navbar">
    <a href="index.php" class="brand">
        <i class="fa-solid fa-shirt"></i> DailyWear
    </a>
</nav>

<div class="hero">
    <h1>Temukan Gaya Fashion Anda</h1>
    <p>Cari. Temukan. Cocokkan. Solusi cerdas berbasis TF-IDF & Cosine Similarity untuk gaya fashion pilihan Anda.</p>

    <form action="index.php" method="GET" class="search-box" style="display: flex; justify-content: center; align-items: center;">
        <input type="text" 
               name="query" 
               placeholder="Cari gaya: kemeja batik, celana chino, kaos polos..." 
               value="<?= htmlspecialchars($query) ?>" 
               required>
        <button type="submit"><i class="fa-solid fa-magnifying-glass"></i> Cari</button>
        <?php if ($is_searching): ?>
            <a href="index.php" class="btn-clear" title="Reset Pencarian"><i class="fa-solid fa-rotate-left"></i></a>
        <?php endif; ?>
    </form>
</div>

<div class="container">
    <h2 class="section-title">
        <?= $is_searching ? "Rekomendasi Teratas (Top 5) Berdasarkan TF-IDF & Cosine Similarity" : "Koleksi Terpopuler Hari Ini" ?>
    </h2>

    <div class="grid-container">
        <?php if (!empty($results)): ?>
            <?php foreach ($results as $r): ?>
                <div class="card" style="display: flex; flex-direction: column; justify-content: space-between;">
                    <div>
                        <div class="card-image-box">
                            <img src="<?= $r['image'] ?>" alt="Fashion Item">
                        </div>
                        
                        <div class="card-content" style="padding: 15px;">
                            <h3 style="font-size: 14px; margin-bottom: 5px; height: 40px; overflow: hidden; line-height: 1.4;">
                                <?= htmlspecialchars($r['nama_produk']) ?>
                            </h3>
                            <p class="kategori" style="color: #7f8c8d; font-size: 12px; margin-bottom: 10px;">
                                <?= htmlspecialchars($r['kategori']) ?>
                            </p>
                        </div>
                    </div>

                    <div>
                        <div style="padding: 0 15px 12px 15px;">
                            <?php if ($r['score'] !== null): ?>
                                <div class="score-badge" style="background-color: #2ecc71; color: white; padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: bold; display: inline-block;">
                                    Similarity score: <?= $r['score'] ?>%
                                </div>
                            <?php else: ?>
                                <div style="color: #e67e22; font-size: 12px; font-weight: bold; display: flex; align-items: center; gap: 5px;">
                                    <i class="fa-solid fa-fire"></i> Best Seller
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <a href="javascript:void(0);" class="btn-detail-fix">
                            Lihat Detail
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state" style="grid-column: 1 / -1; text-align: center; padding: 40px 0;">
                <i class="fa-regular fa-face-frown" style="font-size: 50px; color: #ccc; margin-bottom: 15px;"></i>
                <p style="font-size: 18px; color: #666;">Tidak ditemukan produk dengan karakteristik yang cocok.</p>
                <a href="index.php" style="color: #3498db; text-decoration: underline;">Kembali / Reset</a>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>