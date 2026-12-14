<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

if (currentUser()) {
    header('Location: index.php');
    exit;
}

$error = '';
$activeTab = 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'رمز الحماية غير صالح، يرجى تحديث الصفحة والمحاولة مرة أخرى.';
    } else {
        $mode = $_POST['mode'] ?? 'login';
        $activeTab = ($mode === 'register') ? 'register' : 'login';

        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');

        if ($activeTab === 'register') {
            $fullName = trim((string)($_POST['full_name'] ?? ''));
            $roleInput = $_POST['role'] ?? 'student';
            $role = in_array($roleInput, ['student', 'supervisor'], true) ? $roleInput : 'student';

            if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
                $error = 'يرجى إدخال الاسم الكامل (من حرفين إلى 100 حرف).';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
                $error = 'يرجى إدخال بريد إلكتروني صحيح.';
            } elseif (strlen($password) < 8) {
                $error = 'يجب أن تتكون كلمة المرور من 8 أحرف على الأقل.';
            } else {
                $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $check->execute([$email]);
                if ($check->fetch()) {
                    $error = 'هذا البريد الإلكتروني مسجل مسبقاً.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $ins = $pdo->prepare(
                        'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)'
                    );
                    $ins->execute([$fullName, $email, $hash, $role]);

                    session_regenerate_id(true);
                    $_SESSION['user'] = [
                        'id'        => (int)$pdo->lastInsertId(),
                        'full_name' => $fullName,
                        'email'     => $email,
                        'role'      => $role,
                    ];
                    header('Location: index.php');
                    exit;
                }
            }
        } else {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
                $error = 'يرجى إدخال البريد الإلكتروني وكلمة المرور.';
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id, full_name, email, password_hash, role FROM users WHERE email = ? LIMIT 1'
                );
                $stmt->execute([$email]);
                $userRow = $stmt->fetch();

                if ($userRow && password_verify($password, $userRow['password_hash'])) {
                    if (password_needs_rehash($userRow['password_hash'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $rehash = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                        $rehash->execute([$newHash, $userRow['id']]);
                    }

                    session_regenerate_id(true);
                    $_SESSION['user'] = [
                        'id'        => (int)$userRow['id'],
                        'full_name' => (string)$userRow['full_name'],
                        'email'     => (string)$userRow['email'],
                        'role'      => (string)$userRow['role'],
                    ];
                    header('Location: index.php');
                    exit;
                } else {
                    $error = 'بيانات الدخول غير صحيحة.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>تسجيل الدخول — مختبر وقاعات</title>
 <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@300;400;700;800&family=Cairo:wght@200..1000&family=Tajawal:wght@200;300;400;500;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
</head>
  <main class="auth-shell">
    <div class="auth-card">
      <div class="auth-brand">
        <span class="brand-mark" aria-hidden="true"></span>
        <div>
          <h1 class="auth-title">مختبر وقاعات</h1>
          <p class="auth-subtitle">نظام حجز غرف الدراسة والمختبرات • دوام 08:00–20:00</p>
        </div>
      </div>

      <?php if ($error !== ''): ?>
        <div class="alert alert-error" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <div class="auth-switch" role="tablist">
        <button type="button" id="tabLoginBtn" class="switch-btn <?= $activeTab === 'login' ? 'is-active' : '' ?>" onclick="switchAuthMode('login')">
          تسجيل الدخول
        </button>
        <button type="button" id="tabRegisterBtn" class="switch-btn <?= $activeTab === 'register' ? 'is-active' : '' ?>" onclick="switchAuthMode('register')">
          إنشاء حساب جديد
        </button>
      </div>

      <form method="POST" action="login.php" class="form-stack" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="mode" id="authModeInput" value="<?= e($activeTab) ?>">

        <div id="registerFields" class="<?= $activeTab === 'register' ? '' : 'is-hidden' ?>">
          <div class="field">
            <label for="fullName">الاسم الكامل</label>
            <input type="text" id="fullName" name="full_name" value="<?= e($_POST['full_name'] ?? '') ?>" placeholder="مثال: ريم العبدالله">
          </div>

          <div class="field">
            <label for="roleSelect">الدور في المنصة</label>
            <select id="roleSelect" name="role">
              <option value="student" <?= (($_POST['role'] ?? 'student') === 'student') ? 'selected' : '' ?>>طالب / قائد فريق</option>
              <option value="supervisor" <?= (($_POST['role'] ?? '') === 'supervisor') ? 'selected' : '' ?>>مشرف / أمين مختبر</option>
            </select>
          </div>
        </div>

        <div class="field">
          <label for="emailInput">البريد الإلكتروني</label>
          <input type="email" id="emailInput" name="email" required value="<?= e($_POST['email'] ?? '') ?>" placeholder="name@example.com">
        </div>

        <div class="field">
          <label for="passwordInput">كلمة المرور</label>
          <input type="password" id="passwordInput" name="password" required placeholder="8 أحرف على الأقل">
        </div>

        <button type="submit" class="btn btn-primary btn-block" id="authSubmitBtn">
          <?= $activeTab === 'register' ? 'إنشاء الحساب والدخول' : 'دخول إلى المنصة' ?>
        </button>
      </form>
    </div>
  </main>

  <script>
    function switchAuthMode(mode) {
      const isReg = mode === 'register';
      document.getElementById('authModeInput').value = isReg ? 'register' : 'login';
      document.getElementById('registerFields').classList.toggle('is-hidden', !isReg);
      document.getElementById('tabLoginBtn').classList.toggle('is-active', !isReg);
      document.getElementById('tabRegisterBtn').classList.toggle('is-active', isReg);
      document.getElementById('authSubmitBtn').textContent = isReg ? 'إنشاء الحساب والدخول' : 'دخول إلى المنصة';
    }
  </script>
</body>
</html>
