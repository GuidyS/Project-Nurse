<?php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Access-Control-Allow-Origin: ' . (in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['http://localhost:5173', 'http://127.0.0.1:5173'], true) ? ($_SERVER['HTTP_ORIGIN'] ?? '') : 'http://localhost:5173'));
header('Vary: Origin');
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

require_once __DIR__ . '/../../middlewares/auth_middleware.php';
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/advise_notes_helpers.php';

try {
    // ใช้การเชื่อมต่อกลาง (อ่านชื่อฐานข้อมูล/รหัสผ่านจาก config) เดิมเขียนค่าตายตัวไว้
    // ทำให้บนเครื่อง hosting ที่ชื่อฐานข้อมูลต่างออกไปเชื่อมต่อไม่ได้
    $pdo = new Connect();
    $actor = adviseNotesActor($pdo, $_SESSION['user_id']);

    // รายชื่อสำหรับเลือกตอนเพิ่มบันทึก = นักศึกษาในความดูแลของอาจารย์คนนี้เท่านั้น
    // (เดิมถ้ายังไม่มีนักศึกษาในความดูแล จะดึงนักศึกษาทั้งคณะมาให้เลือก ทำให้บันทึกให้ใครก็ได้)
    [$adviseeSql, $adviseeParams] = adviseNotesAdviseeCondition('s.student_id');
    $stmt = $pdo->prepare("
        SELECT s.student_id AS id,
               CONCAT(IFNULL(s.title,''), s.first_name_th, ' ', s.last_name_th) AS name
        FROM student s
        WHERE {$adviseeSql}
        ORDER BY s.student_id ASC
    ");
    $stmt->execute($adviseeParams + [':advisor_faculty_id' => $actor['faculty_id']]);

    echo json_encode(["status" => "success", "data" => $stmt->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('[AdviseNotes] get students: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "ไม่สามารถโหลดรายชื่อนักศึกษาได้"], JSON_UNESCAPED_UNICODE);
}
