<?php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Access-Control-Allow-Origin: ' . (in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['http://localhost:5173', 'http://127.0.0.1:5173'], true) ? ($_SERVER['HTTP_ORIGIN'] ?? '') : 'http://localhost:5173'));
header('Vary: Origin');
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Unauthorized"]);
    exit();
}
$advisor_user_id = $_SESSION['user_id'];

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/advise_notes_helpers.php';

try {
    // ใช้การเชื่อมต่อกลาง (อ่านชื่อฐานข้อมูล/รหัสผ่านจาก config) เดิมเขียนค่าตายตัวไว้
    // ทำให้บนเครื่อง hosting ที่ชื่อฐานข้อมูลต่างออกไปเชื่อมต่อไม่ได้
    $pdo = new Connect();

    // 1. ดึง role ของผู้ใช้
    $actor = adviseNotesActor($pdo, $advisor_user_id);
    $roleId = $actor['role_id'];
    $facultyId = $actor['faculty_id'];

    // 2. Admin หรือคณบดี (อาจารย์ที่มีตำแหน่งคณบดี) ดูได้ทั้งหมด
    // อาจารย์ทั่วไปดูได้เฉพาะนักศึกษาที่อยู่ในความดูแลตอนนี้
    // (ตาราง student_advisor_mapping ไม่มีคอลัมน์ status แล้ว — ใช้ advisor_type แทน)
    if ($actor['is_admin'] || $actor['is_dean']) {
        $sql = "SELECT
                    a.advice_id as id,
                    s.student_id as studentId,
                    CONCAT(IFNULL(s.title,''), s.first_name_th, ' ', s.last_name_th) as studentName,
                    DATE_FORMAT(a.created_at, '%Y-%m-%d') as date,
                    a.topic,
                    a.log_type as type,
                    a.advice_note as summary
                FROM advice_log a
                JOIN student s ON a.student_id = s.student_id
                ORDER BY a.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    } else {
        [$adviseeSql, $adviseeParams] = adviseNotesAdviseeCondition('a.student_id');
        $sql = "SELECT
                    a.advice_id as id,
                    s.student_id as studentId,
                    CONCAT(IFNULL(s.title,''), s.first_name_th, ' ', s.last_name_th) as studentName,
                    DATE_FORMAT(a.created_at, '%Y-%m-%d') as date,
                    a.topic,
                    a.log_type as type,
                    a.advice_note as summary
                FROM advice_log a
                JOIN student s ON a.student_id = s.student_id
                WHERE {$adviseeSql}
                ORDER BY a.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($adviseeParams + [':advisor_faculty_id' => $facultyId]);
    }
    
    $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $currentMonth = date('Y-m');
    $stats = ["total" => count($notes), "thisMonth" => 0, "warning" => 0, "critical" => 0];
    
    foreach ($notes as &$note) {
        if (substr((string)$note['date'], 0, 7) === $currentMonth) $stats["thisMonth"]++;
        if ($note['type'] === 'warning') $stats["warning"]++;
        if ($note['type'] === 'critical') $stats["critical"]++;
        
        // ถ้าระดับสิทธิ์เป็น Admin (1) ให้เซ็นเซอร์ข้อมูลส่วนตัว/วิกฤต
        if ($roleId === 1 && in_array($note['type'], ['critical', 'personal'])) {
            $note['topic'] = '*** ข้อมูลถูกปกปิด ***';
            $note['summary'] = 'ข้อมูลถูกปกปิด (เข้าถึงได้เฉพาะอาจารย์ที่ปรึกษาปัจจุบันและคณบดีเท่านั้น)';
        }
    }

    echo json_encode(["status" => "success", "data" => ["notes" => $notes, "stats" => $stats]], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('[AdviseNotes] get notes: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "ไม่สามารถโหลดประวัติการให้คำปรึกษาได้"], JSON_UNESCAPED_UNICODE);
}
