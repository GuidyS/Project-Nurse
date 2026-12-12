<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/audit_helper.php'; // นำเข้า Audit Helper
require_once __DIR__ . '/../CLOPage/curriculum_repository.php';
require_once __DIR__ . '/subject_term_helpers.php';
require_once __DIR__ . '/teaching_assignment_helpers.php';

header('Access-Control-Allow-Origin: ' . (in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['http://localhost:5173', 'http://127.0.0.1:5173'], true) ? ($_SERVER['HTTP_ORIGIN'] ?? '') : 'http://localhost:5173'));
header('Vary: Origin');
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed"], JSON_UNESCAPED_UNICODE);
    exit();
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Unauthorized"], JSON_UNESCAPED_UNICODE);
    exit();
}

$input = json_decode(file_get_contents("php://input"), true) ?: [];

try {
    $db = new Connect();

    if (!teachingAssignmentsCanManage($db, (int)$_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "ไม่มีสิทธิ์มอบหมายอาจารย์ผู้สอน"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    if (empty($input['subject_code']) || !isset($input['faculty_id'])) {
        echo json_encode(["status" => "error", "message" => "ข้อมูลไม่ครบถ้วน"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $subject_code = (string)$input['subject_code'];
    $faculty_id = trim((string)$input['faculty_id']);
    $assistant_id = trim((string)($input['assistant_id'] ?? ''));

    $frameworkId = getActiveFrameworkId($db);
    if (!$frameworkId) {
        echo json_encode(["status" => "error", "message" => "ไม่พบหลักสูตรที่เปิดใช้งาน"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    if (!curriculumTablesReady($db) || !curriculumHasRelationalData($db, $frameworkId)) {
        http_response_code(503);
        echo json_encode([
            "status" => "error",
            "message" => "ยังไม่ได้ migrate ข้อมูลหลักสูตรไปตาราง relational",
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // ยกเลิกการมอบหมาย = ล้างทั้งอาจารย์ประจำวิชา ผู้ช่วยสอน และชั่วโมงสอน
    $unassign = $faculty_id === '';
    if ($unassign) {
        $assistant_id = '';
        $instructorHours = null;
        $assistantHours = null;
    } else {
        $instructorHours = teachingParseHours($input['instructor_hours'] ?? null, 'อาจารย์ประจำวิชา');
        $assistantHours = $assistant_id === '' ? null : teachingParseHours($input['assistant_hours'] ?? null, 'อาจารย์ผู้ช่วยสอน');
        if ($instructorHours === null) {
            throw new InvalidArgumentException("กรุณาระบุชั่วโมงสอนของอาจารย์ประจำวิชา");
        }
        if ($assistant_id !== '' && $assistantHours === null) {
            throw new InvalidArgumentException("กรุณาระบุชั่วโมงสอนของอาจารย์ผู้ช่วยสอน");
        }
        if ($assistant_id !== '' && $assistant_id === $faculty_id) {
            throw new InvalidArgumentException("อาจารย์ประจำวิชาและอาจารย์ผู้ช่วยสอนต้องเป็นคนละท่าน");
        }
        $exists = $db->prepare("SELECT COUNT(*) FROM faculty WHERE faculty_id = ?");
        foreach (array_filter([$faculty_id, $assistant_id]) as $fid) {
            $exists->execute([$fid]);
            if ((int)$exists->fetchColumn() === 0) {
                throw new InvalidArgumentException("ไม่พบอาจารย์รหัส {$fid} ในระบบ");
            }
        }
    }

    if (!teachingAssignmentsSchemaReady($db)) {
        http_response_code(503);
        echo json_encode([
            "status" => "error",
            "message" => "ยังไม่ได้เพิ่มคอลัมน์ชั่วโมงสอนและผู้ช่วยสอนในฐานข้อมูล กรุณารัน migration ก่อน",
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // ระบบไม่ผูกรายวิชากับภาคเรียน/ปีการศึกษาแล้ว หน้านี้จึงบันทึกเฉพาะผู้สอนของรายวิชา
    $db->beginTransaction();
    setSubjectInstructor($db, $frameworkId, $subject_code, $unassign ? null : $faculty_id);
    $db->prepare("UPDATE curriculum_subject_meta
                  SET instructor_hours = :ih, assistant_id = :aid, assistant_hours = :ah
                  WHERE framework_id = :fid AND subject_code = :code")
       ->execute([
           ':ih' => $instructorHours,
           ':aid' => $assistant_id === '' ? null : $assistant_id,
           ':ah' => $assistantHours,
           ':fid' => $frameworkId,
           ':code' => $subject_code,
       ]);
    $db->commit();

    $msg = $unassign ? "ยกเลิกการมอบหมายอาจารย์สำเร็จ" : "มอบหมายอาจารย์สำเร็จ";
    $actionDesc = $unassign
        ? "ยกเลิกมอบหมายอาจารย์ผู้สอน รายวิชา: {$subject_code}"
        : "มอบหมายอาจารย์ผู้สอน (ID: {$faculty_id}, {$instructorHours} ชม.)"
          . ($assistant_id !== '' ? " ผู้ช่วยสอน (ID: {$assistant_id}, {$assistantHours} ชม.)" : '')
          . " รายวิชา: {$subject_code}";

    logAudit(
        $db,
        $_SESSION['user_id'] ?? null,
        'update',
        'assign_instructors',
        $actionDesc
    );

    echo json_encode([
        "status" => "success",
        "message" => $msg,
    ], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('[AssignInstructors] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "ไม่สามารถบันทึกข้อมูลได้ กรุณาลองใหม่อีกครั้ง"], JSON_UNESCAPED_UNICODE);
}
?>
