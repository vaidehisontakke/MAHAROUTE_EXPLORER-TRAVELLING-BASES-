<?php
require 'includes/db.php';
require 'includes/image_helper.php';

$stmt = $pdo->query("SELECT id, place_name, image FROM tourist_places");
$places = $stmt->fetchAll();
$updated = 0;

foreach ($places as $p) {
    if (!$p['place_name']) continue;
    $newImage = generate_place_image_path($p['place_name']);
    if ($p['image'] !== $newImage) {
        $updateStmt = $pdo->prepare("UPDATE tourist_places SET image = ? WHERE id = ?");
        $updateStmt->execute([$newImage, $p['id']]);
        $updated++;
        echo "Updated {$p['place_name']}: {$p['image']} -> $newImage\n";
    }
}

echo "Total updated: $updated\n";
