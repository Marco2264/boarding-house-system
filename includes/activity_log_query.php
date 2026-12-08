<?php
function activityLogTypes(): array {
    return ['create'=>'Create', 'update'=>'Update', 'delete'=>'Delete', 'payment'=>'Payment', 'login'=>'Login', 'access'=>'Access'];
}

function activityLogFilters(array $input): array {
    $type = textValue($input, 'type');
    $user = validId($input['user'] ?? null);
    $range = textValue($input, 'range');
    $sort = textValue($input, 'sort');
    $perPage = validId($input['per_page'] ?? null);
    $today = new DateTimeImmutable('today');
    $from = $to = '';
    switch ($range) {
        case 'today':
            $from = $to = $today->format('Y-m-d');
            break;
        case 'week':
            $from = $today->modify('-6 days')->format('Y-m-d');
            $to = $today->format('Y-m-d');
            break;
        case 'month':
            $from = $today->format('Y-m-01');
            $to = $today->modify('last day of this month')->format('Y-m-d');
            break;
        case 'custom':
            $from = textValue($input, 'from');
            $to = textValue($input, 'to');
            if (validDate($from) && validDate($to) && $from <= $to && $to < '9999-12-31') break;
            $from = $to = '';
            // A malformed custom range leaves the date filter unset.
        default:
            $range = '';
    }
    return [
        'q'=>mb_substr(textValue($input, 'q'), 0, 150),
        'type'=>array_key_exists($type, activityLogTypes()) ? $type : '',
        'user'=>$user, 'range'=>$range, 'from'=>$from, 'to'=>$to,
        'sort'=>array_key_exists($sort, activityLogSortColumns()) ? $sort : 'timestamp',
        'direction'=>textValue($input, 'direction') === 'asc' ? 'asc' : 'desc',
        'per_page'=>in_array($perPage, [25,50,100], true) ? $perPage : 25,
    ];
}

function activityLogSortColumns(): array {
    return [
        'name'=>'u.name', 'email'=>'u.email', 'action'=>'l.action_label',
        'timestamp'=>'l.created_at', 'description'=>'l.description',
    ];
}

function activityLogStatement(PDO $pdo, array $filters, int $viewer, ?int $limit=null, int $offset=0, bool $count=false): PDOStatement {
    $where = ['NOT EXISTS (SELECT 1 FROM history_hidden h WHERE h.audit_log_id=l.id AND h.user_id=?)'];
    $params = [$viewer];
    if ($filters['q'] !== '') {
        $match = '%'.strtr($filters['q'], ['!'=>'!!', '%'=>'!%', '_'=>'!_']).'%';
        $where[] = "(u.name LIKE ? ESCAPE '!' OR u.username LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!'
            OR l.description LIKE ? ESCAPE '!')";
        array_push($params, ...array_fill(0, 4, $match));
    }
    if ($filters['type'] !== '') {
        $where[] = 'l.action_type=?';
        $params[] = $filters['type'];
    }
    if ($filters['user'] > 0) {
        $where[] = 'l.user_id=?';
        $params[] = $filters['user'];
    }
    if ($filters['from'] !== '') {
        $where[] = 'l.created_at>=? AND l.created_at<?';
        $params[] = $filters['from'];
        $params[] = (new DateTimeImmutable($filters['to']))->modify('+1 day')->format('Y-m-d');
    }
    $sql = $count ? 'SELECT COUNT(*)' : 'SELECT l.*,u.name,u.username,u.email,a.action,a.details';
    // Use a derived table so shared hosting does not need CREATE VIEW privileges.
    $sql .= <<<'SQL'
 FROM (
SELECT
    a.id, a.user_id, a.action_type,
    CASE
        WHEN a.action = 'receipt_recorded' THEN 'Payment Recorded'
        WHEN a.action = 'advance_payment' THEN 'Advance Payment'
        WHEN a.action = 'login' THEN 'Login'
        WHEN a.action = 'logout' THEN 'Logout'
        WHEN a.entity_type = 'configuration' THEN 'Settings Change'
        ELSE CONCAT(UPPER(LEFT(REPLACE(a.action, '_', ' '), 1)), SUBSTRING(REPLACE(a.action, '_', ' '), 2))
    END AS action_label,
    COALESCE(
        NULLIF(CASE WHEN JSON_TYPE(JSON_EXTRACT(IF(JSON_VALID(a.details), a.details, '{}'), '$.description')) = 'STRING'
            THEN JSON_UNQUOTE(JSON_EXTRACT(a.details, '$.description')) END, ''),
        CASE
            WHEN a.action = 'receipt_recorded' THEN CONCAT('Recorded payment',
                COALESCE(CONCAT(' ₱', FORMAT(CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.details), a.details, '{}'), '$.amount')) AS DECIMAL(16,2)), 2)), ''))
            WHEN a.action = 'advance_payment' THEN 'Recorded advance payment'
            WHEN a.action = 'assigned' THEN 'Assigned client to room'
            WHEN a.action = 'ended' THEN 'Ended room assignment'
            WHEN a.action = 'booking_checkin' THEN 'Checked in booking'
            WHEN a.action = 'submitted' THEN 'Submitted booking'
            WHEN a.action = 'charge_created' THEN 'Created rent bill'
            WHEN a.action = 'login' THEN 'Signed in'
            WHEN a.action = 'logout' THEN 'Signed out'
            ELSE CONCAT(UPPER(LEFT(a.action, 1)), SUBSTRING(REPLACE(a.action, '_', ' '), 2), ' ',
                CASE a.entity_type WHEN 'boarder' THEN 'client' WHEN 'configuration' THEN 'settings'
                    WHEN 'assignment' THEN 'room assignment' ELSE REPLACE(a.entity_type, '_', ' ') END)
        END
    ) AS description,
    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.details), a.details, '{}'), '$.ip_address')), '0.0.0.0') AS ip_address,
    a.created_at
FROM audit_logs a
) l LEFT JOIN users u ON u.id=l.user_id
SQL;
    if (!$count) $sql .= ' JOIN audit_logs a ON a.id=l.id';
    $sql .= ' WHERE '.implode(' AND ', $where);
    if (!$count) {
        $column = activityLogSortColumns()[$filters['sort']] ?? 'l.created_at';
        $direction = $filters['direction'] === 'asc' ? 'ASC' : 'DESC';
        $sql .= " ORDER BY $column $direction,l.id DESC";
        if ($limit !== null) {
            $sql .= ' LIMIT ? OFFSET ?';
            array_push($params, $limit, $offset);
        }
    }
    $statement = $pdo->prepare($sql);
    foreach ($params as $index=>$value) $statement->bindValue($index+1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    $statement->execute();
    return $statement;
}

function activityLogQueryParams(array $filters): array {
    if ($filters['range'] !== 'custom') unset($filters['from'], $filters['to']);
    return array_filter($filters, static fn ($value) => $value !== '' && $value !== 0);
}

function activityLogActor(array $entry): string {
    return $entry['name'] ?? ($entry['action'] === 'submitted' ? 'Public guest' : 'System');
}
