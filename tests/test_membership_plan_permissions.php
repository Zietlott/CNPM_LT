<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class PlanPermissionStatement extends PDOStatement
{
    private mixed $result = null;

    public function __construct(private Closure $executeQuery)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->result = ($this->executeQuery)($params ?? []);
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->result;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->result;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->result;
    }

    public function rowCount(): int
    {
        return $this->result;
    }
}

// PDO giả cho phiên đăng nhập, quyền và thao tác gói. Không gọi PDO::__construct().
final class PlanPermissionDatabase extends PDO
{
    public string $role = 'Staff';
    public array $permissions = [];
    public array $planOperations = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        if (str_contains($sql, 'FROM users WHERE id = ?')) {
            return new PlanPermissionStatement(fn (array $params) => $params === [1] ? [
                'full_name' => 'Plan Permission Fixture',
                'email' => 'plan-permission@example.test',
                'role' => $this->role,
                'status' => 'Active',
                'must_change_password' => false,
            ] : false);
        }
        if (str_contains($sql, 'FROM staff_permissions')) {
            return new PlanPermissionStatement(fn (array $params) => (
                $params['staff_id'] === 1 && in_array($params['permission'], $this->permissions, true)
            ) ? 1 : false);
        }

        $operation = match (true) {
            str_starts_with($sql, 'INSERT INTO membership_plans ') => 'create',
            str_starts_with($sql, 'UPDATE membership_plans SET name = ') => 'update',
            str_starts_with($sql, "UPDATE membership_plans SET status = 'Discontinued'") => 'discontinue',
            default => throw new LogicException('Unexpected prepared query: ' . $sql),
        };
        return new PlanPermissionStatement(function (array $params) use ($operation): int {
            $this->planOperations[] = $operation;
            return 1;
        });
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement
    {
        if (!str_contains($query, 'FROM membership_plans') || !str_contains($query, 'ORDER BY status')) {
            throw new LogicException('Unexpected query: ' . $query);
        }

        $this->planOperations[] = 'read';
        $statement = new PlanPermissionStatement(static fn (array $params): array => [['id' => 41]]);
        $statement->execute();
        return $statement;
    }

    public function lastInsertId(?string $name = null): string
    {
        return '41';
    }
}

// database.php chỉ khai báo hàm kết nối thật nếu hàm này chưa tồn tại.
function getDBConnection(): PDO
{
    static $database = null;
    return $database ??= new PlanPermissionDatabase();
}

require_once __DIR__ . '/../backend/controllers/MembershipController.php';

$database = getDBConnection();
$controller = new MembershipController();
$input = ['name' => 'Test Plan', 'price' => '500000.00', 'duration_days' => 30];
$operations = [
    'read' => fn (): array => $controller->getManagementPlans(),
    'create' => fn (): array => $controller->managePlans($input),
    'update' => fn (): array => $controller->managePlans($input, 41),
    'discontinue' => fn (): array => $controller->discontinuePlan(41),
];

$cases = [
    'PLAN_VIEW only' => ['Staff', ['PLAN_VIEW'], ['read']],
    'PLAN_MANAGE only' => ['Staff', ['PLAN_MANAGE'], ['read', 'create', 'update', 'discontinue']],
    'MEMBERSHIP_VIEW only' => ['Staff', ['MEMBERSHIP_VIEW'], []],
    'MEMBERSHIP_MANAGE only' => ['Staff', ['MEMBERSHIP_MANAGE'], []],
    'Staff with no permissions' => ['Staff', [], []],
    'Admin' => ['Admin', [], ['read', 'create', 'update', 'discontinue']],
    'Member' => ['Member', [], []],
];

$failures = 0;
foreach ($cases as $label => [$role, $permissions, $allowedOperations]) {
    $_SESSION = ['member_id' => 1];
    $database->role = $role;
    $database->permissions = $permissions;

    foreach ($operations as $operation => $perform) {
        $database->planOperations = [];
        $allowed = in_array($operation, $allowedOperations, true);
        $result = $perform();
        $passed = ($result['success'] ?? null) === $allowed
            && $database->planOperations === ($allowed ? [$operation] : []);
        if (!$passed) {
            $failures++;
        }
        printf("%s %s / %s (expected %s)\n", $passed ? 'PASS' : 'FAIL', $label, $operation, $allowed ? 'allow' : 'deny');
    }
}

$_SESSION = [];
session_destroy();
exit($failures === 0 ? 0 : 1);
