<?php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Access-Control-Allow-Origin: ' . (in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['http://localhost:5173', 'http://127.0.0.1:5173'], true) ? ($_SERVER['HTTP_ORIGIN'] ?? '') : 'http://localhost:5173'));
header('Vary: Origin');
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

require_once __DIR__ . '/../../middlewares/auth_middleware.php';
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/audit_helper.php';
require_once __DIR__ . '/advise_notes_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed"], JSON_UNESCAPED_UNICODE);
    exit();
}

$advisor_user_id = $_SESSION['user_id'];
$input = json_decode(file_get_contents("php://input"), true) ?: [];

$studentId = trim((string)($input['studentId'] ?? ''));
$topic = trim((string)($input['topic'] ?? ''));
$summary = trim((string)($input['summary'] ?? ''));
$type = (string)($input['type'] ?? 'academic');

if ($studentId === '' || $topic === '' || $summary === '') {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "กรุณากรอกข้อมูลให้ครบถ้วน"], JSON_UNESCAPED_UNICODE);
    exit();
}
if (!in_array($type, ADVISE_NOTE_TYPES, true)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "ประเภทบันทึกไม่ถูกต้อง"], JSON_UNESCAPED_UNICODE);
    exit();
}
if (mb_strlen($topic) > 255) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "หัวข้อยาวเกิน 255 ตัวอักษร"], JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    $pdo = new Connect();
    $actor = adviseNotesActor($pdo, $advisor_user_id);

    // บันทึกได้เฉพาะอาจารย์ที่ปรึกษาของนักศึกษาคนนั้น
    if ($actor['role_id'] !== 2 || !adviseNotesIsMyAdvisee($pdo, $actor['faculty_id'], $studentId)) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "บันทึกคำปรึกษาได้เฉพาะนักศึกษาที่อยู่ในความดูแลของท่าน"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $stmt = $pdo->prepare("
        INSERT INTO advice_log (student_id, advisor_id, topic, log_type, advice_note)
        VALUES (:student_id, :advisor_id, :topic, :log_type, :summary)
    ");
    $stmt->execute([
        ':student_id' => $studentId,
        ':advisor_id' => $advisor_user_id,
        ':topic' => $topic,
        ':log_type' => $type,
        ':summary' => $summary,
    ]);

    logAudit($pdo, $advisor_user_id, 'create', 'advise_notes', "บันทึกการให้คำปรึกษานักศึกษารหัส {$studentId} (หัวข้อ: {$topic})");

    echo json_encode(["status" => "success", "message" => "บันทึกการให้คำปรึกษาเรียบร้อยแล้ว"], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('[AdviseNotes] save: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "ไม่สามารถบันทึกข้อมูลได้ กรุณาลองใหม่อีกครั้ง"], JSON_UNESCAPED_UNICODE);
}
