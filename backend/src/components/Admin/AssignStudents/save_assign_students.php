<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/academic_calendar.php';
require_once __DIR__ . '/../../../config/audit_helper.php';
require_once __DIR__ . '/assign_students_helpers.php';
require_once __DIR__ . '/../../../config/notification_helpers.php';

header('Access-Control-Allow-Origin: ' . (in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['http://localhost:5173', 'http://127.0.0.1:5173'], true) ? ($_SERVER['HTTP_ORIGIN'] ?? '') : 'http://localhost:5173'));
header('Vary: Origin');
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

$input = json_decode(file_get_contents("php://input"), true) ?: [];

try {
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => "Unauthorized"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $db = new Connect();
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $roleStmt = $db->prepare("SELECT role_id FROM users WHERE user_id = ? LIMIT 1");
    $roleStmt->execute([$_SESSION['user_id']]);
    if ((int)$roleStmt->fetchColumn() !== 1) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "เฉพาะผู้ดูแลระบบเท่านั้นที่มอบหมายนักศึกษาได้"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $type = assignStudentsResolveType($input['advisor_type'] ?? null);
    $facultyId = trim((string)($input['faculty_id'] ?? ''));
    $studentIds = isset($input['student_ids']) && is_array($input['student_ids']) ? $input['student_ids'] : null;

    if ($facultyId === '' || $studentIds === null) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "ข้อมูลไม่ครบถ้วน (ต้องระบุอาจารย์และรายชื่อนักศึกษา)"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $studentIds = array_values(array_unique(array_filter(array_map('strval', $studentIds), static fn($v) => $v !== '')));

    if (count($studentIds) > $type['limit']) {
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "{$type['label']} 1 ท่าน รับนักศึกษาได้ไม่เกิน {$type['limit']} คน (เลือกมา " . count($studentIds) . " คน)",
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $facStmt = $db->prepare("SELECT first_name_th, last_name_th FROM faculty WHERE faculty_id = ?");
    $facStmt->execute([$facultyId]);
    $facultyRow = $facStmt->fetch(PDO::FETCH_ASSOC);
    if (!$facultyRow) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "ไม่พบอาจารย์ท่านนี้ในระบบ"], JSON_UNESCAPED_UNICODE);
        exit();
    }
    $facultyName = trim(($facultyRow['first_name_th'] ?? '') . ' ' . ($facultyRow['last_name_th'] ?? ''));

    if (!empty($studentIds)) {
        $ph = implode(',', array_fill(0, count($studentIds), '?'));
        $chk = $db->prepare("SELECT COUNT(*) FROM student WHERE student_id IN ($ph)");
        $chk->execute($studentIds);
        if ((int)$chk->fetchColumn() !== count($studentIds)) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "มีรหัสนักศึกษาที่ไม่มีอยู่จริงในระบบ"], JSON_UNESCAPED_UNICODE);
            exit();
        }
    }

    [$typeSql, $typeParams] = assignStudentsTypeCondition($type, 'sam');

    // ต้องอ่านปีการศึกษาก่อนเปิด transaction: ตัวอ่านค่าตั้งค่าสั่ง CREATE TABLE IF NOT EXISTS
    // ซึ่ง MySQL จะ commit ให้ทันที (implicit commit) ทำให้ transaction หลุดกลางทาง
    // ข้อมูลบันทึกครบแต่ $db->commit() ตอนท้ายจะพังด้วย "There is no active transaction"
    $academicYear = currentAcademicYear(null, $db);

    $db->beginTransaction();

    $movedCount = 0;
    if (!empty($studentIds)) {
        $studentParams = [];
        foreach ($studentIds as $i => $sid) {
            $studentParams[":s$i"] = $sid;
        }
        $ph = implode(',', array_keys($studentParams));

        $stmt = $db->prepare("SELECT COUNT(*) FROM student_advisor_mapping sam
                              WHERE sam.student_id IN ($ph) AND sam.faculty_id <> :fid AND $typeSql");
        $stmt->execute($studentParams + $typeParams + [':fid' => $facultyId]);
        $movedCount = (int)$stmt->fetchColumn();

        $del = $db->prepare("DELETE sam FROM student_advisor_mapping sam
                             WHERE sam.student_id IN ($ph) AND $typeSql");
        $del->execute($studentParams + $typeParams);
    }

    $clear = $db->prepare("DELETE sam FROM student_advisor_mapping sam WHERE sam.faculty_id = :fid AND $typeSql");
    $clear->execute($typeParams + [':fid' => $facultyId]);

    $insert = $db->prepare("INSERT INTO student_advisor_mapping (student_id, faculty_id, advisor_type, academic_year)
                            VALUES (?, ?, ?, ?)");
    foreach ($studentIds as $sid) {
        $insert->execute([$sid, $facultyId, $type['key'], $academicYear]);
    }

    $positionGranted = false;
    if (!empty($studentIds)) {
        $positionGranted = assignStudentsGrantPosition($db, $facultyId, $type['position_id']);
    }

    // ส่งการแจ้งเตือนไปยังบัญชีนักศึกษาที่ได้รับการมอบหมาย
    try {
        $typeLabel = $type['label']; // 'อาจารย์ที่ปรึกษา' หรือ 'อาจารย์ปฏิบัติ'
        $notifTitle = "แจ้งการมอบหมาย{$typeLabel}คนปัจจุบัน";
        $notifMsg = "คุณได้รับการมอบหมาย {$typeLabel}: {$facultyName} ประจำปีการศึกษา {$academicYear} สามารถตรวจสอบข้อมูลได้ที่หน้าใบแสดงผลการเรียน";
        $notifPayload = json_encode([
            'action' => 'view_transcript',
            'target' => 'transcript',
            'advisor_type' => $type['key'],
            'advisor_name' => $facultyName
        ], JSON_UNESCAPED_UNICODE);

        $notifStmt = $db->prepare("
            INSERT INTO notifications (user_id, sender_user_id, title, message, payload_json, type, channel, is_read, created_at)
            SELECT u.user_id, :sender_id, :title, :message, :payload_json, 'info', 'in-app', 0, NOW()
            FROM users u
            WHERE u.username = :student_id
        ");

        foreach ($studentIds as $sid) {
            $notifStmt->execute([
                ':sender_id' => $_SESSION['user_id'] ?? null,
                ':title' => $notifTitle,
                ':message' => $notifMsg,
                ':payload_json' => $notifPayload,
                ':student_id' => $sid
            ]);
        }
    } catch (Throwable $ne) {
        error_log("assign_students notification error: " . $ne->getMessage());
    }

    $db->commit();

    // บันทึก Audit Log สำหรับการมอบหมายนักศึกษา
    $logMsg = "จัด{$type['label']}ให้อาจารย์ {$facultyName} (รหัส: {$facultyId}) จำนวน " . count($studentIds) . " คน";
    if ($movedCount > 0) {
        $logMsg .= " (ย้ายมา {$movedCount} คน)";
    }
    if ($positionGranted) {
        $logMsg .= " [เพิ่มสิทธิ์ตำแหน่ง{$type['label']}]";
    }
    logAudit($db, $_SESSION['user_id'] ?? null, 'update', 'assign_students', $logMsg);

    // แจ้งเตือนอาจารย์ว่าได้รับมอบหมายนักศึกษาคนไหนบ้าง (แจ้งเตือนพังต้องไม่ทำให้บันทึกล้มเหลว)
    try {
        $advisorUserId = notifyUserIdByFacultyId($db, $facultyId);
        if ($advisorUserId !== null) {
            if (empty($studentIds)) {
                notifyUsers(
                    $db,
                    [$advisorUserId],
                    "ยกเลิกการมอบหมายนักศึกษา ({$type['label']})",
                    "ผู้ดูแลระบบยกเลิกรายชื่อนักศึกษาในความดูแลของท่านทั้งหมดสำหรับบทบาท{$type['label']} ปีการศึกษา {$academicYear}",
                    'warning',
                    'in-app',
                    (int)$_SESSION['user_id'],
                    ['advisor_type' => $type['key'], 'student_ids' => []]
                );
            } else {
                $ph = implode(',', array_fill(0, count($studentIds), '?'));
                $nameStmt = $db->prepare("
                    SELECT student_id, CONCAT(IFNULL(title,''), ' ', first_name_th, ' ', last_name_th) AS full_name
                    FROM student WHERE student_id IN ($ph) ORDER BY student_id
                ");
                $nameStmt->execute($studentIds);
                $students = $nameStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

                $lines = array_map(
                    static fn(array $s): string => $s['student_id'] . ' ' . trim((string)$s['full_name']),
                    $students
                );
                $shown = array_slice($lines, 0, 15);
                $more = count($lines) - count($shown);
                $listText = implode("\n", $shown) . ($more > 0 ? "\nและอีก {$more} คน" : '');

                notifyUsers(
                    $db,
                    [$advisorUserId],
                    "ได้รับมอบหมายนักศึกษา " . count($studentIds) . " คน ({$type['label']})",
                    "ผู้ดูแลระบบมอบหมายนักศึกษาในความดูแลของท่าน ปีการศึกษา {$academicYear}\n" . $listText,
                    'info',
                    'in-app',
                    (int)$_SESSION['user_id'],
                    ['advisor_type' => $type['key'], 'student_ids' => $studentIds, 'academic_year' => $academicYear]
                );
            }
        }
    } catch (Throwable $e) {
        error_log('assign students notify: ' . $e->getMessage());
    }

    $message = "บันทึกสำเร็จ — มอบหมายนักศึกษา " . count($studentIds) . " คนให้{$type['label']}";
    if ($movedCount > 0) {
        $message .= " (ย้ายมาจากอาจารย์ท่านอื่น $movedCount คน)";
    }
    if ($positionGranted) {
        $message .= " และให้สิทธิ์ตำแหน่ง{$type['label']}กับอาจารย์ท่านนี้แล้ว";
    }

    echo json_encode([
        "status" => "success",
        "message" => $message,
        "data" => [
            "assigned_count" => count($studentIds),
            "moved_count" => $movedCount,
            "position_granted" => $positionGranted,
        ],
    ], JSON_UNESCAPED_UNICODE);

} catch (InvalidArgumentException $e) {
    if (isset($db) && $db->inTransaction()) { $db->rollBack(); }
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) { $db->rollBack(); }
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
?>
