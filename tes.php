<?php
echo "<h3>Cek Lokasi File</h3>";
$target = __DIR__ . '/app/lib/Midtrans/Config.php';

echo "Mencari file di: " . $target . "<br><br>";

if (file_exists($target)) {
    echo "<b style='color:green'>KETEMU! File ada.</b>";
} else {
    echo "<b style='color:red'>GAGAL! File tidak ditemukan.</b><br>";
    echo "Cek folder 'app/lib':<br>";
    // Scan folder app/lib untuk melihat isinya
    $dir = __DIR__ . '/app/lib';
    if (is_dir($dir)) {
        $files = scandir($dir);
        echo "<pre>"; print_r($files); echo "</pre>";
    } else {
        echo "Folder 'app/lib' juga tidak ditemukan!";
    }
}
?>