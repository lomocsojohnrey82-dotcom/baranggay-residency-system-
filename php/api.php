<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config.php';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$in     = $method === 'POST' ? input() : [];

try {
    match ($action) {
        'register'        => $method === 'POST' ? register($in)        : json_out(['error' => 'Use POST.'], 405),
        'login'           => $method === 'POST' ? login($in)           : json_out(['error' => 'Use POST.'], 405),
        'logout'          => logout(),
        'me'              => me(),
        'request_types'   => request_types(),
        'my_requests'     => my_requests(),
        'create_request'  => $method === 'POST' ? create_request($in) : json_out(['error' => 'Use POST.'], 405),
        'admin_requests'  => admin_requests(),
        'update_request'  => $method === 'POST' ? update_request($in) : json_out(['error' => 'Use POST.'], 405),
        'stats'           => stats(),
        default           => json_out(['error' => 'Unknown action.'], 404),
    };
} catch (PDOException $e) {
    error_log($e->getMessage());
    json_out(['error' => 'Server database error.'], 500);
}

/* ---------- Authentication ---------- */

function register(array $in): void
{
    $name     = trim($in['full_name'] ?? '');
    $email    = strtolower(trim($in['email'] ?? ''));
    $password = (string)($in['password'] ?? '');
    $birth    = (string)($in['birthdate'] ?? '');
    $gender   = (string)($in['gender'] ?? '');
    $address  = trim($in['address'] ?? '');
    $contact  = trim($in['contact_no'] ?? '');
    $years    = max(0, (int)($in['years_of_residence'] ?? 0));

    $errors = [];
    if ($name === '')                                   $errors[] = 'Full name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))     $errors[] = 'A valid email is required.';
    if (strlen($password) < 8)                          $errors[] = 'Password must be at least 8 characters.';
    if (!DateTime::createFromFormat('Y-m-d', $birth))   $errors[] = 'A valid birthdate is required.';
    if (!in_array($gender, ['Male', 'Female', 'Other'], true)) $errors[] = 'Invalid gender.';
    if ($address === '')                                $errors[] = 'Address is required.';
    if ($errors) json_out(['error' => implode(' ', $errors)], 422);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)')
            ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $userId = (int)$pdo->lastInsertId();

        $pdo->prepare('INSERT INTO residents (user_id, birthdate, gender, contact_no, address, years_of_residence)
                       VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $birth, $gender, $contact, $address, $years]);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') json_out(['error' => 'That email is already registered.'], 409);
        throw $e;
    }

    json_out(['message' => 'Registration successful. You can now log in.'], 201);
}

function login(array $in): void
{
    $email    = strtolower(trim($in['email'] ?? ''));
    $password = (string)($in['password'] ?? '');

    $stmt = db()->prepare('SELECT id, full_name, password_hash, role FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_out(['error' => 'Invalid email or password.'], 401);
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'   => (int)$user['id'],
        'name' => $user['full_name'],
        'role' => $user['role'],
    ];
    json_out(['user' => $_SESSION['user']]);
}

function logout(): void
{
    $_SESSION = [];
    session_destroy();
    json_out(['message' => 'Logged out.']);
}

function me(): void
{
    json_out(['user' => $_SESSION['user'] ?? null]);
}

/* ---------- Resident requests ---------- */

function request_types(): void
{
    $rows = db()->query('SELECT id, code, name, fee FROM certificate_types ORDER BY name')->fetchAll();
    json_out(['types' => $rows]);
}

function resident_id_for(int $userId): int
{
    $stmt = db()->prepare('SELECT id FROM residents WHERE user_id = ?');
    $stmt->execute([$userId]);
    $id = $stmt->fetchColumn();
    if ($id === false) json_out(['error' => 'Resident profile not found.'], 404);
    return (int)$id;
}

function my_requests(): void
{
    $user = require_login();
    $stmt = db()->prepare(
        'SELECT r.id, r.reference_no, t.name AS certificate, t.fee, r.purpose,
                r.status, r.admin_remarks, r.requested_at, r.updated_at
           FROM requests r
           JOIN residents res        ON res.id = r.resident_id
           JOIN certificate_types t  ON t.id = r.certificate_type_id
          WHERE res.user_id = ?
          ORDER BY r.requested_at DESC'
    );
    $stmt->execute([$user['id']]);
    json_out(['requests' => $stmt->fetchAll()]);
}

function create_request(array $in): void
{
    $user    = require_login();
    $typeId  = (int)($in['certificate_type_id'] ?? 0);
    $purpose = trim($in['purpose'] ?? '');

    if ($typeId <= 0)       json_out(['error' => 'Please choose a certificate type.'], 422);
    if ($purpose === '')    json_out(['error' => 'Purpose is required.'], 422);
    if (mb_strlen($purpose) > 255) json_out(['error' => 'Purpose must be 255 characters or fewer.'], 422);

    $pdo = db();
    $typeCheck = $pdo->prepare('SELECT id FROM certificate_types WHERE id = ?');
    $typeCheck->execute([$typeId]);
    if (!$typeCheck->fetch()) json_out(['error' => 'Invalid certificate type.'], 422);

    $residentId = resident_id_for((int)$user['id']);
    $ref = 'BRG-' . date('Y') . '-' . str_pad((string)random_int(1, 99999), 5, '0', STR_PAD_LEFT);

    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO requests (reference_no, resident_id, certificate_type_id, purpose)
                       VALUES (?, ?, ?, ?)')
            ->execute([$ref, $residentId, $typeId, $purpose]);
        $requestId = (int)$pdo->lastInsertId();

        $pdo->prepare('INSERT INTO request_logs (request_id, old_status, new_status, changed_by, remarks)
                       VALUES (?, NULL, ?, ?, ?)')
            ->execute([$requestId, 'pending', $user['id'], 'Request submitted']);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ($e->getCode() === '23000') json_out(['error' => 'Please try again.'], 409);
        throw $e;
    }

    json_out(['message' => 'Request submitted.', 'reference_no' => $ref], 201);
}

/* ---------- Admin ---------- */

function admin_requests(): void
{
    require_admin();
    $status = $_GET['status'] ?? '';
    $allowed = ['pending', 'approved', 'rejected', 'ready', ''];
    if (!in_array($status, $allowed, true)) json_out(['error' => 'Invalid status filter.'], 422);

    $sql = 'SELECT r.id, r.reference_no, u.full_name, u.email, res.contact_no, res.address,
                   t.name AS certificate, t.fee, r.purpose, r.status, r.admin_remarks, r.requested_at
              FROM requests r
              JOIN residents res       ON res.id = r.resident_id
              JOIN users u             ON u.id = res.user_id
              JOIN certificate_types t ON t.id = r.certificate_type_id';
    $params = [];
    if ($status !== '') {
        $sql .= ' WHERE r.status = ?';
        $params[] = $status;
    }
    $sql .= ' ORDER BY r.requested_at DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    json_out(['requests' => $stmt->fetchAll()]);
}

function update_request(array $in): void
{
    $admin     = require_admin();
    $id        = (int)($in['id'] ?? 0);
    $newStatus = $in['status'] ?? '';
    $remarks   = trim($in['remarks'] ?? '');

    if (!in_array($newStatus, ['pending', 'approved', 'rejected', 'ready'], true)) {
        json_out(['error' => 'Invalid status.'], 422);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $cur = $pdo->prepare('SELECT status FROM requests WHERE id = ? FOR UPDATE');
        $cur->execute([$id]);
        $row = $cur->fetch();
        if (!$row) {
            $pdo->rollBack();
            json_out(['error' => 'Request not found.'], 404);
        }

        $pdo->prepare('UPDATE requests
                          SET status = ?, admin_remarks = ?, processed_by = ?
                        WHERE id = ?')
            ->execute([$newStatus, $remarks ?: null, $admin['id'], $id]);

        $pdo->prepare('INSERT INTO request_logs (request_id, old_status, new_status, changed_by, remarks)
                       VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, $row['status'], $newStatus, $admin['id'], $remarks ?: null]);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        throw $e;
    }

    json_out(['message' => 'Request updated.']);
}

function stats(): void
{
    require_admin();
    $rows = db()->query('SELECT status, COUNT(*) AS total FROM requests GROUP BY status')->fetchAll();
    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'ready' => 0];
    foreach ($rows as $r) {
        $counts[$r['status']] = (int)$r['total'];
    }
    $counts['total'] = array_sum($counts);
    json_out(['stats' => $counts]);
}
