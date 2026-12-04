<?php
/**
 * Shared trainer avatar helpers.
 * Stored paths are site-root-relative, e.g. uploads/trainer_profiles/abcdef.jpg.
 */

function trainerAvatarPath($path): ?string
{
    if (!is_string($path) || !preg_match('~\Auploads/trainer_profiles/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $path)) {
        return null;
    }

    $absolutePath = __DIR__ . '/' . $path;
    return is_file($absolutePath) ? $path : null;
}

/**
 * Return a newly uploaded safe relative path, or null if no file was chosen.
 * On an invalid upload, write a user-facing message to $error and return null.
 */
function uploadTrainerAvatar(?array $file, string &$error): ?string
{
    if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (!isset($file['error']) || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Avatar upload failed. Please choose a JPG, PNG or WebP image under 2 MB.';
        return null;
    }

    $tmp = $file['tmp_name'] ?? null;
    $size = $file['size'] ?? null;
    if (!is_string($tmp) || !is_uploaded_file($tmp) || !is_int($size) || $size <= 0 || $size > 2 * 1024 * 1024) {
        $error = 'Avatar must be a valid image smaller than 2 MB.';
        return null;
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $dimensions = @getimagesize($tmp);
    if (!is_string($mime) || !isset($allowed[$mime]) || $dimensions === false ||
        ($dimensions['mime'] ?? '') !== $mime ||
        $dimensions[0] < 80 || $dimensions[1] < 80 ||
        $dimensions[0] > 7000 || $dimensions[1] > 7000) {
        $error = 'Please upload a JPG, PNG or WebP photo (80–7000 pixels per side).';
        return null;
    }

    $folder = __DIR__ . '/uploads/trainer_profiles';
    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
        $error = 'Could not create the avatar upload folder.';
        return null;
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $destination = $folder . '/' . $filename;
    if (!move_uploaded_file($tmp, $destination)) {
        $error = 'Could not save the avatar. Check folder write permissions.';
        return null;
    }

    return 'uploads/trainer_profiles/' . $filename;
}

function deleteTrainerAvatar(?string $path): void
{
    // Only manage generated avatars in our own upload folder.
    $safePath = trainerAvatarPath($path);
    if ($safePath !== null) {
        @unlink(__DIR__ . '/' . $safePath);
    }
}
