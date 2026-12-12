<?php
declare(strict_types=1);

require dirname(__DIR__) . '/upload/lib/news-store.php';
require __DIR__ . '/lib/editors.php';

session_name('kc3k_upload_news');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'cookie_secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
]);

$step = 'login';
$error = '';
$message = '';
$siteRoot = dirname(__DIR__);

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        throw new RuntimeException('Sitzung abgelaufen. Bitte erneut anmelden.');
    }
}

function rate_path(): string
{
    return editors_dir() . '/rate-limit.json';
}

function rate_hit(string $key, int $limit, int $windowSeconds): void
{
    $dir = editors_dir();
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Zugriffsordner konnte nicht erstellt werden.');
    }
    $path = rate_path();
    $handle = fopen($path, 'c+');
    if ($handle === false) {
        throw new RuntimeException('Anmeldelimit konnte nicht geprüft werden.');
    }
    try {
        if (!flock($handle, LOCK_EX)) {
            throw new RuntimeException('Anmeldelimit ist gerade belegt.');
        }
        $raw = stream_get_contents($handle);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($data)) {
            $data = [];
        }
        $now = time();
        $hits = [];
        foreach ($data[$key] ?? [] as $stamp) {
            if (is_int($stamp) && $stamp > $now - $windowSeconds) {
                $hits[] = $stamp;
            }
        }
        if (count($hits) >= $limit) {
            throw new RuntimeException('Zu viele Versuche. Bitte einige Minuten warten.');
        }
        $hits[] = $now;
        $data[$key] = $hits;
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($data) ?: '{}');
        fflush($handle);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function send_login_code(string $email, string $code): void
{
    $subject = 'KC3K Anmeldecode';
    $body = "Dein Anmeldecode für https://kc3k.ch/upload-news lautet:\n\n{$code}\n\nEr ist 10 Minuten gültig. Wenn du den Code nicht angefordert hast, ignoriere diese Nachricht.\n";
    $headers = [
        'From: Karate-Club 3K <info@kc3k.ch>',
        'Reply-To: info@kc3k.ch',
        'Content-Type: text/plain; charset=UTF-8',
        'MIME-Version: 1.0',
    ];
    $ok = mail($email, $subject, $body, implode("\r\n", $headers), '-finfo@kc3k.ch');
    if (!$ok) {
        $ok = mail($email, $subject, $body, implode("\r\n", $headers));
    }
    if (!$ok) {
        throw new RuntimeException('Der Code konnte nicht per E-Mail gesendet werden. Bitte den Mailversand auf dem Server prüfen.');
    }
}

function clear_login(): void
{
    unset($_SESSION['pending_email'], $_SESSION['code_hash'], $_SESSION['code_expires'], $_SESSION['code_attempts'], $_SESSION['editor'], $_SESSION['admin']);
}

if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: ./');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        csrf_check();
        $action = (string) ($_POST['action'] ?? '');
        $users = editors_load();

        if ($action === 'request_code') {
            $email = editors_normalize((string) ($_POST['email'] ?? ''));
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0');
            rate_hit('ip:' . $ip, 8, 3600);
            rate_hit('mail:' . $email, 3, 600);
            if (!isset($users[$email])) {
                throw new RuntimeException('Diese E-Mail-Adresse ist nicht freigeschaltet.');
            }
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            send_login_code($email, $code);
            session_regenerate_id(true);
            $_SESSION['pending_email'] = $email;
            $_SESSION['code_hash'] = password_hash($code, PASSWORD_DEFAULT);
            $_SESSION['code_expires'] = time() + 600;
            $_SESSION['code_attempts'] = 0;
            unset($_SESSION['editor'], $_SESSION['admin']);
            $message = 'Wir haben einen 6-stelligen Code an ' . $email . ' geschickt.';
        } elseif ($action === 'verify_code') {
            $email = $_SESSION['pending_email'] ?? '';
            $hash = $_SESSION['code_hash'] ?? '';
            $expires = (int) ($_SESSION['code_expires'] ?? 0);
            $attempts = (int) ($_SESSION['code_attempts'] ?? 0);
            if (!is_string($email) || !is_string($hash) || $hash === '' || !isset($users[$email])) {
                throw new RuntimeException('Bitte zuerst einen Code anfordern.');
            }
            if ($expires < time()) {
                throw new RuntimeException('Der Code ist abgelaufen. Bitte einen neuen anfordern.');
            }
            if ($attempts >= 5) {
                throw new RuntimeException('Zu viele falsche Codes. Bitte einen neuen anfordern.');
            }
            $code = preg_replace('/\s+/', '', (string) ($_POST['code'] ?? '')) ?? '';
            $_SESSION['code_attempts'] = $attempts + 1;
            if (!password_verify($code, $hash)) {
                throw new RuntimeException('Der Code ist ungültig.');
            }
            session_regenerate_id(true);
            $_SESSION['editor'] = $email;
            $_SESSION['admin'] = !empty($users[$email]['admin']);
            unset($_SESSION['pending_email'], $_SESSION['code_hash'], $_SESSION['code_expires'], $_SESSION['code_attempts']);
            $message = 'Angemeldet. Du kannst eine Ausgabe veröffentlichen.';
        } elseif ($action === 'upload') {
            $email = $_SESSION['editor'] ?? '';
            if (!is_string($email) || !isset($users[$email])) {
                throw new RuntimeException('Bitte zuerst anmelden.');
            }
            $title = trim((string) ($_POST['title'] ?? ''));
            $excerpt = trim((string) ($_POST['excerpt'] ?? ''));
            $today = news_today_zurich();
            $dateLabel = $today['label'];
            $sortDate = $today['sort'];
            if ($title === '' || $excerpt === '') {
                throw new RuntimeException('Bitte Titel, Kurztext und PDF ausfüllen.');
            }
            if (empty($_FILES['pdf']) || !is_array($_FILES['pdf'])) {
                throw new RuntimeException('Bitte eine PDF-Datei wählen.');
            }
            $file = $_FILES['pdf'];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Upload fehlgeschlagen.');
            }
            if (($file['size'] ?? 0) > 20 * 1024 * 1024) {
                throw new RuntimeException('PDF ist grösser als 20 MB.');
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
            if ($mime !== 'application/pdf') {
                throw new RuntimeException('Nur PDF-Dateien sind erlaubt.');
            }
            $result = news_add_live_issue(
                $siteRoot,
                $title,
                $dateLabel,
                $sortDate,
                $excerpt,
                'journal',
                (string) $file['tmp_name'],
                (string) ($file['name'] ?? 'news.pdf'),
            );
            $message = 'Ausgabe veröffentlicht: ' . $result['filename'] . '. Sie erscheint auf der News-Seite nach dem Neuladen.';
        } elseif ($action === 'delete') {
            $email = $_SESSION['editor'] ?? '';
            if (!is_string($email) || !isset($users[$email])) {
                throw new RuntimeException('Bitte zuerst anmelden.');
            }
            $title = news_delete_live_issue($siteRoot, (string) ($_POST['url'] ?? ''));
            $message = 'Gelöscht: ' . $title . '.';
        } elseif ($action === 'add_editor' || $action === 'remove_editor') {
            $email = $_SESSION['editor'] ?? '';
            if (!is_string($email) || empty($_SESSION['admin']) || empty($users[$email]['admin'])) {
                throw new RuntimeException('Nur freigeschaltete Verwalter dürfen Zugriffe ändern.');
            }
            if ($action === 'add_editor') {
                editors_add((string) ($_POST['new_email'] ?? ''), !empty($_POST['new_admin']));
                $message = 'Zugriff gespeichert.';
            } else {
                $target = editors_normalize((string) ($_POST['target_email'] ?? ''));
                editors_remove($target, $email);
                if ($target === $email) {
                    clear_login();
                    $message = 'Dein Zugriff wurde entfernt.';
                } else {
                    $message = 'Zugriff entfernt.';
                }
            }
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$users = [];
try {
    $users = editors_load();
} catch (Throwable $e) {
    $error = $error !== '' ? $error : $e->getMessage();
}

$editor = $_SESSION['editor'] ?? '';
$loggedIn = is_string($editor) && $editor !== '' && isset($users[$editor]);
$isAdmin = $loggedIn && !empty($users[$editor]['admin']);
if ($loggedIn) {
    $_SESSION['admin'] = $isAdmin;
    $step = 'app';
} elseif (!empty($_SESSION['pending_email']) && isset($users[$_SESSION['pending_email']])) {
    $step = 'code';
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$csrf = h(csrf_token());
$todayLabel = news_today_zurich()['label'];
$samples = [];
$liveIssues = [];
if ($step === 'app') {
    try {
        $samples = news_recent_journal($siteRoot, 3);
        $liveIssues = news_live_issues($siteRoot);
    } catch (Throwable $e) {
        $error = $error !== '' ? $error : $e->getMessage();
    }
}
?><!DOCTYPE html>
<html lang="de-CH">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>3K-News veröffentlichen | Karate-Club 3K</title>
    <link rel="stylesheet" href="../upload/upload.css" />
  </head>
  <body>
    <main class="upload-shell">
      <header class="upload-header">
        <p class="kicker">Redaktion</p>
        <h1>3K-News veröffentlichen</h1>
        <p class="lede">Anmeldung mit einem Code, der an deine freigeschaltete E-Mail-Adresse geht.</p>
      </header>

      <?php if ($error !== ''): ?>
        <p class="flash flash-error" role="alert"><?= h($error) ?></p>
      <?php endif; ?>
      <?php if ($message !== ''): ?>
        <p class="flash flash-ok" role="status"><?= h($message) ?></p>
      <?php endif; ?>

      <?php if ($step === 'login'): ?>
        <form class="panel" method="post" action="./">
          <input type="hidden" name="csrf" value="<?= $csrf ?>" />
          <input type="hidden" name="action" value="request_code" />
          <label>
            E-Mail
            <input type="email" name="email" autocomplete="username" required />
          </label>
          <button type="submit">Code senden</button>
        </form>
      <?php elseif ($step === 'code'): ?>
        <form class="panel" method="post" action="./">
          <input type="hidden" name="csrf" value="<?= $csrf ?>" />
          <input type="hidden" name="action" value="verify_code" />
          <p>Code für <strong><?= h((string) $_SESSION['pending_email']) ?></strong></p>
          <label>
            6-stelliger Code aus der E-Mail
            <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required />
          </label>
          <button type="submit">Anmelden</button>
          <p class="fine"><a href="?logout=1">Andere Adresse</a></p>
        </form>
      <?php else: ?>
        <form class="panel" method="post" action="./" enctype="multipart/form-data">
          <input type="hidden" name="csrf" value="<?= $csrf ?>" />
          <input type="hidden" name="action" value="upload" />
          <p>Angemeldet als <strong><?= h((string) $editor) ?></strong></p>
          <p class="fine">Datum und Rubrik: <?= h($todayLabel) ?>, KC3K-Journal.</p>
          <label>
            Titel (z.&nbsp;B. «3K-News Nr. 95»)
            <input type="text" name="title" required />
          </label>
          <label>
            Kurztext
            <textarea name="excerpt" rows="3" required></textarea>
          </label>
          <?php if ($samples !== []): ?>
            <div class="samples">
              <p class="fine">Vorlagen aus den drei neuesten Ausgaben</p>
              <ul>
                <?php foreach ($samples as $sample): ?>
                  <li>
                    <strong><?= h((string) ($sample['title'] ?? '')) ?></strong>
                    <span><?= h((string) ($sample['excerpt'] ?? '')) ?></span>
                    <button type="button" data-sample="<?= h((string) ($sample['excerpt'] ?? '')) ?>">Als Kurztext übernehmen</button>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
          <label>
            PDF
            <input type="file" name="pdf" accept="application/pdf,.pdf" required />
          </label>
          <button type="submit">Veröffentlichen</button>
          <p class="fine"><a href="../news.html">Zur News-Seite</a> · <a href="?logout=1">Abmelden</a></p>
        </form>
        <script>
          document.querySelectorAll("[data-sample]").forEach((button) => {
            button.addEventListener("click", () => {
              const field = document.querySelector("[name=excerpt]");
              if (field) field.value = button.getAttribute("data-sample") || "";
            });
          });
        </script>

        <section class="panel">
          <h2>Hochgeladene Ausgaben</h2>
          <?php if ($liveIssues === []): ?>
            <p class="fine">Noch keine Ausgabe über dieses Formular. Ausgaben aus dem Repository lassen sich hier nicht löschen.</p>
          <?php else: ?>
            <ul>
              <?php foreach ($liveIssues as $issue): ?>
                <li>
                  <strong><?= h((string) ($issue['title'] ?? '')) ?></strong>
                  <span class="fine"><?= h((string) ($issue['date'] ?? '')) ?></span>
                  <form method="post" action="./" onsubmit="return confirm('Diese Ausgabe wirklich löschen?');">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>" />
                    <input type="hidden" name="action" value="delete" />
                    <input type="hidden" name="url" value="<?= h((string) ($issue['url'] ?? '')) ?>" />
                    <button type="submit">Löschen</button>
                  </form>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </section>

        <?php if ($isAdmin): ?>
          <section class="panel">
            <h2>Zugriffe</h2>
            <ul>
              <?php foreach ($users as $address => $row): ?>
                <li>
                  <?= h($address) ?><?= !empty($row['admin']) ? ' · darf Zugriffe verwalten' : '' ?>
                  <form method="post" action="./" style="display:inline">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>" />
                    <input type="hidden" name="action" value="remove_editor" />
                    <input type="hidden" name="target_email" value="<?= h($address) ?>" />
                    <button type="submit">Entfernen</button>
                  </form>
                </li>
              <?php endforeach; ?>
            </ul>
            <form method="post" action="./">
              <input type="hidden" name="csrf" value="<?= $csrf ?>" />
              <input type="hidden" name="action" value="add_editor" />
              <label>
                Neue E-Mail
                <input type="email" name="new_email" required />
              </label>
              <label class="check">
                <input type="checkbox" name="new_admin" value="1" />
                Darf ebenfalls Zugriffe eröffnen und löschen
              </label>
              <button type="submit">Zugriff speichern</button>
            </form>
          </section>
        <?php endif; ?>
      <?php endif; ?>

      <p class="fine back"><a href="../index.html">← Zur Website</a></p>
    </main>
  </body>
</html>
