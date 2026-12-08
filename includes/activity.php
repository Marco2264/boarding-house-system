<?php
function writeActivityLog(PDO $pdo, ?int $userId, string $entity, int $entityId, string $action, array $details): void {
    $details['ip_address'] = securityIp();
    $statement = $pdo->prepare('INSERT INTO audit_logs (user_id, entity_type, entity_id, action, details) VALUES (?,?,?,?,?)');
    $statement->execute([$userId, $entity, $entityId, $action, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
}

// Reuse the existing audit ledger for actions without an entity, such as sign-ins.
function log_activity(PDO $pdo, ?int $user_id, string $type, string $description): void {
    writeActivityLog($pdo, $user_id, 'activity', 0, $type, ['description'=>$description]);
}
