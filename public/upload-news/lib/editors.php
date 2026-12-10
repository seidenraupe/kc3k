<?php
declare(strict_types=1);

function editors_dir(): string
{
    return dirname(__DIR__) . '/var';
}

function editors_path(): string
{
    return editors_dir() . '/editors.json';
}

/** @return array<string, array{admin: bool}> */
function editors_seed(): array
{
    return [
        't.huggenberg@gmail.com' => ['admin' => true],
        'thomas.giger@cloud-7.net' => ['admin' => true],
        'nicole.straehl@cloud-7.net' => ['admin' => true],
    ];
}

function editors_normalize(string $email): string
{
    return strtolower(trim($email));
}

/** @return array<string, array{admin: bool}> */
function editors_load(): array
{
    $path = editors_path();
    if (!is_file($path)) {
        $seed = editors_seed();
        editors_save($seed);
        return $seed;
    }
    $raw = file_get_contents($path);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        throw new RuntimeException('Die Zugriffsliste ist beschädigt.');
    }
    $users = [];
    foreach ($data as $email => $row) {
        if (!is_string($email) || !is_array($row)) {
            continue;
        }
        $users[editors_normalize($email)] = ['admin' => !empty($row['admin'])];
    }
    if ($users === []) {
        throw new RuntimeException('Die Zugriffsliste ist leer.');
    }
    return $users;
}

/** @param array<string, array{admin: bool}> $users */
function editors_save(array $users): void
{
    $dir = editors_dir();
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Zugriffsordner konnte nicht erstellt werden.');
    }
    ksort($users);
    $json = json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('Zugriffsliste konnte nicht gespeichert werden.');
    }
    $path = editors_path();
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        throw new RuntimeException('Zugriffsliste konnte nicht geöffnet werden.');
    }
    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('Zugriffsliste ist gesperrt.');
        }
        ftruncate($handle, 0);
        rewind($handle);
        if (fwrite($handle, $json . "\n") === false) {
            throw new RuntimeException('Zugriffsliste konnte nicht geschrieben werden.');
        }
        fflush($handle);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function editors_admin_count(array $users): int
{
    $count = 0;
    foreach ($users as $row) {
        if (!empty($row['admin'])) {
            $count++;
        }
    }
    return $count;
}

function editors_add(string $email, bool $admin): void
{
    $email = editors_normalize($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Bitte eine gültige E-Mail-Adresse eintragen.');
    }
    $users = editors_load();
    $users[$email] = ['admin' => $admin];
    editors_save($users);
}

function editors_remove(string $email, string $actor): void
{
    $email = editors_normalize($email);
    $users = editors_load();
    if (!isset($users[$email])) {
        throw new RuntimeException('Diese Adresse ist nicht freigeschaltet.');
    }
    $wasAdmin = !empty($users[$email]['admin']);
    unset($users[$email]);
    if ($users === []) {
        throw new RuntimeException('Der letzte Zugriff kann nicht gelöscht werden.');
    }
    if ($wasAdmin && editors_admin_count($users) < 1) {
        throw new RuntimeException('Mindestens eine Adresse muss Zugriffe verwalten dürfen.');
    }
    editors_save($users);
    unset($actor);
}
