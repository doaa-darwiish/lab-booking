<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$user = requireLoginHtml();
$userId = (int)$user['id'];
$isSupervisor = ($user['role'] === 'supervisor');

if ($isSupervisor) {
    $stmt = $pdo->query(
        "SELECT b.id, b.booking_date, b.start_time, b.end_time, b.duration_minutes, b.team_members, b.purpose, b.status,
                r.name AS resource_name, r.category AS resource_category, r.location_code,
                u.full_name AS student_name, u.email AS student_email
         FROM bookings b
         INNER JOIN resources r ON b.resource_id = r.id
         INNER JOIN users u ON b.user_id = u.id
         ORDER BY b.booking_date DESC, b.start_time DESC, b.id DESC"
    );
    $bookings = $stmt->fetchAll();
} else {
    $stmt = $pdo->prepare(
        "SELECT b.id, b.booking_date, b.start_time, b.end_time, b.duration_minutes, b.team_members, b.purpose, b.status,
                r.name AS resource_name, r.category AS resource_category, r.location_code,
                u.full_name AS student_name, u.email AS student_email
         FROM bookings b
         INNER JOIN resources r ON b.resource_id = r.id
         INNER JOIN users u ON b.user_id = u.id
         WHERE b.user_id = ?
         ORDER BY b.booking_date DESC, b.start_time DESC, b.id DESC"
    );
    $stmt->execute([$userId]);
    $bookings = $stmt->fetchAll();
}

$allResources = [];
if ($isSupervisor) {
    $allResources = $pdo->query('SELECT * FROM resources ORDER BY is_active DESC, id ASC')->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isSupervisor ? 'إدارة الحجوزات والقاعات' : 'حجوزاتي' ?> — مختبر وقاعات</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@300;400;700;800&family=Cairo:wght@200..1000&family=Tajawal:wght@200;300;400;500;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
</head>

<body data-csrf="<?= e(csrfToken()) ?>">
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand-group">
        <a href="index.php" class="brand-link">
          <span class="brand-mark" aria-hidden="true"></span>
          <span>مختبر وقاعات</span>
        </a>
        <nav class="nav-links" aria-label="التنقل الرئيسي">
          <a href="index.php" class="nav-link">الجدول والحجز</a>
          <a href="my-bookings.php" class="nav-link is-active">
            <?= $isSupervisor ? 'إدارة الحجوزات والقاعات' : 'حجوزاتي' ?>
          </a>
        </nav>
      </div>

      <div class="user-meta">
        <span class="role-badge <?= $isSupervisor ? 'is-supervisor' : '' ?>">
          <?= $isSupervisor ? 'مشرف مختبرات' : 'طالب / قائد فريق' ?>
        </span>
        <span class="user-name"><?= e($user['full_name']) ?></span>
        <a href="login.php?logout=1" class="btn btn-ghost btn-sm">خروج</a>
      </div>
    </div>
  </header>

  <main class="page-container">
    <div id="manageAlert" class="alert is-hidden" role="alert"></div>

    <?php if ($isSupervisor): ?>
      <section class="panel-box" style="margin-bottom: 20px;">
        <div class="panel-head">
          <h2>إضافة غرفة دراسة أو جهاز مختبر جديد</h2>
        </div>
        <form id="addResourceForm" class="resource-form-grid" onsubmit="submitNewResource(event)">
          <div class="field">
            <label for="resName">اسم الغرفة أو المختبر</label>
            <input type="text" id="resName" required maxlength="120" placeholder="مثال: غرفة مشروع التخرج C3">
          </div>
          <div class="field">
            <label for="resCategory">التصنيف</label>
            <select id="resCategory">
              <option value="study_room">غرفة دراسة</option>
              <option value="lab_station">جهاز مختبر</option>
              <option value="meeting_room">قاعة اجتماع</option>
            </select>
          </div>
          <div class="field">
            <label for="resLocation">الموقع / الطابق</label>
            <input type="text" id="resLocation" required maxlength="50" placeholder="مثال: مبنى الحاسبات - ط3">
          </div>
          <div class="field">
            <label for="resCapacity">السعة</label>
            <input type="number" id="resCapacity" class="mono-num" min="1" max="100" value="4" required>
          </div>
          <div class="field span-2">
            <label for="resTags">التجهيزات (مفصولة بفاصلة)</label>
            <input type="text" id="resTags" maxlength="255" placeholder="شاشة عرض، سبورة، مقابس متعددة">
          </div>
          <div class="field align-end">
            <button type="submit" class="btn btn-primary">إضافة المورد</button>
          </div>
        </form>
      </section>

      <section class="panel-box" style="margin-bottom: 20px;">
        <div class="panel-head">
          <h2>حالة القاعات والمختبرات</h2>
        </div>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>المورد</th>
                <th>النوع</th>
                <th>الموقع</th>
                <th>السعة</th>
                <th>الحالة</th>
                <th>إجراء</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($allResources as $ar): ?>
                <tr>
                  <td><strong><?= e($ar['name']) ?></strong></td>
                  <td><?= e(categoryLabel((string)$ar['category'])) ?></td>
                  <td><?= e($ar['location_code']) ?></td>
                  <td class="mono-num"><?= (int)$ar['capacity'] ?></td>
                  <td>
                    <span class="status-tag <?= (int)$ar['is_active'] === 1 ? 'tag-confirmed' : 'tag-cancelled' ?>">
                      <?= (int)$ar['is_active'] === 1 ? 'نشط' : 'صيانة' ?>
                    </span>
                  </td>
                  <td>
                    <?php if ((int)$ar['is_active'] === 1): ?>
                      <button type="button" class="btn btn-amber btn-sm" onclick="toggleResource(<?= (int)$ar['id'] ?>, 0)">إغلاق للصيانة</button>
                    <?php else: ?>
                      <button type="button" class="btn btn-emerald btn-sm" onclick="toggleResource(<?= (int)$ar['id'] ?>, 1)">تفعيل</button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>

    <section class="panel-box">
      <div class="panel-head">
        <h2><?= $isSupervisor ? 'سجل كافة الحجوزات' : 'سجل حجوزاتي' ?></h2>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>القاعة / المختبر</th>
              <?php if ($isSupervisor): ?>
                <th>الطالب / القائد</th>
              <?php endif; ?>
              <th>التاريخ</th>
              <th>الوقت والمدة</th>
              <th>الغرض والفريق</th>
              <th>الحالة</th>
              <th>إجراء</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($bookings)): ?>
              <tr>
                <td colspan="<?= $isSupervisor ? '7' : '6' ?>" class="empty-cell">لا توجد حجوزات مسجلة حالياً.</td>
              </tr>
            <?php else: ?>
              <?php foreach ($bookings as $b): ?>
                <tr>
                  <td>
                    <strong><?= e($b['resource_name']) ?></strong>
                    <div class="cell-sub"><?= e(categoryLabel((string)$b['resource_category'])) ?> • <?= e($b['location_code']) ?></div>
                  </td>
                  <?php if ($isSupervisor): ?>
                    <td>
                      <?= e($b['student_name']) ?>
                      <div class="cell-sub mono-num"><?= e($b['student_email']) ?></div>
                    </td>
                  <?php endif; ?>
                  <td class="mono-num"><?= e($b['booking_date']) ?></td>
                  <td class="mono-num">
                    <?= e(substr((string)$b['start_time'], 0, 5)) ?> - <?= e(substr((string)$b['end_time'], 0, 5)) ?>
                    <div class="cell-sub"><?= (int)$b['duration_minutes'] ?> دقيقة</div>
                  </td>
                  <td>
                    <?= e($b['purpose']) ?>
                    <?php if (!empty($b['team_members'])): ?>
                      <div class="cell-sub">الفريق: <?= e($b['team_members']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="status-tag <?= $b['status'] === 'confirmed' ? 'tag-confirmed' : 'tag-cancelled' ?>">
                      <?= $b['status'] === 'confirmed' ? 'مؤكد' : 'ملغى' ?>
                    </span>
                  </td>
                  <td>
                    <?php if ($b['status'] === 'confirmed'): ?>
                      <button type="button" class="btn btn-danger-outline btn-sm" onclick="cancelBooking(<?= (int)$b['id'] ?>)">إلغاء</button>
                    <?php else: ?>
                      <span class="cell-sub">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>

  <script src="assets/app.js"></script>
</body>
</html>
