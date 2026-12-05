<?php
declare(strict_types=1);
const STAFF_ROLES = ['dispatch', 'catalogue', 'support', 'finance'];

function api_admin_employees(): void {
    require_admin();
    require_method('GET','POST','PUT');
    $pdo = db();
    $staff = "role IN ('dispatch','catalogue','support','finance')";
    $method = $_SERVER['REQUEST_METHOD'];
    if ($method === 'GET') {
        ok_out(['employees' => $pdo->query("SELECT id,name,email,role,is_active FROM users WHERE $staff ORDER BY name,id")->fetchAll()]);
    }
    $in = json_in();
    $role = $in['role'] ?? '';
    if (!in_array($role, STAFF_ROLES, true)) fail('unknown_role', 422);
    if ($method === 'PUT') {
        $id = (int)($in['id'] ?? 0);
        if (!is_bool($in['active'] ?? null)) fail('invalid_active', 422);
        $find = $pdo->prepare("SELECT id FROM users WHERE id = ? AND $staff");
        $find->execute([$id]);
        if (!$find->fetch()) fail('employee_not_found', 404);
        $pdo->prepare("UPDATE users SET role = ?, is_active = ? WHERE id = ? AND $staff")->execute([$role,(int)$in['active'],$id]);
        admin_log('employee_update','employee',(string)$id,$role . ($in['active'] ? ' active' : ' inactive'));
        ok_out(['updated' => true]);
    }
    $name = trim((string)($in['name'] ?? ''));
    $email = strtolower(trim((string)($in['email'] ?? '')));
    $password = (string)($in['password'] ?? '');
    if ($name === '' || mb_strlen($name) > 120 || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('invalid_employee', 422);
    if (strlen($password) < 12 || strlen($password) > 72) fail('password_length_12_to_72', 422);
    try {
        $pdo->prepare('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)')
            ->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') fail('email_taken', 409);
        throw $e;
    }
    $id = $pdo->lastInsertId();
    admin_log('employee_create','employee',(string)$id,$role);
    ok_out(['id' => (int)$id]);
}
