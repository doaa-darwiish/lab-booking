<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

$user = requireLoginJson();
$userId = (int)$user['id'];
$userRole = (string)$user['role'];

const WORK_START_MINUTES = 480;  // 08:00
const WORK_END_MINUTES   = 1200; // 20:00
const MIN_DURATION       = 30;
const MAX_DURATION       = 120;
const MAX_WEEKLY_QUOTA   = 2;

function parseTimeToMinutes(string $timeStr): ?int
{
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $timeStr, $m)) {
        return null;
    }
    return ((int)$m[1] * 60) + (int)$m[2];
}

function minutesToSqlTime(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return sprintf('%02d:%02d:00', $h, $m);
}

function minutesToLabel(int $minutes): string
{
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return sprintf('%02d:%02d', $h, $m);
}

function computeTimelineForResource(PDO $pdo, int $resourceId, string $dateStr): array
{
    $stmt = $pdo->prepare(
        "SELECT b.id, b.start_time, b.end_time, b.duration_minutes, b.purpose, b.team_members, u.full_name AS booker_name
         FROM bookings b
         INNER JOIN users u ON b.user_id = u.id
         WHERE b.resource_id = ? AND b.booking_date = ? AND b.status = 'confirmed'
         ORDER BY b.start_time ASC"
    );
    $stmt->execute([$resourceId, $dateStr]);
    $rows = $stmt->fetchAll();

    $nowDate = date('Y-m-d');
    $nowMinutes = ((int)date('H') * 60) + (int)date('i');

    $statusBadge = 'available';
    $statusText = 'متاحة الآن';

    $segments = [];
    $totalSpan = WORK_END_MINUTES - WORK_START_MINUTES; // 720 دقيقة

    foreach ($rows as $r) {
        $sMin = parseTimeToMinutes((string)$r['start_time']) ?? WORK_START_MINUTES;
        $eMin = parseTimeToMinutes((string)$r['end_time']) ?? WORK_START_MINUTES;

        $clampedStart = max(WORK_START_MINUTES, min(WORK_END_MINUTES, $sMin));
        $clampedEnd   = max($clampedStart, min(WORK_END_MINUTES, $eMin));

        $leftPct  = (($clampedStart - WORK_START_MINUTES) / $totalSpan) * 100;
        $widthPct = (($clampedEnd - $clampedStart) / $totalSpan) * 100;

        if ($dateStr === $nowDate && $sMin <= $nowMinutes && $nowMinutes < $eMin) {
            $statusBadge = 'busy';
            $statusText = 'مشغولة حتى ' . minutesToLabel($eMin);
        }

        $segments[] = [
            'id'               => (int)$r['id'],
            'start_label'      => minutesToLabel($sMin),
            'end_label'        => minutesToLabel($eMin),
            'duration_minutes' => (int)$r['duration_minutes'],
            'purpose'          => (string)$r['purpose'],
            'team_members'     => (string)($r['team_members'] ?? ''),
            'booker_name'      => (string)$r['booker_name'],
            'left_pct'         => round($leftPct, 3),
            'width_pct'        => max(1.2, round($widthPct, 3)),
        ];
    }

    $currentLinePct = null;
    if ($dateStr === $nowDate && $nowMinutes >= WORK_START_MINUTES && $nowMinutes <= WORK_END_MINUTES) {
        $currentLinePct = round((($nowMinutes - WORK_START_MINUTES) / $totalSpan) * 100, 3);
    }

    return [
        'status_badge'     => $statusBadge,
        'status_text'      => $statusText,
        'current_line_pct' => $currentLinePct,
        'current_time_str' => minutesToLabel($nowMinutes),
        'segments'         => $segments,
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string)($_GET['action'] ?? '');

if ($method === 'GET' && $action === 'timeline') {
    $dateStr = (string)($_GET['date'] ?? date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'صيغة التاريخ غير صحيحة.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $categoryFilter = (string)($_GET['category'] ?? 'all');
    $allowedCats = ['study_room', 'lab_station', 'meeting_room'];

    if (in_array($categoryFilter, $allowedCats, true)) {
        $resStmt = $pdo->prepare(
            'SELECT * FROM resources WHERE is_active = 1 AND category = ? ORDER BY id ASC'
        );
        $resStmt->execute([$categoryFilter]);
    } else {
        $resStmt = $pdo->query('SELECT * FROM resources WHERE is_active = 1 ORDER BY id ASC');
    }

    $resources = $resStmt->fetchAll();
    $payload = [];

    foreach ($resources as $res) {
        $resId = (int)$res['id'];
        $timeline = computeTimelineForResource($pdo, $resId, $dateStr);
        $tags = array_values(array_filter(array_map('trim', explode('،', str_replace(',', '،', (string)($res['equipment_tags'] ?? ''))))));

        $payload[] = [
            'id'             => $resId,
            'name'           => (string)$res['name'],
            'category'       => (string)$res['category'],
            'category_label' => categoryLabel((string)$res['category']),
            'location_code'  => (string)$res['location_code'],
            'capacity'       => (int)$res['capacity'],
            'tags'           => $tags,
            'timeline'       => $timeline,
        ];
    }

    echo json_encode([
        'ok'        => true,
        'date'      => $dateStr,
        'resources' => $payload,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST') {
    $rawBody = file_get_contents('php://input');
    $jsonBody = json_decode((string)$rawBody, true);
    $input = is_array($jsonBody) ? $jsonBody : $_POST;

    $csrf = $input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verifyCsrf($csrf)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'فشل التحقق من رمز الحماية (CSRF).'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'create_booking') {
        $resourceId = (int)($input['resource_id'] ?? 0);
        $bookingDate = trim((string)($input['booking_date'] ?? ''));
        $startRaw = trim((string)($input['start_time'] ?? ''));
        $endRaw = trim((string)($input['end_time'] ?? ''));
        $purpose = trim((string)($input['purpose'] ?? ''));
        $teamMembers = trim((string)($input['team_members'] ?? ''));

        if ($resourceId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
            echo json_encode(['ok' => false, 'message' => 'يرجى اختيار قاعة أو مختبر وتاريخ صحيح.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $dateObj = DateTime::createFromFormat('Y-m-d', $bookingDate);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $bookingDate) {
            echo json_encode(['ok' => false, 'message' => 'التاريخ المدخل غير صالح.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $todayStr = date('Y-m-d');
        if ($bookingDate < $todayStr) {
            echo json_encode(['ok' => false, 'message' => 'لا يمكن الحجز في تاريخ ماضٍ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $startMin = parseTimeToMinutes($startRaw);
        $endMin = parseTimeToMinutes($endRaw);

        if ($startMin === null || $endMin === null) {
            echo json_encode(['ok' => false, 'message' => 'صيغة وقت البداية أو النهاية غير صحيحة.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($startMin < WORK_START_MINUTES || $endMin > WORK_END_MINUTES) {
            echo json_encode(['ok' => false, 'message' => 'أوقات الحجز متاحة فقط ضمن الدوام الرسمي (08:00 إلى 20:00).'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($endMin <= $startMin) {
            echo json_encode(['ok' => false, 'message' => 'يجب أن يكون وقت نهاية الجلسة بعد وقت البداية.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $duration = $endMin - $startMin;
        if ($duration < MIN_DURATION || $duration > MAX_DURATION) {
            echo json_encode(['ok' => false, 'message' => 'مدة الجلسة يجب أن تكون بين 30 دقيقة وساعتين (120 دقيقة).'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($bookingDate === $todayStr) {
            $nowMin = ((int)date('H') * 60) + (int)date('i');
            if ($startMin <= $nowMin) {
                echo json_encode(['ok' => false, 'message' => 'يجب أن يبدأ الحجز في وقت لاحق للوقت الحالي.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        if (mb_strlen($purpose) < 3 || mb_strlen($purpose) > 200) {
            echo json_encode(['ok' => false, 'message' => 'يرجى كتابة غرض الجلسة (من 3 إلى 200 حرف).'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (mb_strlen($teamMembers) > 255) {
            echo json_encode(['ok' => false, 'message' => 'قائمة أعضاء الفريق طويلة جداً.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $startSql = minutesToSqlTime($startMin);
        $endSql = minutesToSqlTime($endMin);

        try {
            $pdo->beginTransaction();

            $resCheck = $pdo->prepare('SELECT id, is_active FROM resources WHERE id = ? LIMIT 1');
            $resCheck->execute([$resourceId]);
            $resRow = $resCheck->fetch();
            if (!$resRow || (int)$resRow['is_active'] !== 1) {
                $pdo->rollBack();
                echo json_encode(['ok' => false, 'message' => 'القاعة أو المختبر غير متاح حالياً.'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // قاعدة العدالة: حد أقصى حجزين نشطين أسبوعياً للطالب
            if ($userRole === 'student') {
                $quotaStmt = $pdo->prepare(
                    "SELECT COUNT(*) AS active_week_count
                     FROM bookings
                     WHERE user_id = ?
                       AND status = 'confirmed'
                       AND YEARWEEK(booking_date, 1) = YEARWEEK(?, 1)"
                );
                $quotaStmt->execute([$userId, $bookingDate]);
                $quotaCount = (int)$quotaStmt->fetchColumn();

                if ($quotaCount >= MAX_WEEKLY_QUOTA) {
                    $pdo->rollBack();
                    echo json_encode([
                        'ok'      => false,
                        'message' => 'تم بلوغ الحد الأقصى المسموح (حجزان نشطان أسبوعياً للطالب).',
                    ], JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }

            // استعلام منع تداخل الأوقات داخل Transaction
            $overlapStmt = $pdo->prepare(
                "SELECT COUNT(*) AS conflict_count
                 FROM bookings
                 WHERE resource_id = ?
                   AND booking_date = ?
                   AND status = 'confirmed'
                   AND (? < end_time AND ? > start_time)
                 FOR UPDATE"
            );
            $overlapStmt->execute([$resourceId, $bookingDate, $startSql, $endSql]);
            $conflictCount = (int)$overlapStmt->fetchColumn();

            if ($conflictCount > 0) {
                $pdo->rollBack();
                echo json_encode([
                    'ok'      => false,
                    'message' => 'يوجد تعارض زمني: هذه الفترة متداخلة مع حجز مؤكد آخر.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $insertStmt = $pdo->prepare(
                "INSERT INTO bookings
                 (resource_id, user_id, booking_date, start_time, end_time, duration_minutes, team_members, purpose, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'confirmed')"
            );
            $insertStmt->execute([
                $resourceId,
                $userId,
                $bookingDate,
                $startSql,
                $endSql,
                $duration,
                $teamMembers !== '' ? $teamMembers : null,
                $purpose,
            ]);

            $bookingId = (int)$pdo->lastInsertId();
            $pdo->commit();

            echo json_encode([
                'ok'               => true,
                'message'          => "تم تأكيد الحجز فوراً ({$duration} دقيقة).",
                'booking_id'       => $bookingId,
                'duration_minutes' => $duration,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'حدث خطأ أثناء إتمام الحجز.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    if ($action === 'cancel_booking') {
        $bookingId = (int)($input['booking_id'] ?? 0);
        if ($bookingId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'رقم الحجز غير صالح.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $findStmt = $pdo->prepare('SELECT id, user_id, status FROM bookings WHERE id = ? LIMIT 1');
        $findStmt->execute([$bookingId]);
        $booking = $findStmt->fetch();

        if (!$booking) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'الحجز غير موجود.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // التحقق من الملكية والصلاحيات (IDOR)
        $isOwner = ((int)$booking['user_id'] === $userId);
        $isSupervisor = ($userRole === 'supervisor');

        if (!$isOwner && !$isSupervisor) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'لا تملك صلاحية إلغاء هذا الحجز.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($booking['status'] === 'cancelled') {
            echo json_encode(['ok' => true, 'message' => 'الحجز ملغى مسبقاً.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $upd = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?");
        $upd->execute([$bookingId]);

        echo json_encode(['ok' => true, 'message' => 'تم إلغاء الحجز وتحرير الفترة الزمنية.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'add_resource') {
        if ($userRole !== 'supervisor') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'هذه العملية مخصصة للمشرفين فقط.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $name = trim((string)($input['name'] ?? ''));
        $category = trim((string)($input['category'] ?? 'study_room'));
        $locationCode = trim((string)($input['location_code'] ?? ''));
        $capacity = (int)($input['capacity'] ?? 4);
        $equipmentTags = trim((string)($input['equipment_tags'] ?? ''));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || mb_strlen($locationCode) < 2 || mb_strlen($locationCode) > 50) {
            echo json_encode(['ok' => false, 'message' => 'يرجى إدخال اسم المورد وموقعه بشكل صحيح.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!in_array($category, ['study_room', 'lab_station', 'meeting_room'], true)) {
            $category = 'study_room';
        }

        if ($capacity < 1 || $capacity > 100) {
            $capacity = 4;
        }

        $ins = $pdo->prepare(
            'INSERT INTO resources (name, category, location_code, capacity, equipment_tags, is_active) VALUES (?, ?, ?, ?, ?, 1)'
        );
        $ins->execute([
            $name,
            $category,
            $locationCode,
            $capacity,
            $equipmentTags !== '' ? $equipmentTags : null,
        ]);

        echo json_encode(['ok' => true, 'message' => 'تمت إضافة المورد الجديد بنجاح.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'toggle_resource') {
        if ($userRole !== 'supervisor') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'هذه العملية مخصصة للمشرفين فقط.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $resourceId = (int)($input['resource_id'] ?? 0);
        $isActive = ((int)($input['is_active'] ?? 1) === 1) ? 1 : 0;

        if ($resourceId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'معرّف المورد غير صالح.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $upd = $pdo->prepare('UPDATE resources SET is_active = ? WHERE id = ?');
        $upd->execute([$isActive, $resourceId]);

        echo json_encode([
            'ok'      => true,
            'message' => $isActive === 1 ? 'تم تفعيل المورد للحجز.' : 'تم إغلاق المورد مؤقتاً للصيانة.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

http_response_code(400);
echo json_encode(['ok' => false, 'message' => 'طلب غير معروف.'], JSON_UNESCAPED_UNICODE);