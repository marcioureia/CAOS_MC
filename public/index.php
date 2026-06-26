<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    $https = (string)($_SERVER['HTTPS'] ?? '');
    $isHttps = $https !== '' && $https !== 'off' && $https !== '0';
    if (!$isHttps) {
        $xfp = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if ($xfp === 'https') {
            $isHttps = true;
        }
    }
    if (!$isHttps) {
        $xssl = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')));
        if ($xssl === 'on') {
            $isHttps = true;
        }
    }
    if (!$isHttps) {
        $cfv = (string)($_SERVER['HTTP_CF_VISITOR'] ?? '');
        if ($cfv !== '' && stripos($cfv, '"scheme":"https"') !== false) {
            $isHttps = true;
        }
    }
    if (!$isHttps) {
        $port = (string)($_SERVER['SERVER_PORT'] ?? '');
        if ($port === '443') {
            $isHttps = true;
        }
    }
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => $isHttps ? 'None' : 'Lax',
        ]);
    }
    session_start();
    if ($isHttps && PHP_VERSION_ID >= 70300) {
        setcookie(session_name(), session_id(), [
            'expires' => 0,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'None',
        ]);
    }
}

$config = require __DIR__ . '/../config/config.php';
date_default_timezone_set($config['app']['timezone'] ?? 'UTC');

if (!defined('APP_BASE')) {
    $scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '/');
    $dir = str_replace('\\', '/', dirname($scriptName));
    $dir = $dir === '/' ? '' : rtrim($dir, '/');
    define('APP_BASE', $dir);
}

function app_url(string $path): string
{
    $base = (string)(defined('APP_BASE') ? APP_BASE : '');
    if ($path === '') {
        return $base !== '' ? $base . '/' : '/';
    }
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }
    if (strpos($path, '//') === 0) {
        return $path;
    }
    if ($path[0] === '/') {
        if ($base !== '' && (strpos($path, $base . '/') === 0 || $path === $base)) {
            return $path;
        }
        return $base . $path;
    }
    return ($base !== '' ? $base . '/' : '/') . ltrim($path, '/');
}

function public_base_url(array $config, array $settings): string
{
    $u = trim((string)($settings['app_public_url'] ?? ''));
    if ($u === '') {
        $u = trim((string)($config['app']['public_url'] ?? ''));
    }
    if ($u === '') {
        $u = trim((string)getenv('APP_PUBLIC_URL'));
    }
    if ($u === '') {
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '') {
            $https = (string)($_SERVER['HTTPS'] ?? '');
            $isHttps = $https !== '' && $https !== 'off' && $https !== '0';
            $scheme = $isHttps ? 'https' : 'http';
            if (!$isHttps && preg_match('/(^|\\.)caos\\.sertaocriativo\\.shop$/i', $host) === 1) {
                $scheme = 'https';
            }
            $u = $scheme . '://' . $host;
        }
    }
    if ($u === '') {
        $u = 'https://caos.sertaocriativo.shop';
    }
    return rtrim($u, '/');
}

function public_abs_url(array $config, array $settings, string $path): string
{
    if ($path === '') {
        return public_base_url($config, $settings) . '/';
    }
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }
    $rel = app_url($path);
    $rel = $rel !== '' && $rel[0] === '/' ? $rel : '/' . ltrim($rel, '/');
    return public_base_url($config, $settings) . $rel;
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money_br(float $value): string
{
    return number_format($value, 2, ',', '.');
}

function redirect(string $to): void
{
    header('Location: ' . app_url($to));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function set_area_debug(string $type, string $message): void
{
    $_SESSION['area_debug'] = ['type' => $type, 'message' => $message, 'at' => time()];
}

function area_reply_page(string $title, string $bsType, string $message, string $backUrl): void
{
    http_response_code($bsType === 'danger' ? 400 : 200);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . '</title>';
    echo '<link rel="icon" href="data:,">';
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">';
    echo '</head><body class="p-3">';
    echo '<div class="container" style="max-width:760px">';
    echo '<div class="alert alert-' . h($bsType) . '"><div class="fw-semibold mb-1">' . h($title) . '</div><div>' . h($message) . '</div></div>';
    echo '<a class="btn btn-primary" href="' . h(app_url($backUrl)) . '">Voltar</a>';
    echo '</div></body></html>';
    exit;
}

function consume_area_debug(): ?array
{
    $v = $_SESSION['area_debug'] ?? null;
    unset($_SESSION['area_debug']);
    return is_array($v) ? $v : null;
}

function consume_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($flashes) ? $flashes : [];
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf']) || strlen($_SESSION['csrf']) < 16) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function require_csrf(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        $msg = 'Sessão expirada ou cookies bloqueados. Recarregue a página e tente novamente.';
        $p = (string)($_GET['p'] ?? '');
        $a = (string)($_GET['a'] ?? '');
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $p === 'configuracoes' && in_array($a, ['area_add', 'area_migrate', 'area_delete'], true)) {
            set_area_debug('danger', $msg . ' (CSRF inválido: o cookie de sessão não veio no POST)');
            http_response_code(400);
            header('Content-Type: text/html; charset=utf-8');
            $back = '/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg);
            echo '<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
            echo '<title>Erro</title>';
            echo '<link rel="icon" href="data:,">';
            echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">';
            echo '</head><body class="p-3">';
            echo '<div class="container" style="max-width:760px">';
            echo '<div class="alert alert-danger"><div class="fw-semibold mb-1">Não foi possível salvar a área de atuação</div><div>' . h($msg) . '</div></div>';
            echo '<div class="text-secondary small mb-3">Se você estiver abrindo o sistema dentro de outro site (iframe), o navegador pode bloquear cookies no POST. Abra o sistema direto na aba (sem iframe) e tente novamente.</div>';
            echo '<a class="btn btn-primary" href="' . h(app_url($back)) . '">Voltar</a>';
            echo '</div></body></html>';
            exit;
        }
        flash('danger', $msg);
        $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
        $to = '/?p=dashboard';
        if ($ref !== '') {
            $parts = @parse_url($ref);
            $host = is_array($parts) ? (string)($parts['host'] ?? '') : '';
            $path = is_array($parts) ? (string)($parts['path'] ?? '') : '';
            $query = is_array($parts) ? (string)($parts['query'] ?? '') : '';
            $myHost = (string)($_SERVER['HTTP_HOST'] ?? '');
            if ($host !== '' && $myHost !== '' && strcasecmp($host, $myHost) === 0 && $path !== '') {
                $to = $path . ($query !== '' ? ('?' . $query) : '');
            }
        }
        $sep = strpos($to, '?') !== false ? '&' : '?';
        if (strpos($to, 'err=') === false) {
            $to .= $sep . 'err=' . urlencode($msg);
        }
        redirect($to);
    }
}

function session_user(): ?array
{
    $u = $_SESSION['user'] ?? null;
    if (!is_array($u)) {
        return null;
    }
    $id = $u['id'] ?? null;
    $nome = $u['nome'] ?? null;
    $role = $u['role'] ?? null;
    $perfilId = $u['perfil_id'] ?? null;
    $colabId = $u['colaborador_id'] ?? null;
    $clienteId = $u['cliente_id'] ?? null;
    if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
        return null;
    }
    if (!is_string($nome) || trim($nome) === '') {
        return null;
    }
    if (!is_string($role) || !in_array($role, ['admin', 'atendente', 'cliente'], true)) {
        return null;
    }
    $perfil = null;
    if (is_int($perfilId) || (is_string($perfilId) && ctype_digit($perfilId))) {
        $perfil = (int)$perfilId;
    }
    $colab = null;
    if (is_int($colabId) || (is_string($colabId) && ctype_digit($colabId))) {
        $colab = (int)$colabId;
    }
    $cliente = null;
    if (is_int($clienteId) || (is_string($clienteId) && ctype_digit($clienteId))) {
        $cliente = (int)$clienteId;
    }
    return [
        'id' => (int)$id,
        'nome' => $nome,
        'role' => $role,
        'perfil_id' => $perfil,
        'colaborador_id' => $colab,
        'cliente_id' => $cliente,
    ];
}

function login_user(array $user): void
{
    $id = (int)($user['id'] ?? 0);
    $nome = (string)($user['nome'] ?? '');
    $role = (string)($user['role'] ?? 'atendente');
    if ($id <= 0 || $nome === '' || !in_array($role, ['admin', 'atendente', 'cliente'], true)) {
        return;
    }
    $perfilId = null;
    if (isset($user['perfil_id']) && (is_int($user['perfil_id']) || (is_string($user['perfil_id']) && ctype_digit($user['perfil_id'])))) {
        $perfilId = (int)$user['perfil_id'];
    }
    $colabId = null;
    if (isset($user['colaborador_id']) && (is_int($user['colaborador_id']) || (is_string($user['colaborador_id']) && ctype_digit($user['colaborador_id'])))) {
        $colabId = (int)$user['colaborador_id'];
    }
    $clienteId = null;
    if (isset($user['cliente_id']) && (is_int($user['cliente_id']) || (is_string($user['cliente_id']) && ctype_digit($user['cliente_id'])))) {
        $clienteId = (int)$user['cliente_id'];
    }
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => $id,
        'nome' => $nome,
        'role' => $role,
        'perfil_id' => $perfilId,
        'colaborador_id' => $colabId,
        'cliente_id' => $clienteId,
    ];
}

function logout_user(): void
{
    unset($_SESSION['user']);
    session_regenerate_id(true);
}

function pdo_connect(array $db): PDO
{
    $host = (string)($db['host'] ?? '127.0.0.1');
    $port = (int)($db['port'] ?? 3306);
    $name = (string)($db['name'] ?? '');
    $user = (string)($db['user'] ?? '');
    $pass = (string)($db['pass'] ?? '');
    $charset = (string)($db['charset'] ?? 'utf8mb4');

    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $pdo;
}

function table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
    $stmt->execute(['t' => $table]);
    return (int)$stmt->fetchColumn() > 0;
}

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function index_exists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = :t AND index_name = :i');
    $stmt->execute(['t' => $table, 'i' => $index]);
    return (int)$stmt->fetchColumn() > 0;
}

function column_is_nullable(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("SELECT is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c LIMIT 1");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return strtoupper((string)$stmt->fetchColumn()) === 'YES';
}

function user_can_page(PDO $pdo, array $user, string $page): bool
{
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    if (($user['role'] ?? '') === 'cliente') {
        return $page === 'painel_cliente';
    }
    if ($page === 'painel_colaborador') {
        $cid = $user['colaborador_id'] ?? null;
        return is_int($cid) && $cid > 0;
    }
    if ($page === 'painel_cliente') {
        $cid = $user['cliente_id'] ?? null;
        return is_int($cid) && $cid > 0;
    }
    if (!table_exists($pdo, 'perfil_permissoes')) {
        return in_array($page, ['dashboard', 'ordens', 'agendamentos', 'visitas', 'clientes'], true);
    }
    $perfilId = $user['perfil_id'] ?? null;
    if (!is_int($perfilId) || $perfilId <= 0) {
        return in_array($page, ['dashboard', 'ordens', 'agendamentos', 'visitas', 'clientes'], true);
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM perfil_permissoes WHERE perfil_id = :p AND pagina = :pg');
    $stmt->execute(['p' => $perfilId, 'pg' => $page]);
    return (int)$stmt->fetchColumn() > 0;
}

function user_is_admin(PDO $pdo, array $user): bool
{
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    $perfilId = $user['perfil_id'] ?? null;
    if (!is_int($perfilId) || $perfilId <= 0) {
        return false;
    }
    if (!table_exists($pdo, 'perfis')) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT codigo FROM perfis WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $perfilId]);
    return trim((string)$stmt->fetchColumn()) === 'admin';
}

function load_settings(PDO $pdo): array
{
    if (!table_exists($pdo, 'configuracoes')) {
        return [
            'empresa_nome' => 'Minha Empresa',
            'logo_arquivo' => null,
            'tema' => 'claro',
            'cor_primaria' => '#0d6efd',
            '_installed' => false,
        ];
    }

    $row = $pdo->query('SELECT * FROM configuracoes WHERE id = 1')->fetch() ?: [];
    $row['_installed'] = true;
    return $row;
}

function layout(array $settings, string $title, string $bodyHtml): void
{
    global $pdo;
    $empresaNome = (string)($settings['empresa_nome'] ?? 'Minha Empresa');
    $tema = (string)($settings['tema'] ?? 'claro');
    $corPrimaria = (string)($settings['cor_primaria'] ?? '#0d6efd');
    $logoArquivo = $settings['logo_arquivo'] ?? null;
    $logoUrl = null;

    if (is_string($logoArquivo) && $logoArquivo !== '' && is_file(__DIR__ . '/' . ltrim($logoArquivo, '/\\'))) {
        $logoUrl = app_url('/' . ltrim(str_replace('\\', '/', $logoArquivo), '/'));
    }

    $flashes = consume_flashes();
    $csrf = csrf_token();

    $user = session_user();
    $nav = [];
    $homeHref = '/?p=dashboard';
    if ($user) {
        $all = [
            'dashboard' => 'Dashboard',
            'ordens' => 'Ordens de Serviço',
            'agendamentos' => 'Agendamentos',
            'visitas' => 'Visitas',
            'clientes' => 'Clientes',
        ];
        if (is_int($user['cliente_id'] ?? null) && (int)$user['cliente_id'] > 0) {
            $all = array_merge(['painel_cliente' => 'Meu painel'], $all);
            $homeHref = '/?p=painel_cliente';
        } elseif (is_int($user['colaborador_id'] ?? null) && (int)$user['colaborador_id'] > 0) {
            $homeHref = '/?p=painel_colaborador';
        }
        if (is_int($user['colaborador_id'] ?? null) && (int)$user['colaborador_id'] > 0) {
            $all = array_merge(['painel_colaborador' => 'Meu painel'], $all);
        }
        $allAdmin = [
            'chat' => 'Chat',
            'colaboradores' => 'Colaboradores',
            'servicos' => 'Serviços',
            'materiais' => 'Materiais',
            'usuarios' => 'Usuários',
            'configuracoes' => 'Configurações',
        ];
        $all = array_merge($all, $allAdmin);
        foreach ($all as $k => $label) {
            if ($pdo instanceof PDO && user_can_page($pdo, $user, $k)) {
                $nav[$k] = $label;
            }
        }
    }

    $p = (string)($_GET['p'] ?? 'dashboard');
    $active = array_key_exists($p, $nav) ? $p : ($p === 'medidas' ? 'materiais' : 'dashboard');
    $activeSub = $p === 'medidas' ? 'medidas' : null;
    $simplePublic = !$user && ($p === 'auth' || $p === 'colaborador_cadastro');

    echo '<!doctype html><html lang="pt-br" data-tema="' . h($tema) . '"><head>';
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' · ' . h($empresaNome) . '</title>';
    echo '<meta name="theme-color" content="' . h($corPrimaria) . '">';
    echo '<link rel="icon" href="data:,">';
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css">';
    echo '<link rel="stylesheet" href="' . h(app_url('/assets/app.css?v=6')) . '">';
    echo '<style>:root{--app-primary:' . h($corPrimaria) . ';}</style>';
    echo '</head><body class="app-body">';
    if ($simplePublic) {
        echo '<main class="py-3">';
        $qErr = trim((string)($_GET['err'] ?? ''));
        $qMsg = trim((string)($_GET['msg'] ?? ''));
        if (!empty($flashes) || $qErr !== '' || $qMsg !== '') {
            echo '<div class="container">';
            foreach ($flashes as $f) {
                $type = (string)($f['type'] ?? 'info');
                $msg = (string)($f['message'] ?? '');
                $bsType = 'info';
                if ($type === 'success') {
                    $bsType = 'success';
                } elseif ($type === 'warning') {
                    $bsType = 'warning';
                } elseif ($type === 'danger') {
                    $bsType = 'danger';
                }
                echo '<div class="alert alert-' . h($bsType) . ' alert-dismissible fade show" role="alert">';
                echo h($msg);
                echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>';
                echo '</div>';
            }
            if ($qErr !== '') {
                echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">';
                echo h($qErr);
                echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>';
                echo '</div>';
            } elseif ($qMsg !== '') {
                echo '<div class="alert alert-success alert-dismissible fade show" role="alert">';
                echo h($qMsg);
                echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>';
                echo '</div>';
            }
            echo '</div>';
        }
        echo '<div class="container">';
        echo $bodyHtml;
        echo '<input type="hidden" id="csrfToken" value="' . h($csrf) . '">';
        echo '</div>';
        echo '</main>';

        echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>';
        echo '<script src="' . h(app_url('/assets/app.js?v=13')) . '" defer></script>';
        echo '</body></html>';
        return;
    }

    echo '<div class="app-layout">';

    echo '<aside class="offcanvas offcanvas-start offcanvas-lg app-sidebar" tabindex="-1" id="appSidebar" aria-labelledby="appSidebarLabel">';
    echo '<div class="app-sidebar-inner">';
    echo '<div class="app-sidebar-header">';
    echo '<a class="app-brand d-flex align-items-center gap-2 text-decoration-none" href="' . h(app_url($homeHref)) . '" id="appSidebarLabel">';
    if ($logoUrl) {
        echo '<img src="' . h($logoUrl) . '" alt="Logo" class="app-logo">';
    } else {
        echo '<div class="app-logo-placeholder"></div>';
    }
    echo '<span class="app-brand-text fw-semibold">' . h($empresaNome) . '</span></a>';
    echo '<div class="d-flex align-items-center gap-2">';
    echo '<button class="btn btn-outline-secondary btn-sm d-none d-lg-inline-flex" type="button" id="sidebarToggle" aria-label="Alternar sidebar">';
    echo '<span class="app-toggle-bars" aria-hidden="true"></span>';
    echo '</button>';
    echo '<button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>';
    echo '</div>';
    echo '</div>';

    if ($user && !empty($nav)) {
        echo '<nav class="app-sidebar-nav">';
        echo '<ul class="nav nav-pills flex-column gap-1">';
        foreach ($nav as $key => $label) {
            $labelStr = (string)$label;
            $initial = strtoupper(substr($labelStr, 0, 1));
            echo '<li class="nav-item">';
            echo '<a class="nav-link app-side-link' . ($active === $key ? ' active' : '') . '" href="' . h(app_url('/?p=' . $key)) . '">';
            echo '<span class="app-side-initial" aria-hidden="true">' . h($initial) . '</span>';
            echo '<span class="app-side-text">' . h((string)$label) . '</span>';
            echo '</a>';
            if ($key === 'materiais' && ($user['role'] ?? '') === 'admin') {
                echo '<a class="nav-link app-side-link ms-4 py-1' . ($activeSub === 'medidas' ? ' active' : '') . '" href="' . h(app_url('/?p=medidas')) . '">';
                echo '<span class="app-side-initial" aria-hidden="true">M</span>';
                echo '<span class="app-side-text">Medidas</span>';
                echo '</a>';
            }
            echo '</li>';
        }
        echo '</ul>';
        echo '</nav>';

        echo '<div class="app-sidebar-search">';
        echo '<form role="search" method="get" action="' . h(app_url('/')) . '">';
        echo '<input type="hidden" name="p" value="' . h($p === 'medidas' ? 'medidas' : $active) . '">';
        echo '<input class="form-control form-control-sm" type="search" name="q" placeholder="Buscar..." value="' . h((string)($_GET['q'] ?? '')) . '">';
        echo '</form>';
        echo '</div>';
    }

    echo '<div class="app-sidebar-footer">';
    if ($user) {
        echo '<div class="app-user">';
        echo '<div class="app-user-name">' . h((string)$user['nome']) . '</div>';
        echo '<div class="app-user-role text-secondary small">' . h((string)$user['role']) . '</div>';
        echo '<form method="post" action="' . h(app_url('/?p=auth&a=logout')) . '" class="mt-2">';
        echo '<input type="hidden" name="csrf" value="' . h($csrf) . '">';
        echo '<button type="submit" class="btn btn-outline-danger btn-sm w-100">Sair</button>';
        echo '</form>';
        echo '</div>';
    } else {
        echo '<a class="btn btn-primary btn-sm w-100" href="' . h(app_url('/?p=auth&a=login')) . '">Entrar</a>';
    }
    echo '</div>';

    echo '</div>';
    echo '</aside>';

    echo '<div class="app-main">';
    if ($user) {
        echo '<div class="app-mobile-top d-lg-none">';
        echo '<button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebar" aria-controls="appSidebar">Menu</button>';
        echo '<div class="app-mobile-title">' . h($empresaNome) . '</div>';
        echo '</div>';
    }

    echo '<main class="app-content py-3">';
    $qErr = trim((string)($_GET['err'] ?? ''));
    $qMsg = trim((string)($_GET['msg'] ?? ''));
    if (!empty($flashes) || $qErr !== '' || $qMsg !== '') {
        echo '<div class="container">';
        foreach ($flashes as $f) {
            $type = (string)($f['type'] ?? 'info');
            $msg = (string)($f['message'] ?? '');
            $bsType = 'info';
            if ($type === 'success') {
                $bsType = 'success';
            } elseif ($type === 'warning') {
                $bsType = 'warning';
            } elseif ($type === 'danger') {
                $bsType = 'danger';
            }
            echo '<div class="alert alert-' . h($bsType) . ' alert-dismissible fade show" role="alert">';
            echo h($msg);
            echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>';
            echo '</div>';
        }
        if ($qErr !== '') {
            echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">';
            echo h($qErr);
            echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>';
            echo '</div>';
        } elseif ($qMsg !== '') {
            echo '<div class="alert alert-success alert-dismissible fade show" role="alert">';
            echo h($qMsg);
            echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>';
            echo '</div>';
        }
        echo '</div>';
    }

    echo '<div class="container">';
    echo $bodyHtml;
    echo '<input type="hidden" id="csrfToken" value="' . h($csrf) . '">';
    echo '</div>';
    echo '</main>';

    $year = date('Y');
    echo '<footer class="app-footer">';
    echo '<div class="container d-flex flex-wrap align-items-center justify-content-between gap-2">';
    echo '<div class="text-secondary small">' . h($empresaNome) . ' · ' . h($year) . '</div>';
    echo '<div class="text-secondary small">Sistema de Ordem de Serviço</div>';
    echo '</div>';
    echo '</footer>';

    echo '</div>';
    echo '</div>';

    echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>';
    echo '<script src="' . h(app_url('/assets/app.js?v=13')) . '"></script>';
    echo '</body></html>';
}

function dtlocal_to_mysql(?string $value): ?string
{
    if (!is_string($value) || trim($value) === '') {
        return null;
    }
    $value = trim($value);
    $value = str_replace('T', ' ', $value);
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $value)) {
        return null;
    }
    return strlen($value) === 16 ? ($value . ':00') : $value;
}

function mysql_to_dtlocal(?string $value): string
{
    if (!is_string($value) || $value === '') {
        return '';
    }
    $value = str_replace(' ', 'T', substr($value, 0, 16));
    return $value;
}

function safe_int($value): ?int
{
    if ($value === null) {
        return null;
    }
    if (is_string($value) && trim($value) === '') {
        return null;
    }
    $v = filter_var($value, FILTER_VALIDATE_INT);
    return $v === false ? null : (int)$v;
}

function safe_float($value): ?float
{
    if ($value === null) {
        return null;
    }
    if (is_string($value)) {
        $value = str_replace(['.', ' '], ['', ''], $value);
        $value = str_replace(',', '.', $value);
    }
    $v = filter_var($value, FILTER_VALIDATE_FLOAT);
    return $v === false ? null : (float)$v;
}

function digits_only(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function random_password(int $length = 10): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $max = strlen($alphabet) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

function normalize_whatsapp_number(string $raw): string
{
    $d = digits_only($raw);
    if ($d === '') {
        return '';
    }
    if (strpos($d, '55') === 0) {
        return $d;
    }
    if (strlen($d) === 10 || strlen($d) === 11) {
        return '55' . $d;
    }
    return $d;
}

function json_response(int $code, array $data): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function api_key_ok(array $config, array $settings): bool
{
    $expected = trim((string)($settings['integracoes_api_key'] ?? ''));
    if ($expected === '') {
        $expected = (string)($config['integracoes']['api_key'] ?? '');
    }
    $expected = $expected !== '' ? $expected : (string)getenv('APP_API_KEY');
    if ($expected === '') {
        return false;
    }
    $given = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
    if ($given === '') {
        $given = (string)($_GET['token'] ?? '');
    }
    if ($given === '') {
        $given = (string)($_POST['token'] ?? '');
    }
    return $given !== '' && hash_equals($expected, $given);
}

function http_post_json(string $url, array $headers, array $payload): array
{
    $h = array_merge(['Content-Type: application/json'], $headers);
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($body)) {
        $body = '{}';
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        $respBody = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['ok' => $err === '', 'status' => $status ?: 0, 'body' => is_string($respBody) ? $respBody : '', 'error' => $err];
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $h),
            'content' => $body,
            'timeout' => 20,
        ],
    ]);
    $respBody = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $line) {
            if (preg_match('#^HTTP/\\S+\\s+(\\d{3})#', (string)$line, $m)) {
                $status = (int)$m[1];
                break;
            }
        }
    }
    return ['ok' => $respBody !== false, 'status' => $status, 'body' => $respBody !== false && is_string($respBody) ? $respBody : '', 'error' => $respBody === false ? 'http_error' : ''];
}

function http_post_form(string $url, array $headers, array $fields, array $basicAuth = []): array
{
    $h = array_merge(['Content-Type: application/x-www-form-urlencoded'], $headers);
    $body = http_build_query($fields);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        if (!empty($basicAuth)) {
            $user = (string)($basicAuth['user'] ?? '');
            $pass = (string)($basicAuth['pass'] ?? '');
            curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
            curl_setopt($ch, CURLOPT_USERPWD, $user . ':' . $pass);
        }
        $respBody = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['ok' => $err === '', 'status' => $status ?: 0, 'body' => is_string($respBody) ? $respBody : '', 'error' => $err];
    }
    $authHeader = '';
    if (!empty($basicAuth)) {
        $user = (string)($basicAuth['user'] ?? '');
        $pass = (string)($basicAuth['pass'] ?? '');
        if ($user !== '') {
            $authHeader = 'Authorization: Basic ' . base64_encode($user . ':' . $pass);
        }
    }
    if ($authHeader !== '') {
        $h[] = $authHeader;
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $h),
            'content' => $body,
            'timeout' => 20,
        ],
    ]);
    $respBody = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $line) {
            if (preg_match('#^HTTP/\\S+\\s+(\\d{3})#', (string)$line, $m)) {
                $status = (int)$m[1];
                break;
            }
        }
    }
    return ['ok' => $respBody !== false, 'status' => $status, 'body' => $respBody !== false && is_string($respBody) ? $respBody : '', 'error' => $respBody === false ? 'http_error' : ''];
}

function evolution_send_text(array $config, array $settings, string $numberDigits, string $text): bool
{
    $base = trim((string)($settings['evolution_base_url'] ?? ''));
    $instance = trim((string)($settings['evolution_instance'] ?? ''));
    $key = trim((string)($settings['evolution_api_key'] ?? ''));
    if ($base === '' || $instance === '' || $key === '') {
        $base = rtrim((string)($config['integracoes']['evolution']['base_url'] ?? ''), '/');
        $instance = trim((string)($config['integracoes']['evolution']['instance'] ?? ''));
        $key = (string)($config['integracoes']['evolution']['api_key'] ?? '');
    }
    $base = rtrim($base, '/');
    if ($base === '' || $instance === '' || $key === '') {
        return false;
    }
    $url = $base . '/message/sendText/' . rawurlencode($instance);
    $payload = [
        'number' => $numberDigits,
        'textMessage' => ['text' => $text],
    ];
    $resp = http_post_json($url, ['apikey: ' . $key], $payload);
    return ($resp['ok'] ?? false) && (int)($resp['status'] ?? 0) >= 200 && (int)($resp['status'] ?? 0) < 300;
}

function normalize_sms_e164_br(string $raw): string
{
    $r = trim($raw);
    $d = digits_only($raw);
    if ($d === '') {
        return '';
    }
    if (strpos($d, '55') === 0) {
        return '+' . $d;
    }
    if (strlen($d) === 10 || strlen($d) === 11) {
        return '+55' . $d;
    }
    if ($r !== '' && $r[0] === '+') {
        return '+' . $d;
    }
    return '+' . $d;
}

function sms_send_text(array $config, array $settings, string $toE164, string $text): bool
{
    $provider = trim((string)($settings['sms_provider'] ?? ''));
    if ($provider === '') {
        $provider = trim((string)($config['integracoes']['sms']['provider'] ?? ''));
    }
    if ($provider === '') {
        $provider = 'twilio';
    }
    if ($provider !== 'twilio') {
        return false;
    }

    $sid = trim((string)($settings['twilio_account_sid'] ?? ''));
    $token = trim((string)($settings['twilio_auth_token'] ?? ''));
    $from = trim((string)($settings['twilio_from'] ?? ''));
    $msid = trim((string)($settings['twilio_messaging_service_sid'] ?? ''));
    if ($sid === '' || $token === '' || ($from === '' && $msid === '')) {
        $sid = trim((string)($config['integracoes']['sms']['twilio']['account_sid'] ?? ''));
        $token = trim((string)($config['integracoes']['sms']['twilio']['auth_token'] ?? ''));
        $from = trim((string)($config['integracoes']['sms']['twilio']['from'] ?? ''));
        $msid = trim((string)($config['integracoes']['sms']['twilio']['messaging_service_sid'] ?? ''));
    }
    if ($sid === '' || $token === '' || ($from === '' && $msid === '')) {
        return false;
    }
    if ($toE164 === '' || $toE164[0] !== '+') {
        return false;
    }
    $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json';
    $fields = [
        'To' => $toE164,
        'Body' => $text,
    ];
    if ($msid !== '') {
        $fields['MessagingServiceSid'] = $msid;
    } else {
        $fields['From'] = $from;
    }
    $resp = http_post_form($url, [], $fields, ['user' => $sid, 'pass' => $token]);
    return ($resp['ok'] ?? false) && (int)($resp['status'] ?? 0) >= 200 && (int)($resp['status'] ?? 0) < 300;
}

function send_email_plain(array $config, array $settings, string $toEmail, string $subject, string $text): bool
{
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $fromEmail = trim((string)($settings['mail_from_email'] ?? ''));
    $fromName = trim((string)($settings['mail_from_name'] ?? ''));
    if ($fromEmail === '') {
        $fromEmail = trim((string)($config['app']['mail_from_email'] ?? ''));
    }
    if ($fromName === '') {
        $fromName = trim((string)($config['app']['mail_from_name'] ?? ''));
    }
    if ($fromEmail === '') {
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $host = preg_replace('/[^a-z0-9.-]/i', '', $host) ?: 'localhost';
        $fromEmail = 'no-reply@' . $host;
    }
    if ($fromName === '') {
        $fromName = trim((string)($settings['empresa_nome'] ?? ''));
    }
    $subjectEnc = function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($subject, 'UTF-8') : $subject;
    $headers = [];
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-Type: text/plain; charset=UTF-8';
    $headers[] = 'Content-Transfer-Encoding: 8bit';
    $headers[] = 'From: ' . ($fromName !== '' ? '"' . str_replace('"', "'", $fromName) . '" ' : '') . '<' . $fromEmail . '>';
    $headersStr = implode("\r\n", $headers);
    $body = str_replace(["\r\n", "\r"], "\n", $text);
    return @mail($toEmail, (string)$subjectEnc, $body, $headersStr);
}

function chat_enabled(PDO $pdo): bool
{
    return table_exists($pdo, 'chat_mensagens') && table_exists($pdo, 'usuarios');
}

function chat_admin_users(PDO $pdo): array
{
    if (!table_exists($pdo, 'usuarios')) {
        return [];
    }
    $stmt = $pdo->query("SELECT id, nome, email FROM usuarios WHERE role = 'admin' AND ativo = 1 ORDER BY id ASC");
    return $stmt ? ($stmt->fetchAll() ?: []) : [];
}

function chat_send(PDO $pdo, int $fromUserId, int $toUserId, string $texto): bool
{
    if (!chat_enabled($pdo)) {
        return false;
    }
    $texto = trim($texto);
    if ($fromUserId <= 0 || $toUserId <= 0 || $texto === '') {
        return false;
    }
    if (mb_strlen($texto) > 2000) {
        $texto = mb_substr($texto, 0, 2000);
    }
    $stmt = $pdo->prepare('INSERT INTO chat_mensagens (from_user_id, to_user_id, texto, read_at) VALUES (:f,:t,:txt,NULL)');
    return $stmt->execute(['f' => $fromUserId, 't' => $toUserId, 'txt' => $texto]);
}

function chat_mark_read(PDO $pdo, int $meUserId, int $fromUserId): void
{
    if (!chat_enabled($pdo)) {
        return;
    }
    $stmt = $pdo->prepare('UPDATE chat_mensagens SET read_at = NOW() WHERE to_user_id = :me AND from_user_id = :from AND read_at IS NULL');
    $stmt->execute(['me' => $meUserId, 'from' => $fromUserId]);
}

function chat_thread(PDO $pdo, int $a, int $b, int $limit = 60): array
{
    if (!chat_enabled($pdo) || $a <= 0 || $b <= 0) {
        return [];
    }
    $limit = max(10, min(200, $limit));
    $stmt = $pdo->prepare("SELECT id, from_user_id, to_user_id, texto, read_at, created_at
        FROM chat_mensagens
        WHERE (from_user_id = :a AND to_user_id = :b) OR (from_user_id = :b AND to_user_id = :a)
        ORDER BY id DESC
        LIMIT {$limit}");
    $stmt->execute(['a' => $a, 'b' => $b]);
    $rows = $stmt->fetchAll() ?: [];
    return array_reverse($rows);
}

function extract_evolution_message(array $payload): array
{
    $number = '';
    $text = '';
    $remoteJid = $payload['data']['key']['remoteJid'] ?? ($payload['key']['remoteJid'] ?? ($payload['remoteJid'] ?? ($payload['from'] ?? ($payload['sender'] ?? ''))));
    if (is_string($remoteJid)) {
        $number = digits_only($remoteJid);
    }
    $msg = $payload['data']['message'] ?? ($payload['message'] ?? null);
    if (is_array($msg)) {
        if (isset($msg['conversation']) && is_string($msg['conversation'])) {
            $text = $msg['conversation'];
        } elseif (isset($msg['extendedTextMessage']['text']) && is_string($msg['extendedTextMessage']['text'])) {
            $text = $msg['extendedTextMessage']['text'];
        } elseif (isset($msg['imageMessage']['caption']) && is_string($msg['imageMessage']['caption'])) {
            $text = $msg['imageMessage']['caption'];
        }
    }
    if ($text === '' && isset($payload['text']) && is_string($payload['text'])) {
        $text = $payload['text'];
    }
    return ['number' => $number, 'text' => trim($text)];
}

function api_upsert_cliente(PDO $pdo, string $nome, string $telefoneDigits, string $email): int
{
    $telefoneDigits = digits_only($telefoneDigits);
    $nome = trim($nome);
    $email = trim($email);
    if ($telefoneDigits === '') {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT id, nome, email FROM clientes WHERE telefone = :t OR telefone LIKE :like ORDER BY id DESC LIMIT 1');
    $stmt->execute(['t' => $telefoneDigits, 'like' => '%' . $telefoneDigits . '%']);
    $row = $stmt->fetch();
    if ($row) {
        $id = (int)$row['id'];
        $newNome = trim((string)($row['nome'] ?? '')) !== '' ? (string)$row['nome'] : $nome;
        $newEmail = trim((string)($row['email'] ?? '')) !== '' ? (string)$row['email'] : $email;
        $pdo->prepare('UPDATE clientes SET nome=:n, telefone=:t, email=:e WHERE id=:id')->execute([
            'n' => $newNome !== '' ? $newNome : ('Cliente ' . $telefoneDigits),
            't' => $telefoneDigits,
            'e' => $newEmail !== '' ? $newEmail : null,
            'id' => $id,
        ]);
        return $id;
    }
    $stmt = $pdo->prepare('INSERT INTO clientes (nome, telefone, email, endereco, observacoes) VALUES (:n,:t,:e,NULL,NULL)');
    $stmt->execute([
        'n' => $nome !== '' ? $nome : ('Cliente ' . $telefoneDigits),
        't' => $telefoneDigits,
        'e' => $email !== '' ? $email : null,
    ]);
    return (int)$pdo->lastInsertId();
}

function api_create_agendamento(PDO $pdo, array $input): array
{
    if (!table_exists($pdo, 'agendamentos')) {
        return ['ok' => false, 'error' => 'tabela_agendamentos_nao_encontrada'];
    }
    $telefone = digits_only((string)($input['cliente_telefone'] ?? ''));
    $clienteNome = trim((string)($input['cliente_nome'] ?? ''));
    $clienteEmail = trim((string)($input['cliente_email'] ?? ''));
    $servicoId = safe_int($input['servico_id'] ?? null);
    $colabId = safe_int($input['colaborador_id'] ?? null);
    $dataInicio = dtlocal_to_mysql((string)($input['data_inicio'] ?? ''));
    if ($telefone === '' || $dataInicio === null) {
        return ['ok' => false, 'error' => 'dados_invalidos'];
    }
    $clienteId = api_upsert_cliente($pdo, $clienteNome, $telefone, $clienteEmail);
    if ($clienteId <= 0) {
        return ['ok' => false, 'error' => 'cliente_invalido'];
    }
    $status = trim((string)($input['status'] ?? 'agendado'));
    if ($status === '') {
        $status = 'agendado';
    }
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO agendamentos (cliente_id, servico_id, colaborador_id, data_inicio, data_fim, status) VALUES (:cliente,:servico,:colab,:inicio,NULL,:status)');
        $stmt->execute([
            'cliente' => $clienteId,
            'servico' => $servicoId ?: null,
            'colab' => $colabId ?: null,
            'inicio' => $dataInicio,
            'status' => $status,
        ]);
        $agId = (int)$pdo->lastInsertId();

        if (table_exists($pdo, 'ordens_servico') && column_exists($pdo, 'ordens_servico', 'agendamento_id')) {
            $titulo = 'Visita - ' . ($clienteNome !== '' ? $clienteNome : ('Cliente #' . $clienteId));
            $stmt = $pdo->prepare("INSERT INTO ordens_servico (agendamento_id, cliente_id, colaborador_id, servico_id, titulo, descricao, valor, visita_agendada_em, visita_colaborador_id, status, data_abertura, data_fechamento)
                VALUES (:ag,:cliente,:colab,:servico,:titulo,NULL,0.00,:visita,:visita_colab,'aguardando_visita',:abertura,NULL)");
            $stmt->execute([
                'ag' => $agId,
                'cliente' => $clienteId,
                'colab' => $colabId ?: null,
                'servico' => $servicoId ?: null,
                'titulo' => $titulo,
                'visita' => $dataInicio,
                'visita_colab' => $colabId ?: null,
                'abertura' => date('Y-m-d'),
            ]);
            $osId = (int)$pdo->lastInsertId();
        } else {
            $osId = 0;
        }

        $pdo->commit();
        return ['ok' => true, 'agendamento_id' => $agId, 'os_id' => $osId, 'cliente_id' => $clienteId];
    } catch (Throwable) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'erro_ao_salvar'];
    }
}

function cpf_is_valid(string $cpf): bool
{
    $cpf = digits_only($cpf);
    if (strlen($cpf) !== 11) {
        return false;
    }
    if (preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    $sum = 0;
    for ($i = 0, $w = 10; $i < 9; $i++, $w--) {
        $sum += (int)$cpf[$i] * $w;
    }
    $d1 = 11 - ($sum % 11);
    $d1 = $d1 >= 10 ? 0 : $d1;
    if ($d1 !== (int)$cpf[9]) {
        return false;
    }
    $sum = 0;
    for ($i = 0, $w = 11; $i < 10; $i++, $w--) {
        $sum += (int)$cpf[$i] * $w;
    }
    $d2 = 11 - ($sum % 11);
    $d2 = $d2 >= 10 ? 0 : $d2;
    return $d2 === (int)$cpf[10];
}

function cnpj_is_valid(string $cnpj): bool
{
    $cnpj = digits_only($cnpj);
    if (strlen($cnpj) !== 14) {
        return false;
    }
    if (preg_match('/^(\d)\1{13}$/', $cnpj)) {
        return false;
    }
    $w1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    $w2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $sum += (int)$cnpj[$i] * $w1[$i];
    }
    $d1 = $sum % 11;
    $d1 = $d1 < 2 ? 0 : 11 - $d1;
    if ($d1 !== (int)$cnpj[12]) {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 13; $i++) {
        $sum += (int)$cnpj[$i] * $w2[$i];
    }
    $d2 = $sum % 11;
    $d2 = $d2 < 2 ? 0 : 11 - $d2;
    return $d2 === (int)$cnpj[13];
}

function cpf_cnpj_is_valid(string $value): bool
{
    $d = digits_only($value);
    if ($d === '') {
        return true;
    }
    if (strlen($d) === 11) {
        return cpf_is_valid($d);
    }
    if (strlen($d) === 14) {
        return cnpj_is_valid($d);
    }
    return false;
}

function cep_is_valid(string $cep): bool
{
    $cep = digits_only($cep);
    return strlen($cep) === 8;
}

function area_atuacao_cobre(PDO $pdo, string $cepDigits, ?string $uf, ?string $cidade): ?bool
{
    if ($cepDigits === '' || strlen($cepDigits) !== 8) {
        return null;
    }
    if (!table_exists($pdo, 'area_atuacao_cidades')) {
        return null;
    }
    $uf = strtoupper(trim((string)($uf ?? '')));
    $cidade = trim((string)($cidade ?? ''));
    $hasCepCol = column_exists($pdo, 'area_atuacao_cidades', 'cep');
    $hasPrefixCol = column_exists($pdo, 'area_atuacao_cidades', 'cep_prefix');
    $prefix = substr($cepDigits, 0, 5);
    $params = ['cep' => $cepDigits, 'prefix' => $prefix, 'uf' => $uf, 'cidade' => $cidade];
    $sql = 'SELECT COUNT(*) FROM area_atuacao_cidades WHERE ativo = 1 AND ';
    if ($hasCepCol) {
        $sql .= '((cep <> \'\' AND cep = :cep)';
        if ($hasPrefixCol) {
            $sql .= ' OR (cep_prefix <> \'\' AND cep_prefix = :prefix)';
        }
        if ($uf !== '' && $cidade !== '') {
            $sql .= ' OR (cep = \'\' AND uf = :uf AND cidade = :cidade)';
        }
        $sql .= ')';
    } else {
        if ($uf === '' || $cidade === '') {
            return null;
        }
        $sql .= 'uf = :uf AND cidade = :cidade';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn() > 0;
}

function area_atuacao_regras_ativas(PDO $pdo): bool
{
    if (!table_exists($pdo, 'area_atuacao_cidades')) {
        return false;
    }
    $stmt = $pdo->query('SELECT COUNT(*) FROM area_atuacao_cidades WHERE ativo = 1');
    return $stmt ? (int)$stmt->fetchColumn() > 0 : false;
}

function area_atuacao_last_schema_error(): string
{
    $v = $GLOBALS['__area_atuacao_schema_error'] ?? '';
    return is_string($v) ? $v : '';
}

function ensure_area_atuacao_schema(PDO $pdo): bool
{
    $GLOBALS['__area_atuacao_schema_error'] = '';
    if (!table_exists($pdo, 'area_atuacao_cidades')) {
        return false;
    }
    try {
        if (!column_exists($pdo, 'area_atuacao_cidades', 'cep')) {
            $pdo->exec("ALTER TABLE area_atuacao_cidades ADD COLUMN cep CHAR(8) NOT NULL DEFAULT '' AFTER uf");
        }
        if (!column_exists($pdo, 'area_atuacao_cidades', 'cep_prefix')) {
            $pdo->exec("ALTER TABLE area_atuacao_cidades ADD COLUMN cep_prefix CHAR(5) NOT NULL DEFAULT '' AFTER cep");
        }
        if (!index_exists($pdo, 'area_atuacao_cidades', 'idx_area_atuacao_cep')) {
            $pdo->exec('CREATE INDEX idx_area_atuacao_cep ON area_atuacao_cidades (cep)');
        }
        if (!index_exists($pdo, 'area_atuacao_cidades', 'idx_area_atuacao_cep_prefix')) {
            $pdo->exec('CREATE INDEX idx_area_atuacao_cep_prefix ON area_atuacao_cidades (cep_prefix)');
        }
        if (index_exists($pdo, 'area_atuacao_cidades', 'uq_area_atuacao_cidade_uf')) {
            $pdo->exec('ALTER TABLE area_atuacao_cidades DROP INDEX uq_area_atuacao_cidade_uf');
        }
        if (index_exists($pdo, 'area_atuacao_cidades', 'uq_area_atuacao_cidade_uf_cep')) {
            $pdo->exec('ALTER TABLE area_atuacao_cidades DROP INDEX uq_area_atuacao_cidade_uf_cep');
        }
        if (!index_exists($pdo, 'area_atuacao_cidades', 'uq_area_atuacao_cidade_uf_cep_prefix')) {
            $pdo->exec('ALTER TABLE area_atuacao_cidades ADD UNIQUE KEY uq_area_atuacao_cidade_uf_cep_prefix (cidade, uf, cep, cep_prefix)');
        }
        return true;
    } catch (Throwable $e) {
        $msg = trim((string)$e->getMessage());
        if ($e instanceof PDOException) {
            $ei = $e->errorInfo ?? null;
            if (is_array($ei)) {
                $tail = trim(implode(' | ', array_map(static fn($x) => is_scalar($x) ? (string)$x : '', $ei)));
                if ($tail !== '') {
                    $msg = $msg !== '' ? ($msg . ' | ' . $tail) : $tail;
                }
            }
        }
        $GLOBALS['__area_atuacao_schema_error'] = $msg;
        return false;
    }
}

try {
    $pdo = pdo_connect($config['db'] ?? []);
} catch (Throwable $e) {
    http_response_code(500);
    layout(['empresa_nome' => 'Sistema', 'tema' => 'claro', 'cor_primaria' => '#0d6efd'], 'Erro de conexão', '<div class="app-card p-4"><h1 class="h4 mb-2">Erro ao conectar no MySQL</h1><p class="mb-0">Verifique as credenciais em <strong>config/config.php</strong>.</p></div>');
    exit;
}

$settings = load_settings($pdo);

if (empty($settings['_installed'])) {
    $body = '<div class="app-card p-4">';
    $body .= '<h1 class="h4 mb-2">Banco ainda não instalado</h1>';
    $body .= '<p class="text-secondary mb-3">Importe o arquivo <strong>database/schema.sql</strong> no seu MySQL e recarregue.</p>';
    $body .= '<div class="app-code">mysql -u root -p &lt; database/schema.sql</div>';
    $body .= '</div>';
    layout($settings, 'Instalação', $body);
    exit;
}

$p = (string)($_GET['p'] ?? 'dashboard');
$a = (string)($_GET['a'] ?? 'list');
$q = trim((string)($_GET['q'] ?? ''));

if ($p === '') {
    $p = 'dashboard';
}

$allowedPages = ['dashboard', 'painel_colaborador', 'painel_cliente', 'clientes', 'colaboradores', 'servicos', 'materiais', 'medidas', 'agendamentos', 'ordens', 'visitas', 'configuracoes', 'usuarios', 'chat', 'auth', 'setup', 'colaborador_cadastro', 'api'];
if (!in_array($p, $allowedPages, true)) {
    $p = 'dashboard';
}

$isApi = $p === 'api';
if ($isApi) {
    if (!api_key_ok($config, $settings)) {
        json_response(401, ['ok' => false, 'error' => 'unauthorized']);
    }
    if ($a === 'health') {
        json_response(200, ['ok' => true]);
    }
    if ($a === 'agendamento_create') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_response(405, ['ok' => false, 'error' => 'method_not_allowed']);
        }
        $input = read_json_body();
        $res = api_create_agendamento($pdo, $input);
        json_response(($res['ok'] ?? false) ? 200 : 400, $res);
    }
    if ($a === 'evolution_webhook') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            json_response(405, ['ok' => false, 'error' => 'method_not_allowed']);
        }
        $payload = read_json_body();
        $msg = extract_evolution_message($payload);
        $number = (string)($msg['number'] ?? '');
        $text = (string)($msg['text'] ?? '');
        if ($number === '') {
            json_response(200, ['ok' => true, 'ignored' => true]);
        }
        $tbUrl = trim((string)($settings['typebot_webhook_url'] ?? ''));
        if ($tbUrl === '') {
            $tbUrl = trim((string)($config['integracoes']['typebot']['webhook_url'] ?? ''));
        }
        if ($tbUrl === '') {
            json_response(200, ['ok' => true, 'forwarded' => false]);
        }
        $resp = http_post_json($tbUrl, [], ['from' => $number, 'text' => $text, 'raw' => $payload]);
        $replyText = '';
        $decoded = [];
        if (is_string($resp['body'] ?? '') && trim((string)$resp['body']) !== '') {
            $decoded = json_decode((string)$resp['body'], true);
            if (!is_array($decoded)) {
                $decoded = [];
            }
        }
        if (isset($decoded['reply']) && is_string($decoded['reply'])) {
            $replyText = trim($decoded['reply']);
        } elseif (isset($decoded['text']) && is_string($decoded['text'])) {
            $replyText = trim($decoded['text']);
        } elseif (isset($decoded['messages']) && is_array($decoded['messages'])) {
            $parts = [];
            foreach ($decoded['messages'] as $m) {
                if (is_string($m) && trim($m) !== '') {
                    $parts[] = trim($m);
                } elseif (is_array($m) && isset($m['text']) && is_string($m['text']) && trim($m['text']) !== '') {
                    $parts[] = trim((string)$m['text']);
                }
            }
            $replyText = trim(implode("\n", $parts));
        }
        if (isset($decoded['agendamento']) && is_array($decoded['agendamento'])) {
            $ag = $decoded['agendamento'];
            if (!isset($ag['cliente_telefone'])) {
                $ag['cliente_telefone'] = $number;
            }
            $createRes = api_create_agendamento($pdo, $ag);
            if (($createRes['ok'] ?? false) === true) {
                $replyText = $replyText !== '' ? $replyText : ('Agendamento criado. Nº ' . (int)($createRes['agendamento_id'] ?? 0));
            } else {
                $replyText = $replyText !== '' ? $replyText : 'Não foi possível criar o agendamento.';
            }
        }
        if ($replyText !== '') {
            evolution_send_text($config, $settings, $number, $replyText);
        }
        json_response(200, ['ok' => true]);
    }
    json_response(404, ['ok' => false, 'error' => 'not_found']);
}

$user = session_user();
if (!$user && $p !== 'auth' && $p !== 'setup' && $p !== 'colaborador_cadastro') {
    $next = (string)($_SERVER['REQUEST_URI'] ?? '/');
    redirect('/?p=auth&a=login&next=' . urlencode($next));
}

if ($user && $p === 'dashboard') {
    if (($user['role'] ?? '') === 'cliente') {
        redirect('/?p=painel_cliente');
    }
    if (($user['role'] ?? '') === 'atendente') {
        redirect('/?p=painel_colaborador');
    }
    if (is_int($user['colaborador_id'] ?? null) && (int)$user['colaborador_id'] > 0) {
        redirect('/?p=painel_colaborador');
    }
}

if ($user && $p !== 'auth' && $p !== 'setup' && $p !== 'colaborador_cadastro' && !user_can_page($pdo, $user, $p)) {
    flash('danger', 'Você não tem permissão para acessar esta página.');
    $home = '/?p=dashboard';
    if (($user['role'] ?? '') === 'cliente') {
        $home = '/?p=painel_cliente';
    } elseif (is_int($user['colaborador_id'] ?? null) && (int)$user['colaborador_id'] > 0) {
        $home = '/?p=painel_colaborador';
    }
    redirect($home);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postP = (string)($_GET['p'] ?? '');
    $postA = (string)($_GET['a'] ?? '');
    $id = safe_int($_GET['id'] ?? null);

    $user = session_user();
    $isAreaPost = $postP === 'configuracoes' && ($postA === 'area_add' || $postA === 'area_migrate');
    if ($isAreaPost) {
        set_area_debug('info', 'Enviando área de atuação... (POST recebido)');
    }

    if ($postP !== 'auth' && $postP !== 'setup' && $postP !== 'colaborador_cadastro' && !$user) {
        if ($isAreaPost) {
            $msg = 'Faça login como administrador para cadastrar a área de atuação.';
            flash('danger', $msg);
            set_area_debug('danger', $msg);
            redirect('/?p=auth&a=login&next=' . urlencode('/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg)));
        }
        $next = (string)($_SERVER['REQUEST_URI'] ?? '/');
        redirect('/?p=auth&a=login&next=' . urlencode($next));
    }

    if ($postP !== 'auth' && $postP !== 'setup' && $postP !== 'colaborador_cadastro' && $user && !user_can_page($pdo, $user, $postP)) {
        $msg = 'Você não tem permissão para executar esta ação.';
        flash('danger', $msg);
        if ($isAreaPost) {
            set_area_debug('danger', $msg);
            redirect('/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg));
        }
        $home = '/?p=dashboard';
        if (($user['role'] ?? '') === 'cliente') {
            $home = '/?p=painel_cliente';
        } elseif (is_int($user['colaborador_id'] ?? null) && (int)$user['colaborador_id'] > 0) {
            $home = '/?p=painel_colaborador';
        }
        redirect($home);
    }

    if ($postP === 'auth' && $postA === 'login') {
        require_csrf();
        if (!table_exists($pdo, 'usuarios')) {
            flash('danger', 'Tabela de usuários não encontrada. Atualize o banco com o schema.sql.');
            redirect('/?p=setup');
        }

        $email = trim((string)($_POST['email'] ?? ''));
        $senha = (string)($_POST['senha'] ?? '');
        if ($email === '' || $senha === '') {
            flash('danger', 'Informe email e senha.');
            redirect('/?p=auth&a=login');
        }

        $hasClienteIdCol = column_exists($pdo, 'usuarios', 'cliente_id');
        $sql = 'SELECT id, nome, email, senha_hash, role, perfil_id, colaborador_id';
        if ($hasClienteIdCol) {
            $sql .= ', cliente_id';
        }
        $sql .= ', ativo FROM usuarios WHERE email = :email LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        $ok = false;
        if ($row && (int)($row['ativo'] ?? 0) === 1) {
            $hash = (string)($row['senha_hash'] ?? '');
            if ($hash !== '' && password_verify($senha, $hash)) {
                $ok = true;
            }
        }

        if (!$ok) {
            flash('danger', 'Login inválido.');
            redirect('/?p=auth&a=login');
        }

        $colabId = $row['colaborador_id'] ?? null;
        if (!$colabId && table_exists($pdo, 'perfis') && table_exists($pdo, 'colaboradores') && column_exists($pdo, 'usuarios', 'perfil_id') && column_exists($pdo, 'usuarios', 'colaborador_id')) {
            $pid = safe_int($row['perfil_id'] ?? null);
            if ($pid) {
                $stmt = $pdo->prepare('SELECT codigo FROM perfis WHERE id = :id AND ativo = 1');
                $stmt->execute(['id' => $pid]);
                $codigo = trim((string)$stmt->fetchColumn());
                if ($codigo === 'visitante') {
                    $em = trim((string)($row['email'] ?? $email));
                    if ($em !== '') {
                        $stmt = $pdo->prepare('SELECT id FROM colaboradores WHERE ativo = 1 AND email = :e ORDER BY id ASC LIMIT 1');
                        $stmt->execute(['e' => $em]);
                        $found = safe_int($stmt->fetchColumn());
                        if ($found) {
                            $pdo->prepare('UPDATE usuarios SET colaborador_id = :cid WHERE id = :id')->execute(['cid' => $found, 'id' => (int)$row['id']]);
                            $colabId = $found;
                        }
                    }
                }
            }
        }

        $clienteId = $hasClienteIdCol ? safe_int($row['cliente_id'] ?? null) : null;
        if (!$clienteId && $hasClienteIdCol && table_exists($pdo, 'perfis') && table_exists($pdo, 'clientes') && column_exists($pdo, 'usuarios', 'perfil_id')) {
            $pid = safe_int($row['perfil_id'] ?? null);
            if ($pid) {
                $stmt = $pdo->prepare('SELECT codigo FROM perfis WHERE id = :id AND ativo = 1');
                $stmt->execute(['id' => $pid]);
                $codigo = trim((string)$stmt->fetchColumn());
                if ($codigo === 'cliente') {
                    $em = trim((string)($row['email'] ?? $email));
                    if ($em !== '') {
                        $stmt = $pdo->prepare('SELECT id FROM clientes WHERE email = :e ORDER BY id ASC LIMIT 1');
                        $stmt->execute(['e' => $em]);
                        $found = safe_int($stmt->fetchColumn());
                        if ($found) {
                            $pdo->prepare('UPDATE usuarios SET cliente_id = :cid WHERE id = :id')->execute(['cid' => $found, 'id' => (int)$row['id']]);
                            $clienteId = $found;
                        }
                    }
                }
            }
        }
        login_user([
            'id' => (int)$row['id'],
            'nome' => (string)$row['nome'],
            'role' => (string)$row['role'],
            'perfil_id' => $row['perfil_id'] ?? null,
            'colaborador_id' => $colabId,
            'cliente_id' => $clienteId,
        ]);

        $pdo->prepare('UPDATE usuarios SET last_login_at = NOW() WHERE id = :id')->execute(['id' => (int)$row['id']]);

        $next = (string)($_GET['next'] ?? '');
        if ($next !== '' && strpos($next, '/') === 0 && strpos($next, '//') !== 0) {
            redirect($next);
        }
        if (((string)($row['role'] ?? '')) === 'cliente') {
            redirect('/?p=painel_cliente');
        }
        if (is_int($colabId) && $colabId > 0) {
            redirect('/?p=painel_colaborador');
        }
        redirect('/?p=dashboard');
    }

    if ($postP === 'auth' && $postA === 'logout') {
        require_csrf();
        logout_user();
        redirect('/?p=auth&a=login');
    }

    if ($postP === 'setup' && $postA === 'save') {
        require_csrf();
        if (!table_exists($pdo, 'usuarios')) {
            flash('danger', 'Tabela de usuários não encontrada. Atualize o banco com o schema.sql.');
            redirect('/?p=setup');
        }

        $count = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
        if ($count > 0) {
            redirect('/?p=auth&a=login');
        }

        $nome = trim((string)($_POST['nome'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $senha = (string)($_POST['senha'] ?? '');
        $senha2 = (string)($_POST['senha2'] ?? '');

        if ($nome === '' || $email === '' || $senha === '') {
            flash('danger', 'Preencha nome, email e senha.');
            redirect('/?p=setup');
        }
        if ($senha !== $senha2) {
            flash('danger', 'As senhas não conferem.');
            redirect('/?p=setup');
        }
        if (strlen($senha) < 6) {
            flash('danger', 'A senha deve ter pelo menos 6 caracteres.');
            redirect('/?p=setup');
        }

        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, role, ativo) VALUES (:nome, :email, :hash, :role, 1)');
        try {
            $stmt->execute(['nome' => $nome, 'email' => $email, 'hash' => $hash, 'role' => 'admin']);
        } catch (Throwable) {
            flash('danger', 'Não foi possível criar o admin. Verifique se o email já existe.');
            redirect('/?p=setup');
        }

        $id = (int)$pdo->lastInsertId();
        login_user(['id' => $id, 'nome' => $nome, 'role' => 'admin']);
        flash('success', 'Administrador criado.');
        redirect('/?p=dashboard');
    }

    if ($postP === 'colaborador_cadastro' && $postA === 'save') {
        require_csrf();
        if (!table_exists($pdo, 'colaboradores') || !table_exists($pdo, 'usuarios')) {
            flash('danger', 'Banco incompleto. Atualize com o database/schema.sql.');
            redirect('/?p=colaborador_cadastro');
        }

        $nome = trim((string)($_POST['nome'] ?? ''));
        $telefone = trim((string)($_POST['telefone'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $cargo = trim((string)($_POST['cargo'] ?? ''));

        if ($nome === '' || $telefone === '' || $email === '') {
            flash('danger', 'Preencha nome, telefone e email.');
            redirect('/?p=colaborador_cadastro');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Email inválido.');
            redirect('/?p=colaborador_cadastro');
        }

        $perfilColabId = null;
        if (table_exists($pdo, 'perfis')) {
            $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'colaborador' AND ativo = 1 LIMIT 1");
            $stmt->execute();
            $perfilColabId = safe_int($stmt->fetchColumn() ?: null);
            if (!$perfilColabId) {
                try {
                    $pdo->prepare("INSERT IGNORE INTO perfis (codigo, nome) VALUES ('colaborador','Colaborador')")->execute();
                } catch (Throwable) {
                }
                $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'colaborador' AND ativo = 1 LIMIT 1");
                $stmt->execute();
                $perfilColabId = safe_int($stmt->fetchColumn() ?: null);
            }
        }

        $hasPerfilCol = column_exists($pdo, 'colaboradores', 'perfil_id');
        $colaboradorId = null;
        try {
            if ($hasPerfilCol) {
                $stmt = $pdo->prepare('INSERT INTO colaboradores (perfil_id, nome, telefone, email, cargo, ativo) VALUES (:pid,:nome,:tel,:email,:cargo,1)');
                $stmt->execute(['pid' => $perfilColabId, 'nome' => $nome, 'tel' => $telefone, 'email' => $email, 'cargo' => ($cargo !== '' ? $cargo : null)]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO colaboradores (nome, telefone, email, cargo, ativo) VALUES (:nome,:tel,:email,:cargo,1)');
                $stmt->execute(['nome' => $nome, 'tel' => $telefone, 'email' => $email, 'cargo' => ($cargo !== '' ? $cargo : null)]);
            }
            $colaboradorId = (int)$pdo->lastInsertId();
        } catch (Throwable) {
            $stmt = $pdo->prepare('SELECT id FROM colaboradores WHERE email = :e ORDER BY id DESC LIMIT 1');
            $stmt->execute(['e' => $email]);
            $colaboradorId = safe_int($stmt->fetchColumn() ?: null);
        }

        if (!$colaboradorId) {
            flash('danger', 'Não foi possível concluir seu cadastro. Verifique se o email já existe.');
            redirect('/?p=colaborador_cadastro');
        }

        $servicoIds = $_POST['servico_ids'] ?? [];
        if (!is_array($servicoIds)) {
            $servicoIds = [];
        }
        $cleanServicoIds = [];
        foreach ($servicoIds as $sid) {
            $sid = safe_int($sid);
            if ($sid) {
                $cleanServicoIds[] = $sid;
            }
        }

        $novosServicosRaw = trim((string)($_POST['novos_servicos'] ?? ''));
        $novosServicos = [];
        if ($novosServicosRaw !== '') {
            $parts = preg_split('/\R+/', $novosServicosRaw) ?: [];
            foreach ($parts as $p) {
                $p = trim((string)$p);
                if ($p !== '') {
                    $novosServicos[] = $p;
                }
            }
        }
        $novosServicos = array_values(array_unique($novosServicos));

        if (!empty($novosServicos) && table_exists($pdo, 'servicos')) {
            foreach ($novosServicos as $sn) {
                if (mb_strlen($sn) > 150) {
                    continue;
                }
                $stmt = $pdo->prepare('SELECT id FROM servicos WHERE nome = :n ORDER BY id ASC LIMIT 1');
                $stmt->execute(['n' => $sn]);
                $sid = safe_int($stmt->fetchColumn() ?: null);
                if (!$sid) {
                    try {
                        $stmt = $pdo->prepare('INSERT INTO servicos (nome, ativo) VALUES (:n, 0)');
                        $stmt->execute(['n' => $sn]);
                        $sid = (int)$pdo->lastInsertId();
                    } catch (Throwable) {
                        $stmt = $pdo->prepare('SELECT id FROM servicos WHERE nome = :n ORDER BY id ASC LIMIT 1');
                        $stmt->execute(['n' => $sn]);
                        $sid = safe_int($stmt->fetchColumn() ?: null);
                    }
                }
                if ($sid) {
                    $cleanServicoIds[] = $sid;
                }
            }
        }

        $cleanServicoIds = array_values(array_unique($cleanServicoIds));
        if (!empty($cleanServicoIds) && table_exists($pdo, 'colaborador_servicos')) {
            $stmt = $pdo->prepare('INSERT IGNORE INTO colaborador_servicos (colaborador_id, servico_id) VALUES (:cid,:sid)');
            foreach ($cleanServicoIds as $sid) {
                $stmt->execute(['cid' => $colaboradorId, 'sid' => $sid]);
            }
        }

        $hasPerfilUsuario = column_exists($pdo, 'usuarios', 'perfil_id');
        $hasColaboradorIdUsuario = column_exists($pdo, 'usuarios', 'colaborador_id');
        $perfilUsuarioId = null;
        if ($hasPerfilUsuario && table_exists($pdo, 'perfis')) {
            $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'colaborador' AND ativo = 1 LIMIT 1");
            $stmt->execute();
            $perfilUsuarioId = safe_int($stmt->fetchColumn() ?: null);
        }

        $existingUser = null;
        $sql = 'SELECT id FROM usuarios WHERE ';
        $params = [];
        if ($hasColaboradorIdUsuario) {
            $sql .= 'colaborador_id = :cid OR email = :email';
            $params = ['cid' => $colaboradorId, 'email' => $email];
        } else {
            $sql .= 'email = :email';
            $params = ['email' => $email];
        }
        $sql .= ' ORDER BY id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $existingUser = $stmt->fetch() ?: null;

        $senha = random_password(10);
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        try {
            if (!$existingUser) {
                $cols = ['nome', 'email', 'senha_hash', 'role', 'ativo'];
                $vals = [':nome', ':email', ':hash', ':role', '1'];
                $p = ['nome' => $nome, 'email' => $email, 'hash' => $hash, 'role' => 'atendente'];
                if ($hasPerfilUsuario) {
                    $cols[] = 'perfil_id';
                    $vals[] = ':perfil';
                    $p['perfil'] = $perfilUsuarioId ?: null;
                }
                if ($hasColaboradorIdUsuario) {
                    $cols[] = 'colaborador_id';
                    $vals[] = ':cid';
                    $p['cid'] = $colaboradorId;
                }
                $stmt = $pdo->prepare('INSERT INTO usuarios (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
                $stmt->execute($p);
            } else {
                $stmt = $pdo->prepare('UPDATE usuarios SET senha_hash = :hash, ativo = 1 WHERE id = :id');
                $stmt->execute(['hash' => $hash, 'id' => (int)$existingUser['id']]);
                if ($hasColaboradorIdUsuario) {
                    $pdo->prepare('UPDATE usuarios SET colaborador_id = :cid WHERE id = :id AND (colaborador_id IS NULL OR colaborador_id = 0)')->execute(['cid' => $colaboradorId, 'id' => (int)$existingUser['id']]);
                }
                if ($hasPerfilUsuario && $perfilUsuarioId) {
                    $pdo->prepare('UPDATE usuarios SET perfil_id = :pid WHERE id = :id AND (perfil_id IS NULL OR perfil_id = 0)')->execute(['pid' => $perfilUsuarioId, 'id' => (int)$existingUser['id']]);
                }
            }
        } catch (Throwable) {
            flash('danger', 'Cadastro feito, mas não foi possível gerar seu acesso. Entre em contato com o suporte.');
            redirect('/?p=auth&a=login');
        }

        $sentWpp = false;
        $tel = normalize_whatsapp_number($telefone);
        if ($tel !== '') {
            $msg = "Seu acesso ao sistema:\n" . app_url('/?p=auth&a=login') . "\n\nEmail: " . $email . "\nSenha: " . $senha . "\n\nApós entrar, acesse: " . app_url('/?p=painel_colaborador');
            $sentWpp = evolution_send_text($config, $settings, $tel, $msg);
        }
        $sentSms = false;
        $smsTo = normalize_sms_e164_br($telefone);
        if ($smsTo !== '') {
            $sentSms = sms_send_text($config, $settings, $smsTo, 'Acesso: ' . app_url('/?p=auth&a=login') . ' | Email: ' . $email . ' | Senha: ' . $senha);
        }
        $sentEmail = send_email_plain(
            $config,
            $settings,
            $email,
            'Acesso ao sistema',
            "Link do sistema:\n" . public_base_url($config, $settings) . "/\n\nLogin:\n" . public_abs_url($config, $settings, '/?p=auth&a=login') . "\n\nEmail: " . $email . "\nSenha: " . $senha . "\n\nApós entrar, acesse:\n" . public_abs_url($config, $settings, '/?p=painel_colaborador')
        );

        if ($sentWpp || $sentSms || $sentEmail) {
            flash('success', 'Cadastro concluído. Enviamos seu login e senha.' . ($sentWpp ? ' (WhatsApp)' : '') . ($sentSms ? ' (SMS)' : '') . ($sentEmail ? ' (Email)' : '') . '.');
        } else {
            flash('success', 'Cadastro concluído. Seu login: ' . $email . ' | Sua senha: ' . $senha);
        }
        redirect('/?p=auth&a=login');
    }

    if ($postP === 'painel_colaborador') {
        require_csrf();
        $u = session_user();
        $cid = $u ? (int)($u['colaborador_id'] ?? 0) : 0;
        if ($cid <= 0) {
            flash('danger', 'Acesso restrito ao colaborador.');
            $home = '/?p=dashboard';
            if (($u['role'] ?? '') === 'cliente') {
                $home = '/?p=painel_cliente';
            }
            redirect($home);
        }
        if ($postA === 'nota_add') {
            if (!table_exists($pdo, 'colaborador_notas')) {
                flash('danger', 'Atualize o banco com o database/schema.sql para habilitar histórico pessoal.');
                redirect('/?p=painel_colaborador');
            }
            $texto = trim((string)($_POST['texto'] ?? ''));
            if ($texto === '') {
                flash('danger', 'Informe o texto.');
                redirect('/?p=painel_colaborador');
            }
            $stmt = $pdo->prepare('INSERT INTO colaborador_notas (colaborador_id, texto) VALUES (:cid,:t)');
            $stmt->execute(['cid' => $cid, 't' => $texto]);
            flash('success', 'Anotação salva.');
            redirect('/?p=painel_colaborador');
        }
        if ($postA === 'nota_delete') {
            if (!table_exists($pdo, 'colaborador_notas')) {
                redirect('/?p=painel_colaborador');
            }
            $nid = safe_int($_GET['id'] ?? null);
            if ($nid) {
                $stmt = $pdo->prepare('DELETE FROM colaborador_notas WHERE id = :id AND colaborador_id = :cid');
                $stmt->execute(['id' => $nid, 'cid' => $cid]);
                flash('success', 'Anotação excluída.');
            }
            redirect('/?p=painel_colaborador');
        }
        if ($postA === 'servico_add') {
            if (!table_exists($pdo, 'servicos') || !table_exists($pdo, 'colaborador_servicos')) {
                flash('danger', 'Atualize o banco com o database/schema.sql para habilitar serviços.');
                redirect('/?p=painel_colaborador');
            }
            $raw = trim((string)($_POST['novos_servicos'] ?? ''));
            if ($raw === '') {
                flash('danger', 'Informe pelo menos um serviço.');
                redirect('/?p=painel_colaborador');
            }
            $parts = preg_split('/\R+/', $raw) ?: [];
            $names = [];
            foreach ($parts as $p) {
                $p = trim((string)$p);
                if ($p !== '' && mb_strlen($p) <= 150) {
                    $names[] = $p;
                }
            }
            $names = array_values(array_unique($names));
            if (empty($names)) {
                flash('danger', 'Informe pelo menos um serviço.');
                redirect('/?p=painel_colaborador');
            }
            $added = 0;
            foreach ($names as $sn) {
                $stmt = $pdo->prepare('SELECT id FROM servicos WHERE nome = :n ORDER BY id ASC LIMIT 1');
                $stmt->execute(['n' => $sn]);
                $sid = safe_int($stmt->fetchColumn() ?: null);
                if (!$sid) {
                    try {
                        $stmt = $pdo->prepare('INSERT INTO servicos (nome, ativo) VALUES (:n, 0)');
                        $stmt->execute(['n' => $sn]);
                        $sid = (int)$pdo->lastInsertId();
                    } catch (Throwable) {
                        $stmt = $pdo->prepare('SELECT id FROM servicos WHERE nome = :n ORDER BY id ASC LIMIT 1');
                        $stmt->execute(['n' => $sn]);
                        $sid = safe_int($stmt->fetchColumn() ?: null);
                    }
                }
                if ($sid) {
                    $pdo->prepare('INSERT IGNORE INTO colaborador_servicos (colaborador_id, servico_id) VALUES (:cid,:sid)')->execute(['cid' => $cid, 'sid' => $sid]);
                    $added++;
                }
            }
            flash('success', $added > 0 ? 'Serviço(s) enviado(s) para análise e vinculado(s).' : 'Nada para cadastrar.');
            redirect('/?p=painel_colaborador');
        }
        if ($postA === 'chat_send') {
            if (!chat_enabled($pdo)) {
                flash('danger', 'Chat indisponível. Atualize o banco com o database/schema.sql.');
                redirect('/?p=painel_colaborador');
            }
            $meId = $u ? (int)($u['id'] ?? 0) : 0;
            if ($meId <= 0) {
                redirect('/?p=auth&a=login');
            }
            $texto = trim((string)($_POST['texto'] ?? ''));
            if ($texto === '') {
                flash('danger', 'Digite uma mensagem.');
                redirect('/?p=painel_colaborador');
            }
            $adminUserId = safe_int($_POST['admin_user_id'] ?? null);
            if (!$adminUserId) {
                $admins = chat_admin_users($pdo);
                $adminUserId = isset($admins[0]['id']) ? (int)$admins[0]['id'] : 0;
            }
            if ($adminUserId <= 0) {
                flash('danger', 'Nenhum administrador disponível.');
                redirect('/?p=painel_colaborador');
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE id = :id AND role = 'admin' AND ativo = 1");
            $stmt->execute(['id' => $adminUserId]);
            if ((int)$stmt->fetchColumn() === 0) {
                flash('danger', 'Administrador inválido.');
                redirect('/?p=painel_colaborador');
            }
            $ok = chat_send($pdo, $meId, $adminUserId, $texto);
            if ($ok) {
                flash('success', 'Mensagem enviada.');
            } else {
                flash('danger', 'Não foi possível enviar a mensagem.');
            }
            redirect('/?p=painel_colaborador');
        }
        redirect('/?p=painel_colaborador');
    }

    if ($postP === 'configuracoes' && ($postA === 'area_add' || $postA === 'area_migrate')) {
        $u = session_user();
        if (!$u || ($u['role'] ?? '') !== 'admin') {
            $msg = 'Acesso restrito ao administrador.';
            flash('danger', $msg);
            set_area_debug('danger', $msg);
            redirect('/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg));
        }
    }

    if ($postP === 'chat' && $postA === 'send') {
        require_csrf();
        $u = session_user();
        if (!$u || ($u['role'] ?? '') !== 'admin') {
            flash('danger', 'Acesso restrito.');
            redirect('/?p=dashboard');
        }
        if (!chat_enabled($pdo)) {
            flash('danger', 'Chat indisponível. Atualize o banco com o database/schema.sql.');
            redirect('/?p=dashboard');
        }
        $meId = (int)($u['id'] ?? 0);
        $toId = safe_int($_GET['uid'] ?? null);
        if (!$toId) {
            $toId = safe_int($_POST['to_user_id'] ?? null);
        }
        $texto = trim((string)($_POST['texto'] ?? ''));
        if ($meId <= 0 || !$toId || $texto === '') {
            flash('danger', 'Mensagem inválida.');
            redirect('/?p=chat' . ($toId ? '&uid=' . (int)$toId : ''));
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE id = :id AND ativo = 1 AND colaborador_id IS NOT NULL AND colaborador_id > 0");
        $stmt->execute(['id' => $toId]);
        if ((int)$stmt->fetchColumn() === 0) {
            flash('danger', 'Destino inválido.');
            redirect('/?p=chat');
        }
        $ok = chat_send($pdo, $meId, (int)$toId, $texto);
        if (!$ok) {
            flash('danger', 'Não foi possível enviar a mensagem.');
        }
        redirect('/?p=chat&uid=' . (int)$toId);
    }

    if ($postA === 'delete') {
        require_csrf();
        try {
            if ($postP === 'clientes' && $id) {
                $stmt = $pdo->prepare('DELETE FROM clientes WHERE id = :id');
                $stmt->execute(['id' => $id]);
                flash('success', 'Cliente excluído.');
                redirect('/?p=clientes');
            }
            if ($postP === 'colaboradores' && $id) {
                $stmt = $pdo->prepare('DELETE FROM colaboradores WHERE id = :id');
                $stmt->execute(['id' => $id]);
                flash('success', 'Colaborador excluído.');
                redirect('/?p=colaboradores');
            }
            if ($postP === 'servicos' && $id) {
                $kind = (string)($_GET['kind'] ?? '');
                if ($kind === 'categoria') {
                    if (!table_exists($pdo, 'servico_categorias')) {
                        flash('danger', 'Tabela de categorias de serviço não encontrada. Atualize o banco com o database/schema.sql.');
                        redirect('/?p=servicos&a=categorias');
                    }
                    $stmt = $pdo->prepare('DELETE FROM servico_categorias WHERE id = :id');
                    $stmt->execute(['id' => $id]);
                    flash('success', 'Categoria excluída.');
                    redirect('/?p=servicos&a=categorias');
                }
                $stmt = $pdo->prepare('DELETE FROM servicos WHERE id = :id');
                $stmt->execute(['id' => $id]);
                flash('success', 'Serviço excluído.');
                redirect('/?p=servicos');
            }
            if ($postP === 'materiais' && $id) {
                $stmt = $pdo->prepare('DELETE FROM materiais WHERE id = :id');
                $stmt->execute(['id' => $id]);
                flash('success', 'Material excluído.');
                redirect('/?p=materiais');
            }
            if ($postP === 'medidas' && $id) {
                $stmt = $pdo->prepare('DELETE FROM medidas WHERE id = :id');
                $stmt->execute(['id' => $id]);
                flash('success', 'Medida excluída.');
                redirect('/?p=medidas');
            }
            if ($postP === 'agendamentos' && $id) {
                $stmt = $pdo->prepare('DELETE FROM agendamentos WHERE id = :id');
                $stmt->execute(['id' => $id]);
                flash('success', 'Agendamento excluído.');
                redirect('/?p=agendamentos');
            }
            if ($postP === 'ordens' && $id) {
                $stmt = $pdo->prepare('DELETE FROM ordens_servico WHERE id = :id');
                $stmt->execute(['id' => $id]);
                flash('success', 'Ordem de serviço excluída.');
                redirect('/?p=ordens');
            }
            if ($postP === 'usuarios' && $id) {
                $u = session_user();
                if ($u && (int)$u['id'] === (int)$id) {
                    flash('danger', 'Você não pode excluir seu próprio usuário.');
                    redirect('/?p=usuarios');
                }
                $stmt = $pdo->prepare('DELETE FROM usuarios WHERE id = :id');
                $stmt->execute(['id' => $id]);
                flash('success', 'Usuário excluído.');
                redirect('/?p=usuarios');
            }
        } catch (Throwable) {
            flash('danger', 'Não foi possível excluir: existe vínculo com outros registros.');
            redirect('/?p=' . urlencode($postP));
        }
    }

    if ($postP === 'colaboradores' && ($postA === 'access_create' || $postA === 'access_reset' || $postA === 'nota_add' || $postA === 'nota_delete')) {
        require_csrf();
        $u = session_user();
        if (!$u || ($u['role'] ?? '') !== 'admin') {
            flash('danger', 'Ação restrita ao administrador.');
            redirect('/?p=colaboradores');
        }
        $cid = $id ? (int)$id : 0;
        if ($cid <= 0) {
            flash('danger', 'Colaborador inválido.');
            redirect('/?p=colaboradores');
        }
        if ($postA === 'access_create' || $postA === 'access_reset') {
            if (!table_exists($pdo, 'usuarios')) {
                flash('danger', 'Tabela de usuários não encontrada. Atualize o banco com o schema.sql.');
                redirect('/?p=colaboradores&a=edit&id=' . $cid);
            }
            $stmt = $pdo->prepare('SELECT * FROM colaboradores WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $cid]);
            $colab = $stmt->fetch();
            if (!$colab) {
                flash('danger', 'Colaborador não encontrado.');
                redirect('/?p=colaboradores');
            }

            $email = trim((string)($colab['email'] ?? ''));
            if ($email === '') {
                flash('danger', 'Informe o email do colaborador para criar o acesso.');
                redirect('/?p=colaboradores&a=edit&id=' . $cid);
            }

            $hasColaboradorIdCol = column_exists($pdo, 'usuarios', 'colaborador_id');
            $hasPerfilIdCol = column_exists($pdo, 'usuarios', 'perfil_id') && column_exists($pdo, 'colaboradores', 'perfil_id');

            $sql = 'SELECT id, email FROM usuarios WHERE ';
            $params = [];
            if ($hasColaboradorIdCol) {
                $sql .= 'colaborador_id = :cid OR email = :email';
                $params = ['cid' => $cid, 'email' => $email];
            } else {
                $sql .= 'email = :email';
                $params = ['email' => $email];
            }
            $sql .= ' ORDER BY id DESC LIMIT 1';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $existing = $stmt->fetch() ?: null;

            if ($postA === 'access_create' && $existing) {
                flash('warning', 'Já existe um usuário de acesso para este colaborador. Use "Redefinir senha".');
                redirect('/?p=colaboradores&a=edit&id=' . $cid);
            }
            if ($postA === 'access_reset' && !$existing) {
                flash('danger', 'Nenhum usuário de acesso encontrado para este colaborador.');
                redirect('/?p=colaboradores&a=edit&id=' . $cid);
            }

            $senha = random_password(10);
            $hash = password_hash($senha, PASSWORD_DEFAULT);
            $nomeColab = trim((string)($colab['nome'] ?? ''));
            if ($nomeColab === '') {
                $nomeColab = 'Colaborador';
            }

            try {
                if ($postA === 'access_create') {
                    $cols = ['nome', 'email', 'senha_hash', 'role', 'ativo'];
                    $vals = [':nome', ':email', ':hash', ':role', '1'];
                    $p = ['nome' => $nomeColab, 'email' => $email, 'hash' => $hash, 'role' => 'atendente'];

                    if ($hasPerfilIdCol) {
                        $perfilId = safe_int($colab['perfil_id'] ?? null);
                        $cols[] = 'perfil_id';
                        $vals[] = ':perfil';
                        $p['perfil'] = $perfilId ?: null;
                    }
                    if ($hasColaboradorIdCol) {
                        $cols[] = 'colaborador_id';
                        $vals[] = ':cid';
                        $p['cid'] = $cid;
                    }
                    $stmt = $pdo->prepare('INSERT INTO usuarios (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
                    $stmt->execute($p);
                } else {
                    $stmt = $pdo->prepare('UPDATE usuarios SET senha_hash = :hash WHERE id = :id');
                    $stmt->execute(['hash' => $hash, 'id' => (int)$existing['id']]);
                }
            } catch (Throwable) {
                flash('danger', 'Não foi possível gerar o acesso. Verifique se o email já existe.');
                redirect('/?p=colaboradores&a=edit&id=' . $cid);
            }

            $tel = normalize_whatsapp_number((string)($colab['telefone'] ?? ''));
            $sent = false;
            if ($tel !== '') {
                $msg = "Seu acesso ao sistema:\n" . app_url('/?p=auth&a=login') . "\n\nEmail: " . $email . "\nSenha: " . $senha . "\n\nApós entrar, acesse: " . app_url('/?p=painel_colaborador');
                $sent = evolution_send_text($config, $settings, $tel, $msg);
            }
            $sentSms = false;
            $smsTo = normalize_sms_e164_br((string)($colab['telefone'] ?? ''));
            if ($smsTo !== '') {
                $sentSms = sms_send_text($config, $settings, $smsTo, 'Acesso: ' . app_url('/?p=auth&a=login') . ' | Email: ' . $email . ' | Senha: ' . $senha);
            }
            $sentEmail = send_email_plain(
                $config,
                $settings,
                $email,
                'Acesso ao sistema',
                "Link do sistema:\n" . public_base_url($config, $settings) . "/\n\nLogin:\n" . public_abs_url($config, $settings, '/?p=auth&a=login') . "\n\nEmail: " . $email . "\nSenha: " . $senha . "\n\nApós entrar, acesse:\n" . public_abs_url($config, $settings, '/?p=painel_colaborador')
            );

            if ($postA === 'access_create') {
                flash('success', 'Acesso criado. Senha: ' . $senha . ($sent ? ' (WhatsApp).' : '') . ($sentSms ? ' (SMS).' : '') . ($sentEmail ? ' (Email).' : '') . '.');
            } else {
                flash('success', 'Senha redefinida. Nova senha: ' . $senha . ($sent ? ' (WhatsApp).' : '') . ($sentSms ? ' (SMS).' : '') . ($sentEmail ? ' (Email).' : '') . '.');
            }
            redirect('/?p=colaboradores&a=edit&id=' . $cid);
        }

        if ($postA === 'nota_add' || $postA === 'nota_delete') {
            if (!table_exists($pdo, 'colaborador_notas')) {
                flash('danger', 'Atualize o banco com o database/schema.sql para habilitar histórico pessoal.');
                redirect('/?p=colaboradores&a=edit&id=' . $cid);
            }
            if ($postA === 'nota_add') {
                $texto = trim((string)($_POST['texto'] ?? ''));
                if ($texto === '') {
                    flash('danger', 'Informe o texto da anotação.');
                    redirect('/?p=colaboradores&a=edit&id=' . $cid);
                }
                $stmt = $pdo->prepare('INSERT INTO colaborador_notas (colaborador_id, texto) VALUES (:cid,:t)');
                $stmt->execute(['cid' => $cid, 't' => $texto]);
                flash('success', 'Anotação adicionada.');
                redirect('/?p=colaboradores&a=edit&id=' . $cid);
            }
            $nid = safe_int($_GET['nid'] ?? null);
            if ($nid) {
                $stmt = $pdo->prepare('DELETE FROM colaborador_notas WHERE id = :id AND colaborador_id = :cid');
                $stmt->execute(['id' => $nid, 'cid' => $cid]);
                flash('success', 'Anotação excluída.');
            }
            redirect('/?p=colaboradores&a=edit&id=' . $cid);
        }
    }

    if ($postP === 'clientes' && ($postA === 'access_create' || $postA === 'access_reset')) {
        require_csrf();
        $u = session_user();
        if (!$u || ($u['role'] ?? '') !== 'admin') {
            flash('danger', 'Ação restrita ao administrador.');
            redirect('/?p=clientes');
        }
        $cid = $id ? (int)$id : 0;
        if ($cid <= 0) {
            flash('danger', 'Cliente inválido.');
            redirect('/?p=clientes');
        }
        if (!table_exists($pdo, 'usuarios')) {
            flash('danger', 'Tabela de usuários não encontrada. Atualize o banco com o schema.sql.');
            redirect('/?p=clientes&a=edit&id=' . $cid);
        }
        if (!column_exists($pdo, 'usuarios', 'cliente_id')) {
            flash('danger', 'Atualize o banco com o database/schema.sql para habilitar acesso do cliente.');
            redirect('/?p=clientes&a=edit&id=' . $cid);
        }
        $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $cid]);
        $cli = $stmt->fetch();
        if (!$cli) {
            flash('danger', 'Cliente não encontrado.');
            redirect('/?p=clientes');
        }
        $email = trim((string)($cli['email'] ?? ''));
        if ($email === '') {
            flash('danger', 'Informe o email do cliente para criar o acesso.');
            redirect('/?p=clientes&a=edit&id=' . $cid);
        }

        $hasPerfilIdCol = column_exists($pdo, 'usuarios', 'perfil_id') && table_exists($pdo, 'perfis');
        $sql = 'SELECT id, email FROM usuarios WHERE cliente_id = :cid OR email = :email ORDER BY id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['cid' => $cid, 'email' => $email]);
        $existing = $stmt->fetch() ?: null;

        if ($postA === 'access_create' && $existing) {
            flash('warning', 'Já existe um usuário de acesso para este cliente. Use "Redefinir senha".');
            redirect('/?p=clientes&a=edit&id=' . $cid);
        }
        if ($postA === 'access_reset' && !$existing) {
            flash('danger', 'Nenhum usuário de acesso encontrado para este cliente.');
            redirect('/?p=clientes&a=edit&id=' . $cid);
        }

        $senha = random_password(10);
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $nomeCli = trim((string)($cli['nome'] ?? ''));
        if ($nomeCli === '') {
            $nomeCli = 'Cliente';
        }

        $perfilId = null;
        if ($hasPerfilIdCol) {
            $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'cliente' LIMIT 1");
            $stmt->execute();
            $perfilId = safe_int($stmt->fetchColumn() ?: null);
            if (!$perfilId) {
                try {
                    $pdo->prepare("INSERT IGNORE INTO perfis (codigo, nome) VALUES ('cliente','Cliente')")->execute();
                } catch (Throwable) {
                }
                $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'cliente' LIMIT 1");
                $stmt->execute();
                $perfilId = safe_int($stmt->fetchColumn() ?: null);
            }
        }

        try {
            if ($postA === 'access_create') {
                $cols = ['nome', 'email', 'senha_hash', 'role', 'ativo', 'cliente_id'];
                $vals = [':nome', ':email', ':hash', ':role', '1', ':cid'];
                $p = ['nome' => $nomeCli, 'email' => $email, 'hash' => $hash, 'role' => 'cliente', 'cid' => $cid];
                if ($hasPerfilIdCol) {
                    $cols[] = 'perfil_id';
                    $vals[] = ':perfil';
                    $p['perfil'] = $perfilId ?: null;
                }
                $stmt = $pdo->prepare('INSERT INTO usuarios (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
                $stmt->execute($p);
            } else {
                $stmt = $pdo->prepare('UPDATE usuarios SET senha_hash = :hash WHERE id = :id');
                $stmt->execute(['hash' => $hash, 'id' => (int)$existing['id']]);
            }
        } catch (Throwable) {
            flash('danger', 'Não foi possível gerar o acesso. Verifique se o email já existe.');
            redirect('/?p=clientes&a=edit&id=' . $cid);
        }

        $tel = normalize_whatsapp_number((string)($cli['telefone'] ?? ''));
        $sent = false;
        if ($tel !== '') {
            $msg = "Seu acesso ao sistema:\n" . app_url('/?p=auth&a=login') . "\n\nEmail: " . $email . "\nSenha: " . $senha . "\n\nApós entrar, acesse: " . app_url('/?p=painel_cliente');
            $sent = evolution_send_text($config, $settings, $tel, $msg);
        }
        $sentSms = false;
        $smsTo = normalize_sms_e164_br((string)($cli['telefone'] ?? ''));
        if ($smsTo !== '') {
            $sentSms = sms_send_text($config, $settings, $smsTo, 'Acesso: ' . app_url('/?p=auth&a=login') . ' | Email: ' . $email . ' | Senha: ' . $senha);
        }
        $sentEmail = send_email_plain(
            $config,
            $settings,
            $email,
            'Acesso ao sistema',
            "Link do sistema:\n" . public_base_url($config, $settings) . "/\n\nLogin:\n" . public_abs_url($config, $settings, '/?p=auth&a=login') . "\n\nEmail: " . $email . "\nSenha: " . $senha . "\n\nApós entrar, acesse:\n" . public_abs_url($config, $settings, '/?p=painel_cliente')
        );
        if ($postA === 'access_create') {
            flash('success', 'Acesso criado. Senha: ' . $senha . ($sent ? ' (WhatsApp).' : '') . ($sentSms ? ' (SMS).' : '') . ($sentEmail ? ' (Email).' : '') . '.');
        } else {
            flash('success', 'Senha redefinida. Nova senha: ' . $senha . ($sent ? ' (WhatsApp).' : '') . ($sentSms ? ' (SMS).' : '') . ($sentEmail ? ' (Email).' : '') . '.');
        }
        redirect('/?p=clientes&a=edit&id=' . $cid);
    }

    if ($postA === 'save') {
        require_csrf();

        if ($postP === 'clientes') {
            $nome = trim((string)($_POST['nome'] ?? ''));
            $telefone = trim((string)($_POST['telefone'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $endereco = trim((string)($_POST['endereco'] ?? ''));
            $observacoes = trim((string)($_POST['observacoes'] ?? ''));

            if ($nome === '') {
                flash('danger', 'Informe o nome do cliente.');
                redirect('/?p=clientes&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            $hasExtras = column_exists($pdo, 'clientes', 'cpf_cnpj') && column_exists($pdo, 'clientes', 'cep');
            $cpfCnpj = trim((string)($_POST['cpf_cnpj'] ?? ''));
            $cep = trim((string)($_POST['cep'] ?? ''));
            $logradouro = trim((string)($_POST['logradouro'] ?? ''));
            $numero = trim((string)($_POST['numero'] ?? ''));
            $complemento = trim((string)($_POST['complemento'] ?? ''));
            $bairro = trim((string)($_POST['bairro'] ?? ''));
            $cidade = trim((string)($_POST['cidade'] ?? ''));
            $uf = strtoupper(trim((string)($_POST['uf'] ?? '')));
            $cepDigits = '';
            $cpfCnpjDigits = null;

            if ($cpfCnpj !== '' && !cpf_cnpj_is_valid($cpfCnpj)) {
                flash('danger', 'CPF/CNPJ inválido.');
                redirect('/?p=clientes&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            if ($hasExtras) {
                $hasAnyAddress = trim($cep . $logradouro . $numero . $complemento . $bairro . $cidade . $uf) !== '';
                if ($hasAnyAddress) {
                    if (!cep_is_valid($cep)) {
                        flash('danger', 'CEP inválido. Use 8 dígitos.');
                        redirect('/?p=clientes&a=' . ($id ? 'edit&id=' . $id : 'create'));
                    }
                    if ($uf !== '' && !preg_match('/^[A-Z]{2}$/', $uf)) {
                        flash('danger', 'UF inválida.');
                        redirect('/?p=clientes&a=' . ($id ? 'edit&id=' . $id : 'create'));
                    }
                } else {
                    $cep = '';
                }
                $cepDigits = $cep !== '' ? digits_only($cep) : '';
                if ($cepDigits !== '') {
                    $endParts = [];
                    $line = trim($logradouro);
                    if ($line !== '' && $numero !== '') {
                        $line .= ', ' . $numero;
                    } elseif ($numero !== '') {
                        $line = $numero;
                    }
                    if ($complemento !== '') {
                        $line .= ($line !== '' ? ' ' : '') . $complemento;
                    }
                    if ($line !== '') {
                        $endParts[] = $line;
                    }
                    $mid = trim($bairro);
                    if ($mid !== '') {
                        $endParts[] = $mid;
                    }
                    $cityUf = trim($cidade);
                    if ($uf !== '') {
                        $cityUf .= ($cityUf !== '' ? '/' : '') . $uf;
                    }
                    if ($cityUf !== '') {
                        $endParts[] = $cityUf;
                    }
                    $endParts[] = 'CEP ' . substr($cepDigits, 0, 5) . '-' . substr($cepDigits, 5, 3);
                    $endereco = implode(' - ', $endParts);
                }
                $cep = $cepDigits !== '' ? $cepDigits : null;
                $cpfCnpjDigits = $cpfCnpj !== '' ? digits_only($cpfCnpj) : null;
            } else {
                if (trim($cpfCnpj . $cep . $logradouro . $numero . $complemento . $bairro . $cidade . $uf) !== '') {
                    flash('danger', 'Atualize o banco com o database/schema.sql para usar CPF/CNPJ e endereço por CEP.');
                    redirect('/?p=clientes');
                }
                $cpfCnpjDigits = null;
                $cep = null;
                $logradouro = '';
                $numero = '';
                $complemento = '';
                $bairro = '';
                $cidade = '';
                $uf = '';
            }

            if ($hasExtras && is_string($cpfCnpjDigits) && $cpfCnpjDigits !== '' && column_exists($pdo, 'clientes', 'cpf_cnpj')) {
                $stmt = $pdo->prepare('SELECT id FROM clientes WHERE cpf_cnpj = :cpf AND id <> :id LIMIT 1');
                $stmt->execute(['cpf' => $cpfCnpjDigits, 'id' => $id ? (int)$id : 0]);
                $dup = safe_int($stmt->fetchColumn() ?: null);
                if ($dup) {
                    flash('danger', 'CPF/CNPJ já cadastrado em outro cliente.');
                    redirect('/?p=clientes&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
            }

            if ($hasExtras && $cepDigits !== '' && area_atuacao_regras_ativas($pdo)) {
                $areaOk = area_atuacao_cobre($pdo, $cepDigits, $uf ?: null, $cidade ?: null);
                if ($areaOk === false) {
                    flash('danger', 'CEP fora da área de atuação. Não é possível cadastrar/atualizar este cliente.');
                    redirect('/?p=clientes&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
            }

            if ($id) {
                if ($hasExtras) {
                    $stmt = $pdo->prepare('UPDATE clientes SET nome=:nome, cpf_cnpj=:cpf_cnpj, telefone=:telefone, email=:email, cep=:cep, logradouro=:logradouro, numero=:numero, complemento=:complemento, bairro=:bairro, cidade=:cidade, uf=:uf, endereco=:endereco, observacoes=:obs WHERE id=:id');
                    $stmt->execute([
                        'nome' => $nome,
                        'cpf_cnpj' => $cpfCnpjDigits,
                        'telefone' => $telefone ?: null,
                        'email' => $email ?: null,
                        'cep' => $cep,
                        'logradouro' => $logradouro ?: null,
                        'numero' => $numero ?: null,
                        'complemento' => $complemento ?: null,
                        'bairro' => $bairro ?: null,
                        'cidade' => $cidade ?: null,
                        'uf' => $uf ?: null,
                        'endereco' => $endereco ?: null,
                        'obs' => $observacoes ?: null,
                        'id' => $id,
                    ]);
                } else {
                    $stmt = $pdo->prepare('UPDATE clientes SET nome=:nome, telefone=:telefone, email=:email, endereco=:endereco, observacoes=:obs WHERE id=:id');
                    $stmt->execute(['nome' => $nome, 'telefone' => $telefone ?: null, 'email' => $email ?: null, 'endereco' => $endereco ?: null, 'obs' => $observacoes ?: null, 'id' => $id]);
                }
                flash('success', 'Cliente atualizado.');
                redirect('/?p=clientes');
            }

            if ($hasExtras) {
                $stmt = $pdo->prepare('INSERT INTO clientes (nome, cpf_cnpj, telefone, email, cep, logradouro, numero, complemento, bairro, cidade, uf, endereco, observacoes) VALUES (:nome,:cpf_cnpj,:telefone,:email,:cep,:logradouro,:numero,:complemento,:bairro,:cidade,:uf,:endereco,:obs)');
                $stmt->execute([
                    'nome' => $nome,
                    'cpf_cnpj' => $cpfCnpjDigits,
                    'telefone' => $telefone ?: null,
                    'email' => $email ?: null,
                    'cep' => $cep,
                    'logradouro' => $logradouro ?: null,
                    'numero' => $numero ?: null,
                    'complemento' => $complemento ?: null,
                    'bairro' => $bairro ?: null,
                    'cidade' => $cidade ?: null,
                    'uf' => $uf ?: null,
                    'endereco' => $endereco ?: null,
                    'obs' => $observacoes ?: null,
                ]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO clientes (nome, telefone, email, endereco, observacoes) VALUES (:nome,:telefone,:email,:endereco,:obs)');
                $stmt->execute(['nome' => $nome, 'telefone' => $telefone ?: null, 'email' => $email ?: null, 'endereco' => $endereco ?: null, 'obs' => $observacoes ?: null]);
            }
            $newClienteId = (int)$pdo->lastInsertId();
            $senhaCriada = null;
            $sentEmail = false;
            $sentWpp = false;
            $sentSms = false;
            if ($newClienteId > 0 && $email !== '' && table_exists($pdo, 'usuarios') && column_exists($pdo, 'usuarios', 'cliente_id')) {
                $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE cliente_id = :cid OR email = :email ORDER BY id DESC LIMIT 1');
                $stmt->execute(['cid' => $newClienteId, 'email' => $email]);
                $existing = safe_int($stmt->fetchColumn() ?: null);
                if (!$existing) {
                    $senhaCriada = random_password(10);
                    $hash = password_hash($senhaCriada, PASSWORD_DEFAULT);

                    $hasPerfilIdCol = column_exists($pdo, 'usuarios', 'perfil_id') && table_exists($pdo, 'perfis');
                    $perfilId = null;
                    if ($hasPerfilIdCol) {
                        $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'cliente' LIMIT 1");
                        $stmt->execute();
                        $perfilId = safe_int($stmt->fetchColumn() ?: null);
                        if (!$perfilId) {
                            try {
                                $pdo->prepare("INSERT IGNORE INTO perfis (codigo, nome) VALUES ('cliente','Cliente')")->execute();
                            } catch (Throwable) {
                            }
                            $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'cliente' LIMIT 1");
                            $stmt->execute();
                            $perfilId = safe_int($stmt->fetchColumn() ?: null);
                        }
                    }

                    try {
                        $cols = ['nome', 'email', 'senha_hash', 'role', 'ativo', 'cliente_id'];
                        $vals = [':nome', ':email', ':hash', ':role', '1', ':cid'];
                        $p = ['nome' => $nome, 'email' => $email, 'hash' => $hash, 'role' => 'cliente', 'cid' => $newClienteId];
                        if ($hasPerfilIdCol) {
                            $cols[] = 'perfil_id';
                            $vals[] = ':perfil';
                            $p['perfil'] = $perfilId ?: null;
                        }
                        $stmt = $pdo->prepare('INSERT INTO usuarios (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
                        $stmt->execute($p);

                        $tel = normalize_whatsapp_number($telefone);
                        if ($tel !== '') {
                            $msg = "Seu acesso ao sistema:\n" . app_url('/?p=auth&a=login') . "\n\nEmail: " . $email . "\nSenha: " . $senhaCriada . "\n\nApós entrar, acesse: " . app_url('/?p=painel_cliente');
                            $sentWpp = evolution_send_text($config, $settings, $tel, $msg);
                        }
                        $smsTo = normalize_sms_e164_br($telefone);
                        if ($smsTo !== '') {
                            $sentSms = sms_send_text($config, $settings, $smsTo, 'Acesso: ' . app_url('/?p=auth&a=login') . ' | Email: ' . $email . ' | Senha: ' . $senhaCriada);
                        }
                        $sentEmail = send_email_plain(
                            $config,
                            $settings,
                            $email,
                            'Acesso ao sistema',
                            "Link do sistema:\n" . public_base_url($config, $settings) . "/\n\nLogin:\n" . public_abs_url($config, $settings, '/?p=auth&a=login') . "\n\nEmail: " . $email . "\nSenha: " . $senhaCriada . "\n\nApós entrar, acesse:\n" . public_abs_url($config, $settings, '/?p=painel_cliente')
                        );
                    } catch (Throwable) {
                        $senhaCriada = null;
                    }
                }
            }

            if (is_string($senhaCriada) && $senhaCriada !== '') {
                flash('success', 'Cliente criado e acesso gerado. Senha: ' . $senhaCriada . ($sentWpp ? ' (WhatsApp).' : '') . ($sentSms ? ' (SMS).' : '') . ($sentEmail ? ' (Email).' : '') . '.');
            } else {
                flash('success', 'Cliente criado.');
            }
            redirect('/?p=clientes');
        }

        if ($postP === 'colaboradores') {
            $nome = trim((string)($_POST['nome'] ?? ''));
            $telefone = trim((string)($_POST['telefone'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $ativo = isset($_POST['ativo']) ? 1 : 0;
            $hasPerfilCol = column_exists($pdo, 'colaboradores', 'perfil_id') && table_exists($pdo, 'perfis');
            $perfilId = $hasPerfilCol ? safe_int($_POST['perfil_id'] ?? null) : null;
            if ($hasPerfilCol) {
                if (!$perfilId) {
                    $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'colaborador' LIMIT 1");
                    $stmt->execute();
                    $perfilId = safe_int($stmt->fetchColumn() ?: null);
                    if (!$perfilId) {
                        try {
                            $pdo->prepare("INSERT IGNORE INTO perfis (codigo, nome) VALUES ('colaborador','Colaborador')")->execute();
                        } catch (Throwable) {
                        }
                        $stmt = $pdo->prepare("SELECT id FROM perfis WHERE codigo = 'colaborador' LIMIT 1");
                        $stmt->execute();
                        $perfilId = safe_int($stmt->fetchColumn() ?: null);
                    }
                }
                if (!$perfilId) {
                    flash('danger', 'Selecione o perfil do colaborador.');
                    redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM perfis WHERE id = :id AND ativo = 1');
                $stmt->execute(['id' => $perfilId]);
                if ((int)$stmt->fetchColumn() === 0) {
                    flash('danger', 'Perfil inválido.');
                    redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
            }
            $categoriaIds = $_POST['categoria_ids'] ?? [];
            if (!is_array($categoriaIds)) {
                $categoriaIds = [];
            }
            $cleanCategoriaIds = [];
            foreach ($categoriaIds as $cid) {
                $cid = safe_int($cid);
                if ($cid) {
                    $cleanCategoriaIds[] = $cid;
                }
            }
            $cleanCategoriaIds = array_values(array_unique($cleanCategoriaIds));

            $servicoIds = $_POST['servico_ids'] ?? [];
            if (!is_array($servicoIds)) {
                $servicoIds = [];
            }
            $cleanServicoIds = [];
            foreach ($servicoIds as $sid) {
                $sid = safe_int($sid);
                if ($sid) {
                    $cleanServicoIds[] = $sid;
                }
            }
            $cleanServicoIds = array_values(array_unique($cleanServicoIds));

            if ($nome === '') {
                flash('danger', 'Informe o nome do colaborador.');
                redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            $hasColabServ = table_exists($pdo, 'colaborador_servicos');
            $hasCategoriaServ = column_exists($pdo, 'servicos', 'categoria_id') && table_exists($pdo, 'servico_categorias');
            if ($hasColabServ && $hasCategoriaServ && !empty($cleanCategoriaIds)) {
                $in = [];
                $params = [];
                foreach ($cleanCategoriaIds as $i => $cid) {
                    $k = 'c' . $i;
                    $in[] = ':' . $k;
                    $params[$k] = $cid;
                }
                $stmt = $pdo->prepare('SELECT id FROM servicos WHERE ativo = 1 AND categoria_id IN (' . implode(',', $in) . ')');
                $stmt->execute($params);
                $fromCats = array_map(static fn ($r) => (int)$r['id'], $stmt->fetchAll());
                $cleanServicoIds = array_values(array_unique(array_merge($cleanServicoIds, $fromCats)));
            }
            if ($hasColabServ && empty($cleanServicoIds)) {
                flash('danger', 'Selecione ao menos um serviço.');
                redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            $hasCargoCol = column_exists($pdo, 'colaboradores', 'cargo');
            $hasFotoCol = column_exists($pdo, 'colaboradores', 'foto_path');
            $oldFoto = null;
            if ($hasFotoCol && $id) {
                $stmt = $pdo->prepare('SELECT foto_path FROM colaboradores WHERE id = :id');
                $stmt->execute(['id' => $id]);
                $oldFoto = $stmt->fetchColumn() ?: null;
            }

            $maxMb = (int)($config['app']['max_upload_mb'] ?? 3);
            $maxBytes = max(1, $maxMb) * 1024 * 1024;
            $fotoUpload = null;
            if (!$hasFotoCol && isset($_FILES['foto']) && is_array($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                flash('danger', 'Atualize o banco com o database/schema.sql para habilitar a foto do colaborador.');
                redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }
            if ($hasFotoCol && isset($_FILES['foto']) && is_array($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (($_FILES['foto']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                    flash('danger', 'Falha ao enviar a foto.');
                    redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                if ((int)($_FILES['foto']['size'] ?? 0) > $maxBytes) {
                    flash('danger', 'A foto excede o tamanho máximo.');
                    redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                $tmp = (string)($_FILES['foto']['tmp_name'] ?? '');
                $info = @getimagesize($tmp);
                if (!$info || !isset($info['mime'])) {
                    flash('danger', 'Arquivo inválido. Envie uma imagem.');
                    redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                $mime = (string)$info['mime'];
                $ext = '';
                if ($mime === 'image/png') {
                    $ext = 'png';
                } elseif ($mime === 'image/jpeg') {
                    $ext = 'jpg';
                } elseif ($mime === 'image/webp') {
                    $ext = 'webp';
                }
                if ($ext === '') {
                    flash('danger', 'Formato de imagem não suportado. Use PNG, JPG ou WEBP.');
                    redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                $fotoUpload = ['tmp' => $tmp, 'ext' => $ext];
            }

            $pdo->beginTransaction();
            $newFoto = null;
            try {
                if ($id) {
                    $sql = 'UPDATE colaboradores SET nome=:nome, telefone=:telefone, email=:email, ativo=:ativo';
                    $params = ['nome' => $nome, 'telefone' => $telefone ?: null, 'email' => $email ?: null, 'ativo' => $ativo, 'id' => $id];
                    if ($hasPerfilCol) {
                        $sql .= ', perfil_id=:perfil';
                        $params['perfil'] = $perfilId ?: null;
                    }
                    if ($hasCargoCol) {
                        $sql .= ', cargo=NULL';
                    }
                    $sql .= ' WHERE id=:id';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                } else {
                    if ($hasCargoCol) {
                        if ($hasPerfilCol) {
                            $stmt = $pdo->prepare('INSERT INTO colaboradores (perfil_id, nome, telefone, email, cargo, ativo) VALUES (:perfil,:nome,:telefone,:email,NULL,:ativo)');
                        } else {
                            $stmt = $pdo->prepare('INSERT INTO colaboradores (nome, telefone, email, cargo, ativo) VALUES (:nome,:telefone,:email,NULL,:ativo)');
                        }
                    } else {
                        if ($hasPerfilCol) {
                            $stmt = $pdo->prepare('INSERT INTO colaboradores (perfil_id, nome, telefone, email, ativo) VALUES (:perfil,:nome,:telefone,:email,:ativo)');
                        } else {
                            $stmt = $pdo->prepare('INSERT INTO colaboradores (nome, telefone, email, ativo) VALUES (:nome,:telefone,:email,:ativo)');
                        }
                    }
                    $params = ['nome' => $nome, 'telefone' => $telefone ?: null, 'email' => $email ?: null, 'ativo' => $ativo];
                    if ($hasPerfilCol) {
                        $params['perfil'] = $perfilId ?: null;
                    }
                    $stmt->execute($params);
                    $id = (int)$pdo->lastInsertId();
                }

                if ($hasColabServ) {
                    $pdo->prepare('DELETE FROM colaborador_servicos WHERE colaborador_id = :id')->execute(['id' => $id]);
                    if (!empty($cleanServicoIds)) {
                        $stmtIns = $pdo->prepare('INSERT INTO colaborador_servicos (colaborador_id, servico_id) VALUES (:cid,:sid)');
                        foreach ($cleanServicoIds as $sid) {
                            $stmtIns->execute(['cid' => $id, 'sid' => $sid]);
                        }
                    }
                }

                if ($hasFotoCol && is_array($fotoUpload)) {
                    $uploadsDir = __DIR__ . '/uploads/colaboradores';
                    if (!is_dir($uploadsDir)) {
                        mkdir($uploadsDir, 0755, true);
                    }
                    $newFoto = 'uploads/colaboradores/colab-' . (int)$id . '-' . date('YmdHis') . '.' . (string)$fotoUpload['ext'];
                    $dest = __DIR__ . '/' . $newFoto;
                    if (!move_uploaded_file((string)$fotoUpload['tmp'], $dest)) {
                        throw new RuntimeException('upload_fail');
                    }
                    $stmt = $pdo->prepare('UPDATE colaboradores SET foto_path = :fp WHERE id = :id');
                    $stmt->execute(['fp' => $newFoto, 'id' => (int)$id]);
                }

                $pdo->commit();
            } catch (Throwable) {
                $pdo->rollBack();
                if (is_string($newFoto) && strpos(str_replace('\\', '/', $newFoto), 'uploads/') === 0) {
                    $f = __DIR__ . '/' . $newFoto;
                    if (is_file($f)) {
                        @unlink($f);
                    }
                }
                flash('danger', 'Não foi possível salvar o colaborador.');
                redirect('/?p=colaboradores&a=' . ($id ? 'edit&id=' . (int)$id : 'create'));
            }

            if (is_string($newFoto) && is_string($oldFoto) && $oldFoto !== '' && $oldFoto !== $newFoto && strpos(str_replace('\\', '/', $oldFoto), 'uploads/') === 0) {
                $f = __DIR__ . '/' . $oldFoto;
                if (is_file($f)) {
                    @unlink($f);
                }
            }

            flash('success', $id ? 'Colaborador atualizado.' : 'Colaborador criado.');
            redirect('/?p=colaboradores');
        }

        if ($postP === 'servicos') {
            $kind = (string)($_GET['kind'] ?? '');
            if ($kind === 'categoria') {
                if (!table_exists($pdo, 'servico_categorias')) {
                    flash('danger', 'Tabela de categorias de serviço não encontrada. Atualize o banco com o database/schema.sql.');
                    redirect('/?p=servicos&a=categorias');
                }
                $nomeCat = trim((string)($_POST['nome'] ?? ''));
                $ativoCat = isset($_POST['ativo']) ? 1 : 0;
                if ($nomeCat === '') {
                    flash('danger', 'Informe o nome da categoria.');
                    redirect('/?p=servicos&a=categorias' . ($id ? '&id=' . (int)$id : ''));
                }
                if (strlen($nomeCat) > 120) {
                    flash('danger', 'Nome muito longo.');
                    redirect('/?p=servicos&a=categorias' . ($id ? '&id=' . (int)$id : ''));
                }
                try {
                    if ($id) {
                        $stmt = $pdo->prepare('UPDATE servico_categorias SET nome=:nome, ativo=:ativo WHERE id=:id');
                        $stmt->execute(['nome' => $nomeCat, 'ativo' => $ativoCat, 'id' => $id]);
                        flash('success', 'Categoria atualizada.');
                    } else {
                        $stmt = $pdo->prepare('INSERT INTO servico_categorias (nome, ativo) VALUES (:nome,:ativo)');
                        $stmt->execute(['nome' => $nomeCat, 'ativo' => $ativoCat]);
                        flash('success', 'Categoria criada.');
                    }
                } catch (Throwable) {
                    flash('danger', 'Não foi possível salvar. Verifique se a categoria já existe.');
                    redirect('/?p=servicos&a=categorias' . ($id ? '&id=' . (int)$id : ''));
                }
                redirect('/?p=servicos&a=categorias');
            }

            $nome = trim((string)($_POST['nome'] ?? ''));
            $descricao = trim((string)($_POST['descricao'] ?? ''));
            $duracao = safe_int($_POST['duracao_min'] ?? null);
            $ativo = isset($_POST['ativo']) ? 1 : 0;
            $hasPrecificacao = column_exists($pdo, 'servicos', 'tipo_cobranca') && column_exists($pdo, 'servicos', 'valor_custo') && column_exists($pdo, 'servicos', 'margem_percent');
            $hasCategoria = column_exists($pdo, 'servicos', 'categoria_id') && table_exists($pdo, 'servico_categorias');
            $categoriaId = $hasCategoria ? safe_int($_POST['categoria_id'] ?? null) : null;
            if ($hasCategoria && $categoriaId) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM servico_categorias WHERE id = :id');
                $stmt->execute(['id' => $categoriaId]);
                if ((int)$stmt->fetchColumn() === 0) {
                    $categoriaId = null;
                }
            }
            $tipo = 'diaria';
            $custo = null;
            $margem = null;
            $preco = null;
            if ($hasPrecificacao) {
                $tipoIn = (string)($_POST['tipo_cobranca'] ?? 'diaria');
                if (in_array($tipoIn, ['diaria', 'empreita', 'a_combinar'], true)) {
                    $tipo = $tipoIn;
                }
                $custo = safe_float($_POST['valor_custo'] ?? null) ?? 0.0;
                $margem = safe_float($_POST['margem_percent'] ?? null) ?? 0.0;
                if ($margem < 0) {
                    $margem = 0.0;
                }
                $preco = round($custo * (1.0 + ($margem / 100.0)), 2);
            } else {
                $preco = safe_float($_POST['preco'] ?? null) ?? 0.0;
            }
            if ($tipo !== 'diaria') {
                $duracao = null;
            }

            if ($nome === '') {
                flash('danger', 'Informe o nome do serviço.');
                redirect('/?p=servicos&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            if ($id) {
                if ($hasPrecificacao) {
                    $sql = 'UPDATE servicos SET nome=:nome, descricao=:descricao, tipo_cobranca=:tipo, valor_custo=:custo, margem_percent=:margem, preco=:preco, duracao_min=:duracao, ativo=:ativo';
                    $params = [
                        'nome' => $nome,
                        'descricao' => $descricao ?: null,
                        'tipo' => $tipo,
                        'custo' => $custo,
                        'margem' => $margem,
                        'preco' => $preco,
                        'duracao' => $duracao,
                        'ativo' => $ativo,
                        'id' => $id,
                    ];
                    if ($hasCategoria) {
                        $sql = str_replace('SET ', 'SET categoria_id=:categoria, ', $sql);
                        $params['categoria'] = $categoriaId ?: null;
                    }
                    $sql .= ' WHERE id=:id';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                } else {
                    $sql = 'UPDATE servicos SET nome=:nome, descricao=:descricao, preco=:preco, duracao_min=:duracao, ativo=:ativo';
                    $params = ['nome' => $nome, 'descricao' => $descricao ?: null, 'preco' => $preco, 'duracao' => $duracao, 'ativo' => $ativo, 'id' => $id];
                    if ($hasCategoria) {
                        $sql = str_replace('SET ', 'SET categoria_id=:categoria, ', $sql);
                        $params['categoria'] = $categoriaId ?: null;
                    }
                    $sql .= ' WHERE id=:id';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                }
                flash('success', 'Serviço atualizado.');
                redirect('/?p=servicos');
            }

            if ($hasPrecificacao) {
                $cols = ['nome', 'descricao', 'tipo_cobranca', 'valor_custo', 'margem_percent', 'preco', 'duracao_min', 'ativo'];
                $vals = [':nome', ':descricao', ':tipo', ':custo', ':margem', ':preco', ':duracao', ':ativo'];
                $params = [
                    'nome' => $nome,
                    'descricao' => $descricao ?: null,
                    'tipo' => $tipo,
                    'custo' => $custo,
                    'margem' => $margem,
                    'preco' => $preco,
                    'duracao' => $duracao,
                    'ativo' => $ativo,
                ];
                if ($hasCategoria) {
                    array_unshift($cols, 'categoria_id');
                    array_unshift($vals, ':categoria');
                    $params['categoria'] = $categoriaId ?: null;
                }
                $stmt = $pdo->prepare('INSERT INTO servicos (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
                $stmt->execute($params);
            } else {
                $cols = ['nome', 'descricao', 'preco', 'duracao_min', 'ativo'];
                $vals = [':nome', ':descricao', ':preco', ':duracao', ':ativo'];
                $params = ['nome' => $nome, 'descricao' => $descricao ?: null, 'preco' => $preco, 'duracao' => $duracao, 'ativo' => $ativo];
                if ($hasCategoria) {
                    array_unshift($cols, 'categoria_id');
                    array_unshift($vals, ':categoria');
                    $params['categoria'] = $categoriaId ?: null;
                }
                $stmt = $pdo->prepare('INSERT INTO servicos (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
                $stmt->execute($params);
            }
            flash('success', 'Serviço criado.');
            redirect('/?p=servicos');
        }

        if ($postP === 'materiais') {
            if (!table_exists($pdo, 'materiais')) {
                flash('danger', 'Tabela de materiais não encontrada. Atualize o banco com o database/schema.sql.');
                redirect('/?p=materiais');
            }

            $nome = trim((string)($_POST['nome'] ?? ''));
            $unidade = trim((string)($_POST['unidade_medida'] ?? 'un'));
            $descricao = trim((string)($_POST['descricao'] ?? ''));
            $custo = safe_float($_POST['valor_custo'] ?? null);
            $venda = safe_float($_POST['valor_venda'] ?? null);

            if (table_exists($pdo, 'medidas')) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM medidas WHERE sigla = :s');
                $stmt->execute(['s' => $unidade]);
                if ((int)$stmt->fetchColumn() === 0) {
                    $unidade = 'un';
                }
            } else {
                $allowed = ['un', 'm', 'm2', 'm3'];
                if (!in_array($unidade, $allowed, true)) {
                    $unidade = 'un';
                }
            }
            if ($custo === null) {
                $custo = 0.0;
            }
            if ($venda === null) {
                $venda = 0.0;
            }
            if ($nome === '') {
                flash('danger', 'Informe o nome do material.');
                redirect('/?p=materiais&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            if ($id) {
                $stmt = $pdo->prepare('UPDATE materiais SET nome=:nome, unidade_medida=:unidade, descricao=:descricao, valor_custo=:custo, valor_venda=:venda WHERE id=:id');
                $stmt->execute(['nome' => $nome, 'unidade' => $unidade, 'descricao' => $descricao ?: null, 'custo' => $custo, 'venda' => $venda, 'id' => $id]);
                flash('success', 'Material atualizado.');
                redirect('/?p=materiais');
            }

            $stmt = $pdo->prepare('INSERT INTO materiais (nome, unidade_medida, descricao, valor_custo, valor_venda) VALUES (:nome,:unidade,:descricao,:custo,:venda)');
            $stmt->execute(['nome' => $nome, 'unidade' => $unidade, 'descricao' => $descricao ?: null, 'custo' => $custo, 'venda' => $venda]);
            flash('success', 'Material criado.');
            redirect('/?p=materiais');
        }

        if ($postP === 'medidas') {
            if (!table_exists($pdo, 'medidas')) {
                flash('danger', 'Tabela de medidas não encontrada. Atualize o banco com o database/schema.sql.');
                redirect('/?p=materiais');
            }

            $nome = trim((string)($_POST['nome'] ?? ''));
            $sigla = trim((string)($_POST['sigla'] ?? ''));

            if ($nome === '' || $sigla === '') {
                flash('danger', 'Informe nome e sigla.');
                redirect('/?p=medidas&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }
            if (strlen($sigla) > 10 || !preg_match('/^[A-Za-z0-9]+$/', $sigla)) {
                flash('danger', 'Sigla inválida. Use apenas letras e números.');
                redirect('/?p=medidas&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            if ($id) {
                $stmt = $pdo->prepare('UPDATE medidas SET nome=:nome, sigla=:sigla WHERE id=:id');
                try {
                    $stmt->execute(['nome' => $nome, 'sigla' => $sigla, 'id' => $id]);
                } catch (Throwable) {
                    flash('danger', 'Não foi possível salvar. Verifique se a sigla já existe.');
                    redirect('/?p=medidas&a=edit&id=' . (int)$id);
                }
                flash('success', 'Medida atualizada.');
                redirect('/?p=medidas');
            }

            $stmt = $pdo->prepare('INSERT INTO medidas (nome, sigla) VALUES (:nome,:sigla)');
            try {
                $stmt->execute(['nome' => $nome, 'sigla' => $sigla]);
            } catch (Throwable) {
                flash('danger', 'Não foi possível criar. Verifique se a sigla já existe.');
                redirect('/?p=medidas&a=create');
            }
            flash('success', 'Medida criada.');
            redirect('/?p=medidas');
        }

        if ($postP === 'agendamentos') {
            $clienteId = safe_int($_POST['cliente_id'] ?? null);
            $servicoId = safe_int($_POST['servico_id'] ?? null);
            $colabId = safe_int($_POST['colaborador_id'] ?? null);
            $dataInicio = dtlocal_to_mysql((string)($_POST['data_inicio'] ?? ''));
            $status = (string)($_POST['status'] ?? 'agendado');

            $isNovoCliente = ((string)($_POST['novo_cliente'] ?? '') === '1');
            if ($isNovoCliente) {
                $nome = trim((string)($_POST['novo_cliente_nome'] ?? ''));
                $cpfCnpj = trim((string)($_POST['novo_cliente_cpf_cnpj'] ?? ''));
                $telefone = trim((string)($_POST['novo_cliente_telefone'] ?? ''));
                $email = trim((string)($_POST['novo_cliente_email'] ?? ''));
                $cep = trim((string)($_POST['novo_cliente_cep'] ?? ''));
                $logradouro = trim((string)($_POST['novo_cliente_logradouro'] ?? ''));
                $numero = trim((string)($_POST['novo_cliente_numero'] ?? ''));
                $complemento = trim((string)($_POST['novo_cliente_complemento'] ?? ''));
                $bairro = trim((string)($_POST['novo_cliente_bairro'] ?? ''));
                $cidade = trim((string)($_POST['novo_cliente_cidade'] ?? ''));
                $uf = trim((string)($_POST['novo_cliente_uf'] ?? ''));

                if ($nome === '') {
                    flash('danger', 'Informe o nome do novo cliente.');
                    redirect('/?p=agendamentos&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                if ($cpfCnpj !== '' && !cpf_cnpj_is_valid($cpfCnpj)) {
                    flash('danger', 'CPF/CNPJ inválido.');
                    redirect('/?p=agendamentos&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                if ($cep !== '' && !cep_is_valid($cep)) {
                    flash('danger', 'CEP inválido.');
                    redirect('/?p=agendamentos&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }

                $stmt = $pdo->prepare('INSERT INTO clientes (nome, cpf_cnpj, telefone, email, cep, logradouro, numero, complemento, bairro, cidade, uf, endereco) VALUES (:nome,:cpf,:tel,:email,:cep,:log,:num,:comp,:bairro,:cidade,:uf,:endereco)');
                $endereco = trim($logradouro . ', ' . $numero . ($bairro ? ' - ' . $bairro : '') . ($cidade ? ' - ' . $cidade : '') . ($uf ? '/' . $uf : ''));
                $cepDigits = digits_only($cep);
                $stmt->execute([
                    'nome' => $nome,
                    'cpf' => $cpfCnpj ?: null,
                    'tel' => $telefone ?: null,
                    'email' => $email ?: null,
                    'cep' => $cepDigits ?: null,
                    'log' => $logradouro ?: null,
                    'num' => $numero ?: null,
                    'comp' => $complemento ?: null,
                    'bairro' => $bairro ?: null,
                    'cidade' => $cidade ?: null,
                    'uf' => $uf ?: null,
                    'endereco' => $endereco ?: null,
                ]);
                $clienteId = (int)$pdo->lastInsertId();
                $areaOk = area_atuacao_cobre($pdo, $cepDigits, $uf ?: null, $cidade ?: null);
                if ($areaOk === false) {
                    flash('warning', 'CEP fora da área de atuação.');
                } elseif ($areaOk === true) {
                    flash('info', 'CEP dentro da área de atuação.');
                }
            }

            $allowed = ['agendado', 'confirmado', 'concluido', 'cancelado'];
            if (table_exists($pdo, 'status_agendamento')) {
                $allowed = array_map(static fn ($r) => (string)$r['codigo'], $pdo->query('SELECT codigo FROM status_agendamento WHERE ativo = 1')->fetchAll());
            }
            if (!in_array($status, $allowed, true)) {
                $status = 'agendado';
            }

            if (!$clienteId) {
                flash('danger', 'Informe o cliente.');
                redirect('/?p=agendamentos&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }
            if (!$dataInicio) {
                flash('danger', 'Informe a data da visita.');
                redirect('/?p=agendamentos&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }
            if (!column_is_nullable($pdo, 'agendamentos', 'servico_id') && !$servicoId) {
                flash('danger', 'Atualize o banco (database/schema.sql) para remover serviço do agendamento.');
                redirect('/?p=agendamentos&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            $user = session_user();
            $userColabId = $user ? safe_int($user['colaborador_id'] ?? null) : null;

            $pdo->beginTransaction();
            try {
                $canEditarMateriais = $user && ($user['role'] ?? '') === 'admin';
                $existing = null;
                if ($id) {
                    $stmt = $pdo->prepare('SELECT * FROM agendamentos WHERE id = :id');
                    $stmt->execute(['id' => $id]);
                    $existing = $stmt->fetch();
                    if (!$existing) {
                        throw new RuntimeException('Agendamento não encontrado.');
                    }
                    if ($userColabId && (int)($existing['colaborador_id'] ?? 0) === (int)$userColabId) {
                        $canEditarMateriais = true;
                    }

                    $stmt = $pdo->prepare('UPDATE agendamentos SET cliente_id=:cliente, colaborador_id=:colab, data_inicio=:ini, status=:status WHERE id=:id');
                    $stmt->execute([
                        'cliente' => $clienteId,
                        'colab' => $colabId,
                        'ini' => $dataInicio,
                        'status' => $status,
                        'id' => $id,
                    ]);
                } else {
                    if (!column_is_nullable($pdo, 'agendamentos', 'data_inicio') && !$dataInicio) {
                        $dataInicio = date('Y-m-d H:i:s');
                    }
                    $stmt = $pdo->prepare('INSERT INTO agendamentos (cliente_id, colaborador_id, servico_id, data_inicio, data_fim, status) VALUES (:cliente,:colab,:servico,:ini,:fim,:status)');
                    $stmt->execute([
                        'cliente' => $clienteId,
                        'colab' => $colabId,
                        'servico' => null,
                        'ini' => $dataInicio,
                        'fim' => null,
                        'status' => $status,
                    ]);
                    $id = (int)$pdo->lastInsertId();
                    if ($userColabId && $colabId && (int)$colabId === (int)$userColabId) {
                        $canEditarMateriais = true;
                    }
                }

                $hasOsVisita = table_exists($pdo, 'ordens_servico')
                    && column_exists($pdo, 'ordens_servico', 'visita_agendada_em')
                    && column_exists($pdo, 'ordens_servico', 'visita_colaborador_id');
                $hasOsLinkAg = $hasOsVisita && column_exists($pdo, 'ordens_servico', 'agendamento_id');

                if ($hasOsVisita) {
                    $stmt = $pdo->prepare('SELECT nome, endereco FROM clientes WHERE id = :id');
                    $stmt->execute(['id' => $clienteId]);
                    $cli = $stmt->fetch() ?: [];
                    $clienteNome = trim((string)($cli['nome'] ?? ''));

                    $titulo = 'Visita - ' . ($clienteNome !== '' ? $clienteNome : ('Cliente #' . (int)$clienteId));
                    $servicoNome = '';

                    if ($hasOsLinkAg) {
                        $stmt = $pdo->prepare('SELECT id, status FROM ordens_servico WHERE agendamento_id = :ag LIMIT 1');
                        $stmt->execute(['ag' => $id]);
                        $osRow = $stmt->fetch();
                        $osId = $osRow ? (int)($osRow['id'] ?? 0) : 0;
                        $osStatus = $osRow ? (string)($osRow['status'] ?? '') : '';

                        if ($osId && $osStatus === 'aguardando_visita') {
                            $stmt = $pdo->prepare('UPDATE ordens_servico SET cliente_id=:cliente, titulo=:titulo, visita_agendada_em=:visita, visita_colaborador_id=:visita_colab WHERE id=:id');
                            $stmt->execute([
                                'cliente' => $clienteId,
                                'titulo' => $titulo,
                                'visita' => $dataInicio,
                                'visita_colab' => $colabId ?: null,
                                'id' => $osId,
                            ]);
                        } elseif (!$osId && $colabId) {
                            $abertura = date('Y-m-d');
                            $stmt = $pdo->prepare("INSERT INTO ordens_servico (agendamento_id, cliente_id, colaborador_id, servico_id, titulo, descricao, valor, visita_agendada_em, visita_colaborador_id, status, data_abertura, data_fechamento) VALUES (:ag,:cliente,NULL,:servico,:titulo,NULL,0.00,:visita,:visita_colab,'aguardando_visita',:abertura,NULL)");
                            $stmt->execute([
                                'ag' => $id,
                                'cliente' => $clienteId,
                                'servico' => null,
                                'titulo' => $titulo,
                                'visita' => $dataInicio,
                                'visita_colab' => $colabId,
                                'abertura' => $abertura,
                            ]);
                        }
                    } elseif (!$existing && $colabId) {
                        $abertura = date('Y-m-d');
                        $stmt = $pdo->prepare("INSERT INTO ordens_servico (cliente_id, colaborador_id, servico_id, titulo, descricao, valor, visita_agendada_em, visita_colaborador_id, status, data_abertura, data_fechamento) VALUES (:cliente,NULL,:servico,:titulo,NULL,0.00,:visita,:visita_colab,'aguardando_visita',:abertura,NULL)");
                        $stmt->execute([
                            'cliente' => $clienteId,
                            'servico' => null,
                            'titulo' => $titulo,
                            'visita' => $dataInicio,
                            'visita_colab' => $colabId,
                            'abertura' => $abertura,
                        ]);
                    }

                    if ($colabId && table_exists($pdo, 'sms_outbox')) {
                        $stmt = $pdo->prepare('SELECT nome, telefone FROM colaboradores WHERE id = :id');
                        $stmt->execute(['id' => $colabId]);
                        $co = $stmt->fetch() ?: [];
                        $tel = digits_only((string)($co['telefone'] ?? ''));
                        if ($tel !== '') {
                            $dtFmt = $dataInicio ? date('d/m/Y H:i', strtotime((string)$dataInicio)) : '';
                            $msg = 'Nova visita agendada';
                            if ($clienteNome !== '') {
                                $msg .= ': ' . $clienteNome;
                            }
                            if ($servicoNome !== '') {
                                $msg .= ' - ' . $servicoNome;
                            }
                            if ($dtFmt !== '') {
                                $msg .= ' em ' . $dtFmt;
                            }
                            $msg .= '. Acesse o sistema para ver.';

                            $stmt = $pdo->prepare('INSERT INTO sms_outbox (destino, mensagem) VALUES (:d,:m)');
                            $stmt->execute(['d' => $tel, 'm' => $msg]);
                        }
                    }
                }

                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash('danger', 'Não foi possível salvar o agendamento.');
                redirect('/?p=agendamentos&a=' . ($id ? 'edit&id=' . (int)$id : 'create'));
            }

            flash('success', 'Agendamento salvo.');
            redirect('/?p=agendamentos');
        }

        if ($postP === 'visitas') {
            if (!table_exists($pdo, 'ordens_servico')) {
                flash('danger', 'Tabela de ordens de serviço não encontrada.');
                redirect('/?p=dashboard');
            }
            $osId = safe_int($_GET['id'] ?? null);
            if (!$osId) {
                redirect('/?p=visitas');
            }

            $user = session_user();
            $userColabId = $user ? ($user['colaborador_id'] ?? null) : null;
            $stmt = $pdo->prepare('SELECT id, visita_colaborador_id, status FROM ordens_servico WHERE id = :id');
            $stmt->execute(['id' => $osId]);
            $os = $stmt->fetch();
            if (!$os) {
                flash('danger', 'Visita não encontrada.');
                redirect('/?p=visitas');
            }
            if (($user['role'] ?? '') !== 'admin') {
                if (!is_int($userColabId) || $userColabId <= 0 || (int)($os['visita_colaborador_id'] ?? 0) !== $userColabId) {
                    flash('danger', 'Você não tem permissão para acessar esta visita.');
                    redirect('/?p=visitas');
                }
            }

            require_csrf();
            if ($postA === 'visitar') {
                $stmt = $pdo->prepare("UPDATE ordens_servico SET status = 'aberta' WHERE id = :id AND status = 'aguardando_visita'");
                $stmt->execute(['id' => $osId]);
                redirect('/?p=ordens&a=edit&id=' . (int)$osId);
            }
            if ($postA === 'cancelar') {
                $stmt = $pdo->prepare("UPDATE ordens_servico SET status = 'cancelada' WHERE id = :id");
                $stmt->execute(['id' => $osId]);
                flash('success', 'Visita cancelada.');
                redirect('/?p=visitas');
            }
            redirect('/?p=visitas');
        }

        if ($postP === 'ordens') {
            $clienteId = safe_int($_POST['cliente_id'] ?? null);
            $titulo = trim((string)($_POST['titulo'] ?? ''));
            $descricao = trim((string)($_POST['descricao'] ?? ''));
            $valorInput = safe_float($_POST['valor'] ?? null) ?? 0.0;
            $status = (string)($_POST['status'] ?? 'aguardando_visita');
            $abertura = trim((string)($_POST['data_abertura'] ?? ''));
            $fechamento = trim((string)($_POST['data_fechamento'] ?? ''));
            $visitaAgendada = dtlocal_to_mysql((string)($_POST['visita_agendada_em'] ?? ''));
            $visitaColabId = safe_int($_POST['visita_colaborador_id'] ?? null);

            $hasOsServicos = table_exists($pdo, 'os_servicos');
            $hasOsMateriais = table_exists($pdo, 'os_materiais');
            $allowed = $hasOsServicos ? ['aguardando_visita', 'aberta', 'em_andamento', 'concluida', 'cancelada'] : ['aberta', 'em_andamento', 'concluida', 'cancelada'];
            if (!in_array($status, $allowed, true)) {
                $status = $hasOsServicos ? 'aguardando_visita' : 'aberta';
            }

            if (!$clienteId || $titulo === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $abertura)) {
                flash('danger', 'Informe cliente, título e data de abertura.');
                redirect('/?p=ordens&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }

            if ($fechamento !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechamento)) {
                $fechamento = '';
            }

            $valor = $status === 'aguardando_visita' ? 0.0 : $valorInput;

            $legacyServicoId = safe_int($_POST['servico_id'] ?? null);
            $legacyColabId = safe_int($_POST['colaborador_id'] ?? null);
            $osServicoIds = $_POST['os_servico_id'] ?? [];
            $osServicoColabIds = $_POST['os_servico_colaborador_id'] ?? [];
            if (!is_array($osServicoIds)) {
                $osServicoIds = [];
            }
            if (!is_array($osServicoColabIds)) {
                $osServicoColabIds = [];
            }
            $osServicos = [];
            if ($hasOsServicos) {
                $max = max(count($osServicoIds), count($osServicoColabIds));
                for ($i = 0; $i < $max; $i++) {
                    $sid = safe_int($osServicoIds[$i] ?? null);
                    if (!$sid) {
                        continue;
                    }
                    $cid = safe_int($osServicoColabIds[$i] ?? null);
                    $osServicos[] = ['servico_id' => $sid, 'colaborador_id' => $cid];
                }
                if (empty($osServicos)) {
                    flash('danger', 'Informe ao menos um serviço.');
                    redirect('/?p=ordens&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                $legacyServicoId = $osServicos[0]['servico_id'] ?? null;
                $legacyColabId = $osServicos[0]['colaborador_id'] ?? null;
            }

            $osMaterialIds = $_POST['os_material_id'] ?? [];
            $osMaterialQt = $_POST['os_material_qtd'] ?? [];
            $osMaterialCusto = $_POST['os_material_custo'] ?? [];
            $osMaterialVenda = $_POST['os_material_venda'] ?? [];
            $osMaterialDesc = $_POST['os_material_desc'] ?? [];
            if (!is_array($osMaterialIds)) {
                $osMaterialIds = [];
            }
            if (!is_array($osMaterialQt)) {
                $osMaterialQt = [];
            }
            if (!is_array($osMaterialCusto)) {
                $osMaterialCusto = [];
            }
            if (!is_array($osMaterialVenda)) {
                $osMaterialVenda = [];
            }
            if (!is_array($osMaterialDesc)) {
                $osMaterialDesc = [];
            }
            $osMateriais = [];
            if ($hasOsMateriais) {
                $maxM = max(count($osMaterialIds), count($osMaterialQt), count($osMaterialCusto), count($osMaterialVenda), count($osMaterialDesc));
                for ($i = 0; $i < $maxM; $i++) {
                    $mid = safe_int($osMaterialIds[$i] ?? null);
                    if (!$mid) {
                        continue;
                    }
                    $qt = safe_float($osMaterialQt[$i] ?? null);
                    $qt = $qt === null ? 1.0 : max(0.0, $qt);
                    $custo = safe_float($osMaterialCusto[$i] ?? null) ?? 0.0;
                    $venda = safe_float($osMaterialVenda[$i] ?? null) ?? 0.0;
                    $desc = trim((string)($osMaterialDesc[$i] ?? ''));
                    $osMateriais[] = [
                        'material_id' => $mid,
                        'quantidade' => $qt,
                        'descricao' => $desc !== '' ? $desc : null,
                        'valor_custo' => $custo,
                        'valor_venda' => $venda,
                    ];
                }
            }

            $hasVisitaAgendadaCol = column_exists($pdo, 'ordens_servico', 'visita_agendada_em');
            $hasVisitaColabCol = column_exists($pdo, 'ordens_servico', 'visita_colaborador_id');

            if ($id) {
                $sql = 'UPDATE ordens_servico SET cliente_id=:cliente, colaborador_id=:colab, servico_id=:servico, titulo=:titulo, descricao=:descricao, valor=:valor, status=:status, data_abertura=:abertura, data_fechamento=:fechamento';
                if ($hasVisitaAgendadaCol) {
                    $sql .= ', visita_agendada_em=:visita';
                }
                if ($hasVisitaColabCol) {
                    $sql .= ', visita_colaborador_id=:visita_colab';
                }
                $sql .= ' WHERE id=:id';
                $stmt = $pdo->prepare($sql);
                $params = [
                    'cliente' => $clienteId,
                    'colab' => $legacyColabId,
                    'servico' => $legacyServicoId,
                    'titulo' => $titulo,
                    'descricao' => $descricao ?: null,
                    'valor' => $valor,
                    'status' => $status,
                    'abertura' => $abertura,
                    'fechamento' => $fechamento !== '' ? $fechamento : null,
                    'id' => $id,
                ];
                if ($hasVisitaAgendadaCol) {
                    $params['visita'] = $visitaAgendada;
                }
                if ($hasVisitaColabCol) {
                    $params['visita_colab'] = $visitaColabId;
                }
                $stmt->execute($params);

                if ($hasOsServicos) {
                    $pdo->prepare('DELETE FROM os_servicos WHERE os_id = :id')->execute(['id' => $id]);
                    $stmtIns = $pdo->prepare('INSERT INTO os_servicos (os_id, servico_id, colaborador_id) VALUES (:os,:serv,:colab)');
                    foreach ($osServicos as $it) {
                        $stmtIns->execute([
                            'os' => $id,
                            'serv' => (int)$it['servico_id'],
                            'colab' => $it['colaborador_id'] ? (int)$it['colaborador_id'] : null,
                        ]);
                    }
                }
                if ($hasOsMateriais) {
                    $pdo->prepare('DELETE FROM os_materiais WHERE os_id = :id')->execute(['id' => $id]);
                    if (!empty($osMateriais)) {
                        $matRef = $pdo->query('SELECT id, unidade_medida, valor_custo, valor_venda FROM materiais')->fetchAll();
                        $matMap = [];
                        foreach ($matRef as $mr) {
                            $matMap[(int)$mr['id']] = $mr;
                        }
                        $stmtInsM = $pdo->prepare('INSERT INTO os_materiais (os_id, material_id, quantidade, unidade_medida, descricao, valor_custo, valor_venda) VALUES (:os,:mat,:qt,:un,:desc,:custo,:venda)');
                        foreach ($osMateriais as $m) {
                            $ref = $matMap[(int)$m['material_id']] ?? null;
                            $un = is_array($ref) ? (string)($ref['unidade_medida'] ?? 'un') : 'un';
                            $stmtInsM->execute([
                                'os' => $id,
                                'mat' => (int)$m['material_id'],
                                'qt' => (float)$m['quantidade'],
                                'un' => $un,
                                'desc' => $m['descricao'],
                                'custo' => (float)$m['valor_custo'],
                                'venda' => (float)$m['valor_venda'],
                            ]);
                        }
                    }
                }

                flash('success', 'Ordem de serviço atualizada.');
                redirect('/?p=ordens');
            }

            $cols = ['cliente_id', 'colaborador_id', 'servico_id', 'titulo', 'descricao', 'valor', 'status', 'data_abertura', 'data_fechamento'];
            $vals = [':cliente', ':colab', ':servico', ':titulo', ':descricao', ':valor', ':status', ':abertura', ':fechamento'];
            if ($hasVisitaAgendadaCol) {
                $cols[] = 'visita_agendada_em';
                $vals[] = ':visita';
            }
            if ($hasVisitaColabCol) {
                $cols[] = 'visita_colaborador_id';
                $vals[] = ':visita_colab';
            }
            $stmt = $pdo->prepare('INSERT INTO ordens_servico (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
            $params = [
                'cliente' => $clienteId,
                'colab' => $legacyColabId,
                'servico' => $legacyServicoId,
                'titulo' => $titulo,
                'descricao' => $descricao ?: null,
                'valor' => $valor,
                'status' => $status,
                'abertura' => $abertura,
                'fechamento' => $fechamento !== '' ? $fechamento : null,
            ];
            if ($hasVisitaAgendadaCol) {
                $params['visita'] = $visitaAgendada;
            }
            if ($hasVisitaColabCol) {
                $params['visita_colab'] = $visitaColabId;
            }
            $stmt->execute($params);
            $newId = (int)$pdo->lastInsertId();

            if ($hasOsServicos) {
                $stmtIns = $pdo->prepare('INSERT INTO os_servicos (os_id, servico_id, colaborador_id) VALUES (:os,:serv,:colab)');
                foreach ($osServicos as $it) {
                    $stmtIns->execute([
                        'os' => $newId,
                        'serv' => (int)$it['servico_id'],
                        'colab' => $it['colaborador_id'] ? (int)$it['colaborador_id'] : null,
                    ]);
                }
            }
            if ($hasOsMateriais && !empty($osMateriais)) {
                $matRef = $pdo->query('SELECT id, unidade_medida, valor_custo, valor_venda FROM materiais')->fetchAll();
                $matMap = [];
                foreach ($matRef as $mr) {
                    $matMap[(int)$mr['id']] = $mr;
                }
                $stmtInsM = $pdo->prepare('INSERT INTO os_materiais (os_id, material_id, quantidade, unidade_medida, descricao, valor_custo, valor_venda) VALUES (:os,:mat,:qt,:un,:desc,:custo,:venda)');
                foreach ($osMateriais as $m) {
                    $ref = $matMap[(int)$m['material_id']] ?? null;
                    $un = is_array($ref) ? (string)($ref['unidade_medida'] ?? 'un') : 'un';
                    $stmtInsM->execute([
                        'os' => $newId,
                        'mat' => (int)$m['material_id'],
                        'qt' => (float)$m['quantidade'],
                        'un' => $un,
                        'desc' => $m['descricao'],
                        'custo' => (float)$m['valor_custo'],
                        'venda' => (float)$m['valor_venda'],
                    ]);
                }
            }

            flash('success', 'Ordem de serviço criada.');
            redirect('/?p=ordens');
        }

        if ($postP === 'configuracoes') {
            if ($postA === 'area_add' || $postA === 'area_migrate' || $postA === 'area_delete') {
                $token = $_POST['csrf'] ?? '';
                $ok = is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
                if (!$ok) {
                    set_area_debug('danger', 'CSRF inválido (cookie de sessão não veio no POST). Abra o sistema fora de iframe/“site dentro de site” e tente novamente.');
                }
            }
            require_csrf();
            $user = session_user();
            if (!$user || !user_is_admin($pdo, $user)) {
                $msg = 'Acesso restrito ao administrador.';
                flash('danger', $msg);
                if ($postA === 'area_add' || $postA === 'area_migrate' || $postA === 'area_delete') {
                    set_area_debug('danger', $msg);
                    redirect('/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg));
                }
                redirect('/?p=configuracoes&err=' . urlencode($msg));
            }

            if ($postA === 'area_add') {
                if (!table_exists($pdo, 'area_atuacao_cidades')) {
                    $msg = 'Tabela de área de atuação não encontrada. Atualize o banco com o database/schema.sql.';
                    set_area_debug('danger', $msg);
                    area_reply_page('Não foi possível salvar', 'danger', $msg, '/?p=configuracoes&t=area_atuacao');
                }
                $uf = strtoupper(trim((string)($_POST['uf'] ?? '')));
                $cidade = trim((string)($_POST['cidade'] ?? ''));
                $cep = trim((string)($_POST['cep'] ?? ''));
                $ativo = isset($_POST['ativo']) ? 1 : 0;
                if ($uf === '' || !preg_match('/^[A-Z]{2}$/', $uf)) {
                    $msg = 'UF inválida.';
                    set_area_debug('danger', $msg);
                    area_reply_page('Não foi possível salvar', 'danger', $msg, '/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg));
                }
                if ($cidade === '') {
                    $msg = 'Informe a cidade.';
                    set_area_debug('danger', $msg);
                    area_reply_page('Não foi possível salvar', 'danger', $msg, '/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg));
                }
                if (strlen($cidade) > 120) {
                    $msg = 'Cidade muito longa.';
                    set_area_debug('danger', $msg);
                    area_reply_page('Não foi possível salvar', 'danger', $msg, '/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg));
                }
                $hasCepCol = column_exists($pdo, 'area_atuacao_cidades', 'cep');
                $hasPrefixCol = column_exists($pdo, 'area_atuacao_cidades', 'cep_prefix');

                $cepDigits = digits_only($cep);
                $cepLen = strlen($cepDigits);
                $cepVal = '';
                $prefixVal = '';
                if ($cepLen === 0) {
                    $cepVal = '';
                    $prefixVal = '';
                } elseif ($cepLen === 8) {
                    $cepVal = $cepDigits;
                    $prefixVal = substr($cepDigits, 0, 5);
                } elseif ($cepLen === 5) {
                    $cepVal = '';
                    $prefixVal = $cepDigits;
                } else {
                    $msg = 'CEP inválido. Use 8 dígitos (56500-000) ou a faixa com 5 dígitos (56500).';
                    set_area_debug('danger', $msg);
                    area_reply_page('Não foi possível salvar', 'danger', $msg, '/?p=configuracoes&t=area_atuacao&err=' . urlencode($msg));
                }

                if (!$hasCepCol) {
                    $cepVal = '';
                }
                if (!$hasPrefixCol) {
                    $prefixVal = '';
                }

                $cols = ['cidade', 'uf', 'ativo'];
                $vals = [':cidade', ':uf', ':ativo'];
                $params = ['cidade' => $cidade, 'uf' => $uf, 'ativo' => $ativo];
                if ($hasCepCol) {
                    $cols[] = 'cep';
                    $vals[] = ':cep';
                    $params['cep'] = $cepVal;
                }
                if ($hasPrefixCol) {
                    $cols[] = 'cep_prefix';
                    $vals[] = ':prefix';
                    $params['prefix'] = $prefixVal;
                }
                set_area_debug('info', 'Inserindo no banco: cidade=' . $cidade . ' uf=' . $uf . ' cep=' . ($cepVal !== '' ? $cepVal : '-') . ' faixa=' . ($prefixVal !== '' ? $prefixVal : '-') . ' ativo=' . (string)$ativo);
                $stmt = $pdo->prepare('INSERT INTO area_atuacao_cidades (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
                try {
                    $stmt->execute($params);
                } catch (Throwable $e) {
                    $msg = 'Não foi possível cadastrar.';
                    if (is_int($e->getCode()) && (int)$e->getCode() === 23000) {
                        if (index_exists($pdo, 'area_atuacao_cidades', 'uq_area_atuacao_cidade_uf')) {
                            $msg = 'Não foi possível cadastrar. Seu banco ainda está com UNIQUE por cidade/UF. Atualize o banco e remova o índice uq_area_atuacao_cidade_uf.';
                        } else {
                            $msg = 'Não foi possível cadastrar. Já existe uma área com esse CEP/faixa.';
                        }
                    }
                    $em = trim((string)$e->getMessage());
                    if ($em !== '') {
                        $msg = $msg . ' Detalhes: ' . $em;
                    }
                    flash('danger', $msg);
                    set_area_debug('danger', $msg);
                    area_reply_page('Erro ao cadastrar', 'danger', $msg, '/?p=configuracoes&t=area_atuacao&err=' . urlencode(substr($msg, 0, 220)));
                }
                $newId = (int)$pdo->lastInsertId();
                $okMsg = 'Área cadastrada. ID: ' . (string)$newId;
                set_area_debug('success', $okMsg);
                area_reply_page('Sucesso', 'success', $okMsg, '/?p=configuracoes&t=area_atuacao&msg=' . urlencode($okMsg));
            }

            if ($postA === 'area_migrate') {
                if (!ensure_area_atuacao_schema($pdo)) {
                    $det = area_atuacao_last_schema_error();
                    $msg = 'Não foi possível atualizar o banco automaticamente.' . ($det !== '' ? (' Detalhes: ' . $det) : '');
                    flash('danger', $msg);
                    redirect('/?p=configuracoes&t=area_atuacao&err=' . urlencode(substr($msg, 0, 220)));
                } else {
                    $okMsg = 'Banco atualizado para área de atuação.';
                    flash('success', $okMsg);
                    redirect('/?p=configuracoes&t=area_atuacao&msg=' . urlencode($okMsg));
                }
                redirect('/?p=configuracoes&t=area_atuacao');
            }

            if ($postA === 'area_delete') {
                if (!table_exists($pdo, 'area_atuacao_cidades')) {
                    redirect('/?p=configuracoes&t=area_atuacao');
                }
                $cid = safe_int($_GET['id'] ?? null);
                if ($cid) {
                    $stmt = $pdo->prepare('DELETE FROM area_atuacao_cidades WHERE id = :id');
                    $stmt->execute(['id' => $cid]);
                    flash('success', 'Cidade excluída.');
                }
                redirect('/?p=configuracoes&t=area_atuacao');
            }

            if ($postA === 'status_save') {
                if (!table_exists($pdo, 'status_agendamento')) {
                    flash('danger', 'Tabela de status não encontrada. Atualize o banco com o database/schema.sql.');
                    redirect('/?p=configuracoes&t=status');
                }
                $sid = safe_int($_GET['id'] ?? null);
                $codigo = trim((string)($_POST['codigo'] ?? ''));
                $nome = trim((string)($_POST['nome'] ?? ''));
                $ativo = isset($_POST['ativo']) ? 1 : 0;
                if ($codigo === '' || $nome === '') {
                    flash('danger', 'Informe código e nome.');
                    redirect('/?p=configuracoes&t=status' . ($sid ? '&sid=' . (int)$sid : ''));
                }
                if (strlen($codigo) > 40 || !preg_match('/^[A-Za-z0-9_]+$/', $codigo)) {
                    flash('danger', 'Código inválido. Use apenas letras, números e _.');
                    redirect('/?p=configuracoes&t=status' . ($sid ? '&sid=' . (int)$sid : ''));
                }
                if (strlen($nome) > 80) {
                    flash('danger', 'Nome muito longo.');
                    redirect('/?p=configuracoes&t=status' . ($sid ? '&sid=' . (int)$sid : ''));
                }
                if ($sid) {
                    $stmt = $pdo->prepare('UPDATE status_agendamento SET codigo=:codigo, nome=:nome, ativo=:ativo WHERE id=:id');
                    try {
                        $stmt->execute(['codigo' => $codigo, 'nome' => $nome, 'ativo' => $ativo, 'id' => $sid]);
                    } catch (Throwable) {
                        flash('danger', 'Não foi possível salvar. Verifique se o código já existe.');
                        redirect('/?p=configuracoes&t=status&sid=' . (int)$sid);
                    }
                    flash('success', 'Status atualizado.');
                    redirect('/?p=configuracoes&t=status');
                }
                $stmt = $pdo->prepare('INSERT INTO status_agendamento (codigo, nome, ativo) VALUES (:codigo,:nome,:ativo)');
                try {
                    $stmt->execute(['codigo' => $codigo, 'nome' => $nome, 'ativo' => $ativo]);
                } catch (Throwable) {
                    flash('danger', 'Não foi possível criar. Verifique se o código já existe.');
                    redirect('/?p=configuracoes&t=status');
                }
                flash('success', 'Status criado.');
                redirect('/?p=configuracoes&t=status');
            }

            if ($postA === 'status_delete') {
                if (!table_exists($pdo, 'status_agendamento')) {
                    redirect('/?p=configuracoes&t=status');
                }
                $sid = safe_int($_GET['id'] ?? null);
                if ($sid) {
                    $stmt = $pdo->prepare('DELETE FROM status_agendamento WHERE id = :id');
                    $stmt->execute(['id' => $sid]);
                    flash('success', 'Status excluído.');
                }
                redirect('/?p=configuracoes&t=status');
            }

            if ($postA === 'perfil_save') {
                if (!table_exists($pdo, 'perfis')) {
                    flash('danger', 'Tabela de perfis não encontrada. Atualize o banco com o database/schema.sql.');
                    redirect('/?p=configuracoes&t=perfis');
                }
                $pid = safe_int($_GET['id'] ?? null);
                $codigo = trim((string)($_POST['codigo'] ?? ''));
                $nome = trim((string)($_POST['nome'] ?? ''));
                $ativo = isset($_POST['ativo']) ? 1 : 0;
                if ($codigo === '' || $nome === '') {
                    flash('danger', 'Informe código e nome.');
                    redirect('/?p=configuracoes&t=perfis' . ($pid ? '&pid=' . (int)$pid : ''));
                }
                if (strlen($codigo) > 40 || !preg_match('/^[A-Za-z0-9_]+$/', $codigo)) {
                    flash('danger', 'Código inválido. Use apenas letras, números e _.');
                    redirect('/?p=configuracoes&t=perfis' . ($pid ? '&pid=' . (int)$pid : ''));
                }
                if (strlen($nome) > 80) {
                    flash('danger', 'Nome muito longo.');
                    redirect('/?p=configuracoes&t=perfis' . ($pid ? '&pid=' . (int)$pid : ''));
                }
                if ($pid) {
                    $stmt = $pdo->prepare('UPDATE perfis SET codigo=:codigo, nome=:nome, ativo=:ativo WHERE id=:id');
                    try {
                        $stmt->execute(['codigo' => $codigo, 'nome' => $nome, 'ativo' => $ativo, 'id' => $pid]);
                    } catch (Throwable) {
                        flash('danger', 'Não foi possível salvar. Verifique se o código já existe.');
                        redirect('/?p=configuracoes&t=perfis&pid=' . (int)$pid);
                    }
                    flash('success', 'Perfil atualizado.');
                    redirect('/?p=configuracoes&t=perfis');
                }
                $stmt = $pdo->prepare('INSERT INTO perfis (codigo, nome, ativo) VALUES (:codigo,:nome,:ativo)');
                try {
                    $stmt->execute(['codigo' => $codigo, 'nome' => $nome, 'ativo' => $ativo]);
                } catch (Throwable) {
                    flash('danger', 'Não foi possível criar. Verifique se o código já existe.');
                    redirect('/?p=configuracoes&t=perfis');
                }
                flash('success', 'Perfil criado.');
                redirect('/?p=configuracoes&t=perfis');
            }

            if ($postA === 'perfil_delete') {
                if (!table_exists($pdo, 'perfis')) {
                    redirect('/?p=configuracoes&t=perfis');
                }
                $pid = safe_int($_GET['id'] ?? null);
                if ($pid) {
                    $stmt = $pdo->prepare('DELETE FROM perfis WHERE id = :id');
                    $stmt->execute(['id' => $pid]);
                    flash('success', 'Perfil excluído.');
                }
                redirect('/?p=configuracoes&t=perfis');
            }

            if ($postA === 'perfil_perms_save') {
                if (!table_exists($pdo, 'perfil_permissoes')) {
                    flash('danger', 'Tabela de permissões não encontrada. Atualize o banco com o database/schema.sql.');
                    redirect('/?p=configuracoes&t=perfis');
                }
                $pid = safe_int($_POST['perfil_id'] ?? null);
                if (!$pid) {
                    redirect('/?p=configuracoes&t=perfis');
                }
                $pages = $_POST['paginas'] ?? [];
                if (!is_array($pages)) {
                    $pages = [];
                }
                $allowed = ['dashboard', 'painel_colaborador', 'ordens', 'agendamentos', 'visitas', 'clientes', 'colaboradores', 'servicos', 'materiais', 'medidas', 'usuarios', 'configuracoes'];
                $clean = [];
                foreach ($pages as $pg) {
                    $pg = (string)$pg;
                    if (in_array($pg, $allowed, true)) {
                        $clean[] = $pg;
                    }
                }
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare('DELETE FROM perfil_permissoes WHERE perfil_id = :p');
                    $stmt->execute(['p' => $pid]);
                    if (!empty($clean)) {
                        $stmtIns = $pdo->prepare('INSERT INTO perfil_permissoes (perfil_id, pagina) VALUES (:p,:pg)');
                        foreach ($clean as $pg) {
                            $stmtIns->execute(['p' => $pid, 'pg' => $pg]);
                        }
                    }
                    $pdo->commit();
                } catch (Throwable) {
                    $pdo->rollBack();
                    flash('danger', 'Não foi possível salvar permissões.');
                    redirect('/?p=configuracoes&t=perfis&pid=' . (int)$pid);
                }
                flash('success', 'Permissões salvas.');
                redirect('/?p=configuracoes&t=perfis&pid=' . (int)$pid);
            }

            if ($postA === 'integracoes_save') {
                if (!table_exists($pdo, 'configuracoes')) {
                    flash('danger', 'Tabela de configurações não encontrada. Atualize o banco com o database/schema.sql.');
                    redirect('/?p=configuracoes&t=integracoes');
                }
                $colsOk = column_exists($pdo, 'configuracoes', 'integracoes_api_key')
                    && column_exists($pdo, 'configuracoes', 'evolution_base_url')
                    && column_exists($pdo, 'configuracoes', 'evolution_instance')
                    && column_exists($pdo, 'configuracoes', 'evolution_api_key')
                    && column_exists($pdo, 'configuracoes', 'typebot_webhook_url');
                if (!$colsOk) {
                    flash('danger', 'Atualize o banco com o database/schema.sql para habilitar integrações.');
                    redirect('/?p=configuracoes&t=integracoes');
                }

                $apiKey = trim((string)($_POST['integracoes_api_key'] ?? ''));
                $evoBase = trim((string)($_POST['evolution_base_url'] ?? ''));
                $evoInst = trim((string)($_POST['evolution_instance'] ?? ''));
                $evoKey = trim((string)($_POST['evolution_api_key'] ?? ''));
                $tbUrl = trim((string)($_POST['typebot_webhook_url'] ?? ''));

                if ($apiKey !== '' && strlen($apiKey) < 8) {
                    flash('danger', 'A chave da API deve ter pelo menos 8 caracteres.');
                    redirect('/?p=configuracoes&t=integracoes');
                }
                if ($evoBase !== '' && filter_var($evoBase, FILTER_VALIDATE_URL) === false) {
                    flash('danger', 'URL do Evolution inválida.');
                    redirect('/?p=configuracoes&t=integracoes');
                }
                if ($tbUrl !== '' && filter_var($tbUrl, FILTER_VALIDATE_URL) === false) {
                    flash('danger', 'URL do Typebot inválida.');
                    redirect('/?p=configuracoes&t=integracoes');
                }
                if ($evoBase !== '' && ($evoInst === '' || $evoKey === '')) {
                    flash('danger', 'Preencha URL, Instância e API Key do Evolution.');
                    redirect('/?p=configuracoes&t=integracoes');
                }

                $stmt = $pdo->prepare('UPDATE configuracoes SET integracoes_api_key=:api_key, evolution_base_url=:evo_base, evolution_instance=:evo_inst, evolution_api_key=:evo_key, typebot_webhook_url=:tb_url WHERE id=1');
                $stmt->execute([
                    'api_key' => $apiKey !== '' ? $apiKey : null,
                    'evo_base' => $evoBase !== '' ? $evoBase : null,
                    'evo_inst' => $evoInst !== '' ? $evoInst : null,
                    'evo_key' => $evoKey !== '' ? $evoKey : null,
                    'tb_url' => $tbUrl !== '' ? $tbUrl : null,
                ]);
                flash('success', 'Integrações salvas.');
                redirect('/?p=configuracoes&t=integracoes');
            }

            $empresaNome = trim((string)($_POST['empresa_nome'] ?? ''));
            $empresaTelefone = trim((string)($_POST['empresa_telefone'] ?? ''));
            $empresaEmail = trim((string)($_POST['empresa_email'] ?? ''));
            $empresaEndereco = trim((string)($_POST['empresa_endereco'] ?? ''));
            $empresaSobre = trim((string)($_POST['empresa_sobre'] ?? ''));
            $tema = (string)($_POST['tema'] ?? 'claro');
            $corPrimaria = trim((string)($_POST['cor_primaria'] ?? '#0d6efd'));

            if ($empresaNome === '') {
                $empresaNome = 'Minha Empresa';
            }
            if (!in_array($tema, ['claro', 'escuro'], true)) {
                $tema = 'claro';
            }
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $corPrimaria)) {
                $corPrimaria = '#0d6efd';
            }

            $logoArquivo = $settings['logo_arquivo'] ?? null;
            $maxMb = (int)($config['app']['max_upload_mb'] ?? 3);
            $maxBytes = max(1, $maxMb) * 1024 * 1024;

            if (isset($_FILES['logo']) && is_array($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (($_FILES['logo']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                    flash('danger', 'Falha ao enviar a logo.');
                    redirect('/?p=configuracoes');
                }
                if ((int)($_FILES['logo']['size'] ?? 0) > $maxBytes) {
                    flash('danger', 'A logo excede o tamanho máximo.');
                    redirect('/?p=configuracoes');
                }

                $tmp = (string)($_FILES['logo']['tmp_name'] ?? '');
                $info = @getimagesize($tmp);
                if (!$info || !isset($info['mime'])) {
                    flash('danger', 'Arquivo inválido. Envie uma imagem.');
                    redirect('/?p=configuracoes');
                }

                $mime = (string)$info['mime'];
                $ext = '';
                if ($mime === 'image/png') {
                    $ext = 'png';
                } elseif ($mime === 'image/jpeg') {
                    $ext = 'jpg';
                } elseif ($mime === 'image/webp') {
                    $ext = 'webp';
                }
                if ($ext === '') {
                    flash('danger', 'Formato de imagem não suportado. Use PNG, JPG ou WEBP.');
                    redirect('/?p=configuracoes');
                }

                $uploadsDir = __DIR__ . '/uploads';
                if (!is_dir($uploadsDir)) {
                    mkdir($uploadsDir, 0755, true);
                }

                $newFile = 'uploads/logo-' . date('YmdHis') . '.' . $ext;
                $dest = __DIR__ . '/' . $newFile;
                if (!move_uploaded_file($tmp, $dest)) {
                    flash('danger', 'Não foi possível salvar a logo.');
                    redirect('/?p=configuracoes');
                }

                if (is_string($logoArquivo) && strpos(str_replace('\\', '/', $logoArquivo), 'uploads/') === 0) {
                    $old = __DIR__ . '/' . $logoArquivo;
                    if (is_file($old)) {
                        @unlink($old);
                    }
                }
                $logoArquivo = $newFile;
            }

            $stmt = $pdo->prepare('UPDATE configuracoes SET empresa_nome=:nome, empresa_telefone=:tel, empresa_email=:email, empresa_endereco=:end, empresa_sobre=:sobre, logo_arquivo=:logo, tema=:tema, cor_primaria=:cor WHERE id=1');
            $stmt->execute([
                'nome' => $empresaNome,
                'tel' => $empresaTelefone ?: null,
                'email' => $empresaEmail ?: null,
                'end' => $empresaEndereco ?: null,
                'sobre' => $empresaSobre ?: null,
                'logo' => $logoArquivo ?: null,
                'tema' => $tema,
                'cor' => $corPrimaria,
            ]);

            flash('success', 'Configurações salvas.');
            redirect('/?p=configuracoes');
        }

        if ($postP === 'usuarios') {
            $nome = trim((string)($_POST['nome'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $ativo = isset($_POST['ativo']) ? 1 : 0;
            $perfilId = safe_int($_POST['perfil_id'] ?? null);
            $senha = (string)($_POST['senha'] ?? '');
            $senha2 = (string)($_POST['senha2'] ?? '');
            $hasPerfilIdCol = column_exists($pdo, 'usuarios', 'perfil_id') && table_exists($pdo, 'perfis');
            $hasColaboradorIdCol = column_exists($pdo, 'usuarios', 'colaborador_id');
            $perfilCodigo = '';

            if ($nome === '' || $email === '') {
                flash('danger', 'Informe nome e email.');
                redirect('/?p=usuarios&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }
            if ($hasPerfilIdCol) {
                if (!$perfilId) {
                    flash('danger', 'Selecione o perfil.');
                    redirect('/?p=usuarios&a=' . ($id ? 'edit&id=' . (int)$id : 'create'));
                }
                $stmt = $pdo->prepare('SELECT codigo FROM perfis WHERE id = :id AND ativo = 1');
                $stmt->execute(['id' => $perfilId]);
                $perfilCodigo = trim((string)$stmt->fetchColumn());
                if ($perfilCodigo === '') {
                    flash('danger', 'Perfil inválido.');
                    redirect('/?p=usuarios&a=' . ($id ? 'edit&id=' . (int)$id : 'create'));
                }
                $role = $perfilCodigo === 'admin' ? 'admin' : 'atendente';
            } else {
                $role = (string)($_POST['role'] ?? 'atendente');
                if (!in_array($role, ['admin', 'atendente'], true)) {
                    $role = 'atendente';
                }
            }

            $u = session_user();
            if ($u && $id && (int)$u['id'] === (int)$id && $role !== 'admin') {
                flash('danger', 'Você não pode remover seu próprio perfil de admin.');
                redirect('/?p=usuarios&a=edit&id=' . (int)$id);
            }
            if ($u && $id && (int)$u['id'] === (int)$id && $ativo !== 1) {
                flash('danger', 'Você não pode desativar seu próprio usuário.');
                redirect('/?p=usuarios&a=edit&id=' . (int)$id);
            }

            $colaboradorIdToSet = null;
            if ($hasColaboradorIdCol && $hasPerfilIdCol && $perfilCodigo === 'visitante') {
                $stmt = $pdo->prepare('SELECT id FROM colaboradores WHERE ativo = 1 AND email = :e ORDER BY id ASC LIMIT 1');
                $stmt->execute(['e' => $email]);
                $colaboradorIdToSet = safe_int($stmt->fetchColumn());
            }

            $hashToSet = null;
            if (!$id || $senha !== '') {
                if ($senha === '' || $senha !== $senha2) {
                    flash('danger', 'Informe a senha e confirme corretamente.');
                    redirect('/?p=usuarios&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                if (strlen($senha) < 6) {
                    flash('danger', 'A senha deve ter pelo menos 6 caracteres.');
                    redirect('/?p=usuarios&a=' . ($id ? 'edit&id=' . $id : 'create'));
                }
                $hashToSet = password_hash($senha, PASSWORD_DEFAULT);
            }

            try {
                if ($id) {
                    $params = ['nome' => $nome, 'email' => $email, 'role' => $role, 'ativo' => $ativo, 'id' => $id];
                    $extraSql = '';
                    if ($hasPerfilIdCol) {
                        $extraSql .= ', perfil_id=:perfil_id';
                        $params['perfil_id'] = $perfilId;
                    }
                    if ($hasColaboradorIdCol) {
                        $extraSql .= ', colaborador_id=:colaborador_id';
                        $params['colaborador_id'] = $colaboradorIdToSet ?: null;
                    }
                    if ($hashToSet !== null) {
                        $params['hash'] = $hashToSet;
                        $stmt = $pdo->prepare('UPDATE usuarios SET nome=:nome, email=:email, role=:role, ativo=:ativo, senha_hash=:hash' . $extraSql . ' WHERE id=:id');
                        $stmt->execute($params);
                    } else {
                        $stmt = $pdo->prepare('UPDATE usuarios SET nome=:nome, email=:email, role=:role, ativo=:ativo' . $extraSql . ' WHERE id=:id');
                        $stmt->execute($params);
                    }
                    flash('success', 'Usuário atualizado.');
                    redirect('/?p=usuarios');
                }

                $cols = ['nome', 'email', 'senha_hash', 'role', 'ativo'];
                $vals = [':nome', ':email', ':hash', ':role', ':ativo'];
                $params = ['nome' => $nome, 'email' => $email, 'hash' => (string)$hashToSet, 'role' => $role, 'ativo' => $ativo];
                if ($hasPerfilIdCol) {
                    $cols[] = 'perfil_id';
                    $vals[] = ':perfil_id';
                    $params['perfil_id'] = $perfilId;
                }
                if ($hasColaboradorIdCol) {
                    $cols[] = 'colaborador_id';
                    $vals[] = ':colaborador_id';
                    $params['colaborador_id'] = $colaboradorIdToSet ?: null;
                }
                $stmt = $pdo->prepare('INSERT INTO usuarios (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
                $stmt->execute($params);
                flash('success', 'Usuário criado.');
                redirect('/?p=usuarios');
            } catch (Throwable) {
                flash('danger', 'Não foi possível salvar. Verifique se o email já existe.');
                redirect('/?p=usuarios&a=' . ($id ? 'edit&id=' . $id : 'create'));
            }
        }
    }
}

function page_header(string $title, string $subtitle = ''): string
{
    $html = '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
    $html .= '<div>';
    $html .= '<h1 class="h4 mb-0">' . h($title) . '</h1>';
    if ($subtitle !== '') {
        $html .= '<div class="text-secondary small">' . h($subtitle) . '</div>';
    }
    $html .= '</div>';
    $html .= '</div>';
    return $html;
}

function btn_primary(string $href, string $label): string
{
    return '<a class="btn btn-primary btn-sm" href="' . h(app_url($href)) . '">' . h($label) . '</a>';
}

function btn_secondary(string $href, string $label): string
{
    return '<a class="btn btn-outline-secondary btn-sm" href="' . h(app_url($href)) . '">' . h($label) . '</a>';
}

function primary_form(string $action, string $label): string
{
    $csrf = csrf_token();
    return '<form method="post" action="' . h(app_url($action)) . '" class="d-inline"><input type="hidden" name="csrf" value="' . h($csrf) . '"><button type="submit" class="btn btn-primary btn-sm">' . h($label) . '</button></form>';
}

function danger_form(string $action, string $label): string
{
    $csrf = csrf_token();
    return '<form method="post" action="' . h(app_url($action)) . '" class="d-inline" data-confirm="' . h($label) . '"><input type="hidden" name="csrf" value="' . h($csrf) . '"><button type="submit" class="btn btn-outline-danger btn-sm">' . h($label) . '</button></form>';
}

$body = '';

if ($p === 'auth') {
    $next = (string)($_GET['next'] ?? '');
    $u = session_user();
    if ($u) {
        if (($u['role'] ?? '') === 'cliente') {
            redirect('/?p=painel_cliente');
        }
        if (($u['role'] ?? '') === 'atendente') {
            redirect('/?p=painel_colaborador');
        }
        if (is_int($u['colaborador_id'] ?? null) && (int)$u['colaborador_id'] > 0) {
            redirect('/?p=painel_colaborador');
        }
        redirect('/?p=dashboard');
    }
    if (!table_exists($pdo, 'usuarios')) {
        redirect('/?p=setup');
    }
    $count = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    if ($count === 0) {
        redirect('/?p=setup');
    }

    $body .= '<div class="row justify-content-center">';
    $body .= '<div class="col-12 col-sm-10 col-md-7 col-lg-5">';
    $body .= '<div class="app-card p-4">';
    $body .= '<h1 class="h4 mb-2">Entrar</h1>';
    $body .= '<div class="text-secondary mb-3">Acesse com seu email e senha</div>';
    $action = app_url('/?p=auth&a=login' . ($next !== '' ? '&next=' . urlencode($next) : ''));
    $body .= '<form method="post" action="' . h($action) . '">';
    $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
    $body .= '<div class="mb-3"><label class="form-label">Email</label><input class="form-control" type="email" name="email" required></div>';
    $body .= '<div class="mb-3"><label class="form-label">Senha</label><input class="form-control" type="password" name="senha" required></div>';
    $body .= '<button class="btn btn-primary w-100" type="submit">Entrar</button>';
    $body .= '</form>';
    $body .= '<div class="mt-3">';
    $body .= '<a class="btn btn-outline-secondary w-100" href="' . h(app_url('/?p=colaborador_cadastro')) . '">Sou colaborador: criar acesso</a>';
    $body .= '</div>';
    $body .= '</div></div></div>';
}

if ($p === 'setup') {
    if (!table_exists($pdo, 'usuarios')) {
        $body .= '<div class="app-card p-4">';
        $body .= '<h1 class="h4 mb-2">Configuração de acesso</h1>';
        $body .= '<p class="text-secondary mb-3">Atualize seu banco com o <strong>database/schema.sql</strong> (inclui a tabela <strong>usuarios</strong>).</p>';
        $body .= '<div class="app-code">mysql -u root -p &lt; database/schema.sql</div>';
        $body .= '</div>';
    } else {
        $count = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
        if ($count > 0) {
            redirect('/?p=auth&a=login');
        }
        $body .= '<div class="row justify-content-center">';
        $body .= '<div class="col-12 col-sm-10 col-md-7 col-lg-6">';
        $body .= '<div class="app-card p-4">';
        $body .= '<h1 class="h4 mb-2">Criar administrador</h1>';
        $body .= '<div class="text-secondary mb-3">Primeiro acesso do sistema</div>';
        $body .= '<form method="post" action="' . h(app_url('/?p=setup&a=save')) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12"><label class="form-label">Nome</label><input class="form-control" name="nome" required></div>';
        $body .= '<div class="col-12"><label class="form-label">Email</label><input class="form-control" type="email" name="email" required></div>';
        $body .= '<div class="col-12 col-md-6"><label class="form-label">Senha</label><input class="form-control" type="password" name="senha" required></div>';
        $body .= '<div class="col-12 col-md-6"><label class="form-label">Confirmar senha</label><input class="form-control" type="password" name="senha2" required></div>';
        $body .= '</div>';
        $body .= '<button class="btn btn-primary w-100 mt-3" type="submit">Criar admin</button>';
        $body .= '</form>';
        $body .= '</div></div></div>';
    }
}

if ($p === 'colaborador_cadastro') {
    if (!table_exists($pdo, 'usuarios')) {
        redirect('/?p=setup');
    }

    $servicos = [];
    if (table_exists($pdo, 'servicos')) {
        $stmt = $pdo->query('SELECT id, nome, ativo FROM servicos ORDER BY nome ASC');
        $servicos = $stmt->fetchAll();
    }

    $body .= '<div class="app-signup-screen">';
    $body .= '<div class="app-signup-bg" aria-hidden="true">';
    $body .= '<span class="app-signup-bg-img is-1"></span>';
    $body .= '<span class="app-signup-bg-img is-2"></span>';
    $body .= '<span class="app-signup-bg-img is-3"></span>';
    $body .= '<span class="app-signup-bg-img is-4"></span>';
    $body .= '</div>';
    $body .= '<div class="row justify-content-center">';
    $body .= '<div class="col-12 col-lg-8">';
    $body .= '<div class="app-card p-4">';
    $body .= '<div class="d-flex align-items-start justify-content-between gap-2 mb-3">';
    $body .= '<div>';
    $body .= '<h1 class="h4 mb-1">Cadastro de colaborador</h1>';
    $body .= '<div class="text-secondary">Crie seu acesso para entrar na plataforma</div>';
    $body .= '</div>';
    $body .= '<a class="btn btn-outline-secondary" href="' . h(app_url('/?p=auth&a=login')) . '">Voltar</a>';
    $body .= '</div>';

    $body .= '<form method="post" action="' . h(app_url('/?p=colaborador_cadastro&a=save')) . '">';
    $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
    $body .= '<div class="row g-3">';
    $body .= '<div class="col-12 col-md-6"><label class="form-label">Nome</label><input class="form-control" id="colabSignupNome" name="nome" required autocomplete="name" autocapitalize="words" spellcheck="true" placeholder="Ex: João da Silva"><div class="form-text">Informe seu nome completo.</div></div>';
    $body .= '<div class="col-12 col-md-6"><label class="form-label">Telefone</label><input class="form-control" id="colabSignupTelefone" name="telefone" required autocomplete="tel" inputmode="tel" spellcheck="false" placeholder="Ex: (81) 9XXXX-XXXX"><div class="form-text" id="colabSignupPhoneHint">Use DDD. Esse número recebe login e senha.</div></div>';
    $body .= '<div class="col-12 col-md-6"><label class="form-label">Email (login)</label><input class="form-control" id="colabSignupEmail" type="email" name="email" required autocomplete="email" inputmode="email" spellcheck="false" placeholder="Ex: seuemail@gmail.com"><div class="form-text" id="colabSignupEmailHint">Esse email será seu login.</div></div>';
    $body .= '<div class="col-12 col-md-6"><label class="form-label">Cargo</label><input class="form-control" id="colabSignupCargo" name="cargo" list="colabCargoList" autocomplete="organization-title" spellcheck="true" placeholder="Ex: Eletricista (opcional)"><datalist id="colabCargoList"><option value="Eletricista"><option value="Encanador"><option value="Pedreiro"><option value="Pintor"><option value="Gesseiro"><option value="Técnico de ar-condicionado"><option value="Marceneiro"></datalist><div class="form-text">Opcional. Ajuda a organizar o time.</div></div>';

    $body .= '<div class="col-12">';
    $body .= '<div class="fw-semibold mb-2">Serviços</div>';
    if (empty($servicos)) {
        $body .= '<div class="text-secondary mb-2">Nenhum serviço cadastrado.</div>';
    } else {
        $body .= '<div class="text-secondary small mb-2">Selecione todos os serviços que você realiza.</div>';
        $body .= '<div class="row g-2">';
        foreach ($servicos as $s) {
            $label = (string)($s['nome'] ?? '');
            if ((int)($s['ativo'] ?? 1) === 0) {
                $label .= ' (em análise)';
            }
            $sid = (int)($s['id'] ?? 0);
            $body .= '<div class="col-12 col-sm-6 col-lg-4">';
            $body .= '<div class="form-check">';
            $body .= '<input class="form-check-input" type="checkbox" name="servico_ids[]" value="' . h((string)$sid) . '" id="colabServ' . h((string)$sid) . '">';
            $body .= '<label class="form-check-label" for="colabServ' . h((string)$sid) . '">' . h($label) . '</label>';
            $body .= '</div></div>';
        }
        $body .= '</div>';
    }
    $body .= '<label class="form-label mt-3">Não encontrou? Escreva novos serviços (um por linha)</label>';
    $body .= '<textarea class="form-control" id="colabSignupNovosServicos" name="novos_servicos" rows="4" placeholder="Ex: Troca de tomada&#10;Manutenção de ar-condicionado&#10;Instalação de luminária"></textarea>';
    $body .= '<div class="form-text">Novos serviços entram como “em análise”.</div>';
    $body .= '</div>';
    $body .= '</div>';
    $body .= '<button class="btn btn-primary w-100 mt-3" type="submit">Criar acesso</button>';
    $body .= '</form>';
    $body .= '</div></div></div></div>';
}

if ($p === 'dashboard') {
    $countClientes = (int)$pdo->query('SELECT COUNT(*) FROM clientes')->fetchColumn();
    $countColab = (int)$pdo->query('SELECT COUNT(*) FROM colaboradores')->fetchColumn();
    $countServ = (int)$pdo->query('SELECT COUNT(*) FROM servicos')->fetchColumn();
    $countAg = (int)$pdo->query("SELECT COUNT(*) FROM agendamentos WHERE status IN ('agendado','confirmado')")->fetchColumn();
    $countOsAbertas = (int)$pdo->query("SELECT COUNT(*) FROM ordens_servico WHERE status IN ('aguardando_visita','aberta','em_andamento')")->fetchColumn();

    $hasOsLinkAg = table_exists($pdo, 'ordens_servico') && column_exists($pdo, 'ordens_servico', 'agendamento_id') && column_exists($pdo, 'ordens_servico', 'visita_agendada_em');
    if ($hasOsLinkAg) {
        $stmt = $pdo->query("SELECT a.*, c.nome AS cliente_nome, co.nome AS colaborador_nome, o.visita_agendada_em AS visita_agendada_em
            FROM agendamentos a
            JOIN clientes c ON c.id = a.cliente_id
            LEFT JOIN colaboradores co ON co.id = a.colaborador_id
            LEFT JOIN ordens_servico o ON o.id = (SELECT MAX(oo.id) FROM ordens_servico oo WHERE oo.agendamento_id = a.id)
            ORDER BY (o.visita_agendada_em IS NULL) ASC, o.visita_agendada_em ASC, a.id DESC
            LIMIT 8");
    } else {
        $stmt = $pdo->query("SELECT a.*, c.nome AS cliente_nome, co.nome AS colaborador_nome
            FROM agendamentos a
            JOIN clientes c ON c.id = a.cliente_id
            LEFT JOIN colaboradores co ON co.id = a.colaborador_id
            ORDER BY a.id DESC
            LIMIT 8");
    }
    $proximos = $stmt->fetchAll();

    $body .= page_header('Dashboard', 'Visão geral rápida do seu atendimento');
    $body .= '<div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-4 row-cols-xxl-5 g-3 mb-3">';
    $cards = [];
    $cards[] = ['Clientes', $countClientes, '/?p=clientes'];
    if (($user['role'] ?? '') === 'admin') {
        $cards[] = ['Colaboradores', $countColab, '/?p=colaboradores'];
        $cards[] = ['Serviços', $countServ, '/?p=servicos'];
    }
    $cards[] = ['Agendamentos (próximos)', $countAg, '/?p=agendamentos'];
    $cards[] = ['OS abertas', $countOsAbertas, '/?p=ordens'];
    foreach ($cards as [$label, $value, $href]) {
        $body .= '<div class="col">';
        $body .= '<a class="app-kpi app-card p-3 text-decoration-none" href="' . h(app_url((string)$href)) . '">';
        $body .= '<div class="app-kpi-label">' . h($label) . '</div>';
        $body .= '<div class="app-kpi-value">' . h((string)$value) . '</div>';
        $body .= '</a></div>';
    }
    $body .= '</div>';

    $body .= '<div class="app-card p-3">';
    $body .= '<div class="d-flex align-items-center justify-content-between gap-2 mb-2">';
    $body .= '<div class="fw-semibold">Próximos agendamentos</div>';
    $body .= '<div class="d-flex gap-2">' . btn_secondary('/?p=agendamentos', 'Ver todos') . btn_primary('/?p=agendamentos&a=create', 'Novo') . '</div>';
    $body .= '</div>';
    if (empty($proximos)) {
        $body .= '<div class="text-secondary">Nenhum agendamento.</div>';
    } else {
        $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
        $body .= '<thead><tr><th>Visita</th><th>Cliente</th><th>Colaborador</th><th>Status</th></tr></thead><tbody>';
        foreach ($proximos as $row) {
            $dt = $hasOsLinkAg ? (string)($row['visita_agendada_em'] ?? '') : (string)($row['data_inicio'] ?? '');
            $body .= '<tr>';
            $body .= '<td class="text-nowrap">' . ($dt ? h(date('d/m/Y H:i', strtotime($dt))) : '-') . '</td>';
            $body .= '<td>' . h((string)$row['cliente_nome']) . '</td>';
            $body .= '<td>' . h((string)($row['colaborador_nome'] ?? '-')) . '</td>';
            $body .= '<td><span class="badge text-bg-light app-badge">' . h((string)$row['status']) . '</span></td>';
            $body .= '</tr>';
        }
        $body .= '</tbody></table></div>';
    }
    $body .= '</div>';
}

if ($p === 'painel_colaborador') {
    $cid = is_array($user) ? (int)($user['colaborador_id'] ?? 0) : 0;
    $colab = null;
    if ($cid > 0) {
        $stmt = $pdo->prepare('SELECT * FROM colaboradores WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $cid]);
        $colab = $stmt->fetch() ?: null;
    }

    $body .= page_header('Meu painel', 'Perfil, ordens e histórico');
    if (!$colab) {
        $body .= '<div class="app-card p-4"><div class="text-secondary">Seu usuário ainda não está vinculado a um colaborador.</div></div>';
    } else {
        $hasColabServ = table_exists($pdo, 'colaborador_servicos') && table_exists($pdo, 'servicos');
        $servs = [];
        if ($hasColabServ) {
            $stmt = $pdo->prepare('SELECT s.nome FROM colaborador_servicos cs JOIN servicos s ON s.id = cs.servico_id WHERE cs.colaborador_id = :id ORDER BY s.nome ASC');
            $stmt->execute(['id' => $cid]);
            $servs = array_map(static fn ($r) => (string)$r['nome'], $stmt->fetchAll());
        }

        $body .= '<div class="app-card p-3 mb-3">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-lg-6"><div class="fw-semibold mb-1">Perfil</div>';
        $body .= '<div class="text-secondary small">Nome</div><div class="mb-2">' . h((string)($colab['nome'] ?? '')) . '</div>';
        $body .= '<div class="text-secondary small">Telefone</div><div class="mb-2">' . h((string)($colab['telefone'] ?? '')) . '</div>';
        $body .= '<div class="text-secondary small">Email</div><div>' . h((string)($colab['email'] ?? '')) . '</div>';
        $body .= '</div>';
        $body .= '<div class="col-12 col-lg-6"><div class="fw-semibold mb-1">Serviços</div>';
        if (empty($servs)) {
            $body .= '<div class="text-secondary">Nenhum serviço vinculado.</div>';
        } else {
            $body .= '<div class="text-secondary small mb-1">' . h((string)count($servs)) . ' serviço(s)</div>';
            $body .= '<div>' . h(implode(', ', $servs)) . '</div>';
        }
        if ($hasColabServ) {
            $body .= '<div class="mt-3 pt-2 border-top">';
            $body .= '<div class="text-secondary small mb-2">Cadastrar novo serviço (entra como em análise)</div>';
            $body .= '<form method="post" action="' . h(app_url('/?p=painel_colaborador&a=servico_add')) . '">';
            $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
            $body .= '<textarea class="form-control mb-2" name="novos_servicos" rows="3" placeholder="Um por linha"></textarea>';
            $body .= '<button class="btn btn-outline-secondary w-100" type="submit">Enviar</button>';
            $body .= '</form></div>';
        }
        $body .= '</div>';
        $body .= '</div></div>';

        if (chat_enabled($pdo)) {
            $meId = is_array($user) ? (int)($user['id'] ?? 0) : 0;
            $admins = chat_admin_users($pdo);
            $adminId = safe_int($_GET['admin'] ?? null);
            if (!$adminId && isset($admins[0]['id'])) {
                $adminId = (int)$admins[0]['id'];
            }
            if ($meId > 0 && $adminId > 0) {
                $msgs = chat_thread($pdo, $meId, $adminId, 50);
                chat_mark_read($pdo, $meId, $adminId);
                $body .= '<div class="app-card p-3 mb-3">';
                $body .= '<div class="d-flex align-items-center justify-content-between gap-2 mb-2">';
                $body .= '<div class="fw-semibold">Chat com administrador</div>';
                if (count($admins) > 1) {
                    $body .= '<form method="get" action="' . h(app_url('/')) . '">';
                    $body .= '<input type="hidden" name="p" value="painel_colaborador">';
                    $body .= '<select class="form-select form-select-sm" name="admin" onchange="this.form.submit()">';
                    foreach ($admins as $ad) {
                        $aid = (int)($ad['id'] ?? 0);
                        $an = trim((string)($ad['nome'] ?? ''));
                        $ae = trim((string)($ad['email'] ?? ''));
                        $label = $an !== '' ? $an : ($ae !== '' ? $ae : ('Admin #' . $aid));
                        $body .= '<option value="' . h((string)$aid) . '"' . ($aid === $adminId ? ' selected' : '') . '>' . h($label) . '</option>';
                    }
                    $body .= '</select></form>';
                }
                $body .= '</div>';
                $body .= '<div class="app-chat-thread mb-2">';
                foreach ($msgs as $m) {
                    $from = (int)($m['from_user_id'] ?? 0);
                    $txt = (string)($m['texto'] ?? '');
                    $dt = (string)($m['created_at'] ?? '');
                    $isMe = $from === $meId;
                    $time = $dt !== '' ? date('d/m H:i', strtotime($dt)) : '';
                    $body .= '<div class="app-chat-msg' . ($isMe ? ' is-me' : '') . '">';
                    $body .= '<div class="app-chat-bubble">' . nl2br(h($txt)) . '</div>';
                    $body .= '<div class="app-chat-meta">' . h($time) . '</div>';
                    $body .= '</div>';
                }
                if (empty($msgs)) {
                    $body .= '<div class="text-secondary">Nenhuma mensagem ainda.</div>';
                }
                $body .= '</div>';
                $body .= '<form method="post" action="' . h(app_url('/?p=painel_colaborador&a=chat_send')) . '">';
                $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
                $body .= '<input type="hidden" name="admin_user_id" value="' . h((string)$adminId) . '">';
                $body .= '<div class="row g-2">';
                $body .= '<div class="col-12 col-md-9"><input class="form-control" name="texto" placeholder="Digite sua mensagem..." required></div>';
                $body .= '<div class="col-12 col-md-3"><button class="btn btn-primary w-100" type="submit">Enviar</button></div>';
                $body .= '</div></form>';
                $body .= '</div>';
            }
        }

        $hasOs = table_exists($pdo, 'ordens_servico') && table_exists($pdo, 'clientes');
        $hasOsServ = $hasOs && table_exists($pdo, 'os_servicos') && table_exists($pdo, 'servicos');
        $osAbertas = [];
        $osConcluidas = [];
        if ($hasOs) {
            if ($hasOsServ) {
                $sql = "SELECT o.id, o.titulo, o.status, o.data_abertura, o.data_fechamento, o.visita_agendada_em, c.nome AS cliente_nome,
                    (SELECT GROUP_CONCAT(s.nome ORDER BY s.nome SEPARATOR ', ') FROM os_servicos oss2 JOIN servicos s ON s.id = oss2.servico_id WHERE oss2.os_id = o.id) AS servicos
                    FROM ordens_servico o
                    JOIN clientes c ON c.id = o.cliente_id
                    LEFT JOIN os_servicos oss ON oss.os_id = o.id
                    WHERE o.status IN ('aguardando_visita','aberta','em_andamento') AND (o.colaborador_id = :cid OR o.visita_colaborador_id = :cid OR oss.colaborador_id = :cid)
                    GROUP BY o.id
                    ORDER BY o.id DESC
                    LIMIT 20";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['cid' => $cid]);
                $osAbertas = $stmt->fetchAll();

                $sql = "SELECT o.id, o.titulo, o.status, o.data_abertura, o.data_fechamento, o.visita_agendada_em, c.nome AS cliente_nome,
                    (SELECT GROUP_CONCAT(s.nome ORDER BY s.nome SEPARATOR ', ') FROM os_servicos oss2 JOIN servicos s ON s.id = oss2.servico_id WHERE oss2.os_id = o.id) AS servicos
                    FROM ordens_servico o
                    JOIN clientes c ON c.id = o.cliente_id
                    LEFT JOIN os_servicos oss ON oss.os_id = o.id
                    WHERE o.status = 'concluida' AND (o.colaborador_id = :cid OR o.visita_colaborador_id = :cid OR oss.colaborador_id = :cid)
                    GROUP BY o.id
                    ORDER BY o.id DESC
                    LIMIT 30";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['cid' => $cid]);
                $osConcluidas = $stmt->fetchAll();
            } else {
                $sql = "SELECT o.id, o.titulo, o.status, o.data_abertura, o.data_fechamento, o.visita_agendada_em, c.nome AS cliente_nome
                    FROM ordens_servico o
                    JOIN clientes c ON c.id = o.cliente_id
                    WHERE o.status IN ('aguardando_visita','aberta','em_andamento') AND (o.colaborador_id = :cid OR o.visita_colaborador_id = :cid)
                    ORDER BY o.id DESC
                    LIMIT 20";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['cid' => $cid]);
                $osAbertas = $stmt->fetchAll();

                $sql = "SELECT o.id, o.titulo, o.status, o.data_abertura, o.data_fechamento, o.visita_agendada_em, c.nome AS cliente_nome
                    FROM ordens_servico o
                    JOIN clientes c ON c.id = o.cliente_id
                    WHERE o.status = 'concluida' AND (o.colaborador_id = :cid OR o.visita_colaborador_id = :cid)
                    ORDER BY o.id DESC
                    LIMIT 30";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['cid' => $cid]);
                $osConcluidas = $stmt->fetchAll();
            }
        }

        $body .= '<div class="row g-3 mb-3">';
        $body .= '<div class="col-12 col-lg-6">';
        $body .= '<div class="app-card p-3">';
        $body .= '<div class="fw-semibold mb-2">Ordens em andamento</div>';
        if (empty($osAbertas)) {
            $body .= '<div class="text-secondary">Nenhuma OS em andamento.</div>';
        } else {
            $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
            $body .= '<thead><tr><th>#</th><th>Título</th><th>Cliente</th><th>Status</th><th></th></tr></thead><tbody>';
            foreach ($osAbertas as $r) {
                $oid = (int)$r['id'];
                $body .= '<tr>';
                $body .= '<td class="text-nowrap">#' . h((string)$oid) . '</td>';
                $body .= '<td><div class="fw-semibold">' . h((string)$r['titulo']) . '</div>';
                if ($hasOsServ) {
                    $sv = trim((string)($r['servicos'] ?? ''));
                    if ($sv !== '') {
                        $body .= '<div class="text-secondary small">' . h($sv) . '</div>';
                    }
                }
                $body .= '</td>';
                $body .= '<td>' . h((string)$r['cliente_nome']) . '</td>';
                $body .= '<td><span class="badge text-bg-light app-badge">' . h((string)$r['status']) . '</span></td>';
                $body .= '<td class="text-end">' . btn_secondary('/?p=ordens&a=edit&id=' . $oid, 'Abrir') . '</td>';
                $body .= '</tr>';
            }
            $body .= '</tbody></table></div>';
        }
        $body .= '</div></div>';

        $body .= '<div class="col-12 col-lg-6">';
        $body .= '<div class="app-card p-3">';
        $body .= '<div class="fw-semibold mb-2">Serviços concluídos</div>';
        if (empty($osConcluidas)) {
            $body .= '<div class="text-secondary">Nenhuma OS concluída.</div>';
        } else {
            $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
            $body .= '<thead><tr><th>#</th><th>Título</th><th>Cliente</th><th>Fechamento</th></tr></thead><tbody>';
            foreach ($osConcluidas as $r) {
                $oid = (int)$r['id'];
                $dt = (string)($r['data_fechamento'] ?? '');
                $body .= '<tr>';
                $body .= '<td class="text-nowrap">#' . h((string)$oid) . '</td>';
                $body .= '<td><div class="fw-semibold">' . h((string)$r['titulo']) . '</div>';
                if ($hasOsServ) {
                    $sv = trim((string)($r['servicos'] ?? ''));
                    if ($sv !== '') {
                        $body .= '<div class="text-secondary small">' . h($sv) . '</div>';
                    }
                }
                $body .= '</td>';
                $body .= '<td>' . h((string)$r['cliente_nome']) . '</td>';
                $body .= '<td class="text-nowrap">' . ($dt ? h(date('d/m/Y', strtotime($dt))) : '-') . '</td>';
                $body .= '</tr>';
            }
            $body .= '</tbody></table></div>';
        }
        $body .= '</div></div>';
        $body .= '</div>';

        $hasNotas = table_exists($pdo, 'colaborador_notas');
        $notas = [];
        if ($hasNotas) {
            $stmt = $pdo->prepare('SELECT id, texto, created_at FROM colaborador_notas WHERE colaborador_id = :cid ORDER BY id DESC LIMIT 20');
            $stmt->execute(['cid' => $cid]);
            $notas = $stmt->fetchAll();
        }

        $body .= '<div class="app-card p-3">';
        $body .= '<div class="fw-semibold mb-2">Histórico pessoal</div>';
        if (!$hasNotas) {
            $body .= '<div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar histórico pessoal.</div>';
        } else {
            $body .= '<form method="post" action="' . h(app_url('/?p=painel_colaborador&a=nota_add')) . '">';
            $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
            $body .= '<div class="row g-2">';
            $body .= '<div class="col-12"><textarea class="form-control" name="texto" rows="3" placeholder="Escreva uma anotação..." required></textarea></div>';
            $body .= '<div class="col-12 d-flex justify-content-end"><button class="btn btn-primary" type="submit">Salvar</button></div>';
            $body .= '</div></form>';

            if (empty($notas)) {
                $body .= '<div class="text-secondary mt-3">Nenhuma anotação.</div>';
            } else {
                $body .= '<div class="mt-3">';
                foreach ($notas as $n) {
                    $nid = (int)$n['id'];
                    $dt = (string)($n['created_at'] ?? '');
                    $body .= '<div class="app-card p-3 mb-2">';
                    $body .= '<div class="d-flex align-items-start justify-content-between gap-2">';
                    $body .= '<div><div class="text-secondary small mb-1">' . ($dt ? h(date('d/m/Y H:i', strtotime($dt))) : '-') . '</div><div>' . nl2br(h((string)$n['texto'])) . '</div></div>';
                    $body .= '<div class="text-nowrap">' . danger_form('/?p=painel_colaborador&a=nota_delete&id=' . $nid, 'Excluir') . '</div>';
                    $body .= '</div></div>';
                }
                $body .= '</div>';
            }
        }
        $body .= '</div>';
    }
}

if ($p === 'chat') {
    if (!$user || ($user['role'] ?? '') !== 'admin') {
        flash('danger', 'Acesso restrito.');
        redirect('/?p=dashboard');
    }
    if (!chat_enabled($pdo)) {
        $body .= page_header('Chat', 'Conversas com colaboradores');
        $body .= '<div class="app-card p-4"><div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar o chat.</div></div>';
    } else {
        $meId = (int)($user['id'] ?? 0);
        $threads = [];
        if ($meId > 0) {
            $stmt = $pdo->prepare("SELECT u.id, u.nome, u.email,
                    MAX(m.id) AS last_id,
                    MAX(m.created_at) AS last_at,
                    SUM(CASE WHEN m.to_user_id = :me AND m.read_at IS NULL THEN 1 ELSE 0 END) AS unread
                FROM chat_mensagens m
                JOIN usuarios u
                  ON (u.id = m.from_user_id AND m.to_user_id = :me)
                  OR (u.id = m.to_user_id AND m.from_user_id = :me)
                WHERE (m.from_user_id = :me OR m.to_user_id = :me)
                  AND u.colaborador_id IS NOT NULL AND u.colaborador_id > 0
                GROUP BY u.id, u.nome, u.email
                ORDER BY last_id DESC
                LIMIT 60");
            $stmt->execute(['me' => $meId]);
            $threads = $stmt->fetchAll() ?: [];
        }

        $uid = safe_int($_GET['uid'] ?? null);
        if (!$uid && isset($threads[0]['id'])) {
            $uid = (int)$threads[0]['id'];
        }

        $body .= page_header('Chat', 'Conversas com colaboradores');
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-lg-4">';
        $body .= '<div class="app-card p-3">';
        $body .= '<div class="fw-semibold mb-2">Conversas</div>';
        if (empty($threads)) {
            $body .= '<div class="text-secondary">Nenhuma conversa ainda.</div>';
        } else {
            $body .= '<div class="list-group">';
            foreach ($threads as $t) {
                $tid = (int)($t['id'] ?? 0);
                $tn = trim((string)($t['nome'] ?? ''));
                $te = trim((string)($t['email'] ?? ''));
                $label = $tn !== '' ? $tn : ($te !== '' ? $te : ('Usuário #' . $tid));
                $un = (int)($t['unread'] ?? 0);
                $active = $tid === $uid;
                $body .= '<a class="list-group-item list-group-item-action d-flex align-items-center justify-content-between' . ($active ? ' active' : '') . '" href="' . h(app_url('/?p=chat&uid=' . $tid)) . '">';
                $body .= '<div class="text-truncate" style="min-width:0">' . h($label) . '</div>';
                if ($un > 0) {
                    $body .= '<span class="badge text-bg-primary ms-2">' . h((string)$un) . '</span>';
                }
                $body .= '</a>';
            }
            $body .= '</div>';
        }
        $body .= '</div></div>';

        $body .= '<div class="col-12 col-lg-8">';
        $body .= '<div class="app-card p-3">';
        if ($uid) {
            $stmt = $pdo->prepare('SELECT id, nome, email FROM usuarios WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $uid]);
            $peer = $stmt->fetch() ?: null;
            $peerName = $peer ? trim((string)($peer['nome'] ?? '')) : '';
            $peerEmail = $peer ? trim((string)($peer['email'] ?? '')) : '';
            $peerLabel = $peerName !== '' ? $peerName : ($peerEmail !== '' ? $peerEmail : ('Usuário #' . (int)$uid));

            $msgs = chat_thread($pdo, $meId, (int)$uid, 80);
            chat_mark_read($pdo, $meId, (int)$uid);

            $body .= '<div class="d-flex align-items-center justify-content-between gap-2 mb-2">';
            $body .= '<div class="fw-semibold text-truncate" style="min-width:0">' . h($peerLabel) . '</div>';
            $body .= '<a class="btn btn-outline-secondary btn-sm" href="' . h(app_url('/?p=chat&uid=' . (int)$uid)) . '">Atualizar</a>';
            $body .= '</div>';

            $body .= '<div class="app-chat-thread mb-2">';
            foreach ($msgs as $m) {
                $from = (int)($m['from_user_id'] ?? 0);
                $txt = (string)($m['texto'] ?? '');
                $dt = (string)($m['created_at'] ?? '');
                $isMe = $from === $meId;
                $time = $dt !== '' ? date('d/m H:i', strtotime($dt)) : '';
                $body .= '<div class="app-chat-msg' . ($isMe ? ' is-me' : '') . '">';
                $body .= '<div class="app-chat-bubble">' . nl2br(h($txt)) . '</div>';
                $body .= '<div class="app-chat-meta">' . h($time) . '</div>';
                $body .= '</div>';
            }
            if (empty($msgs)) {
                $body .= '<div class="text-secondary">Nenhuma mensagem.</div>';
            }
            $body .= '</div>';

            $body .= '<form method="post" action="' . h(app_url('/?p=chat&a=send&uid=' . (int)$uid)) . '">';
            $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
            $body .= '<div class="row g-2">';
            $body .= '<div class="col-12 col-md-9"><input class="form-control" name="texto" placeholder="Digite sua mensagem..." required></div>';
            $body .= '<div class="col-12 col-md-3"><button class="btn btn-primary w-100" type="submit">Enviar</button></div>';
            $body .= '</div></form>';
        } else {
            $body .= '<div class="text-secondary">Selecione uma conversa.</div>';
        }
        $body .= '</div></div>';
        $body .= '</div>';
    }
}

if ($p === 'painel_cliente') {
    $cid = is_array($user) ? (int)($user['cliente_id'] ?? 0) : 0;
    $cli = null;
    if ($cid > 0 && table_exists($pdo, 'clientes')) {
        $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $cid]);
        $cli = $stmt->fetch() ?: null;
    }

    $body .= page_header('Meu painel', 'Ordens e agendamentos');
    if (!$cli) {
        $body .= '<div class="app-card p-4"><div class="text-secondary">Seu usuário ainda não está vinculado a um cliente.</div></div>';
    } else {
        $body .= '<div class="app-card p-3 mb-3">';
        $body .= '<div class="fw-semibold mb-2">Dados</div>';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-lg-6">';
        $body .= '<div class="text-secondary small">Nome</div><div class="mb-2">' . h((string)($cli['nome'] ?? '')) . '</div>';
        $body .= '<div class="text-secondary small">Telefone</div><div class="mb-2">' . h((string)($cli['telefone'] ?? '')) . '</div>';
        $body .= '<div class="text-secondary small">Email</div><div>' . h((string)($cli['email'] ?? '')) . '</div>';
        $body .= '</div>';
        $body .= '<div class="col-12 col-lg-6">';
        $body .= '<div class="text-secondary small">Endereço</div><div>' . h((string)($cli['endereco'] ?? '')) . '</div>';
        $body .= '</div>';
        $body .= '</div></div>';

        $hasAg = table_exists($pdo, 'agendamentos');
        $ag = [];
        if ($hasAg && column_exists($pdo, 'agendamentos', 'cliente_id')) {
            $hasAgServ = column_exists($pdo, 'agendamentos', 'servico_id') && table_exists($pdo, 'servicos');
            if ($hasAgServ) {
                $sql = "SELECT a.id, a.data_inicio, a.status, s.nome AS servico_nome
                    FROM agendamentos a
                    JOIN servicos s ON s.id = a.servico_id
                    WHERE a.cliente_id = :cid
                    ORDER BY a.data_inicio DESC
                    LIMIT 20";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['cid' => $cid]);
                $ag = $stmt->fetchAll();
            } else {
                $sql = "SELECT id, data_inicio, status
                    FROM agendamentos
                    WHERE cliente_id = :cid
                    ORDER BY data_inicio DESC
                    LIMIT 20";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['cid' => $cid]);
                $ag = $stmt->fetchAll();
            }
        }

        $hasOs = table_exists($pdo, 'ordens_servico') && column_exists($pdo, 'ordens_servico', 'cliente_id');
        $os = [];
        if ($hasOs) {
            $hasOsServ = table_exists($pdo, 'os_servicos') && table_exists($pdo, 'servicos');
            if ($hasOsServ) {
                $sql = "SELECT o.id, o.titulo, o.status, o.data_abertura, o.data_fechamento,
                    (SELECT GROUP_CONCAT(s.nome ORDER BY s.nome SEPARATOR ', ') FROM os_servicos oss2 JOIN servicos s ON s.id = oss2.servico_id WHERE oss2.os_id = o.id) AS servicos
                    FROM ordens_servico o
                    WHERE o.cliente_id = :cid
                    ORDER BY o.id DESC
                    LIMIT 30";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['cid' => $cid]);
                $os = $stmt->fetchAll();
            } else {
                $sql = "SELECT id, titulo, status, data_abertura, data_fechamento
                    FROM ordens_servico
                    WHERE cliente_id = :cid
                    ORDER BY id DESC
                    LIMIT 30";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(['cid' => $cid]);
                $os = $stmt->fetchAll();
            }
        }

        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-lg-6">';
        $body .= '<div class="app-card p-3">';
        $body .= '<div class="fw-semibold mb-2">Agendamentos</div>';
        if (!$hasAg || !column_exists($pdo, 'agendamentos', 'cliente_id')) {
            $body .= '<div class="text-secondary">Agendamentos não disponíveis.</div>';
        } elseif (empty($ag)) {
            $body .= '<div class="text-secondary">Nenhum agendamento encontrado.</div>';
        } else {
            $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
            $body .= '<thead><tr><th>#</th><th>Data</th><th>Serviço</th><th>Status</th></tr></thead><tbody>';
            foreach ($ag as $r) {
                $aid = (int)$r['id'];
                $dt = (string)($r['data_inicio'] ?? '');
                $body .= '<tr>';
                $body .= '<td class="text-nowrap">#' . h((string)$aid) . '</td>';
                $body .= '<td class="text-nowrap">' . ($dt ? h(date('d/m/Y H:i', strtotime($dt))) : '-') . '</td>';
                $body .= '<td>' . h((string)($r['servico_nome'] ?? '-')) . '</td>';
                $body .= '<td><span class="badge text-bg-light app-badge">' . h((string)($r['status'] ?? '')) . '</span></td>';
                $body .= '</tr>';
            }
            $body .= '</tbody></table></div>';
        }
        $body .= '</div></div>';

        $body .= '<div class="col-12 col-lg-6">';
        $body .= '<div class="app-card p-3">';
        $body .= '<div class="fw-semibold mb-2">Ordens</div>';
        if (!$hasOs) {
            $body .= '<div class="text-secondary">Ordens não disponíveis.</div>';
        } elseif (empty($os)) {
            $body .= '<div class="text-secondary">Nenhuma ordem encontrada.</div>';
        } else {
            $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
            $body .= '<thead><tr><th>#</th><th>Título</th><th>Status</th><th>Abertura</th><th>Fechamento</th></tr></thead><tbody>';
            foreach ($os as $r) {
                $oid = (int)$r['id'];
                $ab = (string)($r['data_abertura'] ?? '');
                $fe = (string)($r['data_fechamento'] ?? '');
                $body .= '<tr>';
                $body .= '<td class="text-nowrap">#' . h((string)$oid) . '</td>';
                $body .= '<td><div class="fw-semibold">' . h((string)($r['titulo'] ?? '')) . '</div>';
                $sv = trim((string)($r['servicos'] ?? ''));
                if ($sv !== '') {
                    $body .= '<div class="text-secondary small">' . h($sv) . '</div>';
                }
                $body .= '</td>';
                $body .= '<td><span class="badge text-bg-light app-badge">' . h((string)($r['status'] ?? '')) . '</span></td>';
                $body .= '<td class="text-nowrap">' . ($ab ? h(date('d/m/Y', strtotime($ab))) : '-') . '</td>';
                $body .= '<td class="text-nowrap">' . ($fe ? h(date('d/m/Y', strtotime($fe))) : '-') . '</td>';
                $body .= '</tr>';
            }
            $body .= '</tbody></table></div>';
        }
        $body .= '</div></div>';
        $body .= '</div>';
    }
}

if ($p === 'clientes') {
    if ($a === 'create' || $a === 'edit') {
        $id = safe_int($_GET['id'] ?? null);
        $hasExtras = column_exists($pdo, 'clientes', 'cpf_cnpj') && column_exists($pdo, 'clientes', 'cep');
        $data = [
            'nome' => '',
            'cpf_cnpj' => '',
            'telefone' => '',
            'email' => '',
            'cep' => '',
            'logradouro' => '',
            'numero' => '',
            'complemento' => '',
            'bairro' => '',
            'cidade' => '',
            'uf' => '',
            'endereco' => '',
            'observacoes' => '',
        ];
        if ($id) {
            $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $data = $stmt->fetch() ?: $data;
        }

        $body .= page_header($id ? 'Editar cliente' : 'Novo cliente');
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" action="' . h(app_url('/?p=clientes&a=save' . ($id ? '&id=' . (int)$id : ''))) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-md-6"><label class="form-label">Nome</label><input class="form-control" name="nome" value="' . h((string)($data['nome'] ?? '')) . '" required></div>';
        if ($hasExtras) {
            $body .= '<div class="col-12 col-md-3"><label class="form-label">CPF/CNPJ</label><input class="form-control" id="cpfCnpj" name="cpf_cnpj" inputmode="numeric" value="' . h((string)($data['cpf_cnpj'] ?? '')) . '" placeholder="CPF ou CNPJ"></div>';
        }
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Telefone</label><input class="form-control" name="telefone" value="' . h((string)($data['telefone'] ?? '')) . '"></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="' . h((string)($data['email'] ?? '')) . '"></div>';

        if ($hasExtras) {
            $body .= '<div class="col-12 col-md-3"><label class="form-label">CEP</label><input class="form-control" id="cep" name="cep" inputmode="numeric" value="' . h((string)($data['cep'] ?? '')) . '" placeholder="00000-000"></div>';
            $body .= '<div class="col-12 col-md-6"><label class="form-label">Logradouro</label><input class="form-control" id="logradouro" name="logradouro" value="' . h((string)($data['logradouro'] ?? '')) . '"></div>';
            $body .= '<div class="col-12 col-md-3"><label class="form-label">Número</label><input class="form-control" id="numero" name="numero" value="' . h((string)($data['numero'] ?? '')) . '"></div>';
            $body .= '<div class="col-12 col-md-3"><label class="form-label">Complemento</label><input class="form-control" id="complemento" name="complemento" value="' . h((string)($data['complemento'] ?? '')) . '"></div>';
            $body .= '<div class="col-12 col-md-4"><label class="form-label">Bairro</label><input class="form-control" id="bairro" name="bairro" value="' . h((string)($data['bairro'] ?? '')) . '"></div>';
            $body .= '<div class="col-12 col-md-5"><label class="form-label">Cidade</label><input class="form-control" id="cidade" name="cidade" value="' . h((string)($data['cidade'] ?? '')) . '"></div>';
            $body .= '<div class="col-12 col-md-3"><label class="form-label">UF</label><input class="form-control text-uppercase" id="uf" name="uf" maxlength="2" value="' . h((string)($data['uf'] ?? '')) . '"></div>';
            $body .= '<div class="col-12"><label class="form-label">Endereço (gerado)</label><input class="form-control" id="endereco" name="endereco" value="' . h((string)($data['endereco'] ?? '')) . '" placeholder="Será montado automaticamente pelo CEP"></div>';
        } else {
            $body .= '<div class="col-12"><label class="form-label">Endereço</label><input class="form-control" name="endereco" value="' . h((string)($data['endereco'] ?? '')) . '"></div>';
        }
        $body .= '<div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="4">' . h((string)($data['observacoes'] ?? '')) . '</textarea></div>';
        $body .= '</div>';
        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= btn_secondary('/?p=clientes', 'Cancelar');
        $body .= '</div></form></div>';
        if ($id) {
            $cid = (int)$id;
            if (is_array($user) && ($user['role'] ?? '') === 'admin') {
                $hasUsuarios = table_exists($pdo, 'usuarios');
                $hasClienteIdCol = $hasUsuarios && column_exists($pdo, 'usuarios', 'cliente_id');
                $cliEmail = trim((string)($data['email'] ?? ''));
                $cliTel = trim((string)($data['telefone'] ?? ''));
                $existingUser = null;
                if ($hasClienteIdCol && $cliEmail !== '') {
                    $stmt = $pdo->prepare('SELECT id, email FROM usuarios WHERE cliente_id = :cid OR email = :email ORDER BY id DESC LIMIT 1');
                    $stmt->execute(['cid' => $cid, 'email' => $cliEmail]);
                    $existingUser = $stmt->fetch() ?: null;
                }

                $body .= '<div class="app-card p-3 mt-3">';
                $body .= '<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">';
                $body .= '<div class="fw-semibold">Acesso do cliente</div>';
                $body .= '<div class="text-secondary small">A senha aparece para o admin após gerar</div>';
                $body .= '</div>';
                if (!$hasUsuarios) {
                    $body .= '<div class="text-secondary">Tabela de usuários não encontrada. Atualize o banco com o <strong>database/schema.sql</strong>.</div>';
                } elseif (!$hasClienteIdCol) {
                    $body .= '<div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar acesso do cliente.</div>';
                } elseif ($cliEmail === '') {
                    $body .= '<div class="text-secondary">Informe o email do cliente para criar o acesso.</div>';
                } else {
                    $body .= '<div class="text-secondary small mb-2">Email de login: <strong>' . h($cliEmail) . '</strong></div>';
                    if (!$existingUser) {
                        $body .= '<div class="d-flex flex-wrap gap-2">' . primary_form('/?p=clientes&a=access_create&id=' . $cid, 'Criar acesso e gerar senha') . '</div>';
                    } else {
                        $body .= '<div class="text-secondary small mb-2">Usuário: #' . h((string)$existingUser['id']) . ' (' . h((string)$existingUser['email']) . ')</div>';
                        $body .= '<div class="d-flex flex-wrap gap-2">' . primary_form('/?p=clientes&a=access_reset&id=' . $cid, 'Redefinir senha') . '</div>';
                    }
                    if ($cliTel !== '') {
                        $body .= '<div class="text-secondary small mt-2">Se a integração do WhatsApp (Evolution) estiver configurada, a senha também é enviada para o número do cliente.</div>';
                    } else {
                        $body .= '<div class="text-secondary small mt-2">Para envio por WhatsApp, informe o telefone do cliente.</div>';
                    }
                }
                $body .= '</div>';
            }
        }
    } else {
        $params = [];
        $sql = 'SELECT * FROM clientes';
        if ($q !== '') {
            $hasExtras = column_exists($pdo, 'clientes', 'cpf_cnpj') && column_exists($pdo, 'clientes', 'cep');
            $sql .= ' WHERE nome LIKE :q OR telefone LIKE :q OR email LIKE :q';
            if ($hasExtras) {
                $sql .= ' OR cpf_cnpj LIKE :q OR cep LIKE :q OR cidade LIKE :q';
            }
            $params['q'] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Clientes</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
        $body .= '<div class="d-flex gap-2">' . btn_primary('/?p=clientes&a=create', 'Novo cliente') . '</div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $hasExtrasList = column_exists($pdo, 'clientes', 'cpf_cnpj');
        $body .= '<thead class="table-light"><tr><th>Nome</th><th class="d-none d-md-table-cell">Telefone</th><th class="d-none d-md-table-cell">Email</th><th style="width:240px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $body .= '<tr>';
            $meta = (string)($r['telefone'] ?? '');
            if ($hasExtrasList && !empty($r['cpf_cnpj'])) {
                $meta = trim(($meta !== '' ? $meta . ' · ' : '') . (string)$r['cpf_cnpj']);
            }
            $body .= '<td><div class="fw-semibold">' . h((string)$r['nome']) . '</div><div class="text-secondary small d-md-none">' . h($meta) . '</div></td>';
            $body .= '<td class="d-none d-md-table-cell">' . h((string)($r['telefone'] ?? '')) . '</td>';
            $body .= '<td class="d-none d-md-table-cell">' . h((string)($r['email'] ?? '')) . '</td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= btn_secondary('/?p=clientes&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= danger_form('/?p=clientes&a=delete&id=' . $id, 'Excluir');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="4" class="text-center text-secondary py-4">Nenhum cliente encontrado.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

if ($p === 'colaboradores') {
    if ($a === 'create' || $a === 'edit') {
        $id = safe_int($_GET['id'] ?? null);
        $data = ['perfil_id' => '', 'nome' => '', 'telefone' => '', 'email' => '', 'ativo' => 1];
        if ($id) {
            $stmt = $pdo->prepare('SELECT * FROM colaboradores WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $data = $stmt->fetch() ?: $data;
        }

        $hasColabServ = table_exists($pdo, 'colaborador_servicos');
        $hasCategoriaServ = table_exists($pdo, 'servico_categorias') && column_exists($pdo, 'servicos', 'categoria_id');
        $servicos = table_exists($pdo, 'servicos')
            ? ($hasCategoriaServ
                ? $pdo->query('SELECT id, nome, categoria_id FROM servicos WHERE ativo = 1 ORDER BY nome ASC')->fetchAll()
                : $pdo->query('SELECT id, nome FROM servicos WHERE ativo = 1 ORDER BY nome ASC')->fetchAll())
            : [];
        $cats = $hasCategoriaServ ? $pdo->query('SELECT id, nome FROM servico_categorias WHERE ativo = 1 ORDER BY nome ASC')->fetchAll() : [];
        $hasPerfilCol = table_exists($pdo, 'perfis') && column_exists($pdo, 'colaboradores', 'perfil_id');
        $perfis = $hasPerfilCol ? $pdo->query('SELECT id, codigo, nome FROM perfis WHERE ativo = 1 ORDER BY id ASC')->fetchAll() : [];
        $hasFotoCol = column_exists($pdo, 'colaboradores', 'foto_path');
        $fotoEnabled = $hasFotoCol;
        $foto = $fotoEnabled ? trim((string)($data['foto_path'] ?? '')) : '';
        $fotoUrl = '';
        if ($foto !== '' && strpos(str_replace('\\', '/', $foto), 'uploads/') === 0) {
            $fotoUrl = app_url('/' . ltrim($foto, '/'));
        }
        $selected = [];
        if ($hasColabServ && $id) {
            $stmt = $pdo->prepare('SELECT servico_id FROM colaborador_servicos WHERE colaborador_id = :id');
            $stmt->execute(['id' => $id]);
            $selected = array_map(static fn ($r) => (int)$r['servico_id'], $stmt->fetchAll());
        }

        $body .= page_header($id ? 'Editar colaborador' : 'Novo colaborador');
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" enctype="multipart/form-data" action="' . h(app_url('/?p=colaboradores&a=save' . ($id ? '&id=' . (int)$id : ''))) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        $body .= '<div class="row g-3">';
        if ($hasPerfilCol) {
            $selPerfil = safe_int($data['perfil_id'] ?? null);
            if (!$id && !$selPerfil) {
                foreach ($perfis as $pf) {
                    if (trim((string)($pf['codigo'] ?? '')) === 'colaborador') {
                        $selPerfil = (int)$pf['id'];
                        break;
                    }
                }
            }
            $body .= '<div class="col-12 col-md-4"><label class="form-label">Perfil</label><select class="form-select" name="perfil_id" required><option value="">Selecione...</option>';
            foreach ($perfis as $pf) {
                $pid = (int)$pf['id'];
                $body .= '<option value="' . $pid . '"' . ($selPerfil && $selPerfil === $pid ? ' selected' : '') . '>' . h((string)$pf['nome']) . '</option>';
            }
            $body .= '</select></div>';
        }
        $body .= '<div class="col-12 col-md-5"><label class="form-label">Nome</label><input class="form-control" name="nome" value="' . h((string)($data['nome'] ?? '')) . '" required></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Telefone</label><input class="form-control" name="telefone" value="' . h((string)($data['telefone'] ?? '')) . '"></div>';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="' . h((string)($data['email'] ?? '')) . '"></div>';

        $body .= '<div class="col-12 col-lg-6">';
        $body .= '<label class="form-label">Foto</label>';
        if (!$fotoEnabled) {
            $body .= '<div class="text-secondary small mb-2">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar a foto do colaborador.</div>';
        }
        $disabled = $fotoEnabled ? '' : ' disabled';
        $body .= '<div class="d-flex flex-wrap gap-2 align-items-center">';
        $body .= '<input class="form-control" style="max-width:420px" type="file" id="colabFotoInput" name="foto" accept="image/*" capture="environment"' . $disabled . '>';
        $body .= '<button class="btn btn-outline-secondary" type="button" id="colabCaptureBtn"' . $disabled . '>Capturar</button>';
        $body .= '</div>';
        $body .= '<div class="mt-2">';
        $body .= '<img id="colabFotoPreview" class="img-thumbnail" style="max-height:160px; display:' . ($fotoUrl !== '' ? 'block' : 'none') . '" src="' . h($fotoUrl) . '" alt="Foto do colaborador">';
        $body .= '</div>';
        $body .= '</div>';

        if ($hasColabServ) {
            if ($hasCategoriaServ) {
                $body .= '<div class="col-12 col-md-4"><label class="form-label">Categorias</label><select class="form-select" id="colabCategoria" name="categoria_ids[]" multiple>';
                foreach ($cats as $c) {
                    $body .= '<option value="' . (int)$c['id'] . '">' . h((string)$c['nome']) . '</option>';
                }
                $body .= '</select></div>';
            }
            $body .= '<div class="col-12 col-md-6"><label class="form-label">Serviços</label><select class="form-select" id="colabServicoPicker"><option value="">Clique para adicionar...</option>';
            foreach ($servicos as $s) {
                $sid = (int)$s['id'];
                $catId = $hasCategoriaServ ? (int)($s['categoria_id'] ?? 0) : 0;
                $dataCat = $catId ? ' data-cat="' . $catId . '"' : ' data-cat=""';
                $body .= '<option value="' . $sid . '"' . $dataCat . '>' . h((string)$s['nome']) . '</option>';
            }
            $body .= '</select></div>';
            $body .= '<div class="col-12"><div class="app-card p-3"><div class="fw-semibold mb-2">Selecionados</div><div class="row g-2" id="colabServicosBox">';
            foreach ($servicos as $s) {
                $sid = (int)$s['id'];
                if (!in_array($sid, $selected, true)) {
                    continue;
                }
                $body .= '<div class="col-12 col-md-6 col-lg-4 col-xl-3" data-servico-id="' . $sid . '"><div class="form-check"><input class="form-check-input" type="checkbox" name="servico_ids[]" value="' . $sid . '" id="colabServ' . $sid . '" checked><label class="form-check-label" for="colabServ' . $sid . '">' . h((string)$s['nome']) . '</label></div></div>';
            }
            $body .= '</div></div></div>';
        }
        $checked = ((int)($data['ativo'] ?? 1)) === 1 ? ' checked' : '';
        $body .= '<div class="col-12 col-md-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="ativo" id="ativoColab"' . $checked . '><label class="form-check-label" for="ativoColab">Ativo</label></div></div>';
        $body .= '</div>';
        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= btn_secondary('/?p=colaboradores', 'Cancelar');
        $body .= '</div></form></div>';
        $body .= '<div class="modal fade" id="colabCaptureModal" tabindex="-1" aria-hidden="true">';
        $body .= '<div class="modal-dialog modal-dialog-centered">';
        $body .= '<div class="modal-content">';
        $body .= '<div class="modal-header"><h5 class="modal-title">Capturar foto</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>';
        $body .= '<div class="modal-body">';
        $body .= '<video id="colabCaptureVideo" class="w-100 rounded" autoplay playsinline></video>';
        $body .= '<canvas id="colabCaptureCanvas" class="d-none"></canvas>';
        $body .= '</div>';
        $body .= '<div class="modal-footer">';
        $body .= '<button type="button" class="btn btn-primary" id="colabCaptureTake"' . $disabled . '>Capturar</button>';
        $body .= '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>';
        $body .= '</div>';
        $body .= '</div></div></div>';
        if ($id) {
            $cid = (int)$id;
            if (is_array($user) && ($user['role'] ?? '') === 'admin') {
                $hasUsuarios = table_exists($pdo, 'usuarios');
                $colabEmail = trim((string)($data['email'] ?? ''));
                $colabTel = trim((string)($data['telefone'] ?? ''));
                $existingUser = null;
                if ($hasUsuarios && $colabEmail !== '') {
                    $hasColaboradorIdCol = column_exists($pdo, 'usuarios', 'colaborador_id');
                    $sql = 'SELECT id, email FROM usuarios WHERE ';
                    $params = [];
                    if ($hasColaboradorIdCol) {
                        $sql .= 'colaborador_id = :cid OR email = :email';
                        $params = ['cid' => $cid, 'email' => $colabEmail];
                    } else {
                        $sql .= 'email = :email';
                        $params = ['email' => $colabEmail];
                    }
                    $sql .= ' ORDER BY id DESC LIMIT 1';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                    $existingUser = $stmt->fetch() ?: null;
                }

                $body .= '<div class="app-card p-3 mt-3">';
                $body .= '<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">';
                $body .= '<div class="fw-semibold">Acesso do colaborador</div>';
                $body .= '<div class="text-secondary small">A senha aparece para o admin após gerar</div>';
                $body .= '</div>';
                if (!$hasUsuarios) {
                    $body .= '<div class="text-secondary">Tabela de usuários não encontrada. Atualize o banco com o <strong>database/schema.sql</strong>.</div>';
                } elseif ($colabEmail === '') {
                    $body .= '<div class="text-secondary">Informe o email do colaborador para criar o acesso.</div>';
                } else {
                    $body .= '<div class="text-secondary small mb-2">Email de login: <strong>' . h($colabEmail) . '</strong></div>';
                    if (!$existingUser) {
                        $body .= '<div class="d-flex flex-wrap gap-2">' . primary_form('/?p=colaboradores&a=access_create&id=' . $cid, 'Criar acesso e gerar senha') . '</div>';
                    } else {
                        $body .= '<div class="text-secondary small mb-2">Usuário: #' . h((string)$existingUser['id']) . ' (' . h((string)$existingUser['email']) . ')</div>';
                        $body .= '<div class="d-flex flex-wrap gap-2">' . primary_form('/?p=colaboradores&a=access_reset&id=' . $cid, 'Redefinir senha') . '</div>';
                    }
                    if ($colabTel !== '') {
                        $body .= '<div class="text-secondary small mt-2">Se a integração do WhatsApp (Evolution) estiver configurada, a senha também é enviada para o número do colaborador.</div>';
                    } else {
                        $body .= '<div class="text-secondary small mt-2">Para envio por WhatsApp, informe o telefone do colaborador.</div>';
                    }
                }
                $body .= '</div>';
            }
            $hasOs = table_exists($pdo, 'ordens_servico') && table_exists($pdo, 'clientes');
            $hasOsServ = $hasOs && table_exists($pdo, 'os_servicos') && table_exists($pdo, 'servicos');
            $osAbertas = [];
            $osConcluidas = [];
            if ($hasOs) {
                if ($hasOsServ) {
                    $sql = "SELECT o.id, o.titulo, o.status, o.data_fechamento, c.nome AS cliente_nome,
                        (SELECT GROUP_CONCAT(s.nome ORDER BY s.nome SEPARATOR ', ') FROM os_servicos oss2 JOIN servicos s ON s.id = oss2.servico_id WHERE oss2.os_id = o.id) AS servicos
                        FROM ordens_servico o
                        JOIN clientes c ON c.id = o.cliente_id
                        LEFT JOIN os_servicos oss ON oss.os_id = o.id
                        WHERE o.status IN ('aguardando_visita','aberta','em_andamento') AND (o.colaborador_id = :cid OR o.visita_colaborador_id = :cid OR oss.colaborador_id = :cid)
                        GROUP BY o.id
                        ORDER BY o.id DESC
                        LIMIT 20";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(['cid' => $cid]);
                    $osAbertas = $stmt->fetchAll();

                    $sql = "SELECT o.id, o.titulo, o.status, o.data_fechamento, c.nome AS cliente_nome,
                        (SELECT GROUP_CONCAT(s.nome ORDER BY s.nome SEPARATOR ', ') FROM os_servicos oss2 JOIN servicos s ON s.id = oss2.servico_id WHERE oss2.os_id = o.id) AS servicos
                        FROM ordens_servico o
                        JOIN clientes c ON c.id = o.cliente_id
                        LEFT JOIN os_servicos oss ON oss.os_id = o.id
                        WHERE o.status = 'concluida' AND (o.colaborador_id = :cid OR o.visita_colaborador_id = :cid OR oss.colaborador_id = :cid)
                        GROUP BY o.id
                        ORDER BY o.id DESC
                        LIMIT 30";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(['cid' => $cid]);
                    $osConcluidas = $stmt->fetchAll();
                } else {
                    $sql = "SELECT o.id, o.titulo, o.status, o.data_fechamento, c.nome AS cliente_nome
                        FROM ordens_servico o
                        JOIN clientes c ON c.id = o.cliente_id
                        WHERE o.status IN ('aguardando_visita','aberta','em_andamento') AND (o.colaborador_id = :cid OR o.visita_colaborador_id = :cid)
                        ORDER BY o.id DESC
                        LIMIT 20";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(['cid' => $cid]);
                    $osAbertas = $stmt->fetchAll();

                    $sql = "SELECT o.id, o.titulo, o.status, o.data_fechamento, c.nome AS cliente_nome
                        FROM ordens_servico o
                        JOIN clientes c ON c.id = o.cliente_id
                        WHERE o.status = 'concluida' AND (o.colaborador_id = :cid OR o.visita_colaborador_id = :cid)
                        ORDER BY o.id DESC
                        LIMIT 30";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(['cid' => $cid]);
                    $osConcluidas = $stmt->fetchAll();
                }
            }

            $hasNotas = table_exists($pdo, 'colaborador_notas');
            $notas = [];
            if ($hasNotas) {
                $stmt = $pdo->prepare('SELECT id, texto, created_at FROM colaborador_notas WHERE colaborador_id = :cid ORDER BY id DESC LIMIT 20');
                $stmt->execute(['cid' => $cid]);
                $notas = $stmt->fetchAll();
            }

            $body .= '<div class="row g-3 mt-3">';
            $body .= '<div class="col-12 col-lg-6"><div class="app-card p-3">';
            $body .= '<div class="fw-semibold mb-2">OS em andamento</div>';
            if (empty($osAbertas)) {
                $body .= '<div class="text-secondary">Nenhuma OS em andamento.</div>';
            } else {
                $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
                $body .= '<thead><tr><th>#</th><th>Título</th><th>Cliente</th><th>Status</th><th></th></tr></thead><tbody>';
                foreach ($osAbertas as $r) {
                    $oid = (int)$r['id'];
                    $body .= '<tr>';
                    $body .= '<td class="text-nowrap">#' . h((string)$oid) . '</td>';
                    $body .= '<td><div class="fw-semibold">' . h((string)$r['titulo']) . '</div>';
                    if ($hasOsServ) {
                        $sv = trim((string)($r['servicos'] ?? ''));
                        if ($sv !== '') {
                            $body .= '<div class="text-secondary small">' . h($sv) . '</div>';
                        }
                    }
                    $body .= '</td>';
                    $body .= '<td>' . h((string)$r['cliente_nome']) . '</td>';
                    $body .= '<td><span class="badge text-bg-light app-badge">' . h((string)$r['status']) . '</span></td>';
                    $body .= '<td class="text-end">' . btn_secondary('/?p=ordens&a=edit&id=' . $oid, 'Abrir') . '</td>';
                    $body .= '</tr>';
                }
                $body .= '</tbody></table></div>';
            }
            $body .= '</div></div>';

            $body .= '<div class="col-12 col-lg-6"><div class="app-card p-3">';
            $body .= '<div class="fw-semibold mb-2">Serviços concluídos</div>';
            if (empty($osConcluidas)) {
                $body .= '<div class="text-secondary">Nenhuma OS concluída.</div>';
            } else {
                $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
                $body .= '<thead><tr><th>#</th><th>Título</th><th>Cliente</th><th>Fechamento</th></tr></thead><tbody>';
                foreach ($osConcluidas as $r) {
                    $oid = (int)$r['id'];
                    $dt = (string)($r['data_fechamento'] ?? '');
                    $body .= '<tr>';
                    $body .= '<td class="text-nowrap">#' . h((string)$oid) . '</td>';
                    $body .= '<td><div class="fw-semibold">' . h((string)$r['titulo']) . '</div>';
                    if ($hasOsServ) {
                        $sv = trim((string)($r['servicos'] ?? ''));
                        if ($sv !== '') {
                            $body .= '<div class="text-secondary small">' . h($sv) . '</div>';
                        }
                    }
                    $body .= '</td>';
                    $body .= '<td>' . h((string)$r['cliente_nome']) . '</td>';
                    $body .= '<td class="text-nowrap">' . ($dt ? h(date('d/m/Y', strtotime($dt))) : '-') . '</td>';
                    $body .= '</tr>';
                }
                $body .= '</tbody></table></div>';
            }
            $body .= '</div></div>';

            $body .= '<div class="col-12"><div class="app-card p-3">';
            $body .= '<div class="fw-semibold mb-2">Histórico pessoal</div>';
            if (!$hasNotas) {
                $body .= '<div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar histórico pessoal.</div>';
            } else {
                if (($user['role'] ?? '') === 'admin') {
                    $body .= '<form method="post" action="' . h(app_url('/?p=colaboradores&a=nota_add&id=' . (int)$cid)) . '">';
                    $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
                    $body .= '<div class="row g-2">';
                    $body .= '<div class="col-12"><textarea class="form-control" name="texto" rows="3" placeholder="Adicionar anotação..." required></textarea></div>';
                    $body .= '<div class="col-12 d-flex justify-content-end"><button class="btn btn-primary" type="submit">Salvar</button></div>';
                    $body .= '</div></form>';
                }
                if (empty($notas)) {
                    $body .= '<div class="text-secondary mt-3">Nenhuma anotação.</div>';
                } else {
                    $body .= '<div class="mt-3">';
                    foreach ($notas as $n) {
                        $nid = (int)$n['id'];
                        $dt = (string)($n['created_at'] ?? '');
                        $body .= '<div class="app-card p-3 mb-2">';
                        $body .= '<div class="d-flex align-items-start justify-content-between gap-2">';
                        $body .= '<div><div class="text-secondary small mb-1">' . ($dt ? h(date('d/m/Y H:i', strtotime($dt))) : '-') . '</div><div>' . nl2br(h((string)$n['texto'])) . '</div></div>';
                        if (($user['role'] ?? '') === 'admin') {
                            $body .= '<div class="text-nowrap">' . danger_form('/?p=colaboradores&a=nota_delete&id=' . (int)$cid . '&nid=' . $nid, 'Excluir') . '</div>';
                        }
                        $body .= '</div></div>';
                    }
                    $body .= '</div>';
                }
            }
            $body .= '</div></div>';
            $body .= '</div>';
        }
    } else {
        $params = [];
        $sql = 'SELECT * FROM colaboradores';
        if ($q !== '') {
            $sql .= ' WHERE nome LIKE :q OR telefone LIKE :q OR email LIKE :q';
            $params['q'] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY ativo DESC, id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $hasColabServ = table_exists($pdo, 'colaborador_servicos') && table_exists($pdo, 'servicos');
        $servicosPorColab = [];
        if ($hasColabServ) {
            $rel = $pdo->query('SELECT cs.colaborador_id, s.nome FROM colaborador_servicos cs JOIN servicos s ON s.id = cs.servico_id ORDER BY s.nome ASC')->fetchAll();
            foreach ($rel as $r) {
                $cid = (int)$r['colaborador_id'];
                if (!isset($servicosPorColab[$cid])) {
                    $servicosPorColab[$cid] = [];
                }
                $servicosPorColab[$cid][] = (string)$r['nome'];
            }
        }

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Colaboradores</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
        $body .= '<div class="d-flex gap-2">' . btn_primary('/?p=colaboradores&a=create', 'Novo colaborador') . '</div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $body .= '<thead class="table-light"><tr><th>Nome</th><th class="d-none d-md-table-cell">Serviços</th><th class="d-none d-md-table-cell">Ativo</th><th style="width:240px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $servs = $hasColabServ ? implode(', ', $servicosPorColab[$id] ?? []) : '';
            $body .= '<tr>';
            $body .= '<td><div class="fw-semibold">' . h((string)$r['nome']) . '</div><div class="text-secondary small d-md-none">' . h($servs) . '</div></td>';
            $body .= '<td class="d-none d-md-table-cell">' . h($servs) . '</td>';
            $body .= '<td class="d-none d-md-table-cell">' . (((int)($r['ativo'] ?? 0)) === 1 ? '<span class="badge text-bg-success">Sim</span>' : '<span class="badge text-bg-secondary">Não</span>') . '</td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= btn_secondary('/?p=colaboradores&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= danger_form('/?p=colaboradores&a=delete&id=' . $id, 'Excluir');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="4" class="text-center text-secondary py-4">Nenhum colaborador encontrado.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

if ($p === 'servicos') {
    if ($a === 'categorias') {
        if (!table_exists($pdo, 'servico_categorias')) {
            $body .= page_header('Categorias de serviço');
            $body .= '<div class="app-card p-4"><div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar categorias.</div></div>';
        } else {
            $cid = safe_int($_GET['id'] ?? null);
            $cat = ['nome' => '', 'ativo' => 1];
            if ($cid) {
                $stmt = $pdo->prepare('SELECT * FROM servico_categorias WHERE id = :id');
                $stmt->execute(['id' => $cid]);
                $cat = $stmt->fetch() ?: $cat;
            }
            $params = [];
            $sql = 'SELECT * FROM servico_categorias';
            if ($q !== '') {
                $sql .= ' WHERE nome LIKE :q';
                $params['q'] = '%' . $q . '%';
            }
            $sql .= ' ORDER BY ativo DESC, nome ASC, id ASC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
            $body .= '<div><h1 class="h4 mb-0">Categorias de serviço</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
            $body .= '<div class="d-flex gap-2">' . btn_secondary('/?p=servicos', 'Voltar') . '</div>';
            $body .= '</div>';

            $body .= '<div class="app-card p-3 mb-3">';
            $body .= '<form method="post" action="' . h(app_url('/?p=servicos&a=save&kind=categoria' . ($cid ? '&id=' . (int)$cid : ''))) . '">';
            $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
            $body .= '<div class="row g-3">';
            $body .= '<div class="col-12 col-md-7"><label class="form-label">' . ($cid ? 'Editar categoria' : 'Nova categoria') . '</label><input class="form-control" name="nome" value="' . h((string)($cat['nome'] ?? '')) . '" required></div>';
            $checked = ((int)($cat['ativo'] ?? 1)) === 1 ? ' checked' : '';
            $body .= '<div class="col-12 col-md-5 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="ativo" id="ativoCat"' . $checked . '><label class="form-check-label" for="ativoCat">Ativo</label></div></div>';
            $body .= '</div>';
            $body .= '<div class="d-flex gap-2 mt-3">';
            $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
            if ($cid) {
                $body .= btn_secondary('/?p=servicos&a=categorias', 'Cancelar');
            }
            $body .= '</div></form></div>';

            $body .= '<div class="app-card p-0 overflow-hidden">';
            $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
            $body .= '<thead class="table-light"><tr><th>Categoria</th><th class="d-none d-md-table-cell">Ativo</th><th style="width:240px"></th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $rid = (int)$r['id'];
                $body .= '<tr>';
                $body .= '<td><div class="fw-semibold">' . h((string)$r['nome']) . '</div></td>';
                $body .= '<td class="d-none d-md-table-cell">' . (((int)($r['ativo'] ?? 0)) === 1 ? '<span class="badge text-bg-success">Sim</span>' : '<span class="badge text-bg-secondary">Não</span>') . '</td>';
                $body .= '<td class="text-end text-nowrap">';
                $body .= btn_secondary('/?p=servicos&a=categorias&id=' . $rid, 'Editar') . ' ';
                $body .= danger_form('/?p=servicos&a=delete&kind=categoria&id=' . $rid, 'Excluir');
                $body .= '</td></tr>';
            }
            if (empty($rows)) {
                $body .= '<tr><td colspan="3" class="text-center text-secondary py-4">Nenhuma categoria encontrada.</td></tr>';
            }
            $body .= '</tbody></table></div></div>';
        }
    } elseif ($a === 'create' || $a === 'edit') {
        $id = safe_int($_GET['id'] ?? null);
        $data = ['categoria_id' => '', 'nome' => '', 'descricao' => '', 'tipo_cobranca' => '', 'valor_custo' => '0.00', 'margem_percent' => '0.00', 'preco' => '0.00', 'duracao_min' => '', 'ativo' => 1];
        $hasPrecificacao = column_exists($pdo, 'servicos', 'tipo_cobranca') && column_exists($pdo, 'servicos', 'valor_custo') && column_exists($pdo, 'servicos', 'margem_percent');
        $hasCategoria = column_exists($pdo, 'servicos', 'categoria_id') && table_exists($pdo, 'servico_categorias');
        if ($id) {
            $stmt = $pdo->prepare('SELECT * FROM servicos WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $data = $stmt->fetch() ?: $data;
        }

        $body .= page_header($id ? 'Editar serviço' : 'Novo serviço');
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" action="' . h(app_url('/?p=servicos&a=save' . ($id ? '&id=' . (int)$id : ''))) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-md-5"><label class="form-label">Nome</label><input class="form-control" name="nome" value="' . h((string)($data['nome'] ?? '')) . '" required></div>';
        if ($hasCategoria) {
            $cats = $pdo->query('SELECT id, nome, ativo FROM servico_categorias ORDER BY ativo DESC, nome ASC')->fetchAll();
            $selCat = safe_int($data['categoria_id'] ?? null);
            $body .= '<div class="col-12 col-md-4"><label class="form-label">Categoria</label><div class="d-flex gap-2"><select class="form-select" name="categoria_id"><option value="">Sem categoria</option>';
            foreach ($cats as $c) {
                $cid = (int)$c['id'];
                $label = (string)($c['nome'] ?? '');
                $suf = ((int)($c['ativo'] ?? 1)) === 1 ? '' : ' (inativa)';
                $body .= '<option value="' . $cid . '"' . ($selCat && $selCat === $cid ? ' selected' : '') . '>' . h($label . $suf) . '</option>';
            }
            $body .= '</select>' . btn_secondary('/?p=servicos&a=categorias', 'Categorias') . '</div></div>';
        }
        $tipo = (string)($data['tipo_cobranca'] ?? '');
        if (!in_array($tipo, ['diaria', 'empreita', 'a_combinar'], true)) {
            $tipo = '';
        }
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Tipo</label><select class="form-select" name="tipo_cobranca" id="servTipoCobranca" required>';
        $body .= '<option value="">Selecione...</option>';
        $body .= '<option value="diaria"' . ($tipo === 'diaria' ? ' selected' : '') . '>Diária</option>';
        $body .= '<option value="empreita"' . ($tipo === 'empreita' ? ' selected' : '') . '>Empreita</option>';
        $body .= '<option value="a_combinar"' . ($tipo === 'a_combinar' ? ' selected' : '') . '>A combinar</option>';
        $body .= '</select></div>';
        $body .= '<div class="col-12 col-md-2" id="servDuracaoWrap"><label class="form-label">Tempo da diária (min)</label><input class="form-control" id="servDuracao" type="number" min="0" name="duracao_min" value="' . h((string)($data['duracao_min'] ?? '')) . '"></div>';
        $checked = ((int)($data['ativo'] ?? 1)) === 1 ? ' checked' : '';
        $body .= '<div class="col-12 col-md-2 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="ativo" id="ativoServico"' . $checked . '><label class="form-check-label" for="ativoServico">Ativo</label></div></div>';
        $custo = money_br((float)($data['valor_custo'] ?? 0));
        $margem = number_format((float)($data['margem_percent'] ?? 0), 2, ',', '.');
        $precoFinal = money_br((float)($data['preco'] ?? 0));
        $body .= '<div class="col-12" id="servPrecificacaoFields">';
        if (!$hasPrecificacao) {
            $body .= '<div class="text-secondary small mb-2">Banco ainda sem colunas de custo/margem. Por enquanto será salvo apenas o preço final.</div>';
        }
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Custo (empresa) (R$)</label><input class="form-control" name="valor_custo" id="servCusto" inputmode="decimal" value="' . h($custo) . '"></div>';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Margem (%)</label><input class="form-control" name="margem_percent" id="servMargem" inputmode="decimal" value="' . h($margem) . '"></div>';
        $ro = $hasPrecificacao ? ' readonly' : '';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Preço final (R$)</label><input class="form-control" name="preco" id="servPreco" inputmode="decimal"' . $ro . ' value="' . h($precoFinal) . '"></div>';
        $body .= '</div></div>';
        $body .= '<div class="col-12"><label class="form-label">Descrição</label><textarea class="form-control" name="descricao" rows="4">' . h((string)($data['descricao'] ?? '')) . '</textarea></div>';
        $body .= '</div>';
        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= btn_secondary('/?p=servicos', 'Cancelar');
        $body .= '</div></form></div>';
    } else {
        $params = [];
        $hasCategoria = column_exists($pdo, 'servicos', 'categoria_id') && table_exists($pdo, 'servico_categorias');
        $sql = $hasCategoria ? 'SELECT s.*, c.nome AS categoria_nome FROM servicos s LEFT JOIN servico_categorias c ON c.id = s.categoria_id' : 'SELECT * FROM servicos';
        if ($q !== '') {
            if ($hasCategoria) {
                $sql .= ' WHERE s.nome LIKE :q OR s.descricao LIKE :q OR c.nome LIKE :q';
            } else {
                $sql .= ' WHERE nome LIKE :q OR descricao LIKE :q';
            }
            $params['q'] = '%' . $q . '%';
        }
        $sql .= $hasCategoria ? ' ORDER BY s.ativo DESC, s.id DESC' : ' ORDER BY ativo DESC, id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Serviços</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
        $body .= '<div class="d-flex gap-2">' . btn_primary('/?p=servicos&a=create', 'Novo serviço') . ($hasCategoria ? (' ' . btn_secondary('/?p=servicos&a=categorias', 'Categorias')) : '') . '</div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $body .= '<thead class="table-light"><tr><th>Serviço</th>' . ($hasCategoria ? '<th class="d-none d-lg-table-cell">Categoria</th>' : '') . '<th class="d-none d-md-table-cell">Preço</th><th class="d-none d-md-table-cell">Duração</th><th class="d-none d-md-table-cell">Ativo</th><th style="width:240px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $body .= '<tr>';
            $body .= '<td><div class="fw-semibold">' . h((string)$r['nome']) . '</div><div class="text-secondary small d-md-none">' . h((string)($r['descricao'] ?? '')) . '</div></td>';
            if ($hasCategoria) {
                $body .= '<td class="d-none d-lg-table-cell">' . h((string)($r['categoria_nome'] ?? '-')) . '</td>';
            }
            $body .= '<td class="d-none d-md-table-cell">R$ ' . h(money_br((float)$r['preco'])) . '</td>';
            $body .= '<td class="d-none d-md-table-cell">' . h(($r['duracao_min'] !== null && $r['duracao_min'] !== '' ? (string)$r['duracao_min'] . ' min' : '-')) . '</td>';
            $body .= '<td class="d-none d-md-table-cell">' . (((int)($r['ativo'] ?? 0)) === 1 ? '<span class="badge text-bg-success">Sim</span>' : '<span class="badge text-bg-secondary">Não</span>') . '</td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= btn_secondary('/?p=servicos&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= danger_form('/?p=servicos&a=delete&id=' . $id, 'Excluir');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="' . ($hasCategoria ? '6' : '5') . '" class="text-center text-secondary py-4">Nenhum serviço encontrado.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

if ($p === 'materiais') {
    if (!table_exists($pdo, 'materiais')) {
        $body .= page_header('Materiais');
        $body .= '<div class="app-card p-4">';
        $body .= '<h2 class="h6 mb-2">Banco desatualizado</h2>';
        $body .= '<div class="text-secondary">Importe/atualize o <strong>database/schema.sql</strong> para criar a tabela <strong>materiais</strong>.</div>';
        $body .= '</div>';
    } elseif ($a === 'create' || $a === 'edit') {
        $id = safe_int($_GET['id'] ?? null);
        $data = ['nome' => '', 'unidade_medida' => 'un', 'descricao' => '', 'valor_custo' => '0.00', 'valor_venda' => '0.00'];
        if ($id) {
            $stmt = $pdo->prepare('SELECT * FROM materiais WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $data = $stmt->fetch() ?: $data;
        }

        $body .= page_header($id ? 'Editar material' : 'Novo material', 'Cadastro de insumos e revenda');
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" action="' . h(app_url('/?p=materiais&a=save' . ($id ? '&id=' . (int)$id : ''))) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-md-6"><label class="form-label">Nome do material</label><input class="form-control" name="nome" value="' . h((string)($data['nome'] ?? '')) . '" required></div>';
        $un = (string)($data['unidade_medida'] ?? 'un');
        $medidas = [];
        if (table_exists($pdo, 'medidas')) {
            $medidas = $pdo->query('SELECT nome, sigla FROM medidas ORDER BY nome ASC')->fetchAll();
        } else {
            $medidas = [
                ['nome' => 'Unidade', 'sigla' => 'un'],
                ['nome' => 'Metro', 'sigla' => 'm'],
                ['nome' => 'Metro²', 'sigla' => 'm2'],
                ['nome' => 'Metro³', 'sigla' => 'm3'],
            ];
        }
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Medida</label><select class="form-select" name="unidade_medida">';
        foreach ($medidas as $m) {
            $sigla = (string)($m['sigla'] ?? '');
            $nomeMed = (string)($m['nome'] ?? '');
            if ($sigla === '') {
                continue;
            }
            $sel = $sigla === $un ? ' selected' : '';
            $label = $nomeMed !== '' ? ($nomeMed . ' (' . $sigla . ')') : $sigla;
            $body .= '<option value="' . h($sigla) . '"' . $sel . '>' . h($label) . '</option>';
        }
        $body .= '</select></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Custo (R$)</label><input class="form-control" name="valor_custo" inputmode="decimal" value="' . h((string)($data['valor_custo'] ?? '0.00')) . '"></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Venda (R$)</label><input class="form-control" name="valor_venda" inputmode="decimal" value="' . h((string)($data['valor_venda'] ?? '0.00')) . '"></div>';
        $body .= '<div class="col-12"><label class="form-label">Descrição</label><textarea class="form-control" name="descricao" rows="4">' . h((string)($data['descricao'] ?? '')) . '</textarea></div>';
        $body .= '</div>';
        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= btn_secondary('/?p=materiais', 'Cancelar');
        $body .= '</div></form></div>';
    } else {
        $params = [];
        $sql = 'SELECT * FROM materiais';
        if ($q !== '') {
            $sql .= ' WHERE nome LIKE :q OR descricao LIKE :q OR unidade_medida LIKE :q';
            $params['q'] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Materiais</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
        $body .= '<div class="d-flex gap-2">' . btn_primary('/?p=materiais&a=create', 'Novo material') . '</div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $body .= '<thead class="table-light"><tr><th>Material</th><th class="d-none d-md-table-cell">Medida</th><th class="d-none d-md-table-cell">Custo</th><th class="d-none d-md-table-cell">Venda</th><th style="width:240px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $body .= '<tr>';
            $body .= '<td><div class="fw-semibold">' . h((string)$r['nome']) . '</div><div class="text-secondary small d-md-none">' . h((string)($r['descricao'] ?? '')) . '</div></td>';
            $body .= '<td class="d-none d-md-table-cell">' . h((string)($r['unidade_medida'] ?? '')) . '</td>';
            $body .= '<td class="d-none d-md-table-cell">R$ ' . h(money_br((float)($r['valor_custo'] ?? 0))) . '</td>';
            $body .= '<td class="d-none d-md-table-cell">R$ ' . h(money_br((float)($r['valor_venda'] ?? 0))) . '</td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= btn_secondary('/?p=materiais&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= danger_form('/?p=materiais&a=delete&id=' . $id, 'Excluir');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="5" class="text-center text-secondary py-4">Nenhum material encontrado.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

if ($p === 'medidas') {
    if (!table_exists($pdo, 'medidas')) {
        $body .= page_header('Medidas');
        $body .= '<div class="app-card p-4">';
        $body .= '<h2 class="h6 mb-2">Banco desatualizado</h2>';
        $body .= '<div class="text-secondary">Importe/atualize o <strong>database/schema.sql</strong> para criar a tabela <strong>medidas</strong>.</div>';
        $body .= '</div>';
    } elseif ($a === 'create' || $a === 'edit') {
        $id = safe_int($_GET['id'] ?? null);
        $data = ['nome' => '', 'sigla' => ''];
        if ($id) {
            $stmt = $pdo->prepare('SELECT * FROM medidas WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $data = $stmt->fetch() ?: $data;
        }

        $body .= page_header($id ? 'Editar medida' : 'Nova medida', 'Unidades de medida para materiais');
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" action="' . h(app_url('/?p=medidas&a=save' . ($id ? '&id=' . (int)$id : ''))) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-md-7"><label class="form-label">Nome</label><input class="form-control" name="nome" value="' . h((string)($data['nome'] ?? '')) . '" required></div>';
        $body .= '<div class="col-12 col-md-5"><label class="form-label">Sigla</label><input class="form-control" name="sigla" value="' . h((string)($data['sigla'] ?? '')) . '" maxlength="10" required></div>';
        $body .= '</div>';
        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= btn_secondary('/?p=medidas', 'Cancelar');
        $body .= '</div></form></div>';
    } else {
        $params = [];
        $sql = 'SELECT * FROM medidas';
        if ($q !== '') {
            $sql .= ' WHERE nome LIKE :q OR sigla LIKE :q';
            $params['q'] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY nome ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Medidas</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
        $body .= '<div class="d-flex gap-2">' . btn_primary('/?p=medidas&a=create', 'Nova medida') . '</div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $body .= '<thead class="table-light"><tr><th>Nome</th><th>Sigla</th><th style="width:240px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $body .= '<tr>';
            $body .= '<td class="fw-semibold">' . h((string)$r['nome']) . '</td>';
            $body .= '<td><span class="badge text-bg-light app-badge">' . h((string)$r['sigla']) . '</span></td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= btn_secondary('/?p=medidas&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= danger_form('/?p=medidas&a=delete&id=' . $id, 'Excluir');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="3" class="text-center text-secondary py-4">Nenhuma medida encontrada.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

if ($p === 'agendamentos') {
    $clientes = $pdo->query('SELECT id, nome FROM clientes ORDER BY nome ASC')->fetchAll();
    $hasFiltroVisitante = table_exists($pdo, 'usuarios')
        && table_exists($pdo, 'perfis')
        && column_exists($pdo, 'usuarios', 'colaborador_id')
        && column_exists($pdo, 'usuarios', 'perfil_id');
    $hasPerfilVisitanteColab = table_exists($pdo, 'perfis') && column_exists($pdo, 'colaboradores', 'perfil_id');
    $colabsSql = $hasPerfilVisitanteColab
        ? 'SELECT co.id, co.nome FROM colaboradores co LEFT JOIN perfis pco ON pco.id = co.perfil_id WHERE co.ativo = 1'
        : 'SELECT co.id, co.nome FROM colaboradores co WHERE co.ativo = 1';
    if ($hasPerfilVisitanteColab) {
        $colabsSql .= " AND (pco.codigo IS NULL OR pco.codigo <> 'visitante')";
    }
    if ($hasFiltroVisitante) {
        $colabsSql .= " AND co.id NOT IN (
            SELECT u.colaborador_id
            FROM usuarios u
            JOIN perfis p ON p.id = u.perfil_id
            WHERE u.colaborador_id IS NOT NULL AND p.codigo = 'visitante'
        )";
    }
    $colabsSql .= ' ORDER BY co.nome ASC';
    $colabs = $pdo->query($colabsSql)->fetchAll();
    $statusAg = ['agendado' => 'Agendado', 'confirmado' => 'Confirmado', 'concluido' => 'Concluído', 'cancelado' => 'Cancelado'];
    if (table_exists($pdo, 'status_agendamento')) {
        $rows = $pdo->query('SELECT codigo, nome FROM status_agendamento WHERE ativo = 1 ORDER BY id ASC')->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $codigo = trim((string)($r['codigo'] ?? ''));
            $nome = trim((string)($r['nome'] ?? ''));
            if ($codigo === '') {
                continue;
            }
            $map[$codigo] = $nome !== '' ? $nome : $codigo;
        }
        if (!empty($map)) {
            $statusAg = $map;
        }
    }

    if ($a === 'create' || $a === 'edit') {
        $id = safe_int($_GET['id'] ?? null);
        $data = ['cliente_id' => '', 'servico_id' => '', 'colaborador_id' => '', 'data_inicio' => '', 'data_fim' => '', 'status' => 'agendado'];
        if ($id) {
            $stmt = $pdo->prepare('SELECT * FROM agendamentos WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            if ($row) {
                $data = $row;
            }
        }

        $selectedColabId = safe_int($data['colaborador_id'] ?? null);
        if ($selectedColabId) {
            $found = false;
            foreach ($colabs as $co) {
                if ((int)($co['id'] ?? 0) === $selectedColabId) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $stmt = $pdo->prepare('SELECT id, nome FROM colaboradores WHERE id = :id LIMIT 1');
                $stmt->execute(['id' => $selectedColabId]);
                $extra = $stmt->fetch();
                if ($extra) {
                    $colabs[] = $extra;
                }
            }
        }

        $userNow = session_user();
        $userColabId = $userNow ? ($userNow['colaborador_id'] ?? null) : null;
        $canEditarDetalhes = (($userNow['role'] ?? '') === 'admin');
        if (!$canEditarDetalhes && $id && is_int($userColabId) && $userColabId > 0) {
            $canEditarDetalhes = (int)($data['colaborador_id'] ?? 0) === $userColabId;
        }

        $body .= page_header($id ? 'Editar agendamento' : 'Novo agendamento');
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" action="' . h(app_url('/?p=agendamentos&a=save' . ($id ? '&id=' . (int)$id : ''))) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';

        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-md-5">';
        $body .= '<label class="form-label">Cliente</label>';
        $body .= '<select class="form-select" name="cliente_id" id="agClienteSelect" required><option value="">Selecione...</option>';
        foreach ($clientes as $c) {
            $sel = ((string)$c['id'] === (string)($data['cliente_id'] ?? '')) ? ' selected' : '';
            $body .= '<option value="' . (int)$c['id'] . '"' . $sel . '>' . h((string)$c['nome']) . '</option>';
        }
        $body .= '</select></div>';

        $body .= '<div class="col-12 col-md-7 d-flex align-items-end">';
        $body .= '<div class="form-check form-switch">';
        $body .= '<input class="form-check-input" type="checkbox" name="novo_cliente" value="1" id="agNovoClienteToggle">';
        $body .= '<label class="form-check-label" for="agNovoClienteToggle">Lançar novo cliente</label>';
        $body .= '</div>';
        $body .= '</div>';

        $body .= '<div class="col-12 d-none" id="agNovoClienteFields">';
        $body .= '<div class="app-card p-3">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-md-6"><label class="form-label">Nome</label><input class="form-control" name="novo_cliente_nome"></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">CPF/CNPJ</label><input class="form-control" name="novo_cliente_cpf_cnpj"></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Telefone</label><input class="form-control" name="novo_cliente_telefone"></div>';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Email</label><input class="form-control" type="email" name="novo_cliente_email"></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">CEP</label><input class="form-control" name="novo_cliente_cep" inputmode="numeric" placeholder="00000-000"></div>';
        $body .= '<div class="col-12 col-md-5"><label class="form-label">Logradouro</label><input class="form-control" name="novo_cliente_logradouro"></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Número</label><input class="form-control" name="novo_cliente_numero"></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Complemento</label><input class="form-control" name="novo_cliente_complemento"></div>';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Bairro</label><input class="form-control" name="novo_cliente_bairro"></div>';
        $body .= '<div class="col-12 col-md-3"><label class="form-label">Cidade</label><input class="form-control" name="novo_cliente_cidade"></div>';
        $body .= '<div class="col-12 col-md-2"><label class="form-label">UF</label><input class="form-control text-uppercase" name="novo_cliente_uf" maxlength="2"></div>';
        $body .= '</div>';
        $body .= '</div>';
        $body .= '</div>';

        $body .= '<div class="col-12 col-md-3"><label class="form-label">Colaborador</label><select class="form-select" name="colaborador_id"><option value="">(opcional)</option>';
        foreach ($colabs as $co) {
            $sel = ((string)$co['id'] === (string)($data['colaborador_id'] ?? '')) ? ' selected' : '';
            $body .= '<option value="' . (int)$co['id'] . '"' . $sel . '>' . h((string)$co['nome']) . '</option>';
        }
        $body .= '</select></div>';

        $body .= '<div class="col-12 col-md-5"><label class="form-label">Data da visita</label><input class="form-control" type="datetime-local" name="data_inicio" value="' . h(mysql_to_dtlocal((string)($data['data_inicio'] ?? ''))) . '" required></div>';

        $statusValue = (string)($data['status'] ?? 'agendado');
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Status</label><select class="form-select" name="status">';
        foreach ($statusAg as $k => $label) {
            $sel = $statusValue === $k ? ' selected' : '';
            $body .= '<option value="' . h($k) . '"' . $sel . '>' . h($label) . '</option>';
        }
        $body .= '</select></div>';
        $body .= '</div>';

        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= btn_secondary('/?p=agendamentos', 'Cancelar');
        $body .= '</div></form></div>';
    } else {
        $params = [];
        $hasOsLinkAg = table_exists($pdo, 'ordens_servico') && column_exists($pdo, 'ordens_servico', 'agendamento_id') && column_exists($pdo, 'ordens_servico', 'visita_agendada_em');
        $sql = "SELECT a.*, c.nome AS cliente_nome, co.nome AS colaborador_nome" . ($hasOsLinkAg ? ", o.visita_agendada_em AS visita_agendada_em" : "") . "
            FROM agendamentos a
            JOIN clientes c ON c.id = a.cliente_id
            LEFT JOIN colaboradores co ON co.id = a.colaborador_id" . ($hasOsLinkAg ? "
            LEFT JOIN ordens_servico o ON o.id = (SELECT MAX(oo.id) FROM ordens_servico oo WHERE oo.agendamento_id = a.id)" : "");
        if ($q !== '') {
            $sql .= " WHERE c.nome LIKE :q OR co.nome LIKE :q OR a.status LIKE :q";
            $params['q'] = '%' . $q . '%';
        }
        $sql .= $hasOsLinkAg ? " ORDER BY (o.visita_agendada_em IS NULL) ASC, o.visita_agendada_em ASC, a.id DESC LIMIT 200" : " ORDER BY a.id DESC LIMIT 200";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Agendamentos</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
        $body .= '<div class="d-flex gap-2">' . btn_primary('/?p=agendamentos&a=create', 'Novo agendamento') . '</div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $body .= '<thead class="table-light"><tr><th>Visita</th><th>Cliente</th><th class="d-none d-lg-table-cell">Colaborador</th><th>Status</th><th style="width:320px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $body .= '<tr>';
            $dt = $hasOsLinkAg ? (string)($r['visita_agendada_em'] ?? '') : (string)($r['data_inicio'] ?? '');
            $body .= '<td class="text-nowrap">' . ($dt ? h(date('d/m/Y H:i', strtotime($dt))) : '-') . '</td>';
            $body .= '<td><div class="fw-semibold">' . h((string)$r['cliente_nome']) . '</div></td>';
            $body .= '<td class="d-none d-lg-table-cell">' . h((string)($r['colaborador_nome'] ?? '-')) . '</td>';
            $body .= '<td><span class="badge text-bg-light app-badge">' . h((string)$r['status']) . '</span></td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= btn_secondary('/?p=agendamentos&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= btn_secondary('/?p=ordens&a=create&from_ag=' . $id, 'Gerar OS') . ' ';
            $body .= danger_form('/?p=agendamentos&a=delete&id=' . $id, 'Excluir');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="5" class="text-center text-secondary py-4">Nenhum agendamento encontrado.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

if ($p === 'visitas') {
    if (!table_exists($pdo, 'ordens_servico') || !column_exists($pdo, 'ordens_servico', 'visita_agendada_em') || !column_exists($pdo, 'ordens_servico', 'visita_colaborador_id')) {
        $body .= page_header('Visitas', 'Requer campos de visita em ordens de serviço');
        $body .= '<div class="app-card p-4"><div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar a fila de visitas.</div></div>';
    } else {
        $user = session_user();
        $userColabId = $user ? ($user['colaborador_id'] ?? null) : null;

        $params = [];
        $sql = "SELECT o.id, o.titulo, o.visita_agendada_em, o.status, c.nome AS cliente_nome, c.endereco AS cliente_endereco, co.nome AS visita_colaborador_nome
            FROM ordens_servico o
            JOIN clientes c ON c.id = o.cliente_id
            LEFT JOIN colaboradores co ON co.id = o.visita_colaborador_id
            WHERE o.status = 'aguardando_visita'";
        if (($user['role'] ?? '') !== 'admin') {
            if (is_int($userColabId) && $userColabId > 0) {
                $sql .= ' AND o.visita_colaborador_id = :cid';
                $params['cid'] = $userColabId;
            } else {
                $sql .= ' AND 1=0';
            }
        }
        if ($q !== '') {
            $sql .= ' AND (c.nome LIKE :q OR o.titulo LIKE :q)';
            $params['q'] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY o.visita_agendada_em ASC, o.id ASC LIMIT 200';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Visitas em espera</h1><div class="text-secondary small">' . h((string)count($rows)) . ' visita(s)</div></div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $body .= '<thead class="table-light"><tr><th>Data</th><th>Cliente</th><th class="d-none d-lg-table-cell">Responsável</th><th class="d-none d-xl-table-cell">Título</th><th style="width:320px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $dt = (string)($r['visita_agendada_em'] ?? '');
            $body .= '<tr>';
            $body .= '<td class="text-nowrap">' . ($dt ? h(date('d/m/Y H:i', strtotime($dt))) : '-') . '</td>';
            $body .= '<td><div class="fw-semibold">' . h((string)$r['cliente_nome']) . '</div><div class="text-secondary small">' . h((string)($r['cliente_endereco'] ?? '')) . '</div></td>';
            $body .= '<td class="d-none d-lg-table-cell">' . h((string)($r['visita_colaborador_nome'] ?? '-')) . '</td>';
            $body .= '<td class="d-none d-xl-table-cell">' . h((string)($r['titulo'] ?? '')) . '</td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= primary_form('/?p=visitas&a=visitar&id=' . $id, 'Visitar') . ' ';
            $body .= btn_secondary('/?p=ordens&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= danger_form('/?p=visitas&a=cancelar&id=' . $id, 'Cancelar');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="5" class="text-center text-secondary py-4">Nenhuma visita em espera.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

if ($p === 'ordens') {
    $clientes = $pdo->query('SELECT id, nome FROM clientes ORDER BY nome ASC')->fetchAll();
    $servicos = $pdo->query('SELECT id, nome FROM servicos ORDER BY nome ASC')->fetchAll();
    $colabs = $pdo->query('SELECT id, nome FROM colaboradores ORDER BY nome ASC')->fetchAll();
    $hasOsServicos = table_exists($pdo, 'os_servicos');
    $hasOsMateriais = table_exists($pdo, 'os_materiais');
    $hasMateriais = table_exists($pdo, 'materiais');
    $hasColabServ = table_exists($pdo, 'colaborador_servicos');
    $hasVisitaAgendadaCol = column_exists($pdo, 'ordens_servico', 'visita_agendada_em');
    $hasVisitaColabCol = column_exists($pdo, 'ordens_servico', 'visita_colaborador_id');

    if ($a === 'create' || $a === 'edit') {
        $id = safe_int($_GET['id'] ?? null);
        $data = [
            'cliente_id' => '',
            'colaborador_id' => '',
            'servico_id' => '',
            'titulo' => '',
            'descricao' => '',
            'valor' => '0.00',
            'status' => $hasOsServicos ? 'aguardando_visita' : 'aberta',
            'visita_agendada_em' => '',
            'visita_colaborador_id' => '',
            'data_abertura' => date('Y-m-d'),
            'data_fechamento' => '',
        ];

        $fromAg = safe_int($_GET['from_ag'] ?? null);
        $osServicosRows = [];
        if (!$id && $fromAg) {
            $stmt = $pdo->prepare("SELECT a.*, c.nome AS cliente_nome
                FROM agendamentos a
                JOIN clientes c ON c.id = a.cliente_id
                WHERE a.id = :id");
            $stmt->execute(['id' => $fromAg]);
            $ag = $stmt->fetch();
            if ($ag) {
                $data['cliente_id'] = $ag['cliente_id'];
                $data['colaborador_id'] = $ag['colaborador_id'] ?? '';
                $data['titulo'] = 'OS - ' . (string)($ag['cliente_nome'] ?? ('Cliente #' . (int)($ag['cliente_id'] ?? 0)));
                $data['descricao'] = 'Gerada a partir do agendamento #' . (int)$fromAg . '.';
                if ($hasVisitaAgendadaCol) {
                    $data['visita_agendada_em'] = (string)($ag['data_inicio'] ?? '');
                }
                if ($hasVisitaColabCol) {
                    $data['visita_colaborador_id'] = (string)($ag['colaborador_id'] ?? '');
                }
            }
        }

        if ($id) {
            $stmt = $pdo->prepare('SELECT * FROM ordens_servico WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $data = $stmt->fetch() ?: $data;
        }

        if ($hasOsServicos) {
            if ($id) {
                $stmt = $pdo->prepare('SELECT servico_id, colaborador_id FROM os_servicos WHERE os_id = :id ORDER BY id ASC');
                $stmt->execute(['id' => $id]);
                $osServicosRows = $stmt->fetchAll() ?: [];
            }
            if (empty($osServicosRows)) {
                $sid = safe_int($data['servico_id'] ?? null);
                if ($sid) {
                    $osServicosRows[] = ['servico_id' => $sid, 'colaborador_id' => safe_int($data['colaborador_id'] ?? null)];
                } else {
                    $osServicosRows[] = ['servico_id' => '', 'colaborador_id' => ''];
                }
            }
        }

        $osMateriaisRows = [];
        $materiaisList = [];
        $materiaisMap = [];
        if ($hasMateriais) {
            $materiaisList = $pdo->query('SELECT id, nome, unidade_medida, valor_custo, valor_venda FROM materiais ORDER BY nome ASC')->fetchAll();
            foreach ($materiaisList as $m) {
                $materiaisMap[(int)$m['id']] = [
                    'unidade_medida' => (string)($m['unidade_medida'] ?? 'un'),
                    'valor_custo' => (float)($m['valor_custo'] ?? 0),
                    'valor_venda' => (float)($m['valor_venda'] ?? 0),
                ];
            }
        }
        if ($hasOsMateriais && $id) {
            $stmt = $pdo->prepare('SELECT material_id, quantidade, unidade_medida, descricao, valor_custo, valor_venda FROM os_materiais WHERE os_id = :id ORDER BY id ASC');
            $stmt->execute(['id' => $id]);
            $osMateriaisRows = $stmt->fetchAll() ?: [];
        }

        $colabsPorServico = [];
        if ($hasColabServ) {
            $rows = $pdo->query('SELECT cs.servico_id, cs.colaborador_id FROM colaborador_servicos cs JOIN colaboradores co ON co.id = cs.colaborador_id WHERE co.ativo = 1')->fetchAll();
            foreach ($rows as $r) {
                $sid = (int)$r['servico_id'];
                $cid = (int)$r['colaborador_id'];
                if (!isset($colabsPorServico[$sid])) {
                    $colabsPorServico[$sid] = [];
                }
                $colabsPorServico[$sid][] = $cid;
            }
        }

        $body .= page_header($id ? 'Editar OS' : 'Nova OS', 'Ordem de serviço');
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" action="' . h(app_url('/?p=ordens&a=save' . ($id ? '&id=' . (int)$id : ''))) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';

        $body .= '<ul class="nav nav-tabs" role="tablist">';
        $body .= '<li class="nav-item" role="presentation"><button class="nav-link active" id="os-tab-serv" data-bs-toggle="tab" data-bs-target="#os-pane-serv" type="button" role="tab">Serviços & Visita</button></li>';
        $body .= '<li class="nav-item" role="presentation"><button class="nav-link" id="os-tab-desc" data-bs-toggle="tab" data-bs-target="#os-pane-desc" type="button" role="tab">Descrição & Materiais</button></li>';
        $body .= '</ul>';

        $body .= '<div class="tab-content pt-3">';
        $body .= '<div class="tab-pane fade show active" id="os-pane-serv" role="tabpanel" aria-labelledby="os-tab-serv">';
        $body .= '<div class="row g-3">';

        $body .= '<div class="col-12 col-md-6"><label class="form-label">Cliente</label><select class="form-select" name="cliente_id" required><option value="">Selecione...</option>';
        foreach ($clientes as $c) {
            $sel = ((string)$c['id'] === (string)($data['cliente_id'] ?? '')) ? ' selected' : '';
            $body .= '<option value="' . (int)$c['id'] . '"' . $sel . '>' . h((string)$c['nome']) . '</option>';
        }
        $body .= '</select></div>';

        $body .= '<div class="col-12 col-md-6"><label class="form-label">Título</label><input class="form-control" name="titulo" value="' . h((string)($data['titulo'] ?? '')) . '" required></div>';

        if ($hasVisitaAgendadaCol) {
            $body .= '<div class="col-12 col-md-4"><label class="form-label">Visita técnica</label><input class="form-control" type="datetime-local" name="visita_agendada_em" value="' . h(mysql_to_dtlocal((string)($data['visita_agendada_em'] ?? ''))) . '"></div>';
        }
        if ($hasVisitaColabCol) {
            $body .= '<div class="col-12 col-md-4"><label class="form-label">Responsável pela visita</label><select class="form-select" name="visita_colaborador_id"><option value="">(opcional)</option>';
            foreach ($colabs as $co) {
                $sel = ((string)$co['id'] === (string)($data['visita_colaborador_id'] ?? '')) ? ' selected' : '';
                $body .= '<option value="' . (int)$co['id'] . '"' . $sel . '>' . h((string)$co['nome']) . '</option>';
            }
            $body .= '</select></div>';
        }

        $statusValue = (string)($data['status'] ?? ($hasOsServicos ? 'aguardando_visita' : 'aberta'));
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Status</label><select class="form-select" name="status" id="osStatus">';
        $statusOptions = $hasOsServicos
            ? ['aguardando_visita' => 'Aguardando visita', 'aberta' => 'Aberta', 'em_andamento' => 'Em andamento', 'concluida' => 'Concluída', 'cancelada' => 'Cancelada']
            : ['aberta' => 'Aberta', 'em_andamento' => 'Em andamento', 'concluida' => 'Concluída', 'cancelada' => 'Cancelada'];
        foreach ($statusOptions as $k => $label) {
            $sel = $statusValue === $k ? ' selected' : '';
            $body .= '<option value="' . h($k) . '"' . $sel . '>' . h($label) . '</option>';
        }
        $body .= '</select></div>';

        $valorDisabled = $statusValue === 'aguardando_visita' ? ' disabled' : '';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Valor (R$)</label><input class="form-control" id="osValor" name="valor" inputmode="decimal" value="' . h((string)($data['valor'] ?? '0.00')) . '"' . $valorDisabled . '></div>';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Abertura</label><input class="form-control" type="date" name="data_abertura" value="' . h((string)($data['data_abertura'] ?? date('Y-m-d'))) . '" required></div>';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Fechamento</label><input class="form-control" type="date" name="data_fechamento" value="' . h((string)($data['data_fechamento'] ?? '')) . '"></div>';

        if ($hasOsServicos) {
            $body .= '<div class="col-12">';
            $body .= '<div class="d-flex align-items-center justify-content-between gap-2 mb-2"><div class="fw-semibold">Serviços</div><button class="btn btn-sm btn-primary" type="button" id="osAddServico">Adicionar serviço</button></div>';
            $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
            $body .= '<thead class="table-light"><tr><th>Serviço</th><th>Profissional</th><th style="width:120px"></th></tr></thead>';
            $body .= '<tbody id="osServicosBody">';
            foreach ($osServicosRows as $r) {
                $sid = (string)($r['servico_id'] ?? '');
                $cid = (string)($r['colaborador_id'] ?? '');
                $body .= '<tr class="os-servico-row">';
                $body .= '<td><select class="form-select form-select-sm os-servico-select" name="os_servico_id[]"><option value="">Selecione...</option>';
                foreach ($servicos as $s) {
                    $sel = ((string)$s['id'] === $sid) ? ' selected' : '';
                    $body .= '<option value="' . (int)$s['id'] . '"' . $sel . '>' . h((string)$s['nome']) . '</option>';
                }
                $body .= '</select></td>';
                $body .= '<td><select class="form-select form-select-sm os-colab-select" name="os_servico_colaborador_id[]"><option value="">(opcional)</option>';
                foreach ($colabs as $co) {
                    $sel = ((string)$co['id'] === $cid) ? ' selected' : '';
                    $body .= '<option value="' . (int)$co['id'] . '"' . $sel . '>' . h((string)$co['nome']) . '</option>';
                }
                $body .= '</select></td>';
                $body .= '<td class="text-end"><button class="btn btn-sm btn-outline-danger os-remove-servico" type="button">Remover</button></td>';
                $body .= '</tr>';
            }
            $body .= '</tbody></table></div>';

            $body .= '<template id="tplOsServicoRow"><tr class="os-servico-row">';
            $body .= '<td><select class="form-select form-select-sm os-servico-select" name="os_servico_id[]"><option value="">Selecione...</option>';
            foreach ($servicos as $s) {
                $body .= '<option value="' . (int)$s['id'] . '">' . h((string)$s['nome']) . '</option>';
            }
            $body .= '</select></td>';
            $body .= '<td><select class="form-select form-select-sm os-colab-select" name="os_servico_colaborador_id[]"><option value="">(opcional)</option>';
            foreach ($colabs as $co) {
                $body .= '<option value="' . (int)$co['id'] . '">' . h((string)$co['nome']) . '</option>';
            }
            $body .= '</select></td>';
            $body .= '<td class="text-end"><button class="btn btn-sm btn-outline-danger os-remove-servico" type="button">Remover</button></td>';
            $body .= '</tr></template>';

            $body .= '</div>';
        } else {
            $body .= '<div class="col-12 col-md-6"><label class="form-label">Serviço</label><select class="form-select" name="servico_id"><option value="">(opcional)</option>';
            foreach ($servicos as $s) {
                $sel = ((string)$s['id'] === (string)($data['servico_id'] ?? '')) ? ' selected' : '';
                $body .= '<option value="' . (int)$s['id'] . '"' . $sel . '>' . h((string)$s['nome']) . '</option>';
            }
            $body .= '</select></div>';
            $body .= '<div class="col-12 col-md-6"><label class="form-label">Colaborador</label><select class="form-select" name="colaborador_id"><option value="">(opcional)</option>';
            foreach ($colabs as $co) {
                $sel = ((string)$co['id'] === (string)($data['colaborador_id'] ?? '')) ? ' selected' : '';
                $body .= '<option value="' . (int)$co['id'] . '"' . $sel . '>' . h((string)$co['nome']) . '</option>';
            }
            $body .= '</select></div>';
        }

        $body .= '</div>';
        $body .= '</div>';

        $body .= '<div class="tab-pane fade" id="os-pane-desc" role="tabpanel" aria-labelledby="os-tab-desc">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12"><label class="form-label">Descrição</label><textarea class="form-control" name="descricao" rows="6">' . h((string)($data['descricao'] ?? '')) . '</textarea></div>';

        if ($hasOsMateriais && $hasMateriais) {
            $body .= '<div class="col-12">';
            $body .= '<div class="d-flex align-items-center justify-content-between gap-2 mb-2"><div class="fw-semibold">Materiais</div><button class="btn btn-sm btn-primary" type="button" id="osAddMaterial">Adicionar material</button></div>';
            $body .= '<div class="table-responsive"><table class="table table-sm align-middle mb-0">';
            $body .= '<thead class="table-light"><tr><th>Material</th><th style="width:110px">Qtd</th><th style="width:90px">Un</th><th style="width:140px" class="d-none d-lg-table-cell">Custo</th><th style="width:140px">Venda</th><th class="d-none d-xl-table-cell">Descrição</th><th style="width:120px"></th></tr></thead>';
            $body .= '<tbody id="osMateriaisBody">';
            if (empty($osMateriaisRows)) {
                $osMateriaisRows[] = ['material_id' => '', 'quantidade' => '1.000', 'unidade_medida' => 'un', 'descricao' => '', 'valor_custo' => '0.00', 'valor_venda' => '0.00'];
            }
            foreach ($osMateriaisRows as $r) {
                $mid = (string)($r['material_id'] ?? '');
                $qt = (string)($r['quantidade'] ?? '1.000');
                $un = (string)($r['unidade_medida'] ?? 'un');
                $desc = (string)($r['descricao'] ?? '');
                $custo = (string)($r['valor_custo'] ?? '0.00');
                $venda = (string)($r['valor_venda'] ?? '0.00');
                $body .= '<tr class="os-material-row">';
                $body .= '<td><select class="form-select form-select-sm os-material-select" name="os_material_id[]"><option value="">Selecione...</option>';
                foreach ($materiaisList as $m) {
                    $sel = ((string)$m['id'] === $mid) ? ' selected' : '';
                    $body .= '<option value="' . (int)$m['id'] . '"' . $sel . '>' . h((string)$m['nome']) . '</option>';
                }
                $body .= '</select></td>';
                $body .= '<td><input class="form-control form-control-sm os-material-qtd" name="os_material_qtd[]" inputmode="decimal" value="' . h($qt) . '"></td>';
                $body .= '<td><input class="form-control form-control-sm os-material-un" value="' . h($un) . '" readonly></td>';
                $body .= '<td class="d-none d-lg-table-cell"><input class="form-control form-control-sm os-material-custo" name="os_material_custo[]" inputmode="decimal" value="' . h($custo) . '"></td>';
                $body .= '<td><input class="form-control form-control-sm os-material-venda" name="os_material_venda[]" inputmode="decimal" value="' . h($venda) . '"></td>';
                $body .= '<td class="d-none d-xl-table-cell"><input class="form-control form-control-sm" name="os_material_desc[]" value="' . h($desc) . '"></td>';
                $body .= '<td class="text-end"><button class="btn btn-sm btn-outline-danger os-remove-material" type="button">Remover</button></td>';
                $body .= '</tr>';
            }
            $body .= '</tbody></table></div>';
            $body .= '<div class="d-flex flex-wrap justify-content-end gap-3 mt-2 text-secondary small">';
            $body .= '<div>Custo total: <span id="osTotalCusto">0,00</span></div>';
            $body .= '<div>Venda total: <span id="osTotalVenda">0,00</span></div>';
            $body .= '</div>';

            $body .= '<template id="tplOsMaterialRow"><tr class="os-material-row">';
            $body .= '<td><select class="form-select form-select-sm os-material-select" name="os_material_id[]"><option value="">Selecione...</option>';
            foreach ($materiaisList as $m) {
                $body .= '<option value="' . (int)$m['id'] . '">' . h((string)$m['nome']) . '</option>';
            }
            $body .= '</select></td>';
            $body .= '<td><input class="form-control form-control-sm os-material-qtd" name="os_material_qtd[]" inputmode="decimal" value="1,000"></td>';
            $body .= '<td><input class="form-control form-control-sm os-material-un" value="un" readonly></td>';
            $body .= '<td class="d-none d-lg-table-cell"><input class="form-control form-control-sm os-material-custo" name="os_material_custo[]" inputmode="decimal" value="0,00"></td>';
            $body .= '<td><input class="form-control form-control-sm os-material-venda" name="os_material_venda[]" inputmode="decimal" value="0,00"></td>';
            $body .= '<td class="d-none d-xl-table-cell"><input class="form-control form-control-sm" name="os_material_desc[]" value=""></td>';
            $body .= '<td class="text-end"><button class="btn btn-sm btn-outline-danger os-remove-material" type="button">Remover</button></td>';
            $body .= '</tr></template>';

            $body .= '</div>';
        } elseif ($hasOsMateriais && !$hasMateriais) {
            $body .= '<div class="col-12"><div class="alert alert-warning mb-0">Crie primeiro os materiais no menu Materiais.</div></div>';
        }
        $body .= '</div>';
        $body .= '</div>';
        $body .= '</div>';

        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= btn_secondary('/?p=ordens', 'Cancelar');
        $body .= '</div></form></div>';

        $json = json_encode(['colabsPorServico' => $colabsPorServico, 'materiais' => $materiaisMap], JSON_UNESCAPED_UNICODE);
        $json = str_replace('</', '<\/', (string)$json);
        $body .= '<script type="application/json" id="osFormData">' . $json . '</script>';
    } else {
        $params = [];
        $sql = "SELECT o.*, c.nome AS cliente_nome
            FROM ordens_servico o
            JOIN clientes c ON c.id = o.cliente_id";
        if ($q !== '') {
            $sql .= " WHERE c.nome LIKE :q OR o.titulo LIKE :q OR o.status LIKE :q";
            $params['q'] = '%' . $q . '%';
        }
        $sql .= " ORDER BY o.id DESC LIMIT 200";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Ordens de Serviço</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
        $body .= '<div class="d-flex gap-2">' . btn_primary('/?p=ordens&a=create', 'Nova OS') . '</div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $body .= '<thead class="table-light"><tr><th>#</th><th>Título</th><th class="d-none d-md-table-cell">Cliente</th><th class="d-none d-lg-table-cell">Valor</th><th>Status</th><th style="width:240px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $body .= '<tr>';
            $body .= '<td class="text-nowrap">#' . h((string)$id) . '</td>';
            $body .= '<td><div class="fw-semibold">' . h((string)$r['titulo']) . '</div><div class="text-secondary small d-md-none">' . h((string)$r['cliente_nome']) . '</div></td>';
            $body .= '<td class="d-none d-md-table-cell">' . h((string)$r['cliente_nome']) . '</td>';
            $body .= '<td class="d-none d-lg-table-cell">R$ ' . h(money_br((float)$r['valor'])) . '</td>';
            $body .= '<td><span class="badge text-bg-light app-badge">' . h((string)$r['status']) . '</span></td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= btn_secondary('/?p=ordens&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= danger_form('/?p=ordens&a=delete&id=' . $id, 'Excluir');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="6" class="text-center text-secondary py-4">Nenhuma OS encontrada.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

if ($p === 'configuracoes') {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $ga = (string)($_GET['a'] ?? '');
        if ($ga === 'area_add' || $ga === 'area_migrate') {
            redirect('/?p=configuracoes&t=area_atuacao&err=' . urlencode('Use o formulário de Área de atuação e clique em Cadastrar.'));
        }
    }
    $tab = (string)($_GET['t'] ?? 'empresa');
    if (!in_array($tab, ['empresa', 'integracoes', 'status', 'perfis', 'medidas', 'area_atuacao'], true)) {
        $tab = 'empresa';
    }

    $body .= page_header('Configurações');
    $body .= '<ul class="nav nav-tabs mb-3">';
    $body .= '<li class="nav-item"><a class="nav-link' . ($tab === 'empresa' ? ' active' : '') . '" href="' . h(app_url('/?p=configuracoes&t=empresa')) . '">Empresa</a></li>';
    $body .= '<li class="nav-item"><a class="nav-link' . ($tab === 'integracoes' ? ' active' : '') . '" href="' . h(app_url('/?p=configuracoes&t=integracoes')) . '">Integrações</a></li>';
    $body .= '<li class="nav-item"><a class="nav-link' . ($tab === 'status' ? ' active' : '') . '" href="' . h(app_url('/?p=configuracoes&t=status')) . '">Status</a></li>';
    $body .= '<li class="nav-item"><a class="nav-link' . ($tab === 'perfis' ? ' active' : '') . '" href="' . h(app_url('/?p=configuracoes&t=perfis')) . '">Perfis</a></li>';
    $body .= '<li class="nav-item"><a class="nav-link' . ($tab === 'medidas' ? ' active' : '') . '" href="' . h(app_url('/?p=configuracoes&t=medidas')) . '">Medidas</a></li>';
    $body .= '<li class="nav-item"><a class="nav-link' . ($tab === 'area_atuacao' ? ' active' : '') . '" href="' . h(app_url('/?p=configuracoes&t=area_atuacao')) . '">Área de atuação</a></li>';
    $body .= '</ul>';

    if ($tab === 'empresa') {
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" enctype="multipart/form-data" action="' . h(app_url('/?p=configuracoes&a=save&t=empresa')) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        $body .= '<div class="row g-3">';

        $body .= '<div class="col-12 col-lg-6"><label class="form-label">Nome da empresa</label><input class="form-control" name="empresa_nome" value="' . h((string)($settings['empresa_nome'] ?? '')) . '" required></div>';
        $body .= '<div class="col-12 col-md-4 col-lg-3"><label class="form-label">Telefone</label><input class="form-control" name="empresa_telefone" value="' . h((string)($settings['empresa_telefone'] ?? '')) . '"></div>';
        $body .= '<div class="col-12 col-md-8 col-lg-3"><label class="form-label">Email</label><input class="form-control" type="email" name="empresa_email" value="' . h((string)($settings['empresa_email'] ?? '')) . '"></div>';
        $body .= '<div class="col-12"><label class="form-label">Endereço</label><input class="form-control" name="empresa_endereco" value="' . h((string)($settings['empresa_endereco'] ?? '')) . '"></div>';
        $body .= '<div class="col-12"><label class="form-label">Sobre a empresa</label><textarea class="form-control" name="empresa_sobre" rows="4">' . h((string)($settings['empresa_sobre'] ?? '')) . '</textarea></div>';

        $temaAtual = (string)($settings['tema'] ?? 'claro');
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Tema</label><select class="form-select" name="tema">';
        $body .= '<option value="claro"' . ($temaAtual === 'claro' ? ' selected' : '') . '>Claro</option>';
        $body .= '<option value="escuro"' . ($temaAtual === 'escuro' ? ' selected' : '') . '>Escuro</option>';
        $body .= '</select></div>';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Cor primária</label><input class="form-control form-control-color" type="color" name="cor_primaria" value="' . h((string)($settings['cor_primaria'] ?? '#0d6efd')) . '"></div>';
        $body .= '<div class="col-12 col-md-4"><label class="form-label">Logo (PNG/JPG/WEBP)</label><input class="form-control" type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"></div>';

        $body .= '</div>';
        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= '</div></form></div>';

        $body .= '<div class="app-card p-3 mt-3">';
        $body .= '<div class="fw-semibold mb-1">Prévia</div>';
        $body .= '<div class="text-secondary small">A logo e o tema aparecem no topo do sistema.</div>';
        $body .= '</div>';
    } elseif ($tab === 'integracoes') {
        $colsOk = table_exists($pdo, 'configuracoes')
            && column_exists($pdo, 'configuracoes', 'integracoes_api_key')
            && column_exists($pdo, 'configuracoes', 'evolution_base_url')
            && column_exists($pdo, 'configuracoes', 'evolution_instance')
            && column_exists($pdo, 'configuracoes', 'evolution_api_key')
            && column_exists($pdo, 'configuracoes', 'typebot_webhook_url');
        if (!$colsOk) {
            $body .= '<div class="app-card p-4"><div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar integrações.</div></div>';
        } else {
            $body .= '<div class="app-card p-3">';
            $body .= '<form method="post" action="' . h(app_url('/?p=configuracoes&a=integracoes_save&t=integracoes')) . '">';
            $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
            $body .= '<div class="row g-3">';

            $body .= '<div class="col-12"><div class="fw-semibold mb-1">Chave da API</div><div class="text-secondary small">Protege os endpoints da integração. Use o header <strong>X-Api-Key</strong> ou o parâmetro <strong>token</strong>.</div></div>';
            $body .= '<div class="col-12 col-lg-6"><label class="form-label">API Key</label><input class="form-control" name="integracoes_api_key" value="' . h((string)($settings['integracoes_api_key'] ?? '')) . '" placeholder="Ex: uma-chave-segura"></div>';

            $body .= '<div class="col-12"><hr class="my-2"></div>';
            $body .= '<div class="col-12"><div class="fw-semibold mb-1">Evolution (WhatsApp)</div><div class="text-secondary small">Usado para enviar resposta automática ao cliente.</div></div>';
            $body .= '<div class="col-12 col-lg-6"><label class="form-label">Base URL</label><input class="form-control" type="url" name="evolution_base_url" value="' . h((string)($settings['evolution_base_url'] ?? '')) . '" placeholder="https://seu-evolution.com"></div>';
            $body .= '<div class="col-12 col-md-6 col-lg-3"><label class="form-label">Instância</label><input class="form-control" name="evolution_instance" value="' . h((string)($settings['evolution_instance'] ?? '')) . '" placeholder="nome-da-instancia"></div>';
            $body .= '<div class="col-12 col-md-6 col-lg-3"><label class="form-label">API Key</label><input class="form-control" type="password" name="evolution_api_key" value="' . h((string)($settings['evolution_api_key'] ?? '')) . '" placeholder="apikey do Evolution"></div>';

            $body .= '<div class="col-12"><hr class="my-2"></div>';
            $body .= '<div class="col-12"><div class="fw-semibold mb-1">Typebot</div><div class="text-secondary small">Webhook que recebe <strong>from</strong> e <strong>text</strong> e pode retornar <strong>reply</strong> e/ou <strong>agendamento</strong>.</div></div>';
            $body .= '<div class="col-12"><label class="form-label">Webhook URL</label><input class="form-control" type="url" name="typebot_webhook_url" value="' . h((string)($settings['typebot_webhook_url'] ?? '')) . '" placeholder="https://..."></div>';

            $body .= '<div class="col-12"><div class="text-secondary small">Webhook do Evolution: <strong>' . h(app_url('/?p=api&a=evolution_webhook')) . '</strong></div></div>';
            $body .= '</div>';
            $body .= '<div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Salvar</button></div>';
            $body .= '</form></div>';
        }
    } elseif ($tab === 'status') {
        if (!table_exists($pdo, 'status_agendamento')) {
            $body .= '<div class="app-card p-4"><div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar status personalizáveis.</div></div>';
        } else {
            $sid = safe_int($_GET['sid'] ?? null);
            $edit = ['codigo' => '', 'nome' => '', 'ativo' => 1];
            if ($sid) {
                $stmt = $pdo->prepare('SELECT * FROM status_agendamento WHERE id = :id');
                $stmt->execute(['id' => $sid]);
                $edit = $stmt->fetch() ?: $edit;
            }

            $rows = $pdo->query('SELECT * FROM status_agendamento ORDER BY id ASC')->fetchAll();
            $body .= '<div class="row g-3">';
            $body .= '<div class="col-12 col-lg-5">';
            $body .= '<div class="app-card p-3">';
            $body .= '<div class="fw-semibold mb-2">' . h($sid ? 'Editar status' : 'Novo status') . '</div>';
            $body .= '<form method="post" action="' . h(app_url('/?p=configuracoes&a=status_save&t=status' . ($sid ? '&id=' . (int)$sid : ''))) . '">';
            $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
            $body .= '<div class="row g-3">';
            $body .= '<div class="col-12"><label class="form-label">Código</label><input class="form-control" name="codigo" value="' . h((string)($edit['codigo'] ?? '')) . '" required></div>';
            $body .= '<div class="col-12"><label class="form-label">Nome</label><input class="form-control" name="nome" value="' . h((string)($edit['nome'] ?? '')) . '" required></div>';
            $checked = ((int)($edit['ativo'] ?? 1)) === 1 ? ' checked' : '';
            $body .= '<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="ativo" id="stAtivo"' . $checked . '><label class="form-check-label" for="stAtivo">Ativo</label></div></div>';
            $body .= '</div>';
            $body .= '<div class="d-flex gap-2 mt-3">';
            $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
            $body .= btn_secondary('/?p=configuracoes&t=status', 'Limpar');
            $body .= '</div></form></div></div>';

            $body .= '<div class="col-12 col-lg-7">';
            $body .= '<div class="app-card p-0 overflow-hidden">';
            $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
            $body .= '<thead class="table-light"><tr><th>Código</th><th>Nome</th><th>Ativo</th><th style="width:220px"></th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $id = (int)$r['id'];
                $body .= '<tr>';
                $body .= '<td class="fw-semibold">' . h((string)$r['codigo']) . '</td>';
                $body .= '<td>' . h((string)$r['nome']) . '</td>';
                $body .= '<td>' . (((int)($r['ativo'] ?? 0)) === 1 ? '<span class="badge text-bg-success">Sim</span>' : '<span class="badge text-bg-secondary">Não</span>') . '</td>';
                $body .= '<td class="text-end text-nowrap">';
                $body .= btn_secondary('/?p=configuracoes&t=status&sid=' . $id, 'Editar') . ' ';
                $body .= danger_form('/?p=configuracoes&a=status_delete&t=status&id=' . $id, 'Excluir');
                $body .= '</td></tr>';
            }
            if (empty($rows)) {
                $body .= '<tr><td colspan="4" class="text-center text-secondary py-4">Nenhum status cadastrado.</td></tr>';
            }
            $body .= '</tbody></table></div></div>';
            $body .= '</div></div>';
        }
    } elseif ($tab === 'perfis') {
        if (!table_exists($pdo, 'perfis') || !table_exists($pdo, 'perfil_permissoes')) {
            $body .= '<div class="app-card p-4"><div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar perfis e permissões.</div></div>';
        } else {
            $pid = safe_int($_GET['pid'] ?? null);
            $edit = ['codigo' => '', 'nome' => '', 'ativo' => 1];
            if ($pid) {
                $stmt = $pdo->prepare('SELECT * FROM perfis WHERE id = :id');
                $stmt->execute(['id' => $pid]);
                $edit = $stmt->fetch() ?: $edit;
            }

            $rows = $pdo->query('SELECT * FROM perfis ORDER BY id ASC')->fetchAll();
            $pages = [
                'dashboard' => 'Dashboard',
                'painel_colaborador' => 'Meu Painel',
                'ordens' => 'Ordens de Serviço',
                'agendamentos' => 'Agendamentos',
                'visitas' => 'Visitas',
                'clientes' => 'Clientes',
                'colaboradores' => 'Colaboradores',
                'servicos' => 'Serviços',
                'materiais' => 'Materiais',
                'medidas' => 'Medidas',
                'usuarios' => 'Usuários',
                'configuracoes' => 'Configurações',
            ];

            $perms = [];
            if ($pid) {
                $stmt = $pdo->prepare('SELECT pagina FROM perfil_permissoes WHERE perfil_id = :p');
                $stmt->execute(['p' => $pid]);
                $perms = array_map(static fn ($r) => (string)$r['pagina'], $stmt->fetchAll());
            }

            $body .= '<div class="row g-3">';
            $body .= '<div class="col-12 col-lg-5">';
            $body .= '<div class="app-card p-3">';
            $body .= '<div class="fw-semibold mb-2">' . h($pid ? 'Editar perfil' : 'Novo perfil') . '</div>';
            $body .= '<form method="post" action="' . h(app_url('/?p=configuracoes&a=perfil_save&t=perfis' . ($pid ? '&id=' . (int)$pid : ''))) . '">';
            $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
            $body .= '<div class="row g-3">';
            $body .= '<div class="col-12"><label class="form-label">Código</label><input class="form-control" name="codigo" value="' . h((string)($edit['codigo'] ?? '')) . '" required></div>';
            $body .= '<div class="col-12"><label class="form-label">Nome</label><input class="form-control" name="nome" value="' . h((string)($edit['nome'] ?? '')) . '" required></div>';
            $checked = ((int)($edit['ativo'] ?? 1)) === 1 ? ' checked' : '';
            $body .= '<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="ativo" id="pfAtivo"' . $checked . '><label class="form-check-label" for="pfAtivo">Ativo</label></div></div>';
            $body .= '</div>';
            $body .= '<div class="d-flex gap-2 mt-3">';
            $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
            $body .= btn_secondary('/?p=configuracoes&t=perfis', 'Limpar');
            $body .= '</div></form></div>';

            if ($pid) {
                $body .= '<div class="app-card p-3 mt-3">';
                $body .= '<div class="fw-semibold mb-2">Permissões</div>';
                $body .= '<form method="post" action="' . h(app_url('/?p=configuracoes&a=perfil_perms_save&t=perfis&pid=' . (int)$pid)) . '">';
                $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
                $body .= '<input type="hidden" name="perfil_id" value="' . (int)$pid . '">';
                $body .= '<div class="row g-2">';
                foreach ($pages as $k => $label) {
                    $ck = in_array($k, $perms, true) ? ' checked' : '';
                    $idCk = 'perm_' . $k;
                    $body .= '<div class="col-12 col-md-6"><div class="form-check">';
                    $body .= '<input class="form-check-input" type="checkbox" name="paginas[]" value="' . h($k) . '" id="' . h($idCk) . '"' . $ck . '>';
                    $body .= '<label class="form-check-label" for="' . h($idCk) . '">' . h($label) . '</label>';
                    $body .= '</div></div>';
                }
                $body .= '</div>';
                $body .= '<div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Salvar permissões</button></div>';
                $body .= '</form></div>';
            }

            $body .= '</div>';

            $body .= '<div class="col-12 col-lg-7">';
            $body .= '<div class="app-card p-0 overflow-hidden">';
            $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
            $body .= '<thead class="table-light"><tr><th>Código</th><th>Nome</th><th>Ativo</th><th style="width:220px"></th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $id = (int)$r['id'];
                $body .= '<tr>';
                $body .= '<td class="fw-semibold">' . h((string)$r['codigo']) . '</td>';
                $body .= '<td>' . h((string)$r['nome']) . '</td>';
                $body .= '<td>' . (((int)($r['ativo'] ?? 0)) === 1 ? '<span class="badge text-bg-success">Sim</span>' : '<span class="badge text-bg-secondary">Não</span>') . '</td>';
                $body .= '<td class="text-end text-nowrap">';
                $body .= btn_secondary('/?p=configuracoes&t=perfis&pid=' . $id, 'Editar') . ' ';
                $body .= danger_form('/?p=configuracoes&a=perfil_delete&t=perfis&id=' . $id, 'Excluir');
                $body .= '</td></tr>';
            }
            if (empty($rows)) {
                $body .= '<tr><td colspan="4" class="text-center text-secondary py-4">Nenhum perfil cadastrado.</td></tr>';
            }
            $body .= '</tbody></table></div></div>';
            $body .= '</div></div>';
        }
    } elseif ($tab === 'area_atuacao') {
        if (!table_exists($pdo, 'area_atuacao_cidades')) {
            $body .= '<div class="app-card p-4"><div class="text-secondary">Atualize o banco com o <strong>database/schema.sql</strong> para habilitar a área de atuação.</div></div>';
        } else {
            $dbg = consume_area_debug();
            if (is_array($dbg)) {
                $t = (string)($dbg['type'] ?? 'info');
                $m = (string)($dbg['message'] ?? '');
                $bs = 'info';
                if ($t === 'success') {
                    $bs = 'success';
                } elseif ($t === 'warning') {
                    $bs = 'warning';
                } elseif ($t === 'danger') {
                    $bs = 'danger';
                }
                $body .= '<div class="alert alert-' . h($bs) . ' alert-dismissible fade show" role="alert">';
                $body .= h($m);
                $body .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>';
                $body .= '</div>';
            }
            $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
            $isAdmin = is_array($user) && user_is_admin($pdo, $user);
            $hasCepCol = column_exists($pdo, 'area_atuacao_cidades', 'cep');
            $hasPrefixCol = column_exists($pdo, 'area_atuacao_cidades', 'cep_prefix');
            $hasIdxOld = index_exists($pdo, 'area_atuacao_cidades', 'uq_area_atuacao_cidade_uf');
            $hasIdxNew = index_exists($pdo, 'area_atuacao_cidades', 'uq_area_atuacao_cidade_uf_cep_prefix');
            $countRows = (int)$pdo->query('SELECT COUNT(*) FROM area_atuacao_cidades')->fetchColumn();
            $body .= '<div class="app-card p-3 mb-3">';
            $body .= '<div class="fw-semibold mb-1">Diagnóstico</div>';
            $body .= '<div class="text-secondary small">Banco: ' . h($dbName) . ' | Perfil: ' . h((string)($user['role'] ?? '')) . ' | Registros: ' . h((string)$countRows) . '</div>';
            $body .= '<div class="text-secondary small">Colunas: cep=' . h($hasCepCol ? 'sim' : 'não') . ' | cep_prefix=' . h($hasPrefixCol ? 'sim' : 'não') . '</div>';
            $body .= '<div class="text-secondary small">Índices: antigo=' . h($hasIdxOld ? 'sim' : 'não') . ' | novo=' . h($hasIdxNew ? 'sim' : 'não') . '</div>';
            if (!$isAdmin) {
                $body .= '<div class="alert alert-warning mt-2 mb-0">Somente administrador consegue cadastrar a área de atuação.</div>';
            }
            $body .= '</div>';
            $cols = 'id, cidade, uf, ativo';
            if ($hasCepCol) {
                $cols .= ', cep';
            }
            if ($hasPrefixCol) {
                $cols .= ', cep_prefix';
            }
            $rows = $pdo->query('SELECT ' . $cols . ' FROM area_atuacao_cidades ORDER BY cidade ASC, uf ASC')->fetchAll();

            $cidadesPorUf = [];
            $cepsPorUfCidade = [];
            $seen = [];
            if (table_exists($pdo, 'clientes') && column_exists($pdo, 'clientes', 'uf') && column_exists($pdo, 'clientes', 'cidade')) {
                $list = $pdo->query("SELECT DISTINCT uf, cidade FROM clientes WHERE uf IS NOT NULL AND uf <> '' AND cidade IS NOT NULL AND cidade <> '' ORDER BY uf ASC, cidade ASC")->fetchAll();
                foreach ($list as $it) {
                    $uf = strtoupper(trim((string)($it['uf'] ?? '')));
                    $cidade = trim((string)($it['cidade'] ?? ''));
                    if ($uf === '' || $cidade === '') {
                        continue;
                    }
                    $k = $uf . '|' . mb_strtolower($cidade);
                    if (isset($seen[$k])) {
                        continue;
                    }
                    $seen[$k] = true;
                    $cidadesPorUf[$uf][] = $cidade;
                }
            }
            $list = $pdo->query("SELECT DISTINCT uf, cidade FROM area_atuacao_cidades WHERE uf <> '' AND cidade <> '' ORDER BY uf ASC, cidade ASC")->fetchAll();
            foreach ($list as $it) {
                $uf = strtoupper(trim((string)($it['uf'] ?? '')));
                $cidade = trim((string)($it['cidade'] ?? ''));
                if ($uf === '' || $cidade === '') {
                    continue;
                }
                $k = $uf . '|' . mb_strtolower($cidade);
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                $cidadesPorUf[$uf][] = $cidade;
            }
            foreach ($cidadesPorUf as $ufKey => $cities) {
                sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
                $cidadesPorUf[$ufKey] = $cities;
            }
            if ($hasCepCol) {
                foreach ($rows as $r) {
                    $uf = strtoupper(trim((string)($r['uf'] ?? '')));
                    $cidade = trim((string)($r['cidade'] ?? ''));
                    $cep = digits_only((string)($r['cep'] ?? ''));
                    if ($uf === '' || $cidade === '' || strlen($cep) !== 8) {
                        continue;
                    }
                    $cityKey = mb_strtolower($cidade);
                    $cepsPorUfCidade[$uf][$cityKey][] = $cep;
                }
                foreach ($cepsPorUfCidade as $ufKey => $cities) {
                    foreach ($cities as $cityKey => $ceps) {
                        $ceps = array_values(array_unique($ceps));
                        sort($ceps, SORT_NATURAL);
                        $cepsPorUfCidade[$ufKey][$cityKey] = $ceps;
                    }
                }
            }
            $prefixesPorUfCidade = [];
            if ($hasPrefixCol) {
                foreach ($rows as $r) {
                    $uf = strtoupper(trim((string)($r['uf'] ?? '')));
                    $cidade = trim((string)($r['cidade'] ?? ''));
                    if ($uf === '' || $cidade === '') {
                        continue;
                    }
                    $cityKey = mb_strtolower($cidade);
                    $p = digits_only((string)($r['cep_prefix'] ?? ''));
                    if (strlen($p) === 5) {
                        $prefixesPorUfCidade[$uf][$cityKey][] = $p;
                    }
                    $cep = digits_only((string)($r['cep'] ?? ''));
                    if (strlen($cep) === 8) {
                        $prefixesPorUfCidade[$uf][$cityKey][] = substr($cep, 0, 5);
                    }
                }
                foreach ($prefixesPorUfCidade as $ufKey => $cities) {
                    foreach ($cities as $cityKey => $ps) {
                        $ps = array_values(array_unique($ps));
                        sort($ps, SORT_NATURAL);
                        $prefixesPorUfCidade[$ufKey][$cityKey] = $ps;
                    }
                }
            }

            $ufs = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];
            $body .= '<div class="row g-3">';
            $body .= '<div class="col-12 col-lg-5">';
            $body .= '<div class="app-card p-3">';
            $body .= '<div class="fw-semibold mb-2">Nova área</div>';
            if (!$hasCepCol) {
                $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
                $body .= '<div class="alert alert-warning mb-3">';
                $body .= '<div class="fw-semibold mb-1">Banco ainda não foi atualizado</div>';
                $body .= '<div class="text-secondary small">A tabela <strong>area_atuacao_cidades</strong> já existe, mas sem a coluna <strong>cep</strong>. Importar o schema não altera tabelas existentes.</div>';
                $body .= '<div class="text-secondary small mt-1">Banco atual: <strong>' . h($dbName) . '</strong></div>';
                $body .= '<div class="app-code mt-2">ALTER TABLE area_atuacao_cidades ADD COLUMN cep CHAR(8) NOT NULL DEFAULT &#039;&#039; AFTER uf;<br>ALTER TABLE area_atuacao_cidades ADD COLUMN cep_prefix CHAR(5) NOT NULL DEFAULT &#039;&#039; AFTER cep;<br>ALTER TABLE area_atuacao_cidades DROP INDEX uq_area_atuacao_cidade_uf_cep;<br>ALTER TABLE area_atuacao_cidades ADD UNIQUE KEY uq_area_atuacao_cidade_uf_cep_prefix (cidade, uf, cep, cep_prefix);<br>CREATE INDEX idx_area_atuacao_cep ON area_atuacao_cidades (cep);<br>CREATE INDEX idx_area_atuacao_cep_prefix ON area_atuacao_cidades (cep_prefix);</div>';
                $body .= '<form method="post" action="' . h(app_url('/?p=configuracoes&a=area_migrate&t=area_atuacao')) . '" class="mt-3">';
                $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
                $body .= '<button class="btn btn-primary" type="submit">Tentar corrigir agora</button>';
                $body .= '</form>';
                $body .= '</div>';
            } elseif (index_exists($pdo, 'area_atuacao_cidades', 'uq_area_atuacao_cidade_uf')) {
                $body .= '<div class="alert alert-warning mb-3">';
                $body .= '<div class="fw-semibold mb-1">Banco desatualizado (índice antigo)</div>';
                $body .= '<div class="text-secondary small">Existe o índice <strong>uq_area_atuacao_cidade_uf</strong>. Ele impede salvar mais de um CEP por cidade/UF.</div>';
                $body .= '<div class="app-code mt-2">ALTER TABLE area_atuacao_cidades DROP INDEX uq_area_atuacao_cidade_uf;</div>';
                $body .= '<form method="post" action="' . h(app_url('/?p=configuracoes&a=area_migrate&t=area_atuacao')) . '" class="mt-3">';
                $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
                $body .= '<button class="btn btn-primary" type="submit">Tentar corrigir agora</button>';
                $body .= '</form>';
                $body .= '</div>';
            }
            $body .= '<form method="post" action="' . h(app_url('/?p=configuracoes&a=area_add&t=area_atuacao')) . '">';
            $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
            $body .= '<div class="row g-3">';
            $body .= '<div class="col-12 col-md-4"><label class="form-label" for="aaUf">UF</label><select class="form-select" name="uf" id="aaUf" required><option value="">Selecione...</option>';
            foreach ($ufs as $ufItem) {
                $body .= '<option value="' . h($ufItem) . '">' . h($ufItem) . '</option>';
            }
            $body .= '</select></div>';
            $body .= '<div class="col-12 col-md-8"><label class="form-label" for="aaCidade">Cidade</label><input class="form-control" name="cidade" id="aaCidade" list="aaCidadeList" placeholder="Digite a cidade" required><datalist id="aaCidadeList"></datalist></div>';
            $body .= '<div class="col-12 col-md-6"><label class="form-label" for="aaCep">CEP</label><input class="form-control" name="cep" id="aaCep" list="aaCepList" inputmode="numeric" placeholder="Ex: 56500 ou 56500-000"><datalist id="aaCepList"></datalist></div>';
            $body .= '<div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="ativo" id="aaAtivo" checked><label class="form-check-label" for="aaAtivo">Ativo</label></div></div>';
            $body .= '</div>';
            $body .= '<div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Cadastrar</button></div>';
            $body .= '</form></div></div>';

            $body .= '<div class="col-12 col-lg-7">';
            $body .= '<div class="app-card p-0 overflow-hidden">';
            $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
            $body .= '<thead class="table-light"><tr><th>Cidade</th><th>UF</th><th>CEP</th><th>Ativo</th><th style="width:220px"></th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $id = (int)$r['id'];
                $uf = (string)($r['uf'] ?? '');
                $cep = $hasCepCol ? (string)($r['cep'] ?? '') : '';
                $prefix = $hasPrefixCol ? (string)($r['cep_prefix'] ?? '') : '';
                $cepTxt = '-';
                if ($cep !== '' && strlen($cep) === 8) {
                    $cepTxt = substr($cep, 0, 5) . '-' . substr($cep, 5, 3);
                } elseif ($prefix !== '' && strlen($prefix) === 5) {
                    $cepTxt = $prefix . '-***';
                }
                $body .= '<tr>';
                $body .= '<td class="fw-semibold">' . h((string)$r['cidade']) . '</td>';
                $body .= '<td>' . h($uf === '' ? '-' : $uf) . '</td>';
                $body .= '<td>' . h($cepTxt) . '</td>';
                $body .= '<td>' . (((int)($r['ativo'] ?? 0)) === 1 ? '<span class="badge text-bg-success">Sim</span>' : '<span class="badge text-bg-secondary">Não</span>') . '</td>';
                $body .= '<td class="text-end text-nowrap">';
                $body .= danger_form('/?p=configuracoes&a=area_delete&t=area_atuacao&id=' . $id, 'Excluir');
                $body .= '</td></tr>';
            }
            if (empty($rows)) {
                $body .= '<tr><td colspan="5" class="text-center text-secondary py-4">Nenhuma área cadastrada.</td></tr>';
            }
            $body .= '</tbody></table></div></div>';
            $body .= '</div></div>';

            $json = json_encode(['cidadesPorUf' => $cidadesPorUf, 'cepsPorUfCidade' => $cepsPorUfCidade, 'prefixesPorUfCidade' => $prefixesPorUfCidade], JSON_UNESCAPED_UNICODE);
            $json = str_replace('</', '<\/', (string)$json);
            $body .= '<script type="application/json" id="areaAtuacaoData">' . $json . '</script>';
        }
    } else {
        $count = table_exists($pdo, 'medidas') ? (int)$pdo->query('SELECT COUNT(*) FROM medidas')->fetchColumn() : 0;
        $body .= '<div class="app-card p-4">';
        $body .= '<div class="fw-semibold mb-1">Unidades de medida</div>';
        $body .= '<div class="text-secondary small mb-3">' . h((string)$count) . ' medida(s) cadastrada(s).</div>';
        $body .= btn_primary('/?p=medidas', 'Gerenciar medidas');
        $body .= '</div>';
    }
}

if ($p === 'usuarios') {
    $hasPerfilIdCol = column_exists($pdo, 'usuarios', 'perfil_id') && table_exists($pdo, 'perfis');
    $hasColaboradorIdCol = column_exists($pdo, 'usuarios', 'colaborador_id');
    $perfis = [];
    if ($hasPerfilIdCol) {
        $perfis = $pdo->query('SELECT id, nome, codigo FROM perfis WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
    }

    if ($a === 'create' || $a === 'edit') {
        $id = safe_int($_GET['id'] ?? null);
        $data = ['nome' => '', 'email' => '', 'role' => 'atendente', 'ativo' => 1, 'perfil_id' => null, 'colaborador_id' => null];
        if ($id) {
            $cols = 'id, nome, email, role, ativo';
            if ($hasPerfilIdCol) {
                $cols .= ', perfil_id';
            }
            if ($hasColaboradorIdCol) {
                $cols .= ', colaborador_id';
            }
            $stmt = $pdo->prepare('SELECT ' . $cols . ' FROM usuarios WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $data = $stmt->fetch() ?: $data;
        }

        $body .= page_header($id ? 'Editar usuário' : 'Novo usuário', 'Controle de acesso');
        $body .= '<div class="app-card p-3">';
        $body .= '<form method="post" action="' . h(app_url('/?p=usuarios&a=save' . ($id ? '&id=' . (int)$id : ''))) . '">';
        $body .= '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        $body .= '<div class="row g-3">';
        $body .= '<div class="col-12 col-md-5"><label class="form-label">Nome</label><input class="form-control" name="nome" value="' . h((string)($data['nome'] ?? '')) . '" required></div>';
        $body .= '<div class="col-12 col-md-5"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="' . h((string)($data['email'] ?? '')) . '" required></div>';
        if ($hasPerfilIdCol) {
            $perfilValue = (string)($data['perfil_id'] ?? '');
            $body .= '<div class="col-12 col-md-2"><label class="form-label">Perfil</label><select class="form-select" name="perfil_id" required>';
            foreach ($perfis as $pRow) {
                $pid = (int)$pRow['id'];
                $label = (string)($pRow['nome'] ?? '');
                $codigo = (string)($pRow['codigo'] ?? '');
                $sel = (string)$pid === $perfilValue ? ' selected' : '';
                $txt = $codigo !== '' ? ($label . ' (' . $codigo . ')') : $label;
                $body .= '<option value="' . $pid . '"' . $sel . '>' . h($txt) . '</option>';
            }
            $body .= '</select></div>';
        } else {
            $roleValue = (string)($data['role'] ?? 'atendente');
            $body .= '<div class="col-12 col-md-2"><label class="form-label">Perfil</label><select class="form-select" name="role">';
            $body .= '<option value="atendente"' . ($roleValue === 'atendente' ? ' selected' : '') . '>Atendente</option>';
            $body .= '<option value="admin"' . ($roleValue === 'admin' ? ' selected' : '') . '>Admin</option>';
            $body .= '</select></div>';
        }
        $checked = ((int)($data['ativo'] ?? 1)) === 1 ? ' checked' : '';
        $body .= '<div class="col-12"><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="ativo" id="ativoUser"' . $checked . '><label class="form-check-label" for="ativoUser">Ativo</label></div></div>';
        $body .= '<div class="col-12 col-md-6"><label class="form-label">Senha' . ($id ? ' (deixe em branco para não alterar)' : '') . '</label><input class="form-control" type="password" name="senha"' . ($id ? '' : ' required') . '></div>';
        $body .= '<div class="col-12 col-md-6"><label class="form-label">Confirmar senha</label><input class="form-control" type="password" name="senha2"' . ($id ? '' : ' required') . '></div>';
        $body .= '</div>';
        $body .= '<div class="d-flex gap-2 mt-3">';
        $body .= '<button class="btn btn-primary" type="submit">Salvar</button>';
        $body .= btn_secondary('/?p=usuarios', 'Cancelar');
        $body .= '</div></form></div>';
    } else {
        $params = [];
        $sql = 'SELECT u.id, u.nome, u.email, u.role, u.ativo, u.last_login_at, u.created_at';
        if ($hasPerfilIdCol) {
            $sql .= ', p.nome AS perfil_nome, p.codigo AS perfil_codigo';
        }
        if ($hasColaboradorIdCol) {
            $sql .= ', co.nome AS colaborador_nome';
        }
        $sql .= ' FROM usuarios u';
        if ($hasPerfilIdCol) {
            $sql .= ' LEFT JOIN perfis p ON p.id = u.perfil_id';
        }
        if ($hasColaboradorIdCol) {
            $sql .= ' LEFT JOIN colaboradores co ON co.id = u.colaborador_id';
        }
        if ($q !== '') {
            $sql .= ' WHERE u.nome LIKE :q OR u.email LIKE :q OR u.role LIKE :q';
            $params['q'] = '%' . $q . '%';
        }
        $sql .= ' ORDER BY u.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $body .= '<div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">';
        $body .= '<div><h1 class="h4 mb-0">Usuários</h1><div class="text-secondary small">' . h((string)count($rows)) . ' registro(s)</div></div>';
        $body .= '<div class="d-flex gap-2">' . btn_primary('/?p=usuarios&a=create', 'Novo usuário') . '</div>';
        $body .= '</div>';

        $body .= '<div class="app-card p-0 overflow-hidden">';
        $body .= '<div class="table-responsive"><table class="table table-hover align-middle mb-0">';
        $body .= '<thead class="table-light"><tr><th>Nome</th><th class="d-none d-md-table-cell">Email</th><th class="d-none d-lg-table-cell">Perfil</th><th class="d-none d-lg-table-cell">Ativo</th><th class="d-none d-xl-table-cell">Último login</th><th style="width:240px"></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $body .= '<tr>';
            $body .= '<td><div class="fw-semibold">' . h((string)$r['nome']) . '</div><div class="text-secondary small d-md-none">' . h((string)$r['email']) . '</div></td>';
            $body .= '<td class="d-none d-md-table-cell">' . h((string)$r['email']) . '</td>';
            $perfilLabel = (string)$r['role'];
            if ($hasPerfilIdCol && !empty($r['perfil_nome'])) {
                $perfilLabel = (string)$r['perfil_nome'];
            }
            $body .= '<td class="d-none d-lg-table-cell"><span class="badge text-bg-light app-badge">' . h($perfilLabel) . '</span></td>';
            $body .= '<td class="d-none d-lg-table-cell">' . (((int)($r['ativo'] ?? 0)) === 1 ? '<span class="badge text-bg-success">Sim</span>' : '<span class="badge text-bg-secondary">Não</span>') . '</td>';
            $last = (string)($r['last_login_at'] ?? '');
            $body .= '<td class="d-none d-xl-table-cell text-nowrap">' . h($last !== '' ? date('d/m/Y H:i', strtotime($last)) : '-') . '</td>';
            $body .= '<td class="text-end text-nowrap">';
            $body .= btn_secondary('/?p=usuarios&a=edit&id=' . $id, 'Editar') . ' ';
            $body .= danger_form('/?p=usuarios&a=delete&id=' . $id, 'Excluir');
            $body .= '</td></tr>';
        }
        if (empty($rows)) {
            $body .= '<tr><td colspan="6" class="text-center text-secondary py-4">Nenhum usuário encontrado.</td></tr>';
        }
        $body .= '</tbody></table></div></div>';
    }
}

layout($settings, ucfirst($p), $body);
