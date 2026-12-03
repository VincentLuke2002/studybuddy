<?php
require_once __DIR__ . '/db.php';

function store_uploaded_file(array $file, int $ownerId, string $purpose, array $allowedTypes, int $maxBytes): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The file could not be uploaded.');
    }
    if (!is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new RuntimeException('Invalid upload.');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        throw new RuntimeException('The file is empty or larger than allowed.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!$mime || !isset($allowedTypes[$mime])) {
        throw new RuntimeException('That file type is not supported.');
    }
    if (str_starts_with($mime, 'image/')) {
        $dimensions = @getimagesize($file['tmp_name']);
        if (!$dimensions || $dimensions[0] > 4096 || $dimensions[1] > 4096 || $dimensions[0] * $dimensions[1] > 16000000) {
            throw new RuntimeException('Images must be valid and no larger than 4096 pixels per side or 16 megapixels.');
        }
    }

    $originalName = clean_text(basename((string) ($file['name'] ?? 'upload')), 255);
    if (FILE_STORAGE_DRIVER === 'database') {
        $content = file_get_contents($file['tmp_name']);
        if ($content === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        $stmt = db()->prepare('INSERT INTO stored_files (owner_id, purpose, original_name, mime_type, file_size, content) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bindValue(1, $ownerId, PDO::PARAM_INT);
        $stmt->bindValue(2, $purpose);
        $stmt->bindValue(3, $originalName);
        $stmt->bindValue(4, $mime);
        $stmt->bindValue(5, $size, PDO::PARAM_INT);
        $stmt->bindValue(6, $content, PDO::PARAM_LOB);
        $stmt->execute();
        $id = (int) db()->lastInsertId();
        return ['path' => 'file.php?id=' . $id, 'name' => $originalName, 'mime' => $mime, 'size' => $size];
    }

    $folder = $purpose === 'avatar' ? 'avatars' : 'messages';
    $directory = dirname(__DIR__) . '/uploads/' . $folder;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Upload storage is unavailable.');
    }

    $filename = bin2hex(random_bytes(20)) . '.' . $allowedTypes[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) {
        throw new RuntimeException('The file could not be saved.');
    }

    return ['path' => 'uploads/' . $folder . '/' . $filename, 'name' => $originalName, 'mime' => $mime, 'size' => $size];
}

function delete_stored_file(string $path): void
{
    if (preg_match('/^file\.php\?id=(\d+)$/', $path, $match)) {
        db()->prepare('DELETE FROM stored_files WHERE id = ?')->execute([(int) $match[1]]);
        return;
    }

    $uploads = realpath(dirname(__DIR__) . '/uploads');
    $file = realpath(dirname(__DIR__) . '/' . ltrim($path, '/\\'));
    if ($uploads && $file && str_starts_with($file, $uploads . DIRECTORY_SEPARATOR) && is_file($file)) {
        unlink($file);
    }
}
