<?php
/**
 * อาจารย์ประจำวิชา / อาจารย์ผู้ช่วยสอน และชั่วโมงสอนของแต่ละรายวิชา
 *
 * เก็บในตาราง curriculum_subject_meta (แถวละ 1 รายวิชาต่อหลักสูตร)
 *   instructor_id    อาจารย์ประจำวิชา (คอลัมน์เดิม)
 *   instructor_hours ชั่วโมงสอนของอาจารย์ประจำวิชา
 *   assistant_id     อาจารย์ผู้ช่วยสอน
 *   assistant_hours  ชั่วโมงสอนของอาจารย์ผู้ช่วยสอน
 */

require_once __DIR__ . '/../../../config/active_curriculum.php';
require_once __DIR__ . '/../CLOPage/curriculum_repository.php';

const TEACHING_HOURS_MAX = 999;

/**
 * เพิ่มคอลัมน์ใหม่ถ้ายังไม่มี (ฐานข้อมูลเดิมยังไม่มี)
 * ห้ามเรียกระหว่าง transaction: ALTER TABLE ทำให้ MySQL commit ทันที
 */
function teachingAssignmentsEnsureSchema(PDO $db): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $columns = [
        'instructor_hours' => "ALTER TABLE curriculum_subject_meta ADD COLUMN instructor_hours DECIMAL(5,1) NULL DEFAULT NULL COMMENT 'ชั่วโมงสอนของอาจารย์ประจำวิชา' AFTER instructor_id",
        'assistant_id'     => "ALTER TABLE curriculum_subject_meta ADD COLUMN assistant_id VARCHAR(32) NULL DEFAULT NULL COMMENT 'อาจารย์ผู้ช่วยสอน (faculty_id)' AFTER instructor_hours",
        'assistant_hours'  => "ALTER TABLE curriculum_subject_meta ADD COLUMN assistant_hours DECIMAL(5,1) NULL DEFAULT NULL COMMENT 'ชั่วโมงสอนของอาจารย์ผู้ช่วยสอน' AFTER assistant_id",
    ];
    $check = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'curriculum_subject_meta' AND COLUMN_NAME = ?");
    foreach ($columns as $column => $alter) {
        $check->execute([$column]);
        if ((int)$check->fetchColumn() === 0) {
            $db->exec($alter);
        }
    }
    $ready = true;
}

/** ชั่วโมงจากหน้าเว็บ: ว่าง = null, ต้องเป็นตัวเลข 0.5–999 (ทีละครึ่งชั่วโมง) */
function teachingParseHours($value, string $label): ?float
{
    if ($value === null || trim((string)$value) === '') {
        return null;
    }
    if (!is_numeric($value)) {
        throw new InvalidArgumentException("ชั่วโมงสอนของ{$label}ต้องเป็นตัวเลข");
    }
    $hours = round((float)$value, 1);
    if ($hours <= 0 || $hours > TEACHING_HOURS_MAX || fmod($hours * 2, 1.0) != 0.0) {
        throw new InvalidArgumentException("ชั่วโมงสอนของ{$label}ต้องอยู่ระหว่าง 0.5–" . TEACHING_HOURS_MAX . " ชั่วโมง (ทีละครึ่งชั่วโมง)");
    }
    return $hours;
}

/** ข้อมูลผู้สอนของทุกรายวิชาในหลักสูตรที่ใช้งาน: [subject_code => [instructor_id, instructor_hours, assistant_id, assistant_hours]] */
function teachingAssignmentMap(PDO $db, int $frameworkId): array
{
    $stmt = $db->prepare('SELECT subject_code, instructor_id, instructor_hours, assistant_id, assistant_hours
                          FROM curriculum_subject_meta WHERE framework_id = :fid');
    $stmt->execute([':fid' => $frameworkId]);
    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $map[(string)$row['subject_code']] = $row;
    }
    return $map;
}

/** ชื่อและหน่วยกิตของรายวิชา (ตามหลักสูตรที่ใช้งาน ถ้าไม่มีใช้ตาราง subject) */
function teachingSubjectInfo(PDO $db): array
{
    // ตาราง subject เป็นค่าตั้งต้น แล้วทับด้วยชื่อตามหลักสูตรที่ใช้งาน
    // (วิชาที่ถูกมอบหมายไว้แต่ไม่อยู่ในหลักสูตรปัจจุบันจะยังแสดงชื่อได้)
    $info = [];
    foreach ($db->query('SELECT subject_code, subject_name_th, credit FROM subject') as $s) {
        $info[(string)$s['subject_code']] = ['name' => (string)$s['subject_name_th'], 'credits' => $s['credit']];
    }
    foreach (activeCurriculumSubjects($db) ?? [] as $s) {
        $info[(string)$s['subject_code']] = ['name' => (string)$s['subject_name'], 'credits' => $s['credit']];
    }
    return $info;
}

/**
 * รายวิชาที่อาจารย์ท่านนี้สอน (เป็นได้ทั้งอาจารย์ประจำวิชาและผู้ช่วยสอน)
 * @return array<int, array{subject_code:string, subject_name:string, credits:mixed, role:string, role_label:string, hours:?float}>
 */
function teachingAssignmentsForFaculty(PDO $db, string $facultyId): array
{
    $frameworkId = getActiveFrameworkId($db);
    if (!$frameworkId || $facultyId === '') {
        return [];
    }
    teachingAssignmentsEnsureSchema($db);

    $stmt = $db->prepare('SELECT subject_code, instructor_id, instructor_hours, assistant_id, assistant_hours
                          FROM curriculum_subject_meta
                          WHERE framework_id = :fid AND (instructor_id = :iid OR assistant_id = :aid)
                          ORDER BY subject_code');
    $stmt->execute([':fid' => $frameworkId, ':iid' => $facultyId, ':aid' => $facultyId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        return [];
    }

    $info = teachingSubjectInfo($db);
    $out = [];
    foreach ($rows as $row) {
        $code = (string)$row['subject_code'];
        foreach ([['instructor', 'อาจารย์ประจำวิชา'], ['assistant', 'อาจารย์ผู้ช่วยสอน']] as [$role, $label]) {
            if ((string)$row["{$role}_id"] !== $facultyId) {
                continue;
            }
            $out[] = [
                'subject_code' => $code,
                'subject_name' => $info[$code]['name'] ?? $code,
                'credits'      => $info[$code]['credits'] ?? null,
                'role'         => $role,
                'role_label'   => $label,
                'hours'        => $row["{$role}_hours"] !== null ? (float)$row["{$role}_hours"] : null,
            ];
        }
    }
    return $out;
}
