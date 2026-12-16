<?php

namespace App\Support;

/** Đọc mã video từ các dạng link YouTube thường gặp; chỉ mã này được dùng để nhúng trình phát. */
final class YouTube
{
    private const ID = '[A-Za-z0-9_-]{11}';

    /** Dạng link được lưu trong cơ sở dữ liệu. */
    public const WATCH_URL_PATTERN = '#^https://www\.youtube\.com/watch\?v='.self::ID.'$#D';

    public static function videoId(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $parts = parse_url(preg_match('#^https?://#i', $url) ? $url : "https://$url");

        if ($parts === false) {
            return null;
        }

        $path = trim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);

        $id = match (preg_replace('#^(www\.|m\.)#', '', strtolower($parts['host'] ?? ''))) {
            'youtu.be' => $path,
            'youtube.com', 'youtube-nocookie.com' => $path === 'watch'
                ? ($query['v'] ?? null)
                : (preg_match('#^(?:embed|shorts|live)/([^/]+)$#', $path, $matches) ? $matches[1] : null),
            default => null,
        };

        return is_string($id) && preg_match('#^'.self::ID.'$#D', $id) ? $id : null;
    }

    public static function watchUrl(string $id): string
    {
        return "https://www.youtube.com/watch?v=$id";
    }
}
