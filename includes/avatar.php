<?php
declare(strict_types=1);

/** Render decorative initials immediately and reveal a photo only after it loads. */
function profileAvatar(string $name, string $avatarUrl, string $className): string
{
    $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = '';
    foreach (array_slice($words, 0, 2) as $word) {
        $initials .= mb_substr($word, 0, 1, 'UTF-8');
    }
    $initials = $initials !== '' ? mb_strtoupper($initials, 'UTF-8') : '•';

    $html = '<span class="' . e($className) . '" data-avatar aria-hidden="true">';
    if ($avatarUrl !== '') {
        $html .= '<img data-avatar-image hidden src="' . e($avatarUrl) . '" alt="" decoding="async">';
    }

    return $html . '<span data-avatar-initials>' . e($initials) . '</span></span>';
}
