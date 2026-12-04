<?php
require_once __DIR__ . '/../auth.php';
requireRole('admin');
// Safe, read-only export of uploaded images. Do not serve arbitrary disk files.
if (!class_exists('ZipArchive')) {
    http_response_code(503);
    exit('PHP Zip extension is unavailable. Back up uploads/articles and uploads/trainer_profiles manually.');
}
$tempFile = tempnam(sys_get_temp_dir(), 'afgym_images_');
if ($tempFile === false) { http_response_code(503); exit('Unable to prepare image backup.'); }
$zip = new ZipArchive();
if ($zip->open($tempFile, ZipArchive::OVERWRITE) !== true) {
    @unlink($tempFile); http_response_code(503); exit('Unable to create ZIP backup.');
}
$bytes=0; $total=0;
foreach (['articles', 'trainer_profiles'] as $folder) {
    $dir = __DIR__ . '/../uploads/' . $folder;
    if (!is_dir($dir)) continue;
    foreach (new DirectoryIterator($dir) as $entry) {
        if (!$entry->isFile() || $entry->isLink()) continue;
        $name = $entry->getFilename();
        if (!preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $name)) continue;
        $size = $entry->getSize();
        if ($size < 1 || $size > 2 * 1024 * 1024) continue;
        $bytes += $size; $total++;
        if ($bytes > 100 * 1024 * 1024 || $total > 1000) {
            $zip->close(); @unlink($tempFile); http_response_code(413); exit('Image backup exceeds 100 MB or 1000 photos. Back up the uploads folder manually.');
        }
        $zip->addFile($entry->getPathname(), 'uploads/' . $folder . '/' . $name);
    }
}
$zip->addFromString('README.txt', "AF Gym image backup\r\nExtract the uploads folder into the same AF Gym project folder, preserving existing data.\r\nBack up your MySQL database separately.\r\n");
$zip->close();
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="AF_Gym_Images_Backup_' . date('Ymd_His') . '.zip"');
header('Content-Length: ' . filesize($tempFile));
header('Cache-Control: no-store, private');
readfile($tempFile);
@unlink($tempFile);
exit;
