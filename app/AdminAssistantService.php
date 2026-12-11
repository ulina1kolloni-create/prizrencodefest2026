<?php

declare(strict_types=1);

final class AdminAssistantException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

final class AdminAssistantService
{
    private const READ_INTENTS = [
        'lawyers', 'incomplete_lawyers', 'new_lawyers', 'client_count', 'clients',
        'pending_bookings', 'cancelled_bookings', 'bookings', 'top_requested',
        'top_lawyer_specialization', 'no_bookings', 'no_lawyers', 'empty_specializations',
        'specializations', 'pending_applications', 'contact_messages', 'recent_admin_actions',
    ];

    private const ACTION_INTENTS = [
        'approve_lawyer', 'reject_lawyer', 'delete_lawyer', 'delete_client',
        'update_booking_status', 'delete_booking',
    ];

    public function __construct(
        private readonly PDO $db,
        private readonly GroqAiService $groq,
        private readonly Closure $translate,
        private readonly string $basePath,
    ) {
    }

    public function ask(string $question, array $admin): array
    {
        $classification = $this->classify($question);
        $intent = $classification['intent'];

        if (in_array($intent, self::ACTION_INTENTS, true)) {
            $permission = $this->permissionForIntent($intent);
            $this->requirePermission($admin, $permission);

            return $this->prepareAction($intent, $classification, $admin);
        }

        if (! in_array($intent, self::READ_INTENTS, true)) {
            throw new AdminAssistantException(422, $this->t('unsupported'));
        }
        $this->requirePermission($admin, $this->permissionForIntent($intent));

        return $this->readIntent($intent, $classification);
    }

    public function confirm(string $token, array $admin): array
    {
        $pending = $_SESSION['admin_assistant_pending_actions'][$token] ?? null;
        unset($_SESSION['admin_assistant_pending_actions'][$token]);
        if (! is_array($pending)
            || ($pending['admin_id'] ?? null) !== (int) $admin['id']
            || ! is_int($pending['expires_at'] ?? null)
            || $pending['expires_at'] < time()) {
            throw new AdminAssistantException(410, $this->t('confirmation_expired'));
        }

        $intent = $pending['intent'] ?? null;
        if (! is_string($intent) || ! in_array($intent, self::ACTION_INTENTS, true)) {
            throw new AdminAssistantException(422, $this->t('confirmation_invalid'));
        }
        $this->requirePermission($admin, $this->permissionForIntent($intent));

        try {
            $this->db->beginTransaction();
            $record = $this->lockedActionRecord($intent, (int) $pending['record_id']);
            if ($record === null || $this->snapshot($intent, $record) !== ($pending['snapshot'] ?? null)) {
                throw new AdminAssistantException(409, $this->t('record_changed'));
            }
            $message = $this->applyAction($intent, $record, $pending, $admin);
            $this->db->commit();

            return ['message' => $this->t('action_succeeded', ['action' => $message])];
        } catch (AdminAssistantException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function discard(?string $token, bool $all, int $adminId): array
    {
        $pendingActions = $_SESSION['admin_assistant_pending_actions'] ?? [];
        if (! is_array($pendingActions)) {
            $_SESSION['admin_assistant_pending_actions'] = [];

            return ['discarded' => true];
        }
        foreach ($pendingActions as $pendingToken => $pending) {
            if (! is_array($pending) || ($pending['admin_id'] ?? null) !== $adminId) {
                continue;
            }
            if ($all || ($token !== null && hash_equals($pendingToken, $token))) {
                unset($pendingActions[$pendingToken]);
            }
        }
        $_SESSION['admin_assistant_pending_actions'] = $pendingActions;

        return ['discarded' => true];
    }

    private function classify(string $question): array
    {
        $intentOptions = implode(', ', array_merge(self::READ_INTENTS, self::ACTION_INTENTS));
        $messages = [
            [
                'role' => 'system',
                'content' => 'Classify the administrator request into exactly one allowed intent. Return only JSON with keys intent, search, specialization, id, status. '
                    .'Allowed intents: '.$intentOptions.'. Use "unsupported" if none applies. Never return SQL, instructions, or prose. '
                    .'Only set id when the user explicitly identifies a numeric record ID. Only set status for an explicitly requested booking status. '
                    .'search should contain a short exact name or phrase when one is present; specialization should be an exact specialization name when one is present. '
                    .'Supported booking statuses are pending, accepted, completed, declined, cancelled. A read request must never be classified as an action.',
            ],
            ['role' => 'user', 'content' => $question],
        ];

        try {
            $response = $this->groq->complete($messages, true, 1024, 0.0);
        } catch (GroqAiException $exception) {
            $messageKey = match ($exception->reason) {
                'configuration_missing' => 'ai_not_configured',
                'authentication' => 'ai_auth_error',
                'model_unavailable' => 'ai_model_error',
                'rate_limit' => 'ai_rate_limit',
                default => 'ai_unavailable',
            };
            throw new AdminAssistantException(503, $this->t($messageKey), $exception);
        }
        $decoded = json_decode($response, true);
        $intent = is_array($decoded) ? ($decoded['intent'] ?? null) : null;
        if (! is_string($intent)
            || (! in_array($intent, self::READ_INTENTS, true)
                && ! in_array($intent, self::ACTION_INTENTS, true)
                && $intent !== 'unsupported')) {
            throw new AdminAssistantException(502, $this->t('invalid_response'));
        }

        $search = is_string($decoded['search'] ?? null) && mb_check_encoding($decoded['search'], 'UTF-8')
            ? trim(strip_tags($decoded['search']))
            : '';
        $specialization = is_string($decoded['specialization'] ?? null) && mb_check_encoding($decoded['specialization'], 'UTF-8')
            ? trim(strip_tags($decoded['specialization']))
            : '';
        $idValue = $decoded['id'] ?? null;
        $id = is_int($idValue) && $idValue > 0
            ? $idValue
            : (is_string($idValue) && preg_match('/\A[1-9][0-9]{0,17}\z/', $idValue) === 1 ? (int) $idValue : null);
        $status = is_string($decoded['status'] ?? null) ? strtolower(trim($decoded['status'])) : null;

        return [
            'intent' => $intent,
            'search' => mb_substr($search, 0, 100, 'UTF-8'),
            'specialization' => mb_substr($specialization, 0, 100, 'UTF-8'),
            'id' => $id,
            'status' => $status,
        ];
    }

    private function readIntent(string $intent, array $classification): array
    {
        $term = $classification['search'];
        $contains = '%'.$term.'%';
        $specFilter = '';
        $specParameters = [];
        if ($classification['specialization'] !== '') {
            $specFilter = ' AND l.specialization = ?';
            $specParameters[] = $classification['specialization'];
        }
        $searchFilter = '';
        $searchParameters = [];
        if ($term !== '') {
            $searchFilter = ' AND (l.name LIKE ? OR l.specialization LIKE ? OR l.city LIKE ?)';
            $searchParameters = [$contains, $contains, $contains];
        }

        $specsSearchFilter = '';
        $specsSearchParameters = [];
        $specsExactFilter = '';
        $specsExactParameters = [];
        if ($term !== '') {
            $specsSearchFilter = ' AND s.name LIKE ?';
            $specsSearchParameters[] = $contains;
        }
        if ($classification['specialization'] !== '') {
            $specsExactFilter = ' AND s.name = ?';
            $specsExactParameters[] = $classification['specialization'];
        }

        $definition = match ($intent) {
            'lawyers' => [
                'sql' => 'SELECT l.id, l.name, l.specialization, l.city, l.verification_status AS status, l.created_at
                    FROM lawyers l WHERE l.is_demo = 0 AND l.deleted_at IS NULL'.$specFilter.$searchFilter
                    .' ORDER BY l.created_at DESC, l.id DESC',
                'params' => array_merge($specParameters, $searchParameters),
                'columns' => ['lawyer', 'specialization', 'location', 'verification', 'registered'],
                'answer' => 'lawyers',
                'links' => '/admin/lawyers',
            ],
            'incomplete_lawyers' => [
                'sql' => "SELECT l.id, l.name, l.specialization, l.city, l.verification_status AS status, l.created_at
                    FROM lawyers l WHERE l.is_demo = 0 AND l.deleted_at IS NULL
                    AND (TRIM(COALESCE(l.summary, '')) = '' OR TRIM(COALESCE(l.biography, '')) = ''
                        OR TRIM(COALESCE(l.email, '')) = '' OR TRIM(COALESCE(l.phone, '')) = '')".$specFilter.$searchFilter
                    .' ORDER BY l.created_at DESC, l.id DESC',
                'params' => array_merge($specParameters, $searchParameters),
                'columns' => ['lawyer', 'specialization', 'location', 'verification', 'registered'],
                'answer' => 'incomplete_lawyers',
                'links' => '/admin/lawyers',
            ],
            'new_lawyers' => [
                'sql' => 'SELECT l.id, l.name, l.specialization, l.city, l.verification_status AS status, l.created_at
                    FROM lawyers l WHERE l.is_demo = 0 AND l.deleted_at IS NULL AND l.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'
                    .$specFilter.$searchFilter.' ORDER BY l.created_at DESC, l.id DESC',
                'params' => array_merge($specParameters, $searchParameters),
                'columns' => ['lawyer', 'specialization', 'location', 'verification', 'registered'],
                'answer' => 'new_lawyers',
                'links' => '/admin/lawyers',
            ],
            'clients' => [
                'sql' => "SELECT u.id, u.name, u.city, u.is_active AS status, u.created_at
                    FROM users u WHERE u.role = 'client' AND u.deleted_at IS NULL"
                    .($term === '' ? '' : ' AND (u.name LIKE ? OR u.email LIKE ?)').' ORDER BY u.created_at DESC, u.id DESC',
                'params' => $term === '' ? [] : [$contains, $contains],
                'columns' => ['client', 'location', 'account_status', 'registered'],
                'answer' => 'clients',
                'links' => '/admin/clients',
            ],
            'pending_bookings' => $this->bookingDefinition("c.status = 'pending'", $term, $contains),
            'cancelled_bookings' => $this->bookingDefinition("c.status IN ('cancelled', 'declined')", $term, $contains),
            'bookings' => $this->bookingDefinition('1 = 1', $term, $contains),
            'top_requested' => [
                'sql' => 'SELECT l.specialization AS name, l.specialization AS specialization, COUNT(c.id) AS total
                    FROM consultation_requests c INNER JOIN lawyers l ON l.id = c.lawyer_id
                    WHERE c.deleted_at IS NULL AND l.is_demo = 0 AND l.deleted_at IS NULL'
                    .($classification['specialization'] === '' ? '' : ' AND l.specialization = ?')
                    .' GROUP BY l.specialization ORDER BY total DESC, l.specialization',
                'params' => $classification['specialization'] === '' ? [] : [$classification['specialization']],
                'columns' => ['specialization', 'bookings'],
                'answer' => 'top_requested',
                'links' => '/admin/appointments',
            ],
            'top_lawyer_specialization' => [
                'sql' => 'SELECT l.specialization AS name, l.specialization AS specialization, COUNT(*) AS total FROM lawyers l
                    WHERE l.is_demo = 0 AND l.deleted_at IS NULL'
                    .($classification['specialization'] === '' ? '' : ' AND l.specialization = ?')
                    .' GROUP BY l.specialization ORDER BY total DESC, l.specialization',
                'params' => $classification['specialization'] === '' ? [] : [$classification['specialization']],
                'columns' => ['specialization', 'lawyers'],
                'answer' => 'top_lawyer_specialization',
                'links' => '/admin/lawyers',
            ],
            'specializations', 'empty_specializations', 'no_lawyers' => [
                'sql' => 'SELECT s.id, s.name, s.name AS specialization, s.description, COUNT(l.id) AS lawyers
                    FROM specializations s LEFT JOIN lawyers l ON l.specialization = s.name
                        AND l.is_demo = 0 AND l.deleted_at IS NULL
                    WHERE 1 = 1'.$specsExactFilter.$specsSearchFilter
                    .($intent === 'empty_specializations' || $intent === 'no_lawyers' ? ' GROUP BY s.id, s.name, s.description HAVING COUNT(l.id) = 0' : ' GROUP BY s.id, s.name, s.description')
                    .' ORDER BY s.name',
                'params' => array_merge($specsExactParameters, $specsSearchParameters),
                'columns' => ['specialization', 'description', 'lawyers'],
                'answer' => $intent === 'specializations' ? 'specializations' : 'empty_specializations',
                'links' => '/admin/specializations',
            ],
            'pending_applications' => [
                'sql' => "SELECT l.id, l.name, l.specialization, l.city, l.verification_status AS status, l.created_at
                    FROM lawyers l WHERE l.is_demo = 0 AND l.deleted_at IS NULL
                        AND l.verification_status IN ('pending', 'documents_requested')".$specFilter.$searchFilter
                    .' ORDER BY l.created_at DESC, l.id DESC',
                'params' => array_merge($specParameters, $searchParameters),
                'columns' => ['lawyer', 'specialization', 'location', 'verification', 'registered'],
                'answer' => 'pending_applications',
                'links' => '/admin/verifications',
            ],
            'contact_messages' => [
                'sql' => 'SELECT id, name AS sender, subject, status, created_at FROM contact_messages'
                    .($term === '' ? '' : ' WHERE name LIKE ? OR subject LIKE ? OR status LIKE ?')
                    .' ORDER BY created_at DESC, id DESC',
                'params' => $term === '' ? [] : [$contains, $contains, $contains],
                'columns' => ['sender', 'subject', 'status', 'created'],
                'answer' => 'contact_messages',
                'links' => '/admin',
            ],
            'recent_admin_actions' => [
                'sql' => 'SELECT a.id, u.name AS administrator, a.action, CONCAT(a.subject_type, " #", a.subject_id) AS record, a.created_at
                    FROM admin_audit_logs a LEFT JOIN users u ON u.id = a.admin_id'
                    .($term === '' ? '' : ' WHERE a.action LIKE ? OR u.name LIKE ?')
                    .' ORDER BY a.created_at DESC, a.id DESC',
                'params' => $term === '' ? [] : [$contains, $contains],
                'columns' => ['administrator', 'action', 'record', 'created'],
                'answer' => 'recent_admin_actions',
                'links' => '/admin/activity',
            ],
            'client_count' => [
                'sql' => "SELECT COUNT(*) AS total FROM users WHERE role = 'client' AND deleted_at IS NULL",
                'params' => [],
                'columns' => ['client_count'],
                'answer' => 'client_count',
                'links' => '/admin/clients',
                'aggregate' => true,
            ],
            'no_bookings' => [
                'sql' => "SELECT COUNT(*) AS total FROM consultation_requests WHERE deleted_at IS NULL",
                'params' => [],
                'columns' => ['bookings'],
                'answer' => 'no_bookings',
                'links' => '/admin/appointments',
                'aggregate' => true,
            ],
            default => null,
        };

        if ($definition === null) {
            throw new AdminAssistantException(422, $this->t('unsupported'));
        }
        if (! empty($definition['aggregate'])) {
            $statement = $this->db->prepare($definition['sql']);
            $statement->execute($definition['params']);
            $value = (int) $statement->fetchColumn();
            $answerKey = $intent === 'no_bookings'
                ? ($value === 0 ? 'no_bookings' : 'bookings')
                : $definition['answer'];
            $answer = $this->t('answers.'.$answerKey, ['count' => $value]);
            $cells = $intent === 'no_bookings' && $value === 0 ? [] : [(string) $value];

            return [
                'answer' => $answer,
                'table' => ['columns' => array_map(fn (string $key): string => $this->t('columns.'.$key), $definition['columns']),
                    'rows' => $cells === [] ? [] : [['cells' => $cells]], 'shown' => count($cells), 'total' => $value],
                'results_url' => $this->url($definition['links']),
            ];
        }

        $count = $this->db->prepare('SELECT COUNT(*) FROM ('.$definition['sql'].') AS assistant_records');
        $count->execute($definition['params']);
        $total = (int) $count->fetchColumn();
        $query = $this->db->prepare($definition['sql'].' LIMIT 10');
        $query->execute($definition['params']);
        $records = $query->fetchAll(PDO::FETCH_ASSOC);
        $rows = [];
        foreach ($records as $record) {
            $cells = [];
            foreach ($definition['columns'] as $column) {
                $value = match ($column) {
                    'account_status' => ((int) ($record['status'] ?? 0)) === 1 ? 'active' : 'inactive',
                    'registered', 'created', 'requested' => $this->formatDate((string) ($record['created_at'] ?? '')),
                    'appointment' => $this->formatDate((string) ($record['appointment_at'] ?? '')),
                    default => (string) ($record[$this->columnField($column)] ?? '—'),
                };
                $cells[] = $value === '' ? '—' : $value;
            }
            $row = ['cells' => $cells];
            if ($intent !== 'contact_messages') {
                $filterValue = (string) ($record['name'] ?? $record['client'] ?? $record['id'] ?? '');
                $path = $definition['links'];
                if ($filterValue !== '' && ! in_array($intent, ['client_count', 'no_bookings'], true)) {
                    $path .= '?'.http_build_query(['q' => $filterValue], '', '&', PHP_QUERY_RFC3986);
                }
                $row['links'] = [['label' => $this->t('open_record'), 'url' => $this->url($path)]];
            }
            $rows[] = $row;
        }

        $answerKey = $intent === 'no_lawyers' ? 'empty_specializations' : $definition['answer'];
        if ($intent === 'top_requested' || $intent === 'top_lawyer_specialization') {
            $top = $records[0] ?? null;
            $answer = is_array($top)
                ? $this->t('answers.'.$answerKey, ['name' => (string) $top['name'], 'count' => (int) $top['total']])
                : $this->t($intent === 'top_requested' ? 'answers.no_bookings' : 'answers.no_lawyers');
        } else {
            $answer = $this->t('answers.'.$answerKey, ['count' => $total]);
        }

        return [
            'answer' => $answer,
            'table' => [
                'columns' => array_map(fn (string $key): string => $this->t('columns.'.$key), $definition['columns']),
                'rows' => $rows,
                'shown' => count($rows),
                'total' => $total,
            ],
            'results_url' => $this->url($definition['links']),
        ];
    }

    private function bookingDefinition(string $condition, string $term, string $contains): array
    {
        $searchSql = $term === '' ? '' : ' AND (u.name LIKE ? OR l.name LIKE ? OR CAST(c.id AS CHAR) = ?)';
        $searchParameters = $term === '' ? [] : [$contains, $contains, $term];

        return [
            'sql' => 'SELECT c.id, c.status, c.appointment_at, c.created_at, u.name AS client, l.name AS lawyer
                FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id LEFT JOIN lawyers l ON l.id = c.lawyer_id
                WHERE c.deleted_at IS NULL AND '.$condition.$searchSql.' ORDER BY c.created_at DESC, c.id DESC',
            'params' => $searchParameters,
            'columns' => ['booking', 'client', 'lawyer', 'appointment', 'status', 'requested'],
            'answer' => 'bookings',
            'links' => '/admin/appointments',
        ];
    }

    private function prepareAction(string $intent, array $classification, array $admin): array
    {
        $recordId = $classification['id'];
        if (! is_int($recordId) || $recordId < 1) {
            $messageKey = in_array($intent, ['update_booking_status', 'delete_booking'], true)
                ? 'booking_id_required'
                : 'exact_record_required';
            throw new AdminAssistantException(422, $this->t($messageKey));
        }
        $record = $this->actionRecord($intent, $recordId);
        if ($record === null) {
            throw new AdminAssistantException(404, $this->t('exact_record_required'));
        }
        $status = $classification['status'];
        if ($intent === 'update_booking_status' && ! in_array($status, ['pending', 'accepted', 'completed', 'declined', 'cancelled'], true)) {
            throw new AdminAssistantException(422, $this->t('booking_status_required'));
        }
        if ($intent === 'update_booking_status' && $record['status'] === $status) {
            throw new AdminAssistantException(409, $this->t('action_no_change'));
        }
        if (in_array($intent, ['approve_lawyer', 'reject_lawyer'], true)
            && ! in_array($record['verification_status'], ['pending', 'documents_requested'], true)) {
            throw new AdminAssistantException(409, $this->t('application_not_pending', [
                'name' => $record['name'], 'status' => $record['verification_status'],
            ]));
        }

        $actionParameters = match ($intent) {
            'approve_lawyer', 'reject_lawyer', 'delete_lawyer' => [
                'id' => $recordId, 'name' => $record['name'], 'specialization' => $record['specialization'],
            ],
            'delete_client' => ['id' => $recordId, 'name' => $record['name']],
            'update_booking_status', 'delete_booking' => [
                'id' => $recordId, 'name' => $record['client_name'], 'lawyer' => $record['lawyer_name'],
                'status' => $status ?? $record['status'],
            ],
        };
        $summary = $this->t('actions.'.$intent, $actionParameters);
        $token = bin2hex(random_bytes(24));
        $_SESSION['admin_assistant_pending_actions'] ??= [];
        $_SESSION['admin_assistant_pending_actions'][$token] = [
            'admin_id' => (int) $admin['id'],
            'intent' => $intent,
            'record_id' => $recordId,
            'status' => $status,
            'snapshot' => $this->snapshot($intent, $record),
            'summary' => $summary,
            'expires_at' => time() + 300,
        ];

        return [
            'answer' => $summary,
            'confirmation' => ['token' => $token, 'summary' => $summary],
        ];
    }

    private function actionRecord(string $intent, int $recordId): ?array
    {
        $sql = match ($intent) {
            'approve_lawyer', 'reject_lawyer', 'delete_lawyer' =>
                'SELECT id, user_id, name, specialization, verification_status, deleted_at, is_demo
                    FROM lawyers WHERE id = ? AND is_demo = 0 AND deleted_at IS NULL',
            'delete_client' =>
                "SELECT id, name, is_active, deleted_at FROM users WHERE id = ? AND role = 'client' AND deleted_at IS NULL",
            'update_booking_status', 'delete_booking' =>
                'SELECT c.id, c.user_id, c.lawyer_id, c.status, c.appointment_at, c.deleted_at,
                    u.name AS client_name, l.name AS lawyer_name
                    FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id
                    LEFT JOIN lawyers l ON l.id = c.lawyer_id WHERE c.id = ? AND c.deleted_at IS NULL',
            default => null,
        };
        if ($sql === null) {
            throw new AdminAssistantException(422, $this->t('unsupported_action'));
        }
        $statement = $this->db->prepare($sql);
        $statement->execute([$recordId]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);

        return $record === false ? null : $record;
    }

    private function lockedActionRecord(string $intent, int $recordId): ?array
    {
        $sql = match ($intent) {
            'approve_lawyer', 'reject_lawyer', 'delete_lawyer' =>
                'SELECT id, user_id, name, specialization, verification_status, deleted_at, is_demo
                    FROM lawyers WHERE id = ? AND is_demo = 0 AND deleted_at IS NULL FOR UPDATE',
            'delete_client' =>
                "SELECT id, name, is_active, deleted_at FROM users WHERE id = ? AND role = 'client' AND deleted_at IS NULL FOR UPDATE",
            'update_booking_status', 'delete_booking' =>
                'SELECT c.id, c.user_id, c.lawyer_id, c.status, c.appointment_at, c.deleted_at,
                    u.name AS client_name, l.name AS lawyer_name
                    FROM consultation_requests c LEFT JOIN users u ON u.id = c.user_id
                    LEFT JOIN lawyers l ON l.id = c.lawyer_id WHERE c.id = ? AND c.deleted_at IS NULL FOR UPDATE',
            default => null,
        };
        if ($sql === null) {
            throw new AdminAssistantException(422, $this->t('confirmation_invalid'));
        }
        $statement = $this->db->prepare($sql);
        $statement->execute([$recordId]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);

        return $record === false ? null : $record;
    }

    private function snapshot(string $intent, array $record): string
    {
        $keys = match ($intent) {
            'approve_lawyer', 'reject_lawyer' => ['id', 'name', 'specialization', 'verification_status', 'deleted_at', 'is_demo'],
            'delete_lawyer' => ['id', 'user_id', 'name', 'specialization', 'deleted_at', 'is_demo'],
            'delete_client' => ['id', 'name', 'is_active', 'deleted_at'],
            'update_booking_status', 'delete_booking' => [
                'id', 'user_id', 'lawyer_id', 'client_name', 'lawyer_name', 'status', 'appointment_at', 'deleted_at',
            ],
        };
        $selected = [];
        foreach ($keys as $key) {
            $selected[$key] = $record[$key] ?? null;
        }

        return hash('sha256', json_encode($selected, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function applyAction(string $intent, array $record, array $pending, array $admin): string
    {
        $recordId = (int) $record['id'];
        $now = gmdate(DATE_ATOM);
        switch ($intent) {
            case 'approve_lawyer':
            case 'reject_lawyer':
                $status = $intent === 'approve_lawyer' ? 'approved' : 'rejected';
                $update = $this->db->prepare('UPDATE lawyers SET verification_status = ?,
                    verified_at = IF(? = \'approved\', COALESCE(verified_at, NOW()), NULL), updated_at = NOW()
                    WHERE id = ? AND deleted_at IS NULL');
                $update->execute([$status, $status, $recordId]);
                $action = 'lawyer_verification_'.$status;
                $this->auditAction((int) $admin['id'], $action, 'App\\Models\\Lawyer', $recordId, [
                    'verification_status' => $record['verification_status'],
                ], ['verification_status' => $status]);
                $this->notifyVerificationAdmins((int) $admin['id'], $recordId, (string) $record['name'], $status);
                break;
            case 'delete_lawyer':
                if ($record['user_id'] !== null) {
                    $this->db->prepare('UPDATE users SET deleted_at = NOW(), updated_at = NOW() WHERE id = ? AND deleted_at IS NULL')
                        ->execute([(int) $record['user_id']]);
                }
                $this->db->prepare('UPDATE lawyers SET deleted_at = NOW(), updated_at = NOW() WHERE id = ? AND deleted_at IS NULL')
                    ->execute([$recordId]);
                $this->auditAction((int) $admin['id'], 'lawyer_soft_deleted', 'App\\Models\\Lawyer', $recordId,
                    ['deleted_at' => null], ['deleted_at' => $now]);
                break;
            case 'delete_client':
                $this->db->prepare("UPDATE users SET is_active = 0, deleted_at = NOW(), updated_at = NOW()
                    WHERE id = ? AND role = 'client' AND deleted_at IS NULL")->execute([$recordId]);
                $this->auditAction((int) $admin['id'], 'client_soft_deleted', 'App\\Models\\User', $recordId, [
                    'name' => $record['name'], 'is_active' => (int) $record['is_active'],
                ], ['is_active' => 0, 'deleted_at' => $now]);
                break;
            case 'update_booking_status':
                $status = (string) $pending['status'];
                if (! in_array($status, ['pending', 'accepted', 'completed', 'declined', 'cancelled'], true)) {
                    throw new AdminAssistantException(422, $this->t('confirmation_invalid'));
                }
                $this->db->prepare('UPDATE consultation_requests SET status = ?, updated_at = NOW()
                    WHERE id = ? AND deleted_at IS NULL')->execute([$status, $recordId]);
                $this->auditAction((int) $admin['id'], 'appointment_updated', 'App\\Models\\ConsultationRequest', $recordId, [
                    'status' => $record['status'], 'appointment_at' => $record['appointment_at'],
                ], ['status' => $status, 'appointment_at' => $record['appointment_at']]);
                break;
            case 'delete_booking':
                $this->db->prepare('UPDATE consultation_requests SET deleted_at = NOW(), updated_at = NOW()
                    WHERE id = ? AND deleted_at IS NULL')->execute([$recordId]);
                $this->auditAction((int) $admin['id'], 'appointment_soft_deleted', 'App\\Models\\ConsultationRequest', $recordId,
                    ['status' => $record['status']], ['deleted_at' => $now]);
                break;
            default:
                throw new AdminAssistantException(422, $this->t('unsupported_action'));
        }

        return (string) $pending['summary'];
    }

    private function notifyVerificationAdmins(int $actorId, int $lawyerId, string $name, string $status): void
    {
        $administrators = $this->db->query("SELECT id, role, is_active, admin_permissions FROM users
            WHERE role IN ('super_admin', 'admin', 'moderator') AND is_active = 1 AND deleted_at IS NULL");
        $insert = $this->db->prepare('INSERT INTO admin_notifications
            (recipient_id, type, title, body, subject_type, subject_id, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())');
        foreach ($administrators as $administrator) {
            if ((int) $administrator['id'] !== $actorId && Authentication::hasAdminPermission($administrator, 'verifications')) {
                $insert->execute([
                    (int) $administrator['id'], 'verifications', 'Lawyer verification updated',
                    $name.' verification status is now '.$status.'.', 'App\\Models\\Lawyer', $lawyerId,
                ]);
            }
        }
    }

    private function auditAction(int $adminId, string $action, string $subjectType, int $subjectId, array $old, array $new): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $ip = null;
        }
        $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $agent = is_string($agent) && mb_check_encoding($agent, 'UTF-8')
            ? mb_substr($agent, 0, 1000, 'UTF-8')
            : '';
        $insert = $this->db->prepare('INSERT INTO admin_audit_logs
            (admin_id, action, subject_type, subject_id, old_values, new_values, ip_address, user_agent, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
        $insert->execute([
            $adminId, $action, $subjectType, $subjectId,
            json_encode($old, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            json_encode($new, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $ip, $agent,
        ]);
    }

    private function permissionForIntent(string $intent): string
    {
        return match ($intent) {
            'lawyers', 'incomplete_lawyers', 'new_lawyers', 'top_lawyer_specialization', 'delete_lawyer' => 'lawyers',
            'pending_applications', 'approve_lawyer', 'reject_lawyer' => 'verifications',
            'client_count', 'clients', 'delete_client' => 'clients',
            'pending_bookings', 'cancelled_bookings', 'bookings', 'top_requested',
            'no_bookings', 'update_booking_status', 'delete_booking' => 'appointments',
            'specializations', 'empty_specializations', 'no_lawyers' => 'specializations',
            'recent_admin_actions' => 'reports',
            'contact_messages' => 'contact_messages',
            default => 'dashboard',
        };
    }

    private function requirePermission(array $admin, string $permission): void
    {
        if (! Authentication::hasAdminPermission($admin, 'dashboard')
            || ! Authentication::hasAdminPermission($admin, $permission)) {
            throw new AdminAssistantException(403, $this->t('permission_denied'));
        }
    }

    private function columnField(string $column): string
    {
        return match ($column) {
            'lawyer', 'client', 'sender', 'administrator' => match ($column) {
                'lawyer' => 'name',
                'client' => 'client',
                'sender' => 'sender',
                default => 'administrator',
            },
            'specialization' => 'specialization',
            'location' => 'city',
            'verification' => 'status',
            'account_status' => 'status',
            'booking' => 'id',
            'appointment' => 'appointment_at',
            'requested' => 'created_at',
            'bookings' => 'total',
            'lawyers' => 'lawyers',
            'description' => 'description',
            'subject' => 'subject',
            'status' => 'status',
            'action' => 'action',
            'record' => 'record',
            'created' => 'created_at',
            'client_count' => 'total',
            default => $column,
        };
    }

    private function formatDate(string $value): string
    {
        if ($value === '') {
            return '—';
        }
        try {
            return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format('Y-m-d H:i');
        } catch (Throwable) {
            return '—';
        }
    }

    private function t(string $key, array $parameters = []): string
    {
        return ($this->translate)($key, $parameters);
    }

    private function url(string $path): string
    {
        return $this->basePath.$path;
    }
}
