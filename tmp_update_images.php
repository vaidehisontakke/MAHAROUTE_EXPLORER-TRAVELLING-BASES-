<?php
require 'c:/xampp/htdocs/MahaRouteExplorer/includes/db.php';
require 'c:/xampp/htdocs/MahaRouteExplorer/includes/image_helper.php';

$stmt = $pdo->query("SELECT id, place_name FROM tourist_places");
$places = $stmt->fetchAll(PDO::FETCH_ASSOC);

$updateStmt = $pdo->prepare("UPDATE tourist_places SET image = ? WHERE id = ?");

$count = 0;
foreach ($places as $place) {
    if (empty($place['place_name'])) continue;
    $new_image = generate_place_image_path($place['place_name']);
    $updateStmt->execute([$new_image, $place['id']]);
    $count++;
}
echo "Image paths updated for " . $count . " places.\n";
