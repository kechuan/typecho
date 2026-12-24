<?php
include 'common.php';
$user->pass('contributor');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$baseDir = '/mnt/filebroswer/blog-pictures';
$exts = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg'];
$items = [];

if (is_dir($baseDir)) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if (!$file->isFile()) continue;
        $ext = strtolower($file->getExtension());
        if (!in_array($ext, $exts, true)) continue;
        $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($baseDir))), '/');
        $segments = array_map('rawurlencode', explode('/', $rel));
        $items[] = [
            'name' => $rel,
            'url' => '/blog-pictures/' . implode('/', $segments),
            'mtime' => $file->getMTime(),
            'size' => $file->getSize(),
        ];
    }
}

usort($items, function ($a, $b) {
    return $b['mtime'] <=> $a['mtime'];
});

echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
