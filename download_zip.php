<?php
/**
 * download_zip.php
 * Packages the entire MahaRouteExplorer project into a zip file.
 *
 * Usage:
 * - Direct download in browser: http://localhost/MahaRouteExplorer/download_zip.php
 * - Create zip on disk: http://localhost/MahaRouteExplorer/download_zip.php?create_only=1
 */
ini_set('memory_limit', '512M');
set_time_limit(300);

$rootDir = __DIR__;
$zipFileName = 'MahaRouteExplorer.zip';
$zipFilePath = $rootDir . DIRECTORY_SEPARATOR . $zipFileName;

// Excluded files & folders
$excludeNames = [
    $zipFileName,
    '.git',
    '.github',
    '.vscode',
    '.idea',
    'download_zip.php'
];

$success = false;

if (class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
        $dirIterator = new RecursiveDirectoryIterator($rootDir, RecursiveDirectoryIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($dirIterator, RecursiveIteratorIterator::SELF_FIRST);

        foreach ($files as $file) {
            $filePath = $file->getRealPath();
            $relativePath = substr($filePath, strlen($rootDir) + 1);

            // Check if file/dir should be skipped
            $skip = false;
            foreach ($excludeNames as $ex) {
                if (strpos($relativePath, $ex) === 0 || basename($filePath) === $ex) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) continue;

            $normalizedRelative = str_replace('\\', '/', $relativePath);

            if ($file->isDir()) {
                $zip->addEmptyDir($normalizedRelative);
            } elseif ($file->isFile()) {
                $zip->addFile($filePath, $normalizedRelative);
            }
        }
        $zip->close();
        $success = file_exists($zipFilePath) && filesize($zipFilePath) > 0;
    }
}

// Fallback if ZipArchive is unavailable
if (!$success) {
    function buildZipFromDirectory($source, $destination, $excludeNames) {
        $zipData = '';
        $ctrlDir = '';
        $offset = 0;
        $entries = 0;

        $dirIterator = new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($dirIterator, RecursiveIteratorIterator::SELF_FIRST);

        foreach ($files as $file) {
            $filePath = $file->getRealPath();
            $relativePath = substr($filePath, strlen($source) + 1);

            $skip = false;
            foreach ($excludeNames as $ex) {
                if (strpos($relativePath, $ex) === 0 || basename($filePath) === $ex) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) continue;

            $normalizedPath = str_replace('\\', '/', $relativePath);
            if ($file->isDir()) {
                $normalizedPath .= '/';
                $data = '';
            } else {
                $data = file_get_contents($filePath);
            }

            $size = strlen($data);
            $crc = crc32($data);
            $compressed = gzdeflate($data);
            $cSize = strlen($compressed);

            // Local file header
            $header = "\x50\x4b\x03\x04";
            $header .= "\x14\x00"; // version needed to extract
            $header .= "\x00\x00"; // general purpose bit flag
            $header .= "\x08\x00"; // compression method (deflate)
            $header .= "\x00\x00\x00\x00"; // last mod file time and date
            $header .= pack('V', $crc);
            $header .= pack('V', $cSize);
            $header .= pack('V', $size);
            $header .= pack('v', strlen($normalizedPath)); // file name length
            $header .= pack('v', 0); // extra field length
            $header .= $normalizedPath;

            $zipData .= $header . $compressed;

            // Central directory entry
            $cdRecord = "\x50\x4b\x01\x02";
            $cdRecord .= "\x00\x00"; // version made by
            $cdRecord .= "\x14\x00"; // version needed to extract
            $cdRecord .= "\x00\x00"; // general purpose bit flag
            $cdRecord .= "\x08\x00"; // compression method
            $cdRecord .= "\x00\x00\x00\x00"; // last mod file time & date
            $cdRecord .= pack('V', $crc);
            $cdRecord .= pack('V', $cSize);
            $cdRecord .= pack('V', $size);
            $cdRecord .= pack('v', strlen($normalizedPath));
            $cdRecord .= pack('v', 0); // extra field length
            $cdRecord .= pack('v', 0); // file comment length
            $cdRecord .= pack('v', 0); // disk number start
            $cdRecord .= pack('v', 0); // internal file attributes
            $cdRecord .= pack('V', 32); // external file attributes
            $cdRecord .= pack('V', $offset); // relative offset of local header
            $cdRecord .= $normalizedPath;

            $ctrlDir .= $cdRecord;
            $offset = strlen($zipData);
            $entries++;
        }

        // End of central directory record
        $eod = "\x50\x4b\x05\x06";
        $eod .= "\x00\x00"; // number of this disk
        $eod .= "\x00\x00"; // number of the disk with the start of central directory
        $eod .= pack('v', $entries); // total number of entries in central directory on this disk
        $eod .= pack('v', $entries); // total number of entries in central directory
        $eod .= pack('V', strlen($ctrlDir)); // size of central directory
        $eod .= pack('V', strlen($zipData)); // offset of start of central directory
        $eod .= "\x00\x00"; // zipfile comment length

        return file_put_contents($destination, $zipData . $ctrlDir . $eod) !== false;
    }

    $success = buildZipFromDirectory($rootDir, $zipFilePath, $excludeNames);
}

if ($success && file_exists($zipFilePath)) {
    $fileSizeMB = round(filesize($zipFilePath) / (1024 * 1024), 2);

    if (isset($_GET['create_only'])) {
        header('Content-Type: text/plain');
        echo "SUCCESS: Zip file created successfully at {$zipFilePath} ({$fileSizeMB} MB)";
        exit;
    }

    // Trigger direct browser download
    header('Content-Description: File Transfer');
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $zipFileName . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
    header('Pragma: public');
    header('Content-Length: ' . filesize($zipFilePath));
    flush();
    readfile($zipFilePath);
    exit;
} else {
    http_response_code(500);
    echo "Error: Failed to create ZIP archive.";
}
