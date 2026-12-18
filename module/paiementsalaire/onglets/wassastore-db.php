<?php
/**
 * WassaStore — consultation MySQL/MariaDB, en lecture seule.
 * Installation : déposer ce fichier sur un serveur PHP 7.0+ avec pdo_mysql.
 * Base MySQL distante : DB_HOST configuré sur 5.39.55.90 (port 3306).
 * Pour un autre hôte ou port, définir DB_HOST / DB_PORT dans l’environnement.
 * Ouvrir /wassastore-db.php via HTTPS et saisir le mot de passe MySQL fourni.
 * Si nécessaire, configurer DEFAULT_PRIVATE_DIR hors du dossier web pour les essais de connexion.
 * Aucun mot de passe n'est enregistré dans ce fichier.
 * Les identifiants sont conservés uniquement dans la session PHP côté serveur.
 * Pour la production, préférer un utilisateur MySQL limité à SELECT sur cette base.
 */
declare(strict_types=1);
const DEFAULT_DB_HOST = '5.39.55.90';
const DEFAULT_DB_PORT = 3306;
const DEFAULT_DB_NAME = 'wassastore_db';
const DEFAULT_DB_USER = 'wassastore_db_admin';
// Facultatif : dossier privé accessible en écriture par le service web.
// Exemple Windows : 'C:/dolibarr/wassastore-private' (à créer hors du dossier www).
const DEFAULT_PRIVATE_DIR = '';
const PAGE_SIZE = 50;
const SESSION_TIMEOUT = 900;

ini_set('display_errors', '0');
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
}
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
// Dolibarr peut avoir déjà démarré une session avant l'inclusion de ce fichier.
if (session_status() === PHP_SESSION_NONE) {
    session_name('wassastore_viewer');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Strict']);
    } else {
        // Signature compatible PHP 7.0 à 7.2.
        session_set_cookie_params(0, '/; SameSite=Strict', '', $isHttps, true);
    }
    session_start();
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
$nonce = base64_encode(random_bytes(24));
header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function setting(string $name, string $fallback): string { $value = getenv($name); return $value === false || $value === '' ? $fallback : $value; }
function redirect() { header('Location: wassastore-db.php', true, 303); exit; }
function clearAuth() { unset($_SESSION['wassastore_db_viewer']['password'], $_SESSION['wassastore_db_viewer']['last_seen']); session_regenerate_id(true); }
function ident(string $name): string { return '`' . str_replace('`', '``', $name) . '`'; }
function connectDatabase(string $password): PDO {
    if (!class_exists('PDO')) {
        throw new RuntimeException('L’extension PDO est absente de PHP. Activez PDO dans le php.ini utilisé par le serveur web, puis redémarrez ce serveur.');
    }
    if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('Le pilote pdo_mysql est absent. Activez l’extension pdo_mysql dans le php.ini utilisé par le serveur web, puis redémarrez ce serveur.');
    }
    $host = setting('DB_HOST', DEFAULT_DB_HOST);
    $port = setting('DB_PORT', (string)DEFAULT_DB_PORT);
    $db = setting('DB_NAME', DEFAULT_DB_NAME);
    $user = setting('DB_USER', DEFAULT_DB_USER);
    if (preg_match('/[;\x00-\x1f]/', $host . $db) || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
        throw new RuntimeException('Configuration MySQL invalide.');
    }
    return new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
}
// Détails de diagnostic : le rendu HTML échappe toujours le message.
function diagnosticMessage(Throwable $e): string {
    $detail = $e->getMessage();
    // Ne jamais afficher le mot de passe, même s’il apparaissait dans une exception.
    $secrets = [$_POST['password'] ?? '', $_SESSION['wassastore_db_viewer']['password'] ?? ''];
    foreach ($secrets as $secret) {
        if (is_string($secret) && $secret !== '') { $detail = str_replace($secret, '[masqué]', $detail); }
    }
    return get_class($e) . ' : ' . substr($detail, 0, 1000);
}

// Stockage de la protection hors du dossier web : chemin privé, sessions, puis temporaire.
function openProtectionFile() {
    $roots = [];
    $custom = setting('WASSASTORE_PRIVATE_DIR', DEFAULT_PRIVATE_DIR);
    if ($custom !== '') { $roots[] = $custom; }
    if (ini_get('session.save_handler') === 'files') {
        // session.save_path accepte aussi les formats « N;chemin » et « N;mode;chemin ».
        $parts = explode(';', session_save_path());
        $sessionDirectory = (string)end($parts);
        if ($sessionDirectory !== '') { $roots[] = $sessionDirectory; }
    }
    $roots[] = sys_get_temp_dir();
    $filename = hash('sha256', __FILE__ . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown')) . '.json';
    foreach (array_unique($roots) as $root) {
        if (!is_dir($root)) { continue; }
        $directory = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . 'wassastore-login-protection';
        if (!is_dir($directory) && !@mkdir($directory, 0700)) { continue; }
        if (!is_dir($directory)) { continue; }
        $path = $directory . DIRECTORY_SEPARATOR . $filename;
        $handle = @fopen($path, 'c+');
        if ($handle === false) { continue; }
        @chmod($path, 0600);
        if (!flock($handle, LOCK_EX)) { fclose($handle); continue; }
        return $handle;
    }
    throw new RuntimeException('Aucun dossier accessible en écriture pour la protection de connexion. Créez un dossier privé hors de www, accordez au service web le droit de le modifier, puis renseignez DEFAULT_PRIVATE_DIR au début de ce fichier.');
}
// Limitation des essais par adresse IP, commune aux sessions, avec verrou de fichier.
function throttle(bool $recordFailure = false, bool $reset = false): bool {
    $handle = openProtectionFile();
    try {
        $decoded = json_decode(stream_get_contents($handle) ?: '[]', true);
        $attempts = is_array($decoded) ? array_values(array_filter($decoded, function ($t) { return is_int($t) && $t > time() - 900; })) : [];
        $blocked = count($attempts) >= 5;
        if ($recordFailure) { $attempts[] = time(); }
        if ($reset) { $attempts = []; }
        $json = json_encode($attempts);
        if (!rewind($handle) || !ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
            throw new RuntimeException('Impossible d’enregistrer la protection de connexion : vérifiez les droits d’écriture et l’espace disque du dossier privé.');
        }
        return $blocked;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
function displayCell($value, string $column, string $type): string {
    if ($value === null) { return '<span class="null">NULL</span>'; }
    if (preg_match('/password|passwd|pwd|secret|token|salt|private_key|api_key/i', $column)) { return '<span class="masked">Masqué</span>'; }
    if (preg_match('/blob|binary|geometry|point|polygon|linestring/i', $type)) { return '<span class="null">Donnée binaire · ' . strlen((string)$value) . ' octets</span>'; }
    $text = (string)$value;
    if (strlen($text) > 1000) { return h(substr($text, 0, 1000)) . '…'; }
    return h($text);
}

$error = '';
$notice = '';
$pdo = null;
$tables = [];
$columns = [];
$rows = [];
$hasNext = false;
$selected = '';
$page = max(1, min(10000, (int)($_GET['page'] ?? 1)));
$dbName = setting('DB_NAME', DEFAULT_DB_NAME);
$dbUser = setting('DB_USER', DEFAULT_DB_USER);
if (isset($_SESSION['wassastore_db_viewer']['last_seen']) && time() - (int)$_SESSION['wassastore_db_viewer']['last_seen'] > SESSION_TIMEOUT) {
    clearAuth(); $notice = 'Votre session a expiré. Connectez-vous à nouveau.';
}
if (!isset($_SESSION['wassastore_db_viewer']['csrf'])) { $_SESSION['wassastore_db_viewer']['csrf'] = bin2hex(random_bytes(32)); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['wassastore_db_viewer']['csrf'], $token)) {
        http_response_code(403); $error = 'Formulaire expiré. Rechargez la page.';
    } elseif (($_POST['action'] ?? '') === 'logout') {
        clearAuth(); $_SESSION['wassastore_db_viewer']['csrf'] = bin2hex(random_bytes(32)); redirect();
    } elseif (($_POST['action'] ?? '') === 'login') {
        $password = $_POST['password'] ?? '';
        if (!is_string($password) || $password === '' || strlen($password) > 1024) {
            $error = 'Saisissez le mot de passe MySQL.';
        } else {
            try {
                if (throttle()) {
                    http_response_code(429); $error = 'Trop de tentatives. Réessayez dans 15 minutes.';
                } else {
                    try {
                        $pdo = connectDatabase($password);
                    } catch (PDOException $e) {
                        throttle(true);
                        $error = 'Connexion MySQL impossible — ' . diagnosticMessage($e);
                    }
                    if ($pdo !== null) {
                        throttle(false, true);
                        session_regenerate_id(true);
                        $_SESSION['wassastore_db_viewer']['password'] = $password;
                        $_SESSION['wassastore_db_viewer']['last_seen'] = time();
                        $_SESSION['wassastore_db_viewer']['csrf'] = bin2hex(random_bytes(32));
                        redirect();
                    }
                }
            } catch (Throwable $e) {
                $error = 'Erreur technique — ' . diagnosticMessage($e);
            }
        }
        unset($password, $_POST['password']);
    }
}
$authenticated = isset($_SESSION['wassastore_db_viewer']['password']);
if ($authenticated) {
    try {
        $pdo = connectDatabase($_SESSION['wassastore_db_viewer']['password']);
        $_SESSION['wassastore_db_viewer']['last_seen'] = time();
    } catch (Throwable $e) {
        $error = 'Connexion MySQL perdue — ' . diagnosticMessage($e);
        clearAuth(); $authenticated = false;
    }
}
if ($authenticated && $pdo !== null) {
    try {
        $stmt = $pdo->prepare('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME');
        $stmt->execute([$dbName]); $tables = $stmt->fetchAll();
        $names = array_column($tables, 'TABLE_NAME');
        $requested = $_GET['table'] ?? ($names[0] ?? '');
        if (!is_string($requested) || ($requested !== '' && !in_array($requested, $names, true))) {
            http_response_code(400); $error = 'Table inconnue ou non autorisée.';
        } else {
            $selected = $requested;
        }
        if ($selected !== '') {
            $stmt = $pdo->prepare('SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_KEY, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
            $stmt->execute([$dbName, $selected]); $columns = $stmt->fetchAll();
            $primary = array_values(array_filter($columns, function ($c) { return $c['COLUMN_KEY'] === 'PRI'; }));
            $order = $primary ? ' ORDER BY ' . implode(', ', array_map(function ($c) { return ident($c['COLUMN_NAME']); }, $primary)) : '';
            // Le nom de table provient exclusivement de la liste autorisée du schéma.
            // Aucune requête libre, aucune écriture ni suppression ne sont exposées.
            $offset = ($page - 1) * PAGE_SIZE;
            $stmt = $pdo->prepare('SELECT * FROM ' . ident($dbName) . '.' . ident($selected) . $order . ' LIMIT ? OFFSET ?');
            $stmt->bindValue(1, PAGE_SIZE + 1, PDO::PARAM_INT);
            $stmt->bindValue(2, $offset, PDO::PARAM_INT);
            $stmt->execute(); $rows = $stmt->fetchAll();
            $hasNext = count($rows) > PAGE_SIZE;
            if ($hasNext) { array_pop($rows); }
            if (!$primary) { $notice = 'Cette table n’a pas de clé primaire : l’ordre des pages peut varier si ses données changent.'; }
        }
    } catch (Throwable $e) {
        $error = 'Lecture impossible — ' . diagnosticMessage($e);
    }
}
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WassaStore · Consultation de la base</title>
<style nonce="<?= h($nonce) ?>">
:root{--green:#126c50;--ink:#1d302a;--muted:#738079;--line:#e1e8e2;--bg:#f5f7f4}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px system-ui,-apple-system,Segoe UI,sans-serif}button,input,select{font:inherit}a{color:var(--green);text-decoration:none}.top{background:#fff;border-bottom:1px solid var(--line);padding:20px 32px;display:flex;justify-content:space-between;align-items:center;gap:16px}.brand{font-size:22px;font-weight:750;letter-spacing:-.7px}.brand span{color:var(--green)}.tag{font-size:11px;color:var(--green);background:#eaf3ed;padding:7px 11px;border-radius:20px}.right{display:flex;align-items:center;gap:15px}.wrap{max-width:1700px;margin:auto;padding:30px}.login{max-width:440px;margin:65px auto;background:#fff;border:1px solid var(--line);border-radius:16px;padding:32px;box-shadow:0 12px 50px #213c2b08}.icon{font-size:26px;background:#eaf3ed;color:var(--green);display:inline-grid;place-items:center;border-radius:12px;width:52px;height:52px}h1{font-size:25px;letter-spacing:-.7px;margin:18px 0 9px}p{color:var(--muted);line-height:1.7;font-size:13px}.info{background:#f5f7f4;padding:14px;border-radius:8px;line-height:1.8;font-size:12px;overflow-wrap:anywhere}.info b{font-weight:600}label{display:grid;gap:8px;margin:23px 0;font-size:13px;font-weight:600}input,select{padding:12px;border:1px solid #d5dfd7;border-radius:7px;width:100%;background:#fff;outline-color:var(--green)}button,.btn{display:inline-block;padding:11px 16px;border:1px solid var(--line);border-radius:7px;background:white;color:var(--ink);cursor:pointer;font-size:12px;font-weight:600}.primary{background:var(--green);border-color:var(--green);color:white;width:100%;padding:13px}.error,.notice{padding:13px 16px;border-radius:7px;font-size:12px;line-height:1.6;margin:15px 0}.error{background:#fff0ef;border:1px solid #f6d9d6;color:#a33d35}.notice{background:#fff8e6;border:1px solid #f0e5c2;color:#8b7029}.title{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:23px}.title h1{margin:0 0 7px}.title p{margin:0}.layout{display:grid;grid-template-columns:255px minmax(0,1fr);gap:22px}.card{background:#fff;border:1px solid var(--line);border-radius:10px;overflow:hidden}.sidehead{padding:19px;font-size:12px;font-weight:700;border-bottom:1px solid var(--line)}.tables{max-height:70vh;overflow:auto;padding:8px}.tables a{display:block;padding:12px;border-radius:6px;color:var(--muted);font-size:12px;overflow-wrap:anywhere}.tables a.active{background:#eaf3ed;color:var(--green);font-weight:650}.tables small{float:right;color:#8c998f;font-size:10px}.datahead{padding:20px 22px;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:16px}.datahead h2{font-size:16px;margin:0;overflow-wrap:anywhere}.datahead small{color:var(--muted);font-size:11px}.scroll{overflow:auto;max-height:67vh}table{border-collapse:collapse;width:100%;text-align:left}th{background:#fafbf9;position:sticky;top:0;padding:14px 20px;border-bottom:1px solid var(--line);font-size:11px;white-space:nowrap;z-index:1}th small{display:block;color:var(--muted);font-weight:400;margin-top:5px;font-size:10px}td{padding:14px 20px;border-bottom:1px solid #eff2ed;max-width:350px;min-width:110px;font-size:12px;overflow-wrap:anywhere;white-space:pre-wrap;vertical-align:top}tr:last-child td{border-bottom:0}.null{font-style:italic;color:#9aa69c}.masked{color:#9b8142;background:#faf4e2;padding:3px 6px;border-radius:4px;font-size:10px}.empty{padding:50px 20px;text-align:center;color:var(--muted);font-size:13px}.pager{padding:16px 22px;border-top:1px solid var(--line);display:flex;justify-content:space-between;align-items:center;gap:12px;color:var(--muted);font-size:11px}.pager div{display:flex;gap:8px}.disabled{opacity:.4;cursor:default}.foot{font-size:11px;color:var(--muted);text-align:center;margin:25px 0}.formzero{margin:0}@media(max-width:750px){.top{padding:16px}.wrap{padding:18px}.layout{grid-template-columns:1fr}.tables{max-height:180px}.login{margin:30px auto;padding:25px}.right .tag{display:none}.title{align-items:start}.title h1{font-size:21px}.datahead{padding:16px}.pager{align-items:start;flex-direction:column}}
</style></head><body>
<header class="top"><div class="brand">Wassa<span>Store</span> <span class="tag">Base de données</span></div><div class="right"><span class="tag">Lecture seule</span><?php if ($authenticated): ?><form method="post" action="wassastore-db.php" class="formzero"><input type="hidden" name="csrf" value="<?= h($_SESSION['wassastore_db_viewer']['csrf']) ?>"><input type="hidden" name="action" value="logout"><button type="submit">Déconnexion</button></form><?php endif; ?></div></header>
<main class="wrap">
<?php if (!$authenticated): ?>
<section class="login"><div class="icon">▤</div><h1>Connexion à votre base</h1><p>Consultez vos tables et leurs données depuis un espace simple.</p><div class="info">Base : <b><?= h($dbName) ?></b><br>Utilisateur : <b><?= h($dbUser) ?></b></div>
<?php if ($error): ?><div class="error" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="notice"><?= h($notice) ?></div><?php endif; ?>
<?php if (!$isHttps): ?><div class="notice">Ouvrez cette page en HTTPS avant de saisir le mot de passe de la base.</div><?php endif; ?>
<form method="post" action="wassastore-db.php"><input type="hidden" name="csrf" value="<?= h($_SESSION['wassastore_db_viewer']['csrf']) ?>"><input type="hidden" name="action" value="login"><label>Mot de passe MySQL<input type="password" name="password" autocomplete="current-password" required autofocus maxlength="1024"></label><button class="primary" type="submit">Se connecter →</button></form><p class="foot">Le mot de passe reste côté serveur dans votre session.</p></section>
<?php else: ?>
<div class="title"><div><h1><?= h($dbName) ?></h1><p><?= count($tables) ?> tables et vues accessibles · <?= PAGE_SIZE ?> lignes par page</p></div><a class="btn" href="<?= h('wassastore-db.php?' . http_build_query(['table' => $selected, 'page' => $page])) ?>">Actualiser ↻</a></div>
<?php if ($error): ?><div class="error" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="notice"><?= h($notice) ?></div><?php endif; ?>
<div class="layout"><aside class="card"><div class="sidehead">TABLES DE LA BASE</div><nav class="tables" aria-label="Tables"><?php foreach ($tables as $table): $name = $table['TABLE_NAME']; ?><a class="<?= $name === $selected ? 'active' : '' ?>" href="<?= h('wassastore-db.php?' . http_build_query(['table' => $name])) ?>" <?= $name === $selected ? 'aria-current="page"' : '' ?>><?= h($name) ?><?php if ($table['TABLE_TYPE'] === 'VIEW'): ?> <small>Vue</small><?php endif; ?></a><?php endforeach; ?><?php if (!$tables): ?><p>Aucune table accessible.</p><?php endif; ?></nav></aside>
<section class="card"><div class="datahead"><h2><?= h($selected ?: 'Choisissez une table') ?></h2><small><?= count($columns) ?> colonnes · Page <?= $page ?></small></div>
<?php if ($rows): ?><div class="scroll"><table><thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?= h($column['COLUMN_NAME']) ?><?= $column['COLUMN_KEY'] === 'PRI' ? ' · PK' : '' ?><small><?= h($column['COLUMN_TYPE']) ?></small></th><?php endforeach; ?></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($columns as $column): ?><td><?= displayCell($row[$column['COLUMN_NAME']] ?? null, $column['COLUMN_NAME'], $column['COLUMN_TYPE']) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><div class="empty"><?= $error ? 'Les données ne sont pas disponibles.' : ($selected ? 'Aucune ligne sur cette page.' : 'Sélectionnez une table pour afficher ses données.') ?></div><?php endif; ?>
<?php if ($selected && !$error): ?><div class="pager"><span><?= count($rows) ?> lignes affichées<?php if ($rows): ?> · lignes <?= ($page - 1) * PAGE_SIZE + 1 ?> à <?= ($page - 1) * PAGE_SIZE + count($rows) ?><?php endif; ?></span><div><?php if ($page > 1): ?><a class="btn" href="<?= h('wassastore-db.php?' . http_build_query(['table' => $selected, 'page' => $page - 1])) ?>">← Précédent</a><?php else: ?><span class="btn disabled">← Précédent</span><?php endif; ?><?php if ($hasNext): ?><a class="btn" href="<?= h('wassastore-db.php?' . http_build_query(['table' => $selected, 'page' => $page + 1])) ?>">Suivant →</a><?php else: ?><span class="btn disabled">Suivant →</span><?php endif; ?></div></div><?php endif; ?>
</section></div><p class="foot">Consultation uniquement · Les colonnes de mots de passe et de jetons sont masquées · Session inactive limitée à 15 minutes</p>
<?php endif; ?>
</main></body></html>
