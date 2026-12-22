<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Validator;
use RuntimeException;

/**
 * سرویس مدیریت حضور و غیاب جلسات آنلاین (دستی + همگام‌سازی با وب‌سرویس الوکام)
 */
class AttendanceService
{
    public static function getSessionAttendanceList(int $sessionId): array
    {
        $pdo = Database::getConnection();
        $session = SessionService::getById($sessionId);
        if (!$session) {
            return [];
        }

        $stmt = $pdo->prepare(
            'SELECT u.id AS student_id, u.full_name, u.username, u.phone, u.email,
                    att.id AS attendance_id, COALESCE(att.status, "absent") AS status,
                    COALESCE(att.source, "manual") AS source,
                    att.join_time, att.leave_time, att.duration_minutes, att.note, att.updated_at
             FROM enrollments e
             INNER JOIN users u ON u.id = e.student_id
             LEFT JOIN attendances att ON att.session_id = ? AND att.student_id = u.id
             WHERE e.class_id = ? AND e.status IN ("active", "completed")
             ORDER BY u.full_name ASC'
        );
        $stmt->execute([$sessionId, (int)$session['class_id']]);
        return $stmt->fetchAll();
    }

    public static function saveBulkAttendance(int $sessionId, array $records, int $actorId): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO attendances (session_id, student_id, status, source, duration_minutes, note, recorded_by)
             VALUES (?, ?, ?, "manual", ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               status = VALUES(status),
               source = "manual",
               duration_minutes = VALUES(duration_minutes),
               note = VALUES(note),
               recorded_by = VALUES(recorded_by)'
        );

        foreach ($records as $rec) {
            $studentId = (int)($rec['student_id'] ?? 0);
            if ($studentId <= 0) {
                continue;
            }
            $status = in_array(($rec['status'] ?? ''), ['present', 'absent', 'late', 'excused'], true)
                ? $rec['status'] : 'absent';
            $duration = max(0, (int)($rec['duration_minutes'] ?? 0));
            $note = Validator::cleanString($rec['note'] ?? '', 255);
            $stmt->execute([$sessionId, $studentId, $status, $duration, $note, $actorId]);
        }
    }

    public static function recordJoinPresence(int $sessionId, int $studentId): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO attendances (session_id, student_id, status, source, join_time)
             VALUES (?, ?, "present", "alocom_join", NOW())
             ON DUPLICATE KEY UPDATE
               status = IF(status = "absent", "present", status),
               join_time = COALESCE(join_time, NOW())'
        );
        $stmt->execute([$sessionId, $studentId]);
        SessionService::updateStudentProgress($sessionId, $studentId, 100, true);
    }

    /**
     * همگام‌سازی حضور و غیاب از API v2 الوکام
     */
    public static function syncFromAlocom(int $sessionId, int $actorId, array $alocomConfig = []): array
    {
        $session = SessionService::getById($sessionId);
        if (!$session || empty($session['alocom_event_id'])) {
            throw new RuntimeException('این جلسه هنوز به اتاق کلاس آنلاین متصل نشده است.');
        }

        $client = new AlocomClient($alocomConfig);
        $eventUuid = (string)$session['alocom_event_id'];

        $roundsRes = $client->getEventAttendanceRounds($eventUuid);
        if (!$roundsRes['ok']) {
            throw new RuntimeException($roundsRes['message'] ?? 'خطا در دریافت لیست حضور و غیاب کلاس آنلاین');
        }

        $roundsData = $roundsRes['data']['results'] ?? ($roundsRes['data'] ?? []);
        $presentUsernames = [];

        if (is_array($roundsData)) {
            foreach ($roundsData as $round) {
                $attId = $round['id'] ?? ($round['uuid'] ?? null);
                if (!$attId) {
                    continue;
                }
                $detail = $client->getAttendanceDetail($eventUuid, (string)$attId);
                if ($detail['ok']) {
                    $presents = $detail['data']['presents'] ?? [];
                    foreach ($presents as $p) {
                        $uname = is_array($p) ? ($p['username'] ?? ($p['user']['username'] ?? '')) : (string)$p;
                        if ($uname !== '') {
                            $presentUsernames[strtolower(trim($uname))] = true;
                        }
                    }
                }
            }
        }

        // همچنین آمار کلی حضور الوکام را بررسی می‌کنیم
        $statsRes = $client->getAttendanceStats($eventUuid);
        $durationMap = [];
        if ($statsRes['ok'] && is_array($statsRes['data'])) {
            $statsList = $statsRes['data']['results'] ?? $statsRes['data'];
            if (is_array($statsList)) {
                foreach ($statsList as $row) {
                    $uname = strtolower(trim((string)($row['username'] ?? '')));
                    if ($uname !== '') {
                        $durationMap[$uname] = (int)($row['duration_minutes'] ?? ($row['presence_duration'] ?? 0));
                        if (($row['attendance_percent'] ?? 0) > 0) {
                            $presentUsernames[$uname] = true;
                        }
                    }
                }
            }
        }

        $students = self::getSessionAttendanceList($sessionId);
        $pdo = Database::getConnection();
        $upd = $pdo->prepare(
            'INSERT INTO attendances (session_id, student_id, status, source, duration_minutes, recorded_by)
             VALUES (?, ?, ?, "alocom_sync", ?, ?)
             ON DUPLICATE KEY UPDATE
               status = VALUES(status),
               source = "alocom_sync",
               duration_minutes = GREATEST(duration_minutes, VALUES(duration_minutes)),
               recorded_by = VALUES(recorded_by)'
        );

        $syncedPresent = 0;
        foreach ($students as $st) {
            $uname = strtolower(trim((string)$st['username']));
            $isPresent = isset($presentUsernames[$uname]);
            $status = $isPresent ? 'present' : 'absent';
            $dur = $durationMap[$uname] ?? 0;
            $upd->execute([$sessionId, (int)$st['student_id'], $status, $dur, $actorId]);
            if ($isPresent) {
                $syncedPresent++;
            }
        }

        return ['total_students' => count($students), 'present_count' => $syncedPresent];
    }
}
