<?php
/**
 * ผลสอบใบประกอบวิชาชีพของนักศึกษา — ผู้ดูแลระบบเป็นผู้บันทึก
 *
 *   GET  ?student_id=...   ค่าปัจจุบัน
 *   POST (multipart)       student_id, license_first_attempt_passed, license_within_one_year_passed
 *                          + ไฟล์หลักฐาน license_first_attempt_evidence / license_within_one_year_evidence
 */
if (session_status() === PHP_SESSION_NONE) session_start();
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/audit_helper.php';
require_once __DIR__ . '/../../ProfilePage/student_license_helpers.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Unauthorized"], JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    $db = new Connect();

    $roleStmt = $db->prepare("SELECT role_id FROM users WHERE user_id = ? LIMIT 1");
    $roleStmt->execute([$_SESSION['user_id']]);
    if ((int)$roleStmt->fetchColumn() !== 1) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "เฉพาะผู้ดูแลระบบเท่านั้นที่บันทึกผลสอบใบประกอบวิชาชีพได้"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $studentId = trim((string)($method === 'GET' ? ($_GET['student_id'] ?? '') : ($_POST['student_id'] ?? '')));
    if ($studentId === '') {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "ไม่พบรหัสนักศึกษา"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    studentLicenseEnsureSchema($db);
    $current = studentLicenseCurrent($db, $studentId);
    if ($current === null) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "ไม่พบข้อมูลนักศึกษา"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    if ($method === 'POST') {
        $changed = studentLicenseApplyUpdate($db, $studentId, $current, $_POST);
        if ($changed) {
            logAudit($db, $_SESSION['user_id'], 'update', 'student_license', "ผู้ดูแลระบบบันทึกผลสอบใบประกอบวิชาชีพของนักศึกษารหัส {$studentId}");
        }
        $current = studentLicenseCurrent($db, $studentId);
    } elseif ($method !== 'GET') {
        http_response_code(405);
        echo json_encode(["status" => "error", "message" => "Method not allowed"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    echo json_encode([
        "status" => "success",
        "message" => $method === 'POST' ? "บันทึกผลสอบใบประกอบวิชาชีพเรียบร้อยแล้ว" : "",
        "data" => $current,
    ], JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('[StudentLicense] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "ไม่สามารถบันทึกข้อมูลได้ กรุณาลองใหม่อีกครั้ง"], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    // ข้อความจากตัวตรวจไฟล์หลักฐาน (ขนาด/ชนิดไฟล์) เป็นภาษาไทยที่ผู้ใช้อ่านได้ ส่งกลับได้
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
