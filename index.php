<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

$user = requireLoginHtml();
$today = date('Y-m-d');

$activeResStmt = $pdo->query('SELECT id, name, category, location_code, capacity FROM resources WHERE is_active = 1 ORDER BY id ASC');
$activeResources = $activeResStmt->fetchAll();

$weeklyCount = 0;
if ($user['role'] === 'student') {
    $qStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM bookings
         WHERE user_id = ? AND status = 'confirmed'
           AND YEARWEEK(booking_date, 1) = YEARWEEK(CURDATE(), 1)"
    );
    $qStmt->execute([(int)$user['id']]);
    $weeklyCount = (int)$qStmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>مختبر وقاعات — الجدول الزمني والحجز</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@300;400;700;800&family=Cairo:wght@200..1000&family=Tajawal:wght@200;300;400;500;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
</head>

<body data-csrf="<?= e(csrfToken()) ?>" data-default-date="<?= e($today) ?>">
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand-group">
        <a href="index.php" class="brand-link">
          <span class="brand-mark" aria-hidden="true"></span>
          <span>مختبر وقاعات</span>
        </a>
        <nav class="nav-links" aria-label="التنقل الرئيسي">
          <a href="index.php" class="nav-link is-active">الجدول والحجز</a>
          <a href="my-bookings.php" class="nav-link">
            <?= $user['role'] === 'supervisor' ? 'إدارة الحجوزات والقاعات' : 'حجوزاتي' ?>
          </a>
        </nav>
      </div>

      <div class="user-meta">
        <span class="role-badge <?= $user['role'] === 'supervisor' ? 'is-supervisor' : '' ?>">
          <?= $user['role'] === 'supervisor' ? 'مشرف مختبرات' : 'طالب / قائد فريق' ?>
        </span>
        <span class="user-name"><?= e($user['full_name']) ?></span>
        <?php if ($user['role'] === 'student'): ?>
          <span class="quota-pill mono-num" id="headerQuota">حصتك الأسبوعية: <?= $weeklyCount ?>/2</span>
        <?php endif; ?>
        <a href="login.php?logout=1" class="btn btn-ghost btn-sm">خروج</a>
      </div>
    </div>
  </header>

  <main class="page-container">
    <section class="toolbar-card">
      <div class="toolbar-title-group">
        <h1 class="page-title">غرف الدراسة والمختبرات</h1>
        <p class="page-desc">دوام العمل اليومي <span class="mono-num">08:00 - 20:00</span> • مدة الجلسة من <span class="mono-num">30</span> إلى <span class="mono-num">120</span> دقيقة • تأكيد فوري</p>
      </div>

      <div class="toolbar-controls">
        <div class="filter-group" role="group" aria-label="تصفية حسب النوع">
          <button type="button" class="filter-btn is-active" data-category="all" onclick="setCategory('all', this)">الكل</button>
          <button type="button" class="filter-btn" data-category="study_room" onclick="setCategory('study_room', this)">غرف دراسة</button>
          <button type="button" class="filter-btn" data-category="lab_station" onclick="setCategory('lab_station', this)">أجهزة مختبر</button>
          <button type="button" class="filter-btn" data-category="meeting_room" onclick="setCategory('meeting_room', this)">قاعات اجتماع</button>
        </div>

        <div class="date-control">
          <label for="timelineDate" class="sr-only">اختر التاريخ</label>
          <input type="date" id="timelineDate" class="mono-num" value="<?= e($today) ?>" min="<?= e($today) ?>" onchange="loadTimeline()">
        </div>
      </div>
    </section>

    <div class="legend-strip">
      <span class="legend-item"><i class="swatch swatch-free"></i> متاح للحجز</span>
      <span class="legend-item"><i class="swatch swatch-busy"></i> فترة محجوزة مؤكدة</span>
      <span class="legend-item"><i class="swatch swatch-now"></i> الوقت الحالي (<span class="mono-num"><?= e(date('H:i')) ?></span>)</span>
    </div>

    <div class="main-split">
      <section class="resources-column" aria-label="قائمة القاعات والمختبرات">
        <div id="resourcesGrid" class="resources-grid">
          <div class="loading-box">جاري تحميل الجدول الزمني...</div>
        </div>
      </section>

      <aside class="booking-column" aria-label="نموذج الحجز الفوري">
        <div class="booking-card">
          <div class="booking-card-head">
            <h2>حجز جلسة جديدة</h2>
            <span class="duration-chip mono-num" id="liveDurationBadge">90 دقيقة</span>
          </div>

          <div id="bookingAlert" class="alert is-hidden" role="alert"></div>

          <form id="bookingForm" class="form-stack" onsubmit="submitBooking(event)">
            <div class="field">
              <label for="bookingResource">القاعة أو جهاز المختبر</label>
              <select id="bookingResource" name="resource_id" required>
                <?php foreach ($activeResources as $r): ?>
                  <option value="<?= (int)$r['id'] ?>">
                    <?= e($r['name']) ?> — <?= e(categoryLabel((string)$r['category'])) ?> (سعة <?= (int)$r['capacity'] ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field">
              <label for="bookingDate">تاريخ الجلسة</label>
              <input type="date" id="bookingDate" name="booking_date" class="mono-num" value="<?= e($today) ?>" min="<?= e($today) ?>" required onchange="syncTimelineDate()">
            </div>

            <div class="time-row">
              <div class="field">
                <label for="startTime">من الساعة</label>
                <input type="time" id="startTime" name="start_time" class="mono-num" value="10:00" min="08:00" max="19:30" step="900" required oninput="updateDurationPreview()">
              </div>
              <div class="field">
                <label for="endTime">إلى الساعة</label>
                <input type="time" id="endTime" name="end_time" class="mono-num" value="11:30" min="08:30" max="20:00" step="900" required oninput="updateDurationPreview()">
              </div>
            </div>

            <div class="duration-summary" id="durationHint">
              المدة المحسوبة: <strong class="mono-num" id="durationMinutesText">90</strong> دقيقة (المسموح: 30 إلى 120 دقيقة)
            </div>

            <div class="field">
              <label for="purposeInput">غرض الجلسة</label>
              <input type="text" id="purposeInput" name="purpose" maxlength="200" required placeholder="مثال: مراجعة مخطط قاعدة البيانات أو تجربة مختبر">
            </div>

            <div class="field">
              <label for="teamMembersInput">أسماء أعضاء الفريق (اختياري)</label>
              <input type="text" id="teamMembersInput" name="team_members" maxlength="255" placeholder="مثال: أحمد، ليلى، يوسف">
            </div>

            <button type="submit" class="btn btn-primary btn-block" id="submitBookingBtn">
              تأكيد الحجز الفوري
            </button>
          </form>
        </div>
      </aside>
    </div>
  </main>

  <script src="assets/app.js"></script>
</body>
</html>
