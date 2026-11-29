<?php
/**
 * ตัวช่วยร่วมของหน้า "บันทึกการให้คำปรึกษา"
 *
 * ใช้ตาราง student_advisor_mapping แบบเดียวกับหน้า "มอบหมายนักศึกษา" ของผู้ดูแลระบบ
 * (แยกประเภทด้วย advisor_type ไม่มีคอลัมน์ status แล้ว)
 */

require_once __DIR__ . '/../../Admin/AssignStudents/assign_students_helpers.php';

const ADVISE_NOTE_TYPES = ['academic', 'personal', 'warning', 'critical'];

/**
 * ข้อมูลผู้ใช้ที่ล็อกอินอยู่
 * @return array{role_id:int, faculty_id:string, is_admin:bool, is_dean:bool}
 */
function adviseNotesActor(PDO $db, $userId): array
{
    $stmt = $db->prepare("
        SELECT u.role_id, u.username,
               EXISTS (
                   SELECT 1 FROM user_position up
                   WHERE up.user_id = u.user_id AND up.position_id = 1
               ) AS is_dean
        FROM users u
        WHERE u.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $roleId = (int)($row['role_id'] ?? 0);
    return [
        'role_id'    => $roleId,
        'faculty_id' => (string)($row['username'] ?? ''),
        'is_admin'   => $roleId === 1,
        'is_dean'    => $roleId === 2 && (int)($row['is_dean'] ?? 0) === 1,
    ];
}

/** เงื่อนไข SQL "นักศึกษาที่อยู่ในความดูแล (อาจารย์ที่ปรึกษา) ของอาจารย์คนนี้" */
function adviseNotesAdviseeCondition(string $studentColumn): array
{
    [$typeSql, $typeParams] = assignStudentsTypeCondition(assignStudentsResolveType('advisor'), 'sam', 'adv');
    $sql = "{$studentColumn} IN (
                SELECT sam.student_id FROM student_advisor_mapping sam
                WHERE sam.faculty_id = :advisor_faculty_id AND {$typeSql}
            )";
    return [$sql, $typeParams];
}

function adviseNotesIsMyAdvisee(PDO $db, string $facultyId, string $studentId): bool
{
    [$sql, $params] = adviseNotesAdviseeCondition(':student_id');
    $stmt = $db->prepare("SELECT {$sql}");
    $stmt->execute($params + [':advisor_faculty_id' => $facultyId, ':student_id' => $studentId]);
    return (bool)$stmt->fetchColumn();
}
