<?php
declare(strict_types=1);

function news_paths(string $root): array
{
    return [
        'json' => $root . '/data/news.json',
        'pdfDir' => $root . '/documents/news',
    ];
}

function news_read(string $jsonPath): array
{
    if (!is_file($jsonPath)) {
        return [];
    }
    $raw = file_get_contents($jsonPath);
    if ($raw === false) {
        throw new RuntimeException('news.json konnte nicht gelesen werden.');
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('news.json ist ungültig.');
    }
    return $data;
}

function news_write(string $jsonPath, array $items): void
{
    usort($items, static function (array $a, array $b): int {
        $da = $a['sortDate'] ?? '';
        $db = $b['sortDate'] ?? '';
        if ($da !== $db) {
            return strcmp($db, $da);
        }
        return strcmp($b['title'] ?? '', $a['title'] ?? '');
    });
    $json = json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('News konnten nicht serialisiert werden.');
    }
    $json .= "\n";
    if (file_put_contents($jsonPath, $json, LOCK_EX) === false) {
        throw new RuntimeException('news.json konnte nicht gespeichert werden.');
    }
}

function news_add_issue(
    string $root,
    string $title,
    string $dateLabel,
    string $sortDate,
    string $excerpt,
    string $section,
    string $tmpPdfPath,
    string $originalName,
): array {
    $paths = news_paths($root);
    if (!is_dir($paths['pdfDir']) && !mkdir($paths['pdfDir'], 0755, true) && !is_dir($paths['pdfDir'])) {
        throw new RuntimeException('PDF-Ordner konnte nicht erstellt werden.');
    }
    $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($title));
    $slug = trim($slug ?? 'ausgabe', '-');
    $filename = $slug . '-' . $sortDate . '.pdf';
    $dest = $paths['pdfDir'] . '/' . $filename;
    if (!move_uploaded_file($tmpPdfPath, $dest)) {
        throw new RuntimeException('PDF konnte nicht gespeichert werden.');
    }
    $items = news_read($paths['json']);
    $allowed = ['news', 'journal'];
    if (!in_array($section, $allowed, true)) {
        $section = 'journal';
    }
    array_unshift($items, [
        'title' => $title,
        'date' => $dateLabel,
        'sortDate' => $sortDate,
        'excerpt' => $excerpt,
        'url' => './documents/news/' . $filename,
        'external' => false,
        'section' => $section,
    ]);
    news_write($paths['json'], $items);
    return ['filename' => $filename, 'count' => count($items)];
}

function news_add_live_issue(
    string $root,
    string $title,
    string $dateLabel,
    string $sortDate,
    string $excerpt,
    string $section,
    string $tmpPdfPath,
    string $originalName,
): array {
    unset($originalName);
    $paths = news_paths($root);
    if (!is_dir($paths['pdfDir']) && !mkdir($paths['pdfDir'], 0755, true) && !is_dir($paths['pdfDir'])) {
        throw new RuntimeException('PDF-Ordner konnte nicht erstellt werden.');
    }
    $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($title));
    $slug = trim($slug ?? 'ausgabe', '-');
    if ($slug === '') {
        $slug = 'ausgabe';
    }
    $filename = $slug . '-' . $sortDate . '.pdf';
    $dest = $paths['pdfDir'] . '/' . $filename;
    if (is_file($dest)) {
        unlink($dest);
    }
    if (!move_uploaded_file($tmpPdfPath, $dest)) {
        throw new RuntimeException('PDF konnte nicht gespeichert werden.');
    }
    $jsonPath = $root . '/data/news-uploads.json';
    $items = is_file($jsonPath) ? news_read($jsonPath) : [];
    $allowed = ['news', 'journal'];
    if (!in_array($section, $allowed, true)) {
        $section = 'journal';
    }
    $url = './documents/news/' . $filename;
    $items = array_values(array_filter($items, static function ($item) use ($url): bool {
        return is_array($item) && ($item['url'] ?? '') !== $url;
    }));
    array_unshift($items, [
        'title' => $title,
        'date' => $dateLabel,
        'sortDate' => $sortDate,
        'excerpt' => $excerpt,
        'url' => $url,
        'external' => false,
        'section' => $section,
    ]);
    news_write($jsonPath, $items);
    return ['filename' => $filename, 'count' => count($items)];
}

/** @return array{sort: string, label: string} */
function news_today_zurich(): array
{
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Zurich'));
    $months = [
        1 => 'Januar',
        2 => 'Februar',
        3 => 'März',
        4 => 'April',
        5 => 'Mai',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'August',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Dezember',
    ];
    $month = $months[(int) $now->format('n')];
    return [
        'sort' => $now->format('Y-m-d'),
        'label' => $now->format('j') . '. ' . $month . ' ' . $now->format('Y'),
    ];
}

/** @return list<array<string, mixed>> */
function news_recent_journal(string $root, int $limit = 3): array
{
    $paths = news_paths($root);
    $items = news_read($paths['json']);
    $livePath = $root . '/data/news-uploads.json';
    if (is_file($livePath)) {
        foreach (news_read($livePath) as $item) {
            if (is_array($item)) {
                $items[] = $item;
            }
        }
    }
    $byUrl = [];
    foreach ($items as $item) {
        if (!is_array($item) || ($item['section'] ?? '') !== 'journal') {
            continue;
        }
        $url = (string) ($item['url'] ?? '');
        if ($url === '') {
            continue;
        }
        $byUrl[$url] = $item;
    }
    $journal = array_values($byUrl);
    usort($journal, static function (array $a, array $b): int {
        $cmp = strcmp((string) ($b['sortDate'] ?? ''), (string) ($a['sortDate'] ?? ''));
        return $cmp !== 0 ? $cmp : strcmp((string) ($b['title'] ?? ''), (string) ($a['title'] ?? ''));
    });
    return array_slice($journal, 0, $limit);
}

/** @return list<array<string, mixed>> */
function news_live_issues(string $root): array
{
    $jsonPath = $root . '/data/news-uploads.json';
    if (!is_file($jsonPath)) {
        return [];
    }
    $items = [];
    foreach (news_read($jsonPath) as $item) {
        if (is_array($item)) {
            $items[] = $item;
        }
    }
    return $items;
}

function news_delete_live_issue(string $root, string $url): string
{
    if (!preg_match('#^\./documents/news/[a-z0-9.-]+\.pdf$#', $url)) {
        throw new RuntimeException('Ungültiger Eintrag.');
    }
    $jsonPath = $root . '/data/news-uploads.json';
    $items = is_file($jsonPath) ? news_read($jsonPath) : [];
    $found = false;
    $title = $url;
    $kept = [];
    foreach ($items as $item) {
        if (is_array($item) && ($item['url'] ?? '') === $url) {
            $found = true;
            $title = (string) ($item['title'] ?? $url);
            continue;
        }
        $kept[] = $item;
    }
    if (!$found) {
        throw new RuntimeException('Diese Ausgabe wurde nicht über das Formular hochgeladen und kann hier nicht gelöscht werden.');
    }
    news_write($jsonPath, $kept);

    $stillUsed = false;
    foreach (news_read(news_paths($root)['json']) as $item) {
        if (is_array($item) && ($item['url'] ?? '') === $url) {
            $stillUsed = true;
            break;
        }
    }
    if (!$stillUsed) {
        $dir = realpath($root . '/documents/news');
        $file = realpath($root . '/' . substr($url, 2));
        if ($dir && $file && str_starts_with($file, $dir . DIRECTORY_SEPARATOR) && is_file($file)) {
            unlink($file);
        }
    }
    return $title;
}
