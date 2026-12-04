<?php

// เริ่ม session หากยังไม่ได้เริ่ม เพื่อดึงค่าจากตอน Login
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/config.php';

$db = new Connect();

// 1. ตรวจสอบและดึง user_id จาก Session (ถ้าไม่มีให้เด้ง Error 401)
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Unauthorized: กรุณาเข้าสู่ระบบ"]);
    exit;
}

$user_id = $_SESSION['user_id'];

// position_id → section_title ที่ต้องดันขึ้นก่อน
$positionSectionMap = [
    1 => 'การบริหารคณะ',
    2 => 'การจัดการเรียนการสอน',
    3 => 'งานที่ปรึกษา',
    4 => 'งานปฏิบัติการ',
    5 => 'งานหลักสูตร',
    6 => 'โครงการ คณะ',
    7 => 'จัดการระบบ',
    8 => 'เมนูหลัก', // student menus ที่ section_title เป็น NULL
    9 => 'งานวิจัย',
];

// ดึง Role ID ขึ้นมาก่อนเพื่อเช็คสิทธิ์แทรกเมนู (1 = Admin, 2 = Teacher)
$roleStmt = $db->prepare("SELECT role_id FROM users WHERE user_id = :user_id LIMIT 1");
$roleStmt->execute([':user_id' => $user_id]);
$roleId = (int)($roleStmt->fetchColumn() ?: 0);

// ตำแหน่งที่ใช้เป็นสิทธิ์ตั้งต้นของแต่ละ role (ชุดเดียวกับ fallback ใน Auth/login.php)
// - Admin ได้เมนูของตำแหน่ง "เลขา" เสมอ เพราะหน้า "มอบบทบาท" ลบตำแหน่งทั้งหมดออกตอนตั้งเป็น Admin
//   ถ้าไม่เติมให้ Admin คนใหม่จะไม่มีเมนูจัดการระบบเลย
// - อาจารย์/นักศึกษาที่ยังไม่ถูกกำหนดตำแหน่ง ได้เมนูของตำแหน่งตั้งต้นตาม role
$hasPositionStmt = $db->prepare("SELECT 1 FROM user_position WHERE user_id = :user_id LIMIT 1");
$hasPositionStmt->execute([':user_id' => $user_id]);
$hasPosition = (bool)$hasPositionStmt->fetchColumn();

$fallbackPositionName = null;
if ($roleId === 1) {
    $fallbackPositionName = 'เลขา';
} elseif (!$hasPosition) {
    $fallbackPositionName = [2 => 'อาจารย์ประจำ', 3 => 'นักศึกษา'][$roleId] ?? null;
}

// 2. SQL Query ดึงเมนูตามระบบสิทธิ์
$sql = "SELECT m.* FROM system_sidebar_menus m 
        WHERE m.is_active = 1
        AND m.url NOT IN ('roles-management', 'approvals', 'grades', 'performance', 'import-data', 'project-docs', 'project-links', 'my-courses', 'students', 'students-info', 'advisor-notifications', 'advise-notes', 'course-report', 'plo-ylo-report', 'program-reports', 'transfer-requests')
        AND (m.permission_required IN (
            SELECT p.permission_name FROM permissions p
            JOIN position_permission pp ON p.permission_id = pp.permission_id
            JOIN user_position up ON pp.position_id = up.position_id
            WHERE up.user_id = :user_id
            UNION
            SELECT p2.permission_name FROM permissions p2
            JOIN position_permission pp2 ON p2.permission_id = pp2.permission_id
            JOIN position pos2 ON pos2.position_id = pp2.position_id
            WHERE pos2.position_name = :fallback_position
        ) OR m.permission_required IS NULL)
        ORDER BY
            CASE
                WHEN m.section_title = 'การจัดการเรียนการสอน' AND m.url = 'courses' THEN 0
                ELSE 1
            END,
            m.menu_id ASC";

$stmt = $db->prepare($sql);
$stmt->execute([
    ':user_id' => $user_id,
    ':fallback_position' => $fallbackPositionName,
]);
$menu_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sections = [];
$projectWorkloadMenuAdded = false;
foreach ($menu_items as $item) {
    if (in_array($item['url'], ['dean-academic-service-workload', 'dean-culture-workload'], true)) {
        if ($projectWorkloadMenuAdded) {
            continue;
        }
        $item['title'] = 'ภาระงานโครงการ';
        $item['url'] = 'dean-project-workload';
        $item['icon'] = 'FolderKanban';
        $projectWorkloadMenuAdded = true;
    }
    $sectionName = $item['section_title'] ?? 'เมนูหลัก';
    if ($sectionName === '' || $sectionName === null) {
        $sectionName = 'เมนูหลัก';
    }
    if (!isset($sections[$sectionName])) {
        $sections[$sectionName] = [
            'sectionTitle' => $sectionName,
            'items' => []
        ];
    }

    $sections[$sectionName]['items'][] = [
        'title' => $item['title'],
        'url'   => $item['url'],
        'icon'  => $item['icon']
    ];
}

// Admin จัดการคลังเอกสารได้ แต่บางฐานข้อมูลยังไม่มีเมนูนี้ผูกกับสิทธิ์ Admin
if ($roleId === 1) {
    $hasDocumentsMenu = false;
    foreach ($sections as $section) {
        foreach ($section['items'] as $menuItem) {
            if ($menuItem['url'] === 'documents') {
                $hasDocumentsMenu = true;
                break 2;
            }
        }
    }
    if (!$hasDocumentsMenu) {
        $sections['งานหลักสูตร'] ??= ['sectionTitle' => 'งานหลักสูตร', 'items' => []];
        $sections['งานหลักสูตร']['items'][] = [
            'title' => 'คลังเอกสาร มคอ.',
            'url' => 'documents',
            'icon' => 'Files',
        ];
    }
}

// 3. อ่านตำแหน่งของ user (primary ก่อน) เพื่อเรียง section
$posStmt = $db->prepare("
    SELECT position_id, is_primary
    FROM user_position
    WHERE user_id = :user_id
    ORDER BY is_primary DESC, user_position_id ASC
");
$posStmt->execute([':user_id' => $user_id]);
$userPositions = $posStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$roleStmt = $db->prepare("SELECT role_id FROM users WHERE user_id = :user_id LIMIT 1");
$roleStmt->execute([':user_id' => $user_id]);
$roleId = (int)($roleStmt->fetchColumn() ?: 0);

if (empty($userPositions) && $roleId === 3) {
    $userPositions[] = ['position_id' => 8, 'is_primary' => 1];
}

$prioritySections = [];
foreach ($userPositions as $row) {
    $pid = (int)($row['position_id'] ?? 0);
    if (!isset($positionSectionMap[$pid])) {
        continue;
    }
    $sectionTitle = $positionSectionMap[$pid];
    if (!in_array($sectionTitle, $prioritySections, true)) {
        $prioritySections[] = $sectionTitle;
    }
}

// Admin ที่ไม่มี user_position → ดัน "จัดการระบบ" ขึ้นก่อน
if (empty($prioritySections)) {
    if ($roleId === 1) {
        $prioritySections[] = 'จัดการระบบ';
    }
}

// 4. เรียง section: priority ก่อน → อื่นๆ ตามลำดับเดิม → ระบบทั่วไป ท้ายสุด
$ordered = [];
foreach ($prioritySections as $title) {
    if (isset($sections[$title])) {
        $ordered[$title] = $sections[$title];
        unset($sections[$title]);
    }
}

$generalKey = 'ระบบทั่วไป';
$generalSection = $sections[$generalKey] ?? null;
unset($sections[$generalKey]);

foreach ($sections as $title => $section) {
    $ordered[$title] = $section;
}

if ($generalSection !== null) {
    $ordered[$generalKey] = $generalSection;
}

echo json_encode(array_values($ordered), JSON_UNESCAPED_UNICODE);
exit;
