<?php
// Uploaded files stay blocked by Apache; this endpoint checks ownership before serving them.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function mediaError(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store');
    echo json_encode(['status' => 'error', 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    mediaError(405, 'Method not allowed');
}
if (empty($_SESSION['user_id'])) {
    mediaError(401, 'Unauthorized');
}

$path = (string)($_GET['path'] ?? '');
$parts = explode('/', $path);
if (count($parts) < 3 || $parts[0] !== 'uploads') {
    mediaError(400, 'Invalid file path');
}
foreach ($parts as $part) {
    if ($part === '' || $part === '.' || $part === '..' || !preg_match('/^[A-Za-z0-9._-]+$/D', $part)) {
        mediaError(400, 'Invalid file path');
    }
}

$allowedRoots = ['user-documents', 'student-documents', 'health_records', 'vaccine_evidence', 'faculty-extras'];
if (!in_array($parts[1], $allowedRoots, true)) {
    mediaError(403, 'Forbidden');
}

$uploadsRoot = realpath(__DIR__ . '/../../uploads');
$file = $uploadsRoot ? realpath($uploadsRoot . '/' . implode('/', array_slice($parts, 1))) : false;
if (!$uploadsRoot || !$file || !str_starts_with($file, $uploadsRoot . DIRECTORY_SEPARATOR) || !is_file($file)) {
    mediaError(404, 'File not found');
}

require_once __DIR__ . '/../../config/config.php';
try {
    $db = new Connect();
    $stmt = $db->prepare('SELECT username, role_id FROM users WHERE user_id = :id LIMIT 1');
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        mediaError(401, 'Unauthorized');
    }

    $role = (int)$user['role_id'];
    $username = (string)$user['username'];
    $owner = null;
    $shareProfilePicture = false;

    if ($parts[1] === 'health_records') {
        if (count($parts) !== 3) {
            mediaError(400, 'Invalid file path');
        }
        $stmt = $db->query('SELECT student_id, evidence_images, admission_health_check FROM student_health_records');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
            foreach (['evidence_images', 'admission_health_check'] as $field) {
                $paths = json_decode((string)($record[$field] ?? ''), true);
                if (is_array($paths) && in_array($path, $paths, true)) {
                    $owner = (string)$record['student_id'];
                    break 2;
                }
            }
        }
        if ($owner === null) {
            mediaError(403, 'Forbidden');
        }
    } else {
        if (count($parts) !== 4) {
            mediaError(400, 'Invalid file path');
        }
        $owner = $parts[2];
        $shareProfilePicture = $parts[1] === 'user-documents'
            && str_starts_with($parts[3], 'profile_picture_');
    }

    $authorized = $role === 1 || $username === $owner || $shareProfilePicture;
    if (!$authorized && $role === 2 && $parts[1] !== 'user-documents') {
        $stmt = $db->prepare('SELECT 1 FROM student_advisor_mapping WHERE faculty_id = :fid AND student_id = :sid LIMIT 1');
        $stmt->execute([':fid' => $username, ':sid' => $owner]);
        $authorized = (bool)$stmt->fetchColumn();
    }
    if (!$authorized) {
        mediaError(403, 'Forbidden');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
    $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'application/pdf'];
    if (!in_array($mime, $allowedMime, true) || ($shareProfilePicture && !str_starts_with($mime, 'image/'))) {
        mediaError(403, 'Forbidden');
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: inline; filename="' . basename($file) . '"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
} catch (Throwable $e) {
    mediaError(503, 'File unavailable');
}
exit;
