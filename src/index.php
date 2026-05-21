<?php
session_start();
require_once __DIR__ . '/classes/User.php';
require_once __DIR__ . '/classes/Article.php';

$userClass    = new User();
$articleClass = new Article();

// ── Remember-me: restaurare sesiune din cookie ──
if (!isset($_SESSION['user']) && isset($_COOKIE['remember_token'])) {
    $found = $userClass->findByToken($_COOKIE['remember_token']);
    if ($found) $_SESSION['user'] = $found;
}

// ── Cookie vizite ──
$visits = isset($_COOKIE['visit_count']) ? (int)$_COOKIE['visit_count'] + 1 : 1;
setcookie('visit_count', $visits, time() + 86400 * 30, '/');

// ── CAPTCHA matematic ──
function generateCaptcha(): void {
    $a = rand(1, 15);
    $b = rand(1, 15);
    $_SESSION['captcha_answer']   = $a + $b;
    $_SESSION['captcha_question'] = "$a + $b";
}
if (!isset($_SESSION['captcha_question'])) generateCaptcha();

// ── Routing ──
$page     = $_GET['page'] ?? 'home';
$loggedIn = isset($_SESSION['user']);
$me       = $loggedIn ? $_SESSION['user'] : null;
$errors   = [];
$success  = '';

// Zone securizate
$securePages = ['dashboard', 'articles', 'add_article', 'edit_article', 'profile'];
if (in_array($page, $securePages) && !$loggedIn) {
    header('Location: index.php?page=login');
    exit;
}

// ════════════════════════════════════════
// POST handlers
// ════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // LOGIN
    if ($action === 'login') {
        $uname    = trim($_POST['username'] ?? '');
        $pass     = $_POST['password'] ?? '';
        $captcha  = (int)($_POST['captcha'] ?? -1);
        $remember = !empty($_POST['remember']);

        if (empty($uname) || empty($pass)) {
            $errors[] = 'Completați toate câmpurile.';
        } elseif ($captcha !== (int)$_SESSION['captcha_answer']) {
            $errors[] = 'Răspuns CAPTCHA greșit.';
            generateCaptcha();
        } else {
            $found = $userClass->login($uname, $pass);
            if ($found) {
                $_SESSION['user'] = $found;
                if ($remember) {
                    $token = bin2hex(random_bytes(32));
                    $userClass->setRememberToken($found['id'], $token);
                    setcookie('remember_token', $token, time() + 86400 * 30, '/', '', false, true);
                }
                header('Location: index.php?page=dashboard');
                exit;
            } else {
                $errors[] = 'Credențiale incorecte.';
                generateCaptcha();
            }
        }
    }

    // REGISTER
    if ($action === 'register') {
        $uname   = trim($_POST['username'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $pass    = $_POST['password'] ?? '';
        $pass2   = $_POST['password2'] ?? '';
        $captcha = (int)($_POST['captcha'] ?? -1);

        if (empty($uname) || empty($email) || empty($pass)) {
            $errors[] = 'Completați toate câmpurile.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email invalid.';
        } elseif (strlen($pass) < 6) {
            $errors[] = 'Parola trebuie să aibă minim 6 caractere.';
        } elseif ($pass !== $pass2) {
            $errors[] = 'Parolele nu coincid.';
        } elseif ($captcha !== (int)$_SESSION['captcha_answer']) {
            $errors[] = 'Răspuns CAPTCHA greșit.';
            generateCaptcha();
        } else {
            $result = $userClass->register($uname, $email, $pass);
            if ($result) {
                $success = 'Cont creat cu succes! Te poți autentifica.';
                generateCaptcha();
            } else {
                $errors[] = 'Username sau email deja folosit.';
                generateCaptcha();
            }
        }
    }

    // LOGOUT
    if ($action === 'logout') {
        if ($me) $userClass->clearToken($me['id']);
        session_destroy();
        setcookie('remember_token', '', time() - 3600, '/');
        header('Location: index.php');
        exit;
    }

    // SAVE ARTICLE
    if ($action === 'save_article' && $loggedIn) {
        $title    = trim($_POST['title'] ?? '');
        $content  = trim($_POST['content'] ?? '');
        $imageUrl = trim($_POST['image_url'] ?? '');
        $editId   = (int)($_POST['edit_id'] ?? 0);

        if (empty($title))   $errors[] = 'Titlul este obligatoriu.';
        if (empty($content)) $errors[] = 'Conținutul este obligatoriu.';

        $imagePath = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $mime    = mime_content_type($_FILES['image']['tmp_name']);
            if (!in_array($mime, $allowed)) {
                $errors[] = 'Tip imagine invalid. Acceptat: JPG, PNG, GIF, WEBP.';
            } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                $errors[] = 'Imaginea depășește 5MB.';
            } else {
                $ext       = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $imagePath = uniqid('img_') . '.' . $ext;
                if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0777, true);
                move_uploaded_file($_FILES['image']['tmp_name'], __DIR__ . '/uploads/' . $imagePath);
            }
        }

        if (empty($errors)) {
            if ($editId) {
                $articleClass->update($editId, $title, $content, $imagePath, $imageUrl ?: null);
                header('Location: index.php?page=articles&msg=updated');
            } else {
                $articleClass->create($me['id'], $title, $content, $imagePath, $imageUrl ?: null);
                header('Location: index.php?page=articles&msg=created');
            }
            exit;
        }
    }

    // DELETE ARTICLE
    if ($action === 'delete_article' && $loggedIn) {
        $delId = (int)($_POST['article_id'] ?? 0);
        $art   = $articleClass->findById($delId);
        if ($art && ($art['user_id'] == $me['id'] || $me['is_admin'])) {
            if ($art['image_path'] && file_exists(__DIR__ . '/uploads/' . $art['image_path'])) {
                unlink(__DIR__ . '/uploads/' . $art['image_path']);
            }
            $articleClass->delete($delId);
        }
        header('Location: index.php?page=articles&msg=deleted');
        exit;
    }

    // SAVE PROFILE IMAGE
    if ($action === 'save_profile' && $loggedIn) {
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $mime    = mime_content_type($_FILES['profile_image']['tmp_name']);
            if (in_array($mime, $allowed)) {
                $ext   = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
                $fname = 'profile_' . $me['id'] . '_' . time() . '.' . $ext;
                if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0777, true);
                move_uploaded_file($_FILES['profile_image']['tmp_name'], __DIR__ . '/uploads/' . $fname);
                $userClass->updateProfileImage($me['id'], $fname);
                $_SESSION['user'] = $userClass->findById($me['id']);
                $me               = $_SESSION['user'];
                $success          = 'Poza de profil actualizată!';
            }
        }
    }
}

// Date pentru paginile cu articole
$editArticle = null;
if ($page === 'edit_article') {
    $editId      = (int)($_GET['id'] ?? 0);
    $editArticle = $articleClass->findById($editId);
    if (!$editArticle || ($editArticle['user_id'] != $me['id'] && !$me['is_admin'])) {
        header('Location: index.php?page=articles');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UAIC Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Source+Sans+3:wght@400;600&display=swap" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>

<!-- ════════ NAVBAR ════════ -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">
            <svg width="28" height="28" viewBox="0 0 32 32" class="me-2">
                <polygon points="16,2 30,28 2,28" fill="#c8102e"/>
                <text x="16" y="24" text-anchor="middle" font-size="11"
                      fill="white" font-weight="bold">U</text>
            </svg>UAIC Portal
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                data-bs-target="#navMain">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMain">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link <?= $page==='home'?'active':'' ?>"
                       href="index.php">Acasă</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $page==='map'?'active':'' ?>"
                       href="index.php?page=map">Hartă</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $page==='media'?'active':'' ?>"
                       href="index.php?page=media">Media</a>
                </li>
                <?php if ($loggedIn): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $page==='articles'?'active':'' ?>"
                       href="index.php?page=articles">Articole</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $page==='dashboard'?'active':'' ?>"
                       href="index.php?page=dashboard">Dashboard</a>
                </li>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav">
                <?php if ($loggedIn): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center gap-2"
                       href="#" data-bs-toggle="dropdown">
                        <?php if ($me['profile_image']): ?>
                            <img src="uploads/<?= htmlspecialchars($me['profile_image']) ?>"
                                 class="rounded-circle" width="28" height="28"
                                 style="object-fit:cover">
                        <?php else: ?>
                            <i class="bi bi-person-circle"></i>
                        <?php endif; ?>
                        <?= htmlspecialchars($me['username']) ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="index.php?page=profile">
                                <i class="bi bi-person me-2"></i>Profil
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="post">
                                <input type="hidden" name="action" value="logout">
                                <button class="dropdown-item text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i>Deconectare
                                </button>
                            </form>
                        </li>
                    </ul>
                </li>
                <?php else: ?>
                <li class="nav-item">
                    <a class="nav-link" href="index.php?page=login">Login</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="index.php?page=register">Înregistrare</a>
                </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<!-- Cookie banner -->
<div id="cookie-banner" class="alert alert-dark rounded-0 m-0 text-center small py-2"
     style="display:none; border-bottom: 2px solid #c8102e;">
    🍪 Acest site folosește cookie-uri pentru sesiune și Remember Me.
    <button onclick="acceptCookies()" class="btn btn-sm btn-light ms-2">Accept</button>
</div>

<!-- ════════ MAIN ════════ -->
<main class="container my-4">

<?php if ($errors): ?>
<div class="alert alert-danger">
    <?php foreach ($errors as $e): ?>
        <div><i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success">
    <i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($success) ?>
</div>
<?php endif; ?>

<?php if (isset($_GET['msg'])): ?>
<div class="alert alert-success">
    <?= match($_GET['msg']) {
        'created' => '✅ Articol publicat cu succes!',
        'updated' => '✅ Articol actualizat!',
        'deleted' => '✅ Articol șters.',
        default   => ''
    } ?>
</div>
<?php endif; ?>

<!-- ════ PAGE: HOME ════ -->
<?php if ($page === 'home'): ?>
<div class="row g-4">
    <div class="col-lg-8">

        <!-- Hero SVG -->
        <div class="card border-0 shadow mb-4 overflow-hidden">
            <svg viewBox="0 0 800 200" xmlns="http://www.w3.org/2000/svg" class="w-100">
                <defs>
                    <linearGradient id="hg" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" style="stop-color:#c8102e"/>
                        <stop offset="100%" style="stop-color:#1a1a2e"/>
                    </linearGradient>
                </defs>
                <rect width="800" height="200" fill="url(#hg)"/>
                <circle cx="680" cy="40"  r="90" fill="rgba(255,255,255,0.04)"/>
                <circle cx="740" cy="170" r="55" fill="rgba(255,255,255,0.04)"/>
                <polygon points="0,200 180,90 380,160 580,60 800,140 800,200"
                         fill="rgba(0,0,0,0.18)"/>
                <text x="40" y="80"  font-family="serif" font-size="36"
                      fill="white" font-weight="bold">UAIC Portal</text>
                <text x="40" y="115" font-family="sans-serif" font-size="15"
                      fill="rgba(255,255,255,0.8)">Universitatea Alexandru Ioan Cuza, Iași</text>
                <text x="40" y="145" font-family="sans-serif" font-size="13"
                      fill="rgba(255,255,255,0.55)">Facultatea de Informatică</text>
                <!-- SVG animat -->
                <circle cx="760" cy="100" r="6" fill="#c8102e">
                    <animate attributeName="r" values="6;12;6" dur="2s" repeatCount="indefinite"/>
                    <animate attributeName="opacity" values="1;0.3;1" dur="2s" repeatCount="indefinite"/>
                </circle>
            </svg>
        </div>

        <!-- Canvas animat -->
        <div class="card border-0 shadow mb-4">
            <div class="card-header bg-dark text-white">
                <i class="bi bi-brush me-2"></i>Canvas animat
            </div>
            <div class="card-body text-center p-2">
                <canvas id="mainCanvas" width="700" height="140"
                        class="rounded w-100" style="background:#0f0f1a"></canvas>
            </div>
        </div>

        <!-- Social Media -->
        <div class="card border-0 shadow mb-4">
            <div class="card-header">
                <i class="bi bi-share me-2"></i>Social Media
            </div>
            <div class="card-body d-flex flex-wrap gap-2">
                <a href="https://www.facebook.com/sharer/sharer.php?u=http://localhost:8080"
                   target="_blank" class="btn btn-primary btn-sm">
                    <i class="bi bi-facebook me-1"></i>Share Facebook
                </a>
                <a href="https://twitter.com/intent/tweet?url=http://localhost:8080&text=UAIC+Portal"
                   target="_blank" class="btn btn-dark btn-sm">
                    <i class="bi bi-twitter-x me-1"></i>Share X
                </a>
                <a href="https://www.linkedin.com/sharing/share-offsite/?url=http://localhost:8080"
                   target="_blank" class="btn btn-sm text-white"
                   style="background:#0a66c2">
                    <i class="bi bi-linkedin me-1"></i>Share LinkedIn
                </a>
                <!-- Facebook Like SDK -->
                <div id="fb-root"></div>
                <script async defer crossorigin="anonymous"
                    src="https://connect.facebook.net/ro_RO/sdk.js#xfbml=1&version=v19.0">
                </script>
                <div class="fb-like"
                     data-href="http://localhost:8080"
                     data-layout="button_count"
                     data-action="like"
                     data-size="small"
                     data-share="true">
                </div>
            </div>
        </div>

        <!-- Articole + Search -->
        <?php
        $searchTerm = trim($_GET['q'] ?? '');
        $articles   = $searchTerm
            ? $articleClass->search($searchTerm)
            : $articleClass->getAll();
        ?>
        <div class="card border-0 shadow">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-newspaper me-2"></i>Articole</span>
            </div>
            <div class="card-body">
                <form method="get" class="d-flex gap-2 mb-3">
                    <input type="hidden" name="page" value="home">
                    <input type="text" name="q" class="form-control form-control-sm"
                           placeholder="Caută articole..."
                           value="<?= htmlspecialchars($searchTerm) ?>">
                    <button class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-search"></i>
                    </button>
                </form>
                <?php if (empty($articles)): ?>
                    <p class="text-muted">Niciun articol găsit.</p>
                <?php else: ?>
                    <?php foreach ($articles as $art): ?>
                    <div class="card mb-3 border-0 bg-light">
                        <div class="row g-0">
                            <?php
                            $img = '';
                            if ($art['image_path'])
                                $img = 'uploads/' . htmlspecialchars($art['image_path']);
                            elseif ($art['image_url'])
                                $img = htmlspecialchars($art['image_url']);
                            ?>
                            <?php if ($img): ?>
                            <div class="col-3">
                                <img src="<?= $img ?>" class="img-fluid rounded-start h-100"
                                     style="object-fit:cover;max-height:110px;width:100%">
                            </div>
                            <div class="col-9">
                            <?php else: ?>
                            <div class="col-12">
                            <?php endif; ?>
                                <div class="card-body py-2">
                                    <h6 class="mb-1"><?= htmlspecialchars($art['title']) ?></h6>
                                    <p class="small text-muted mb-1">
                                        <?= htmlspecialchars(substr($art['content'], 0, 100)) ?>...
                                    </p>
                                    <small class="text-muted">
                                        <i class="bi bi-person me-1"></i>
                                        <?= htmlspecialchars($art['username']) ?>
                                        &nbsp;·&nbsp;
                                        <i class="bi bi-clock me-1"></i>
                                        <?= date('d.m.Y', strtotime($art['created_at'])) ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="col-lg-4">
        <div class="card border-0 shadow mb-3">
            <div class="card-header bg-danger text-white">
                <i class="bi bi-info-circle me-2"></i>Info sesiune
            </div>
            <div class="card-body small">
                <p class="mb-1"><strong>Vizite:</strong> <?= $visits ?></p>
                <p class="mb-1"><strong>Sesiune:</strong>
                    <?= substr(session_id(), 0, 10) ?>...</p>
                <p class="mb-0"><strong>Logat:</strong>
                    <?= $loggedIn ? '✅ ' . htmlspecialchars($me['username']) : '❌ Nu' ?>
                </p>
            </div>
        </div>
        <?php if (!$loggedIn): ?>
        <div class="card border-0 shadow">
            <div class="card-body">
                <a href="index.php?page=login"
                   class="btn btn-danger w-100 mb-2">Login</a>
                <a href="index.php?page=register"
                   class="btn btn-outline-secondary w-100">Înregistrare</a>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ════ PAGE: LOGIN ════ -->
<?php elseif ($page === 'login'): ?>
<div class="row justify-content-center">
<div class="col-md-5">
<div class="card border-0 shadow">
    <div class="card-header bg-dark text-white text-center">
        <h5 class="mb-0"><i class="bi bi-box-arrow-in-right me-2"></i>Autentificare</h5>
    </div>
    <div class="card-body p-4">
        <form method="post" id="loginForm" novalidate>
            <input type="hidden" name="action" value="login">
            <div class="mb-3">
                <label class="form-label fw-semibold">Username sau Email</label>
                <input type="text" name="username" class="form-control" required
                       placeholder="admin">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Parolă</label>
                <div class="input-group">
                    <input type="password" name="password" id="loginPass"
                           class="form-control" required>
                    <button type="button" class="btn btn-outline-secondary"
                            onclick="togglePass('loginPass')">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>
            <div class="mb-3 p-3 bg-light rounded">
                <label class="form-label fw-semibold">
                    <i class="bi bi-shield-check me-1"></i>CAPTCHA: cât face
                    <strong><?= htmlspecialchars($_SESSION['captcha_question']) ?></strong> ?
                </label>
                <input type="number" name="captcha" class="form-control" required>
            </div>
            <div class="mb-3 form-check">
                <input type="checkbox" name="remember" id="remMe"
                       class="form-check-input">
                <label for="remMe" class="form-check-label">
                    Remember Me (30 zile)
                </label>
            </div>
            <button type="submit" class="btn btn-danger w-100 fw-bold">
                Autentificare
            </button>
        </form>
        <p class="text-center small mt-3 text-muted">
            Demo: <strong>admin</strong> / <strong>password</strong>
        </p>
        <p class="text-center small">
            Nu ai cont?
            <a href="index.php?page=register">Înregistrează-te</a>
        </p>
    </div>
</div>
</div>
</div>

<!-- ════ PAGE: REGISTER ════ -->
<?php elseif ($page === 'register'): ?>
<div class="row justify-content-center">
<div class="col-md-6">
<div class="card border-0 shadow">
    <div class="card-header bg-dark text-white text-center">
        <h5 class="mb-0">
            <i class="bi bi-person-plus me-2"></i>Înregistrare cont nou
        </h5>
    </div>
    <div class="card-body p-4">
        <form method="post" id="registerForm" novalidate>
            <input type="hidden" name="action" value="register">
            <div class="mb-3">
                <label class="form-label fw-semibold">Username</label>
                <input type="text" name="username" class="form-control"
                       required minlength="3" placeholder="minim 3 caractere">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Email</label>
                <input type="email" name="email" class="form-control"
                       required placeholder="exemplu@uaic.ro">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Parolă</label>
                <div class="input-group">
                    <input type="password" name="password" id="regPass"
                           class="form-control" required minlength="6">
                    <button type="button" class="btn btn-outline-secondary"
                            onclick="togglePass('regPass')">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
                <div class="form-text">Minim 6 caractere</div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold">Confirmă parola</label>
                <input type="password" name="password2" id="regPass2"
                       class="form-control" required>
                <div id="passErr" class="text-danger small mt-1"
                     style="display:none">Parolele nu coincid</div>
            </div>
            <div class="mb-3 p-3 bg-light rounded">
                <label class="form-label fw-semibold">
                    <i class="bi bi-shield-check me-1"></i>CAPTCHA: cât face
                    <strong><?= htmlspecialchars($_SESSION['captcha_question']) ?></strong> ?
                </label>
                <input type="number" name="captcha" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-success w-100 fw-bold">
                Creează cont
            </button>
        </form>
        <p class="text-center small mt-3">
            Ai deja cont?
            <a href="index.php?page=login">Autentifică-te</a>
        </p>
    </div>
</div>
</div>
</div>

<!-- ════ PAGE: DASHBOARD ════ -->
<?php elseif ($page === 'dashboard'): ?>
<div class="d-flex align-items-center mb-4">
    <i class="bi bi-house-lock fs-2 text-danger me-3"></i>
    <div>
        <h4 class="mb-0">Dashboard — Zonă Securizată</h4>
        <small class="text-muted">
            Bun venit, <strong><?= htmlspecialchars($me['username']) ?></strong>!
        </small>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-4">
        <div class="card bg-danger text-white border-0 shadow">
            <div class="card-body">
                <h6><i class="bi bi-newspaper me-2"></i>Articolele mele</h6>
                <h2><?= count($articleClass->getByUser($me['id'])) ?></h2>
                <a href="index.php?page=articles"
                   class="btn btn-sm btn-light mt-1">Gestionează</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card bg-dark text-white border-0 shadow">
            <div class="card-body">
                <h6><i class="bi bi-person me-2"></i>Contul meu</h6>
                <p class="mb-0"><?= htmlspecialchars($me['username']) ?></p>
                <small><?= htmlspecialchars($me['email']) ?></small>
                <br>
                <a href="index.php?page=profile"
                   class="btn btn-sm btn-light mt-2">Editează profil</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow bg-light">
            <div class="card-body">
                <h6><i class="bi bi-shield-check me-2"></i>Sesiune</h6>
                <p class="small mb-1">Remember Me:
                    <?= isset($_COOKIE['remember_token']) ? '✅ Activ' : '❌ Inactiv' ?>
                </p>
                <p class="small mb-0">Vizite cookie: <?= $visits ?></p>
            </div>
        </div>
    </div>
</div>
<div class="mt-4">
    <a href="index.php?page=add_article" class="btn btn-danger me-2">
        <i class="bi bi-plus-circle me-1"></i>Articol nou
    </a>
    <a href="index.php?page=articles" class="btn btn-outline-secondary">
        <i class="bi bi-list me-1"></i>Toate articolele
    </a>
</div>

<!-- ════ PAGE: ARTICLES ════ -->
<?php elseif ($page === 'articles'): ?>
<?php
$searchTerm = trim($_GET['q'] ?? '');
$articles   = $searchTerm
    ? $articleClass->search($searchTerm)
    : $articleClass->getAll();
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4><i class="bi bi-newspaper me-2"></i>Articole</h4>
    <a href="index.php?page=add_article" class="btn btn-danger btn-sm">
        <i class="bi bi-plus me-1"></i>Articol nou
    </a>
</div>
<form method="get" class="d-flex gap-2 mb-3">
    <input type="hidden" name="page" value="articles">
    <input type="text" name="q" class="form-control"
           placeholder="Caută..." value="<?= htmlspecialchars($searchTerm) ?>">
    <button class="btn btn-outline-secondary">
        <i class="bi bi-search"></i>
    </button>
</form>
<div class="table-responsive">
<table class="table table-hover align-middle">
    <thead class="table-dark">
        <tr>
            <th>Imagine</th>
            <th>Titlu</th>
            <th>Autor</th>
            <th>Data</th>
            <th>Acțiuni</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($articles as $art): ?>
    <tr>
        <td>
            <?php
            $img = '';
            if ($art['image_path'])
                $img = 'uploads/' . htmlspecialchars($art['image_path']);
            elseif ($art['image_url'])
                $img = htmlspecialchars($art['image_url']);
            ?>
            <?php if ($img): ?>
                <img src="<?= $img ?>" width="60" height="45"
                     style="object-fit:cover" class="rounded">
            <?php else: ?>
                <span class="text-muted">—</span>
            <?php endif; ?>
        </td>
        <td><?= htmlspecialchars($art['title']) ?></td>
        <td><?= htmlspecialchars($art['username']) ?></td>
        <td><?= date('d.m.Y', strtotime($art['created_at'])) ?></td>
        <td>
            <?php if ($art['user_id'] == $me['id'] || $me['is_admin']): ?>
            <a href="index.php?page=edit_article&id=<?= $art['id'] ?>"
               class="btn btn-sm btn-outline-primary">
                <i class="bi bi-pencil"></i>
            </a>
            <form method="post" class="d-inline"
                  onsubmit="return confirm('Ștergi articolul?')">
                <input type="hidden" name="action" value="delete_article">
                <input type="hidden" name="article_id" value="<?= $art['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-trash"></i>
                </button>
            </form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<!-- ════ PAGE: ADD / EDIT ARTICLE ════ -->
<?php elseif ($page === 'add_article' || $page === 'edit_article'): ?>
<h4>
    <i class="bi bi-<?= $editArticle ? 'pencil' : 'plus-circle' ?> me-2"></i>
    <?= $editArticle ? 'Editare articol' : 'Articol nou' ?>
</h4>
<div class="card border-0 shadow">
<div class="card-body p-4">
<form method="post" enctype="multipart/form-data" id="articleForm" novalidate>
    <input type="hidden" name="action" value="save_article">
    <input type="hidden" name="edit_id"
           value="<?= $editArticle ? $editArticle['id'] : 0 ?>">
    <div class="mb-3">
        <label class="form-label fw-semibold">Titlu *</label>
        <input type="text" name="title" class="form-control" required
               value="<?= htmlspecialchars($editArticle['title'] ?? '') ?>">
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">Conținut *</label>
        <textarea name="content" rows="6" class="form-control" required
        ><?= htmlspecialchars($editArticle['content'] ?? '') ?></textarea>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">
            Imagine (upload fișier — max 5MB)
        </label>
        <input type="file" name="image" class="form-control"
               accept="image/*" id="imgUpload">
        <div id="imgPreview" class="mt-2"></div>
        <?php if (!empty($editArticle['image_path'])): ?>
            <img src="uploads/<?= htmlspecialchars($editArticle['image_path']) ?>"
                 height="70" class="mt-2 rounded">
            <small class="text-muted d-block">Imagine curentă</small>
        <?php endif; ?>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">SAU URL imagine</label>
        <input type="url" name="image_url" class="form-control"
               placeholder="https://..."
               value="<?= htmlspecialchars($editArticle['image_url'] ?? '') ?>">
    </div>
    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-danger fw-bold">
            <i class="bi bi-save me-1"></i>
            <?= $editArticle ? 'Salvează' : 'Publică' ?>
        </button>
        <a href="index.php?page=articles"
           class="btn btn-outline-secondary">Anulează</a>
    </div>
</form>
</div>
</div>

<!-- ════ PAGE: PROFILE ════ -->
<?php elseif ($page === 'profile'): ?>
<h4><i class="bi bi-person-circle me-2"></i>Profilul meu</h4>
<div class="row">
<div class="col-md-5">
<div class="card border-0 shadow text-center">
<div class="card-body p-4">
    <?php if ($me['profile_image']): ?>
        <img src="uploads/<?= htmlspecialchars($me['profile_image']) ?>"
             class="rounded-circle mb-3"
             width="120" height="120" style="object-fit:cover">
    <?php else: ?>
        <i class="bi bi-person-circle display-1 text-secondary mb-3 d-block"></i>
    <?php endif; ?>
    <h5><?= htmlspecialchars($me['username']) ?></h5>
    <p class="text-muted"><?= htmlspecialchars($me['email']) ?></p>
    <span class="badge bg-<?= $me['is_admin'] ? 'danger' : 'secondary' ?>">
        <?= $me['is_admin'] ? 'Administrator' : 'Utilizator' ?>
    </span>
    <hr>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="action" value="save_profile">
        <label class="form-label fw-semibold">Schimbă poza de profil</label>
        <input type="file" name="profile_image" class="form-control mb-2"
               accept="image/*">
        <button class="btn btn-danger w-100">Salvează</button>
    </form>
</div>
</div>
</div>
</div>

<!-- ════ PAGE: MAP ════ -->
<?php elseif ($page === 'map'): ?>
<h4><i class="bi bi-geo-alt me-2"></i>Hartă — UAIC Iași</h4>
<div class="card border-0 shadow mb-3">
    <div class="card-body p-0">
        <iframe
            src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d2712.34!2d27.5747!3d47.1873!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x40cafb5b98fe8d29%3A0x5b7d59dcbe07b6e!2sUniversitatea%20Alexandru%20Ioan%20Cuza%20din%20Ia%C8%99i!5e0!3m2!1sro!2sro!4v1700000000000"
            width="100%" height="450" style="border:0" allowfullscreen
            loading="lazy" class="rounded">
        </iframe>
    </div>
</div>
<p class="text-muted">
    <i class="bi bi-pin-map me-1"></i>
    Bd. Carol I nr. 11, Iași 700506
</p>

<!-- ════ PAGE: MEDIA ════ -->
<?php elseif ($page === 'media'): ?>
<h4><i class="bi bi-play-circle me-2"></i>Media</h4>
<div class="row g-4">
    <!-- YouTube -->
    <div class="col-md-6">
        <div class="card border-0 shadow">
            <div class="card-header">
                <i class="bi bi-youtube text-danger me-2"></i>Video YouTube
            </div>
            <div class="ratio ratio-16x9">
                <iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"
                        allowfullscreen
                        allow="accelerometer; autoplay; clipboard-write;
                               encrypted-media; gyroscope; picture-in-picture">
                </iframe>
            </div>
        </div>
    </div>
    <!-- MP4 local -->
    <div class="col-md-6">
        <div class="card border-0 shadow">
            <div class="card-header">
                <i class="bi bi-film me-2"></i>Video MP4 local
            </div>
            <div class="card-body">
                <video controls class="w-100 rounded">
                    <source src="assets/media/video.mp4" type="video/mp4">
                    Browserul nu suportă video.
                </video>
            </div>
        </div>
    </div>
    <!-- MP3 local -->
    <div class="col-12">
        <div class="card border-0 shadow">
            <div class="card-header">
                <i class="bi bi-music-note-beamed me-2"></i>Audio MP3 local
            </div>
            <div class="card-body">
                <audio controls class="w-100">
                    <source src="assets/media/audio.mp3" type="audio/mpeg">
                    Browserul nu suportă audio.
                </audio>
            </div>
        </div>
    </div>
    <!-- Canvas media -->
    <div class="col-md-6">
        <div class="card border-0 shadow">
            <div class="card-header">
                <i class="bi bi-brush me-2"></i>Canvas interactiv
            </div>
            <div class="card-body text-center">
                <canvas id="mediaCanvas" width="400" height="180"
                        class="rounded border w-100"></canvas>
                <button onclick="drawMedia()"
                        class="btn btn-sm btn-outline-danger mt-2">
                    Redesenează
                </button>
            </div>
        </div>
    </div>
    <!-- SVG -->
    <div class="col-md-6">
        <div class="card border-0 shadow">
            <div class="card-header">
                <i class="bi bi-vector-pen me-2"></i>SVG animat
            </div>
            <div class="card-body text-center">
                <svg viewBox="0 0 300 180" xmlns="http://www.w3.org/2000/svg"
                     class="w-100">
                    <defs>
                        <radialGradient id="rg" cx="50%" cy="50%" r="50%">
                            <stop offset="0%"
                                  style="stop-color:#c8102e;stop-opacity:1"/>
                            <stop offset="100%"
                                  style="stop-color:#1a1a2e;stop-opacity:1"/>
                        </radialGradient>
                    </defs>
                    <rect width="300" height="180" fill="#f8f9fa" rx="8"/>
                    <circle cx="150" cy="85" r="60" fill="url(#rg)"/>
                    <!-- Triunghi SVG -->
                    <polygon points="150,35 185,105 115,105"
                             fill="none" stroke="white" stroke-width="2"/>
                    <!-- Animație cerc -->
                    <circle cx="60" cy="85" r="8" fill="#c8102e">
                        <animate attributeName="cx"
                                 values="60;240;60" dur="3s"
                                 repeatCount="indefinite"/>
                    </circle>
                    <text x="150" y="158" text-anchor="middle"
                          font-size="12" fill="#555" font-family="sans-serif">
                        SVG cu animație
                    </text>
                </svg>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>
</main>

<!-- ════════ FOOTER ════════ -->
<footer class="bg-dark text-light py-4 mt-5">
    <div class="container d-flex justify-content-between align-items-center">
        <span class="small text-muted">
            UAIC Portal &copy; <?= date('Y') ?> — PHP <?= PHP_VERSION ?>
        </span>
        <span class="small text-muted">Vizite: <?= $visits ?></span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/validation.js"></script>
<script src="assets/js/canvas.js"></script>
<script>
// Cookie banner
if (!localStorage.getItem('cookiesOk')) {
    document.getElementById('cookie-banner').style.display = 'block';
}
function acceptCookies() {
    localStorage.setItem('cookiesOk', '1');
    document.getElementById('cookie-banner').style.display = 'none';
}

// Toggle parolă vizibilă
function togglePass(id) {
    const el = document.getElementById(id);
    el.type = el.type === 'password' ? 'text' : 'password';
}

// Preview imagine upload articol
const imgUpload = document.getElementById('imgUpload');
if (imgUpload) {
    imgUpload.addEventListener('change', function () {
        const preview = document.getElementById('imgPreview');
        preview.innerHTML = '';
        if (this.files && this.files[0]) {
            const img = document.createElement('img');
            img.src = URL.createObjectURL(this.files[0]);
            img.style.height = '80px';
            img.className = 'rounded';
            preview.appendChild(img);
        }
    });
}
</script>
</body>
</html>