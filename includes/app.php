<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/activity.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/rooms.php';
require_once __DIR__ . '/billing.php';
require_once __DIR__ . '/breadcrumbs.php';
require_once __DIR__.'/system_settings.php';
function textValue(array $source, string $key): string { return is_string($source[$key] ?? null) ? trim($source[$key]) : ''; }
function inputText(string $key): string { return textValue($_POST, $key); }
function validId($value): int { return (int)(filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0); }
function validDate(string $date): bool {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date && (int)substr($date,0,4)>=1000;
}
function moneyCents(string $value): ?int {
    if (!preg_match('/^(0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?$/D', $value, $m)) return null;
    return (int)$m[1]*100 + (int)str_pad($m[2] ?? '', 2, '0');
}
function decimalMoney(int $cents): string { return sprintf('%d.%02d', intdiv($cents,100), $cents%100); }
function peso($value): string { return '₱'.number_format((float)$value, 2); }
function checkedText(string $value, int $max, string $label, bool $required=true): string {
    $count = preg_match_all('/./us', $value);
    if (($required && $value==='') || $count===false || $count>$max) throw new RuntimeException("{$label} is required and must fit within {$max} characters.");
    return $value;
}
function postGuard(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
        http_response_code(400); exit('Invalid request. Refresh the page and try again.');
    }
}
function csrfField(): void { echo '<input type="hidden" name="csrf_token" value="'.e(csrfToken()).'">'; }
function failPage(string $message, int $code=404): never { http_response_code($code); exit(e($message)); }
function dbOne(PDO $pdo, string $sql, array $params=[]): ?array { $s=$pdo->prepare($sql);$s->execute($params);return $s->fetch() ?: null; }
function dbAll(PDO $pdo, string $sql, array $params=[]): array { $s=$pdo->prepare($sql);$s->execute($params);return $s->fetchAll(); }
function dbRun(PDO $pdo, string $sql, array $params=[]): void { $s=$pdo->prepare($sql);$s->execute($params); }
function audit(PDO $pdo, string $entity, int $id, string $action, array $detail=[]): void {
    $userId = $action === 'submitted' ? null : (currentUser()['id'] ?? null);
    writeActivityLog($pdo, $userId === null ? null : (int)$userId, $entity, $id, $action, $detail);
}
function transaction(PDO $pdo, callable $work): void {
    $pdo->beginTransaction();
    try { $work(); $pdo->commit(); } catch (Throwable $error) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $error; }
}
function friendlyError(Throwable $error): string {
    if ($error instanceof PDOException) { error_log($error->getMessage()); return 'Unable to save this change. Check for duplicate records and try again.'; }
    return $error instanceof RuntimeException ? $error->getMessage() : 'Unable to complete the request. Please try again.';
}
function lockBoarders(PDO $pdo, array $ids): void {
    sort($ids, SORT_NUMERIC);
    foreach (array_unique($ids) as $id) {
        if (!dbOne($pdo,'SELECT id FROM boarders WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id])) throw new RuntimeException('Boarder not found.');
    }
}
function lockRooms(PDO $pdo, array $ids): void {
    sort($ids,SORT_NUMERIC);
    foreach (array_unique($ids) as $id) {
        if (!dbOne($pdo,'SELECT id FROM rooms WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id])) throw new RuntimeException('Room not found.');
    }
}
function availableSpaces(PDO $pdo, int $id): int {
    $room=dbOne($pdo,'SELECT capacity,under_maintenance FROM rooms WHERE id=? AND deleted_at IS NULL',[$id]);
    if (!$room || $room['under_maintenance']) return 0;
    $usage=roomUsage($pdo,$id);
    return max(0,(int)$room['capacity']-$usage['occupied']-$usage['reserved']);
}
function paymentStatus(array $invoice, int $paid): string {
    if ($paid >= moneyCents((string)$invoice['amount'])) return 'paid';
    $limit = $invoice['extension_until'] ?: $invoice['due_date'];
    return date('Y-m-d') > $limit ? 'overdue' : 'unpaid';
}
function themeToggle(): void {
    echo '<button type="button" class="account-theme-toggle" data-theme-toggle aria-label="Switch to dark mode" aria-pressed="false" title="Switch to dark mode"><svg class="theme-moon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.8A9 9 0 0 1 11.2 3 9 9 0 1 0 21 12.8Z"/></svg><svg class="theme-sun" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg><span data-theme-label>Dark mode</span></button>';
}
function recordViewPane(): bool {
    return (preg_match('~/(rooms|boarders|bookings)/view\.php$~', $_SERVER['SCRIPT_NAME'] ?? '') === 1
        || (isset($_GET['tenant']) && str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', '/payments/index.php')))
        && (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe' || ($_GET['record_modal'] ?? '') === '1');
}
require_once __DIR__ . '/layout.php';
