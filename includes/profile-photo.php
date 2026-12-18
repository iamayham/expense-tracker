<?php
declare(strict_types=1);

function profilePhotoMimeTypes(): array
{
    return ['image/jpeg', 'image/png', 'image/webp'];
}

function ensureProfilePhotoTable(): void
{
    if (schemaChecked('profile-photos')) {
        return;
    }

    db()->exec(
        'CREATE TABLE IF NOT EXISTS account_profile_photos (
            user_id INT UNSIGNED NOT NULL PRIMARY KEY,
            version CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            mime_type VARCHAR(40) NOT NULL,
            file_data MEDIUMBLOB NOT NULL,
            CONSTRAINT fk_profile_photo_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB'
    );
    markSchemaChecked('profile-photos');
}

function readProfilePhotoUpload(array $file): array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return ['error' => t('Choose a photo no larger than 2 MB.')];
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
        return ['error' => t('Choose a photo to upload.')];
    }

    $path = $file['tmp_name'];
    $size = filesize($path);
    if ($size === false || $size > 2 * 1024 * 1024) {
        return ['error' => t('Choose a photo no larger than 2 MB.')];
    }

    $image = @getimagesize($path);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!$image || $mime !== $image['mime'] || !in_array($mime, profilePhotoMimeTypes(), true)) {
        return ['error' => t('Choose a JPG, PNG, or WebP image.')];
    }
    if ($image[0] < 1 || $image[1] < 1 || $image[0] * $image[1] > 25000000) {
        return ['error' => t('Choose a photo with fewer than 25 megapixels.')];
    }

    $data = file_get_contents($path);
    return $data === false ? ['error' => t('Could not save the profile photo. Please try again.')] : ['mime' => $mime, 'data' => $data];
}

function updateProfilePhotoForUser(int $userId, ?array $file): array
{
    if (isDemoUser()) {
        return ['success' => false, 'errors' => [t('Profile photos are available on personal accounts only.')]];
    }

    $photo = $file !== null ? readProfilePhotoUpload($file) : null;
    if ($photo !== null && isset($photo['error'])) {
        return ['success' => false, 'errors' => [$photo['error']]];
    }

    $pdo = db();
    try {
        ensureProfilePhotoTable();
        $pdo->beginTransaction();
        // Serialize changes per account; file and user pointer change together.
        $user = $pdo->prepare('SELECT id FROM users WHERE id = :id FOR UPDATE');
        $user->execute(['id' => $userId]);
        if (!$user->fetchColumn()) {
            throw new RuntimeException('Profile account not found');
        }
        $user->closeCursor();
        $delete = $pdo->prepare('DELETE FROM account_profile_photos WHERE user_id = :id');
        $delete->execute(['id' => $userId]);
        $avatarUrl = '';
        if ($photo !== null) {
            $version = bin2hex(random_bytes(16));
            $upload = $pdo->prepare('INSERT INTO account_profile_photos (user_id, version, mime_type, file_data) VALUES (:id, :version, :mime, :data)');
            $upload->bindValue(':id', $userId, PDO::PARAM_INT);
            $upload->bindValue(':version', $version);
            $upload->bindValue(':mime', $photo['mime']);
            $upload->bindValue(':data', $photo['data'], PDO::PARAM_LOB);
            $upload->execute();
            $avatarUrl = url('api/profile-photo.php?v=' . $version);
        }
        $save = $pdo->prepare('UPDATE users SET avatar_url = :avatar WHERE id = :id');
        $save->execute(['avatar' => $avatarUrl !== '' ? $avatarUrl : null, 'id' => $userId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Profile photo update failed: ' . get_class($exception));
        return ['success' => false, 'errors' => [t('Could not save the profile photo. Please try again.')]];
    }
    $_SESSION['user_avatar_url'] = $avatarUrl;

    return ['success' => true, 'message' => t($photo !== null ? 'Profile photo saved.' : 'Profile photo removed.')];
}
