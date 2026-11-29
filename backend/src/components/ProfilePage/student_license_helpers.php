<?php
/**
 * ผลสอบใบประกอบวิชาชีพของนักศึกษา
 *
 * ผู้ดูแลระบบเป็นผู้บันทึกให้ (หน้า "จัดการข้อมูลผู้ใช้") ส่วนนักศึกษาดูได้อย่างเดียว
 * ฟังก์ชันชุดนี้ย้ายมาจาก get_profile.php แบบตรงตัว เพื่อให้ endpoint ของผู้ดูแลระบบใช้ร่วมได้
 */

const STUDENT_LICENSE_EVIDENCE_MAX_BYTES = 5 * 1024 * 1024;
const STUDENT_LICENSE_EVIDENCE_MIME_EXTENSIONS = [
    'application/pdf' => 'pdf',
    'application/x-pdf' => 'pdf',
    'application/octet-stream' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
];

function studentLicenseEnsureSchema(PDO $db): void
{
    $columns = [
        'license_first_attempt_passed' => "ALTER TABLE student ADD COLUMN license_first_attempt_passed TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'ผ่านสอบใบประกอบวิชาชีพครั้งแรก'",
        'license_first_attempt_passed_at' => "ALTER TABLE student ADD COLUMN license_first_attempt_passed_at DATETIME DEFAULT NULL COMMENT 'วันที่บันทึกว่าผ่านสอบใบประกอบวิชาชีพครั้งแรก'",
        'license_first_attempt_evidence_path' => "ALTER TABLE student ADD COLUMN license_first_attempt_evidence_path VARCHAR(255) DEFAULT NULL COMMENT 'ไฟล์หลักฐานผ่านสอบใบประกอบวิชาชีพครั้งแรก'",
        'license_first_attempt_evidence_name' => "ALTER TABLE student ADD COLUMN license_first_attempt_evidence_name VARCHAR(255) DEFAULT NULL COMMENT 'ชื่อไฟล์หลักฐานผ่านสอบใบประกอบวิชาชีพครั้งแรก'",
        'license_within_one_year_passed' => "ALTER TABLE student ADD COLUMN license_within_one_year_passed TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'ผ่านสอบใบประกอบวิชาชีพภายใน 1 ปี'",
        'license_within_one_year_passed_at' => "ALTER TABLE student ADD COLUMN license_within_one_year_passed_at DATETIME DEFAULT NULL COMMENT 'วันที่บันทึกว่าผ่านสอบใบประกอบวิชาชีพภายใน 1 ปี'",
        'license_within_one_year_evidence_path' => "ALTER TABLE student ADD COLUMN license_within_one_year_evidence_path VARCHAR(255) DEFAULT NULL COMMENT 'ไฟล์หลักฐานผ่านสอบใบประกอบวิชาชีพภายใน 1 ปี'",
        'license_within_one_year_evidence_name' => "ALTER TABLE student ADD COLUMN license_within_one_year_evidence_name VARCHAR(255) DEFAULT NULL COMMENT 'ชื่อไฟล์หลักฐานผ่านสอบใบประกอบวิชาชีพภายใน 1 ปี'",
    ];

    foreach ($columns as $column => $alterSql) {
        $stmt = $db->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'student'
              AND COLUMN_NAME = :column
        ");
        $stmt->execute([':column' => $column]);
        if ((int)$stmt->fetchColumn() === 0) {
            $db->exec($alterSql);
        }
    }
}

function studentLicenseBool($value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    $normalized = strtolower(trim((string)$value));
    return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
}

function studentLicenseUploadedFile(string $fieldName): ?array
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }
    $file = $_FILES[$fieldName];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    return $file;
}

function studentLicenseSaveEvidence(array $file, string $studentId, string $prefix): array
{
    $uploadErrors = [
        UPLOAD_ERR_INI_SIZE => "ไฟล์หลักฐานใหญ่เกิน upload_max_filesize ของ PHP",
        UPLOAD_ERR_FORM_SIZE => "ไฟล์หลักฐานใหญ่เกินขนาดที่ฟอร์มกำหนด",
        UPLOAD_ERR_PARTIAL => "ไฟล์หลักฐานอัปโหลดมาไม่ครบ",
        UPLOAD_ERR_NO_TMP_DIR => "ไม่พบ temporary upload directory",
        UPLOAD_ERR_CANT_WRITE => "ไม่สามารถเขียนไฟล์หลักฐานลง disk ได้",
        UPLOAD_ERR_EXTENSION => "PHP extension หยุดการอัปโหลดหลักฐาน",
    ];

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new Exception($uploadErrors[$file['error'] ?? UPLOAD_ERR_NO_FILE] ?? "อัปโหลดไฟล์หลักฐานไม่สำเร็จ");
    }

    if (($file['size'] ?? 0) > STUDENT_LICENSE_EVIDENCE_MAX_BYTES) {
        throw new Exception("ไฟล์หลักฐานต้องมีขนาดไม่เกิน 5 MB");
    }

    $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $mime = mime_content_type($file['tmp_name']) ?: '';
    $allowedExtension = STUDENT_LICENSE_EVIDENCE_MIME_EXTENSIONS[$mime] ?? null;
    if ($allowedExtension === null || !in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
        throw new Exception("รองรับหลักฐานเฉพาะไฟล์ PDF, JPG หรือ PNG");
    }
    if ($extension === 'jpeg') {
        $extension = 'jpg';
    }
    if ($allowedExtension !== $extension && !($allowedExtension === 'jpg' && $extension === 'jpeg')) {
        throw new Exception("ชนิดไฟล์หลักฐานไม่ตรงกับนามสกุลไฟล์");
    }

    $safeOwner = preg_replace('/[^A-Za-z0-9_-]/', '_', $studentId);
    $relativeDir = 'uploads/user-documents/' . $safeOwner;
    $absoluteDir = __DIR__ . '/../../' . $relativeDir;
    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true)) {
        throw new Exception("ไม่สามารถสร้างโฟลเดอร์เก็บหลักฐานได้");
    }

    $fileName = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $targetPath = $absoluteDir . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        throw new Exception("ไม่สามารถบันทึกไฟล์หลักฐานได้");
    }

    $rawOriginalName = basename((string)$file['name']);
    $originalName = function_exists('mb_substr') ? mb_substr($rawOriginalName, 0, 255) : substr($rawOriginalName, 0, 255);
    return [
        'path' => $relativeDir . '/' . $fileName,
        'name' => $originalName !== '' ? $originalName : $fileName,
    ];
}


/** ค่าปัจจุบันของผลสอบใบประกอบวิชาชีพ (null = ไม่พบนักศึกษา) */
function studentLicenseCurrent(PDO $db, string $studentId): ?array
{
    $stmt = $db->prepare("
        SELECT
            license_first_attempt_passed,
            license_first_attempt_passed_at,
            license_first_attempt_evidence_path,
            license_first_attempt_evidence_name,
            license_within_one_year_passed,
            license_within_one_year_passed_at,
            license_within_one_year_evidence_path,
            license_within_one_year_evidence_name
        FROM student
        WHERE student_id = :student_id
        LIMIT 1
    ");
    $stmt->execute([':student_id' => $studentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * บันทึกผลสอบใบประกอบวิชาชีพของนักศึกษา 1 คน (กติกาเดิมของระบบ: ติ๊กผ่านแล้วต้องมีหลักฐาน)
 *
 * @param array $input ค่า license_first_attempt_passed / license_within_one_year_passed
 *                     ไฟล์หลักฐานอ่านจาก $_FILES ชื่อ license_first_attempt_evidence / license_within_one_year_evidence
 * @return bool true = มีการเปลี่ยนแปลง
 * @throws InvalidArgumentException ข้อมูลไม่ครบ (ให้ตอบ 400)
 */
function studentLicenseApplyUpdate(PDO $db, string $studentId, array $current, array $input): bool
{
    $licenseFirstPassed = array_key_exists('license_first_attempt_passed', $input)
        ? studentLicenseBool($input['license_first_attempt_passed'])
        : (int)($current['license_first_attempt_passed'] ?? 0) === 1;
    $licenseWithinYearPassed = array_key_exists('license_within_one_year_passed', $input)
        ? studentLicenseBool($input['license_within_one_year_passed'])
        : (int)($current['license_within_one_year_passed'] ?? 0) === 1;

    $licenseFirstFile = studentLicenseUploadedFile('license_first_attempt_evidence');
    $licenseWithinYearFile = studentLicenseUploadedFile('license_within_one_year_evidence');

    $licenseFirstPath = $licenseFirstPassed ? ($current['license_first_attempt_evidence_path'] ?? null) : null;
    $licenseFirstName = $licenseFirstPassed ? ($current['license_first_attempt_evidence_name'] ?? null) : null;
    $licenseWithinYearPath = $licenseWithinYearPassed ? ($current['license_within_one_year_evidence_path'] ?? null) : null;
    $licenseWithinYearName = $licenseWithinYearPassed ? ($current['license_within_one_year_evidence_name'] ?? null) : null;

    // ตรวจให้ครบก่อนบันทึกไฟล์ใด ๆ ลงดิสก์
    if ($licenseFirstPassed && empty($licenseFirstPath) && $licenseFirstFile === null) {
        throw new InvalidArgumentException("กรุณาแนบหลักฐานการผ่านใบประกอบวิชาชีพครั้งแรก");
    }
    if ($licenseWithinYearPassed && empty($licenseWithinYearPath) && $licenseWithinYearFile === null) {
        throw new InvalidArgumentException("กรุณาแนบหลักฐานการผ่านใบประกอบวิชาชีพภายใน 1 ปี");
    }

    if ($licenseFirstPassed && $licenseFirstFile !== null) {
        $saved = studentLicenseSaveEvidence($licenseFirstFile, $studentId, 'license_first_attempt');
        $licenseFirstPath = $saved['path'];
        $licenseFirstName = $saved['name'];
    }
    if ($licenseWithinYearPassed && $licenseWithinYearFile !== null) {
        $saved = studentLicenseSaveEvidence($licenseWithinYearFile, $studentId, 'license_within_one_year');
        $licenseWithinYearPath = $saved['path'];
        $licenseWithinYearName = $saved['name'];
    }

    $licenseFirstPassedAt = null;
    if ($licenseFirstPassed) {
        $licenseFirstPassedAt = (int)($current['license_first_attempt_passed'] ?? 0) === 1
            ? ($current['license_first_attempt_passed_at'] ?? null)
            : date('Y-m-d H:i:s');
    }
    $licenseWithinYearPassedAt = null;
    if ($licenseWithinYearPassed) {
        $licenseWithinYearPassedAt = (int)($current['license_within_one_year_passed'] ?? 0) === 1
            ? ($current['license_within_one_year_passed_at'] ?? null)
            : date('Y-m-d H:i:s');
    }

    $db->prepare("
        UPDATE student SET
            license_first_attempt_passed = :license_first_attempt_passed,
            license_first_attempt_passed_at = :license_first_attempt_passed_at,
            license_first_attempt_evidence_path = :license_first_attempt_evidence_path,
            license_first_attempt_evidence_name = :license_first_attempt_evidence_name,
            license_within_one_year_passed = :license_within_one_year_passed,
            license_within_one_year_passed_at = :license_within_one_year_passed_at,
            license_within_one_year_evidence_path = :license_within_one_year_evidence_path,
            license_within_one_year_evidence_name = :license_within_one_year_evidence_name
        WHERE student_id = :student_id
    ")->execute([
        ':license_first_attempt_passed' => $licenseFirstPassed ? 1 : 0,
        ':license_first_attempt_passed_at' => $licenseFirstPassedAt,
        ':license_first_attempt_evidence_path' => $licenseFirstPath,
        ':license_first_attempt_evidence_name' => $licenseFirstName,
        ':license_within_one_year_passed' => $licenseWithinYearPassed ? 1 : 0,
        ':license_within_one_year_passed_at' => $licenseWithinYearPassedAt,
        ':license_within_one_year_evidence_path' => $licenseWithinYearPath,
        ':license_within_one_year_evidence_name' => $licenseWithinYearName,
        ':student_id' => $studentId,
    ]);

    return (int)($current['license_first_attempt_passed'] ?? 0) !== ($licenseFirstPassed ? 1 : 0)
        || (string)($current['license_first_attempt_evidence_path'] ?? '') !== (string)($licenseFirstPath ?? '')
        || (int)($current['license_within_one_year_passed'] ?? 0) !== ($licenseWithinYearPassed ? 1 : 0)
        || (string)($current['license_within_one_year_evidence_path'] ?? '') !== (string)($licenseWithinYearPath ?? '');
}
