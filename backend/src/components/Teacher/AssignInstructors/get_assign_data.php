<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/active_curriculum.php';
require_once __DIR__ . '/../CLOPage/curriculum_repository.php';
require_once __DIR__ . '/subject_term_helpers.php';
require_once __DIR__ . '/teaching_assignment_helpers.php';

header('Access-Control-Allow-Origin: ' . (in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['http://localhost:5173', 'http://127.0.0.1:5173'], true) ? ($_SERVER['HTTP_ORIGIN'] ?? '') : 'http://localhost:5173'));
header('Vary: Origin');
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed"], JSON_UNESCAPED_UNICODE);
    exit();
}

// รายชื่ออาจารย์ทั้งคณะ ต้องล็อกอินก่อน (เดิมเปิดให้ทุกคนเรียกได้)
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Unauthorized"], JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    $db = new Connect();
    if (!teachingAssignmentsCanManage($db, (int)$_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "ไม่มีสิทธิ์ดูข้อมูลการมอบหมายอาจารย์ผู้สอน"], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 1. ดึงรายชื่ออาจารย์ทั้งหมดมาทำ Lookup
    $sql_faculty = "SELECT faculty_id as id, CONCAT(IFNULL(title,''), ' ', first_name_th, ' ', last_name_th) as name FROM faculty";
    $stmt_faculty = $db->query($sql_faculty);
    $faculties = $stmt_faculty->fetchAll(PDO::FETCH_ASSOC);

    $facultyMap = [];
    foreach ($faculties as $f) {
        $facultyMap[$f['id']] = $f['name'];
    }

    // 2. ดึงจำนวนนักศึกษา (ครอบ Try-Catch กันเหนียวเผื่อตาราง enrollment ยังไม่ได้สร้าง)
    $enrollment = [];
    try {
        $sql_enrollment = "SELECT subject_id, COUNT(*) as std_count FROM enrollment GROUP BY subject_id";
        $stmt_enrollment = $db->query($sql_enrollment);
        while ($row = $stmt_enrollment->fetch(PDO::FETCH_ASSOC)) {
            $enrollment[$row['subject_id']] = $row['std_count'];
        }
    } catch (Exception $e) {
        // หากไม่มีตาราง ให้ข้ามไปใช้ตัวเลขสุ่มจำลอง
    }

    if (empty($enrollment)) {
        $sql_all_subjects = "SELECT subject_id FROM subject";
        foreach ($db->query($sql_all_subjects)->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            $enrollment[$sid] = rand(10, 25);
        }
    }

    // 3. instructor assignments from relational tables (fallback JSON)
    $frameworkId = getActiveFrameworkId($db);
    $instructorMap = [];
    $assignmentMap = [];   // ชั่วโมงสอน + อาจารย์ผู้ช่วยสอน (มีเฉพาะข้อมูลแบบตาราง)
    if ($frameworkId && curriculumTablesReady($db) && curriculumHasRelationalData($db, $frameworkId)) {
        $instructorMap = getSubjectInstructorMap($db, $frameworkId);
        if (teachingAssignmentsSchemaReady($db)) {
            $assignmentMap = teachingAssignmentMap($db, $frameworkId);
        }
    } else {
        $mappingData = loadActiveMappingData($db);
        foreach ($mappingData['subject_mappings'] ?? [] as $subjCode => $data) {
            if (!empty($data['instructor_id'])) {
                $instructorMap[$subjCode] = $data['instructor_id'];
            }
        }
    }

    // 4. รายวิชา — ตามหลักสูตรที่ใช้งานในระบบ (ตั้งค่าที่หน้า "จัดการหลักสูตร")
    //    ถ้ายังไม่มีหลักสูตรในระบบ ใช้รายวิชาทั้งหมดจากตาราง subject แบบเดิม
    $curriculumSubjects = activeCurriculumSubjects($db);
    if ($curriculumSubjects !== null) {
        $subjects = array_map(static fn(array $subject): array => [
            'subject_id' => $subject['subject_id'],
            'subject_code' => $subject['subject_code'],
            'subject_name_th' => $subject['subject_name'],
            'credit' => $subject['credit'],
        ], $curriculumSubjects);
    } else {
        $sql_subject = "SELECT subject_id, subject_code, subject_name_th, credit FROM subject WHERE is_active = 1 ORDER BY subject_code ASC";
        $subjects = $db->query($sql_subject)->fetchAll(PDO::FETCH_ASSOC);
    }

    // จำนวนวิชาของอาจารย์แต่ละคน นับเฉพาะวิชาที่แสดงในหน้านี้
    $listedCodes = array_fill_keys(array_map(static fn(array $s): string => mb_strtolower((string)$s['subject_code']), $subjects), true);
    $instructorCourseCounts = [];
    foreach ($instructorMap as $code => $fid) {
        if (!empty($fid) && isset($listedCodes[mb_strtolower((string)$code)])) {
            $instructorCourseCounts[$fid] = ($instructorCourseCounts[$fid] ?? 0) + 1;
        }
    }

    $courseList = [];
    foreach ($subjects as $s) {
        $code = $s['subject_code'];
        $instructorId = $instructorMap[$code] ?? null;
        $instructorName = $instructorId ? ($facultyMap[$instructorId] ?? 'ไม่ทราบชื่ออาจารย์') : null;
        $assignment = $assignmentMap[$code] ?? [];
        $assistantId = $assignment['assistant_id'] ?? null;

        $courseList[] = [
            "id" => $code,
            "code" => $code,
            "name" => $s['subject_name_th'],
            "credits" => (int)$s['credit'],
            // วิชาที่มีเฉพาะในหลักสูตรยังไม่มีข้อมูลลงทะเบียน
            "students" => $s['subject_id'] !== null ? ($enrollment[$s['subject_id']] ?? 0) : 0,
            "instructor_id" => (string)$instructorId,
            "instructor" => $instructorName,
            "instructor_hours" => isset($assignment['instructor_hours']) ? (float)$assignment['instructor_hours'] : null,
            "assistant_id" => (string)$assistantId,
            "assistant" => $assistantId ? ($facultyMap[$assistantId] ?? 'ไม่ทราบชื่ออาจารย์') : null,
            "assistant_hours" => isset($assignment['assistant_hours']) ? (float)$assignment['assistant_hours'] : null,
        ];
    }

    $instructorList = [];
    foreach ($faculties as $f) {
        $instructorList[] = [
            "id" => (string)$f['id'],
            "name" => $f['name'],
            "courses_count" => $instructorCourseCounts[$f['id']] ?? 0
        ];
    }

    echo json_encode([
        "status" => "success",
        "data" => [
            "courses" => $courseList,
            "instructors" => $instructorList,
            // หลักสูตรที่ใช้งานในระบบ (null = ยังไม่มีหลักสูตร)
            "curriculum" => activeCurriculumCycle($db),
        ]
    ]);

} catch (Exception $e) {
    error_log('[AssignInstructors] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "ไม่สามารถดึงข้อมูลได้ กรุณาลองใหม่อีกครั้ง"], JSON_UNESCAPED_UNICODE);
}
?>
