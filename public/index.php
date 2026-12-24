<?php
session_start();

$dataDir   = __DIR__ . '/../data';
$usersFile = $dataDir . '/users.json';
$petsFile  = $dataDir . '/pets.json';

if (!file_exists($usersFile)) file_put_contents($usersFile, '{}');
if (!file_exists($petsFile))  file_put_contents($petsFile, '{}');

function loadJson(string $f): array {
    $d = json_decode(file_get_contents($f), true);
    return is_array($d) ? $d : [];
}
function saveJson(string $f, array $d): void {
    file_put_contents($f, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

$users = loadJson($usersFile);
$pets  = loadJson($petsFile);

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$page   = $_GET['page'] ?? '';

// ---------- Выход ----------
if ($page === 'logout' || $action === 'logout') {
    session_destroy();
    header('Location: index.php');
    exit;
}

// ---------- Регистрация ----------
if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $pass  = $_POST['password'] ?? '';
    if ($login === '' || $pass === '') {
        $_SESSION['flash'] = 'Заполни логин и пароль.';
    } elseif (mb_strlen($login) < 2) {
        $_SESSION['flash'] = 'Логин слишком короткий.';
    } elseif (mb_strlen($pass) < 3) {
        $_SESSION['flash'] = 'Пароль минимум 3 символа.';
    } elseif (isset($users[$login])) {
        $_SESSION['flash'] = 'Такой пользователь уже есть.';
    } else {
        $users[$login] = ['password' => password_hash($pass, PASSWORD_DEFAULT), 'created' => time()];
        saveJson($usersFile, $users);
        $_SESSION['user'] = $login;
        header('Location: index.php?page=choose'); exit;
    }
    header('Location: index.php?page=register'); exit;
}

// ---------- Вход ----------
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $pass  = $_POST['password'] ?? '';
    if (!isset($users[$login]) || !password_verify($pass, $users[$login]['password'])) {
        $_SESSION['flash'] = 'Неверный логин или пароль.';
        header('Location: index.php?page=login'); exit;
    }
    $_SESSION['user'] = $login;
    header('Location: index.php?page=game'); exit;
}

// ---------- Создание питомца ----------
if ($action === 'create_pet' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['user'])) { header('Location: index.php'); exit; }
    $u = $_SESSION['user'];
    $species = $_POST['species'] ?? 'cat';
    $name    = trim($_POST['pet_name'] ?? '');
    if (!in_array($species, ['cat', 'panda', 'fox'], true)) $species = 'cat';
    if ($name === '') $name = ['cat' => 'Белый', 'panda' => 'Бамбук', 'fox' => 'Рыжик'][$species];

    $newPet = [
        'id'        => uniqid('pet_', true),
        'name'      => mb_substr($name, 0, 20),
        'species'   => $species,
        'hunger'    => 80,
        'mood'      => 80,
        'energy'    => 80,
        'hygiene'   => 80,
        'alive'     => true,
        'born'      => time(),
        'last_tick' => time(),
        'death_at'  => null,
        'coins'     => 10,
        'xp'        => 0,
        'level'     => 1,
        'treats'    => ['fish' => 1, 'cookie' => 1, 'carrot' => 0],
    ];

    $pets[$u] = $pets[$u] ?? [];
    $pets[$u][] = $newPet;
    $_SESSION['active_pet'] = $newPet['id'];

    saveJson($petsFile, $pets);
    header('Location: index.php?page=game'); exit;
}

// ---------- Переключение питомца ----------
if ($action === 'switch_pet') {
    if (!empty($_SESSION['user'])) {
        $pid = $_GET['id'] ?? $_POST['id'] ?? '';
        if ($pid) $_SESSION['active_pet'] = $pid;
    }
    header('Location: index.php?page=game'); exit;
}

// ---------- Удаление питомца ----------
if ($action === 'delete_pet' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['user'])) { header('Location: index.php'); exit; }
    $u = $_SESSION['user'];
    $pid = $_POST['id'] ?? '';
    if (isset($pets[$u]) && is_array($pets[$u])) {
        $pets[$u] = array_values(array_filter($pets[$u], fn($p) => ($p['id'] ?? '') !== $pid));
    }
    saveJson($petsFile, $pets);
    if (($_SESSION['active_pet'] ?? '') === $pid) {
        $_SESSION['active_pet'] = $pets[$u][0]['id'] ?? null;
    }
    header('Location: index.php?page=game'); exit;
}

// ---------- Покупка лакомств ----------
if ($action === 'buy_treat' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['user'])) { header('Location: index.php'); exit; }
    $u = $_SESSION['user'];
    $pid = $_SESSION['active_pet'] ?? null;
    $type = $_POST['treat'] ?? '';
    $prices = ['fish' => 5, 'cookie' => 3, 'carrot' => 2];

    if (isset($prices[$type]) && $pid !== null && isset($pets[$u])) {
        foreach ($pets[$u] as &$p) {
            if (($p['id'] ?? '') === $pid) {
                if (($p['coins'] ?? 0) >= $prices[$type]) {
                    $p['coins'] -= $prices[$type];
                    $p['treats'][$type] = ($p['treats'][$type] ?? 0) + 1;
                    $_SESSION['flash'] = 'Лакомство куплено! 🛒';
                } else {
                    $_SESSION['flash'] = 'Не хватает монет!';
                }
                break;
            }
        }
        unset($p);
    }
    saveJson($petsFile, $pets);
    header('Location: index.php?page=shop'); exit;
}

// ---------- Сброс текущего питомца ----------
if ($action === 'reset_pet' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['user'])) { header('Location: index.php'); exit; }
    $u = $_SESSION['user'];
    $pid = $_SESSION['active_pet'] ?? null;
    if ($pid && isset($pets[$u])) {
        foreach ($pets[$u] as &$p) {
            if (($p['id'] ?? '') === $pid) {
                $p['hunger'] = 80; $p['mood'] = 80; $p['energy'] = 80; $p['hygiene'] = 80;
                $p['alive'] = true; $p['born'] = time(); $p['last_tick'] = time();
                $p['death_at'] = null; $p['coins'] = 10; $p['xp'] = 0; $p['level'] = 1;
                $p['treats'] = ['fish' => 1, 'cookie' => 1, 'carrot' => 0];
                break;
            }
        }
        unset($p);
    }
    saveJson($petsFile, $pets);
    header('Location: index.php?page=game'); exit;
}

// ---------- Опыт и тик ----------
function addXp(array &$p, int $amount): void {
    $p['xp'] = ($p['xp'] ?? 0) + $amount;
    while ($p['xp'] >= 100) {
        $p['xp'] -= 100;
        $p['level'] = ($p['level'] ?? 1) + 1;
    }
}

function tickPet(array &$p): void {
    if (empty($p['alive'])) return;
    $now = time();
    $elapsed = $now - ($p['last_tick'] ?? $now);
    if ($elapsed < 1) return;

    $p['hunger']  = max(0, $p['hunger']  - $elapsed * 0.35);
    $p['mood']    = max(0, $p['mood']    - $elapsed * 0.25);
    $p['energy']  = max(0, $p['energy']  - $elapsed * 0.2);
    $p['hygiene'] = max(0, $p['hygiene'] - $elapsed * 0.15);
    $p['last_tick'] = $now;

    $avg = ($p['hunger'] + $p['mood'] + $p['energy'] + $p['hygiene']) / 4;
    if ($avg <= 2) {
        $p['alive'] = false;
        $p['death_at'] = $now;
    }
}

// ---------- Найти активного питомца ----------
function &getActivePet(array &$pets, ?string $user, ?string &$activeId = null) {
    static $nullPet = null;
    if (!$user || empty($pets[$user])) return $nullPet;

    $list = &$pets[$user];
    $findId = $activeId;

    if (!$findId) {
        foreach ($list as $p) {
            if (!empty($p['alive'])) { $findId = $p['id']; break; }
        }
        if (!$findId) $findId = $list[0]['id'] ?? null;
        $activeId = $findId;
    }

    foreach ($list as &$p) {
        if (($p['id'] ?? '') === $findId) {
            return $p;
        }
    }
    return $nullPet;
}

$user = $_SESSION['user'] ?? null;
$activeId = $_SESSION['active_pet'] ?? null;

// Обновляем всех питомцев пользователя по тику (чтобы не застаивались)
if ($user && !empty($pets[$user])) {
    foreach ($pets[$user] as &$p) {
        tickPet($p);
    }
    unset($p);

    if (!$activeId || !in_array($activeId, array_column($pets[$user], 'id'), true)) {
        $activeId = $pets[$user][0]['id'] ?? null;
        $_SESSION['active_pet'] = $activeId;
    }
}

$pet = null;
if ($user && !empty($pets[$user])) {
    foreach ($pets[$user] as $p) {
        if (($p['id'] ?? '') === $activeId) { $pet = $p; break; }
    }
}

// ---------- Действия с активным питомцем ----------
if ($user && $pet && $_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'pet_action') {
    $do = $_POST['do'] ?? '';
    if ($pet['alive']) {
        switch ($do) {
            case 'feed':
                $pet['hunger'] = min(100, $pet['hunger'] + 25);
                $pet['hygiene'] = max(0, $pet['hygiene'] - 5);
                addXp($pet, 10);
                break;
            case 'feed_treat':
                $treat = $_POST['treat'] ?? '';
                if (($pet['treats'][$treat] ?? 0) > 0) {
                    $pet['treats'][$treat]--;
                    if ($treat === 'fish')   { $pet['hunger'] = min(100, $pet['hunger'] + 40); $pet['mood'] = min(100, $pet['mood'] + 15); }
                    if ($treat === 'cookie') { $pet['hunger'] = min(100, $pet['hunger'] + 20); $pet['mood'] = min(100, $pet['mood'] + 25); }
                    if ($treat === 'carrot') { $pet['hunger'] = min(100, $pet['hunger'] + 30); $pet['energy'] = min(100, $pet['energy'] + 15); }
                    addXp($pet, 15);
                }
                break;
            case 'play':
                $pet['mood']   = min(100, $pet['mood'] + 20);
                $pet['energy'] = max(0, $pet['energy'] - 15);
                $pet['hunger'] = max(0, $pet['hunger'] - 10);
                addXp($pet, 15);
                break;
            case 'sleep':
                $pet['energy'] = min(100, $pet['energy'] + 35);
                $pet['hunger'] = max(0, $pet['hunger'] - 5);
                addXp($pet, 5);
                break;
            case 'wash':
                $pet['hygiene'] = min(100, $pet['hygiene'] + 40);
                addXp($pet, 10);
                break;
        }
    }
    // Сохраняем изменения обратно в массив
    foreach ($pets[$user] as &$p) {
        if (($p['id'] ?? '') === $activeId) { $p = $pet; break; }
    }
    unset($p);
    saveJson($petsFile, $pets);
    header('Location: index.php?page=game'); exit;
}

// ---------- Мини-игры ----------
if ($action === 'rps' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user && $pet) {
    $choices = ['rock' => 'Камень', 'scissors' => 'Ножницы', 'paper' => 'Бумага'];
    $player  = $_POST['choice'] ?? '';
    if (isset($choices[$player]) && $pet['alive']) {
        $bot = array_rand($choices);
        if ($player === $bot) $result = 'draw';
        elseif (($player === 'rock' && $bot === 'scissors') || ($player === 'scissors' && $bot === 'paper') || ($player === 'paper' && $bot === 'rock')) $result = 'win';
        else $result = 'lose';

        if ($result === 'win') { $pet['coins'] = ($pet['coins'] ?? 0) + 5; $pet['mood'] = min(100, $pet['mood'] + 10); addXp($pet, 10); }
        elseif ($result === 'lose') { $pet['mood'] = max(0, $pet['mood'] - 5); }

        foreach ($pets[$user] as &$p) { if (($p['id'] ?? '') === $activeId) { $p = $pet; break; } } unset($p);
        saveJson($petsFile, $pets);
        $_SESSION['rps_result'] = ['player' => $player, 'bot' => $bot, 'result' => $result];
    }
    header('Location: index.php?page=minigame'); exit;
}

if ($action === 'ball_win' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user && $pet) {
    if ($pet['alive']) {
        $pet['coins'] = ($pet['coins'] ?? 0) + 3;
        $pet['mood']  = min(100, $pet['mood'] + 8);
        $pet['energy'] = max(0, $pet['energy'] - 5);
        addXp($pet, 8);
    }
    foreach ($pets[$user] as &$p) { if (($p['id'] ?? '') === $activeId) { $p = $pet; break; } } unset($p);
    saveJson($petsFile, $pets);
    $_SESSION['ball_msg'] = 'Шарик пойман! +3 монеты 🪙';
    header('Location: index.php?page=minigame'); exit;
}

if ($action === 'shell_win' && $_SERVER['REQUEST_METHOD'] === 'POST' && $user && $pet) {
    if ($pet['alive']) {
        $pet['coins'] = ($pet['coins'] ?? 0) + 8;
        $pet['mood']  = min(100, $pet['mood'] + 12);
        addXp($pet, 15);
    }
    foreach ($pets[$user] as &$p) { if (($p['id'] ?? '') === $activeId) { $p = $pet; break; } } unset($p);
    saveJson($petsFile, $pets);
    $_SESSION['shell_msg'] = 'Угадала! +8 монет 🪙';
    header('Location: index.php?page=minigame'); exit;
}

$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

if ($page === '') {
    $page = $user ? ($pet ? 'game' : 'choose') : 'home';
}

if ($user && !$pet && in_array($page, ['game', 'shop', 'minigame'], true)) {
    header('Location: index.php?page=choose'); exit;
}

$face = 'happy';
$phrase = '';
if ($pet) {
    $avg = ($pet['hunger'] + $pet['mood'] + $pet['energy'] + $pet['hygiene']) / 4;
    if (!$pet['alive'])           $face = 'dead';
    elseif ($pet['energy'] < 25)  $face = 'sleepy';
    elseif ($pet['hunger'] < 25)  $face = 'hungry';
    elseif ($pet['hygiene'] < 25) $face = 'dirty';
    elseif ($pet['mood'] < 25)    $face = 'sad';
    elseif ($avg >= 75)           $face = 'happy';
    elseif ($avg >= 45)           $face = 'neutral';
    else                          $face = 'sad';

    $phrases = [
        'happy'   => ['Мур-мур! 🐾', 'Как здорово!', 'Ещё поиграем?', 'Ты лучший!'],
        'neutral' => ['Хм...', 'Нормально.', 'А что дальше?', 'Погладь меня.'],
        'sad'     => ['Мне грустно...', 'Ты меня забыл?', 'Хочу внимания...'],
        'hungry'  => ['Есть хочу! 🍖', 'Урчит живот...', 'Дай кушать!'],
        'sleepy'  => ['*зевает*', 'Хочу спать...', 'Глазки слипаются...'],
        'dirty'   => ['Я грязный...', 'Пора мыться!', 'Фу, лужа!'],
        'dead'    => ['...', 'Меня больше нет...'],
    ];
    $phrase = $phrases[$face][array_rand($phrases[$face])];
}

function barColor(float $v): string {
    if ($v >= 60) return '#4caf50';
    if ($v >= 30) return '#ffb300';
    return '#e53935';
}

$speciesNames = ['cat' => 'Котик', 'panda' => 'Панда', 'fox' => 'Лисичка'];
$treatNames   = [
    'fish'   => ['Рыбка 🐟', 'Сытость +40, Настроение +15'],
    'cookie' => ['Печенье 🍪', 'Сытость +20, Настроение +25'],
    'carrot' => ['Морковка 🥕', 'Сытость +30, Энергия +15'],
];
$treatPrices = ['fish' => 5, 'cookie' => 3, 'carrot' => 2];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>🐾 Тамагочи</title>
    <link rel="stylesheet" href="css/style.css">
    <?php if ($page === 'game'): ?><meta http-equiv="refresh" content="6"><?php endif; ?>
</head>
<body>
<main class="app">

<?php if ($page === 'home' && !$user): ?>
    <div class="hero">
        <div class="hero-paw">🐾</div>
        <h1 class="logo">Тамагочи</h1>
        <p class="subtitle">Заведи пушистого друга, ухаживай, играй и расти вместе!</p>
        <div class="auth-links">
            <a href="?page=login" class="btn btn-primary">Войти</a>
            <a href="?page=register" class="btn btn-secondary">Регистрация</a>
        </div>
    </div>

<?php elseif ($page === 'register'): ?>
    <h1>Регистрация</h1>
    <?php if ($flash): ?><p class="flash"><?= htmlspecialchars($flash) ?></p><?php endif; ?>
    <form method="post" class="form">
        <input type="hidden" name="action" value="register">
        <label>Логин <input type="text" name="login" required autofocus placeholder="Твой ник"></label>
        <label>Пароль <input type="password" name="password" required placeholder="Минимум 3 символа"></label>
        <button type="submit" class="btn btn-primary">Создать аккаунт</button>
    </form>
    <p class="muted">Уже есть аккаунт? <a href="?page=login">Войти</a></p>

<?php elseif ($page === 'login'): ?>
    <h1>Вход</h1>
    <?php if ($flash): ?><p class="flash"><?= htmlspecialchars($flash) ?></p><?php endif; ?>
    <form method="post" class="form">
        <input type="hidden" name="action" value="login">
        <label>Логин <input type="text" name="login" required autofocus placeholder="Твой ник"></label>
        <label>Пароль <input type="password" name="password" required placeholder="Пароль"></label>
        <button type="submit" class="btn btn-primary">Войти</button>
    </form>
    <p class="muted">Нет аккаунта? <a href="?page=register">Регистрация</a></p>

<?php elseif ($page === 'choose'): ?>
    <h1>Выбери питомца</h1>
    <p class="subtitle">Кто станет твоим другом?</p>
    <form method="post" class="choose-form">
        <input type="hidden" name="action" value="create_pet">
        <div class="species-grid">
            <?php foreach (['cat' => 'Белый котик', 'panda' => 'Панда', 'fox' => 'Лисичка'] as $sp => $label): ?>
                <label class="species-card">
                    <input type="radio" name="species" value="<?= $sp ?>" <?= $sp === 'cat' ? 'checked' : '' ?>>
                    <div class="pet-preview">
                        <div class="mini-pet species-<?= $sp ?>">
                            <div class="ear ear-left"></div><div class="ear ear-right"></div>
                            <div class="head">
                                <div class="eye eye-left"></div><div class="eye eye-right"></div>
                                <div class="nose"></div><div class="mouth"></div>
                                <div class="whisker w1"></div><div class="whisker w2"></div><div class="whisker w3"></div><div class="whisker w4"></div>
                            </div>
                        </div>
                    </div>
                    <span><?= $label ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <label class="name-field">Имя питомца
            <input type="text" name="pet_name" maxlength="20" placeholder="Например, Снежок">
        </label>
        <button type="submit" class="btn btn-primary">Завести питомца</button>
    </form>
    <?php if ($user): ?><p class="muted"><a href="?page=game">← Назад к питомцам</a></p><?php endif; ?>

<?php elseif ($page === 'shop' && $pet): ?>
    <div class="topbar">
        <span>👤 <?= htmlspecialchars($user) ?></span>
        <span>🪙 <?= (int)($pet['coins'] ?? 0) ?></span>
        <a href="?page=game" class="topbar-link">← Назад</a>
    </div>
    <h1>🛒 Магазин лакомств</h1>
    <?php if ($flash): ?><p class="flash good"><?= htmlspecialchars($flash) ?></p><?php endif; ?>
    <div class="shop-list">
        <?php foreach ($treatPrices as $type => $price): ?>
            <div class="shop-item">
                <div class="shop-info">
                    <strong><?= $treatNames[$type][0] ?></strong>
                    <span class="muted"><?= $treatNames[$type][1] ?></span>
                    <span class="muted">В сумке: <?= (int)($pet['treats'][$type] ?? 0) ?></span>
                </div>
                <form method="post">
                    <input type="hidden" name="action" value="buy_treat">
                    <input type="hidden" name="treat" value="<?= $type ?>">
                    <button class="btn btn-primary btn-small" <?= ($pet['coins'] ?? 0) < $price ? 'disabled' : '' ?>>
                        Купить · <?= $price ?> 🪙
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>

<?php elseif ($page === 'minigame' && $pet): ?>
    <div class="topbar">
        <span>👤 <?= htmlspecialchars($user) ?></span>
        <span>🪙 <?= (int)($pet['coins'] ?? 0) ?></span>
        <a href="?page=game" class="topbar-link">← К питомцу</a>
    </div>
    <h1>🎮 Мини-игры</h1>

    <?php if (!empty($_SESSION['rps_result'])): $r = $_SESSION['rps_result']; unset($_SESSION['rps_result']); ?>
        <div class="rps-result <?= $r['result'] ?>">
            Ты: <?= ['rock'=>'Камень','scissors'=>'Ножницы','paper'=>'Бумага'][$r['player']] ?> ·
            Бот: <?= ['rock'=>'Камень','scissors'=>'Ножницы','paper'=>'Бумага'][$r['bot']] ?> —
            <?= $r['result'] === 'win' ? '🎉 Победа! +5 монет' : ($r['result'] === 'lose' ? '😿 Проигрыш' : '🤝 Ничья') ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($_SESSION['ball_msg'])): ?>
        <div class="flash good"><?= htmlspecialchars($_SESSION['ball_msg']) ?></div>
        <?php unset($_SESSION['ball_msg']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['shell_msg'])): ?>
        <div class="flash good"><?= htmlspecialchars($_SESSION['shell_msg']) ?></div>
        <?php unset($_SESSION['shell_msg']); ?>
    <?php endif; ?>

    <section class="minigame-box">
        <h2>✊ Камень-ножницы-бумага</h2>
        <p class="muted">Победишь — +5 монет и +10 к настроению</p>
        <form method="post" class="rps-form">
            <input type="hidden" name="action" value="rps">
            <button name="choice" value="rock"     class="choice-btn">✊ Камень</button>
            <button name="choice" value="scissors" class="choice-btn">✌️ Ножницы</button>
            <button name="choice" value="paper"    class="choice-btn">✋ Бумага</button>
        </form>
    </section>

    <section class="minigame-box">
        <h2>🎈 Поймай шарик</h2>
        <p class="muted">Кликни по шарику 5 раз! +3 монеты</p>
        <div class="ball-area" id="ballArea"><button type="button" class="ball" id="ball">🎈</button></div>
        <form method="post" id="ballForm" style="display:none"><input type="hidden" name="action" value="ball_win"></form>
        <p class="muted">Поймано: <span id="ballCount">0</span> / 5</p>
    </section>

    <section class="minigame-box">
        <h2>🥕 Угадай, где лакомство</h2>
        <p class="muted">Найди спрятанную морковку среди чашек! +8 монет</p>
        <div class="shell-area" id="shellArea">
            <button type="button" class="shell" data-index="0">🥥</button>
            <button type="button" class="shell" data-index="1">🥥</button>
            <button type="button" class="shell" data-index="2">🥥</button>
        </div>
        <form method="post" id="shellForm" style="display:none"><input type="hidden" name="action" value="shell_win"></form>
        <p class="muted" id="shellHint">Нажми «Перемешать» и угадай!</p>
        <button type="button" class="btn btn-secondary btn-small" id="shellStart">🔄 Перемешать</button>
    </section>

    <a href="?page=game" class="btn btn-secondary">← Назад к питомцу</a>

<?php elseif ($page === 'game' && $pet): ?>
    <div class="topbar">
        <span>👤 <?= htmlspecialchars($user) ?></span>
        <span>🪙 <?= (int)($pet['coins'] ?? 0) ?></span>
        <a href="?page=logout" class="topbar-link">Выйти</a>
    </div>

    <!-- Панель нескольких питомцев -->
    <?php if (!empty($pets[$user]) && count($pets[$user]) > 1): ?>
        <div class="pet-tabs">
            <?php foreach ($pets[$user] as $p): ?>
                <a href="?page=game&action=switch_pet&id=<?= urlencode($p['id']) ?>"
                   class="pet-tab <?= $p['id'] === $activeId ? 'active' : '' ?>">
                    <?= htmlspecialchars($p['name']) ?>
                    <?php if (empty($p['alive'])): ?> 💀<?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h1 class="name"><?= htmlspecialchars($pet['name']) ?></h1>
    <p class="level-badge"><?= $speciesNames[$pet['species']] ?? 'Питомец' ?> · Ур. <?= (int)($pet['level'] ?? 1) ?> · Опыт: <?= (int)($pet['xp'] ?? 0) ?>/100</p>

    <div class="room">
        <div class="window">
            <div class="cloud cloud-1"></div>
            <div class="cloud cloud-2"></div>
        </div>
        <div class="stage">
            <div class="pet species-<?= htmlspecialchars($pet['species']) ?> face-<?= $face ?>">
                <div class="ear ear-left"></div><div class="ear ear-right"></div>
                <div class="head">
                    <div class="eye eye-left"><span class="pupil"></span></div>
                    <div class="eye eye-right"><span class="pupil"></span></div>
                    <div class="cheek cheek-left"></div><div class="cheek cheek-right"></div>
                    <div class="nose"></div><div class="mouth"></div>
                    <div class="whisker w1"></div><div class="whisker w2"></div>
                    <div class="whisker w3"></div><div class="whisker w4"></div>
                </div>
                <div class="body"><div class="belly"></div></div>
                <div class="paw paw-left"></div>
                <div class="paw paw-right"></div>
                <div class="tail"></div>
            </div>
        </div>
        <div class="floor"></div>
    </div>

    <p class="phrase"><?= htmlspecialchars($phrase) ?></p>

    <?php if (!$pet['alive']): ?>
        <div class="dead-screen">
            <h2>💀 Питомец умер</h2>
            <p>Он прожил <?= floor((time() - $pet['born']) / 60) ?> мин.</p>
            <form method="post" style="display:inline"><input type="hidden" name="action" value="reset_pet"><button class="btn btn-reset">Возродить</button></form>
        </div>
    <?php else: ?>
        <div class="stats">
            <?php
            $stats = [
                'hunger'  => ['🍖 Сытость',   $pet['hunger']],
                'mood'    => ['😊 Настроение', $pet['mood']],
                'energy'  => ['⚡ Энергия',    $pet['energy']],
                'hygiene' => ['🧼 Чистота',    $pet['hygiene']],
            ];
            foreach ($stats as $key => [$label, $val]): ?>
                <div class="stat">
                    <span class="stat-label"><?= $label ?></span>
                    <div class="stat-bar"><div class="stat-fill" style="width: <?= $val ?>%; background: <?= barColor($val) ?>"></div></div>
                    <span class="stat-value"><?= round($val) ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <form method="post" class="actions">
            <input type="hidden" name="action" value="pet_action">
            <button name="do" value="feed"  class="btn btn-feed">🍖 Покормить</button>
            <button name="do" value="play"  class="btn btn-play">🎾 Поиграть</button>
            <button name="do" value="sleep" class="btn btn-sleep">😴 Спать</button>
            <button name="do" value="wash"  class="btn btn-wash">🧼 Помыть</button>
        </form>

        <?php if (array_sum($pet['treats'] ?? []) > 0): ?>
            <div class="treats-box">
                <p class="muted">Угостить из сумки:</p>
                <form method="post" class="treats-form">
                    <input type="hidden" name="action" value="pet_action">
                    <input type="hidden" name="do" value="feed_treat">
                    <?php foreach (($pet['treats'] ?? []) as $t => $cnt): if ($cnt > 0): ?>
                        <button name="treat" value="<?= $t ?>" class="btn btn-treat"><?= $treatNames[$t][0] ?> (<?= $cnt ?>)</button>
                    <?php endif; endforeach; ?>
                </form>
            </div>
        <?php endif; ?>

        <div class="game-links">
            <a href="?page=minigame" class="btn btn-minigame">🎮 Мини-игры</a>
            <a href="?page=shop" class="btn btn-shop">🛒 Магазин</a>
        </div>
    <?php endif; ?>

    <!-- Управление питомцами -->
    <div class="pets-manage">
        <a href="?page=choose" class="btn btn-secondary btn-small">➕ Добавить питомца</a>
        <form method="post" style="display:inline" onsubmit="return confirm('Удалить этого питомца навсегда?');">
            <input type="hidden" name="action" value="delete_pet">
            <input type="hidden" name="id" value="<?= htmlspecialchars($pet['id']) ?>">
            <button class="btn btn-danger btn-small">🗑 Удалить</button>
        </form>
    </div>

    <div class="bottom-links">
        <a href="?page=logout" class="reset-link">Выйти</a>
    </div>

<?php else: ?>
    <h1>🐾 Тамагочи</h1>
    <p class="subtitle">Что-то пошло не так</p>
    <a href="?page=home" class="btn btn-primary">На главную</a>
<?php endif; ?>
</main>

<?php if ($page === 'minigame' && $pet): ?>
<script>
(function() {
    const area = document.getElementById('ballArea');
    const ball = document.getElementById('ball');
    const counter = document.getElementById('ballCount');
    const form = document.getElementById('ballForm');
    let count = 0; const MAX = 5;
    function moveBall() {
        const w = area.clientWidth - 60, h = area.clientHeight - 60;
        ball.style.left = Math.random() * w + 'px';
        ball.style.top  = Math.random() * h + 'px';
    }
    ball.addEventListener('click', () => {
        count++; counter.textContent = count;
        if (count >= MAX) { setTimeout(() => form.submit(), 200); return; }
        moveBall();
    });
    moveBall(); setInterval(moveBall, 1500);

    const shells = document.querySelectorAll('.shell');
    const shellForm = document.getElementById('shellForm');
    const shellHint = document.getElementById('shellHint');
    const shellStart = document.getElementById('shellStart');
    let secret = 0, playing = false;

    shellStart.addEventListener('click', () => {
        playing = true;
        secret = Math.floor(Math.random() * 3);
        shellHint.textContent = 'Чашки перемешиваются...';
        shells.forEach(s => { s.style.transform = 'rotate(15deg)'; s.textContent = '🥥'; });
        setTimeout(() => {
            shells.forEach(s => { s.style.transform = 'rotate(0)'; });
            shellHint.textContent = 'Где лакомство? Выбери чашку!';
        }, 600);
    });

    shells.forEach(shell => {
        shell.addEventListener('click', () => {
            if (!playing) return;
            playing = false;
            const idx = parseInt(shell.dataset.index);
            if (idx === secret) {
                shell.textContent = '🥕';
                shellHint.textContent = '🎉 Ты угадала! +8 монет';
                setTimeout(() => shellForm.submit(), 800);
            } else {
                shell.textContent = '❌';
                shellHint.textContent = '😿 Мимо! Попробуй ещё раз.';
                shells[secret].textContent = '🥕';
            }
        });
    });
})();
</script>
<?php endif; ?>
</body>
</html>
